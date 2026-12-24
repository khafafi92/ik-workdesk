# Pencocokan invoice barang dan arsip ER

## Finance memeriksa tagihan barang

Di **Keuangan → Pembayaran PO**, buka PO barang dari PR. Untuk termin dengan syarat setelah penerimaan, Finance tetap dapat mencatat pembayaran sesuai aturan yang berlaku meski invoice menyusul. DP dan PO jasa tidak mengikuti pencocokan barang ini.

1. Jika statusnya **Menunggu invoice**, gunakan **Tambah invoice** saat berkas tersedia. Invoice yang diunggah saat penjadwalan atau pembayaran juga dapat diperiksa.
2. Buka dokumen invoice lalu pilih **Cocokkan invoice** pada termin terkait. Salin jumlah dan harga satuan sebelum pajak serta diskon untuk setiap barang yang ditagih. Gunakan mata uang PO. Kosongkan kedua kolom untuk baris yang tidak ditagih. WorkDesk tidak membaca isi PDF atau foto secara otomatis.
3. Pilih **Simpan pencocokan**. Periksa selisih di bawah baris terkait. Angka yang terlihat sebagai rincian tersimpan mengikuti pemeriksaan terakhir sampai perubahan disimpan lagi.
4. Jika ada kesalahan salin, perbaiki angka sesuai dokumen dan simpan kembali. Jika dokumen memang berbeda, pertahankan angka sebenarnya dan periksa bersama pengadaan atau gudang. Peringatan tidak mengubah stok, nominal termin maupun status pembayaran.

### Cara membaca hasil

| Kondisi | Cara memeriksa |
|---|---|
| Jumlah melebihi penerimaan | Untuk PO 10 unit, gudang menerima 2 unit dan invoice menagih 10 unit, selisihnya 8 unit. Jika 1,5 unit sudah ditagih dan invoice berikutnya memuat 1 unit, selisih terhadap penerimaan 2 unit adalah 0,5 unit. |
| Harga berbeda | Sistem menghitung harga satuan invoice dikurangi harga satuan PO tanpa toleransi. Nilai negatif berarti harga invoice lebih rendah. Periksa juga diskon, ongkos, pajak, dan nilai akhir secara terpisah. |
| Baris yang diisi sesuai | Jumlah yang diperiksa tidak melebihi pesanan atau penerimaan dan harga satuannya sama. Status ini hanya mencakup rincian yang diisi. Pastikan semua barang yang tertera di dokumen sudah diperiksa. |
| Nomor invoice sama | Verifikasi apakah satu invoice dibagi ke beberapa termin. Masukkan hanya jumlah yang dialokasikan ke masing-masing termin agar tidak menghitung barang dua kali. |
| Baris PO belum bisa diverifikasi | Periksa penawaran vendor, baris PR dan dokumen penerimaan secara manual. Jangan menyimpulkan jumlah diterima nol ketika tautan ke PR belum bisa ditentukan. |

Untuk termin yang sudah dibayar, perhitungan memakai penerimaan dan termin lain yang dibayar sampai tanggal pembayaran tersebut, termasuk hari yang sama. Untuk rencana, perhitungan memakai penerimaan sampai hari ini dan rincian termin aktif lain termasuk rencana. Hanya termin barang dengan syarat setelah penerimaan di PO yang sama dan selain DP yang ikut dihitung. Termin batal dikecualikan. Termin tanpa rincian ditandai dan belum menambah jumlah yang ditagih. Hasil dihitung ulang saat rincian PO dibuka. Setiap penyimpanan mencatat hasil saat pemeriksaan beserta identitas petugas dan waktu.

Jika satu transfer dipakai untuk beberapa termin, gunakan [pemeriksaan transfer gabungan](FINANCE-TRANSFER-GABUNGAN.md) untuk memeriksa nominal dan bukti transfer yang terkait.

## Pemohon dan pemeriksa membuka riwayat ER

Pada **Keuangan → Laporan Pengeluaran (ER)** KPMOG, buka dokumen. Di **Persetujuan online**, pilih **Rincian dan bukti** pada putaran yang ingin diperiksa. Periksa nominal, baris biaya, referensi PV jika ada, serta berkas yang dikirim pada putaran itu.

Saat ER dikembalikan, **Lepas** mengeluarkan bukti dari revisi aktif. Bukti tersebut tetap tersedia di putaran sebelumnya. Jika semua bukti dilepas, unggah bukti baru sebelum mengirim ulang. Lampiran draf yang belum pernah dikirim tetap dapat dihapus. Hak unduh mengikuti akses ke ER terkait.

Pengarsipan berlaku sejak fitur aktif. Untuk ER yang masih menunggu persetujuan saat pemasangan, sistem menyimpan data yang masih tersedia saat keputusan berikutnya. Riwayat yang sudah berubah dan berkas yang terhapus sebelum pemasangan tidak direkonstruksi.
