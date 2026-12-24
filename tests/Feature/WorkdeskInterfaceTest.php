<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkdeskInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendance_and_ltro_fields_have_labels_and_tables_can_receive_focus(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $department = Department::create(['name' => 'QA', 'code' => 'QA', 'is_active' => true]);
        Employee::create(['user_id' => $admin->id, 'department_id' => $department->id, 'name' => 'Operator QA', 'is_active' => true]);
        $this->actingAs($admin);

        $fields = [
            '/panel/leave-requests-page' => ['leave-type', 'leave-start', 'leave-end', 'leave-reason', 'leave-attachment'],
            '/panel/live-attendance-report-page' => ['report-start', 'report-end', 'report-department', 'report-status'],
            '/ltro/availability' => ['availability-period', 'availability-month'],
            '/panel/live-attendance-page' => ['attendance-note', 'attendance-photo-fallback'],
            '/ltro/daily-input' => [],
        ];

        foreach ($fields as $path => $ids) {
            $html = $this->get($path)->assertOk()->getContent();
            $document = new DOMDocument;
            $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);

            foreach ($ids as $id) {
                $this->assertSame(1, $xpath->query("//*[@id='$id']")->length, "$path #$id");
                $this->assertSame(1, $xpath->query("//label[@for='$id' and normalize-space()]")->length, "$path label for $id");
            }

            if (str_starts_with($path, '/panel/live-attendance') || $path === '/ltro/daily-input') {
                $this->assertGreaterThan(0, $xpath->query("//*[@tabindex='0' and @aria-label]/table")->length, $path);
            }
        }
    }

    public function test_shared_labels_follow_the_signed_in_users_language(): void
    {
        foreach (['id', 'en'] as $locale) {
            $this->actingAs(User::factory()->create(['is_admin' => true, 'preferred_locale' => $locale]));
            $indonesian = $locale === 'id';

            $this->get('/panel/inventori')->assertOk()
                ->assertSeeText($indonesian ? 'Master Barang' : 'Item master')
                ->assertSeeText($indonesian ? 'Stok per gudang' : 'Stock by warehouse');
            $this->get('/panel/module-access-settings')->assertOk()
                ->assertSeeText($indonesian ? 'Pengaturan Modul' : 'Module Settings')
                ->assertDontSeeText('Module Access Settings Page');
            foreach (['meeting-room-calendar', 'vehicle-booking-calendar'] as $calendar) {
                $this->get('/panel/'.$calendar)->assertOk()
                    ->assertSee('aria-label="'.($indonesian ? 'Minggu berikutnya' : 'Next week').'"', false)
                    ->assertSeeText($indonesian ? 'Dipesan' : 'Booked');
            }
        }
    }
}
