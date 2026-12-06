# OCR untuk Sumber Saya

Tanya Aku mengantrekan PDF yang memiliki halaman tanpa teks terbaca, juga PDF bergambar yang salah satu halamannya hanya berisi sedikit teks digital seperti judul atau nomor halaman. Worker membaca teks dalam gambar dengan OCRmyPDF bahasa Indonesia dan Inggris. File asli tetap berada di folder privat pengguna. Salinan PDF untuk ekstraksi hanya ada di dalam container sementara. Potongan teks dan nomor halaman masuk ke indeks pribadi setelah proses berhasil.

## Linux

Jalankan dari root IK WorkDesk dengan akun worker yang memiliki Podman rootless.

```sh
podman build -t localhost/ik-workdesk-ocr:1 services/tanya-aku-ocr
```

Set `TANYA_AKU_OCR_ENABLED=true` di konfigurasi Laravel. Terapkan migrasi Tanya Aku dan muat ulang cache konfigurasi jika dipakai. Jalankan perintah berikut melalui pengelola worker server. Gunakan nilai `DB_QUEUE_RETRY_AFTER` di atas 155 detik, misalnya nilai bawaan proyek 180 detik.

```sh
php artisan queue:work database --queue=tanya-aku-ocr --sleep=3 --tries=1 --timeout=155
```

## Windows dengan WSL

Set `TANYA_AKU_OCR_WSL` ke nama distro yang memiliki Podman rootless. Gunakan akun Windows yang sama untuk membangun image dan menjalankan worker. Dari root proyek, ganti `NAMA_DISTRO` sesuai instalasi.

```powershell
wsl -d NAMA_DISTRO -- sh services/tanya-aku-ocr/podman-wsl.sh build -t localhost/ik-workdesk-ocr:1 services/tanya-aku-ocr
.\services\tanya-aku-ocr\start-worker.ps1 -InstallAtLogon
```

Worker berjalan saat instalasi dan setiap kali akun yang sama masuk ke Windows. Untuk menonaktifkan mulai otomatis, hapus pintasan **IK WorkDesk - Tanya Aku OCR** dari folder Startup akun tersebut. Untuk menguji instalasi, set variabel lingkungan `TANYA_AKU_TEST_OCR=1` dan jalankan `php artisan test --filter=test_real_ocr_worker`. Tes memakai PDF sintetis, antrean database uji, dan respons penyedia AI simulasi.
