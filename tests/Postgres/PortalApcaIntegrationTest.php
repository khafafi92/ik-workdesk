<?php

namespace Tests\Postgres;

use App\Models\Permission;
use App\Models\PortalApcaPost;
use App\Models\User;
use App\Services\PortalApcaRust;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PortalApcaIntegrationTest extends TestCase
{
    public function test_real_rust_and_laravel_apply_the_same_editor_revocation_to_a_private_draft(): void
    {
        $db = DB::connection();
        $name = (string) getenv('SCM_TEST_DATABASE');
        $this->assertTrue(app()->environment('testing'));
        $this->assertMatchesRegularExpression('/^ik_scm_test_[a-f0-9]{16}$/', $name);
        $this->assertSame('pgsql', $db->getDriverName());
        $this->assertContains($db->getConfig('host'), ['127.0.0.1', 'localhost', '::1']);
        $this->assertSame($name, $db->selectOne('select current_database() as name')->name);
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $root = base_path('services/portal-apca-rust');
        $binary = $root.'/target/debug/portal-apca'.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
        $this->assertFileExists($binary);
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $service = new Process([$binary], $root, [
            'PORTAL_APCA_RUST_BIND' => '127.0.0.1:0',
            'PORTAL_APCA_RUST_TOKEN' => app(PortalApcaRust::class)->token(),
            'PORTAL_APCA_RUST_STORAGE' => storage_path('framework/testing/'.$name),
            'PORTAL_APCA_DB_HOST' => $db->getConfig('host'),
            'PORTAL_APCA_DB_PORT' => (string) $db->getConfig('port'),
            'PORTAL_APCA_DB_NAME' => $name,
            'PORTAL_APCA_DB_USER' => $db->getConfig('username'),
            'PORTAL_APCA_DB_PASSWORD' => (string) $db->getConfig('password'),
            'PORTAL_APCA_DB_SSLMODE' => $db->getConfig('sslmode') ?? 'prefer',
            'PORTAL_APCA_DB_SEARCH_PATH' => 'public',
            'PORTAL_APCA_DB_TIMEZONE' => config('app.timezone'),
        ]);
        $service->setTimeout(45);
        $service->start();
        try {
            while ($service->isRunning() && ! str_contains($service->getOutput(), "\n")) {
                $service->checkTimeout();
                usleep(20000);
            }
            $this->assertSame(1, preg_match('/listening on (127\.0\.0\.1:\d+)/', $service->getOutput(), $address));
            config(['services.portal_apca_rust.url' => 'http://'.$address[1]]);
            $manage = route('portal-apca.manage');
            $editor = User::factory()->create(['is_admin' => false]);
            $permission = Permission::where('code', 'portal.apca.manage')->sole();

            foreach ([false, true] as $rust) {
                $this->useRust($rust);
                $this->get(route('portal-apca.index'))->assertOk();
                $this->get($manage)->assertRedirect(route('login'));
            }
            Auth::login($editor);
            $this->withCookie(config('session.cookie'), session()->getId());
            $editor->directPermissions()->attach($permission);
            Auth::forgetGuards();
            $this->get($manage)->assertOk()->assertSee('Kelola Konten');
            $title = 'Draf internal APCA QA';
            $this->post($manage, ['action' => 'save', 'section' => 'news', 'title' => $title,
                'content' => 'Materi pengujian internal.', 'is_published' => '0'])->assertRedirect();
            $post = PortalApcaPost::where('title', $title)->sole();
            $this->assertFalse($post->is_published);
            $url = route('portal-apca.show', $post->slug);
            $this->get($url)->assertOk()->assertSee($title);
            $this->useRust(false);
            $this->get($manage)->assertRedirect(route('filament.admin.pages.portal-apca-manage'));
            $this->get($url)->assertOk()->assertSee($title);

            $editor->directPermissions()->detach($permission);
            Auth::forgetGuards();
            foreach ([false, true] as $rust) {
                $this->useRust($rust);
                $this->get($manage)->assertForbidden();
                $this->post($manage, ['action' => 'publish', 'id' => $post->id])->assertForbidden();
                $this->get($url)->assertNotFound()->assertDontSee($title);
                $this->assertAuthenticatedAs($editor);
                $this->assertFalse($post->refresh()->is_published);
            }
        } finally {
            $service->stop();
        }
    }

    private function useRust(bool $enabled): void
    {
        config(['services.portal_apca_rust.enabled' => $enabled, 'services.portal_apca_rust.pages' => $enabled]);
    }
}
