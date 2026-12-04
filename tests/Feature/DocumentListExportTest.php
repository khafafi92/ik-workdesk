<?php

namespace Tests\Feature;

use App\Filament\Pages\PurchaseRequests;
use App\Filament\Pages\ServiceRequests;
use App\Filament\Pages\TravelLpj;
use App\Filament\Pages\TravelSpd;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Scm\Procurement;
use App\Models\TravelDocument;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocumentListExportTest extends TestCase
{
    use RefreshDatabase;

    public static function documentTypes(): array
    {
        return [
            'PR' => [PurchaseRequests::class, 'pr', 'scm.request'],
            'SR' => [ServiceRequests::class, 'sr', 'scm.request'],
            'SPD' => [TravelSpd::class, 'spd', 'travel.spd.create'],
            'LPJ' => [TravelLpj::class, 'lpj', 'travel.lpj.create'],
        ];
    }

    #[DataProvider('documentTypes')]
    public function test_monthly_workbook_exports_all_matching_rows_within_list_access(string $page, string $type, string $permission): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $department = Department::create(['code' => 'EXPORT-QA', 'name' => 'Export QA']);
        $user = $this->requester($department, [$permission, 'report.submissions', 'report.submissions.export']);
        $other = $this->requester($department, [$permission]);
        $this->addDocument($other, $type, 'PRIVATE-'.$type, '2026-02-01');
        $this->addDocument($user, $type, 'BEFORE-'.$type, '2026-01-31');
        $this->addDocument($user, $type, 'AFTER-'.$type, '2026-03-01');
        foreach (range(1, 15) as $day) {
            $this->addDocument($user, $type, $type.'-'.$day, sprintf('2026-02-%02d', $day));
        }
        $this->addDocument($user, $type, 'LAST-'.$type, '2026-02-28', '=1+1');
        $this->addDocument($user, $type, 'SUBMITTED-'.$type, '2026-02-28', 'Submitted test', 'submitted');

        $list = Livewire::actingAs($user)->test($page)
            ->assertSee('Total documents: 19')
            ->set('documentMonth', '2026-02')
            ->set('statusFilter', 'draft')
            ->assertSee('Total documents: 16')
            ->assertDontSee('BEFORE-'.$type)
            ->assertDontSee('AFTER-'.$type)
            ->assertDontSee('PRIVATE-'.$type)
            ->call('exportExcel')
            ->assertFileDownloaded($type.'-2026-02.xlsx');

        $sheet = $this->readWorkbook($list->effects['download']['content'])->getActiveSheet();
        $this->assertSame(strtoupper($type), $sheet->getCell('B1')->getValue());
        $this->assertSame('2026-02', $sheet->getCell('B2')->getValue());
        $this->assertEquals(16, $sheet->getCell('B3')->getOldCalculatedValue());
        $this->assertSame('16', $sheet->getCell('B3')->getFormattedValue());
        $this->assertSame('LAST-'.$type, $sheet->getCell('A6')->getValue());
        $this->assertSame($type.'-1', $sheet->getCell('A21')->getValue());
        $this->assertSame('2026-02-28', Date::excelToDateTimeObject($sheet->getCell('B6')->getValue())->format('Y-m-d'));
        $this->assertSame('=1+1', $sheet->getCell('F6')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('F6')->getDataType());

        $list->set('documentMonth', '2026-04')->assertSee('Total documents: 0')
            ->call('exportExcel')->assertFileDownloaded($type.'-2026-04.xlsx');
        $empty = $this->readWorkbook($list->effects['download']['content'])->getActiveSheet();
        $this->assertEquals(0, $empty->getCell('B3')->getCalculatedValue());

        $list->set('documentMonth', '0000-02')->assertHasErrors('documentMonth')
            ->call('exportExcel')->assertHasErrors('documentMonth')->assertNoFileDownloaded();
    }

    #[DataProvider('documentTypes')]
    public function test_listing_access_alone_does_not_grant_export(string $page, string $type, string $permission): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $department = Department::create(['code' => 'EXPORT-QA', 'name' => 'Export QA']);
        $user = $this->requester($department, [$permission, 'report.submissions']);
        $this->addDocument($user, $type, 'OWN-'.$type, '2026-02-01');

        Livewire::actingAs($user)->test($page)
            ->set('documentMonth', '2026-02')
            ->assertSee('Total documents: 1')
            ->assertDontSee('Export Excel')
            ->call('exportExcel')->assertForbidden();
    }

    private function requester(Department $department, array $permissions): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        Employee::create(['user_id' => $user->id, 'department_id' => $department->id, 'name' => $user->name, 'is_active' => true]);
        foreach ($permissions as $code) {
            $permission = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'Reports', 'is_active' => true]);
            $user->directPermissions()->attach($permission);
        }

        return $user->fresh();
    }

    private function addDocument(User $owner, string $type, string $number, string $date, string $purpose = 'Export test', string $status = 'draft'): void
    {
        $department = $owner->employee->department;
        if (in_array($type, ['pr', 'sr'], true)) {
            Procurement::create([
                'kind' => strtoupper($type), 'number' => $number, 'date' => $date, 'company' => 'APCA',
                'requester_id' => $owner->id, 'department_id' => $department->id, 'title' => $purpose, 'reason' => 'Export test', 'status' => $status,
            ]);

            return;
        }

        TravelDocument::create([
            'kind' => $type, 'number' => $number, 'number_key' => $number, 'company' => 'APCA', 'issued_on' => $date,
            'applied_on' => '2026-01-01', 'created_by' => $owner->id, 'employee_id' => $owner->employee->id,
            'department_id' => $department->id, 'status' => $status,
            'employee_snapshot' => ['name' => $owner->name, 'department' => $department->name],
            'data' => ['purpose' => $purpose, 'depart_at' => '2026-01-01', 'return_at' => '2026-01-02'],
        ]);
    }

    private function readWorkbook(string $encodedContent): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'workdesk-export-');
        try {
            file_put_contents($path, base64_decode($encodedContent, true));

            return IOFactory::createReader('Xlsx')->load($path);
        } finally {
            unlink($path);
        }
    }
}
