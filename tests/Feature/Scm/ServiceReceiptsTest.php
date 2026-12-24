<?php

namespace Tests\Feature\Scm;

use App\Filament\Pages\FinancePayments;
use App\Filament\Pages\PurchasingOfficer;
use App\Filament\Pages\ServiceRequests;
use App\Livewire\ScmServiceReceipts;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Scm\Cbe;
use App\Models\Scm\Procurement;
use App\Models\Scm\PurchaseOrder;
use App\Models\Scm\Vendor;
use App\Models\User;
use App\Services\Finance\PoPayments;
use App\Services\Finance\TransferReconciliation;
use App\Services\Scm\PurchaseOrders;
use App\Services\Scm\ServiceReceipts;
use Database\Seeders\ScmSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ServiceReceiptsTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $processor;

    private User $finance;

    private PurchaseOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('scm');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->seed(ScmSeeder::class);
        $department = Department::create(['code' => 'SR-QA', 'name' => 'Departemen SR']);
        $this->requester = $this->user($department, 'scm.request');
        $this->processor = $this->user($department, 'scm.process');
        $this->finance = $this->user($department, 'finance.payments');

        $vendor = Vendor::create(['code' => 'SR-QA', 'name' => 'Vendor Servis QA', 'provider_type' => 'jasa',
            'created_by' => $this->processor->id, 'updated_by' => $this->processor->id]);
        $request = Procurement::create(['company' => 'KPMOG', 'number' => 'SR-QA', 'kind' => 'SR', 'need_type' => 'HO',
            'date' => today(), 'requester_id' => $this->requester->id, 'department_id' => $department->id,
            'title' => 'Servis AC kantor', 'reason' => 'Pemeliharaan berkala', 'status' => 'completed']);
        $work = $request->items()->create(['name' => 'Servis AC', 'specification' => 'Pembersihan dan uji fungsi',
            'quantity_milli' => 5000, 'unit' => 'unit', 'position' => 1]);
        $quote = ['id' => 1, 'version' => 1, 'number' => 'QT-SR', 'currency' => 'IDR', 'extra_minor' => 0,
            'total_minor' => 50000, 'lead_time' => '7 hari', 'payment_terms' => 'Setelah hasil diterima', 'vendor' => $vendor->toArray(),
            'lines' => [['request_item_id' => $work->id, 'quantity_milli' => 5000, 'unit' => 'unit', 'price_minor' => 10000]],
            'evaluation' => ['subtotal_minor' => 50000, 'discount_minor' => 0, 'net_minor' => 50000,
                'tax_minor' => 0, 'total_minor' => 50000, 'non_pkp' => true]];
        $cbe = Cbe::create(['request_id' => $request->id, 'number' => 'CBE-SR-QA', 'date' => today(), 'status' => 'final',
            'prepared_by' => $this->processor->id, 'selected_vendor_id' => $vendor->id, 'final_minor' => 50000,
            'snapshot' => ['approval_required' => true, 'items' => [$work->toArray()], 'quotes' => [$quote]]]);
        foreach (['prepared', 'acknowledged', 'crosschecked', 'approved'] as $position => $role) {
            $cbe->approvals()->create(['position' => $position, 'role' => $role, 'user_id' => $this->processor->id,
                'assigned_name' => $this->processor->name, 'status' => 'signed']);
        }
        $request->legalCase()->create(['cbe_id' => $cbe->id, 'vendor_id' => $vendor->id,
            'scm_pic_id' => $this->processor->id, 'requested_at' => now(), 'completed_at' => now()]);
        $this->order = app(PurchaseOrders::class)->save($this->processor, $request->id, $request->fresh()->version, $this->orderForm())->purchaseOrder;
    }

    private function user(Department $department, string $permission): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        Employee::create(['user_id' => $user->id, 'department_id' => $department->id, 'name' => $user->name, 'is_active' => true]);
        $user->directPermissions()->attach(Permission::where('code', $permission)->sole()->id);

        return $user->fresh();
    }

    private function orderForm(): array
    {
        return ['number' => 'PO-SR-QA', 'issued_at' => today()->toDateString(), 'delivery_terms' => 'Kantor HO',
            'delivery_time' => '7 hari', 'payment_terms' => 'Setelah hasil diterima'];
    }

    private function input(string $quantity, string $reference = 'BAST-01'): array
    {
        return ['token' => (string) Str::uuid(), 'received_on' => today()->toDateString(),
            'reference' => $reference, 'quantities' => [1 => $quantity]];
    }

    private function document(string $name = 'laporan.pdf', string $content = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%$content\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
    }

    private function signOrder(): void
    {
        $request = $this->order->request;
        app(PurchaseOrders::class)->uploadSigned($this->processor, $request->id, $request->version, $this->document('po.pdf'));
        $this->order->refresh();
    }

    private function term(string $kind, string $amount, ?string $progress = null): array
    {
        return ['token' => (string) Str::uuid(), 'kind' => $kind, 'description' => 'Termin '.$kind,
            'timing' => $kind === 'dp' ? 'before_delivery' : 'other', 'amount' => $amount, 'required_progress' => $progress];
    }

    private function rejectsField(string $field, callable $action): void
    {
        try {
            $action();
            $this->fail('Transaksi seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    public function test_service_milestones_require_documents_and_keep_dp_progress_and_amounts_separate(): void
    {
        $this->signOrder();
        $service = app(PoPayments::class);
        $receipts = app(ServiceReceipts::class);
        $plan = fn (array $input) => $service->plan($this->finance, $this->order->id, $input, null);
        $dp = $plan($this->term('dp', '100'));
        $half = $plan($this->term('progress', '150', '50'));
        $next = $plan($this->term('progress', '100', '70'));
        $final = $plan($this->term('settlement', '150'));
        $this->assertNull($dp->required_progress_bps);
        $this->assertSame(10000, $final->required_progress_bps);
        $pay = fn ($term, $date = null) => $service->recordPaid($this->finance, $term->id, [
            'paid_on' => $date ?? today()->toDateString(), 'payment_reference' => 'QA-'.$term->id,
        ], $this->document('transfer.pdf'), null);
        $this->assertSame('paid', $pay($dp)->status);
        $this->rejectsField('finance', fn () => $pay($half));
        $this->assertSame(0, $half->files()->count());
        $report = fn ($percent) => $receipts->receive($this->requester, $this->order->id, [
            'progress' => $percent, 'reference' => 'LAP-'.$percent, 'received_on' => today()->toDateString(), 'token' => (string) Str::uuid(),
        ], $this->document('laporan.pdf', $percent));
        $first = $report('50');
        $this->assertSame(0, $first->lines()->count());
        $this->rejectsField('finance', fn () => $pay($half, today()->subDay()->toDateString()));
        $this->assertSame($first->id, $pay($half)->service_receipt_id);
        $this->rejectsField('finance', fn () => $pay($next));
        $second = $report('70,25');
        $this->assertSame($second->id, $pay($next)->service_receipt_id);
        $this->rejectsField('finance', fn () => $pay($final));
        $this->rejectsField('quantities', fn () => $report('100'));
        $complete = $receipts->receive($this->requester, $this->order->id, [...$this->input('5'), 'progress' => '100'], $this->document());
        $this->assertSame($complete->id, $pay($final)->service_receipt_id);
        $this->assertSame(50000, (int) $this->order->payments()->where('status', 'paid')->sum('amount_minor'));
        $this->assertSame(5000, $complete->lines()->sole()->quantity_milli);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_shared_service_transfer_keeps_the_milestone_report_and_excludes_unpaid_installments(): void
    {
        $this->signOrder();
        $payments = app(PoPayments::class);
        $review = app(TransferReconciliation::class);
        $plan = fn ($input) => $payments->plan($this->finance, $this->order->id, $input, null);
        $dp = $plan($this->term('dp', '100'));
        $half = $plan($this->term('progress', '150', '50'));
        $final = $plan($this->term('settlement', '250'));
        $pay = fn ($term) => $payments->recordPaid($this->finance, $term->id, [
            'paid_on' => today()->toDateString(), 'payment_reference' => 'SR-TRANSFER',
        ], $this->document('proof.pdf', '250'), null);
        $pay($dp);
        $this->rejectsField('finance', fn () => $pay($half));
        $this->rejectsField('transfer', fn () => $review->open($this->finance, $this->order->id, $dp->id));
        $report = app(ServiceReceipts::class)->receive($this->requester, $this->order->id,
            [...$this->input(''), 'progress' => '50'], $this->document('laporan.pdf', '50'));
        $pay($half);
        $group = $review->open($this->finance, $this->order->id, $dp->id);
        $result = $review->save($this->finance, $this->order->id, $dp->id, $group['version'], '250', '');
        $this->assertSame([$dp->id, $half->id], array_column($result['allocations'], 'id'));
        $this->assertSame(0, $result['difference_minor']);
        $this->assertFalse($result['files_differ']);
        $this->assertSame($report->id, $half->fresh()->service_receipt_id);
        $this->assertSame('planned', $final->fresh()->status);
        $this->rejectsField('finance', fn () => $pay($final));
    }

    public function test_progress_reports_are_cumulative_idempotent_and_must_have_accessible_evidence(): void
    {
        $this->signOrder();
        $receipts = app(ServiceReceipts::class);
        $input = [...$this->input('1'), 'progress' => '50'];
        $submit = fn ($data) => $receipts->receive($this->requester, $this->order->id, $data, $this->document());
        $this->rejectsField('evidence', fn () => $receipts->receive($this->requester, $this->order->id, $input));
        $first = $submit($input);
        $this->assertSame($first->id, $submit([...$input, 'progress' => '50,00'])->id);
        $this->rejectsField('receipt', fn () => $submit([...$input, 'progress' => '70']));
        foreach (['0', '49', '50', '101', '50.011'] as $invalid) {
            $this->rejectsField('progress', fn () => $submit([...$this->input('1'), 'progress' => $invalid]));
        }
        $this->assertDatabaseCount('scm_service_receipts', 1);
        $this->assertDatabaseCount('scm_service_receipt_lines', 1);
        $service = app(PoPayments::class);
        $term = $service->plan($this->finance, $this->order->id, $this->term('progress', '100', '50'), null);
        Storage::disk('scm')->delete($first->evidence_path);
        $this->rejectsField('finance', fn () => $service->recordPaid($this->finance, $term->id, [
            'paid_on' => today()->toDateString(), 'payment_reference' => 'QA-1',
        ], $this->document('bukti.pdf'), null));
        $this->assertSame('planned', $term->fresh()->status);
    }

    public function test_final_report_and_payment_require_complete_quantities_by_the_report_date_even_for_old_reports(): void
    {
        $this->order->update(['issued_at' => today()->subDays(3)]);
        $this->signOrder();
        $service = app(ServiceReceipts::class);
        $payments = app(PoPayments::class);
        $term = $payments->plan($this->finance, $this->order->id, $this->term('settlement', '500'), null);
        $service->receive($this->requester, $this->order->id, $this->input('5'));
        $yesterday = today()->subDay()->toDateString();
        $input = [...$this->input(''), 'progress' => '100'];
        $submit = fn ($data) => $service->receive($this->requester, $this->order->id, $data, $this->document());
        $this->rejectsField('quantities', fn () => $submit([...$input, 'received_on' => $yesterday]));
        $this->assertDatabaseCount('scm_service_receipts', 1);
        $this->assertEmpty(Storage::disk('scm')->allFiles('service-receipts'));
        $old = $submit($input);
        $old->update(['received_on' => $yesterday]);
        $pay = fn () => $payments->recordPaid($this->finance, $term->id, [
            'paid_on' => today()->toDateString(), 'payment_reference' => 'QA',
        ], $this->document('transfer.pdf'), null);
        $this->rejectsField('finance', $pay);
        $this->assertSame('planned', $term->fresh()->status);
        $this->assertSame(0, $term->files()->count());
        $fixed = $submit([...$input, 'token' => (string) Str::uuid(), 'corrects_id' => $old->id,
            'correction_reason' => 'Tanggal selesai sesuai BAST', 'confirm_reuse' => true]);
        $this->assertSame($fixed->id, $pay()->service_receipt_id);
        $this->assertDatabaseCount('scm_service_receipt_lines', 1);
    }

    public function test_reused_evidence_requires_confirmation_even_after_rename_and_correction_preserves_the_original(): void
    {
        $this->signOrder();
        $service = app(ServiceReceipts::class);
        $payments = app(PoPayments::class);
        $term = $payments->plan($this->finance, $this->order->id, $this->term('progress', '100', '70'), null);
        $first = $service->receive($this->requester, $this->order->id, [...$this->input('1'), 'progress' => '50'], $this->document());
        $second = [...$this->input('1', 'BAST-02'), 'progress' => '70'];
        $submit = fn ($data) => $service->receive($this->requester, $this->order->id, $data, $this->document('other.pdf'));
        $this->rejectsField('confirm_reuse', fn () => $submit($second));
        $first->update(['evidence_sha256' => null]);
        $this->rejectsField('confirm_reuse', fn () => $submit($second));
        $this->assertCount(1, Storage::disk('scm')->allFiles('service-receipts'));
        $wrong = $submit([...$second, 'confirm_reuse' => true]);
        $this->assertSame($first->id, $wrong->reused_evidence_id);
        $this->assertSame($wrong->id, $submit($second)->id);
        $correct = [...$this->input('', 'BAST-02-R'), 'progress' => '50', 'corrects_id' => $wrong->id,
            'correction_reason' => 'Kesalahan salin persentase', 'confirm_reuse' => true];
        $this->rejectsField('correction_reason', fn () => $submit([...$correct, 'correction_reason' => '  ']));
        $this->rejectsField('progress', fn () => $submit([...$correct, 'progress' => '49']));
        $this->rejectsField('progress', fn () => $submit([...$correct, 'progress' => '']));
        $this->rejectsField('quantities', fn () => $submit([...$correct, 'quantities' => [1 => '1']]));
        $this->rejectsField('corrects_id', fn () => $submit([...$correct, 'corrects_id' => $first->id]));
        $new = $submit($correct);
        $this->assertSame($new->id, $submit($correct)->id);
        $this->assertSame(7000, $wrong->fresh()->progress_bps);
        $this->assertSame(5000, $new->progress_bps);
        $this->assertSame($wrong->id, $new->corrects_id);
        $this->assertSame(0, $new->lines()->count());
        $this->assertDatabaseCount('scm_service_receipt_lines', 2);
        $this->assertDatabaseHas('scm_audits', ['action' => 'koreksi_progres_jasa', 'request_id' => $this->order->request_id,
            'actor_id' => $this->requester->id, 'entity_id' => $new->id, 'reason' => $correct['correction_reason']]);
        Storage::disk('scm')->assertExists([$wrong->evidence_path, $new->evidence_path]);
        $this->rejectsField('corrects_id', fn () => $submit([...$correct, 'token' => (string) Str::uuid()]));
        $pay = fn () => $payments->recordPaid($this->finance, $term->id, [
            'paid_on' => today()->toDateString(), 'payment_reference' => 'QA',
        ], $this->document('transfer.pdf'), null);
        $this->rejectsField('finance', $pay);
        $valid = $service->receive($this->requester, $this->order->id, [...$this->input('', 'BAST-03'), 'progress' => '70'],
            $this->document('next.pdf', '70'));
        $this->assertSame($valid->id, $pay()->service_receipt_id);
        $this->rejectsField('corrects_id', fn () => $submit([...$correct, 'corrects_id' => $valid->id, 'token' => (string) Str::uuid()]));
        $this->assertSame($valid->id, $term->fresh()->service_receipt_id);
    }

    public function test_report_correction_form_rechecks_permissions_and_displays_current_progress_and_history(): void
    {
        $service = app(ServiceReceipts::class);
        $old = $service->receive($this->requester, $this->order->id, [...$this->input('5'), 'progress' => '100'], $this->document());
        $options = ['orderId' => $this->order->id];
        Livewire::actingAs($this->finance)->test(ScmServiceReceipts::class, [...$options, 'readOnly' => true])
            ->assertDontSee('Correct latest progress report')->call('startCorrection', $old->id)->assertForbidden();
        Livewire::actingAs($this->requester)->test(ScmServiceReceipts::class, $options)
            ->call('startCorrection', $old->id)->assertSee('Reason for correction')->call('cancelCorrection')
            ->assertDontSee('Reason for correction')->call('startCorrection', $old->id)
            ->set('receipt.progress', '60')->set('receipt.correction_reason', 'Verifikasi laporan lapangan')
            ->set('evidence', $this->document())->call('save')->assertHasErrors('confirm_reuse')
            ->set('confirmReuse', true)->call('save')->assertHasNoErrors()
            ->assertSee('Verifikasi laporan lapangan')->assertSeeHtml('<strong>60%</strong>')->assertSee('Replaced by report')
            ->assertSee('Same evidence as BAST-01')->assertSee('Save progress report');
        $this->assertDatabaseCount('scm_service_receipt_lines', 1);
    }

    public function test_service_plan_does_not_accept_goods_conditions_or_missing_or_changed_thresholds(): void
    {
        $this->signOrder();
        $plan = fn ($input) => app(PoPayments::class)->plan($this->finance, $this->order->id, $input, null);
        $data = $this->term('progress', '150', '50');
        foreach ([['timing' => 'after_receipt'], ['timing' => 'before_delivery'], ['required_progress' => ''],
            ['required_progress' => '100.01'], ['payment_percent' => '50'], ['kind' => 'settlement']] as $override) {
            $this->rejectsField('finance', fn () => $plan([...$data, ...$override]));
        }
        $this->assertDatabaseCount('finance_po_payments', 0);
        $term = $plan($data);
        $this->assertSame($term->id, $plan([...$data, 'required_progress' => '50.00'])->id);
        $this->rejectsField('finance', fn () => $plan([...$data, 'required_progress' => '70']));
        $term->update(['required_progress_bps' => null, 'timing' => 'after_receipt']);
        Livewire::actingAs($this->finance)->test(FinancePayments::class)->call('openOrder', $this->order->id)
            ->call('preparePaid', $term->id)->assertSee('Cancel this old installment')->assertDontSee('Save payment')
            ->set('cancelReason', 'Koreksi termin jasa')->call('cancelPlan')->assertHasNoErrors();
        $this->assertSame('cancelled', $term->refresh()->status);
    }

    public function test_old_service_installment_without_threshold_uses_documented_completion_without_rewriting_its_plan(): void
    {
        $this->signOrder();
        $payments = app(PoPayments::class);
        $term = $payments->plan($this->finance, $this->order->id, $this->term('progress', '150', '50'), null);
        $term->update(['required_progress_bps' => null]);
        $pay = fn () => $payments->recordPaid($this->finance, $term->id, [
            'paid_on' => today()->toDateString(), 'payment_reference' => 'LEGACY-QA',
        ], $this->document('bukti.pdf'), null);
        $service = app(ServiceReceipts::class);
        $service->receive($this->requester, $this->order->id, [...$this->input('3'), 'progress' => '70'], $this->document());
        $this->rejectsField('finance', $pay);
        Livewire::actingAs($this->finance)->test(FinancePayments::class)->call('openOrder', $this->order->id)
            ->assertSee('A completion report is required')->call('preparePaid', $term->id)->assertSee('at least 100%');
        $report = $service->receive($this->requester, $this->order->id, [...$this->input('2', 'BAST-FINAL'), 'progress' => '100'], $this->document('final.pdf', '100'));
        $saved = $pay();
        $this->assertSame($report->id, $saved->service_receipt_id);
        $this->assertSame($term->id, $saved->id);
        $this->assertSame(15000, $saved->amount_minor);
        $this->assertNull($saved->required_progress_bps);
    }

    public function test_finance_can_plan_an_independent_share_and_requester_can_add_evidence_after_full_receipt(): void
    {
        $this->signOrder();
        app()->setLocale('id');
        Livewire::actingAs($this->finance)->test(FinancePayments::class)->call('openOrder', $this->order->id)
            ->assertDontSeeHtml('value="after_receipt"')->set('plan.kind', 'progress')
            ->set('plan.description', 'Pekerjaan 50%')->assertSet('plan.amount', '')
            ->set('plan.required_progress', '50')->set('plan.payment_percent', '30')->assertSet('plan.amount', '150,00')
            ->call('savePlan')->assertHasNoErrors()->assertSee('Progres minimal 50%')
            ->set('plan.kind', 'settlement')->assertSet('plan.amount', '350,00')->assertSee('pekerjaan selesai 100%');
        app(ServiceReceipts::class)->receive($this->requester, $this->order->id, $this->input('5'));
        Livewire::actingAs($this->requester)->test(ScmServiceReceipts::class, ['orderId' => $this->order->id])
            ->set('receipt.reference', 'BAST-02')->set('receipt.progress', '100')->call('save')->assertHasErrors('evidence')
            ->set('evidence', $this->document())->call('save')->assertHasNoErrors()->assertSee('BAST-02')
            ->assertSee('100%')->assertDontSee('Simpan laporan progres');
        $this->assertDatabaseCount('scm_service_receipt_lines', 1);
        $this->assertDatabaseHas('scm_service_receipts', ['progress_bps' => 10000]);
    }

    public function test_requester_records_partial_receipts_from_sr_without_changing_inventory(): void
    {
        Livewire::actingAs($this->requester)->test(ServiceRequests::class)
            ->call('open', $this->order->request_id)->assertSee('Service Receipts')->assertSee('No services have been received.');

        $component = Livewire::actingAs($this->requester)->test(ScmServiceReceipts::class, ['orderId' => $this->order->id]);
        $component->set('receipt.reference', 'BAST-01')->set('receipt.quantities.1', '3')
            ->call('save')->assertHasNoErrors()->assertSee('Some services have been received.')->assertSee('BAST-01');
        $component->set('receipt.reference', 'BAST-02')->set('receipt.quantities.1', '3')->call('save')->assertHasErrors('quantities');
        $component->set('receipt.quantities.1', '2')->call('save')->assertHasNoErrors()
            ->assertSee('All services on this purchase order have been received.')->assertSee('BAST-01')->assertSee('BAST-02')
            ->assertDontSee('Confirm service receipt');

        $this->assertDatabaseHas('scm_service_receipts', ['accepted_by' => $this->requester->id, 'reference' => 'BAST-01']);
        $this->assertDatabaseHas('scm_audits', ['action' => 'penerimaan_jasa', 'request_id' => $this->order->request_id]);
        $this->assertDatabaseCount('inventory_receipts', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        app()->setLocale('id');
        Livewire::actingAs($this->requester)->test(ScmServiceReceipts::class, ['orderId' => $this->order->id])
            ->assertSee('Penerimaan Jasa')->assertSee('Seluruh jasa pada PO sudah diterima.')->assertDontSee('Receipt history');
    }

    public function test_finance_can_review_private_evidence_and_the_received_order_is_locked(): void
    {
        $file = UploadedFile::fake()->createWithContent('BAST.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
        $saved = app(ServiceReceipts::class)->receive($this->requester, $this->order->id, $this->input('3'), $file);
        Storage::disk('scm')->assertExists($saved->evidence_path);
        $url = route('scm.service-receipt-download', $saved);
        $this->actingAs($this->finance)->get($url)->assertOk()->assertDownload('BAST.pdf');
        $outsiderDepartment = Department::create(['code' => 'OTHER-SR', 'name' => 'Departemen lain']);
        $this->actingAs($this->user($outsiderDepartment, 'finance.payments'))->get($url)->assertNotFound();

        Livewire::actingAs($this->finance)->test(FinancePayments::class)->call('openOrder', $this->order->id)
            ->assertSee('BAST-01')->assertSee('Some services have been received.')->assertDontSee('Confirm service receipt');
        Livewire::actingAs($this->finance)->test(ScmServiceReceipts::class, ['orderId' => $this->order->id, 'readOnly' => true])
            ->call('save')->assertForbidden();

        try {
            app(PurchaseOrders::class)->save($this->processor, $this->order->request_id, $this->order->request->version, $this->orderForm());
            $this->fail('PO jasa dengan penerimaan tidak boleh diubah.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('penerimaan jasa', $error->getMessage());
        }
        $this->expectException(ValidationException::class);
        app(PoPayments::class)->cancelOrder($this->finance, $this->order->id, 'Alasan pembatalan QA');
    }

    public function test_first_scan_after_service_receipt_unlocks_payment_planning_but_cannot_be_replaced(): void
    {
        app(ServiceReceipts::class)->receive($this->requester, $this->order->id, $this->input('5'));
        $pdf = fn () => UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\n%%EOF\n");
        Livewire::actingAs($this->processor)->test(PurchasingOfficer::class)
            ->call('open', $this->order->request_id)->assertOk()->call('showTab', 'po')->assertOk()
            ->assertDontSee('Save PO Draft')->assertSee('Upload Signed PO Scan')
            ->set('signedPoFile', $pdf())->call('uploadSignedPurchaseOrder')->assertHasNoErrors()
            ->assertSee('Download Signed PO Scan (scan.pdf)')->assertDontSee('Update PO Scan');
        $this->assertTrue($this->order->refresh()->isSigned());
        $request = $this->order->request;
        try {
            app(PurchaseOrders::class)->uploadSigned($this->processor, $request->id, $request->version, $pdf());
            $this->fail('Scan PO tidak boleh diganti setelah penerimaan jasa.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('tidak dapat diganti', $error->getMessage());
        }
        $plan = app(PoPayments::class)->plan($this->finance, $this->order->id, [
            'token' => (string) Str::uuid(), 'kind' => 'settlement', 'description' => 'Pelunasan jasa',
            'timing' => 'other', 'amount' => '500', 'due_on' => today()->toDateString(),
        ], null);
        $this->assertSame('planned', $plan->status);
    }

    public function test_receipt_retries_are_idempotent_and_invalid_lines_do_not_commit(): void
    {
        $service = app(ServiceReceipts::class);
        $input = $this->input('3,125');
        $receipt = $service->receive($this->requester, $this->order->id, $input);
        $this->assertSame($receipt->id, $service->receive($this->requester, $this->order->id, $input)->id);

        foreach ([[...$input, 'reference' => 'Berubah'], [...$this->input('1'), 'quantities' => [1 => '1', 2 => '1']]] as $invalid) {
            try {
                $service->receive($this->requester, $this->order->id, $invalid);
                $this->fail('Baris PO atau penerimaan ulangan tidak valid.');
            } catch (ValidationException $error) {
                $this->assertNotEmpty($error->errors());
            }
        }
        $this->assertDatabaseCount('scm_service_receipts', 1);
        $this->assertDatabaseHas('scm_service_receipt_lines', ['quantity_milli' => 3125]);
        $this->assertDatabaseCount('scm_service_receipt_lines', 1);
    }

    public function test_only_request_author_can_receive_services_on_an_active_sr_order(): void
    {
        $service = app(ServiceReceipts::class);
        foreach ([$this->processor, $this->finance] as $actor) {
            try {
                $service->receive($actor, $this->order->id, $this->input('1'));
                $this->fail('Penerimaan memerlukan akses pemohon.');
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
        }
        $this->order->update(['status' => 'cancelled']);
        $this->expectException(HttpException::class);
        $service->receive($this->requester, $this->order->id, $this->input('1'));
    }
}
