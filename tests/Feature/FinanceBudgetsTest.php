<?php

namespace Tests\Feature;

use App\Exports\FinanceBudgetUsageExport;
use App\Filament\Pages\DepartmentBudgets;
use App\Filament\Pages\FinanceBudgets;
use App\Models\Department;
use App\Models\Employee;
use App\Models\FinanceAccount;
use App\Models\Permission;
use App\Models\Scm\ProjectNumbering;
use App\Models\TravelDocument;
use App\Models\User;
use App\Services\Finance\BudgetLedger;
use App\Services\Finance\BudgetMasters;
use Database\Seeders\ScmSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FinanceBudgetsTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_budget_hierarchy_validates_totals_company_and_access(): void
    {
        $this->seed(ScmSeeder::class);
        $user = User::factory()->create(['is_admin' => false]);
        $user->directPermissions()->attach(Permission::where('code', 'finance.budget.manage')->sole());
        $department = Department::create(['code' => 'BUDGET-QA', 'name' => 'Budget QA', 'is_active' => true]);
        $account = FinanceAccount::create(['company' => 'KPMOG', 'code' => '001', 'name' => 'QA', 'is_active' => true, 'created_by' => $user->id, 'updated_by' => $user->id]);
        $other = FinanceAccount::create(['company' => 'APCA', 'code' => '001', 'name' => 'QA', 'is_active' => true, 'created_by' => $user->id, 'updated_by' => $user->id]);
        $service = app(BudgetMasters::class);
        $budget = $service->createBudget($user, ['company' => 'KPMOG', 'year' => 2026, 'amount' => '1000']);
        $scope = $service->createScope($user, $budget->id, ['need_type' => 'HO', 'amount' => '800']);
        $service->createLine($user, $scope->id, ['department_id' => $department->id, 'account_id' => $account->id, 'amount' => '600']);
        $this->assertSame(60000, $scope->lines()->sole()->amount_minor);
        try {
            $service->updateAmount($user, 'budget', $budget->id, $budget->version, '700');
            $this->fail('Anggaran tidak boleh di bawah alokasi.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('amount', $error->errors());
        }
        $service->updateAmount($user, 'scope', $scope->id, $scope->version, '900');
        try {
            $service->updateAmount($user, 'scope', $scope->id, $scope->version, '950');
            $this->fail('Perubahan lama harus ditolak.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('amount', $error->errors());
        }
        try {
            $service->createLine($user, $scope->id, ['department_id' => $department->id, 'account_id' => $other->id, 'amount' => '100']);
            $this->fail('COA perusahaan lain harus ditolak.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('account_id', $error->errors());
        }
        $second = FinanceAccount::create(['company' => 'KPMOG', 'code' => '002', 'name' => 'QA 2', 'is_active' => true, 'created_by' => $user->id, 'updated_by' => $user->id]);
        try {
            $service->createLine($user, $scope->id, ['department_id' => $department->id, 'account_id' => $second->id, 'amount' => '301']);
            $this->fail('Alokasi melebihi anggaran harus ditolak.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('amount', $error->errors());
        }
        $outsider = User::factory()->create(['is_admin' => false]);
        $this->expectException(HttpException::class);
        $service->createBudget($outsider, ['company' => 'APCA', 'year' => 2026, 'amount' => '100']);
    }

    public function test_budget_page_renders_and_saves_an_annual_budget(): void
    {
        $this->seed(ScmSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['is_admin' => false]);
        $user->directPermissions()->attach(Permission::where('code', 'finance.budget.manage')->sole());
        Livewire::actingAs($user)->test(FinanceBudgets::class)->assertSee('No major budget yet.')
            ->set('budget', ['company' => 'KPMOG', 'year' => '2026', 'amount' => '1000'])
            ->call('createBudget')->assertHasNoErrors()->assertSee('Allocation KPMOG 2026');
    }

    public function test_budgets_keep_currencies_separate_for_the_same_company_and_year(): void
    {
        $this->seed(ScmSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['is_admin' => false]);
        $user->directPermissions()->attach(Permission::where('code', 'finance.budget.manage')->sole());
        $service = app(BudgetMasters::class);
        $idr = $service->createBudget($user, ['company' => 'KPMOG', 'year' => 2026, 'currency' => 'IDR', 'amount' => '1000']);
        $usd = $service->createBudget($user, ['company' => 'KPMOG', 'year' => 2026, 'currency' => 'USD', 'amount' => '100']);
        $this->assertNotSame($idr->id, $usd->id);
        $this->assertSame('USD', $usd->currency);
        $service->createScope($user, $usd->id, ['need_type' => 'HO', 'amount' => '80']);
        Livewire::actingAs($user)->test(FinanceBudgets::class)->call('openBudget', $usd->id)
            ->assertSee('USD 100,00')->assertSee('USD 80,00')->assertSee('USD 20,00');
        try {
            $service->createBudget($user, ['company' => 'KPMOG', 'year' => 2026, 'currency' => 'USD', 'amount' => '10']);
            $this->fail('Anggaran untuk perusahaan, tahun dan mata uang yang sama harus unik.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('year', $error->errors());
        }
    }

    public function test_budget_report_replaces_spd_commitment_with_approved_lpj_actual(): void
    {
        $this->seed(ScmSeeder::class);
        $user = User::factory()->create(['is_admin' => false]);
        $department = Department::create(['code' => 'SPD-BUDGET-QA', 'name' => 'Divisi SPD QA', 'is_active' => true]);
        $employee = Employee::create(['user_id' => $user->id, 'department_id' => $department->id, 'name' => $user->name, 'is_active' => true]);
        $account = FinanceAccount::create(['company' => 'KPMOG', 'code' => 'SPD-QA', 'name' => 'Biaya Perjalanan', 'is_active' => true,
            'created_by' => $user->id, 'updated_by' => $user->id]);
        $user = $this->budgetManager($user);
        $masters = app(BudgetMasters::class);
        $budget = $masters->createBudget($user, ['company' => 'KPMOG', 'year' => 2026, 'amount' => '1000']);
        $scope = $masters->createScope($user, $budget->id, ['need_type' => 'HO', 'amount' => '1000']);
        $masters->createLine($user, $scope->id, ['department_id' => $department->id, 'account_id' => $account->id, 'amount' => '1000']);
        $line = $scope->lines()->sole();
        $spd = TravelDocument::create(['kind' => 'spd', 'company' => 'KPMOG', 'number' => 'SPD-BUDGET-QA', 'number_key' => 'spd-budget-qa',
            'issued_on' => '2026-11-18', 'applied_on' => '2026-11-18', 'employee_id' => $employee->id, 'department_id' => $department->id,
            'created_by' => $user->id, 'finance_budget_line_id' => $line->id, 'status' => 'approved', 'data' => ['purpose' => 'Perjalanan QA'],
            'employee_snapshot' => ['name' => $user->name, 'department' => $department->name], 'total_minor' => 30000]);
        TravelDocument::create(['kind' => 'lpj', 'company' => 'KPMOG', 'number' => 'LPJ-BUDGET-QA', 'number_key' => 'lpj-budget-qa',
            'issued_on' => '2026-11-18', 'applied_on' => '2026-11-18', 'employee_id' => $employee->id, 'department_id' => $department->id,
            'created_by' => $user->id, 'spd_id' => $spd->id, 'finance_budget_line_id' => $line->id, 'status' => 'approved',
            'data' => ['purpose' => 'Perjalanan QA'], 'employee_snapshot' => ['name' => $user->name, 'department' => $department->name],
            'total_minor' => 25000]);

        $summary = app(BudgetLedger::class)->lineSummary($line);
        $report = app(BudgetLedger::class)->budgetReport($budget)->sole();

        $this->assertSame(25000, $summary['used_minor']);
        $this->assertSame(0, $summary['committed_minor']);
        $this->assertSame(75000, $summary['available_minor']);
        $this->assertSame('LPJ Realization', $report['entries']->sole()['status']);
        $this->assertSame('LPJ-BUDGET-QA', $report['entries']->sole()['related_number']);
        $this->assertSame(25000, $report['entries']->sole()['realized_minor']);
    }

    public function test_budget_usage_export_has_accounting_summary_and_hierarchical_details(): void
    {
        $this->seed(ScmSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $requester = User::factory()->create(['is_admin' => false]);
        $department = Department::create(['code' => 'SPD-EXPORT-QA', 'name' => 'Divisi Export QA', 'is_active' => true]);
        $employee = Employee::create(['user_id' => $requester->id, 'department_id' => $department->id, 'name' => $requester->name, 'is_active' => true]);
        $account = FinanceAccount::create(['company' => 'KPMOG', 'code' => 'SPD-EXPORT-QA', 'name' => 'Biaya Perjalanan', 'is_active' => true,
            'created_by' => $requester->id, 'updated_by' => $requester->id]);
        $manager = $this->budgetManager($requester);
        $masters = app(BudgetMasters::class);
        $budget = $masters->createBudget($manager, ['company' => 'KPMOG', 'year' => 2026, 'amount' => '1500']);
        $scope = $masters->createScope($manager, $budget->id, ['need_type' => 'HO', 'amount' => '1000']);
        $masters->createLine($manager, $scope->id, ['department_id' => $department->id, 'account_id' => $account->id, 'amount' => '800']);
        $line = $scope->lines()->sole();
        $spd = TravelDocument::create(['kind' => 'spd', 'company' => 'KPMOG', 'number' => 'SPD-EXPORT-QA', 'number_key' => 'spd-export-qa',
            'issued_on' => '2026-11-18', 'applied_on' => '2026-11-18', 'employee_id' => $employee->id, 'department_id' => $department->id,
            'created_by' => $manager->id, 'finance_budget_line_id' => $line->id, 'status' => 'approved', 'data' => ['purpose' => '=1+1'],
            'employee_snapshot' => ['name' => $manager->name, 'department' => $department->name], 'total_minor' => 30000]);
        TravelDocument::create(['kind' => 'lpj', 'company' => 'KPMOG', 'number' => 'LPJ-EXPORT-QA', 'number_key' => 'lpj-export-qa',
            'issued_on' => '2026-11-18', 'applied_on' => '2026-11-18', 'employee_id' => $employee->id, 'department_id' => $department->id,
            'created_by' => $manager->id, 'spd_id' => $spd->id, 'finance_budget_line_id' => $line->id, 'status' => 'approved',
            'data' => ['purpose' => '=1+1'], 'employee_snapshot' => ['name' => $manager->name, 'department' => $department->name],
            'total_minor' => 25000]);

        $budget->load(['scopes.project', 'scopes.lines.department', 'scopes.lines.account']);
        $report = app(BudgetLedger::class)->budgetReport($budget);
        $export = new FinanceBudgetUsageExport($budget, $report);
        $rows = $export->array();
        $this->assertSame(1500.0, $rows[3][7]);
        $this->assertSame(1000.0, $rows[4][7]);
        $this->assertSame(500.0, $rows[5][7]);
        $this->assertSame(250.0, $rows[6][9]);
        $this->assertSame(1250.0, $rows[8][11]);
        $this->assertSame('HEAD OFFICE ALLOCATION', $rows[11][0]);
        $this->assertSame('DIVISION / COA ALLOCATION', $rows[12][0]);
        $this->assertSame('LPJ · LPJ-EXPORT-QA', $rows[13][2]);
        $this->assertSame(250.0, $rows[13][8]);
        $this->assertIsFloat($rows[13][3]);

        $bytes = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $file = tempnam(sys_get_temp_dir(), 'budget-export-');
        try {
            file_put_contents($file, $bytes);
            Cell::setValueBinder(new DefaultValueBinder);
            $workbook = IOFactory::load($file);
            $sheet = $workbook->getActiveSheet();
            $this->assertSame('=1+1', $sheet->getCell('A14')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A14')->getDataType());
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('D14')->getDataType());
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('I14')->getDataType());
            $this->assertSame(NumberFormat::FORMAT_DATE_DDMMYYYY, $sheet->getStyle('D14')->getNumberFormat()->getFormatCode());
            $this->assertSame('"IDR" #,##0.00;[Red]("IDR" #,##0.00);"-"', $sheet->getStyle('H4')->getNumberFormat()->getFormatCode());
            $workbook->disconnectWorksheets();
        } finally {
            unlink($file);
        }

        Excel::fake();
        Livewire::actingAs($manager)->test(FinanceBudgets::class)
            ->call('openBudget', $budget->id)
            ->assertSee('Export to Excel')
            ->call('exportBudget')
            ->assertHasNoErrors();
        Excel::assertDownloaded('budget-usage-kpmog-2026-idr.xlsx', fn (FinanceBudgetUsageExport $download): bool => $download->array()[8][11] === 1250.0);
    }

    public function test_department_budget_view_is_limited_to_accessible_departments(): void
    {
        $this->seed(ScmSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $manager = User::factory()->create(['is_admin' => false]);
        $manager->directPermissions()->attach(Permission::where('code', 'finance.budget.manage')->sole());
        $department = Department::create(['code' => 'QA-BUDGET-1', 'name' => 'Divisi QA satu', 'is_active' => true]);
        $other = Department::create(['code' => 'QA-BUDGET-2', 'name' => 'Divisi QA dua', 'is_active' => true]);
        $requester = User::factory()->create(['is_admin' => false]);
        Employee::create(['user_id' => $requester->id, 'department_id' => $department->id, 'name' => $requester->name, 'is_active' => true]);
        $requester->directPermissions()->attach(Permission::where('code', 'scm.request')->sole());
        $account = FinanceAccount::create(['company' => 'KPMOG', 'code' => 'VIEW-TEST', 'name' => 'Biaya QA', 'is_active' => true, 'created_by' => $manager->id, 'updated_by' => $manager->id]);
        $service = app(BudgetMasters::class);
        $budget = $service->createBudget($manager, ['company' => 'KPMOG', 'year' => 2026, 'currency' => 'USD', 'amount' => '1000']);
        $scope = $service->createScope($manager, $budget->id, ['need_type' => 'HO', 'amount' => '1000']);
        $service->createLine($manager, $scope->id, ['department_id' => $department->id, 'account_id' => $account->id, 'amount' => '100']);
        $service->createLine($manager, $scope->id, ['department_id' => $other->id, 'account_id' => $account->id, 'amount' => '200']);
        Livewire::actingAs($requester)->test(DepartmentBudgets::class)->assertSee('Divisi QA satu')->assertSee('USD 100,00')->assertDontSee('Divisi QA dua');
        Livewire::actingAs($requester)->test(FinanceBudgets::class)->assertForbidden();

        $supervisor = User::factory()->create(['is_admin' => false]);
        Employee::create(['user_id' => $supervisor->id, 'department_id' => $department->id, 'name' => $supervisor->name, 'position_level' => 'manager', 'is_active' => true]);
        $supervisor->directPermissions()->attach(Permission::where('code', 'scm.request')->sole());
        Livewire::actingAs($supervisor)->test(DepartmentBudgets::class)
            ->assertSee('Divisi QA satu')->assertDontSee('Divisi QA dua');
        Livewire::actingAs($supervisor)->test(FinanceBudgets::class)->assertForbidden();
    }

    public function test_budget_usage_export_filters_department_and_dates_with_the_current_balance(): void
    {
        $this->seed(ScmSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $manager = $this->budgetManager(User::factory()->create(['is_admin' => false]));
        $department = Department::create(['code' => 'REPORT-A', 'name' => 'Report Department A']);
        $other = Department::create(['code' => 'REPORT-B', 'name' => 'Report Department B']);
        $employee = Employee::create(['user_id' => $manager->id, 'department_id' => $department->id, 'name' => $manager->name, 'is_active' => true]);
        $account = FinanceAccount::create(['company' => 'KPMOG', 'code' => 'REPORT-COA', 'name' => 'Travel Costs', 'is_active' => true,
            'created_by' => $manager->id, 'updated_by' => $manager->id]);
        $masters = app(BudgetMasters::class);
        $budget = $masters->createBudget($manager, ['company' => 'KPMOG', 'year' => 2026, 'amount' => '2000']);
        $scope = $masters->createScope($manager, $budget->id, ['need_type' => 'HO', 'amount' => '1500']);
        $masters->createLine($manager, $scope->id, ['department_id' => $department->id, 'account_id' => $account->id, 'amount' => '800']);
        $masters->createLine($manager, $scope->id, ['department_id' => $other->id, 'account_id' => $account->id, 'amount' => '500']);
        $lines = $scope->lines()->get()->keyBy('department_id');

        $travel = function (Department $owner, string $number, string $date, int $amount, ?TravelDocument $spd = null) use ($manager, $employee, $lines): TravelDocument {
            return TravelDocument::create([
                'kind' => $spd ? 'lpj' : 'spd', 'company' => 'KPMOG', 'number' => $number, 'number_key' => strtolower($number),
                'issued_on' => $date, 'applied_on' => $date, 'employee_id' => $employee->id, 'department_id' => $owner->id,
                'created_by' => $manager->id, 'finance_budget_line_id' => $lines->get($owner->id)->id,
                'status' => 'approved', 'spd_id' => $spd?->id, 'data' => ['purpose' => 'Travel test'],
                'employee_snapshot' => ['name' => $manager->name, 'department' => $owner->name], 'total_minor' => $amount,
            ]);
        };
        $first = $travel($department, 'SPD-PERIOD-FIRST', '2026-11-01', 10000);
        $travel($department, 'LPJ-PERIOD-LAST', '2026-11-30', 8000, $first);
        $travel($department, 'SPD-PERIOD-BEFORE', '2026-10-31', 20000);
        $travel($department, 'SPD-PERIOD-AFTER', '2026-12-01', 2500);
        $travel($other, 'SPD-PERIOD-OTHER', '2026-11-15', 30000);

        Excel::fake();
        $page = Livewire::actingAs($manager)->test(FinanceBudgets::class)->call('openBudget', $budget->id)
            ->assertSee('SPD-PERIOD-OTHER')
            ->set('reportFilters', ['department' => (string) $department->id, 'from' => '2026-11-01', 'until' => '2026-11-30'])
            ->assertSee('LPJ-PERIOD-LAST')
            ->assertDontSee('SPD-PERIOD-BEFORE')
            ->assertDontSee('SPD-PERIOD-AFTER')
            ->assertDontSee('SPD-PERIOD-OTHER')
            ->call('exportBudget')->assertHasNoErrors();

        Excel::assertDownloaded("budget-usage-kpmog-2026-idr-dept-{$department->id}-from-2026-11-01-to-2026-11-30.xlsx", function (FinanceBudgetUsageExport $download): bool {
            $rows = $download->array();
            $this->assertSame('Report Department A', $rows[2][4]);
            $this->assertSame('2026-11-01 – 2026-11-30', $rows[2][7]);
            $this->assertSame(800.0, $rows[3][7]);
            $this->assertSame(225.0, $rows[5][7]);
            $this->assertSame(80.0, $rows[6][9]);
            $this->assertSame(0.0, $rows[7][10]);
            $this->assertSame(495.0, $rows[8][11]);
            $this->assertSame(800.0, $rows[11][7]);
            $this->assertSame('LPJ · LPJ-PERIOD-LAST', $rows[13][2]);
            $this->assertCount(14, $rows);

            return true;
        });

        $page->set('reportFilters.until', '2026-10-31')->call('exportBudget')->assertHasErrors('reportFilters.until');
        $page->set('reportFilters.until', '2026-11-30')->set('reportFilters.department', '999999')
            ->call('exportBudget')->assertHasErrors('reportFilters.department');
    }

    public function test_budget_scope_and_line_deletion_and_virement_transfer(): void
    {
        $this->seed(ScmSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $manager = $this->budgetManager(User::factory()->create(['is_admin' => false]));
        $deptA = Department::create(['code' => 'DEPT-A', 'name' => 'Dept A', 'is_active' => true]);
        $deptB = Department::create(['code' => 'DEPT-B', 'name' => 'Dept B', 'is_active' => true]);
        $employee = Employee::create(['user_id' => $manager->id, 'department_id' => $deptA->id, 'name' => $manager->name, 'is_active' => true]);
        $account = FinanceAccount::create(['company' => 'KPMOG', 'code' => '6100', 'name' => 'Operasional', 'is_active' => true, 'created_by' => $manager->id, 'updated_by' => $manager->id]);
        $project = ProjectNumbering::create(['code' => 'PRJ-VIR', 'name' => 'Project Virement', 'is_active' => true]);

        $masters = app(BudgetMasters::class);
        $budget = $masters->createBudget($manager, ['company' => 'KPMOG', 'year' => 2026, 'amount' => '1000']);
        $hoScope = $masters->createScope($manager, $budget->id, ['need_type' => 'HO', 'amount' => '600']);
        $projScope = $masters->createScope($manager, $budget->id, ['need_type' => 'PROJECT', 'project_numbering_id' => $project->id, 'amount' => '400']);

        $masters->createLine($manager, $hoScope->id, ['department_id' => $deptA->id, 'account_id' => $account->id, 'amount' => '500']);
        $masters->createLine($manager, $projScope->id, ['department_id' => $deptB->id, 'account_id' => $account->id, 'amount' => '200']);
        $lineA = $hoScope->lines()->sole();
        $lineB = $projScope->lines()->sole();

        // Commit 100 on lineA via SPD so available = 400
        TravelDocument::create([
            'kind' => 'spd', 'company' => 'KPMOG', 'number' => 'SPD-VIR-1', 'number_key' => 'spd-vir-1',
            'issued_on' => '2026-06-01', 'applied_on' => '2026-06-01', 'employee_id' => $employee->id, 'department_id' => $deptA->id,
            'created_by' => $manager->id, 'finance_budget_line_id' => $lineA->id, 'status' => 'submitted',
            'data' => ['purpose' => 'Dinas'], 'employee_snapshot' => ['name' => $manager->name, 'department' => $deptA->name], 'total_minor' => 10000,
        ]);

        // Cannot delete used line or non-empty scope
        try {
            $masters->deleteLine($manager, $lineA->id, $lineA->version);
            $this->fail('Used line should not be deleted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('line', $e->errors());
        }
        try {
            $masters->deleteScope($manager, $hoScope->id, $hoScope->version);
            $this->fail('Non-empty scope should not be deleted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scope', $e->errors());
        }

        // Cross-scope transfer exceeding available (450 > 400) must fail
        try {
            $masters->transferLine($manager, $budget->id, ['source_line_id' => $lineA->id, 'target_line_id' => $lineB->id, 'amount' => '450']);
            $this->fail('Transfer exceeding available balance should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        // Valid cross-scope transfer of 150
        $masters->transferLine($manager, $budget->id, ['source_line_id' => $lineA->id, 'target_line_id' => $lineB->id, 'amount' => '150']);
        $this->assertSame(35000, $lineA->fresh()->amount_minor);
        $this->assertSame(35000, $lineB->fresh()->amount_minor);
        $this->assertSame(45000, $hoScope->fresh()->amount_minor);
        $this->assertSame(55000, $projScope->fresh()->amount_minor);

        // Unused line and empty scope can be deleted
        $lineB->refresh();
        $masters->deleteLine($manager, $lineB->id, $lineB->version);
        $this->assertNull($lineB->fresh());
        $projScope->refresh();
        $masters->deleteScope($manager, $projScope->id, $projScope->version);
        $this->assertNull($projScope->fresh());
    }

    public function test_department_budget_filters_and_transaction_details(): void
    {
        $this->seed(ScmSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $manager = $this->budgetManager(User::factory()->create(['is_admin' => false]));
        $dept = Department::create(['code' => 'DEPT-FLT', 'name' => 'Divisi Filter', 'is_active' => true]);
        $requester = User::factory()->create(['is_admin' => false]);
        $employee = Employee::create(['user_id' => $requester->id, 'department_id' => $dept->id, 'name' => $requester->name, 'is_active' => true]);
        $requester->directPermissions()->attach(Permission::where('code', 'scm.request')->sole());
        $account = FinanceAccount::create(['company' => 'KPMOG', 'code' => '6200', 'name' => 'Perjalanan', 'is_active' => true, 'created_by' => $manager->id, 'updated_by' => $manager->id]);
        $project = ProjectNumbering::create(['code' => 'PRJ-FLT', 'name' => 'Project Filter', 'is_active' => true]);

        $masters = app(BudgetMasters::class);
        $b2026 = $masters->createBudget($manager, ['company' => 'KPMOG', 'year' => 2026, 'amount' => '1000']);
        $hoScope = $masters->createScope($manager, $b2026->id, ['need_type' => 'HO', 'amount' => '400']);
        $projScope = $masters->createScope($manager, $b2026->id, ['need_type' => 'PROJECT', 'project_numbering_id' => $project->id, 'amount' => '600']);
        $masters->createLine($manager, $hoScope->id, ['department_id' => $dept->id, 'account_id' => $account->id, 'amount' => '300']);
        $masters->createLine($manager, $projScope->id, ['department_id' => $dept->id, 'account_id' => $account->id, 'amount' => '500']);
        $projLine = $projScope->lines()->sole();

        TravelDocument::create([
            'kind' => 'spd', 'company' => 'KPMOG', 'number' => 'SPD-FLT-1', 'number_key' => 'spd-flt-1',
            'issued_on' => '2026-07-10', 'applied_on' => '2026-07-10', 'employee_id' => $employee->id, 'department_id' => $dept->id,
            'created_by' => $requester->id, 'finance_budget_line_id' => $projLine->id, 'status' => 'approved',
            'data' => ['purpose' => 'Site visit filter'], 'employee_snapshot' => ['name' => $requester->name, 'department' => $dept->name], 'total_minor' => 12000,
        ]);

        Livewire::actingAs($requester)->test(DepartmentBudgets::class)
            ->set('needTypeFilter', 'PROJECT')
            ->assertSee('PRJ-FLT')
            ->assertDontSee('IDR 300,00')
            ->call('selectLine', $projLine->id)
            ->assertSee('SPD-FLT-1')
            ->assertSee('Site visit filter')
            ->call('resetFilters')
            ->assertSee('IDR 300,00');
    }

    public function test_multi_year_project_budget_resolves_across_years(): void
    {
        $this->seed(ScmSeeder::class);
        $manager = $this->budgetManager(User::factory()->create(['is_admin' => false]));
        $dept = Department::create(['code' => 'DEPT-MY', 'name' => 'Divisi Multiyear', 'is_active' => true]);
        $account = FinanceAccount::create(['company' => 'KPMOG', 'code' => '6300', 'name' => 'Material Project', 'is_active' => true, 'created_by' => $manager->id, 'updated_by' => $manager->id]);
        $project = ProjectNumbering::create(['code' => 'PRJ-MY', 'name' => 'Project Multiyear', 'is_active' => true]);

        $masters = app(BudgetMasters::class);
        $budget = $masters->createBudget($manager, ['company' => 'KPMOG', 'year' => 2026, 'amount' => '2000']);
        $scope = $masters->createScope($manager, $budget->id, [
            'need_type' => 'PROJECT',
            'project_numbering_id' => $project->id,
            'is_multi_year' => true,
            'end_year' => 2027,
            'amount' => '1500',
        ]);
        $masters->createLine($manager, $scope->id, ['department_id' => $dept->id, 'account_id' => $account->id, 'amount' => '1000']);
        $line = $scope->lines()->sole();

        $ledger = app(BudgetLedger::class);
        $this->assertCount(1, $ledger->linesForContext('KPMOG', '2026-05-01', $dept->id, 'PROJECT', $project->id));
        $this->assertCount(1, $ledger->linesForContext('KPMOG', '2027-02-15', $dept->id, 'PROJECT', $project->id));
        $this->assertSame($line->id, $ledger->linesForContext('KPMOG', '2027-02-15', $dept->id, 'PROJECT', $project->id)->sole()->id);
        $this->assertCount(0, $ledger->linesForContext('KPMOG', '2028-01-01', $dept->id, 'PROJECT', $project->id));
        $this->assertCount(0, $ledger->linesForContext('KPMOG', '2025-12-31', $dept->id, 'PROJECT', $project->id));
    }

    private function budgetManager(User $user): User
    {
        $user->directPermissions()->attach(Permission::where('code', 'finance.budget.manage')->sole());

        return $user->fresh();
    }
}
