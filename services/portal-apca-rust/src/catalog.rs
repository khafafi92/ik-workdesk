use serde::Serialize;
use serde_json::{Value, json};

pub const SCHEDULE: &str = "info_hse_jadwal_pemeriksaan";
pub const SECTIONS: &[(&str, &str)] = &[
    ("project_info", "Project Info"),
    ("news", "News"),
    ("hse", "HSE"),
    ("qms", "QMS"),
    ("marketing_tools", "Marketing Tools"),
    ("about_portal", "About Portal"),
    ("pojok_serba_serbi", "Pojok Serba Serbi"),
];

pub const GALLERIES: &[(&str, &str)] = &[
    ("gallery_hse_fire_drill", "Fire Drill"),
    ("gallery_hse_safety_induction", "Safety Induction"),
    ("gallery_hse_donor_darah", "Donor Darah"),
    ("gallery_hse_hse_award", "HSE Award"),
    ("gallery_hse_inspeksi_k3", "Inspeksi K3"),
    ("gallery_hse_pemeriksaan_bulanan", "Pemeriksaan Bulanan"),
    ("gallery_hse_training_apar", "Training APAR"),
    ("gallery_hse_toolbox_meeting", "Toolbox Meeting"),
    ("gallery_hse_training_hydrant", "Training Hydrant"),
    ("gallery_hse", "Dokumentasi Umum"),
];

pub const QMS_GROUPS: &[(&str, &str)] = &[
    ("k3l", "K3L"),
    ("konstruksi", "Konstruksi"),
    ("mutu", "Mutu"),
];

pub const QMS_TYPES: &[(&str, &str, &str)] = &[
    ("pedoman", "Pedoman", "Pedoman"),
    ("prosedur", "Prosedur Perusahaan", "Prosedur"),
    ("instruksi_kerja", "Instruksi Kerja", "Instruksi Kerja"),
    ("kebijakan", "Kebijakan Perusahaan", "Kebijakan"),
    ("form", "Formulir", "Form"),
];

const PROJECT: &[(&str, &str)] = &[
    ("project_apca", "Project APCA"),
    ("project_kpmog", "Project KPMOG"),
];
const HSE_INFO: &[(&str, &str)] = &[
    ("info_hse", "Semua Info HSE"),
    (SCHEDULE, "Jadwal Pemeriksaan Karyawan"),
    ("info_hse_donor_darah", "Surat Instruksi Aksi Donor Darah"),
    ("info_hse_program", "Program HSE"),
];
pub const PHOTO_GALLERY: &str = "photo_gallery";
pub const OTHER_GALLERY: &[(&str, &str)] = &[
    ("gallery_other_event", "Other Event"),
    ("gallery_project", "Project"),
];

pub fn gallery_categories(section: &str) -> &'static [(&'static str, &'static str)] {
    match section {
        "hse" => GALLERIES,
        "pojok_serba_serbi" => OTHER_GALLERY,
        _ => &[],
    }
}

pub fn supports_video_link(section: &str, sub: &str) -> bool {
    section == "pojok_serba_serbi" && label(OTHER_GALLERY, sub).is_some()
}

pub fn supports_documents(section: &str, sub: &str) -> bool {
    section == "qms" || (section == "pojok_serba_serbi" && sub == TIPS.0)
}

pub fn video_link<'a>(section: &str, sub: &str, value: &'a str) -> Option<&'a str> {
    if !supports_video_link(section, sub)
        || value.len() > 2048
        || value.contains(|character: char| character.is_whitespace() || character.is_control())
    {
        return None;
    }
    let (scheme, _) = value.split_once("://")?;
    let url = url::Url::parse(value).ok()?;
    (scheme.eq_ignore_ascii_case(url.scheme())
        && matches!(url.scheme(), "http" | "https")
        && url.has_host())
    .then_some(value)
}

pub fn youtube_id(value: &str) -> Option<String> {
    let url = url::Url::parse(value).ok()?;
    if !matches!(url.scheme(), "http" | "https")
        || !value.contains("://")
        || value.contains(|character: char| character.is_whitespace() || character.is_control())
    {
        return None;
    }
    let mut path = url.path_segments()?;
    let page = path.next()?;
    let id = match url.host_str()? {
        "youtu.be" | "www.youtu.be" => page.to_owned(),
        "youtube.com"
        | "www.youtube.com"
        | "m.youtube.com"
        | "youtube-nocookie.com"
        | "www.youtube-nocookie.com" => match page {
            "watch" => url
                .query_pairs()
                .find(|(key, _)| key == "v")?
                .1
                .into_owned(),
            "shorts" | "live" | "embed" => path.next()?.to_owned(),
            _ => return None,
        },
        _ => return None,
    };
    (id.len() == 11
        && id
            .bytes()
            .all(|byte| byte.is_ascii_alphanumeric() || matches!(byte, b'_' | b'-')))
    .then_some(id)
}

pub fn drive_file(value: &str) -> Option<(String, Option<String>)> {
    let url = url::Url::parse(value).ok()?;
    if !matches!(url.scheme(), "http" | "https")
        || url.host_str() != Some("drive.google.com")
        || !value.contains("://")
        || value.contains(|character: char| character.is_whitespace() || character.is_control())
    {
        return None;
    }

    let query = |name| {
        url.query_pairs()
            .find(|(key, _)| key == name)
            .map(|(_, value)| value.into_owned())
    };
    let path: Vec<_> = url
        .path()
        .trim_end_matches('/')
        .split('/')
        .skip(1)
        .collect();
    let id = match path.as_slice() {
        ["file", "d", id] | ["file", "d", id, "view" | "preview"] => (*id).to_owned(),
        ["open" | "uc"] => query("id")?,
        _ => return None,
    };
    let valid_identifier = |value: &str| {
        !value.is_empty()
            && value.len() <= 128
            && value
                .bytes()
                .all(|byte| byte.is_ascii_alphanumeric() || matches!(byte, b'_' | b'-'))
    };

    valid_identifier(&id).then(|| (id, query("resourcekey").filter(|key| valid_identifier(key))))
}

pub const TIPS: (&str, &str) = ("informasi_tips", "Informasi & Tips Menarik");
const MARKETING_TOOLS: &[(&str, &str)] = &[
    ("company_kpmog", "KPMOG General Company"),
    ("company_apca", "APCA General Company"),
    (
        "steel_guide",
        "Manual Guide Penggunaan Marketing Tools Steel Solution",
    ),
    ("steel_solution", "MT Steel Solution"),
];

#[derive(Serialize)]
pub struct OptionLabel {
    pub key: String,
    pub label: String,
}

impl OptionLabel {
    fn new(key: impl Into<String>, label: impl Into<String>) -> Self {
        Self {
            key: key.into(),
            label: label.into(),
        }
    }
}

pub fn label<'a>(values: &'a [(&str, &'a str)], key: &str) -> Option<&'a str> {
    values
        .iter()
        .find_map(|(value, label)| (*value == key).then_some(*label))
}

pub fn options(values: &[(&str, &str)]) -> Vec<OptionLabel> {
    values
        .iter()
        .map(|&(key, title)| OptionLabel::new(key, title))
        .collect()
}

pub fn qms_companies(key: &str, short_label: &str) -> Vec<OptionLabel> {
    ["apca", "kpmog"]
        .into_iter()
        .map(|company| {
            OptionLabel::new(
                format!("{key}_{company}"),
                format!("{short_label} {}", company.to_uppercase()),
            )
        })
        .collect()
}

pub fn subsections(section: &str) -> Vec<OptionLabel> {
    match section {
        "project_info" => options(PROJECT),
        "marketing_tools" => options(MARKETING_TOOLS),
        "hse" => HSE_INFO
            .iter()
            .map(|&(key, label)| {
                OptionLabel::new(
                    key,
                    if key == "info_hse" {
                        "Info HSE (Umum)".to_owned()
                    } else {
                        format!("Info HSE · {label}")
                    },
                )
            })
            .chain(options(GALLERIES))
            .collect(),
        "qms" => QMS_TYPES
            .iter()
            .flat_map(|&(key, label, short)| {
                qms_companies(key, short).into_iter().map(move |company| {
                    OptionLabel::new(company.key, format!("{label} · {}", company.label))
                })
            })
            .collect(),
        "pojok_serba_serbi" => std::iter::once(OptionLabel::new(TIPS.0, TIPS.1))
            .chain(
                OTHER_GALLERY
                    .iter()
                    .map(|&(key, label)| OptionLabel::new(key, format!("Photo Gallery · {label}"))),
            )
            .collect(),
        _ => Vec::new(),
    }
}

pub fn menus(section: &str) -> Vec<Value> {
    match section {
        "project_info" => options(PROJECT)
            .into_iter()
            .map(|item| json!(item))
            .collect(),
        "hse" => vec![
            json!({"label": "Info HSE", "items": options(HSE_INFO)}),
            json!(OptionLabel::new("gallery_hse", "Galeri HSE")),
        ],
        "qms" => QMS_TYPES
            .iter()
            .map(|&(key, label, short)| json!({"label": label, "items": qms_companies(key, short)}))
            .collect(),
        "pojok_serba_serbi" => vec![
            json!(OptionLabel::new(TIPS.0, TIPS.1)),
            json!(OptionLabel::new(PHOTO_GALLERY, "Photo Gallery")),
        ],
        _ => Vec::new(),
    }
}
