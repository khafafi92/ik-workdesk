<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\PortalApcaPost;
use App\Models\User;
use Illuminate\Database\Seeder;

class PortalApcaSeeder extends Seeder
{
    public function run(): void
    {
        Permission::firstOrCreate(
            ['code' => 'portal.apca.manage'],
            ['name' => 'Kelola konten Portal APCA', 'module' => 'Portal APCA', 'is_active' => true],
        );

        $authorId = User::query()->where('is_admin', true)->value('id')
            ?? User::query()->value('id');

        $posts = [
            [
                'section' => 'news',
                'slug' => 'peluncuran-portal-apca-terintegrasi-ik-workdesk',
                'title' => 'Peluncuran Portal APCA Terintegrasi di Ekosistem IK-WorkDesk',
                'summary' => 'Portal informasi internal APCA kini tersedia langsung melalui IK-WorkDesk dengan navigasi terpadu untuk Project Info, HSE, QMS, dan Marketing Tools.',
                'content' => "Portal APCA kini resmi terintegrasi di dalam ekosistem IK-WorkDesk sehingga seluruh karyawan dapat mengakses informasi perusahaan, pembaruan proyek, pedoman HSE/QMS, serta materi pemasaran dari satu pintu.\n\nPengelolaan konten dilakukan langsung melalui menu Kelola Portal APCA di panel WorkDesk tanpa ketergantungan plugin pihak ketiga.\n\nUntuk pembaruan atau pengajuan konten baru, silakan menghubungi tim Admin/Document Control atau login ke panel WorkDesk.",
                'is_published' => true,
                'is_pinned' => true,
                'published_at' => now()->subDays(1),
            ],
            [
                'section' => 'news',
                'slug' => 'jadwal-koordinasi-bulanan-operasi-engineering-2026',
                'title' => 'Jadwal Rapat Koordinasi Bulanan Operasi & Engineering',
                'summary' => 'Agenda evaluasi progres proyek, kesiapan sumber daya, serta pemenuhan target HSE dan QMS bulan berjalan.',
                'content' => "Rapat koordinasi bulanan Operasi dan Engineering dilaksanakan setiap minggu pertama awal bulan.\n\nPoin pembahasan utama:\n1. Evaluasi progres milestone proyek aktif.\n2. Tindak lanjut temuan HSE dan inspeksi lapangan.\n3. Kesiapan dokumen QMS dan audit internal.",
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(3),
            ],
            [
                'section' => 'project_info',
                'sub_section' => 'project_apca',
                'slug' => 'ringkasan-status-proyek-aktif-apca-2026',
                'title' => 'Ringkasan Status Proyek Aktif APCA 2026',
                'summary' => 'Ikhtisar proyek engineering, pengadaan, dan layanan teknis yang sedang berjalan beserta penanggung jawab masing-masing.',
                'content' => "Halaman ini memuat ringkasan proyek aktif APCA Tirta Engineering tahun berjalan.\n\nSetiap koordinator proyek diharapkan memastikan nomor proyek, jadwal pengadaan (PR/SR/PO), dan pelaporan progres selalu selaras dengan data di modul Pengadaan & Anggaran IK-WorkDesk.",
                'is_published' => true,
                'is_pinned' => true,
                'published_at' => now()->subDays(2),
            ],
            [
                'section' => 'project_info',
                'sub_section' => 'project_kpmog',
                'slug' => 'standar-penomoran-dokumen-proyek-epc',
                'title' => 'Standar Penomoran & Arsip Dokumen Proyek KPMOG',
                'summary' => 'Acuan kode proyek, surat menyurat, dan pengarsipan dokumen teknis untuk tim proyek.',
                'content' => 'Seluruh surat proyek, permintaan pembelian (PR), permintaan jasa (SR), dan dokumen serah terima wajib menggunakan kode proyek resmi yang terdaftar pada Master Project Numbering di IK-WorkDesk.',
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(5),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'info_hse_jadwal_pemeriksaan',
                'slug' => 'jadwal-pemeriksaan-kesehatan-karyawan-mcu',
                'title' => 'Jadwal Pemeriksaan Kesehatan Karyawan (MCU)',
                'summary' => 'Informasi jadwal pemeriksaan kesehatan berkala (Medical Check-Up) bagi seluruh karyawan APCA dan KPMOG.',
                'content' => "Jadwal pemeriksaan kesehatan karyawan (Medical Check-Up / MCU) diperbarui secara berkala oleh tim HSE & HR.\n\nPastikan seluruh peserta:\n1. Hadir sesuai jadwal dan lokasi klinik/site yang ditentukan.\n2. Membawa kartu identitas dan mengikuti instruksi puasa apabila diperlukan.\n3. Mengonfirmasi kehadiran kepada koordinator HSE sebelum pelaksanaan.",
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(4),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'info_hse_donor_darah',
                'slug' => 'surat-instruksi-aksi-donor-darah',
                'title' => 'Surat Instruksi Aksi Donor Darah',
                'summary' => 'Surat instruksi resmi dan jadwal kegiatan aksi donor darah karyawan yang diperbarui setiap periode kegiatan.',
                'content' => "Surat instruksi aksi donor darah terbaru dapat diunggah oleh tim Admin/HSE melalui menu Kelola Portal APCA (lampiran PDF dapat dilihat langsung dan diunduh).\n\nKaryawan yang berpartisipasi diharapkan mengisi daftar peserta dan memastikan kondisi kesehatan memenuhi syarat donor.",
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(5),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'info_hse_program',
                'slug' => 'program-kerja-hse-tahunan',
                'title' => 'Program Kerja HSE & Rencana K3LL',
                'summary' => 'Dokumen program kerja HSE, target keselamatan kerja, dan matriks kegiatan K3LL yang dapat dilihat langsung atau diunduh.',
                'content' => "Dokumen Program HSE memuat rencana kerja K3LL, inspeksi berkala, pelatihan tanggap darurat, dan pemantauan kepatuhan keselamatan di kantor maupun lokasi proyek.\n\nUnggah dokumen PDF terbaru melalui menu Kelola Portal APCA agar dapat dibaca langsung oleh seluruh karyawan di halaman ini.",
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(6),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'gallery_hse_fire_drill',
                'slug' => 'gallery-hse-fire-drill',
                'title' => 'Dokumentasi Simulasi Fire Drill & Evakuasi',
                'summary' => 'Galeri foto dan video latihan tanggap darurat kebakaran serta prosedur evakuasi di area kerja.',
                'content' => 'Dokumentasi kegiatan Fire Drill untuk memastikan kesiapsiagaan tim tanggap darurat dan seluruh karyawan dalam menghadapi kondisi darurat kebakaran.',
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(7),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'gallery_hse_safety_induction',
                'slug' => 'gallery-hse-safety-induction',
                'title' => 'Dokumentasi Safety Induction Karyawan & Tamu',
                'summary' => 'Galeri kegiatan pengarahan keselamatan kerja (Safety Induction) sebelum memasuki area operasional dan proyek.',
                'content' => 'Dokumentasi pelaksanaan Safety Induction bagi karyawan baru, kontraktor, dan tamu perusahaan mengenai aturan K3LL dan penggunaan APD.',
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(8),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'gallery_hse_donor_darah',
                'slug' => 'gallery-hse-donor-darah',
                'title' => 'Dokumentasi Kegiatan Aksi Donor Darah',
                'summary' => 'Galeri foto dan video partisipasi karyawan pada kegiatan sosial aksi donor darah perusahaan.',
                'content' => 'Dokumentasi pelaksanaan aksi donor darah bersama karyawan APCA dan KPMOG sebagai bagian dari program kepedulian kesehatan dan sosial.',
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(9),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'gallery_hse_hse_award',
                'slug' => 'gallery-hse-award',
                'title' => 'Dokumentasi HSE Award & Apresiasi K3',
                'summary' => 'Galeri penyerahan penghargaan HSE Award bagi tim dan personel dengan kepatuhan keselamatan terbaik.',
                'content' => 'Dokumentasi pemberian HSE Award sebagai bentuk apresiasi atas komitmen zero accident dan kepatuhan standar K3LL.',
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(10),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'gallery_hse_inspeksi_k3',
                'slug' => 'gallery-hse-inspeksi-k3',
                'title' => 'Dokumentasi Inspeksi K3 Area Kerja & Proyek',
                'summary' => 'Galeri pelaksanaan inspeksi K3 berkala terhadap peralatan kerja, APD, dan kondisi lingkungan kerja.',
                'content' => 'Dokumentasi kegiatan Inspeksi K3 oleh tim HSE untuk mengidentifikasi potensi bahaya dan memastikan tindakan perbaikan berjalan tepat waktu.',
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(11),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'gallery_hse_pemeriksaan_bulanan',
                'slug' => 'gallery-hse-pemeriksaan-bulanan',
                'title' => 'Dokumentasi Pemeriksaan Bulanan Peralatan Safety',
                'summary' => 'Galeri pemeriksaan bulanan APAR, kotak P3K, jalur evakuasi, dan perlengkapan keselamatan lainnya.',
                'content' => 'Dokumentasi pemeriksaan rutin bulanan terhadap kesiapan fasilitas dan peralatan keselamatan kerja di seluruh area kantor dan site.',
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(12),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'gallery_hse_training_apar',
                'slug' => 'gallery-hse-training-apar',
                'title' => 'Dokumentasi Training Penggunaan APAR',
                'summary' => 'Galeri foto dan video pelatihan penggunaan Alat Pemadam Api Ringan (APAR) bagi karyawan.',
                'content' => 'Dokumentasi pelatihan praktik pemadaman api awal menggunakan APAR agar karyawan sigap menangani potensi kebakaran kecil.',
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(13),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'gallery_hse_toolbox_meeting',
                'slug' => 'gallery-hse-toolbox-meeting',
                'title' => 'Dokumentasi Toolbox Meeting (TBM)',
                'summary' => 'Galeri pelaksanaan Toolbox Meeting sebelum pekerjaan lapangan dimulai untuk membahas potensi risiko.',
                'content' => 'Dokumentasi Toolbox Meeting harian/mingguan bersama tim proyek guna memastikan seluruh pekerja memahami job safety analysis dan langkah mitigasi.',
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(14),
            ],
            [
                'section' => 'hse',
                'sub_section' => 'gallery_hse_training_hydrant',
                'slug' => 'gallery-hse-training-hydrant',
                'title' => 'Dokumentasi Training Sistem Hydrant',
                'summary' => 'Galeri foto dan video pelatihan pengoperasian hydrant untuk tim tanggap darurat.',
                'content' => 'Dokumentasi pelatihan pengoperasian selang, nozzle, dan pompa hydrant dalam simulasi penanggulangan kebakaran skala besar.',
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(15),
            ],
            [
                'section' => 'qms',
                'sub_section' => 'pedoman_apca',
                'slug' => 'pedoman-sistem-manajemen-mutu-iso-9001',
                'title' => 'Pedoman Sistem Manajemen Mutu (ISO 9001:2015)',
                'summary' => 'Standar mutu layanan engineering, pengendalian dokumen, serta proses perbaikan berkelanjutan.',
                'content' => "Sistem Manajemen Mutu APCA disusun mengacu pada standar ISO 9001:2015 untuk memastikan konsistensi kualitas hasil kerja, ketepatan waktu pengiriman proyek, dan kepuasan klien.\n\nSeluruh formulir kerja resmi dan SOP terbaru dapat diunggah serta diperbarui oleh tim QMS melalui menu Kelola Portal APCA.",
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(7),
            ],
            [
                'section' => 'marketing_tools',
                'slug' => 'company-profile-dan-materi-presentasi-apca-2026',
                'title' => 'Company Profile & Paket Presentasi Klien APCA 2026',
                'summary' => 'Referensi resmi profil perusahaan, daftar pengalaman proyek, dan template presentasi untuk kebutuhan tender maupun perkenalan klien.',
                'content' => "Gunakan materi Company Profile dan deck presentasi resmi versi terbaru saat melakukan pertemuan klien atau penyusunan dokumen prakualifikasi/tender.\n\nPastikan seluruh penggunaan logo, deskripsi layanan, dan kontak perusahaan mengacu pada standar identitas resmi APCA Tirta Engineering dan KPMOG.",
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(8),
            ],
            [
                'section' => 'about_portal',
                'slug' => 'tentang-portal-apca-dan-panduan-penggunaan',
                'title' => 'Tentang Portal APCA & Panduan Penggunaan',
                'summary' => 'Penjelasan fungsi Portal APCA sebagai pusat informasi internal perusahaan yang terhubung dengan IK-WorkDesk.',
                'content' => "Portal APCA adalah pusat informasi internal perusahaan untuk berita operasional, informasi proyek, dokumen HSE, QMS, serta perangkat pemasaran.\n\nPortal ini dapat dibaca langsung melalui tautan Portal APCA di halaman depan IK-WorkDesk. Untuk menambah, mengubah, atau mengunggah lampiran dokumen baru, silakan login ke IK-WorkDesk dan buka menu Pengaturan Sistem > Kelola Portal APCA.",
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(9),
            ],
            [
                'section' => 'pojok_serba_serbi',
                'sub_section' => 'informasi_tips',
                'slug' => 'faq-akses-portal-dan-dukungan-it',
                'title' => 'FAQ Akses Portal & Dukungan IT WorkDesk',
                'summary' => 'Jawaban atas pertanyaan umum seputar akses Portal APCA, pembaruan konten, dan kontak bantuan teknis.',
                'content' => "1. Apakah membaca Portal APCA memerlukan login?\nTidak. Portal APCA dapat dibaca langsung dari halaman depan IK-WorkDesk.\n\n2. Siapa yang dapat memperbarui isi Portal APCA?\nAdministrator atau pengguna yang diberi akses Kelola Portal APCA setelah login ke IK-WorkDesk.\n\n3. Ke mana menghubungi jika ada kendala teknis?\nSilakan buat tiket melalui Service Desk di IK-WorkDesk atau hubungi tim IT.",
                'is_published' => true,
                'is_pinned' => false,
                'published_at' => now()->subDays(10),
            ],
        ];

        foreach ($posts as $item) {
            $post = PortalApcaPost::firstOrCreate(
                ['slug' => $item['slug']],
                [
                    ...$item,
                    'created_by' => $authorId,
                    'updated_by' => $authorId,
                ],
            );
            if ($post->sub_section === null && isset($item['sub_section'])) {
                $post->update(['sub_section' => $item['sub_section']]);
            }
        }
    }
}
