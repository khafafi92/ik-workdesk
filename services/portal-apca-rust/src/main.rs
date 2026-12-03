mod admin;
mod catalog;
mod files;
mod pages;
mod store;

use axum::{
    Json, Router,
    extract::{DefaultBodyLimit, Request, State},
    http::{StatusCode, header},
    middleware::{self, Next},
    response::{IntoResponse, Response},
    routing::{get, post},
};
use serde::Deserialize;
use serde_json::Value;
use sqlx::postgres::{PgConnectOptions, PgPool, PgPoolOptions, PgSslMode};
use std::{env, error::Error, io, net::SocketAddr, path::PathBuf, sync::Arc, time::Duration};
use subtle::ConstantTimeEq;
use tokio::net::TcpListener;

#[derive(Clone)]
struct AppState {
    db: PgPool,
    token: Arc<str>,
    storage: Arc<PathBuf>,
    templates: Arc<minijinja::Environment<'static>>,
}

#[derive(Deserialize)]
struct PostRequest {
    slug: String,
    can_manage: bool,
}

#[derive(Debug)]
enum ApiError {
    Missing,
    Status(StatusCode),
    Invalid(String),
    Database(sqlx::Error),
    Template(minijinja::Error),
    Io(io::Error),
}

impl From<sqlx::Error> for ApiError {
    fn from(error: sqlx::Error) -> Self {
        Self::Database(error)
    }
}

impl From<minijinja::Error> for ApiError {
    fn from(error: minijinja::Error) -> Self {
        Self::Template(error)
    }
}

impl From<io::Error> for ApiError {
    fn from(error: io::Error) -> Self {
        Self::Io(error)
    }
}

impl IntoResponse for ApiError {
    fn into_response(self) -> Response {
        match self {
            Self::Missing => StatusCode::NOT_FOUND.into_response(),
            Self::Status(status) => status.into_response(),
            Self::Invalid(message) => (StatusCode::UNPROCESSABLE_ENTITY, message).into_response(),
            Self::Database(error) => {
                eprintln!("Portal APCA database request failed: {error}");
                StatusCode::SERVICE_UNAVAILABLE.into_response()
            }
            Self::Template(error) => {
                eprintln!("Portal APCA template failed: {error}");
                StatusCode::INTERNAL_SERVER_ERROR.into_response()
            }
            Self::Io(error) => {
                eprintln!("Portal APCA file operation failed: {error}");
                StatusCode::SERVICE_UNAVAILABLE.into_response()
            }
        }
    }
}

#[tokio::main]
async fn main() -> Result<(), Box<dyn Error>> {
    let bind: SocketAddr = env::var("PORTAL_APCA_RUST_BIND")
        .unwrap_or_else(|_| "127.0.0.1:8792".to_owned())
        .parse()?;
    if !bind.ip().is_loopback() {
        return Err(io::Error::other("The Portal APCA service requires a loopback address").into());
    }

    let token = env::var("PORTAL_APCA_RUST_TOKEN")?;
    if token.len() < 32 {
        return Err(io::Error::other("The Portal APCA service requires an internal token").into());
    }

    let search_path = env::var("PORTAL_APCA_DB_SEARCH_PATH")?;
    let timezone = env::var("PORTAL_APCA_DB_TIMEZONE")?;
    let options = PgConnectOptions::new()
        .host(&env::var("PORTAL_APCA_DB_HOST")?)
        .port(env::var("PORTAL_APCA_DB_PORT")?.parse()?)
        .database(&env::var("PORTAL_APCA_DB_NAME")?)
        .username(&env::var("PORTAL_APCA_DB_USER")?)
        .password(&env::var("PORTAL_APCA_DB_PASSWORD")?)
        .ssl_mode(env::var("PORTAL_APCA_DB_SSLMODE")?.parse::<PgSslMode>()?)
        .application_name("portal-apca-rust")
        .options([("search_path", &search_path)]);

    let db = PgPoolOptions::new()
        .max_connections(5)
        .acquire_timeout(Duration::from_secs(2))
        .after_connect(move |conn, _| {
            let timezone = timezone.clone();
            Box::pin(async move {
                sqlx::query("SELECT set_config('TimeZone', $1, false)")
                    .bind(timezone)
                    .execute(conn)
                    .await?;
                Ok(())
            })
        })
        .connect_with(options)
        .await?;

    let storage = PathBuf::from(
        env::var_os("PORTAL_APCA_RUST_STORAGE")
            .ok_or_else(|| io::Error::other("Portal APCA requires a private storage directory"))?,
    );
    tokio::fs::create_dir_all(&storage).await?;
    let state = AppState {
        db,
        token: token.into(),
        storage: Arc::new(tokio::fs::canonicalize(storage).await?),
        templates: Arc::new(pages::templates()?),
    };
    let app = Router::new()
        .route("/health", get(health))
        .route("/feed", post(feed))
        .route("/article", post(article))
        .route("/media", post(media))
        .route("/ui/feed", get(pages::feed))
        .route("/ui/article/{slug}", get(pages::article))
        .route("/ui/attachment/{slug}", get(files::attachment))
        .route("/ui/photo/{slug}/{photo}", get(files::photo))
        .route("/ui/manage", get(admin::index).post(admin::submit))
        .layer(DefaultBodyLimit::max(180 * 1024 * 1024))
        .route_layer(middleware::from_fn_with_state(state.clone(), authenticate))
        .with_state(state);

    let listener = TcpListener::bind(bind).await?;
    println!(
        "Portal APCA Rust is listening on {}",
        listener.local_addr()?
    );
    axum::serve(listener, app)
        .with_graceful_shutdown(async {
            let _ = tokio::signal::ctrl_c().await;
        })
        .await?;

    Ok(())
}

async fn authenticate(State(state): State<AppState>, request: Request, next: Next) -> Response {
    let token = request
        .headers()
        .get(header::AUTHORIZATION)
        .and_then(|value| value.to_str().ok())
        .and_then(|value| value.strip_prefix("Bearer "));

    if token.is_some_and(|value| bool::from(value.as_bytes().ct_eq(state.token.as_bytes()))) {
        next.run(request).await
    } else {
        StatusCode::UNAUTHORIZED.into_response()
    }
}

async fn health(State(state): State<AppState>) -> Result<StatusCode, ApiError> {
    sqlx::query("SELECT photos, event_location FROM portal_apca_posts LIMIT 0")
        .execute(&state.db)
        .await?;
    Ok(StatusCode::NO_CONTENT)
}

async fn feed(
    State(state): State<AppState>,
    Json(input): Json<store::FeedInput>,
) -> Result<Json<store::Feed>, ApiError> {
    Ok(Json(store::feed(&state.db, input).await?))
}

async fn article(
    State(state): State<AppState>,
    Json(input): Json<PostRequest>,
) -> Result<Json<store::Article>, ApiError> {
    store::article(&state.db, &input.slug, input.can_manage)
        .await?
        .map(Json)
        .ok_or(ApiError::Missing)
}

async fn media(
    State(state): State<AppState>,
    Json(input): Json<PostRequest>,
) -> Result<Json<Value>, ApiError> {
    store::media(&state.db, &input.slug, input.can_manage)
        .await?
        .map(Json)
        .ok_or(ApiError::Missing)
}
