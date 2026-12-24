# Pembayaran bertahap untuk PO jasa

Pemohon mencatat progres pekerjaan di **Permintaan → SR → Penerimaan Jasa**. Finance menyusun jadwal dan mencatat pembayaran di **Keuangan → Pembayaran PO**. Petugas pengadaan mengunggah scan PO bertanda tangan sebelum Finance menyusun jadwal.

## Contoh PO Rp100 juta

Ini contoh pembagian sesuai kontrak. WorkDesk tidak menetapkan persentase baku.

| Tahap | Progres minimal | Porsi dari nilai PO | Nominal termin | Total setelah dibayar |
|---|---:|---:|---:|---:|
| DP | Belum diperlukan | 20% | Rp20 juta | Rp20 juta |
| Termin pertama | 50% | 30% | Rp30 juta | Rp50 juta |
| Termin kedua | 70% | 20% | Rp20 juta | Rp70 juta |
| Pelunasan | 100% | Sisa 30% | Rp30 juta | Rp100 juta |

Progres menunjukkan bagian pekerjaan yang sudah selesai secara kumulatif. Porsi pembayaran menentukan berapa yang dibayar **pada termin itu saja**. Kedua angka mengikuti kesepakatan masing-masing PO.

## Finance menyusun jadwal

1. Buka PO jasa. Pilih **Uang muka (DP)**, **Termin**, atau **Pelunasan**. Jadwal dapat dibuat sebelum laporan pekerjaan tersedia.
2. Untuk termin bertahap, isi **Progres pekerjaan minimal (%)** sesuai kontrak. Misalnya, masukkan 70 jika pekerjaan harus sudah mencapai 70%.
3. Isi **Porsi pembayaran dari nilai PO (%)** untuk menghitung nominal. Jika nilai PO Rp100 juta dan porsi bayar 20%, nominalnya Rp20 juta. Kosongkan porsi untuk memasukkan nominal langsung. Persentase dalam keterangan SR tidak dipakai untuk menghitung pembayaran.
4. Untuk pelunasan, sistem menyarankan sisa yang belum dijadwalkan setelah memperhitungkan termin terbayar dan rencana aktif. Total termin aktif dan terbayar tidak boleh melebihi nilai PO.

## Pemohon melaporkan progres

1. Pada SR terkait, masukkan tanggal dan referensi BAST atau laporan pekerjaan. Salin persentase kumulatif sesuai dokumen. Contohnya, jika laporan sebelumnya 50% dan laporan baru 70%, masukkan **70**.
2. Lampirkan PDF, JPG, atau PNG hingga 10 MB. Persentase mendukung dua angka desimal. Tanggal laporan tidak boleh sebelum PO, sebelum laporan progres sebelumnya, atau setelah hari ini. Progres berikutnya harus lebih tinggi.
3. Jika hanya melaporkan progres, kosongkan kolom jumlah jasa. Jika ada jumlah yang baru diterima, isi tambahan jumlah untuk setiap baris terkait. Untuk 100%, seluruh jumlah pada setiap baris harus sudah diterima paling lambat pada tanggal laporan, termasuk yang diterima saat menyimpan laporan tersebut. Penerimaan bertanggal lebih akhir tidak ikut dihitung. Jika seluruh jumlah telah diterima sebelumnya, unggah laporan tanpa mengulang jumlahnya.
4. Periksa persentase, tanggal dan berkas sebelum menyimpan. Laporan progres juga tercatat dalam riwayat penerimaan. Setelah laporan pertama, isi PO dan penggantian scan terkunci serta PO tidak dapat dibatalkan. Petugas berwenang masih dapat mengunggah scan pertama jika belum ada pembayaran.

## Pemohon mengoreksi laporan

1. Buka **Permintaan → SR → Penerimaan Jasa** dan pilih **Koreksi laporan progres terakhir**. Tombol tersedia bagi pemohon yang berhak selama laporan progres terakhir belum dipakai untuk pembayaran. Jika sudah dipakai, hubungi Finance untuk rekonsiliasi.
2. Periksa tanggal dan referensi. Isi persentase yang benar, alasan koreksi dan lampiran, lalu pilih **Simpan koreksi**. Jumlah jasa yang pernah diterima tetap sama. Gunakan penerimaan terpisah jika ada sisa jasa yang belum dicatat.
3. Progres dan tanggal koreksi boleh kembali ke nilai laporan sebelumnya yang masih berlaku. Misalnya, jika progres 50% disusul salah input 70%, koreksi laporan kedua ke 50%. Termin yang mensyaratkan 70% kembali tertahan sampai ada laporan yang memenuhi syarat. Laporan baru di luar koreksi tetap harus menaikkan progres.
4. Riwayat menyimpan kedua versi. Pemeriksa dapat menelusuri alasan, pengguna, waktu koreksi dan bukti. Finance hanya dapat memakai versi yang masih berlaku untuk pembayaran baru.

Ketika melaporkan atau mengoreksi progres, WorkDesk membandingkan isi berkas dengan lampiran penerimaan pada PO yang sama. Nama berkas boleh berbeda. Jika muncul peringatan, periksa dokumen yang disebut. Pilih bukti lain bila persentase tidak sesuai. Jika berkas memang mendukung angka tersebut, centang konfirmasi lalu simpan kembali. Perbandingan berkas identik tidak membaca angka di dalam dokumen atau memverifikasi tanda tangan.

## Finance mencatat pembayaran

- DP dapat dibayar lebih awal. Untuk termin progres, sistem mencari laporan PO yang sama dengan progres minimal sesuai termin dan tanggal laporan paling lambat pada tanggal pembayaran. Pelunasan memerlukan laporan 100%. Untuk setiap laporan 100% yang menjadi dasar pembayaran baru, Finance memeriksa kembali kelengkapan jumlah pada tanggal laporan, termasuk laporan yang tersimpan sebelum perubahan ini. Bukti transfer tetap diperlukan.
- Untuk PO barang (PR) dengan syarat setelah penerimaan, minimal satu penerimaan pada PO tersebut harus bertanggal sama dengan atau lebih awal dari tanggal pembayaran. Periksa juga jumlah yang ditagih terhadap jumlah barang yang diterima.
- Buka dokumen terkait dan cocokkan isi, nilai, serta rekening penerima. Sistem memeriksa angka yang dimasukkan pemohon dan keberadaan berkas. Petugas memeriksa kebenaran isi dokumen. Tautan laporan yang dipakai tersimpan di riwayat termin.
- Jika satu transfer Rp50 juta melunasi dua termin Rp20 juta dan Rp30 juta, masukkan referensi dan tanggal yang sama. Saat mengisi termin kedua, periksa apakah total Rp50 juta cocok dengan bukti. Bila bukti hanya Rp20 juta, hentikan dan periksa kembali transaksi pertama. Peringatan tidak menolak pembayaran secara otomatis.
- Untuk dua termin terbayar atau lebih pada PO, tanggal, mata uang dan referensi yang sama, pilih **Periksa transfer**. Masukkan nominal bukti satu kali. Saat menyimpan pemeriksaan, WorkDesk membandingkan total alokasi dan menandai berkas yang tidak identik. Ikuti [panduan rekonsiliasi transfer gabungan](FINANCE-TRANSFER-GABUNGAN.md).

## Termin sebelum pembaruan

Riwayat pembayaran tetap utuh. Untuk termin SR lama yang belum dibayar dan belum memiliki syarat progres, WorkDesk menggunakan laporan selesai 100%. Jika kontrak mengizinkan pembayaran lebih awal, Finance dapat membatalkan termin yang belum dibayar dan menjadwalkan ulang sesuai kesepakatan. Termin lama yang mensyaratkan penerimaan barang pada SR harus dibatalkan dan dibuat ulang. Masukkan alasan pembatalan agar riwayatnya dapat ditelusuri.
