use crate::{ApiError, AppState, pages, store};
use axum::{
    extract::{Path, Query, Request, State},
    http::{HeaderValue, header},
    response::{IntoResponse, Response},
};
use serde::{Deserialize, Serialize};
use std::path::{Component, Path as FsPath, PathBuf};
use tower::ServiceExt;
use tower_http::services::ServeFile;

#[derive(Clone, Deserialize, Serialize)]
pub struct Photo {
    pub id: String,
    pub path: String,
    pub name: String,
}

#[derive(Deserialize)]
pub struct AttachmentQuery {
    inline: Option<String>,
}

pub async fn attachment(
    State(state): State<AppState>,
    Path(slug): Path<String>,
    Query(query): Query<AttachmentQuery>,
    request: Request,
) -> Result<Response, ApiError> {
    let viewer = pages::Viewer::from_headers(request.headers())?;
    let post = store::media(&state.db, &slug, viewer.can_manage)
        .await?
        .ok_or(ApiError::Missing)?;
    let relative = pages::text(&post, "attachment_path");
    let name = post["attachment_name"]
        .as_str()
        .filter(|name| !name.is_empty())
        .or_else(|| FsPath::new(relative).file_name()?.to_str())
        .ok_or(ApiError::Missing)?;
    let mime = mime_guess::from_path(name).first_or_octet_stream();
    let inline = query.inline.as_deref() == Some("1")
        && matches!(
            mime.essence_str(),
            "image/jpeg"
                | "image/png"
                | "image/webp"
                | "image/gif"
                | "application/pdf"
                | "video/mp4"
                | "video/webm"
                | "video/quicktime"
                | "video/x-m4v"
        );
    serve(&state, relative, name, inline, request).await
}

pub async fn photo(
    State(state): State<AppState>,
    Path((slug, id)): Path<(String, String)>,
    request: Request,
) -> Result<Response, ApiError> {
    let viewer = pages::Viewer::from_headers(request.headers())?;
    let post = store::media(&state.db, &slug, viewer.can_manage)
        .await?
        .ok_or(ApiError::Missing)?;
    let photo = photos(&post)
        .into_iter()
        .find(|photo| photo.id == id)
        .ok_or(ApiError::Missing)?;
    let mime = mime_guess::from_path(&photo.name).first_or_octet_stream();
    if !matches!(
        mime.essence_str(),
        "image/jpeg" | "image/png" | "image/webp" | "image/gif"
    ) {
        return Err(ApiError::Missing);
    }
    serve(&state, &photo.path, &photo.name, true, request).await
}

async fn serve(
    state: &AppState,
    relative: &str,
    name: &str,
    inline: bool,
    request: Request,
) -> Result<Response, ApiError> {
    let path = storage_path(&state.storage, relative)
        .await
        .ok_or(ApiError::Missing)?;
    let mime = mime_guess::from_path(name).first_or_octet_stream();
    let path_service = ServeFile::new_with_mime(path, &mime);
    let mut response = match path_service.oneshot(request).await {
        Ok(response) => response.into_response(),
        Err(infallible) => match infallible {},
    };
    let fallback: String = name
        .chars()
        .map(|c| {
            if c.is_ascii_alphanumeric() || "-_. ".contains(c) {
                c
            } else {
                '_'
            }
        })
        .collect();
    let mode = if inline { "inline" } else { "attachment" };
    let disposition = format!(
        "{mode}; filename=\"{fallback}\"; filename*=UTF-8''{}",
        pages::encoded(name)
    );
    if let Ok(value) = HeaderValue::from_str(&disposition) {
        response
            .headers_mut()
            .insert(header::CONTENT_DISPOSITION, value);
    }
    response.headers_mut().insert(
        header::X_CONTENT_TYPE_OPTIONS,
        HeaderValue::from_static("nosniff"),
    );
    response.headers_mut().insert(
        header::CACHE_CONTROL,
        HeaderValue::from_static("private, no-store"),
    );
    Ok(response)
}

pub async fn storage_path(root: &FsPath, relative: &str) -> Option<PathBuf> {
    let path = FsPath::new(relative);
    if relative.is_empty()
        || !path
            .components()
            .all(|component| matches!(component, Component::Normal(_)))
    {
        return None;
    }
    let resolved = tokio::fs::canonicalize(root.join(path)).await.ok()?;
    if resolved == root || !resolved.starts_with(root) {
        return None;
    }
    Some(resolved)
}

pub fn photos(post: &serde_json::Value) -> Vec<Photo> {
    post["photos"]
        .as_array()
        .into_iter()
        .flatten()
        .filter_map(|value| serde_json::from_value(value.clone()).ok())
        .collect()
}

pub async fn remove(root: &FsPath, relative: &str) {
    if let Some(path) = storage_path(root, relative).await
        && let Err(error) = tokio::fs::remove_file(path).await
        && error.kind() != std::io::ErrorKind::NotFound
    {
        eprintln!("Portal APCA could not remove a replaced file: {error}");
    }
}
