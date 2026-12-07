# Backend Rust Portal APCA

Rust merender halaman publik Portal APCA dan panel Kelola Konten, menjalankan query PostgreSQL, serta menyimpan dan mengirim foto maupun lampiran. Laravel menghubungkan URL portal dengan sesi, izin akses, dan perlindungan formulir WorkDesk. Konten memakai tabel serta penyimpanan privat yang sudah digunakan oleh Portal APCA.

## Menjalankan

Dari root IK WorkDesk, kompilasi dan mulai service.

```sh
cargo build --locked --manifest-path services/portal-apca-rust/Cargo.toml
php artisan portal-apca:serve-rust
```

Perintah Artisan memakai koneksi PostgreSQL dari konfigurasi Laravel dan menurunkan token internal dari `APP_KEY`. Alamat default adalah `127.0.0.1:8792`. Semua endpoint internal memerlukan token tersebut.

Untuk pengembangan lokal dengan aset frontend yang sudah dibangun, jalankan `composer dev:portal` dari root WorkDesk setelah kompilasi Rust. Perintah ini memulai server Laravel dan Portal APCA bersama-sama serta mencoba menyalakan kembali proses yang berhenti hingga tiga kali. Jika keduanya sudah berjalan, hentikan proses yang lama sebelum menggunakan perintah ini.

Setel variabel berikut pada instance Laravel yang melayani Portal APCA setelah service berjalan.

```dotenv
PORTAL_APCA_RUST_ENABLED=true
PORTAL_APCA_RUST_PAGES=true
PORTAL_APCA_RUST_URL=http://127.0.0.1:8792
```

URL publik `/portal-apca` dan panel `/portal-apca/kelola` dilayani oleh Rust. Tautan Filament lama `/panel/portal-apca-manage` meneruskan editor ke alamat panel yang baru. Jika konfigurasi Laravel dikache, bangun ulang cache setelah mengubah variabel. Untuk instance produksi, kompilasi dengan `cargo build --locked --release --manifest-path services/portal-apca-rust/Cargo.toml` dan jalankan `php artisan portal-apca:serve-rust --release` di bawah pengelola proses pada host Laravel.

Service memerlukan migrasi Portal APCA yang sudah ada. `PORTAL_APCA_RUST_PAGES=false` memilih render Blade dan editor Filament dengan backend data Rust. `PORTAL_APCA_RUST_ENABLED=false` memilih implementasi Laravel.
