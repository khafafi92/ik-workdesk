# Rekonsiliasi transfer gabungan

Di **Keuangan → Pembayaran PO**, buka PO barang atau jasa. Bagian **Transfer gabungan** muncul ketika dua atau lebih termin yang sudah dibayar pada PO tersebut memiliki tanggal bayar, mata uang, dan referensi transfer yang sama. Huruf besar atau kecil serta spasi di awal dan akhir referensi diabaikan. Rencana dan termin batal tidak masuk perhitungan.

## Memeriksa bukti

1. Pilih **Periksa transfer**. Buka **Unduh bukti** pada setiap termin. Periksa referensi, tanggal, mata uang, rekening penerima, dan nominal terhadap dokumen bank.
2. Masukkan nominal seluruh transfer satu kali, tanpa pemisah ribuan. Contohnya, untuk Rp50 juta isi `50000000`. Jangan menjumlahkan nominal pada beberapa salinan bukti yang sama.
3. Bila perlu, catat penjelasan atau tindak lanjut. Pilih **Simpan pemeriksaan**. Hasilnya tersimpan meskipun ada selisih. Status pembayaran, tagihan, dan pemakaian anggaran tetap sama.
4. Untuk mengoreksi salah input, pilih **Periksa transfer** kembali dan simpan angka yang benar. **Riwayat pemeriksaan transfer** menyimpan hasil sebelumnya beserta waktu, pemeriksa, catatan dan alokasi tiap termin.

## Membaca hasil

Misalnya ada dua termin yang sudah dibayar sebesar Rp20 juta dan Rp30 juta.

| Nominal pada bukti | Total alokasi PO | Hasil dan tindak lanjut |
|---|---|---|
| Rp50 juta | Rp50 juta | Nominal sesuai. Tetap periksa penerima, referensi dan berkas. |
| Rp40 juta | Rp50 juta | Alokasi melebihi bukti Rp10 juta. Periksa apakah ada termin yang keliru menggunakan referensi ini. |
| Rp60 juta | Rp50 juta | Tersisa Rp10 juta pada PO ini. Periksa apakah ada termin lain atau alokasi di PO berbeda. |

Sebelum termin berikutnya disimpan, WorkDesk menampilkan proyeksi total alokasi dan sisa terhadap nominal transfer terakhir yang pernah diperiksa. Nilai negatif berarti alokasi akan melebihi nominal bukti yang diisi. Setelah termin tambahan dicatat, hasil sebelumnya diberi tanda **Alokasi berubah** sampai diperiksa ulang.

## Jika muncul peringatan

- **Berkas berbeda.** Bandingkan setiap bukti. Foto, scan, dan PDF bisa berbeda walau menampilkan transfer yang sama. Jika berkas hilang, pemeriksaan baru tidak dapat disimpan sampai bukti tersedia.
- **Rekening berbeda atau belum tercatat.** Periksa rekening pada bukti asli. WorkDesk memakai data rekening yang tersimpan saat pembayaran.
- **Pemeriksaan sudah berubah.** Buka kembali transfer dan baca riwayat terbaru sebelum menyimpan. Ini bisa terjadi ketika petugas lain menyimpan lebih dahulu.

WorkDesk membandingkan nominal yang diketik Finance dengan alokasi dalam satu PO. Perbandingan berkas hanya memeriksa apakah isinya identik saat pemeriksaan disimpan. Sistem tidak membaca nominal otomatis dari dokumen, memeriksa mutasi bank, atau menggabungkan alokasi antar-PO. Jika satu transfer mencakup PO lain, telusuri sisa secara manual dan catat referensi PO terkait.
