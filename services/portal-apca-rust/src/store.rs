use serde::{Deserialize, Serialize};
use serde_json::Value;
use sqlx::{PgPool, Postgres, QueryBuilder};
use std::collections::BTreeMap;

const PAGE_SIZE: i64 = 10;
const WITHOUT_WORK_INSTRUCTIONS: &str = " AND NOT (p.section = 'qms' AND
    COALESCE(p.sub_section, '') IN ('instruksi_kerja', 'instruksi_kerja_apca', 'instruksi_kerja_kpmog'))";

#[derive(Deserialize)]
pub struct FeedInput {
    pub section: Option<String>,
    pub subsection: Option<String>,
    pub subsection_prefix: bool,
    pub documents_only: bool,
    pub search: String,
    pub schedule: bool,
    pub gallery: bool,
    pub page: i64,
}

impl FeedInput {
    fn is_home_feed(&self) -> bool {
        self.section.is_none() && self.search.is_empty() && !self.documents_only
    }
}

#[derive(Serialize)]
pub struct Feed {
    pub posts: Vec<Value>,
    pub total: i64,
    pub gallery_albums: BTreeMap<String, Vec<Value>>,
    pub sidebar: Sidebar,
}

#[derive(Serialize)]
pub struct Article {
    pub post: Value,
    pub author: Option<String>,
    pub related: Vec<Value>,
    pub sidebar: Sidebar,
}

#[derive(Serialize)]
pub struct Sidebar {
    pub section_counts: BTreeMap<String, i64>,
    pub popular: Vec<Value>,
    pub documents: Vec<Value>,
}

pub async fn feed(db: &PgPool, input: FeedInput) -> Result<Feed, sqlx::Error> {
    let mut count = QueryBuilder::new("SELECT count(*) FROM portal_apca_posts AS p");
    filter(&mut count, &input);

    let mut rows = QueryBuilder::new("SELECT to_jsonb(p) FROM portal_apca_posts AS p");
    filter(&mut rows, &input);
    rows.push(" ORDER BY ");
    if input.schedule {
        rows.push("p.event_start_date DESC NULLS LAST, ");
    }
    rows.push("p.is_pinned DESC, p.published_at DESC, p.id DESC");
    rows.push(" LIMIT ").push_bind(PAGE_SIZE);
    rows.push(" OFFSET ").push_bind(
        input
            .page
            .max(1)
            .saturating_sub(1)
            .saturating_mul(PAGE_SIZE),
    );

    let total = count.build_query_scalar::<i64>().fetch_one(db).await?;
    let posts = rows.build_query_scalar::<Value>().fetch_all(db).await?;
    let gallery_albums = if let Some(section) = input.section.as_deref().filter(|_| input.gallery) {
        gallery_albums(db, section).await?
    } else {
        BTreeMap::new()
    };

    Ok(Feed {
        posts,
        total,
        gallery_albums,
        sidebar: sidebar(db, input.is_home_feed()).await?,
    })
}

fn filter(query: &mut QueryBuilder<Postgres>, input: &FeedInput) {
    query.push(" WHERE p.is_published");
    if input.is_home_feed() {
        query.push(WITHOUT_WORK_INSTRUCTIONS);
    }
    if let Some(section) = &input.section {
        query.push(" AND p.section = ").push_bind(section.clone());
    }
    if let Some(subsection) = &input.subsection {
        if input.subsection_prefix {
            query
                .push(" AND starts_with(p.sub_section, ")
                .push_bind(subsection.clone())
                .push(")");
        } else if input.section.as_deref() == Some("pojok_serba_serbi")
            && subsection == crate::catalog::PHOTO_GALLERY
        {
            query.push(" AND p.sub_section = ANY(").push_bind(
                crate::catalog::OTHER_GALLERY.iter().map(|&(key, _)| key).collect::<Vec<_>>()
            ).push(")");
        } else if input.section.as_deref() == Some("marketing_tools") {
            let label = crate::catalog::subsections("marketing_tools")
                .into_iter()
                .find(|item| item.key == *subsection)
                .map(|item| item.label)
                .unwrap_or_default();
            query
                .push(" AND (p.sub_section = ")
                .push_bind(subsection.clone())
                .push(" OR (p.sub_section IS NULL AND p.title = ")
                .push_bind(label)
                .push("))");
        } else {
            query
                .push(" AND p.sub_section = ")
                .push_bind(subsection.clone());
        }
    }
    if input.documents_only {
        query.push(" AND p.attachment_path IS NOT NULL");
    }
    if !input.search.is_empty() {
        let pattern = format!("%{}%", input.search);
        let mut fields = query.push(" AND (").separated(" OR ");
        for column in [
            "title",
            "summary",
            "content",
            "attachment_name",
            "event_location",
        ] {
            fields
                .push("p.")
                .push_unseparated(column)
                .push_unseparated(" LIKE ")
                .push_bind_unseparated(pattern.clone());
        }
        fields.push_unseparated(")");
    }
}

async fn gallery_albums(db: &PgPool, section: &str) -> Result<BTreeMap<String, Vec<Value>>, sqlx::Error> {
    let rows = sqlx::query_as::<_, (String, Value)>(
        "SELECT ranked.sub_section, to_jsonb(ranked) - 'rank'
         FROM (
             SELECT p.*, row_number() OVER (
                 PARTITION BY p.sub_section
                 ORDER BY CASE WHEN p.photos IS NOT NULL THEN 0
                               WHEN p.attachment_path IS NOT NULL THEN 1 ELSE 2 END,
                          p.is_pinned DESC, p.published_at DESC, p.id DESC
             ) AS rank
             FROM portal_apca_posts p
             WHERE p.is_published AND p.section = $1 AND p.sub_section = ANY($2)
         ) ranked
         WHERE ranked.rank <= 3
         ORDER BY ranked.sub_section, ranked.rank",
    )
    .bind(section)
    .bind(crate::catalog::gallery_categories(section).iter().map(|&(key, _)| key).collect::<Vec<_>>())
    .fetch_all(db)
    .await?;

    let mut groups: BTreeMap<String, Vec<Value>> = BTreeMap::new();
    for (category, post) in rows {
        groups.entry(category).or_default().push(post);
    }
    Ok(groups)
}

pub async fn article(
    db: &PgPool,
    slug: &str,
    can_manage: bool,
) -> Result<Option<Article>, sqlx::Error> {
    let item = sqlx::query_as::<_, (i64, String, Value, Option<String>)>(
        "WITH viewed AS (
             UPDATE portal_apca_posts
             SET views_count = views_count + 1, updated_at = LOCALTIMESTAMP
             WHERE slug = $1 AND is_published
             RETURNING *
         ), visible AS (
             SELECT * FROM viewed
             UNION ALL
             SELECT p.* FROM portal_apca_posts p
             WHERE $2 AND p.slug = $1 AND NOT p.is_published
               AND NOT EXISTS (SELECT 1 FROM viewed)
         )
         SELECT p.id, p.section, to_jsonb(p), author.name
         FROM visible p LEFT JOIN users author ON author.id = p.created_by",
    )
    .bind(slug)
    .bind(can_manage)
    .fetch_optional(db)
    .await?;
    let Some((id, section, post, author)) = item else {
        return Ok(None);
    };

    let related = sqlx::query_scalar::<_, Value>(
        "SELECT to_jsonb(p) FROM portal_apca_posts p
         WHERE p.is_published AND p.id <> $1 AND p.section = $2
         ORDER BY p.is_pinned DESC, p.published_at DESC, p.id DESC LIMIT 5",
    )
    .bind(id)
    .bind(section)
    .fetch_all(db)
    .await?;

    Ok(Some(Article {
        post,
        author,
        related,
        sidebar: sidebar(db, false).await?,
    }))
}

pub async fn media(
    db: &PgPool,
    slug: &str,
    can_manage: bool,
) -> Result<Option<Value>, sqlx::Error> {
    sqlx::query_scalar::<_, Value>(
        "SELECT jsonb_build_object(
             'attachment_path', attachment_path, 'attachment_name', attachment_name, 'photos', photos
         )
         FROM portal_apca_posts WHERE slug = $1 AND (is_published OR $2)",
    )
    .bind(slug)
    .bind(can_manage)
    .fetch_optional(db)
    .await
}

async fn sidebar(db: &PgPool, home_feed: bool) -> Result<Sidebar, sqlx::Error> {
    let counts = sqlx::query_as::<_, (String, i64)>(
        "SELECT section, count(*) FROM portal_apca_posts WHERE is_published GROUP BY section",
    )
    .fetch_all(db);
    let filter = if home_feed {
        WITHOUT_WORK_INSTRUCTIONS
    } else {
        ""
    };
    let popular_sql = format!(
        "SELECT to_jsonb(p) FROM portal_apca_posts p WHERE p.is_published {filter}
         ORDER BY p.views_count DESC, p.published_at DESC LIMIT 5"
    );
    let documents_sql = format!(
        "SELECT to_jsonb(p) FROM portal_apca_posts p
         WHERE p.is_published AND p.attachment_path IS NOT NULL {filter}
         ORDER BY p.published_at DESC LIMIT 5"
    );
    let popular = sqlx::query_scalar::<_, Value>(&popular_sql).fetch_all(db);
    let documents = sqlx::query_scalar::<_, Value>(&documents_sql).fetch_all(db);
    let (counts, popular, documents) = tokio::try_join!(counts, popular, documents)?;

    Ok(Sidebar {
        section_counts: counts.into_iter().collect(),
        popular,
        documents,
    })
}
