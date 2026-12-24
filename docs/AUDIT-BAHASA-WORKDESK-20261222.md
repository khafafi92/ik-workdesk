# Pemeriksaan bahasa WorkDesk • 22 Desember 2026

## Bahasa yang dipakai panel

Panel membaca pilihan bahasa akun melalui `SetWorkdeskLocale`. Bila pengguna belum memilih bahasa, panel memakai bahasa aplikasi. Pada instalasi lokal yang diperiksa, nilai bawaan adalah `en`. Pengaturan bahasa pengguna dan konfigurasi aplikasi tidak berubah.

Label, petunjuk, tombol, status dan pesan validasi perlu mengikuti bahasa aktif. Identitas orang, nama departemen, judul yang dimasukkan pengguna, nama berkas, kode, nomor dokumen dan isi riwayat tetap mengikuti sumber. Template resmi serta istilah penandatangan pada formulir dipertahankan. Nama jenis dokumen dari master masih dapat tampil dalam bahasa asal.

## Pemeriksaan ulang untuk petugas penerima

| Langkah | English | Bahasa Indonesia |
| --- | --- | --- |
| Lihat status PR/SR yang sudah dikirim di daftar nomor | Awaiting Receipt | Menunggu penerimaan |
| Buka antrean pengadaan HO | Request List | Daftar permintaan |
| Buka detail | Open Request | Buka permintaan |
| Periksa tombol penerimaan tanpa menekannya | Receive Request | Terima permintaan |
| Periksa tab penawaran | Vendors & Quotations | Vendor & penawaran |
| Periksa tab persyaratan vendor | Compliance | Legalitas |
| Buka data vendor | Vendor Directory | Master Vendor |

Tombol penerimaan mengikuti penugasan. Akun pemantau tidak menerima hak proses tambahan. Perubahan bahasa tidak boleh memindahkan pengajuan, mengganti penerima, atau mengubah status transaksi.

## Cakupan pemeriksaan

Pemindaian 183 templat Blade menghitung teks Indonesia yang tampak ditulis langsung pada simpul teks dan beberapa atribut. Teks yang sama dihitung sekali per berkas. Kolom berikut memuat jumlah kandidat yang perlu ditinjau. Sebagian merupakan isi formulir yang memang memakai bahasa Indonesia.

| Kelompok templat | Sebelum | Sesudah |
| --- | ---: | ---: |
| Pengadaan internal, dasbor PR/SR dan pengaturan | 364 | 0 |
| Keuangan dan pengaturan persetujuan keuangan | 92 | 92 |
| Presensi dan cuti | 40 | 40 |
| Asisten dan percakapan | 77 | 77 |
| Portal APCA dan pengelola konten | 57 | 57 |
| Portal vendor | 73 | 73 |
| Cetak dan lembar dokumen SCM | 36 | 36 |
| Perjalanan dinas | 3 | 3 |
| Halaman dan laporan lain | 25 | 25 |
| **Total** | **767** | **403** |

Setelah perubahan, 45 berkas masih memuat kandidat. Pemeriksaan ini tidak mencakup semua teks dinamis dari PHP atau JavaScript, seluruh kalimat bahasa Inggris saat akun berbahasa Indonesia, atau terjemahan isi dokumen. Angka nol berarti pemindai tidak menemukan kandidat dengan pola tersebut. Hasilnya tidak menjamin seluruh kalimat pada semua layar sudah diterjemahkan.

## Urutan tinjauan berikutnya

1. Periksa permintaan, pembayaran, dan pengaturan persetujuan Finance. Uji pilihan bahasa pada validasi, pemberitahuan dan tampilan kosong.
2. Periksa presensi, cuti, laporan, inventori, asisten dan percakapan dengan akun sesuai hak akses.
3. Tinjau Portal APCA, Portal Vendor dan berkas cetak secara terpisah. Pastikan bahasa yang diminta untuk audiens eksternal dan dokumen resmi sebelum mengubah templat.

## Verifikasi

- Rangkaian fitur SCM, dasbor PR/SR dan bahasa meluluskan 384 tes pada pemeriksaan menyeluruh. Setelah penyesuaian lanjutan, pengujian ulang mencakup 156 tes persetujuan, penerimaan dan bahasa serta 28 tes formulir Project, penomoran dan dasbor. Kelompok uji bertumpang tindih dengan pemeriksaan awal.
- Chrome membuka antrean, detail dan daftar vendor dengan akun penerima pada basis data SQLite uji. Semua tampilan merespons HTTP 200 dalam kedua bahasa. Pada lebar layar 375, 768, dan 1440 piksel, lebar halaman tidak melampaui layar. Tombol penerimaan dapat diberi fokus dan tidak tertutup. Pemeriksaan tampilan tidak menekan tombol tersebut.
- Laravel Pint dan pemeriksaan spasi Git lulus untuk berkas yang diperiksa.
