<?php

namespace Tests\Feature\Scm;

use App\Filament\Pages\MasterApproval;
use App\Filament\Pages\ScmApprovals;
use App\Filament\Pages\ScmCbeApprovals;
use App\Filament\Pages\SignatureProfile;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Scm\Audit;
use App\Models\Scm\Cbe;
use App\Models\Scm\CbeApprovalPolicy;
use App\Models\Scm\Procurement;
use App\Models\User;
use App\Services\Scm\CbeApprovals;
use App\Services\Scm\PurchaseOrders;
use App\Services\Scm\Signatures;
use App\Services\Scm\Workflow;
use Database\Seeders\CbeApprovalPolicySeeder;
use Database\Seeders\ScmSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CbeApprovalsTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $scm;

    private User $meyfi;

    private User $dipta;

    private User $lenaldy;

    private User $outsider;

    private CbeApprovals $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Storage::fake('scm');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->seed(ScmSeeder::class);
        $this->department = Department::create(['code' => 'CBE-TEST', 'name' => 'Departemen pengujian CBE', 'is_active' => true]);
        $this->scm = $this->actor('Imam pengujian', ['scm.process', 'scm.configure']);
        $this->meyfi = $this->actor('Meyfi pengujian');
        $this->dipta = $this->actor('Dipta pengujian');
        $this->lenaldy = $this->actor('Lenaldy pengujian');
        $this->outsider = $this->actor('Akun lain pengujian');
        $this->service = app(CbeApprovals::class);
        $this->service->savePolicy($this->scm, $this->policy());
        foreach ([$this->scm, $this->meyfi, $this->dipta, $this->lenaldy] as $user) {
            $this->signature($user);
        }
    }

    private function actor(string $name, array $permissions = []): User
    {
        $user = User::factory()->create(['name' => $name, 'is_admin' => false]);
        Employee::create(['user_id' => $user->id, 'department_id' => $this->department->id, 'name' => $name, 'is_active' => true]);
        $user->directPermissions()->attach(Permission::whereIn('code', $permissions)->pluck('id'));

        return $user->fresh();
    }

    private function signature(User $user): void
    {
        app(Signatures::class)->upload($user, UploadedFile::fake()->createWithContent('DEMO-BUKAN-TTD.png', file_get_contents(database_path('fixtures/scm-demo-signature.png'))));
    }

    private function policy(array $changes = []): array
    {
        return array_replace(CbeApprovals::defaults(), ['acknowledger_id' => $this->meyfi->id, 'crosschecker_id' => $this->dipta->id, 'approver_id' => $this->lenaldy->id], $changes);
    }

    private function cbe(bool $start = true, bool $required = true): Cbe
    {
        $request = Procurement::create(['company' => 'KPMOG', 'number' => 'CBE-PR-TEST', 'kind' => 'PR', 'date' => today(),
            'requester_id' => $this->scm->id, 'department_id' => $this->department->id, 'title' => 'Dokumen pengujian CBE', 'reason' => 'Pengujian', 'status' => 'selected']);
        $cbe = Cbe::create(['request_id' => $request->id, 'number' => 'CBE-TEST', 'date' => today(), 'status' => 'final', 'prepared_by' => $this->scm->id,
            'finalized_at' => now(), 'final_minor' => 0, 'snapshot' => ['approval_required' => $required, 'prepared_by_name' => $this->scm->name,
                'request' => [...$request->toArray(), 'department_name' => $this->department->name], 'items' => [], 'quotes' => []]]);
        if ($start) {
            DB::transaction(fn () => $this->service->start($this->scm, $cbe));
        }

        return $cbe;
    }

    public function test_ho_and_project_rules_for_the_same_company_are_independent(): void
    {
        $this->service->savePolicy($this->scm, $this->policy(['need_type' => 'PROJECT', 'acknowledger_id' => $this->outsider->id]));
        $ho = CbeApprovalPolicy::where('need_type', 'HO')->sole();
        Livewire::actingAs($this->scm)->test(MasterApproval::class)
            ->set('approvalDocument', 'CBE')->assertSet('cbeApprovalPolicy.need_type', 'HO')
            ->assertSee('Head Office Procurement')->assertSee('Project')
            ->call('editCbeApprovalPolicy', $ho->id)->set('cbeApprovalPolicy.crosschecker_id', '')
            ->call('saveCbeApprovalPolicy')->assertHasNoErrors();
        $this->assertNull($ho->fresh()->crosschecker_id);
        $project = CbeApprovalPolicy::where('need_type', 'PROJECT')->sole();
        $this->assertSame($this->dipta->id, $project->crosschecker_id);
        $this->assertSame(1, $project->version);
        $cbe = $this->cbe();
        $this->assertSame($this->meyfi->id, $this->service->next($cbe)->user_id);
        $this->assertSame('skipped', $cbe->approvals()->where('role', 'crosschecked')->sole()->status);
    }

    public function test_project_cbe_requires_its_own_rule_and_never_uses_ho_signers(): void
    {
        $cbe = $this->cbe(false);
        $cbe->request->update(['need_type' => 'PROJECT', 'kind' => 'SR']);
        $this->rejects(fn () => DB::transaction(fn () => $this->service->start($this->scm, $cbe)));
        $this->assertSame(0, $cbe->approvals()->count());
        $this->service->savePolicy($this->scm, $this->policy(['need_type' => 'PROJECT', 'acknowledger_id' => $this->outsider->id]));
        DB::transaction(fn () => $this->service->start($this->scm, $cbe));
        $this->assertSame($this->outsider->id, $this->service->next($cbe)->user_id);
        $this->assertSame('PROJECT', Audit::where('action', 'mulai_approval_cbe')->sole()->changes['need_type']);
    }

    public function test_project_policy_does_not_authorize_ho_and_invalid_scope_is_rejected(): void
    {
        $policy = CbeApprovalPolicy::sole();
        $policy->update(['need_type' => 'PROJECT']);
        $cbe = $this->cbe(false);
        $this->rejects(fn () => DB::transaction(fn () => $this->service->start($this->scm, $cbe)));
        $this->rejects(fn () => $this->service->savePolicy($this->scm, $this->policy(['need_type' => 'OTHER'])));
        $this->rejects(fn () => $this->service->savePolicy($this->scm, $this->policy(['need_type' => 'PROJECT'])));
        $this->assertSame(0, $cbe->approvals()->count());
    }

    public function test_deleting_cbe_master_preserves_started_approval_and_checks_access(): void
    {
        $cbe = $this->cbe();
        $policy = CbeApprovalPolicy::sole();
        $before = $cbe->approvals()->orderBy('id')->get()->toArray();
        try {
            $this->service->deletePolicy($this->outsider, $policy->id, $policy->version);
            $this->fail('Unauthorized user deleted CBE master.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        try {
            $this->service->deletePolicy($this->scm, $policy->id, $policy->version + 1);
            $this->fail('Stale CBE master was deleted.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
        Livewire::actingAs($this->scm)->test(MasterApproval::class)
            ->call('deleteCbeApprovalPolicy', $policy->id, $policy->version)->assertHasNoErrors();
        $this->assertDatabaseMissing('scm_cbe_approval_policies', ['id' => $policy->id]);
        $this->assertSame($before, $cbe->fresh()->approvals()->orderBy('id')->get()->toArray());
        $this->assertDatabaseHas('scm_audits', ['entity_id' => $policy->id, 'action' => 'hapus_master_approval_cbe']);
    }

    private function rejects(callable $action): void
    {
        try {
            $action();
            $this->fail('Tindakan seharusnya ditolak.');
        } catch (ValidationException|HttpException $exception) {
            $this->assertTrue(true);
        }
    }

    public function test_prepared_uses_scm_login_and_other_signatures_are_not_fabricated(): void
    {
        $cbe = $this->cbe();
        $steps = $cbe->approvals()->get();
        $this->assertCount(4, $steps);
        $this->assertSame(['prepared', 'acknowledged', 'crosschecked', 'approved'], $steps->pluck('role')->all());
        $this->assertSame($this->scm->id, $steps[0]->user_id);
        $this->assertSame('Imam pengujian', $steps[0]->signed_name);
        $this->assertNotNull($steps[0]->acted_at);
        foreach ($steps->slice(1) as $step) {
            $this->assertSame('pending', $step->status);
            $this->assertNull($step->signature_id);
            $this->assertNull($step->acted_at);
        }
        $this->assertFalse($this->service->complete($cbe));
    }

    public function test_signing_is_ordered_authorized_versioned_and_keeps_the_final_snapshot(): void
    {
        $cbe = $this->cbe();
        $snapshot = $cbe->snapshot;
        $this->rejects(fn () => $this->service->sign($this->dipta, $cbe->id, $cbe->request->version));
        $this->rejects(fn () => $this->service->sign($this->outsider, $cbe->id, $cbe->request->version));
        $this->rejects(fn () => $this->service->sign($this->meyfi, $cbe->id, 99));
        foreach ([$this->meyfi, $this->dipta, $this->lenaldy] as $user) {
            $this->service->sign($user, $cbe->id, $cbe->request()->first()->version);
        }
        $this->assertTrue($this->service->complete($cbe));
        $this->assertSame($snapshot, $cbe->fresh()->snapshot);
        $this->assertSame(4, $cbe->approvals()->where('status', 'signed')->count());
        $this->rejects(fn () => $this->service->sign($this->lenaldy, $cbe->id, $cbe->request()->first()->version));
    }

    public function test_acknowledger_preparing_cbe_skips_only_acknowledgment_and_uses_own_signature(): void
    {
        $this->meyfi->directPermissions()->attach(Permission::where('code', 'scm.process')->sole()->id);
        $cbe = $this->cbe(false);
        $cbe->newQuery()->whereKey($cbe->id)->update(['prepared_by' => $this->meyfi->id]);
        $cbe->refresh();
        $snapshot = $cbe->snapshot;
        DB::transaction(fn () => $this->service->start($this->meyfi->fresh(), $cbe));
        $prepared = $cbe->approvals()->where('role', 'prepared')->sole();
        $skipped = $cbe->approvals()->where('role', 'acknowledged')->sole();
        $this->assertSame($this->meyfi->id, $prepared->user_id);
        $this->assertSame($this->meyfi->name, $prepared->signed_name);
        $this->assertSame(app(Signatures::class)->current($this->meyfi)->id, $prepared->signature_id);
        $this->assertSame('skipped', $skipped->status);
        $this->assertSame($this->meyfi->id, $skipped->user_id);
        $this->assertNull($skipped->signature_id);
        $this->assertNull($skipped->signed_name);
        $this->assertNotNull($skipped->acted_at);
        $this->assertSame($this->dipta->id, $this->service->next($cbe)->user_id);
        $this->assertSame(0, $this->service->pendingCount($this->meyfi));
        $this->assertSame(1, $this->service->pendingCount($this->dipta));
        $this->assertFalse($this->service->complete($cbe));
        $this->rejects(fn () => $this->service->sign($this->meyfi, $cbe->id, $cbe->request->version));
        $this->rejects(fn () => $this->service->sign($this->lenaldy, $cbe->id, $cbe->request->version));
        Livewire::actingAs($this->dipta)->test(ScmApprovals::class)->call('openCbe', $cbe->id)
            ->assertSee('skipped Acknowledged by')->assertSee('Sign as Crosschecked By');
        $this->actingAs($this->meyfi)->get(route('scm.signature-cbe', $skipped))->assertNotFound();
        $audit = Audit::where('action', 'mulai_approval_cbe')->sole();
        $this->assertSame($this->meyfi->id, $audit->actor_id);
        $this->assertTrue($audit->changes['acknowledged_skipped']);
        foreach ([$this->dipta, $this->lenaldy] as $actor) {
            $this->service->sign($actor, $cbe->id, $cbe->request()->first()->version);
        }
        $this->assertTrue($this->service->complete($cbe));
        $this->assertSame(3, $cbe->approvals()->where('status', 'signed')->count());
        $this->assertSame($snapshot, $cbe->fresh()->snapshot);
    }

    public function test_preparer_cannot_replace_crosschecker_or_approver_and_other_skips_are_invalid(): void
    {
        $cbe = $this->cbe(false);
        foreach ([$this->dipta, $this->lenaldy] as $actor) {
            $actor->directPermissions()->attach(Permission::where('code', 'scm.process')->sole()->id);
            $cbe->newQuery()->whereKey($cbe->id)->update(['prepared_by' => $actor->id]);
            $this->rejects(fn () => DB::transaction(fn () => $this->service->start($actor->fresh(), $cbe->fresh())));
            $this->assertSame(0, $cbe->approvals()->count());
        }
        $cbe->newQuery()->whereKey($cbe->id)->update(['prepared_by' => $this->scm->id]);
        DB::transaction(fn () => $this->service->start($this->scm, $cbe->fresh()));
        $cbe->approvals()->where('role', 'acknowledged')->update(['status' => 'skipped']);
        $cbe->approvals()->whereIn('role', ['crosschecked', 'approved'])->update(['status' => 'signed']);
        $this->assertFalse($this->service->complete($cbe));
        $cbe->approvals()->where('role', 'acknowledged')->update(['status' => 'signed']);
        $cbe->approvals()->where('role', 'crosschecked')->update(['status' => 'skipped']);
        $this->assertFalse($this->service->complete($cbe));
    }

    public function test_empty_crosschecker_advances_from_acknowledger_to_approver_without_a_signature(): void
    {
        $policy = CbeApprovalPolicy::sole();
        Livewire::actingAs($this->scm)->test(MasterApproval::class)
            ->call('editCbeApprovalPolicy', $policy->id)->assertSee('Optional, skip this step')
            ->set('cbeApprovalPolicy.crosschecker_id', '')->call('saveCbeApprovalPolicy')->assertHasNoErrors()
            ->call('editCbeApprovalPolicy', $policy->id)->assertSet('cbeApprovalPolicy.crosschecker_id', null);
        $this->assertNull($policy->fresh()->crosschecker_id);
        $cbe = $this->cbe();
        $skip = $cbe->approvals()->where('role', 'crosschecked')->sole();
        $this->assertSame('skipped', $skip->status);
        $this->assertNull($skip->user_id);
        $this->assertNull($skip->signature_id);
        $this->assertNull($skip->signed_name);
        $this->assertTrue(Audit::where('action', 'mulai_approval_cbe')->sole()->changes['crosschecked_skipped']);
        $this->assertSame($this->meyfi->id, $this->service->next($cbe)->user_id);
        $this->rejects(fn () => $this->service->sign($this->lenaldy, $cbe->id, $cbe->request->version));
        $this->service->sign($this->meyfi, $cbe->id, $cbe->request->version);
        $this->assertSame(0, $this->service->pendingCount($this->dipta));
        $this->assertSame(1, $this->service->pendingCount($this->lenaldy));
        $this->assertFalse($this->service->complete($cbe));
        $this->service->savePolicy($this->scm, $this->policy(['version' => 2]));
        $this->service->sign($this->lenaldy, $cbe->id, $cbe->request()->first()->version);
        $this->assertTrue($this->service->complete($cbe));
        $this->assertTrue(app(PurchaseOrders::class)->approved($cbe));
    }

    public function test_without_a_crosschecker_the_acknowledger_who_prepares_goes_directly_to_final_approval(): void
    {
        $this->service->savePolicy($this->scm, $this->policy(['version' => 1, 'acknowledger_id' => $this->scm->id, 'crosschecker_id' => null]));
        $cbe = $this->cbe();
        $this->assertSame(['signed', 'skipped', 'skipped', 'pending'], $cbe->approvals()->pluck('status')->all());
        $this->assertSame($this->lenaldy->id, $this->service->next($cbe)->user_id);
        $this->assertFalse($this->service->complete($cbe));
        $this->service->sign($this->lenaldy, $cbe->id, $cbe->request->version);
        $this->assertTrue($this->service->complete($cbe));
        $this->rejects(fn () => $this->service->savePolicy($this->scm, $this->policy(['version' => 2, 'crosschecker_id' => '', 'approver_id' => $this->meyfi->id])));
        $this->rejects(fn () => $this->service->savePolicy($this->scm, $this->policy(['version' => 2, 'crosschecker_id' => '', 'approver_id' => ''])));
    }

    public function test_master_changes_only_affect_future_documents_and_require_configure_access(): void
    {
        $cbe = $this->cbe();
        $this->rejects(fn () => $this->service->savePolicy($this->outsider, $this->policy(['version' => 1])));
        $this->rejects(fn () => $this->service->savePolicy($this->scm, $this->policy(['version' => 0])));
        $this->rejects(fn () => $this->service->savePolicy($this->scm, $this->policy(['version' => 1, 'crosschecker_id' => $this->meyfi->id])));
        $this->service->savePolicy($this->scm, $this->policy(['version' => 1, 'acknowledger_id' => $this->outsider->id]));
        $this->assertSame($this->meyfi->id, $this->service->next($cbe)->user_id);
    }

    public function test_superuser_without_scm_grants_signs_other_assignments_using_own_identity(): void
    {
        $owner = $this->actor('Pemilik sistem');
        $owner->update(['is_admin' => true]);
        $this->signature($owner);
        $cbe = $this->cbe();
        $step = $this->service->next($cbe);
        $this->assertSame(1, $this->service->pendingCount($owner));
        $this->rejects(fn () => $this->service->sign($owner, $cbe->id, 99));
        Livewire::actingAs($owner)->test(ScmApprovals::class)->call('switchDocument', 'CBE')->assertSee($cbe->number);
        $this->service->sign($owner, $cbe->id, $cbe->request->version);
        $this->assertSame($this->meyfi->id, $step->fresh()->user_id);
        $this->assertSame($owner->name, $step->fresh()->signed_name);
        $this->assertSame(app(Signatures::class)->current($owner)->id, $step->fresh()->signature_id);
        $audit = Audit::where('action', 'tanda_tangan_cbe')->sole();
        $this->assertSame($owner->id, $audit->actor_id);
        $this->assertTrue($audit->changes['superuser_override']);
        $this->assertSame($this->meyfi->id, $audit->changes['assigned_user_id']);
        $this->assertSame($this->dipta->id, $this->service->next($cbe->fresh())->user_id);
    }

    public function test_missing_policy_or_signature_cannot_start_approval(): void
    {
        $cbe = $this->cbe(false);
        CbeApprovalPolicy::query()->delete();
        $this->rejects(fn () => DB::transaction(fn () => $this->service->start($this->scm, $cbe)));
        $this->assertSame(0, $cbe->approvals()->count());
        $this->service->savePolicy($this->scm, $this->policy());
        Storage::disk('scm')->delete(app(Signatures::class)->current($this->scm)->path);
        $this->rejects(fn () => DB::transaction(fn () => $this->service->start($this->scm, $cbe)));
        $this->assertSame(0, $cbe->approvals()->count());
    }

    public function test_signature_images_require_document_access_and_survive_profile_replacement(): void
    {
        $cbe = $this->cbe();
        $step = $cbe->approvals()->first();
        $signatureId = $step->signature_id;
        $this->signature($this->scm);
        $this->assertSame($signatureId, $step->fresh()->signature_id);
        $this->actingAs($this->outsider)->get(route('scm.signature-cbe', $step))->assertForbidden();
        $this->actingAs($this->meyfi)->get(route('scm.signature-cbe', $step))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('scm.signature-cbe', $this->service->next($cbe)))->assertNotFound();
    }

    public function test_assigned_user_can_sign_from_the_combined_approval_page(): void
    {
        $cbe = $this->cbe();
        Livewire::actingAs($this->meyfi)->test(ScmApprovals::class)->call('openCbe', $cbe->id)->assertSee('Sign as Acknowledged By')
            ->assertSee(SignatureProfile::getUrl())
            ->call('signCbe')->assertHasNoErrors()->assertDispatched('refresh-sidebar')->assertSee('Waiting for Dipta pengujian')
            ->call('switchDocument', 'PRSR')->assertSet('selectedCbe', 0)->assertSee('PR/SR Approvals')
            ->call('switchDocument', 'CBE')->assertSee('CBE-TEST');
        $this->assertSame($this->dipta->id, $this->service->next($cbe)->user_id);
        Livewire::actingAs($this->outsider)->test(ScmApprovals::class)->assertForbidden();
    }

    public function test_one_master_panel_switches_between_prsr_and_cbe_without_replacing_existing_rules(): void
    {
        $policy = CbeApprovalPolicy::where('company', 'KPMOG')->sole();
        $page = Livewire::actingAs($this->scm)->test(MasterApproval::class)
            ->assertSet('approvalDocument', 'PRSR')->assertSee('Master Approval')->assertSee('Division / Department')->assertDontSee('Add CBE Rule')
            ->set('approvalDocument', 'CBE')->assertSee('Add CBE Rule')->assertDontSee('Division / Department')
            ->call('editCbeApprovalPolicy', $policy->id)->assertSet('approvalDocument', 'CBE')->assertSet('cbeApprovalPolicy.version', 1)
            ->call('saveCbeApprovalPolicy')->assertHasNoErrors()->assertSet('approvalDocument', 'CBE')
            ->set('approvalDocument', 'PRSR')->assertSee('Division / Department')->assertDontSee('Add CBE Rule');
        $this->assertSame(2, $policy->fresh()->version);
        $this->assertSame($this->meyfi->id, $policy->fresh()->acknowledger_id);
        $this->assertSame(1, CbeApprovalPolicy::count());
        $processor = $this->actor('SCM tanpa izin konfigurasi', ['scm.process']);
        Livewire::actingAs($processor)->test(MasterApproval::class)->assertForbidden();
    }

    public function test_legacy_cbe_link_redirects_to_the_single_approval_menu_and_preserves_document_selection(): void
    {
        $cbe = $this->cbe();
        $this->assertSame('Persetujuan', ScmApprovals::getNavigationLabel());
        $this->assertFalse(ScmCbeApprovals::shouldRegisterNavigation());
        $this->actingAs($this->meyfi)->get(ScmCbeApprovals::getUrl(['cbe' => $cbe->id]))
            ->assertRedirect(ScmApprovals::getUrl(['dokumen' => 'CBE', 'cbe' => $cbe->id]));
        $this->get(ScmApprovals::getUrl(['dokumen' => 'CBE', 'cbe' => $cbe->id]))->assertOk()->assertSee('CBE-TEST');
        $other = $this->actor('SCM lain', ['scm.process']);
        Livewire::actingAs($other)->test(ScmApprovals::class)->call('openCbe', $cbe->id)->assertNotFound();
    }

    public function test_combined_menu_badge_counts_only_cbe_signatures_that_are_currently_actionable(): void
    {
        $cbe = $this->cbe();
        $this->assertSame(1, $this->service->pendingCount($this->meyfi));
        $this->assertSame(0, $this->service->pendingCount($this->dipta));
        $this->actingAs($this->meyfi);
        $this->assertSame('1', ScmApprovals::getNavigationBadge());
        $this->service->sign($this->meyfi, $cbe->id, $cbe->request->version);
        $this->assertSame(0, $this->service->pendingCount($this->meyfi));
        $this->assertSame(1, $this->service->pendingCount($this->dipta));
        $this->assertNull(ScmApprovals::getNavigationBadge());
    }

    public function test_incomplete_signatures_block_legal_and_prepared_is_not_hardcoded_to_imam(): void
    {
        $this->scm = $this->actor('Petugas SCM pengganti', ['scm.process']);
        $this->signature($this->scm);
        $cbe = $this->cbe();
        $this->assertSame('Petugas SCM pengganti', $cbe->approvals()->first()->signed_name);
        $this->rejects(fn () => app(Workflow::class)->startLegal($this->scm, $cbe->request_id, $cbe->request->version));
        $this->assertDatabaseCount('scm_legal_cases', 0);
    }

    public function test_inactive_assignee_cannot_sign_and_missing_profile_keeps_step_pending(): void
    {
        $cbe = $this->cbe();
        Storage::disk('scm')->delete(app(Signatures::class)->current($this->meyfi)->path);
        $this->rejects(fn () => $this->service->sign($this->meyfi, $cbe->id, $cbe->request->version));
        $this->assertSame('pending', $this->service->next($cbe)->status);
        $this->meyfi->employee->update(['is_active' => false]);
        $this->meyfi->unsetRelation('employee');
        $this->rejects(fn () => $this->service->sign($this->meyfi, $cbe->id, $cbe->request->version));
    }

    public function test_requested_default_master_is_seeded_without_replacing_existing_settings(): void
    {
        $this->seed(CbeApprovalPolicySeeder::class);
        $policy = CbeApprovalPolicy::where('company', 'APCA')->sole();
        $this->assertSame('PROJECT', $policy->need_type);
        $this->assertSame($this->meyfi->id, $policy->acknowledger_id);
        $this->assertSame($this->dipta->id, $policy->crosschecker_id);
        $this->assertSame($this->lenaldy->id, $policy->approver_id);
        $policy->update(['approver_id' => $this->outsider->id]);
        $this->seed(CbeApprovalPolicySeeder::class);
        $this->assertSame($this->outsider->id, $policy->fresh()->approver_id);
    }

    public function test_existing_final_cbe_can_explicitly_start_signatures_without_changing_its_snapshot(): void
    {
        $cbe = $this->cbe(false, false);
        $snapshot = $cbe->snapshot;
        $request = $this->service->startExisting($this->scm, $cbe->request_id, $cbe->request->version);
        $this->assertSame($snapshot, $cbe->fresh()->snapshot);
        $this->assertFalse($this->service->complete($cbe));
        $this->rejects(fn () => $this->service->startExisting($this->scm, $request->id, $request->version));
        foreach ([$this->meyfi, $this->dipta, $this->lenaldy] as $user) {
            $this->service->sign($user, $cbe->id, $cbe->request()->first()->version);
        }
        $this->assertTrue($this->service->complete($cbe));
    }
}
