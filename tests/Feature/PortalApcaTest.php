<?php

namespace Tests\Feature;

use App\Filament\Pages\PortalApcaManage;
use App\Models\Permission;
use App\Models\PortalApcaPost;
use App\Models\User;
use Database\Seeders\PortalApcaSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PortalApcaTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.portal_apca_rust.url' => 'http://127.0.0.1:8792']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_full_rust_pages_are_forwarded_with_workdesk_access_context(): void
    {
        config(['services.portal_apca_rust.enabled' => true, 'services.portal_apca_rust.pages' => true]);
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8792/ui/feed*' => Http::response('<main>Beranda dari Rust</main>'),
            'http://127.0.0.1:8792/ui/manage*' => Http::response('<main>Kelola Konten dari Rust</main>'),
        ]);

        $this->get(route('portal-apca.index'))->assertOk()->assertSee('Beranda dari Rust');
        $this->get(route('portal-apca.manage'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get(route('portal-apca.manage', ['can_manage' => true]))->assertForbidden();
        $manager = User::factory()->create(['is_admin' => true]);
        $this->actingAs($manager)
            ->get(route('portal-apca.manage'))->assertOk()->assertSee('Kelola Konten dari Rust');

        Http::assertSentCount(2);
        Http::assertSent(function (ClientRequest $request) use ($manager): bool {
            $encoded = $request->header('X-Portal-Context')[0] ?? '';
            $viewer = json_decode(base64_decode($encoded), true);

            return str_contains($request->url(), '/ui/manage') && $viewer['can_manage'] === true
                && $viewer['id'] === $manager->id && $request->hasHeader('Authorization');
        });
    }

    public function test_laravel_and_rust_management_recheck_editor_access_in_the_same_session(): void
    {
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:8792/ui/manage*' => Http::response('Editor QA')]);
        $url = route('portal-apca.manage');
        $this->get($url)->assertRedirect(route('login'));
        $editor = User::factory()->create(['is_admin' => false]);
        $permission = Permission::where('code', 'portal.apca.manage')->sole();
        $editor->directPermissions()->attach($permission);
        Auth::login($editor);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get($url)->assertRedirect(route('filament.admin.pages.portal-apca-manage'));
        config(['services.portal_apca_rust.enabled' => true, 'services.portal_apca_rust.pages' => true]);
        $this->get($url)->assertOk()->assertSee('Editor QA');

        $editor->directPermissions()->detach($permission);
        Auth::forgetGuards();
        $this->get($url)->assertForbidden();
        config(['services.portal_apca_rust.enabled' => false, 'services.portal_apca_rust.pages' => false]);
        $this->get($url)->assertForbidden();
        $this->assertAuthenticatedAs($editor);
        Http::assertSentCount(1);
    }

    public function test_portal_editor_forwards_the_video_url_to_rust(): void
    {
        config(['services.portal_apca_rust.enabled' => true, 'services.portal_apca_rust.pages' => true]);
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8792/ui/manage' => Http::response('', 303, ['Location' => '/portal-apca/kelola?status=saved']),
        ]);
        $url = 'https://video.example.test/watch?v=apca&source=portal';

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('portal-apca.manage'), ['action' => 'save', 'section' => 'pojok_serba_serbi',
                'sub_section' => 'gallery_project', 'title' => 'Rekaman proyek', 'video_url' => $url])
            ->assertRedirect('/portal-apca/kelola?status=saved');

        Http::assertSent(fn (ClientRequest $request): bool => $request->hasFile('video_url', $url));
    }

    public function test_portal_editor_forwards_multiple_pdfs_to_rust(): void
    {
        config(['services.portal_apca_rust.enabled' => true, 'services.portal_apca_rust.pages' => true]);
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8792/ui/manage' => function (ClientRequest $request) {
                $body = $request->body();
                $this->assertStringContainsString('name="pdfs[]"; filename="PR-001.pdf"', $body);
                $this->assertStringContainsString('name="pdfs[]"; filename="PR-002.pdf"', $body);

                return Http::response('', 303, ['Location' => '/portal-apca/kelola?status=pdfs_saved']);
            },
        ]);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('portal-apca.manage'), ['action' => 'save', 'section' => 'qms', 'sub_section' => 'prosedur_apca', 'pdfs' => [
                UploadedFile::fake()->createWithContent('PR-001.pdf', "%PDF-1.4\n"),
                UploadedFile::fake()->createWithContent('PR-002.pdf', "%PDF-1.4\n"),
            ]])->assertRedirect('/portal-apca/kelola?status=pdfs_saved');

    }

    public function test_large_document_selection_is_forwarded_as_one_intact_multipart_body(): void
    {
        config(['services.portal_apca_rust.enabled' => true, 'services.portal_apca_rust.pages' => true]);
        Http::preventStrayRequests();
        $body = implode('', array_map(
            fn (int $file): string => "--qms-test\r\nContent-Disposition: form-data; name=\"documents[]\"; filename=\"Pedoman-{$file}.pdf\"\r\n\r\n%PDF-1.4\r\n",
            range(1, 25),
        ))."--qms-test--\r\n";

        Http::fake([
            'http://127.0.0.1:8792/ui/manage' => function (ClientRequest $request) use ($body) {
                $this->assertTrue($request->hasHeader('Content-Type', 'multipart/form-data; boundary=qms-test'));
                $this->assertSame($body, $request->body());

                return Http::response('', 303, ['Location' => '/portal-apca/kelola?status=documents_saved']);
            },
        ]);

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('portal-apca.manage'), [
                'qms_boundary' => 'qms-test',
                'qms_batch' => UploadedFile::fake()->createWithContent('dokumen-qms.multipart', $body),
            ])->assertRedirect('/portal-apca/kelola?status=documents_saved');
    }

    public function test_about_section_explains_the_portal_even_without_published_articles(): void
    {
        $url = route('portal-apca.section', 'about_portal');
        $intro = 'pusat informasi dan komunikasi internal perusahaan';

        $this->get($url)->assertOk()->assertSeeText($intro)->assertDontSeeText('Belum ada informasi pada bagian');
        $this->get($url.'?q=contoh')->assertOk()->assertDontSeeText($intro)->assertSeeText('Tidak ada hasil');

        $this->seed(PortalApcaSeeder::class);
        $this->get($url)->assertOk()->assertSeeText('Tujuan Portal')
            ->assertDontSeeText('Tentang Portal APCA & Panduan Penggunaan');
    }

    public function test_marketing_tools_categories_show_uploaded_documents(): void
    {
        $post = PortalApcaPost::create([
            'section' => 'marketing_tools',
            'sub_section' => 'company_kpmog',
            'slug' => 'kpmog-profile-test',
            'title' => 'Profil KPMOG',
            'content' => 'Profil perusahaan.',
            'is_published' => true,
            'published_at' => now(),
            'attachment_path' => 'portal-apca-attachments/profile.pdf',
            'attachment_name' => 'profile.pdf',
        ]);

        $this->get(route('portal-apca.section', 'marketing_tools'))
            ->assertOk()->assertSeeText('KPMOG General Company')
            ->assertSeeTextInOrder(['Horse Power Calculator', 'Manual Guide Penggunaan Marketing Tools Steel Solution'])
            ->assertDontSeeText('Compressor Horse Power Chart')->assertDontSeeText('Tautan belum tersedia')
            ->assertSee('href="https://app.nextcomp.ca/#date-wheel" target="_blank"', false)
            ->assertDontSeeText('Konten Marketing Tools');
        $this->get(route('portal-apca.section', ['section' => 'marketing_tools', 'sub' => 'company_kpmog']))
            ->assertOk()->assertSeeText($post->title);
        $this->get(route('portal-apca.section', ['section' => 'marketing_tools', 'sub' => 'company_apca']))
            ->assertOk()->assertSeeText('Belum ada informasi pada bagian Marketing Tools.');
        $post->update(['sub_section' => null, 'title' => 'KPMOG General Company']);
        $this->get(route('portal-apca.section', ['section' => 'marketing_tools', 'sub' => 'company_kpmog']))
            ->assertOk()->assertSeeText('KPMOG General Company')->assertSee('profile.pdf');
    }

    public function test_portal_escapes_content_and_treats_search_as_data(): void
    {
        $payload = '<img src=x onerror=alert(1)>';
        $post = PortalApcaPost::create([
            'section' => 'news',
            'slug' => 'security-check',
            'title' => $payload,
            'content' => $payload,
            'is_published' => true,
            'published_at' => now(),
        ]);

        $this->get(route('portal-apca.show', $post))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSeeText($payload)
            ->assertDontSee($payload, false);

        $this->get(route('portal-apca.section', ['section' => 'news', 'q' => "' OR 1=1 --"]))
            ->assertOk()
            ->assertSeeText('Tidak ada hasil');
    }

    public function test_legacy_media_is_served_inline_only_for_supported_content_types(): void
    {
        Storage::fake('local');
        $path = 'portal-apca-attachments/legacy.pdf';
        Storage::disk('local')->put($path, '<html><p>Arsip lama</p></html>');
        $photo = [
            'id' => '995a11b7-085a-46c1-8b50-08129db3234e',
            'path' => $path,
            'name' => 'legacy.png',
        ];
        $post = PortalApcaPost::create([
            'section' => 'news',
            'slug' => 'legacy-media',
            'title' => 'Arsip lama',
            'content' => 'Arsip.',
            'is_published' => true,
            'published_at' => now(),
            'attachment_path' => $path,
            'attachment_name' => 'legacy.pdf',
            'photos' => [$photo],
        ]);

        $this->get(route('portal-apca.attachment', ['post' => $post, 'inline' => 1]))
            ->assertOk()->assertDownload('legacy.pdf');
        $this->get($post->photoUrl($photo))->assertNotFound();
    }

    public function test_rust_feeds_render_and_paginate_without_a_laravel_post_lookup(): void
    {
        config(['services.portal_apca_rust.enabled' => true]);
        $post = [
            'id' => 101,
            'section' => 'news',
            'slug' => 'berita-dari-rust',
            'title' => 'Berita dari Rust',
            'summary' => 'Ringkasan.',
            'content' => 'Isi dari backend Rust.',
            'is_published' => true,
            'is_pinned' => false,
            'views_count' => 3,
        ];
        $sidebar = ['section_counts' => ['news' => 24], 'popular' => [], 'documents' => []];
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8792/feed' => Http::response([
                'posts' => [$post], 'total' => 24, 'gallery_albums' => [], 'sidebar' => $sidebar,
            ]),
            'http://127.0.0.1:8792/article' => Http::response([
                'post' => $post, 'author' => 'Editor Portal', 'related' => [], 'sidebar' => $sidebar,
            ]),
        ]);

        $this->get(route('portal-apca.section', ['section' => 'news', 'page' => 2, 'q' => 'Rust']))
            ->assertOk()
            ->assertSee('Berita dari Rust')
            ->assertSee('Berikutnya');
        $this->get(route('portal-apca.show', ['post' => $post['slug']]))
            ->assertOk()
            ->assertSee('Isi dari backend Rust.')
            ->assertSee('Oleh Editor Portal');

        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/feed')
            && $request['page'] === 2 && $request['search'] === 'Rust' && $request->hasHeader('Authorization'));
        $this->assertDatabaseCount('portal_apca_posts', 0);
    }

    public function test_rust_media_uses_the_workdesk_session_for_content_access(): void
    {
        config(['services.portal_apca_rust.enabled' => true]);
        Storage::fake('local');
        Storage::disk('local')->put('portal-apca-attachments/rust-test.pdf', '%PDF');
        Http::preventStrayRequests();
        Http::fake([
            'http://127.0.0.1:8792/media' => fn (ClientRequest $request) => $request['can_manage']
                ? Http::response(['attachment_path' => 'portal-apca-attachments/rust-test.pdf', 'attachment_name' => 'rust-test.pdf'])
                : Http::response(null, 404),
        ]);
        $url = route('portal-apca.attachment', ['post' => 'rust-draft', 'can_manage' => 1]);

        $this->get($url)->assertNotFound();
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get($url)->assertOk()->assertDownload('rust-test.pdf');
    }

    public function test_guests_can_access_portal_apca_without_logging_in(): void
    {
        Storage::fake('local');
        $employee = User::factory()->create(['is_admin' => false]);
        $published = PortalApcaPost::create([
            'section' => 'hse',
            'title' => 'Panduan Internal Karyawan',
            'slug' => 'panduan-internal-karyawan',
            'content' => 'Konten internal.',
            'is_published' => true,
            'published_at' => now(),
            'created_by' => $employee->id,
            'updated_by' => $employee->id,
        ]);

        $path = UploadedFile::fake()->create('panduan-internal.pdf', 10, 'application/pdf')
            ->store('portal-apca-attachments', 'local');
        $published->update(['attachment_path' => $path, 'attachment_name' => 'panduan-internal.pdf']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Portal Apca Group')
            ->assertSee(route('portal-apca.index'))
            ->assertSee('KPMOG')
            ->assertSee('APCA Engineering');

        $this->get(route('portal-apca.index'))
            ->assertOk()
            ->assertSee('Panduan Internal Karyawan');

        $this->get(route('portal-apca.section', 'hse'))
            ->assertOk()
            ->assertSee('Panduan Internal Karyawan');

        $this->get(route('portal-apca.show', $published))
            ->assertOk()
            ->assertSee('Konten internal.');

        $this->get(route('portal-apca.attachment', $published))
            ->assertOk()
            ->assertDownload('panduan-internal.pdf');
    }

    public function test_authenticated_employee_can_browse_sections_search_and_download_attachments(): void
    {
        Storage::fake('local');
        $employee = User::factory()->create(['is_admin' => false]);

        $published = PortalApcaPost::create([
            'section' => 'hse',
            'title' => 'Panduan Keselamatan Kerja Lapangan',
            'slug' => 'panduan-keselamatan-kerja-lapangan',
            'summary' => 'Prosedur keselamatan terbaru.',
            'content' => 'Isi lengkap panduan HSE.',
            'is_published' => true,
            'is_pinned' => true,
            'published_at' => now(),
            'created_by' => $employee->id,
            'updated_by' => $employee->id,
        ]);

        $path = UploadedFile::fake()->create('hse-guide.pdf', 10, 'application/pdf')
            ->store('portal-apca-attachments', 'local');
        $published->update(['attachment_path' => $path, 'attachment_name' => 'hse-guide.pdf']);

        $draft = PortalApcaPost::create([
            'section' => 'news',
            'title' => 'Draft Berita Internal',
            'slug' => 'draft-berita-internal',
            'content' => 'Belum terbit.',
            'is_published' => false,
            'created_by' => $employee->id,
            'updated_by' => $employee->id,
        ]);

        $this->actingAs($employee)
            ->get(route('portal-apca.index'))
            ->assertOk()
            ->assertSee('Portal Apca Group')
            ->assertSee('Berita Utama')
            ->assertDontSee('Kanal Informasi')
            ->assertDontSee('Layanan Cepat WorkDesk')
            ->assertSee('Ruang Informasi')
            ->assertDontSee('meeting-room-calendar')
            ->assertDontSee('vehicle-booking-calendar')
            ->assertSee('Konten Populer')
            ->assertSee('Panduan Keselamatan Kerja Lapangan')
            ->assertDontSee('Pusat Informasi')
            ->assertDontSee('Disclaimer')
            ->assertDontSee('Draft Berita Internal');

        $this->actingAs($employee)
            ->get(route('portal-apca.index', ['dokumen' => 1]))
            ->assertOk()
            ->assertSee('Panduan Keselamatan Kerja Lapangan');

        $this->actingAs($employee)
            ->get(route('portal-apca.section', 'hse'))
            ->assertOk()
            ->assertSee('Panduan Keselamatan Kerja Lapangan');

        $this->actingAs($employee)
            ->get(route('portal-apca.show', $published))
            ->assertOk()
            ->assertSee('Isi lengkap panduan HSE.')
            ->assertSee('hse-guide.pdf');

        $this->assertSame(1, $published->fresh()->views_count);

        $this->actingAs($employee)
            ->get(route('portal-apca.attachment', $published))
            ->assertOk();

        $this->actingAs($employee)
            ->get(route('portal-apca.show', $draft))
            ->assertNotFound();
    }

    public function test_portal_content_menu_is_visible_only_to_authorized_users(): void
    {
        $this->seed(PortalApcaSeeder::class);
        $employee = User::factory()->create(['is_admin' => false, 'preferred_locale' => 'id']);
        $manager = User::factory()->create(['is_admin' => false, 'preferred_locale' => 'id']);
        $manager->directPermissions()->attach(Permission::where('code', 'portal.apca.manage')->sole());

        $this->actingAs($employee)->get('/panel')
            ->assertDontSee('Kelola Konten Portal Apca Group');
        $this->actingAs($manager)->get('/panel')
            ->assertSee('Kelola Konten Portal Apca Group')
            ->assertSee(PortalApcaManage::getUrl(), false);

        $menuItems = collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems());
        $this->assertCount(1, $menuItems->filter(fn ($item) => $item->getUrl() === PortalApcaManage::getUrl()));
    }

    public function test_admin_can_manage_portal_apca_posts_and_non_admin_is_forbidden(): void
    {
        Storage::fake('local');
        $employee = User::factory()->create(['is_admin' => false]);
        $admin = User::factory()->create(['is_admin' => true]);

        Livewire::actingAs($employee)->test(PortalApcaManage::class)->assertForbidden();

        $upload = UploadedFile::fake()->create('qms-sop.pdf', 12, 'application/pdf');

        $page = Livewire::actingAs($admin)->test(PortalApcaManage::class)
            ->set('post', [
                'section' => 'qms',
                'title' => 'SOP Audit Mutu 2026',
                'summary' => 'Ringkasan SOP QMS.',
                'content' => 'Detail SOP audit mutu internal.',
                'is_published' => true,
                'is_pinned' => false,
            ])
            ->set('attachment', $upload)
            ->call('savePost')
            ->assertHasNoErrors()
            ->assertSee('SOP Audit Mutu 2026');

        $post = PortalApcaPost::where('title', 'SOP Audit Mutu 2026')->sole();
        $this->assertSame('qms', $post->section);
        $this->assertSame('qms-sop.pdf', $post->attachment_name);
        Storage::disk('local')->assertExists($post->attachment_path);

        $oldPath = $post->attachment_path;
        $page->call('editPost', $post->id)
            ->call('removeExistingAttachment')
            ->assertHasNoErrors();
        $this->assertNull($post->fresh()->attachment_path);
        Storage::disk('local')->assertMissing($oldPath);

        $page->call('deletePost', $post->id)->assertHasNoErrors();
        $this->assertDatabaseMissing('portal_apca_posts', ['id' => $post->id]);
    }

    public function test_portal_apca_seeder_populates_all_sections_idempotently(): void
    {
        $employee = User::factory()->create(['is_admin' => false]);

        $this->seed(PortalApcaSeeder::class);
        $count = PortalApcaPost::count();
        $this->assertGreaterThanOrEqual(10, $count);
        foreach (array_keys(PortalApcaPost::SECTIONS) as $section) {
            $this->assertTrue(PortalApcaPost::where('section', $section)->exists(), "Missing seeded section: {$section}");
        }

        $this->seed(PortalApcaSeeder::class);
        $this->assertSame($count, PortalApcaPost::count());
        $this->assertDatabaseHas('permissions', ['code' => 'portal.apca.manage', 'is_active' => true]);

        $this->actingAs($employee)
            ->get(route('portal-apca.section', ['section' => 'project_info', 'sub' => 'project_apca']))
            ->assertOk()
            ->assertSee('Project Info · Project APCA')
            ->assertSee('Ringkasan Status Proyek Aktif APCA 2026');
    }

    public function test_delegated_content_admin_can_create_edit_toggle_publish_and_maintain_posts(): void
    {
        $this->seed(PortalApcaSeeder::class);
        $contentAdmin = User::factory()->create(['is_admin' => false]);
        $contentAdmin->directPermissions()->attach(Permission::where('code', 'portal.apca.manage')->sole());

        $page = Livewire::actingAs($contentAdmin)->test(PortalApcaManage::class)
            ->set('post', [
                'section' => 'marketing_tools',
                'title' => 'Brochure APCA 2026',
                'summary' => 'Brosur layanan terbaru.',
                'content' => 'Materi brosur resmi.',
                'is_published' => true,
                'is_pinned' => false,
            ])
            ->call('savePost')
            ->assertHasNoErrors()
            ->assertSee('Brochure APCA 2026');

        $post = PortalApcaPost::where('title', 'Brochure APCA 2026')->sole();

        $page->call('togglePublish', $post->id)->assertHasNoErrors();
        $this->assertFalse($post->fresh()->is_published);

        $page->call('editPost', $post->id)
            ->set('post.title', 'Brochure APCA 2026 Rev 2')
            ->set('post.is_published', true)
            ->call('savePost')
            ->assertHasNoErrors()
            ->assertSee('Brochure APCA 2026 Rev 2');
    }

    public function test_hse_info_and_gallery_sub_sections_support_pdf_and_video_previews(): void
    {
        Storage::fake('local');
        $this->seed(PortalApcaSeeder::class);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->get(route('portal-apca.section', ['section' => 'hse', 'sub' => 'info_hse']))
            ->assertOk()
            ->assertSee('Jadwal Pemeriksaan Kesehatan Karyawan (MCU)')
            ->assertSee('Surat Instruksi Aksi Donor Darah')
            ->assertSee('Program Kerja HSE');

        $this->get(route('portal-apca.section', ['section' => 'hse', 'sub' => 'gallery_hse']))
            ->assertOk()
            ->assertSeeInOrder(['>Fire Drill</h2>', '>Safety Induction</h2>', '>Training Hydrant</h2>'], false)
            ->assertSee('Lihat semua dokumentasi Fire Drill');

        $pdf = UploadedFile::fake()->create('program-hse-2026.pdf', 100, 'application/pdf');
        Livewire::actingAs($admin)->test(PortalApcaManage::class)
            ->set('sectionFilter', 'hse')
            ->set('subSectionFilter', 'info_hse_program')
            ->set('post', [
                'section' => 'hse',
                'sub_section' => 'info_hse_program',
                'title' => 'Program HSE 2026 PDF',
                'summary' => 'Dokumen resmi program HSE.',
                'content' => 'Silakan lihat dokumen Program HSE di bawah ini.',
                'is_published' => true,
                'is_pinned' => false,
            ])
            ->set('attachment', $pdf)
            ->call('savePost')
            ->assertHasNoErrors();

        $programPost = PortalApcaPost::where('title', 'Program HSE 2026 PDF')->sole();
        $this->get(route('portal-apca.show', $programPost))
            ->assertOk()
            ->assertSee('iframe')
            ->assertSee('program-hse-2026.pdf');
        $this->get(route('portal-apca.attachment', ['post' => $programPost, 'inline' => 1]))
            ->assertOk();

        $video = UploadedFile::fake()->create('fire-drill-demo.mp4', 250, 'video/mp4');
        Livewire::actingAs($admin)->test(PortalApcaManage::class)
            ->set('post', [
                'section' => 'hse',
                'sub_section' => 'gallery_hse_fire_drill',
                'title' => 'Video Simulasi Fire Drill 2026',
                'summary' => 'Rekaman latihan evakuasi.',
                'content' => 'Dokumentasi video simulasi fire drill.',
                'is_published' => true,
                'is_pinned' => false,
            ])
            ->set('attachment', $video)
            ->call('savePost')
            ->assertHasNoErrors();

        $videoPost = PortalApcaPost::where('title', 'Video Simulasi Fire Drill 2026')->sole();
        $this->get(route('portal-apca.show', $videoPost))
            ->assertOk()
            ->assertSee('<video', false);
        $this->get(route('portal-apca.attachment', ['post' => $videoPost, 'inline' => 1]))
            ->assertOk();
    }

    public function test_other_event_and_project_publish_video_links_without_uploading_video_files(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['is_admin' => true]);
        $page = Livewire::actingAs($admin)->test(PortalApcaManage::class)
            ->assertDontSee('Tautan video')
            ->set('post.section', 'pojok_serba_serbi')
            ->set('post.sub_section', 'gallery_other_event')
            ->assertSee('Tautan video');
        $video = UploadedFile::fake()->create('event.mp4', 250, 'video/mp4');
        $url = 'https://video.example.test/watch?v=apca&feature=portal';

        $page->set('post.title', 'Rekaman Other Event')
            ->set('post.video_url', 'ftp://video.example.test/event')
            ->call('savePost')->assertHasErrors(['video_url' => 'url'])
            ->set('post.video_url', $url)
            ->set('attachment', $video)
            ->call('savePost')->assertHasErrors(['attachment' => 'mimes'])
            ->set('attachment', null)
            ->call('savePost')->assertHasNoErrors();
        $event = PortalApcaPost::where('title', 'Rekaman Other Event')->sole();
        $this->assertSame($url, $event->video_url);
        $this->assertNull($event->attachment_path);

        $page->call('editPost', $event->id)->assertSet('post.video_url', $url);
        $projectUrl = 'https://video.example.test/project';
        $page->call('newPost')->set('post.section', 'pojok_serba_serbi')->set('post.sub_section', 'gallery_project')
            ->set('post.title', 'Rekaman Project')->set('post.video_url', $projectUrl)
            ->call('savePost')->assertHasNoErrors();
        $project = PortalApcaPost::where('title', 'Rekaman Project')->sole();
        auth()->logout();

        foreach ([[$event, $url], [$project, $projectUrl]] as [$post, $videoUrl]) {
            $this->get(route('portal-apca.section', ['section' => $post->section, 'sub' => $post->sub_section]))
                ->assertOk()->assertSee('Tonton video')->assertSee('href="'.e($videoUrl).'"', false);
            $this->get(route('portal-apca.show', $post))
                ->assertOk()->assertSee('href="'.e($videoUrl).'"', false)->assertDontSee('<video', false);
        }

        $this->assertSame([], Storage::disk('local')->allFiles('portal-apca-attachments'));
    }

    public function test_youtube_links_show_thumbnails_and_play_controls_for_old_and_new_posts(): void
    {
        foreach (['gallery_other_event' => 'https://www.youtube.com/watch?v=hiQLx99jIB4', 'gallery_project' => 'https://youtu.be/hiQLx99jIB4'] as $category => $url) {
            $legacy = $category === 'gallery_other_event';
            $post = PortalApcaPost::create(['section' => 'pojok_serba_serbi', 'sub_section' => $category,
                'title' => 'Video '.$category, 'slug' => $category, 'content' => $legacy ? $url : 'Dokumentasi proyek',
                'video_url' => $legacy ? null : $url, 'is_published' => true, 'published_at' => now()]);
            $thumbnail = 'https://i.ytimg.com/vi/hiQLx99jIB4/hqdefault.jpg';

            $this->get(route('portal-apca.section', ['section' => $post->section, 'sub' => $category]))
                ->assertOk()->assertSee($thumbnail)->assertSee($post->slug.'#video');
            $this->get(route('portal-apca.show', $post))
                ->assertOk()->assertSee($thumbnail)->assertSee('data-pa-video-embed="https://www.youtube-nocookie.com/embed/hiQLx99jIB4?', false)
                ->assertSee('Putar video')->assertSee('Buka di YouTube')->assertDontSee('<iframe', false);
            $this->assertSame($legacy ? '' : 'Dokumentasi proyek', $post->externalVideo()['content']);
        }

        $post->update(['video_url' => 'https://youtube.com.example.test/watch?v=hiQLx99jIB4']);
        $this->get(route('portal-apca.show', $post))->assertOk()->assertSee('Tonton video')->assertDontSee('data-pa-video-embed');
    }

    public function test_tips_list_links_to_articles_with_and_without_attachments(): void
    {
        $section = 'pojok_serba_serbi';
        $url = route('portal-apca.section', ['section' => $section, 'sub' => 'informasi_tips']);
        $this->get($url)->assertOk()->assertSee('pa-empty')->assertDontSee('pa-tips-list');

        $fields = ['section' => $section, 'sub_section' => 'informasi_tips', 'content' => 'Isi tips',
            'is_published' => true, 'published_at' => now()];
        $text = PortalApcaPost::create($fields + ['slug' => 'tips-kantor', 'title' => 'Tips kantor']);
        $pdf = PortalApcaPost::create($fields + ['slug' => 'tips-pdf', 'title' => 'Tips PDF',
            'attachment_path' => 'files/tips.pdf', 'attachment_name' => 'tips.pdf']);

        $this->get($url)->assertOk()->assertSee('pa-tips-list')->assertDontSee('pa-news-thumb')
            ->assertSeeText('Informasi & Tips Menarik')->assertDontSeeText('Pojok Serba Serbi · Informasi & Tips Menarik')
            ->assertSeeInOrder([route('portal-apca.show', $pdf), 'Tips PDF', 'tips.pdf', 'Detail',
                route('portal-apca.show', $text), 'Tips kantor', $text->published_at->format('d M Y'), 'Detail']);
        $this->get(route('portal-apca.section', $section))->assertOk()
            ->assertSee('pa-news-thumb')->assertDontSee('pa-tips-list');
    }

    public function test_pojok_serba_serbi_gallery_groups_albums_with_multiple_photos(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['is_admin' => true]);
        Livewire::actingAs($admin)->test(PortalApcaManage::class)
            ->set('post.section', 'pojok_serba_serbi')
            ->set('post.sub_section', 'gallery_other_event')
            ->set('post.title', 'Album kegiatan kantor')
            ->set('post.is_published', true)
            ->set('photos', [UploadedFile::fake()->image('kegiatan-1.jpg'), UploadedFile::fake()->image('kegiatan-2.png')])
            ->call('savePost')->assertHasNoErrors();
        $album = PortalApcaPost::where('title', 'Album kegiatan kantor')->sole();
        $this->assertCount(2, $album->photos);
        Storage::disk('local')->assertExists(array_column($album->photos, 'path'));
        PortalApcaPost::create([
            'section' => 'pojok_serba_serbi', 'sub_section' => 'informasi_tips', 'slug' => 'tips-kantor',
            'title' => 'Tips kantor', 'content' => 'Isi tips', 'is_published' => true, 'published_at' => now(),
        ]);
        auth()->logout();

        $overview = route('portal-apca.section', ['section' => 'pojok_serba_serbi', 'sub' => 'photo_gallery']);
        $category = route('portal-apca.section', ['section' => 'pojok_serba_serbi', 'sub' => 'gallery_other_event']);
        $this->get($overview)->assertOk()->assertSee('pa-gallery-sections')->assertSee($category)
            ->assertSee($album->photoUrl($album->photos[0]))->assertSeeText('Project');
        $this->get($category)->assertOk()->assertSee('pa-gallery-grid')->assertSee($album->photoUrl($album->photos[1]))
            ->assertSeeText('2 foto')->assertSeeText('Kembali ke Photo Gallery');
        $results = $this->get($overview.'&q=kantor')->assertOk()->getContent();
        $main = \Illuminate\Support\Str::between($results, '<main', '</main>');
        $this->assertStringContainsString($album->title, $main);
        $this->assertStringNotContainsString('Tips kantor', $main);
    }

    public function test_pojok_serba_serbi_can_save_two_video_links_together_with_photos(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['is_admin' => true]);
        $editor = Livewire::actingAs($admin)->test(PortalApcaManage::class)
            ->set('post.section', 'pojok_serba_serbi')
            ->set('post.sub_section', 'gallery_other_event')
            ->set('post.title', 'Dokumentasi dengan dua video')
            ->set('post.is_published', true)
            ->set('post.video_url', 'https://youtu.be/hiQLx99jIB4')
            ->set('post.video_url_2', 'ftp://example.test/video')
            ->call('savePost')->assertHasErrors(['video_url_2' => 'url']);

        $second = 'https://drive.google.com/file/d/abc-123_def/view';
        $editor->set('post.video_url_2', $second)
            ->set('photos', [UploadedFile::fake()->image('pertama.png'), UploadedFile::fake()->image('kedua.png')])
            ->call('savePost')->assertHasNoErrors();
        $post = PortalApcaPost::where('title', 'Dokumentasi dengan dua video')->sole();
        $this->assertCount(2, $post->photos);
        $this->assertSame($second, $post->video_url_2);
        $this->get(route('portal-apca.show', $post))->assertOk()->assertSee('id="video"', false)
            ->assertSee('id="video-2"', false)->assertSee('Buka di YouTube')->assertSee('Buka di Google Drive');
        $this->get(route('portal-apca.section', ['section' => $post->section, 'sub' => $post->sub_section]))
            ->assertOk()->assertSee($post->slug.'#video-2');

        $editor->call('editPost', $post->id)->assertSet('post.video_url_2', $second)
            ->set('post.video_url_2', '')->call('savePost')->assertHasNoErrors();
        $post->refresh();
        $this->assertNull($post->video_url_2);
        $this->assertCount(2, $post->photos);
    }

    public function test_drive_links_show_a_thumbnail_and_preview_with_the_resource_key(): void
    {
        $url = 'https://drive.google.com/file/d/abc-123_def/view?usp=sharing&resourcekey=0-test';
        $post = PortalApcaPost::create(['section' => 'pojok_serba_serbi', 'sub_section' => 'gallery_other_event',
            'title' => 'Video Drive', 'slug' => 'video-drive', 'content' => $url, 'is_published' => true, 'published_at' => now()]);

        $this->get(route('portal-apca.section', ['section' => $post->section, 'sub' => $post->sub_section]))
            ->assertOk()->assertSee('https://drive.google.com/thumbnail?id=abc-123_def&sz=w640&resourcekey=0-test')->assertSee('video-drive#video');
        $this->get(route('portal-apca.show', $post))->assertOk()->assertSee('https://drive.google.com/file/d/abc-123_def/preview?resourcekey=0-test')
            ->assertSee('Buka di Google Drive')->assertDontSee('<iframe', false)->assertDontSee('usp=sharing');

        $post->update(['sub_section' => 'gallery_project', 'video_url' => 'https://drive.google.com/open?id=abc-123_def&resourcekey=0-test',
            'content' => 'Dokumentasi proyek']);
        $this->get(route('portal-apca.show', $post))->assertOk()->assertSee('Dokumentasi proyek')->assertSee('Buka di Google Drive');
        $post->update(['video_url' => 'https://drive.google.com.example.test/file/d/abc-123_def/view']);
        $this->get(route('portal-apca.show', $post))->assertOk()->assertSee('Tonton video')->assertDontSee('data-pa-video-embed');
    }

    public function test_multiple_photos_and_a_document_can_be_saved_together_and_follow_post_access(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['is_admin' => true]);
        $page = Livewire::actingAs($admin)->test(PortalApcaManage::class)
            ->set('post.section', 'hse')
            ->set('post.sub_section', 'gallery_hse_fire_drill')
            ->set('post.title', 'Dokumentasi Uji Evakuasi')
            ->set('post.is_published', false)
            ->set('photos', [UploadedFile::fake()->create('bukan-foto.pdf', 10, 'application/pdf')])
            ->call('savePost')
            ->assertHasErrors(['photos.0' => 'image'])
            ->set('photos', [])
            ->set('photos', [
                UploadedFile::fake()->image('latihan-1.jpg', 120, 80),
                UploadedFile::fake()->image('latihan-2.png', 120, 80),
            ])
            ->set('attachment', UploadedFile::fake()->create('laporan-latihan.pdf', 12, 'application/pdf'))
            ->call('savePost')
            ->assertHasNoErrors();

        $album = PortalApcaPost::where('title', 'Dokumentasi Uji Evakuasi')->sole();
        $this->assertSame(['latihan-1.jpg', 'latihan-2.png'], array_column($album->photos, 'name'));
        Storage::disk('local')->assertExists([$album->attachment_path, ...array_column($album->photos, 'path')]);
        $photo = $album->photos[0];
        $photoUrl = $album->photoUrl($photo);
        $this->actingAs($admin)->get($photoUrl)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->get($photoUrl)->assertNotFound();

        $this->actingAs($admin);
        $page->call('togglePublish', $album->id)->assertHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->get($photoUrl)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('portal-apca.section', ['section' => 'hse', 'sub' => 'gallery_hse']))
            ->assertOk()->assertSee($photoUrl)->assertSee('Lihat semua dokumentasi Fire Drill');
        $this->get(route('portal-apca.section', ['section' => 'hse', 'sub' => 'gallery_hse_fire_drill']))
            ->assertOk()->assertSee('2 foto');

        $this->actingAs($admin);
        $page->call('editPost', $album->id)
            ->set('photos', [UploadedFile::fake()->image('latihan-3.png', 120, 80)])
            ->call('savePost')->assertHasNoErrors();
        $this->assertCount(3, $album->fresh()->photos);
        $page->call('editPost', $album->id)
            ->call('removeExistingPhoto', $photo['id'])->assertHasNoErrors();
        Storage::disk('local')->assertMissing($photo['path']);
        $this->assertCount(2, $album->fresh()->photos);
        $this->get($photoUrl)->assertNotFound();
        $paths = [$album->attachment_path, ...array_column($album->fresh()->photos, 'path')];
        $page->call('deletePost', $album->id)->assertHasNoErrors();
        Storage::disk('local')->assertMissing($paths);
    }

    public function test_work_instructions_list_documents_without_group_headings_for_each_company(): void
    {
        foreach (['apca', 'kpmog'] as $company) {
            $section = 'instruksi_kerja_'.$company;
            $first = PortalApcaPost::create(['section' => 'qms', 'sub_section' => $section, 'slug' => 'ikr-001-'.$company,
                'title' => 'IKR-001 '.strtoupper($company), 'content' => '', 'is_published' => true, 'published_at' => now(),
                'attachment_path' => 'portal-apca-attachments/ikr-001.pdf', 'attachment_name' => 'ikr-001.pdf']);
            PortalApcaPost::create(['section' => 'qms', 'sub_section' => $section, 'slug' => 'ikr-002-'.$company,
                'title' => 'IKR-002 '.strtoupper($company), 'content' => '', 'qms_group' => 'mutu', 'is_published' => true, 'published_at' => now()]);

            $this->get(route('portal-apca.section', ['section' => 'qms', 'sub' => $section]))
                ->assertOk()->assertSeeText('Instruksi Kerja '.strtoupper($company))
                ->assertSeeText($first->title)->assertSeeText('IKR-002 '.strtoupper($company))
                ->assertSee(route('portal-apca.attachment', ['post' => $first, 'inline' => 1]))
                ->assertDontSee('id="pa-qms-umum"', false)->assertDontSee('id="pa-qms-mutu"', false);
        }
    }

    public function test_work_instructions_stay_in_qms_and_out_of_the_home_feed_and_sidebar(): void
    {
        $instruction = PortalApcaPost::create([
            'section' => 'qms', 'sub_section' => 'instruksi_kerja_kpmog',
            'title' => 'IKR khusus uji beranda', 'slug' => 'ikr-uji-beranda',
            'content' => '', 'is_pinned' => true, 'views_count' => 100, 'is_published' => true, 'published_at' => now(),
            'attachment_path' => 'portal-apca-attachments/ikr-uji-beranda.pdf', 'attachment_name' => 'ikr-uji-beranda.pdf',
        ]);
        $guide = PortalApcaPost::create([
            'section' => 'qms', 'sub_section' => 'pedoman_apca', 'slug' => 'pedoman-uji-beranda',
            'title' => 'Pedoman APCA uji beranda', 'content' => '', 'is_published' => true, 'published_at' => now(),
        ]);

        foreach ([1, 2] as $page) {
            $this->get(route('portal-apca.index', ['page' => $page]))
                ->assertOk()->assertViewHas('posts', fn ($posts) => $posts->total() === 1)
                ->assertDontSeeText($instruction->title)->assertDontSeeText($instruction->attachment_name);
        }
        $this->get(route('portal-apca.index'))->assertSeeText($guide->title);
        $this->get(route('portal-apca.section', ['section' => 'qms', 'sub' => 'instruksi_kerja_kpmog']))
            ->assertOk()->assertSeeText($instruction->title);
        $this->get(route('portal-apca.index', ['q' => $instruction->title]))
            ->assertOk()->assertSeeText($instruction->title);
    }

    public function test_tips_accept_multiple_documents_only_when_creating_posts(): void
    {
        Storage::fake('local');
        $files = fn (): array => [
            UploadedFile::fake()->create('Tips A.pdf', 2, 'application/pdf'),
            UploadedFile::fake()->create('Tips B.docx', 2, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ];
        $page = Livewire::actingAs(User::factory()->create(['is_admin' => true]))
            ->test(PortalApcaManage::class)
            ->set('post.section', 'pojok_serba_serbi')
            ->set('post.sub_section', 'gallery_project')->assertDontSee('Untuk beberapa dokumen')
            ->set('qmsDocuments', $files())->call('savePost')->assertHasErrors('qmsDocuments');
        $this->assertDatabaseCount('portal_apca_posts', 0);

        $page->set('post.sub_section', 'informasi_tips')->assertSee('Untuk beberapa dokumen')
            ->set('post.qms_group', 'k3l')->set('qmsDocuments', $files())->call('savePost')->assertHasNoErrors()
            ->assertSet('sectionFilter', 'pojok_serba_serbi')->assertSet('subSectionFilter', 'informasi_tips');
        $tips = PortalApcaPost::published()->where('section', 'pojok_serba_serbi')
            ->where('sub_section', 'informasi_tips')->whereNull('qms_group')->orderBy('title')->get();
        $this->assertSame(['Tips A', 'Tips B'], $tips->pluck('title')->all());
        foreach ($tips as $tip) {
            Storage::disk('local')->assertExists($tip->attachment_path);
        }
        $page->call('editPost', $tips->first()->id)->assertDontSee('Untuk beberapa dokumen')
            ->call('savePost')->assertHasNoErrors()
            ->set('post.is_published', false)->set('qmsDocuments', [$files()[0]])
            ->call('savePost')->assertHasNoErrors();
        $this->assertDatabaseHas('portal_apca_posts', [
            'title' => 'Tips A', 'sub_section' => 'informasi_tips', 'is_published' => false,
        ]);
    }

    public function test_multiple_qms_documents_create_one_post_per_file_in_the_selected_category(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['is_admin' => true]);
        $files = fn (): array => [
            UploadedFile::fake()->create('IKR-001.pdf', 2, 'application/pdf'),
            UploadedFile::fake()->create('IKR-002.pdf', 2, 'application/pdf'),
        ];

        $page = Livewire::actingAs($admin)->test(PortalApcaManage::class)
            ->assertSee('scm-post-section')->set('post.section', 'qms');
        $page->set('post.sub_section', 'pedoman_apca')->assertSee('Untuk beberapa dokumen')
            ->set('qmsDocuments', [$files()[0], UploadedFile::fake()->image('bukan-dokumen.png')])
            ->call('savePost')->assertHasErrors(['qmsDocuments.1']);
        $this->assertDatabaseCount('portal_apca_posts', 0);
        Storage::disk('local')->assertDirectoryEmpty('portal-apca-attachments');

        $batch = array_map(fn (int $number) => UploadedFile::fake()->create("Pedoman-{$number}.pdf", 2, 'application/pdf'), range(1, 24));
        $batch[] = UploadedFile::fake()->create('Checklist.docx', 2, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $page->set('post.qms_group', 'k3l')->set('qmsDocuments', [])->set('qmsDocuments', $batch)
            ->call('savePost')->assertHasNoErrors();
        $this->assertSame(25, PortalApcaPost::published()->where('sub_section', 'pedoman_apca')->where('qms_group', 'k3l')->count());
        $this->assertDatabaseHas('portal_apca_posts', ['title' => 'Checklist', 'attachment_name' => 'Checklist.docx', 'sub_section' => 'pedoman_apca']);

        $page->set('post.sub_section', 'instruksi_kerja_apca')->set('qmsDocuments', $files())->call('savePost')->assertHasNoErrors();
        $page->set('post.sub_section', 'prosedur_kpmog')->set('post.is_published', false)->set('qmsDocuments', $files())
            ->call('savePost')->assertHasNoErrors();

        $published = PortalApcaPost::where('sub_section', 'instruksi_kerja_apca')->published()->orderBy('title')->get();
        $this->assertSame(['IKR-001', 'IKR-002'], $published->pluck('title')->all());
        $this->assertSame(['IKR-001.pdf', 'IKR-002.pdf'], $published->pluck('attachment_name')->all());
        foreach ($published as $document) {
            Storage::disk('local')->assertExists($document->attachment_path);
        }
        $this->assertDatabaseCount('portal_apca_posts', 29);
        $this->assertSame(0, PortalApcaPost::where('sub_section', 'prosedur_kpmog')->published()->count());

        $page->set('post.sub_section', 'instruksi_kerja_apca')->set('post.title', 'Judul dokumen tunggal')
            ->set('qmsDocuments', [$files()[0]])->call('savePost')->assertHasNoErrors();
        $this->assertDatabaseHas('portal_apca_posts', ['title' => 'Judul dokumen tunggal', 'sub_section' => 'instruksi_kerja_apca']);
    }

    public function test_structured_schedule_and_qms_document_groups_are_shown_in_their_sections(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['is_admin' => true]);
        $page = Livewire::actingAs($admin)->test(PortalApcaManage::class)
            ->set('post.section', 'hse')
            ->set('post.sub_section', PortalApcaPost::HSE_SCHEDULE)
            ->set('post.title', 'Jadwal pemeriksaan Oktober')
            ->set('post.event_start_date', '2019-10-23')
            ->set('post.event_end_date', '2019-10-22')
            ->set('post.event_start_time', '08:30')
            ->set('post.event_end_time', '11:00')
            ->set('post.event_location', 'Kantor KPMOG, PSW Tower, Lantai 9')
            ->call('savePost')->assertHasErrors(['event_end_date' => 'after_or_equal'])
            ->set('post.event_end_date', '2019-10-24')
            ->call('savePost')->assertHasNoErrors();

        $scheduleUrl = route('portal-apca.section', ['section' => 'hse', 'sub' => PortalApcaPost::HSE_SCHEDULE]);
        $this->get($scheduleUrl)->assertOk()
            ->assertSeeInOrder(['Rabu, 23 Oktober 2019', 'Kamis, 24 Oktober 2019', '08:30–11:00 WIB', 'Kantor KPMOG, PSW Tower, Lantai 9']);

        $page->set('post.section', 'qms')
            ->set('post.sub_section', 'pedoman_kpmog')
            ->set('post.qms_group', 'k3l')
            ->set('post.title', 'Manual K3L KPMOG')
            ->set('attachment', UploadedFile::fake()->create('manual-k3l.pdf', 12, 'application/pdf'))
            ->call('savePost')->assertHasNoErrors();

        $document = PortalApcaPost::where('title', 'Manual K3L KPMOG')->sole();
        $this->get(route('portal-apca.section', ['section' => 'qms', 'sub' => 'pedoman_kpmog']))
            ->assertOk()->assertSeeInOrder(['>K3L</h2>', 'Manual K3L KPMOG'], false)
            ->assertSeeInOrder([
                'aria-label="Jenis dokumen QMS"',
                route('portal-apca.section', ['section' => 'qms', 'sub' => 'form_kpmog']),
                'aria-labelledby="pa-qms-company-label"',
                route('portal-apca.section', ['section' => 'qms', 'sub' => 'pedoman_apca']),
            ], false)
            ->assertSee(route('portal-apca.attachment', ['post' => $document, 'inline' => 1]));
        $this->get(route('portal-apca.section', ['section' => 'qms', 'sub' => 'pedoman_apca']))
            ->assertOk()->assertViewHas('posts', fn ($posts) => $posts->isEmpty());
    }
}
