use crate::{ApiError, AppState, catalog, files, pages, pages::Viewer};
use axum::{
    extract::{Multipart, Query, State, multipart::Field},
    http::{HeaderMap, StatusCode},
    response::{IntoResponse, Redirect, Response},
};
use chrono::{NaiveDate, NaiveTime};
use serde::Deserialize;
use serde_json::{Value, json};
use sqlx::{PgPool, Postgres, Transaction, types::Json};
use std::{
    collections::BTreeMap,
    path::{Path, PathBuf},
};
use tokio::io::AsyncWriteExt;
use uuid::Uuid;

const FORM_FIELDS: &[&str] = &[
    "section",
    "sub_section",
    "title",
    "summary",
    "content",
    "video_url",
    "video_url_2",
    "qms_group",
    "event_start_date",
    "event_end_date",
    "event_start_time",
    "event_end_time",
    "event_location",
];
const MAX_PHOTO: usize = 10 * 1024 * 1024;
const MAX_ATTACHMENT: usize = 50 * 1024 * 1024;
const MAX_BATCH_DOCUMENT: usize = 10 * 1024 * 1024;
const MAX_DOCUMENT_BATCH: usize = 50 * 1024 * 1024;

#[derive(Default, Deserialize)]
pub struct AdminQuery {
    edit: Option<i64>,
    confirm: Option<i64>,
    section: Option<String>,
    sub: Option<String>,
    q: Option<String>,
    page: Option<i64>,
    status: Option<String>,
}

struct Upload {
    path: String,
    name: String,
    size: usize,
}

#[derive(Clone, Copy, PartialEq)]
enum UploadKind {
    Photo,
    Attachment,
}

#[derive(Default)]
struct FormData {
    values: BTreeMap<String, String>,
    photos: Vec<files::Photo>,
    attachment: Option<Upload>,
    documents: Vec<Upload>,
    created: Vec<PathBuf>,
    keep_uploads: bool,
}

impl Drop for FormData {
    fn drop(&mut self) {
        if !self.keep_uploads {
            for path in &self.created {
                let _ = std::fs::remove_file(path);
            }
        }
    }
}

impl FormData {
    fn value(&self, key: &str) -> &str {
        self.values
            .get(key)
            .map(|value| value.trim())
            .unwrap_or_default()
    }

    fn id(&self) -> Option<i64> {
        self.value("id").parse().ok().filter(|id| *id > 0)
    }

    fn editor_values(&self) -> Value {
        let mut values = serde_json::Map::new();
        for &key in FORM_FIELDS {
            values.insert(key.to_owned(), json!(self.value(key)));
        }
        values.insert(
            "is_published".to_owned(),
            json!(self.value("is_published") == "1"),
        );
        values.insert(
            "is_pinned".to_owned(),
            json!(self.value("is_pinned") == "1"),
        );
        Value::Object(values)
    }
}

pub async fn index(
    State(state): State<AppState>,
    headers: HeaderMap,
    Query(query): Query<AdminQuery>,
) -> Result<Response, ApiError> {
    let viewer = Viewer::from_headers(&headers)?;
    viewer.manager()?;
    if let Some(id) = query.confirm {
        let post = find(&state.db, id).await?.ok_or(ApiError::Missing)?;
        return pages::render(
            &state,
            "confirm.html",
            &viewer,
            json!({
                "title": "Hapus konten", "manage_page": true, "post": post,
            }),
        );
    }
    render_editor(&state, &viewer, query, None, None).await
}

pub async fn submit(
    State(state): State<AppState>,
    headers: HeaderMap,
    mut multipart: Multipart,
) -> Result<Response, ApiError> {
    let viewer = Viewer::from_headers(&headers)?;
    let actor = viewer.manager()?;
    let mut form = FormData::default();
    if let Err(error) = receive_form(&state.storage, &mut multipart, &mut form).await {
        let ApiError::Invalid(message) = error else {
            return Err(error);
        };
        return invalid_form(&state, &viewer, &form, message).await;
    }
    if !form.documents.is_empty() && form.value("action") != "save" {
        return invalid_form(
            &state,
            &viewer,
            &form,
            "Simpan lampiran melalui Tambah Konten.".to_owned(),
        )
        .await;
    }
    match form.value("action") {
        "save" => {
            if !form.value("id").is_empty() && form.id().is_none() {
                return Err(ApiError::Missing);
            }
            let bulk = form.documents.len() > 1;
            if let Err(error) = save_editor(&state, actor, &mut form).await {
                let ApiError::Invalid(message) = error else {
                    return Err(error);
                };
                return invalid_form(&state, &viewer, &form, message).await;
            }
            let redirect = if bulk {
                pages::query_url(
                    pages::MANAGE,
                    &[
                        ("status", "documents_saved"),
                        ("section", form.value("section")),
                        ("sub", form.value("sub_section")),
                    ],
                )
            } else {
                format!("{}?status=saved", pages::MANAGE)
            };
            Ok(Redirect::to(&redirect).into_response())
        }
        "publish" => {
            let id = form.id().ok_or(ApiError::Missing)?;
            let updated = sqlx::query(
                "UPDATE portal_apca_posts SET is_published = NOT is_published,
                 published_at = CASE WHEN is_published THEN published_at ELSE COALESCE(published_at, LOCALTIMESTAMP) END,
                 updated_at = LOCALTIMESTAMP, updated_by = $2 WHERE id = $1",
            ).bind(id).bind(actor).execute(&state.db).await?;
            if updated.rows_affected() == 0 {
                return Err(ApiError::Missing);
            }
            Ok(Redirect::to(&format!("{}?status=publish", pages::MANAGE)).into_response())
        }
        "delete" | "remove_photo" | "remove_attachment" => {
            let id = form.id().ok_or(ApiError::Missing)?;
            let action = form.value("action");
            remove(&state, id, actor, action, form.value("photo_id")).await?;
            let url = if action == "delete" {
                format!("{}?status=deleted", pages::MANAGE)
            } else {
                format!("{}?edit={id}&status=removed#editor", pages::MANAGE)
            };
            Ok(Redirect::to(&url).into_response())
        }
        _ => Err(ApiError::Status(StatusCode::BAD_REQUEST)),
    }
}

async fn invalid_form(
    state: &AppState,
    viewer: &Viewer,
    form: &FormData,
    message: String,
) -> Result<Response, ApiError> {
    let mut response = render_editor(
        state,
        viewer,
        AdminQuery {
            edit: form.id(),
            ..Default::default()
        },
        Some(form.editor_values()),
        Some(message),
    )
    .await?;
    *response.status_mut() = StatusCode::UNPROCESSABLE_ENTITY;
    Ok(response)
}

async fn render_editor(
    state: &AppState,
    viewer: &Viewer,
    query: AdminQuery,
    submitted: Option<Value>,
    error: Option<String>,
) -> Result<Response, ApiError> {
    let section = query
        .section
        .as_deref()
        .filter(|section| catalog::label(catalog::SECTIONS, section).is_some());
    let sub_options = catalog::subsections(section.unwrap_or_default());
    let subsection = query
        .sub
        .as_deref()
        .filter(|sub| sub_options.iter().any(|item| item.key == *sub));
    let search = query.q.as_deref().unwrap_or_default().trim();
    let search_pattern = (!search.is_empty()).then(|| format!("%{search}%"));
    let prefix = matches!(subsection, Some("info_hse" | "gallery_hse"));
    let page = query.page.unwrap_or(1).max(1);
    let (total, rows) = sqlx::query_as::<_, (i64, Value)>(
        "WITH filtered AS (
             SELECT * FROM portal_apca_posts
             WHERE ($1::text IS NULL OR section = $1)
               AND ($2::text IS NULL OR sub_section = $2 OR ($3 AND starts_with(sub_section, $2)))
               AND ($4::text IS NULL OR title LIKE $4 OR summary LIKE $4)
         )
         SELECT (SELECT count(*) FROM filtered), COALESCE(
             (SELECT jsonb_agg(to_jsonb(p) ORDER BY p.is_pinned DESC, p.created_at DESC, p.id DESC)
              FROM (SELECT * FROM filtered ORDER BY is_pinned DESC, created_at DESC, id DESC LIMIT 15 OFFSET $5) p),
             '[]'::jsonb
         )",
    ).bind(section).bind(subsection).bind(prefix).bind(search_pattern)
        .bind(page.saturating_sub(1).saturating_mul(15)).fetch_one(&state.db).await?;
    let saved = if let Some(id) = query.edit {
        Some(pages::post_view(
            find(&state.db, id).await?.ok_or(ApiError::Missing)?,
        ))
    } else {
        None
    };
    let editor = submitted.or_else(|| saved.clone()).unwrap_or_else(|| {
        json!({
            "section": section.unwrap_or("news"), "sub_section": subsection, "is_published": true
        })
    });
    let sections = catalog::options(catalog::SECTIONS);
    let supports_video_link = catalog::supports_video_link(
        pages::text(&editor, "section"),
        pages::text(&editor, "sub_section"),
    );
    let categories: BTreeMap<_, _> = catalog::SECTIONS
        .iter()
        .map(|&(key, _)| (key, catalog::subsections(key)))
        .collect();
    let params = [
        ("section", section),
        ("sub", subsection),
        ("q", (!search.is_empty()).then_some(search)),
    ]
    .into_iter()
    .filter_map(|(key, value)| value.map(|value| (key, value)))
    .collect::<Vec<_>>();
    let supports_batch = query.edit.is_none()
        && catalog::supports_documents(
            pages::text(&editor, "section"),
            pages::text(&editor, "sub_section"),
        );
    let posts = rows
        .as_array()
        .into_iter()
        .flatten()
        .cloned()
        .map(pages::post_view)
        .collect::<Vec<_>>();
    let pagination = pages::paginate(pages::MANAGE, &params, page, total, 15);
    let status = match query.status.as_deref() {
        Some("documents_saved" | "pdfs_saved") => Some("Dokumen tersimpan."),
        Some("saved") => Some("Konten Portal Apca Group tersimpan."),
        Some("publish") => Some("Status publikasi diperbarui."),
        Some("deleted") => Some("Konten Portal Apca Group dihapus."),
        Some("removed") => Some("Berkas dihapus."),
        _ => None,
    };
    pages::render(
        state,
        "admin.html",
        viewer,
        json!({
            "title": "Kelola Konten Portal Apca Group", "manage_page": true, "posts": posts, "editor": editor,
            "saved": saved, "edit": query.edit, "sections": sections, "categories": categories,
            "supports_video_link": supports_video_link,
            "qms_groups": catalog::options(catalog::QMS_GROUPS), "schedule_key": catalog::SCHEDULE,
            "filter_section": section, "filter_sub": subsection, "filter_search": search,
            "new_url": pages::query_url(pages::MANAGE, &params),
            "pagination": pagination, "error": error, "status": status,
            "supports_batch": supports_batch,
        }),
    )
}

async fn find(db: &PgPool, id: i64) -> Result<Option<Value>, sqlx::Error> {
    sqlx::query_scalar("SELECT to_jsonb(p) FROM portal_apca_posts p WHERE id = $1")
        .bind(id)
        .fetch_optional(db)
        .await
}

async fn lock(tx: &mut Transaction<'_, Postgres>, id: i64) -> Result<Value, ApiError> {
    sqlx::query_scalar("SELECT to_jsonb(p) FROM portal_apca_posts p WHERE id = $1 FOR UPDATE")
        .bind(id)
        .fetch_optional(&mut **tx)
        .await?
        .ok_or(ApiError::Missing)
}

async fn receive_form(
    root: &Path,
    multipart: &mut Multipart,
    form: &mut FormData,
) -> Result<(), ApiError> {
    let mut document_bytes = 0;
    while let Some(field) = multipart
        .next_field()
        .await
        .map_err(|_| invalid("Formulir unggahan tidak dapat dibaca."))?
    {
        let key = field.name().unwrap_or_default().to_owned();
        if field.file_name().is_some() {
            match key.as_str() {
                "photos[]" | "photos" if form.photos.len() < 12 => {
                    let upload =
                        write_upload(root, field, UploadKind::Photo, &mut form.created).await?;
                    form.photos.push(files::Photo {
                        id: Uuid::new_v4().to_string(),
                        path: upload.path,
                        name: upload.name,
                    });
                }
                "photos[]" | "photos" => return Err(invalid("Maksimal 12 foto per unggahan.")),
                "attachment" if form.attachment.is_none() => {
                    form.attachment = Some(
                        write_upload(root, field, UploadKind::Attachment, &mut form.created)
                            .await?,
                    );
                }
                "documents[]" | "pdfs[]" => {
                    let upload =
                        write_upload(root, field, UploadKind::Attachment, &mut form.created)
                            .await?;
                    document_bytes += upload.size;
                    if document_bytes > MAX_DOCUMENT_BATCH {
                        return Err(invalid("Ukuran total dokumen maksimal 50 MB per unggahan."));
                    }
                    form.documents.push(upload);
                }
                _ => return Err(invalid("Pilihan berkas tidak valid.")),
            }
        } else if FORM_FIELDS.contains(&key.as_str())
            || matches!(
                key.as_str(),
                "action" | "id" | "photo_id" | "is_published" | "is_pinned"
            )
        {
            let mut field = field;
            let mut value = Vec::new();
            while let Some(chunk) = field
                .chunk()
                .await
                .map_err(|_| invalid("Isian tidak dapat dibaca."))?
            {
                if value.len().saturating_add(chunk.len()) > 2 * 1024 * 1024 {
                    return Err(invalid("Isian konten terlalu panjang."));
                }
                value.extend_from_slice(&chunk);
            }
            form.values.insert(
                key,
                String::from_utf8(value)
                    .map_err(|_| invalid("Isian konten harus berupa teks UTF-8."))?,
            );
        }
    }
    Ok(())
}

async fn write_upload(
    root: &Path,
    mut field: Field<'_>,
    kind: UploadKind,
    created: &mut Vec<PathBuf>,
) -> Result<Upload, ApiError> {
    let name: String = field
        .file_name()
        .unwrap_or_default()
        .rsplit(['/', '\\'])
        .next()
        .unwrap_or_default()
        .chars()
        .filter(|c| !c.is_control())
        .take(255)
        .collect();
    let extension = name
        .rsplit_once('.')
        .map(|(_, ext)| ext.to_ascii_lowercase())
        .unwrap_or_default();
    let photo = kind == UploadKind::Photo;
    let directory = if photo {
        "portal-apca-photos"
    } else {
        "portal-apca-attachments"
    };
    let valid_extension = matches!(extension.as_str(), "jpg" | "jpeg" | "png" | "webp")
        || !photo
            && matches!(
                extension.as_str(),
                "pdf"
                    | "doc"
                    | "docx"
                    | "xls"
                    | "xlsx"
                    | "ppt"
                    | "pptx"
                    | "mp4"
                    | "webm"
                    | "mov"
                    | "m4v"
            );
    if !valid_extension {
        return Err(invalid("Format foto atau lampiran tidak didukung."));
    }
    tokio::fs::create_dir_all(root.join(directory)).await?;
    let safe_directory = files::storage_path(root, directory)
        .await
        .ok_or_else(|| invalid("Penyimpanan berkas tidak tersedia."))?;
    let basename = format!("{}.{}", Uuid::new_v4(), extension);
    let path = safe_directory.join(&basename);
    let mut file = tokio::fs::OpenOptions::new()
        .write(true)
        .create_new(true)
        .open(&path)
        .await?;
    created.push(path);
    let mut header = Vec::new();
    let mut size: usize = 0;
    let (limit, size_error) = match kind {
        UploadKind::Photo => (MAX_PHOTO, "Setiap foto maksimal 10 MB."),
        UploadKind::Attachment => (MAX_ATTACHMENT, "Lampiran maksimal 50 MB."),
    };
    while let Some(chunk) = field
        .chunk()
        .await
        .map_err(|_| invalid("Berkas unggahan tidak dapat dibaca."))?
    {
        size = size.saturating_add(chunk.len());
        if size > limit {
            return Err(invalid(size_error));
        }
        if header.len() < 65536 {
            header.extend_from_slice(&chunk[..chunk.len().min(65536 - header.len())]);
        }
        file.write_all(&chunk).await?;
    }
    file.flush().await?;
    if !allowed_file(&extension, &header) {
        return Err(invalid(
            "Isi berkas tidak cocok dengan format foto atau lampiran.",
        ));
    }
    Ok(Upload {
        path: format!("{directory}/{basename}"),
        name,
        size,
    })
}

fn allowed_file(extension: &str, header: &[u8]) -> bool {
    let mime = infer::get(header)
        .map(|kind| kind.mime_type())
        .unwrap_or_default();
    match extension {
        "jpg" | "jpeg" => mime == "image/jpeg",
        "png" => mime == "image/png",
        "webp" => mime == "image/webp",
        "pdf" => mime == "application/pdf",
        "doc" | "xls" | "ppt" => {
            header.starts_with(&[0xd0, 0xcf, 0x11, 0xe0, 0xa1, 0xb1, 0x1a, 0xe1])
        }
        "docx" | "xlsx" | "pptx" => {
            let part: &[u8] = match extension {
                "docx" => b"word/",
                "xlsx" => b"xl/",
                _ => b"ppt/",
            };
            header.starts_with(b"PK\x03\x04")
                && header.windows(part.len()).any(|segment| segment == part)
        }
        "mp4" | "mov" | "m4v" => matches!(mime, "video/mp4" | "video/quicktime" | "video/x-m4v"),
        "webm" => mime == "video/webm",
        _ => false,
    }
}

fn invalid(message: &str) -> ApiError {
    ApiError::Invalid(message.to_owned())
}

fn validated(form: &FormData) -> Result<Value, ApiError> {
    let mut data = form.editor_values();
    let section = form.value("section");
    let sub = form.value("sub_section");
    let schedule = section == "hse" && sub == catalog::SCHEDULE;
    let gallery = catalog::label(catalog::gallery_categories(section), sub).is_some();
    if catalog::label(catalog::SECTIONS, section).is_none() {
        return Err(invalid("Pilih kanal yang tersedia."));
    }
    if !sub.is_empty()
        && !catalog::subsections(section)
            .iter()
            .any(|item| item.key == sub)
    {
        return Err(invalid("Pilih kategori yang sesuai dengan kanal."));
    }
    if form.value("title").is_empty() || form.value("title").chars().count() > 255 {
        return Err(invalid("Judul wajib diisi, maksimal 255 karakter."));
    }
    if form.value("summary").chars().count() > 1000 {
        return Err(invalid("Ringkasan maksimal 1.000 karakter."));
    }
    let supports_video_link = catalog::supports_video_link(section, sub);
    for (number, key) in [(1, "video_url"), (2, "video_url_2")] {
        let value = form.value(key);
        if supports_video_link && !value.is_empty() {
            let link = catalog::video_link(section, sub, value).ok_or_else(|| {
                invalid(&format!("Masukkan tautan video {number} dengan HTTP atau HTTPS, maksimal 2.048 karakter."))
            })?;
            data[key] = json!(link);
        } else {
            data[key] = Value::Null;
        }
    }
    if supports_video_link
        && form.attachment.as_ref().is_some_and(|upload| {
            matches!(
                upload.path.rsplit('.').next(),
                Some("mp4" | "webm" | "mov" | "m4v")
            )
        })
    {
        return Err(invalid(
            "Gunakan kolom Tautan video untuk menambahkan video.",
        ));
    }
    if !gallery
        && !schedule
        && !catalog::supports_documents(section, sub)
        && data["video_url"].is_null()
        && data["video_url_2"].is_null()
        && form.value("content").is_empty()
    {
        return Err(invalid("Isi konten wajib diisi."));
    }
    let group = form.value("qms_group");
    if section == "qms" && !group.is_empty() && catalog::label(catalog::QMS_GROUPS, group).is_none()
    {
        return Err(invalid("Pilih kelompok dokumen QMS yang tersedia."));
    }
    if section != "qms" {
        data["qms_group"] = Value::Null;
    }
    for key in ["summary", "sub_section", "qms_group"] {
        if form.value(key).is_empty() {
            data[key] = Value::Null;
        }
    }

    let event_fields = [
        "event_start_date",
        "event_end_date",
        "event_start_time",
        "event_end_time",
        "event_location",
    ];
    if schedule
        && (form.id().is_none() || event_fields.iter().any(|&key| !form.value(key).is_empty()))
    {
        let start = NaiveDate::parse_from_str(form.value("event_start_date"), "%Y-%m-%d")
            .map_err(|_| invalid("Isi tanggal mulai pemeriksaan."))?;
        if !form.value("event_end_date").is_empty() {
            let end = NaiveDate::parse_from_str(form.value("event_end_date"), "%Y-%m-%d")
                .map_err(|_| invalid("Tanggal selesai tidak valid."))?;
            if end < start {
                return Err(invalid(
                    "Tanggal selesai harus sama dengan atau sesudah tanggal mulai.",
                ));
            }
        }
        let start_time = NaiveTime::parse_from_str(form.value("event_start_time"), "%H:%M")
            .map_err(|_| invalid("Isi jam mulai pemeriksaan."))?;
        let end_time = NaiveTime::parse_from_str(form.value("event_end_time"), "%H:%M")
            .map_err(|_| invalid("Isi jam selesai pemeriksaan."))?;
        if end_time <= start_time {
            return Err(invalid("Jam selesai harus sesudah jam mulai."));
        }
        if form.value("event_location").is_empty()
            || form.value("event_location").chars().count() > 255
        {
            return Err(invalid("Isi lokasi pemeriksaan, maksimal 255 karakter."));
        }
    }
    for key in event_fields {
        if !schedule || form.value(key).is_empty() {
            data[key] = Value::Null;
        }
    }
    Ok(data)
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn editor_uses_the_same_attachment_field_for_single_and_batch_uploads() {
        let env = pages::templates().unwrap();
        let editor = env.get_template("admin.html").unwrap();
        for (section, sub, edit, multiple) in [
            ("news", "", None, false),
            ("qms", "", None, true),
            ("pojok_serba_serbi", "", None, true),
            ("pojok_serba_serbi", "informasi_tips", None, true),
            ("pojok_serba_serbi", "gallery_project", None, false),
            ("pojok_serba_serbi", "informasi_tips", Some(1), true),
        ] {
            let supports_batch = edit.is_none() && catalog::supports_documents(section, sub);
            let html = editor
                .render(json!({
                    "supports_batch": supports_batch, "view": {}, "viewer": {}, "manage_page": true,
                    "saved": {}, "editor": {"section": section, "sub_section": sub}, "edit": edit,
                    "sections": [], "posts": [],
                }))
                .unwrap();
            assert!(html.contains("id=\"pa-post-editor-form\""));
            assert_eq!(html.matches("id=\"pa-editor-attachment\"").count(), 1);
            assert_eq!(
                html.contains("name=\"documents[]\""),
                supports_batch || sub == catalog::TIPS.0
            );
            let input = html.lines().find(|line| line.contains("id=\"pa-editor-attachment\"")).unwrap();
            assert_eq!(input.contains(" multiple"), multiple, "{section}/{sub}");
        }
    }

    #[test]
    fn tips_documents_stay_in_the_selected_category_without_a_qms_group() {
        assert!(catalog::supports_documents("qms", ""));
        assert!(catalog::supports_documents("pojok_serba_serbi", "informasi_tips"));
        assert!(!catalog::supports_documents("pojok_serba_serbi", "gallery_project"));
        assert!(!catalog::supports_documents("pojok_serba_serbi", ""));
        assert!(!catalog::supports_documents("news", "informasi_tips"));

        let mut form = FormData::default();
        form.values.insert("section".into(), "pojok_serba_serbi".into());
        form.values.insert("sub_section".into(), "informasi_tips".into());
        form.values.insert("qms_group".into(), "k3l".into());
        let fields = document_fields(&form).unwrap();
        assert_eq!(fields["section"], "pojok_serba_serbi");
        assert_eq!(fields["sub_section"], "informasi_tips");
        assert!(fields["qms_group"].is_null());
        assert_eq!(fields["is_published"], false);
        form.values.insert("section".into(), "qms".into());
        assert!(document_fields(&form).is_err());
    }

    #[test]
    fn video_links_can_publish_other_event_and_project_posts() {
        let url = "https://video.example.test/watch?v=portal&source=apca";
        let env = pages::templates().unwrap();
        for category in ["gallery_other_event", "gallery_project"] {
            let mut form = FormData::default();
            form.values = [
                ("section", "pojok_serba_serbi"),
                ("sub_section", category),
                ("title", "Rekaman kegiatan"),
                ("video_url", url),
                ("is_published", "1"),
            ]
            .into_iter()
            .map(|(key, value)| (key.to_owned(), value.to_owned()))
            .collect();
            let post = pages::post_view(validated(&form).unwrap());
            assert_eq!(post["video_link"], url);
            let html = env
                .get_template("article.html")
                .unwrap()
                .render(json!({ "post": post, "viewer": {}, "sidebar": {} }))
                .unwrap();
            assert!(html.contains(
                "href=\"https:&#x2f;&#x2f;video.example.test&#x2f;watch?v=portal&amp;source=apca\""
            ));
            assert!(html.contains("Tonton video"));
            assert!(!html.contains("<video"));

            form.values.insert(
                "video_url".to_owned(),
                "ftp://video.example.test/portal".to_owned(),
            );
            assert!(validated(&form).is_err());
            form.values.insert("video_url".to_owned(), url.to_owned());
            form.attachment = Some(Upload {
                path: "portal-apca-attachments/upload.mp4".to_owned(),
                name: "upload.mp4".to_owned(),
                size: 100,
            });
            assert!(validated(&form).is_err());
        }
    }
}

fn document_title(document: &Upload) -> &str {
    document
        .name
        .rsplit_once('.')
        .map(|(title, _)| title.trim())
        .filter(|title| !title.is_empty())
        .unwrap_or("Dokumen")
}

async fn save_editor(state: &AppState, actor: i64, form: &mut FormData) -> Result<(), ApiError> {
    if form.documents.is_empty() {
        return save(state, actor, form).await;
    }
    let editing = form.id().is_some();
    let section = form.value("section");
    let sub = form.value("sub_section");
    let replacing_tips_attachment =
        editing && section == "pojok_serba_serbi" && sub == catalog::TIPS.0
        && form.documents.len() == 1;
    if (editing && !replacing_tips_attachment)
        || !catalog::supports_documents(section, sub)
        || form.attachment.is_some()
    {
        return Err(invalid(
            "Untuk mengunggah beberapa dokumen, pilih Tambah Konten di QMS atau Informasi & Tips Menarik.",
        ));
    }
    if form.documents.len() == 1
        && let Some(attachment) = form.documents.pop()
    {
        if !editing && form.value("title").is_empty() {
            form.values
                .insert("title".to_owned(), document_title(&attachment).to_owned());
        }
        form.attachment = Some(attachment);
        return save(state, actor, form).await;
    }
    if !form.photos.is_empty()
        || form.documents.iter().any(|document| {
            document.size > MAX_BATCH_DOCUMENT
                || !matches!(
                    document.path.rsplit('.').next(),
                    Some("pdf" | "doc" | "docx" | "xls" | "xlsx" | "ppt" | "pptx")
                )
        })
    {
        return Err(invalid(
            "Pilih dokumen PDF, Word, Excel, atau PowerPoint dengan ukuran maksimal 10 MB per file.",
        ));
    }
    save_documents(state, actor, form).await
}

fn document_fields(form: &FormData) -> Result<Value, ApiError> {
    let section = form.value("section");
    let sub = form.value("sub_section");
    if !sub.is_empty()
        && !catalog::subsections(section)
            .iter()
            .any(|item| item.key == sub)
    {
        return Err(invalid("Pilih kategori yang sesuai dengan kanal."));
    }
    let group = if section == "qms" {
        form.value("qms_group")
    } else {
        ""
    };
    if !group.is_empty() && catalog::label(catalog::QMS_GROUPS, group).is_none() {
        return Err(invalid("Pilih kelompok dokumen QMS yang tersedia."));
    }
    Ok(json!({
        "section": section, "sub_section": (!sub.is_empty()).then_some(sub),
        "qms_group": (!group.is_empty()).then_some(group),
        "content": "", "is_published": form.value("is_published") == "1", "is_pinned": false,
    }))
}

async fn save_documents(state: &AppState, actor: i64, form: &mut FormData) -> Result<(), ApiError> {
    let fields = document_fields(form)?;
    let mut tx = state.db.begin().await?;
    form.documents
        .sort_by_cached_key(|document| slug_prefix(document_title(document)));
    for document in &form.documents {
        let title = document_title(document);
        let mut data = fields.clone();
        data["title"] = json!(title);
        data["attachment_path"] = json!(document.path);
        data["attachment_name"] = json!(document.name);
        insert_post(&mut tx, actor, title, data).await?;
    }
    tx.commit().await?;
    form.keep_uploads = true;
    Ok(())
}

async fn save(state: &AppState, actor: i64, form: &mut FormData) -> Result<(), ApiError> {
    let mut data = validated(form)?;
    let mut tx = state.db.begin().await?;
    let old = if let Some(id) = form.id() {
        lock(&mut tx, id).await?
    } else {
        Value::Null
    };
    if !form.values.contains_key("video_url_2")
        && catalog::supports_video_link(form.value("section"), form.value("sub_section"))
    {
        data["video_url_2"] = old["video_url_2"].clone();
    }
    let mut photos = files::photos(&old);
    photos.extend(form.photos.iter().cloned());
    let attachment_path = form
        .attachment
        .as_ref()
        .map(|upload| upload.path.as_str())
        .or(old["attachment_path"].as_str());
    if form.value("sub_section") == catalog::TIPS.0
        && form.value("content").is_empty()
        && attachment_path.is_none()
    {
        return Err(invalid("Isi konten atau pilih lampiran."));
    }
    if data["is_published"] == true
        && form.value("content").is_empty()
        && data["video_url"].is_null()
        && data["video_url_2"].is_null()
        && data["event_start_date"].is_null()
        && attachment_path.is_none()
        && photos.is_empty()
    {
        return Err(invalid(
            "Tambahkan isi, tautan video, foto, atau lampiran sebelum menerbitkan.",
        ));
    }
    data["photos"] = if photos.is_empty() {
        Value::Null
    } else {
        json!(photos)
    };
    data["attachment_path"] = json!(attachment_path);
    data["attachment_name"] = json!(
        form.attachment
            .as_ref()
            .map(|upload| upload.name.as_str())
            .or(old["attachment_name"].as_str())
    );
    if let Some(id) = form.id() {
        sqlx::query(
            "UPDATE portal_apca_posts p SET
                section = i.section, sub_section = i.sub_section, title = i.title, summary = i.summary,
                content = i.content, video_url = i.video_url, video_url_2 = i.video_url_2,
                is_published = i.is_published, is_pinned = i.is_pinned,
                published_at = CASE WHEN i.is_published THEN COALESCE(p.published_at, LOCALTIMESTAMP) ELSE p.published_at END,
                attachment_path = i.attachment_path, attachment_name = i.attachment_name, photos = i.photos,
                qms_group = i.qms_group, event_start_date = i.event_start_date, event_end_date = i.event_end_date,
                event_start_time = i.event_start_time, event_end_time = i.event_end_time, event_location = i.event_location,
                updated_by = $3, updated_at = LOCALTIMESTAMP
             FROM jsonb_populate_record(NULL::portal_apca_posts, $1) i WHERE p.id = $2",
        ).bind(Json(data)).bind(id).bind(actor).execute(&mut *tx).await?;
    } else {
        insert_post(&mut tx, actor, form.value("title"), data).await?;
    }
    tx.commit().await?;
    form.keep_uploads = true;
    if form.attachment.is_some()
        && let Some(path) = old["attachment_path"].as_str()
    {
        files::remove(&state.storage, path).await;
    }
    Ok(())
}

async fn insert_post(
    tx: &mut Transaction<'_, Postgres>,
    actor: i64,
    title: &str,
    data: Value,
) -> Result<(), sqlx::Error> {
    let slug = next_slug(tx, title).await?;
    sqlx::query(
        "INSERT INTO portal_apca_posts (
            section, sub_section, slug, title, summary, content, video_url, video_url_2, is_published, is_pinned, published_at,
            attachment_path, attachment_name, photos, qms_group, event_start_date, event_end_date,
            event_start_time, event_end_time, event_location, created_by, updated_by, created_at, updated_at
         )
         SELECT section, sub_section, $2, title, summary, content, video_url, video_url_2, is_published, is_pinned, CASE WHEN is_published THEN LOCALTIMESTAMP END,
                attachment_path, attachment_name, photos, qms_group, event_start_date, event_end_date,
                event_start_time, event_end_time, event_location, $3, $3, LOCALTIMESTAMP, LOCALTIMESTAMP
         FROM jsonb_populate_record(NULL::portal_apca_posts, $1)",
    ).bind(Json(data)).bind(slug).bind(actor).execute(&mut **tx).await?;
    Ok(())
}

fn slug_prefix(title: &str) -> String {
    let slug = title
        .split(|c: char| !c.is_ascii_alphanumeric())
        .filter(|word| !word.is_empty())
        .collect::<Vec<_>>()
        .join("-")
        .to_ascii_lowercase();
    if slug.is_empty() {
        "portal-apca".to_owned()
    } else {
        slug.get(..slug.len().min(235))
            .unwrap_or("portal-apca")
            .trim_end_matches('-')
            .to_owned()
    }
}

async fn next_slug(tx: &mut Transaction<'_, Postgres>, title: &str) -> Result<String, sqlx::Error> {
    let slug = slug_prefix(title);
    sqlx::query("SELECT pg_advisory_xact_lock(hashtext($1))")
        .bind(&slug)
        .execute(&mut **tx)
        .await?;
    let mut selected = slug.to_owned();
    let mut suffix = 2;
    while sqlx::query_scalar::<_, bool>(
        "SELECT EXISTS (SELECT 1 FROM portal_apca_posts WHERE slug = $1)",
    )
    .bind(&selected)
    .fetch_one(&mut **tx)
    .await?
    {
        selected = format!("{slug}-{suffix}");
        suffix += 1;
    }
    Ok(selected)
}

async fn remove(
    state: &AppState,
    id: i64,
    actor: i64,
    action: &str,
    photo_id: &str,
) -> Result<(), ApiError> {
    let mut tx = state.db.begin().await?;
    let old = lock(&mut tx, id).await?;
    let mut paths = Vec::new();
    if (action == "delete" || action == "remove_attachment")
        && let Some(path) = old["attachment_path"].as_str()
    {
        paths.push(path.to_owned());
    }
    match action {
        "delete" => {
            paths.extend(files::photos(&old).into_iter().map(|photo| photo.path));
            sqlx::query("DELETE FROM portal_apca_posts WHERE id = $1")
                .bind(id)
                .execute(&mut *tx)
                .await?;
        }
        "remove_attachment" => {
            sqlx::query(
                "UPDATE portal_apca_posts SET attachment_path = NULL, attachment_name = NULL,
                updated_at = LOCALTIMESTAMP, updated_by = $2 WHERE id = $1",
            )
            .bind(id)
            .bind(actor)
            .execute(&mut *tx)
            .await?;
        }
        "remove_photo" => {
            let mut photos = files::photos(&old);
            let position = photos
                .iter()
                .position(|photo| photo.id == photo_id)
                .ok_or(ApiError::Missing)?;
            paths.push(photos.remove(position).path);
            let photos = (!photos.is_empty()).then_some(Json(photos));
            sqlx::query("UPDATE portal_apca_posts SET photos = $2, updated_at = LOCALTIMESTAMP, updated_by = $3 WHERE id = $1")
                .bind(id).bind(photos).bind(actor).execute(&mut *tx).await?;
        }
        _ => return Err(ApiError::Status(StatusCode::BAD_REQUEST)),
    }
    tx.commit().await?;
    for path in paths {
        files::remove(&state.storage, &path).await;
    }
    Ok(())
}
