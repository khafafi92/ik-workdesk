use crate::{ApiError, AppState, catalog, store};
use axum::{
    extract::{Path, Query, State},
    http::{HeaderMap, StatusCode, header},
    response::{Html, IntoResponse, Response},
};
use base64::{Engine, engine::general_purpose::STANDARD};
use chrono::{Datelike, NaiveDate, Weekday};
use minijinja::Environment;
use percent_encoding::{AsciiSet, NON_ALPHANUMERIC, utf8_percent_encode};
use serde::{Deserialize, Serialize};
use serde_json::{Value, json};
use std::collections::BTreeSet;
use url::form_urlencoded;

pub const HOME: &str = "/portal-apca";
pub const MANAGE: &str = "/portal-apca/kelola";
const URL_SEGMENT: &AsciiSet = &NON_ALPHANUMERIC.remove(b'-').remove(b'_').remove(b'.');

#[derive(Deserialize, Serialize)]
pub struct Viewer {
    pub id: Option<i64>,
    pub name: Option<String>,
    pub can_manage: bool,
    pub csrf: String,
    pub app_name: String,
}

impl Viewer {
    pub fn from_headers(headers: &HeaderMap) -> Result<Self, ApiError> {
        headers
            .get("x-portal-context")
            .and_then(|value| STANDARD.decode(value.as_bytes()).ok())
            .and_then(|data| serde_json::from_slice(&data).ok())
            .ok_or(ApiError::Status(StatusCode::BAD_REQUEST))
    }

    pub fn manager(&self) -> Result<i64, ApiError> {
        self.id
            .filter(|_| self.can_manage)
            .ok_or(ApiError::Status(StatusCode::FORBIDDEN))
    }
}

pub fn templates() -> Result<Environment<'static>, minijinja::Error> {
    let mut env = Environment::new();
    for (name, source) in [
        ("layout.html", include_str!("../templates/layout.html")),
        ("feed.html", include_str!("../templates/feed.html")),
        (
            "about.html",
            include_str!("../../../resources/views/portal-apca/about.html"),
        ),
        (
            "marketing-tools.html",
            include_str!("../../../resources/views/portal-apca/marketing-tools.html"),
        ),
        ("article.html", include_str!("../templates/article.html")),
        (
            "components.html",
            include_str!("../templates/components.html"),
        ),
        ("admin.html", include_str!("../templates/admin.html")),
        ("confirm.html", include_str!("../templates/confirm.html")),
    ] {
        env.add_template(name, source)?;
    }
    Ok(env)
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn html_templates_escape_untrusted_values() {
        let mut env = templates().unwrap();
        env.add_template("security-test.html", "{{ value }}")
            .unwrap();
        let html = env
            .get_template("security-test.html")
            .unwrap()
            .render(json!({ "value": "<img src=x onerror=alert(1)>" }))
            .unwrap();
        assert_eq!(html, "&lt;img src=x onerror=alert(1)&gt;");
    }

    #[test]
    fn tips_list_shows_the_attachment_name_or_publication_date() {
        let env = templates().unwrap();
        let html = env.get_template("feed.html").unwrap().render(json!({
            "viewer": {}, "sidebar": {}, "tips": true, "heading": catalog::TIPS.1,
            "posts": [
                post_view(json!({"slug": "tips-pdf", "title": "Tips PDF", "attachment_name": "tips.pdf",
                    "attachment_path": "files/tips.pdf"})),
                post_view(json!({"slug": "tips-teks", "title": "Tips & trik", "published_at": "2026-12-16"}))
            ]
        })).unwrap();
        assert!(html.contains("pa-tips-list"));
        assert!(html.contains("Tips PDF<small>tips.pdf</small>"));
        assert!(html.contains("Tips &amp; trik<small>16 Dec 2026</small>"));
        assert_eq!(html.matches(">Detail</span>").count(), 2);
        assert!(!html.contains("pa-news-thumb"));
    }
}

pub fn render(
    state: &AppState,
    template: &str,
    viewer: &Viewer,
    mut data: Value,
) -> Result<Response, ApiError> {
    data["viewer"] = json!(viewer);
    data["year"] = json!(chrono::Utc::now().year());
    data["home_url"] = json!(HOME);
    data["manage_url"] = if data["tips"] == true {
        json!(tips_editor_url())
    } else {
        json!(MANAGE)
    };
    let html = state.templates.get_template(template)?.render(data)?;
    let mut response = Html(html).into_response();
    response.headers_mut().insert(
        header::CACHE_CONTROL,
        header::HeaderValue::from_static("private, no-store"),
    );
    Ok(response)
}

pub fn tips_editor_url() -> String {
    query_url(MANAGE, &[("section", "pojok_serba_serbi"), ("sub", catalog::TIPS.0)])
}

#[derive(Default, Deserialize)]
pub struct FeedQuery {
    pub section: Option<String>,
    #[serde(rename = "sub")]
    pub subsection: Option<String>,
    pub q: Option<String>,
    pub dokumen: Option<String>,
    pub umum: Option<String>,
    pub page: Option<i64>,
}

impl FeedQuery {
    fn params(&self) -> Vec<(&str, &str)> {
        [
            ("sub", self.subsection.as_deref()),
            ("q", self.q.as_deref()),
            ("dokumen", self.dokumen.as_deref()),
            ("umum", self.umum.as_deref()),
        ]
        .into_iter()
        .filter_map(|(key, value)| value.map(|value| (key, value)))
        .collect()
    }
}

pub async fn feed(
    State(state): State<AppState>,
    headers: HeaderMap,
    Query(query): Query<FeedQuery>,
) -> Result<Response, ApiError> {
    let viewer = Viewer::from_headers(&headers)?;
    let section = query.section.as_deref().unwrap_or_default();
    let section_title = catalog::label(catalog::SECTIONS, section);
    if !section.is_empty() && section_title.is_none() {
        return Err(ApiError::Missing);
    }
    let raw_sub = query.subsection.as_deref().unwrap_or_default();
    let subsection = catalog::subsections(section)
        .into_iter()
        .find(|item| item.key == raw_sub);
    let (gallery_root, gallery_title) = match section {
        "hse" => ("gallery_hse", "Galeri HSE"),
        "pojok_serba_serbi" => (catalog::PHOTO_GALLERY, "Photo Gallery"),
        _ => ("", ""),
    };
    let sub = if section == "pojok_serba_serbi" && raw_sub == gallery_root {
        raw_sub
    } else {
        subsection.as_ref().map(|item| item.key.as_str()).unwrap_or_default()
    };
    let search = query.q.as_deref().unwrap_or_default().trim();
    let page = query.page.unwrap_or(1).max(1);
    let docs = query.dokumen.as_deref() == Some("1");
    let general = sub == "gallery_hse" && query.umum.as_deref() == Some("1");
    let schedule = sub == catalog::SCHEDULE;
    let tips = section == "pojok_serba_serbi" && sub == catalog::TIPS.0;
    let categories = catalog::gallery_categories(section);
    let gallery_category = catalog::label(categories, sub);
    let gallery_root_selected = !sub.is_empty() && sub == gallery_root;
    let gallery = gallery_root_selected || gallery_category.is_some();
    let overview = gallery_root_selected && !general && search.is_empty() && !docs && page == 1;
    let home = section.is_empty() && search.is_empty() && !docs && page == 1;
    let data = store::feed(
        &state.db,
        store::FeedInput {
            section: (!section.is_empty()).then(|| section.to_owned()),
            subsection: (!sub.is_empty()).then(|| sub.to_owned()),
            subsection_prefix: !general && matches!(sub, "info_hse" | "gallery_hse"),
            documents_only: docs,
            search: search.to_owned(),
            schedule,
            gallery: overview,
            page,
        },
    )
    .await?;
    let mut posts = data.posts.into_iter().map(post_view).collect::<Vec<_>>();
    let lead = if home && !posts.is_empty() {
        Some(posts.remove(0))
    } else {
        None
    };
    let highlights: Vec<_> = if home {
        posts.drain(..posts.len().min(3)).collect()
    } else {
        Vec::new()
    };
    let heading = if docs {
        "Dokumen & Lampiran".to_owned()
    } else if general {
        "Dokumentasi Umum".to_owned()
    } else if gallery_root_selected {
        gallery_title.to_owned()
    } else if let Some(label) = gallery_category {
        label.to_owned()
    } else if schedule {
        "Jadwal Pemeriksaan Kesehatan".to_owned()
    } else if tips {
        catalog::TIPS.1.to_owned()
    } else if section == "qms" && !sub.is_empty() {
        let label = &subsection.as_ref().unwrap().label;
        label.rsplit(" · ").next().unwrap_or(label).to_owned()
    } else if let Some(item) = subsection.as_ref() {
        format!("{} · {}", section_title.unwrap_or_default(), item.label)
    } else {
        section_title
            .unwrap_or("Berita & Informasi Terbaru")
            .to_owned()
    };
    let source = section_url(section);
    let params = query.params();
    let pagination = if overview {
        Value::Null
    } else {
        paginate(&source, &params, page, data.total, 10)
    };
    let groups = if overview {
        categories.iter().filter_map(|&(key, label)| {
            let albums: Vec<_> = data.gallery_albums.get(key).into_iter().flatten().cloned().map(post_view).collect();
            if key == "gallery_hse" && albums.is_empty() { return None; }
            let media = albums.iter().filter_map(|post| post["media"].as_array()).flatten().take(3).cloned().collect::<Vec<_>>();
            let url = category_url(section, key) + if key == "gallery_hse" { "&umum=1" } else { "" };
            Some(json!({"key": key, "label": label, "albums": albums, "media": media, "url": url}))
        }).collect::<Vec<_>>()
    } else {
        Vec::new()
    };
    let qms = if section == "qms" {
        qms_navigation(sub, &posts)
    } else {
        Value::Null
    };
    render(
        &state,
        "feed.html",
        &viewer,
        json!({
            "title": if section.is_empty() { "Portal Apca Group" } else { &heading },
            "section": section, "section_title": section_title, "section_url": source,
            "sub": sub, "sub_filter": sub, "search": search, "docs": docs, "general": general,
            "show_about": section == "about_portal" && search.is_empty() && !docs,
            "show_marketing": section == "marketing_tools" && sub.is_empty() && search.is_empty() && !docs && page == 1,
            "gallery": gallery, "overview": overview, "gallery_groups": groups, "schedule": schedule, "tips": tips,
            "gallery_back": (gallery && (!gallery_root_selected || general)).then(|| category_url(section, gallery_root)),
            "gallery_title": gallery_title,
            "heading": heading, "lead": lead, "highlights": highlights, "posts": posts, "qms": qms,
            "pagination": pagination, "sidebar": sidebar(data.sidebar), "nav": navigation(section, sub),
        }),
    )
}

pub async fn article(
    State(state): State<AppState>,
    headers: HeaderMap,
    Path(slug): Path<String>,
) -> Result<Response, ApiError> {
    let viewer = Viewer::from_headers(&headers)?;
    let article = store::article(&state.db, &slug, viewer.can_manage)
        .await?
        .ok_or(ApiError::Missing)?;
    let post = post_view(article.post);
    let section = text(&post, "section");
    let sub = text(&post, "sub_section");
    render(
        &state,
        "article.html",
        &viewer,
        json!({
            "title": post["title"], "post": post, "author": article.author, "article_page": true,
            "tips": section == "pojok_serba_serbi" && sub == catalog::TIPS.0,
            "section": section, "section_url": section_url(section), "section_title": post["section_label"],
            "search": "", "related": article.related.into_iter().map(post_view).collect::<Vec<_>>(),
            "sidebar": sidebar(article.sidebar), "nav": navigation(section, sub),
        }),
    )
}

fn qms_navigation(sub: &str, posts: &[Value]) -> Value {
    let company = if sub.ends_with("_kpmog") {
        "kpmog"
    } else {
        "apca"
    };
    let mut types = vec![
        json!({"label": "Semua dokumen", "url": section_url("qms"), "current": sub.is_empty()}),
    ];
    let mut companies = Vec::new();
    for &(key, label, short) in catalog::QMS_TYPES {
        let target = format!("{key}_{company}");
        let selected = target == sub;
        types.push(
            json!({"label": label, "url": category_url("qms", &target), "current": selected}),
        );
        if selected {
            companies = catalog::qms_companies(key, short)
                .iter()
                .map(|item| {
                    json!({
                        "label": if item.key.ends_with("_kpmog") { "KPMOG" } else { "APCA" },
                        "url": category_url("qms", &item.key), "current": item.key == sub,
                    })
                })
                .collect();
        }
    }
    let groups = if matches!(sub, "instruksi_kerja_apca" | "instruksi_kerja_kpmog") {
        if posts.is_empty() {
            Vec::new()
        } else {
            vec![json!({"items": posts})]
        }
    } else {
        catalog::QMS_GROUPS
            .iter()
            .copied()
            .chain([("umum", "Umum")])
            .filter_map(|(key, label)| {
                let items: Vec<_> = posts
                    .iter()
                    .filter(|post| post["qms_group"].as_str().unwrap_or("umum") == key)
                    .collect();
                (!items.is_empty()).then(|| json!({"key": key, "label": label, "items": items}))
            })
            .collect()
    };
    json!({"types": types, "companies": companies, "groups": groups})
}

#[cfg(test)]
mod qms_tests {
    use super::*;

    #[test]
    fn work_instruction_pages_list_documents_without_group_headings() {
        let posts = [
            json!({"title": "IKR-001"}),
            json!({"title": "IKR-002", "qms_group": "mutu"}),
        ];
        for section in ["instruksi_kerja_apca", "instruksi_kerja_kpmog"] {
            let navigation = qms_navigation(section, &posts);
            assert_eq!(navigation["groups"], json!([{"items": posts}]));
            assert_eq!(qms_navigation(section, &[])["groups"], json!([]));
        }
        let navigation = qms_navigation("pedoman_apca", &posts);
        assert_eq!(navigation["groups"][0]["label"], "Mutu");
        assert_eq!(navigation["groups"][1]["label"], "Umum");
    }
}

fn navigation(section: &str, sub: &str) -> Vec<Value> {
    catalog::SECTIONS.iter().map(|&(key, label)| {
        let menus = catalog::menus(key).into_iter().map(|mut menu| {
            if let Some(items) = menu["items"].as_array_mut() {
                for item in items {
                    let item_key = text(item, "key");
                    let url = category_url(key, item_key);
                    let current = item_key == sub;
                    item["url"] = json!(url);
                    item["current"] = json!(current);
                }
            } else {
                let menu_key = text(&menu, "key");
                let current = menu_key == sub
                    || (menu_key == "gallery_hse" && sub.starts_with("gallery_hse_"))
                    || (menu_key == catalog::PHOTO_GALLERY && catalog::supports_video_link(key, sub));
                menu["url"] = json!(category_url(key, menu_key));
                menu["current"] = json!(current);
            }
            menu
        }).collect::<Vec<_>>();
        json!({"key": key, "label": label, "url": section_url(key), "current": key == section, "menus": menus})
    }).collect()
}

fn sidebar(sidebar: store::Sidebar) -> Value {
    json!({
        "counts": sidebar.section_counts,
        "popular": sidebar.popular.into_iter().map(post_view).collect::<Vec<_>>(),
        "documents": sidebar.documents.into_iter().map(post_view).collect::<Vec<_>>(),
    })
}

pub fn text<'a>(value: &'a Value, key: &str) -> &'a str {
    value[key].as_str().unwrap_or_default()
}

pub fn encoded(value: &str) -> String {
    utf8_percent_encode(value, URL_SEGMENT).to_string()
}

pub fn section_url(section: &str) -> String {
    if section.is_empty() {
        HOME.to_owned()
    } else {
        format!("{HOME}/bagian/{}", encoded(section))
    }
}

fn category_url(section: &str, sub: &str) -> String {
    let path = section_url(section);
    if sub.is_empty() {
        path
    } else {
        query_url(&path, &[("sub", sub)])
    }
}

pub fn query_url(path: &str, params: &[(&str, &str)]) -> String {
    let query = form_urlencoded::Serializer::new(String::new())
        .extend_pairs(params.iter().copied())
        .finish();
    if query.is_empty() {
        path.to_owned()
    } else {
        format!("{path}?{query}")
    }
}

pub fn paginate(
    path: &str,
    params: &[(&str, &str)],
    current: i64,
    total: i64,
    per_page: i64,
) -> Value {
    let last = total.saturating_add(per_page - 1) / per_page;
    if last < 2 {
        return Value::Null;
    }
    let page_url = |page: i64| {
        let value = page.to_string();
        let mut params = params.to_vec();
        params.push(("page", &value));
        query_url(path, &params)
    };
    let mut pages = Vec::new();
    let mut previous = 0;
    for page in BTreeSet::from([
        1,
        last,
        current.saturating_sub(1),
        current,
        current.saturating_add(1),
    ]) {
        if page < 1 || page > last {
            continue;
        }
        if page > previous + 1 {
            pages.push(Value::Null);
        }
        pages.push(json!({"number": page, "url": page_url(page), "current": page == current}));
        previous = page;
    }
    json!({"pages": pages, "previous": (current > 1).then(|| page_url(current - 1)), "next": (current < last).then(|| page_url(current + 1))})
}

fn linked_video(link: Option<&str>, content: &str, anchor: &str) -> (Option<Value>, bool) {
    let candidate = link.unwrap_or_else(|| content.trim());
    if let Some(id) = catalog::youtube_id(candidate) {
        return (Some(json!({
            "anchor": anchor, "url": format!("https://www.youtube.com/watch?v={id}"),
            "embed": format!("https://www.youtube-nocookie.com/embed/{id}?autoplay=1&playsinline=1"),
            "thumbnail": format!("https://i.ytimg.com/vi/{id}/hqdefault.jpg"), "provider": "YouTube",
        })), catalog::youtube_id(content.trim()).as_deref() == Some(id.as_str()));
    }
    if let Some((id, resource_key)) = catalog::drive_file(candidate) {
        let base = format!("https://drive.google.com/file/d/{id}");
        let query = resource_key.as_ref().map(|key| format!("?resourcekey={key}")).unwrap_or_default();
        let thumbnail_key = resource_key.map(|key| format!("&resourcekey={key}")).unwrap_or_default();
        return (Some(json!({
            "anchor": anchor, "url": format!("{base}/view{query}"), "embed": format!("{base}/preview{query}"),
            "thumbnail": format!("https://drive.google.com/thumbnail?id={id}&sz=w640{thumbnail_key}"), "provider": "Google Drive",
        })), content.trim() == candidate);
    }

    (link.map(|url| json!({"anchor": anchor, "url": url})), false)
}

pub fn post_view(mut post: Value) -> Value {
    let section = text(&post, "section");
    let sub = text(&post, "sub_section");
    let post_url = format!("{HOME}/artikel/{}", encoded(text(&post, "slug")));
    let content = text(&post, "content");
    let mut display_content = content;
    let mut videos = Vec::new();
    if catalog::supports_video_link(section, sub) {
        let first = catalog::video_link(section, sub, text(&post, "video_url"));
        let (primary, hide_content) = linked_video(first, content, "video");
        if hide_content {
            display_content = "";
        }
        videos.extend(primary);
        let second = catalog::video_link(section, sub, text(&post, "video_url_2"));
        if let Some(additional) = linked_video(second, "", "video-2").0
            && !videos.iter().any(|video| video["url"] == additional["url"])
        {
            videos.push(additional);
        }
    }
    let primary = videos.first().unwrap_or(&Value::Null);
    let attachment = !text(&post, "attachment_path").is_empty();
    let attachment_name = text(&post, "attachment_name");
    let kind = if attachment {
        let filename = if attachment_name.is_empty() {
            text(&post, "attachment_path")
        } else {
            attachment_name
        };
        match filename
            .rsplit('.')
            .next()
            .unwrap_or_default()
            .to_ascii_lowercase()
            .as_str()
        {
            "jpg" | "jpeg" | "png" | "webp" | "gif" => "image",
            "mp4" | "webm" | "mov" | "m4v" => "video",
            "pdf" => "pdf",
            _ => "file",
        }
    } else {
        ""
    };
    let inline_url = format!("{post_url}/lampiran?inline=1");
    let section_label = catalog::label(catalog::SECTIONS, section)
        .unwrap_or(section)
        .to_owned();
    let sub_label = catalog::subsections(section)
        .into_iter()
        .find(|item| item.key == sub)
        .map(|item| item.label)
        .unwrap_or(sub.to_owned());
    let photo_items: Vec<_> = post["photos"].as_array().into_iter().flatten().filter(|photo| !text(photo, "id").is_empty()).map(|photo| json!({
        "id": photo["id"], "name": photo["name"], "url": format!("{post_url}/foto/{}", encoded(text(photo, "id"))),
        "album_url": post_url, "kind": "image",
    })).collect();
    let cover = if let Some(photo) = photo_items.first() {
        text(photo, "url").to_owned()
    } else if kind == "image" {
        inline_url.clone()
    } else {
        format!(
            "/img/portal-apca/{}.svg",
            if catalog::label(catalog::SECTIONS, section).is_some() {
                section
            } else {
                "news"
            }
        )
    };
    let thumbnail = primary["thumbnail"].as_str().unwrap_or(&cover).to_owned();
    let mut media = photo_items.clone();
    if matches!(kind, "image" | "video") {
        media.push(
            json!({"kind": kind, "url": inline_url, "album_url": post_url, "name": post["title"]}),
        );
    }
    for (index, video) in videos.iter().enumerate() {
        let url = if video["embed"].is_string() {
            format!("{post_url}#{}", text(video, "anchor"))
        } else {
            text(video, "url").to_owned()
        };
        let number = if videos.len() > 1 { format!(" {}", index + 1) } else { String::new() };
        media.push(json!({"kind": "linked_video", "url": url, "album_url": post_url,
            "thumbnail": video["thumbnail"].as_str().unwrap_or(&cover), "cover": cover,
            "name": format!("Tonton video{number} {}", text(&post, "title"))}));
    }
    let published = post["published_at"]
        .as_str()
        .or_else(|| post["created_at"].as_str())
        .unwrap_or_default();
    let date = parse_date(published)
        .map(|date| date.format("%d %b %Y").to_string())
        .unwrap_or_default();
    let time = published.get(11..16).unwrap_or_default();
    let date_time = format!("{date} {time}").trim().to_owned();
    let details = (section == "hse" && sub == catalog::SCHEDULE)
        .then(|| event(&post))
        .flatten();
    let section_href = section_url(section);
    let category_href = category_url(section, sub);
    let summary = excerpt(display_content);
    let article_content = json!(display_content);
    let lead_excerpt = shorten(&summary, 220);
    let excerpt = shorten(&summary, 170);
    post["url"] = json!(post_url);
    post["section_url"] = json!(section_href);
    post["section_label"] = json!(section_label);
    post["category_url"] = json!(category_href);
    post["video_link"] = primary["url"].clone();
    post["video_embed"] = primary["embed"].clone();
    post["video_provider"] = primary["provider"].clone();
    post["video_thumbnail"] = primary["thumbnail"].clone();
    post["video_anchor"] = primary["anchor"].clone();
    post["videos"] = json!(videos);
    post["cover"] = json!(cover);
    post["article_content"] = article_content;
    post["sub_label"] = json!(sub_label);
    post["date"] = json!(date);
    post["date_time"] = json!(date_time);
    post["attachment_kind"] = json!(kind);
    post["download_url"] = json!(format!("{post_url}/lampiran"));
    post["inline_url"] = json!(inline_url);
    post["thumbnail"] = json!(thumbnail);
    post["media"] = json!(media);
    post["photo_items"] = json!(photo_items);
    post["event"] = json!(details);
    post["excerpt"] = json!(excerpt);
    post["lead_excerpt"] = json!(lead_excerpt);
    post
}

#[cfg(test)]
mod video_tests {
    use super::*;

    #[test]
    fn youtube_links_render_video_thumbnails_and_play_controls() {
        let env = templates().unwrap();
        for url in [
            "https://www.youtube.com/watch?v=hiQLx99jIB4",
            "https://youtu.be/hiQLx99jIB4?si=example",
            "https://www.youtube.com/shorts/hiQLx99jIB4",
        ] {
            let post = post_view(
                json!({ "section": "pojok_serba_serbi", "sub_section": "gallery_other_event", "title": "Bola", "content": url }),
            );
            assert_eq!(post["video_provider"], "YouTube");
            assert_eq!(
                post["thumbnail"],
                "https://i.ytimg.com/vi/hiQLx99jIB4/hqdefault.jpg"
            );
            assert_eq!(post["article_content"], "");
            let html = env
                .get_template("article.html")
                .unwrap()
                .render(json!({ "post": post, "viewer": {}, "sidebar": {} }))
                .unwrap();
            assert!(html.contains("data-pa-video-embed="));
            assert!(html.contains("youtube-nocookie.com&#x2f;embed&#x2f;hiQLx99jIB4"));
            assert!(html.contains("Buka di YouTube"));
        }
        assert!(
            catalog::youtube_id("https://youtube.com.example.test/watch?v=hiQLx99jIB4").is_none()
        );
        assert!(catalog::youtube_id("https://youtu.be/hiQLx99jIB4-ab").is_none());
        let post =
            post_view(json!({ "section": "news", "content": "https://youtu.be/hiQLx99jIB4" }));
        assert!(post["video_embed"].is_null());
        assert_eq!(post["article_content"], "https://youtu.be/hiQLx99jIB4");
    }

    #[test]
    fn google_drive_file_links_render_preview_and_keep_the_resource_key() {
        let post = post_view(
            json!({ "section": "pojok_serba_serbi", "sub_section": "gallery_project", "title": "Video Drive",
            "content": "https://drive.google.com/file/d/abc-123_def/view?usp=sharing&resourcekey=0-test" }),
        );
        assert_eq!(post["video_provider"], "Google Drive");
        assert_eq!(
            post["thumbnail"],
            "https://drive.google.com/thumbnail?id=abc-123_def&sz=w640&resourcekey=0-test"
        );
        assert_eq!(
            post["video_embed"],
            "https://drive.google.com/file/d/abc-123_def/preview?resourcekey=0-test"
        );
        assert_eq!(post["article_content"], "");
        assert!(
            catalog::drive_file("https://drive.google.com.example.test/file/d/abc/view").is_none()
        );
        assert!(catalog::drive_file("https://drive.google.com/drive/folders/abc").is_none());
    }
}

fn excerpt(content: &str) -> String {
    let mut text = String::new();
    let mut inside_tag = false;
    for character in content.chars() {
        match character {
            '<' => inside_tag = true,
            '>' if inside_tag => inside_tag = false,
            _ if !inside_tag => text.push(character),
            _ => {}
        }
    }
    text
}

fn shorten(text: &str, limit: usize) -> String {
    let mut characters = text.trim().chars();
    let mut excerpt: String = characters.by_ref().take(limit).collect();
    if characters.next().is_some() {
        excerpt.push('…');
    }
    excerpt
}

fn parse_date(value: &str) -> Option<NaiveDate> {
    NaiveDate::parse_from_str(value.get(..10)?, "%Y-%m-%d").ok()
}

fn date_id(date: NaiveDate) -> String {
    let day = match date.weekday() {
        Weekday::Mon => "Senin",
        Weekday::Tue => "Selasa",
        Weekday::Wed => "Rabu",
        Weekday::Thu => "Kamis",
        Weekday::Fri => "Jumat",
        Weekday::Sat => "Sabtu",
        Weekday::Sun => "Minggu",
    };
    let months = [
        "Januari",
        "Februari",
        "Maret",
        "April",
        "Mei",
        "Juni",
        "Juli",
        "Agustus",
        "September",
        "Oktober",
        "November",
        "Desember",
    ];
    format!(
        "{day}, {} {} {}",
        date.day(),
        months[date.month0() as usize],
        date.year()
    )
}

fn event(post: &Value) -> Option<Value> {
    let start = parse_date(text(post, "event_start_date"))?;
    let end = parse_date(text(post, "event_end_date")).filter(|end| *end != start);
    let short_months = [
        "Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des",
    ];
    let start_time: String = text(post, "event_start_time").chars().take(5).collect();
    let end_time: String = text(post, "event_end_time").chars().take(5).collect();
    Some(json!({
        "day": start.format("%d").to_string(), "month_year": format!("{} {}", short_months[start.month0() as usize], start.year()),
        "start": start.to_string(), "start_label": date_id(start),
        "end": end.map(|end| end.to_string()), "end_label": end.map(date_id),
        "time": format!("{start_time}–{end_time} WIB"), "location": post["event_location"],
    }))
}
