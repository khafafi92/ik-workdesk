# Master Approval PR/SR dan CBE

Di **SCM > Pengaturan > Master Approval**, pilih **Dokumen persetujuan** satu kali di bagian atas. Pilih **PR dan SR** jika kedua dokumen mengikuti aturan yang sama, atau **PR** maupun **SR** untuk satu jenis dokumen. Pilihan **SPD dan LPJ**, **SPD**, dan **LPJ** bekerja dengan cara yang sama. PV dan ER KPMOG tetap memakai satu master.

Saat memilih **Edit**, periksa jenis dokumen yang muncul otomatis di atas. Untuk memakai pejabat yang sama pada jenis dokumen lain dalam kelompok itu, pilih **Salin**, ganti pilihan dokumen, lalu simpan. Daftar tetap menampilkan aturan gabungan dan aturan per jenis agar mudah dibandingkan.

Pilihan yang terlihat mengikuti hak akses. Pengaturan SCM dan Finance memerlukan izin `scm.configure`. Pengaturan SPD dan LPJ memerlukan izin `travel.configure`.

## Penerimaan PR dan SR setelah persetujuan

Buka **Pengadaan → SCM → Pengaturan → Master Penerima Pengadaan**. Pengelola dengan izin `scm.configure` dapat mengatur satu baris untuk setiap kombinasi perusahaan dan jenis kebutuhan. Pilih penerima dan atasan yang berbeda, centang **Aktif**, lalu simpan baris tersebut. Aturan ini berlaku untuk PR dan SR dari semua departemen.

| Jenis kebutuhan | Izin yang diperlukan kedua akun | Menu penerima |
| --- | --- | --- |
| HO APCA atau KPMOG | Purchasing Officer (HO KPMOG/APCA) | Purchasing Officer / Head Office Procurement |
| Project KPMOG | Pengadaan Project KPMOG | SCM / Project Procurement |
| Project APCA | Pengadaan Project APCA | SCM / Project Procurement |

Berikan izin yang sesuai di User Management sebelum memilih nama. Izin lama `scm.process` juga memenuhi syarat. Tidak perlu menambahkan departemen pengaju. Hanya penerima yang dapat menekan **Terima**. Atasan dapat membuka dan memantau PR/SR. Penetapan atasan di sini tidak menambahkan tahap persetujuan.

- Perubahan langsung berlaku pada PR/SR yang menunggu penerimaan. Pemohon tidak perlu mengulang tanda tangan atau mengajukan kembali.
- Baris yang disimpan nonaktif menahan penerimaan sampai diaktifkan. Jika cakupan belum pernah disimpan, aturan departemen lama tetap berlaku.
- Saat diterima, sistem mencatat PIC dan atasannya. Perubahan master berikutnya tidak memindahkan pengadaan tersebut. Dokumen yang sudah diterima sebelum fitur ini dipasang tetap menggunakan akses sebelumnya.
- Status menunggu penerimaan berarti PR/SR sudah disetujui. PO dibuat pada tahap berikutnya dalam proses pengadaan.

## Nama pemohon

**Semua pemohon** mempertahankan aturan lama. Gunakan satu aturan jika semua orang mengikuti jalur yang sama. Misalnya, untuk PR KPMOG departemen Project dengan kebutuhan HO, tetapkan Rahadian pada **Acknowledged by** dan Lenaldy pada **Approved by**. Jika tidak ada tahap lain dan tidak berlaku eskalasi nominal, Merista akan melalui Rahadian lalu Lenaldy. Jika Rahadian mengajukan sendiri, sistem melewati Acknowledged by dan meneruskan PR ke Lenaldy.

Jika pengguna tertentu memerlukan jalur berbeda, pilih **Salin** pada baris PR/SR atau SPD/LPJ, pilih **Nama pemohon**, sesuaikan pejabat, lalu simpan. Pada Payment Request, Reimbursement, atau PV/ER, pilih departemen dan nama sebelum mengisi pejabat. Pilihan tersebut membuka aturan yang sesuai atau formulir baru. Menghapus aturan per nama membuat pengajuan berikutnya kembali memakai aturan lain yang cocok, jika tersedia.

Sistem memakai pemohon yang tercantum di dokumen meskipun orang lain menyiapkan draf. Aturan per nama didahulukan dari aturan umum untuk cakupan yang cocok. Pada tingkat pemohon yang sama, aturan satu jenis dokumen mengalahkan aturan gabungan. Di Finance, aturan satu departemen mengalahkan Semua departemen pada tingkat pemohon yang sama.

PV dan ER KPMOG memakai satu master. Jika pemohon juga Acknowledged by, tahap itu dilewati dan Approved by tetap wajib. SPD/LPJ tetap memerlukan tiga pejabat berbeda. Penambahan aturan tidak mengalihkan persetujuan yang sedang berjalan.

## Pemetaan aturan

Bagian berikut membahas pilihan PR/SR. Untuk CBE, lihat [Aturan dokumen CBE](#aturan-dokumen-cbe).

Setelah memilih dokumen, isi perusahaan, divisi/departemen, jenis kebutuhan **HO atau Project**, dan nama pemohon. Untuk pemohon yang sama, aturan khusus PR atau SR didahulukan dari aturan bersama pada perusahaan, divisi, dan jenis kebutuhan yang sama. Project tidak menggunakan aturan HO sebagai cadangan jika master Project belum ada.

Penandatangan dipilih dari akun aktif:

- Persetujuan SPV, bila diperlukan, berlangsung di sistem sebelum Acknowledged by.
- Acknowledged by dapat diisi Manager/atasan yang ditetapkan.
- Crosschecked by dapat dikosongkan, dibuat wajib, opsional, atau wajib hanya pada pengajuan di atas Rp5 juta.
- Approved by wajib diisi. Bila penandatangan untuk pengajuan di atas Rp5 juta berbeda, aktifkan pilihannya dan isi penandatangan tambahan tersebut.

Contoh sesuai arahan pengguna:

| Kebutuhan | Pembuat | Acknowledged by | Crosschecked by | Approved by |
| --- | --- | --- | --- | --- |
| Project | Merista | Manager yang ditetapkan | Kosong | COO II |
| HO, aturan awal tanpa eskalasi | Staf | Manager yang ditetapkan | CBO, opsional | CBO |
| HO, aturan awal di atas Rp5 juta | Staf | Manager yang ditetapkan | CBO, wajib | COO yang ditetapkan |

Penetapan contoh Project perlu akun Manager dan COO II yang benar-benar aktif. Nama pada contoh tidak membuat akun atau tanda tangan percobaan di server produksi.

Untuk HO, admin mengatur **Wajibkan persetujuan CBO** pada setiap master. Aturan lama dan formulir baru mengaktifkan pilihan ini secara bawaan. Jika aktif, pilih CBO pada **Approved by** atau **Crosschecked by**. Jika pejabat lain menjadi pemberi persetujuan akhir, CBO wajib memeriksa pengajuan meskipun ketentuan pemeriksaan umumnya opsional.

Untuk alur langsung dari atasan ke COO, buka **Edit** pada baris yang sesuai, hapus centang **Wajibkan persetujuan CBO**, pilih atasan pada **Acknowledged by**, kosongkan **Crosschecked by**, lalu pilih COO pada **Approved by**. Periksa pengaturan di atas Rp5 juta sebelum menyimpan. Menghapus centang tetap mempertahankan penandatangan yang terisi. Jika **Crosschecked by** terisi, ketentuan pemeriksaan yang dipilih tetap berlaku.

Jenis kebutuhan Project tetap tidak mengizinkan CBO sebagai penandatangan. Departemen Project dapat memiliki aturan HO tersendiri.

Master menjadi acuan nama penandatangan. Struktur Employee tetap menjelaskan jabatan dan hubungan atasan; pemetaan tersebut tidak mengganti penandatangan yang telah dipilih dalam master baru. Jabatan/level akses juga tidak memberikan hak melihat semua pengajuan. Pejabat hanya mendapat akses ke permintaan yang ditugaskan kepadanya.

## Membuat dan mengubah master

1. Pilih perusahaan, divisi, HO/Project, dan jenis form.
2. Isi penandatangan sesuai kewenangan divisi. Biarkan Crosschecked by kosong jika tidak diperlukan.
3. Simpan master approval.
4. Gunakan **Edit** untuk mengubah penandatangan. Untuk perusahaan/divisi/jenis kebutuhan/form yang berbeda, gunakan **Salin** atau **Master baru**.

Cakupan aturan tidak dipindahkan ketika sedang mengedit. Salin membuat draft konfigurasi baru yang tetap harus disimpan; salinan tidak langsung mengganti aturan lain. Master yang sudah ada tidak ditimpa oleh penyimpanan draft baru dengan cakupan sama. Perubahan bersamaan oleh pengelola lain ditolak dengan pesan agar master dibuka ulang.

## Pemakaian pada PR/SR

Pembuat memilih **Jenis kebutuhan: HO atau Project** pada panel alur persetujuan di luar lembar formulir. Nama penandatangan ditampilkan dari master yang sesuai. Setelah menyimpan dan menandatangani Requested by, pembuat menekan tombol pengajuan sesuai jenis kebutuhan.

Form PR/SR tetap menggunakan susunan Excel dan empat kolom tanda tangan: Requested by, Acknowledged by, Crosschecked by, Approved by. Tidak ditambahkan kolom Project, SPV, atau persetujuan lainnya ke kertas. SPV tercatat pada riwayat sistem. Crosschecked by yang tidak dipakai tidak memiliki penugasan dan tampil kosong pada kertas.

### Keputusan dan pengajuan ulang PR/SR

Di **Procurement → Settings → Master Approval**, pilih **PR/SR** dan edit aturan sesuai perusahaan, departemen, jenis kebutuhan, dan dokumen. Setiap tahap memiliki satu baris. Pilih nama pejabat lalu pilih kewenangan di sebelahnya. Saat nama dikosongkan, pilihan kewenangan pada baris itu nonaktif. Hanya tahap yang memiliki pejabat yang digunakan.

Contoh alur dua tahap memakai nama manager di baris **Acknowledged by** dan nama COO di baris **Approved by**. Pilih **Minta revisi atau tolak** pada kedua baris jika keduanya berwenang. Kosongkan SPV dan Crosschecked by bila tidak diperlukan. Jika ada pejabat berbeda untuk nilai di atas Rp5 juta, kewenangannya mengikuti baris Approved by.

| Pilihan | Tindakan saat giliran pejabat |
| --- | --- |
| Minta revisi | Meminta pembuat melengkapi atau memperbaiki pengajuan. Status menjadi **Perlu revisi**. |
| Tolak | Menyatakan pengajuan saat ini tidak disetujui. Status menjadi **Ditolak**. |
| Minta revisi atau tolak | Pejabat dapat memilih salah satu keputusan di atas. |

Tanda tangan tetap tersedia. Pemeriksaan opsional tetap dapat dilewati sesuai aturan. Pengaturan awal setiap tahap adalah **Minta revisi**. Sistem menyimpan nama pejabat dan hak keputusannya saat submit. Mengubah master tidak mengubah putaran yang sedang berjalan. Superuser tetap terikat pada urutan dan pilihan keputusan tahap aktif. Sistem mencatat akun pelaksana dan penugasan asli.

Untuk revisi atau penolakan, isi alasan 10–3.000 karakter. Penolakan memerlukan konfirmasi di layar. Keduanya mengakhiri putaran, membatalkan tahap yang masih menunggu, dan mengembalikan dokumen ke pembuat. Pengadaan belum dapat memprosesnya. Pembuat dapat memeriksa alasan, mengedit, menandatangani, dan mengajukan ulang dengan nomor yang sama. Putaran baru memakai master terbaru. Riwayat keputusan dan tanda tangan sebelumnya tetap tersimpan.

#### Uji dengan dokumen percobaan

1. Pilih **Minta revisi atau tolak** pada Acknowledged by dan Approved by, lalu simpan. Ajukan PR percobaan dengan dua pejabat berbeda.
2. Periksa bahwa pejabat kedua belum bisa mengambil keputusan. Pada akun pejabat pertama, coba alasan pendek. Sistem harus meminta setidaknya 10 karakter.
3. Minta revisi dengan alasan lengkap. Pada akun pembuat, filter **Perlu revisi** dan periksa alasan. Perbaiki, tanda tangani, lalu ajukan ulang.
4. Pejabat pertama menandatangani. Pejabat kedua memilih **Tolak pengajuan** dan mengonfirmasi. Periksa filter **Ditolak**, nomor yang sama, dan riwayat kedua putaran.
5. Ubah hak penolakan di master, ajukan ulang, lalu periksa tombol sesuai pilihan baru. Setelah seluruh tanda tangan lengkap, pastikan permintaan masuk antrean tim pengadaan.

Mengubah jenis kebutuhan melalui Edit draft menghapus tanda tangan pembuat yang aktif, seperti perubahan isi draft lainnya. Setelah memilih jenis yang benar, pembuat perlu menandatangani kembali. Jenis kebutuhan dan penandatangan tidak dapat diubah melalui manipulasi state tampilan setelah pengajuan.

## Migrasi konfigurasi sebelumnya

Migrasi `2026_10_27_110000_create_scm_approval_policies.php` menambahkan `need_type` pada permintaan dan tabel master approval. Permintaan lama mempertahankan nilai HO sesuai alur aplikasi sebelumnya; pengajuan Project dipilih secara eksplisit oleh pembuat. Aturan atasan/CBO/COO lama disalin sebagai master HO bersama PR dan SR dengan nama penandatangan, versi, dan aturan nominal awal yang sama.

Field teknis lama `approval_scope` dipertahankan untuk kompatibilitas alur dokumen empat kolom. Pemilihan kebijakan HO/Project menggunakan `need_type`, sehingga Project tidak ditentukan dari teks nomor formulir, nama departemen, ataupun posisi karyawan saja.

Tabel permintaan, langkah approval, tanda tangan, nomor, vendor, CBE, role, dan izin lama tidak ditulis ulang oleh migrasi. Definisi master yang sudah diedit melalui pengaturan baru tidak ditimpa oleh pembaruan konfigurasi API lama. Rollback yang menghapus data master baru/Project yang sudah digunakan ditolak.

Untuk instalasi yang belum memiliki field struktur Employee, migrasi `2026_10_27_100000_add_employee_reporting_structure.php` juga diperlukan. Data jabatan dan atasan yang belum dipetakan tetap kosong sampai ditetapkan.

## Aturan dokumen CBE

Diperbarui 29 Oktober 2026. Setelah migrasi `2026_10_28_100000_create_scm_cbe_approvals.php` diterapkan, buka **SCM > Pengaturan > Master Approval**, lalu pilih **Dokumen persetujuan: CBE**.

1. Pilih perusahaan APCA atau KPMOG.
2. Isi **Acknowledged By: Meyfi**, **Crosschecked By: Dipta**, dan **Approved By: Lenaldy** dengan akun aktif yang benar.
3. Tekan **Simpan master approval**. Gunakan **Edit** pada baris perusahaan untuk perubahan berikutnya. Jika pengelola lain sudah menyimpan perubahan, buka ulang master sebelum menyimpan lagi.
4. Siapkan aturan perusahaan lain bila digunakan. CBE mengikuti perusahaan PR/SR, tanpa pilihan HO/Project atau divisi pada aturan CBE. Ganti **Dokumen persetujuan** kembali ke PR/SR untuk mengatur persetujuan permintaan.

Prepared By mengikuti akun SCM yang menandatangani dan mengajukan CBE; Imam menjadi Prepared By ketika Imam sendiri yang melaksanakan langkah itu. Jika Meyfi yang menyiapkan dan menandatangani, Prepared By menjadi Meyfi. Pembuat tetap mengikuti izin proses SCM; tidak dibatasi berdasarkan nama akun.

Tiga pejabat pada master tetap harus berbeda. Jika akun Prepared By sama dengan Acknowledged By pada master, tahap Acknowledged By otomatis berstatus Dilewati dan tidak diberi tanda tangan, nama penandatangan, atau tanggal tanda tangan. Crosschecked By dan Approved By tetap wajib ditandatangani akun yang ditugaskan. Akun Prepared By tidak boleh merangkap Crosschecked By atau Approved By. Sistem mencatat alasan melewati Acknowledged By dan akun pengaju pada audit.

| Pengaju CBE | Prepared By | Acknowledged By | Crosschecked By | Approved By |
|---|---|---|---|---|
| Imam | Imam | Meyfi | Dipta / pejabat pada master | Lenaldy / pejabat pada master |
| Meyfi | Meyfi | Dilewati | Dipta / pejabat pada master | Lenaldy / pejabat pada master |

Setiap akun menyimpan gambar TTD sendiri lewat tautan profil pada form/persetujuan. SCM memeriksa draft kemudian memilih **Tanda tangani dan ajukan CBE**. CBE menjadi final dan isi perbandingannya terkunci. Penandatangan membuka **Permintaan > Persetujuan**, memilih **CBE**, memeriksa dokumen, lalu menandatangani berurutan sesuai giliran. Nama, tanggal dan versi gambar TTD disimpan pada tindakan masing-masing akun. Pengumpulan legalitas menunggu semua tanda tangan wajib selesai, termasuk apabila Acknowledged By dilewati karena pengaju sudah menandatangani Prepared By.

Mengubah master tidak mengganti penugasan CBE yang sedang berjalan. Mengganti gambar profil tidak mengubah tanda tangan dokumen yang sudah ditandatangani. CBE lama tidak diberi TTD otomatis. CBE final lama yang belum masuk legalitas dan belum mempunyai penugasan dapat diajukan secara eksplisit oleh akun SCM pembuat aslinya, dengan harga dan snapshot tetap terkunci.

Langkah pengguna lengkap, termasuk vendor dan penanganan pesan kesalahan, tersedia di [panduan SCM](SCM.md#panduan-penggunaan-langkah-demi-langkah).
