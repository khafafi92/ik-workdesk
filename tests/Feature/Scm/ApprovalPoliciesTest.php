<?php

namespace Tests\Feature\Scm;

use App\Filament\Pages\MasterApproval;
use App\Filament\Pages\PurchaseRequests;
use App\Filament\Pages\ScmApprovals;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Scm\ApprovalPolicy;
use App\Models\Scm\ApprovalRoute;
use App\Models\Scm\Procurement;
use App\Models\Scm\ProjectNumbering;
use App\Models\Scm\UserSignature;
use App\Models\User;
use App\Services\Scm\Access;
use App\Services\Scm\ApprovalPolicies;
use App\Services\Scm\Approvals;
use App\Services\Scm\Signatures;
use App\Services\Scm\Workflow;
use Database\Seeders\ScmSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ApprovalPoliciesTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private User $scm;

    private User $staff;

    private User $manager;

    private User $cbo;

    private User $coo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Storage::fake('scm');
        $this->seed(ScmSeeder::class);
        $this->department = Department::create(['code' => 'POLICY-TEST', 'name' => 'Divisi Project']);
        $this->scm = $this->actor('Pengelola master', 'staff', ['scm.configure']);
        $this->staff = $this->actor('Merista', 'staff', ['scm.request']);
        $this->manager = $this->actor('Manager Project', 'manager');
        $this->cbo = $this->actor('CBO', 'cbo');
        $this->coo = $this->actor('COO II', 'coo-2');
    }

    private function actor(string $name, string $level, array $permissions = []): User
    {
        $user = User::factory()->create(['name' => $name, 'is_admin' => false]);
        Employee::create(['user_id' => $user->id, 'department_id' => $this->department->id, 'name' => $name, 'position_level' => $level, 'is_active' => true]);
        $user->directPermissions()->attach(Permission::whereIn('code', $permissions)->pluck('id'));
        $path = 'signatures/policy-'.$user->id.'.png';
        Storage::disk('scm')->put($path, file_get_contents(database_path('fixtures/scm-demo-signature.png')));
        UserSignature::create(['user_id' => $user->id, 'path' => $path, 'mime' => 'image/png']);

        return $user->fresh();
    }

    private function data(array $extra = []): array
    {
        return array_replace(ApprovalPolicies::defaults(), ['department_id' => $this->department->id, 'need_type' => 'PROJECT',
            'acknowledger_id' => $this->manager->id, 'approver_id' => $this->coo->id, 'use_amount_escalation' => false, 'crosscheck_mode' => 'always'], $extra);
    }

    private function pending(string $type = 'PROJECT', string $kind = 'PR', bool $high = false): Procurement
    {
        $flow = app(Workflow::class);
        $request = $flow->saveDraft($this->staff, ['company' => 'APCA', 'kind' => $kind, 'need_type' => $type,
            'project_numbering_id' => $type === 'PROJECT' ? ProjectNumbering::where('code', 'COMP-19E001')->sole()->id : null,
            'department_id' => $this->department->id, 'date' => today()->toDateString(), 'requires_cbo3' => $high,
            'items' => [['name' => 'Kebutuhan pengujian', 'specification' => 'Spesifikasi uji', 'quantity' => '1', 'unit' => 'unit']]]);
        $request = app(Signatures::class)->sign($this->staff, $request->id, $request->version);

        return $flow->submit($this->staff, $request->id, $request->version);
    }

    public static function projectCases(): array
    {
        return [['PR', false], ['PR', true], ['SR', false], ['SR', true]];
    }

    #[DataProvider('projectCases')]
    public function test_project_staff_goes_to_configured_manager_and_coo_ii_without_cbo_or_crosscheck(string $kind, bool $high): void
    {
        app(ApprovalPolicies::class)->save($this->scm, $this->data());
        $this->assertTrue(Access::approves($this->manager));
        $this->assertFalse(Access::manages($this->manager));
        $request = $this->pending(kind: $kind, high: $high);
        $this->assertSame('PROJECT', $request->need_type);
        $this->assertSame(['requested', 'acknowledged', 'approved'], $request->approvals()->orderBy('position')->pluck('role')->all());
        $this->assertFalse($request->approvals()->where('user_id', $this->cbo->id)->exists());
        $approvals = app(Approvals::class);
        $step = $approvals->next($request);
        $this->assertSame($this->manager->id, $step->user_id);
        $request = $approvals->decide($this->manager, $request->id, $request->version, $step->id, 'sign');
        $step = $approvals->next($request);
        $this->assertSame($this->coo->id, $step->user_id);
        $request = $approvals->decide($this->coo, $request->id, $request->version, $step->id, 'sign');
        $this->assertSame('submitted', $request->status);
        $html = view('filament.pages.scm.partials.request-sheet', ['record' => $request->load(['requester', 'department', 'items', 'approvals.user']), 'sheetEditing' => false])->render();
        $doc = new \DOMDocument;
        @$doc->loadHTML($html);
        $xpath = new \DOMXPath($doc);
        $columns = $xpath->query('//div[contains(concat(" ",normalize-space(@class)," ")," scm-sheet-signature ")]');
        $this->assertSame(4, $columns->length);
        $this->assertSame('Crosschecked by', rtrim(trim($xpath->query('./div', $columns->item(2))->item(0)->textContent), ':'));
        $this->assertSame('', trim($xpath->query('./div', $columns->item(2))->item(2)->textContent));
        $this->assertSame(0, $xpath->query('.//img', $columns->item(2))->length);
        $this->assertSame('COO II', trim($xpath->query('./div', $columns->item(3))->item(2)->textContent));
    }

    public function test_ho_and_project_have_different_masters_without_overwriting_each_other(): void
    {
        $policies = app(ApprovalPolicies::class);
        $policies->save($this->scm, $this->data());
        $policies->save($this->scm, $this->data(['need_type' => 'HO', 'crosschecker_id' => $this->cbo->id, 'approver_id' => $this->cbo->id,
            'use_amount_escalation' => true, 'high_approver_id' => $this->coo->id, 'crosscheck_mode' => 'above_limit']));
        $project = $this->pending();
        $ho = $this->pending('HO', high: true);
        $this->assertSame(2, ApprovalPolicy::count());
        $this->assertFalse($project->approvals()->where('role', 'crosschecked')->exists());
        $this->assertSame($this->cbo->id, $ho->approvals()->where('role', 'crosschecked')->sole()->user_id);
        $this->assertTrue($ho->approvals()->where('role', 'crosschecked')->sole()->is_required);
        $this->assertSame($this->coo->id, $ho->approvals()->where('role', 'approved')->sole()->user_id);
    }

    public function test_project_sr_shows_pending_assignees_without_signature_images(): void
    {
        $crosschecker = $this->actor('Pemeriksa Project', 'manager');
        app(ApprovalPolicies::class)->save($this->scm, $this->data(['crosschecker_id' => $crosschecker->id]));
        $request = $this->pending(kind: 'SR');
        $html = view('filament.pages.scm.partials.request-sheet', ['record' => $request->load(['requester', 'department', 'items', 'approvals.user']), 'sheetEditing' => false])->render();
        $doc = new \DOMDocument;
        @$doc->loadHTML($html);
        $xpath = new \DOMXPath($doc);

        foreach (['acknowledged' => $this->manager->name, 'crosschecked' => $crosschecker->name, 'approved' => $this->coo->name] as $role => $name) {
            $column = $xpath->query('//div[contains(concat(" ",normalize-space(@class)," ")," scm-project-signature-'.$role.' ")]')->item(0);
            $this->assertSame($name, trim($xpath->query('./div[3]', $column)->item(0)->textContent));
            $this->assertSame(0, $xpath->query('.//img', $column)->length);
        }
    }

    public static function signerFields(): array
    {
        return [['supervisor_id'], ['acknowledger_id'], ['crosschecker_id'], ['approver_id'], ['high_approver_id']];
    }

    #[DataProvider('signerFields')]
    public function test_cbo_cannot_be_assigned_to_any_project_approval_position(string $field): void
    {
        $this->expectException(ValidationException::class);
        app(ApprovalPolicies::class)->save($this->scm, $this->data([$field => $this->cbo->id, 'use_amount_escalation' => true]));
    }

    public function test_project_does_not_fall_back_to_ho_when_project_master_is_missing(): void
    {
        app(ApprovalPolicies::class)->save($this->scm, $this->data(['need_type' => 'HO', 'approver_id' => $this->cbo->id]));
        try {
            $this->pending();
            $this->fail('Project must require its own master.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Master approval Project', $e->getMessage());
        }
        $request = Procurement::latest('id')->sole();
        $this->assertSame('draft', $request->status);
        $this->assertNotNull($request->prepared_signed_at);
        $this->assertSame(0, $request->approvals()->count());
    }

    public function test_specific_sr_rule_takes_precedence_over_shared_pr_sr_master(): void
    {
        $policies = app(ApprovalPolicies::class);
        $policies->save($this->scm, $this->data());
        $other = $this->actor('COO I', 'coo-1');
        $policies->save($this->scm, $this->data(['request_kind' => 'SR', 'approver_id' => $other->id]));
        $pr = $this->pending();
        $sr = $this->pending(kind: 'SR');
        $this->assertSame($this->coo->id, $pr->approvals()->where('role', 'approved')->sole()->user_id);
        $this->assertSame($other->id, $sr->approvals()->where('role', 'approved')->sole()->user_id);
    }

    public function test_master_changes_only_affect_new_submissions_and_stale_edits_are_rejected(): void
    {
        $policies = app(ApprovalPolicies::class);
        $policy = $policies->save($this->scm, $this->data());
        $first = $this->pending();
        $other = $this->actor('COO I', 'coo-1');
        $policies->save($this->scm, $this->data(['approver_id' => $other->id, 'version' => $policy->version]));
        $second = $this->pending();
        $this->assertSame($this->coo->id, $first->approvals()->where('role', 'approved')->sole()->user_id);
        $this->assertSame($other->id, $second->approvals()->where('role', 'approved')->sole()->user_id);
        $this->expectException(ValidationException::class);
        $policies->save($this->scm, $this->data(['version' => $policy->version]));
    }

    public function test_named_master_acknowledger_takes_precedence_over_organization_mapping(): void
    {
        $other = $this->actor('Atasan organisasi lain', 'manager');
        $this->staff->employee->update(['supervisor_employee_id' => $other->employee->id]);
        app(ApprovalPolicies::class)->save($this->scm, $this->data());
        $request = $this->pending();
        $this->assertSame($this->manager->id, app(Approvals::class)->next($request)->user_id);
        $this->assertFalse($request->approvals()->where('user_id', $other->id)->exists());
    }

    public function test_custom_ho_master_keeps_manager_own_request_acknowledgment_and_optional_crosscheck_blank(): void
    {
        $this->staff->directPermissions()->sync([]);
        $this->staff = $this->manager;
        $this->staff->directPermissions()->attach(Permission::where('code', 'scm.request')->value('id'));
        $this->staff->unsetRelation('directPermissions');
        app(ApprovalPolicies::class)->save($this->scm, $this->data(['need_type' => 'HO', 'crosschecker_id' => $this->cbo->id,
            'approver_id' => $this->cbo->id, 'crosscheck_mode' => 'above_limit']));
        $request = $this->pending('HO');
        $this->assertSame('skipped', $request->approvals()->where('role', 'acknowledged')->sole()->status);
        $this->assertSame('skipped', $request->approvals()->where('role', 'crosschecked')->sole()->status);
        $this->assertSame('approved', app(Approvals::class)->next($request)->role);
        $this->assertSame($this->cbo->id, app(Approvals::class)->next($request)->user_id);
    }

    public function test_changing_a_signer_to_cbo_or_inactive_blocks_new_project_submissions(): void
    {
        app(ApprovalPolicies::class)->save($this->scm, $this->data());
        $this->coo->employee->update(['position_level' => 'cbo']);
        $this->expectException(ValidationException::class);
        $this->pending();
    }

    public function test_copy_for_one_requester_routes_new_pr_and_sr_without_changing_pending_requests(): void
    {
        $service = app(ApprovalPolicies::class);
        $general = $service->save($this->scm, $this->data());
        $page = Livewire::actingAs($this->scm)->test(MasterApproval::class);
        $page->call('copyApprovalPolicy', $general->id)->set('approvalPolicy.requester_id', (string) $this->staff->id)
            ->set('approvalPolicy.acknowledger_id', '')->call('saveApprovalPolicy')->assertHasNoErrors();
        $specific = ApprovalPolicy::where('requester_id', $this->staff->id)->sole();
        $page->call('editApprovalPolicy', $specific->id)->assertSet('approvalPolicy.requester_id', $this->staff->id);
        $page->set('approvalPolicy.requester_id', 0)->call('saveApprovalPolicy')->assertHasErrors('scm');
        $this->assertSame($this->manager->id, $general->fresh()->acknowledger_id);
        $this->assertSame($general->id, $service->find('APCA', $this->department->id, 'PROJECT', 'PR', $this->manager->id)->id);
        $approvals = app(Approvals::class);
        foreach (['PR', 'SR'] as $kind) {
            $pending = $this->pending(kind: $kind);
            $this->assertSame($this->coo->id, $approvals->next($pending)->user_id);
        }
        $service->delete($this->scm, $specific->id, $specific->version);
        $this->assertSame($this->coo->id, $approvals->next($pending->fresh())->user_id);
        $this->assertSame($this->manager->id, $approvals->next($this->pending())->user_id);
    }

    public function test_a_named_requester_cannot_be_the_final_approver(): void
    {
        $this->expectException(ValidationException::class);
        app(ApprovalPolicies::class)->save($this->scm, $this->data(['requester_id' => $this->coo->id]));
    }

    public function test_single_document_selector_controls_create_edit_and_copy_for_pr_and_sr(): void
    {
        $page = Livewire::actingAs($this->scm)->test(MasterApproval::class)
            ->assertDontSee('scm-approvalPolicy-request_kind')->assertDontSee('Berlaku untuk')
            ->assertSee('PR and SR')->assertSet('approvalDocument', 'PRSR');
        $page->set('approvalDocument', 'PR')->set('approvalPolicy', $this->data())
            ->call('saveApprovalPolicy')->assertHasNoErrors()->assertSet('approvalDocument', 'PR')
            ->assertSet('approvalPolicy.request_kind', 'PR');
        $pr = ApprovalPolicy::sole();
        $this->assertSame('PR', $pr->request_kind);
        $page->set('approvalDocument', 'PRSR')->call('copyApprovalPolicy', $pr->id)
            ->assertSet('approvalDocument', 'PR')->set('approvalDocument', 'SR')
            ->assertSet('approvalPolicy.approver_id', $this->coo->id)
            ->call('saveApprovalPolicy')->assertHasNoErrors()->assertSet('approvalDocument', 'SR');
        $page->call('editApprovalPolicy', $pr->id)->assertSet('approvalDocument', 'PR')
            ->call('newApprovalPolicy')->set('approvalDocument', 'PRSR')
            ->set('approvalPolicy', $this->data())->call('saveApprovalPolicy')->assertHasNoErrors();
        $this->assertSame(['PR', 'SR', 'ALL'], ApprovalPolicy::orderBy('id')->pluck('request_kind')->all());
    }

    public function test_master_can_be_saved_and_edited_through_scm_settings(): void
    {
        $page = Livewire::actingAs($this->scm)->test(MasterApproval::class);
        $page->set('approvalPolicy', $this->data())->call('saveApprovalPolicy')->assertHasNoErrors();
        $policy = ApprovalPolicy::sole();
        $page->call('editApprovalPolicy', $policy->id)->assertSet('approvalPolicy.need_type', 'PROJECT')
            ->assertSet('approvalPolicy.approver_id', $this->coo->id)
            ->assertSee('Master Approval')->assertSet('approvalDocument', 'PRSR')->assertSet('approvalPolicy.crosschecker_id', null);
        $page->call('copyApprovalPolicy', $policy->id)->assertSet('approvalPolicy.version', 0);
        $this->assertSame(1, ApprovalPolicy::count());
        $this->assertFalse(Access::has($this->coo, 'scm.configure'));
    }

    public function test_each_decision_field_is_paired_with_its_signer_and_disabled_until_assigned(): void
    {
        $page = Livewire::actingAs($this->scm)->test(MasterApproval::class);
        $checkRows = function (array $active) use ($page): void {
            $doc = new \DOMDocument;
            $doc->loadHTML($page->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($doc);
            $this->assertSame(4, $xpath->query('//select[starts-with(@id,"scm-approvalPolicy-decision_modes-")]')->length);
            foreach (['supervised' => 'supervisor_id', 'acknowledged' => 'acknowledger_id', 'crosschecked' => 'crosschecker_id', 'approved' => 'approver_id'] as $role => $field) {
                $row = "//div[@aria-labelledby='scm-stage-$role']";
                $this->assertSame(1, $xpath->query("$row//select[@id='scm-approvalPolicy-$field']")->length);
                $select = $xpath->query("$row//select[@id='scm-approvalPolicy-decision_modes-$role']")->item(0);
                $this->assertNotNull($select);
                $enabled = in_array($role, $active, true);
                $this->assertSame(! $enabled, $select->hasAttribute('disabled'));
                $this->assertSame($enabled, $select->hasAttribute('required'));
                $this->assertSame($enabled ? "approvalPolicy.decision_modes.$role" : '', $select->getAttribute('wire:model'));
            }
            $this->assertSame(in_array('crosschecked', $active, true) ? 1 : 0, $xpath->query("//select[@id='scm-approvalPolicy-crosscheck_mode']")->length);
        };
        $checkRows([]);
        $page->set('approvalPolicy', $this->data())->set('approvalPolicy.decision_modes.acknowledged', 'both');
        $checkRows(['acknowledged', 'approved']);
        $page->set('approvalPolicy.supervisor_id', $this->staff->id)->set('approvalPolicy.crosschecker_id', $this->manager->id);
        $checkRows(['supervised', 'acknowledged', 'crosschecked', 'approved']);
        $page->set('approvalPolicy.crosschecker_id', '')->set('approvalPolicy.acknowledger_id', '')->set('approvalPolicy.approver_id', '');
        $checkRows(['supervised']);
        $page->set('approvalPolicy.acknowledger_id', $this->manager->id)->assertSet('approvalPolicy.decision_modes.acknowledged', 'both');
        $checkRows(['supervised', 'acknowledged']);
        $page->call('newApprovalPolicy');
        $checkRows([]);
    }

    public function test_editing_an_existing_master_saves_a_new_signer(): void
    {
        $policy = app(ApprovalPolicies::class)->save($this->scm, $this->data());
        $replacement = $this->actor('Penandatangan pengganti', 'manager');
        Livewire::actingAs($this->scm)->test(MasterApproval::class)
            ->call('editApprovalPolicy', $policy->id)->set('approvalPolicy.version', (string) $policy->version)
            ->set('approvalPolicy.acknowledger_id', (string) $replacement->id)
            ->call('saveApprovalPolicy')->assertHasNoErrors();
        $this->assertSame($replacement->id, $policy->fresh()->acknowledger_id);
    }

    public function test_deleting_master_keeps_existing_approval_steps_and_disables_legacy_fallback(): void
    {
        app(Approvals::class)->saveRoute($this->scm, ['company' => 'APCA', 'department_id' => $this->department->id,
            'acknowledger_id' => $this->manager->id, 'cbo_id' => $this->cbo->id, 'cbo3_id' => $this->coo->id, 'version' => 0]);
        $policy = ApprovalPolicy::sole();
        $request = $this->pending('HO');
        $before = $request->approvals()->orderBy('id')->get()->toArray();
        Livewire::actingAs($this->scm)->test(MasterApproval::class)
            ->call('deleteApprovalPolicy', $policy->id, $policy->version)->assertHasNoErrors();
        $this->assertDatabaseMissing('scm_approval_policies', ['id' => $policy->id]);
        $this->assertDatabaseCount('scm_approval_routes', 0);
        $this->assertSame($before, $request->fresh()->approvals()->orderBy('id')->get()->toArray());
        $this->assertDatabaseHas('scm_audits', ['entity_id' => $policy->id, 'action' => 'hapus_master_approval']);
        try {
            app(Approvals::class)->submissionPlan($this->staff, 'APCA', $this->department->id, false, 'HO', 'PR');
            $this->fail('A removed legacy master must not be used.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
    }

    public function test_deleting_legacy_route_cannot_remove_the_only_cbo_marker_used_by_another_master(): void
    {
        $implicitCbo = $this->actor('CBO lama', 'manager');
        app(Approvals::class)->saveRoute($this->scm, ['company' => 'APCA', 'department_id' => $this->department->id,
            'acknowledger_id' => $this->manager->id, 'cbo_id' => $implicitCbo->id, 'cbo3_id' => null, 'version' => 0]);
        $legacy = ApprovalPolicy::sole();
        $other = Department::create(['code' => 'SECOND-TEAM', 'name' => 'Departemen lainnya']);
        app(ApprovalPolicies::class)->save($this->scm, $this->data(['department_id' => $other->id, 'need_type' => 'HO',
            'approver_id' => $implicitCbo->id]));
        try {
            app(ApprovalPolicies::class)->delete($this->scm, $legacy->id, $legacy->version);
            $this->fail('Another HO master must retain its CBO classification.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('master HO lain', $exception->errors()['scm'][0]);
        }
        $this->assertDatabaseHas('scm_approval_policies', ['id' => $legacy->id]);
        $this->assertDatabaseCount('scm_approval_routes', 1);
    }

    public function test_deleting_master_requires_permission_and_current_version(): void
    {
        $policy = app(ApprovalPolicies::class)->save($this->scm, $this->data());
        try {
            app(ApprovalPolicies::class)->delete($this->staff, $policy->id, $policy->version);
            $this->fail('Unauthorized user deleted master.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        try {
            app(ApprovalPolicies::class)->delete($this->scm, $policy->id, $policy->version + 1);
            $this->fail('Stale master was deleted.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
        $this->assertDatabaseHas('scm_approval_policies', ['id' => $policy->id]);
    }

    public function test_requester_cannot_modify_master_or_change_type_after_number_is_issued(): void
    {
        try {
            app(ApprovalPolicies::class)->save($this->staff, $this->data());
            $this->fail('Requester cannot configure approval.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        app(ApprovalPolicies::class)->save($this->scm, $this->data());
        $request = app(Workflow::class)->saveDraft($this->staff, ['company' => 'APCA', 'kind' => 'PR', 'need_type' => 'HO',
            'date' => today()->toDateString(), 'department_id' => $this->department->id,
            'items' => [['name' => 'Uji', 'specification' => 'Spek', 'quantity' => '1', 'unit' => 'unit']]]);
        $request = app(Signatures::class)->sign($this->staff, $request->id, $request->version);
        Livewire::actingAs($this->staff)->test(PurchaseRequests::class)->call('open', $request->id)->call('editDraft')
            ->set('draft.need_type', 'PROJECT')->call('saveDraft')->assertHasErrors('scm');
        $this->assertSame('HO', $request->fresh()->need_type);
        $this->assertNotNull($request->fresh()->prepared_signed_at);
    }

    public function test_cbo_crosscheck_cannot_be_skipped_on_ho_when_final_approver_is_coo(): void
    {
        app(ApprovalPolicies::class)->save($this->scm, $this->data(['need_type' => 'HO', 'crosschecker_id' => $this->cbo->id,
            'crosscheck_mode' => 'optional']));
        $request = $this->pending('HO');
        $step = app(Approvals::class)->next($request);
        $request = app(Approvals::class)->decide($this->manager, $request->id, $request->version, $step->id, 'sign');
        $step = app(Approvals::class)->next($request);
        $this->assertSame($this->cbo->id, $step->user_id);
        $this->assertTrue($step->is_required);
        $this->expectException(ValidationException::class);
        app(Approvals::class)->decide($this->cbo, $request->id, $request->version, $step->id, 'skip');
    }

    public function test_ho_master_requires_cbo_unless_configured_otherwise(): void
    {
        $this->expectException(ValidationException::class);
        app(ApprovalPolicies::class)->save($this->scm, $this->data(['need_type' => 'HO']));
    }

    public function test_rejection_options_are_saved_per_step_and_frozen_for_each_round(): void
    {
        $policy = app(ApprovalPolicies::class)->save($this->scm, $this->data(['need_type' => 'HO', 'require_ho_cbo' => false]));
        $first = $this->pending('HO');
        $page = Livewire::actingAs($this->scm)->test(MasterApproval::class)
            ->call('editApprovalPolicy', $policy->id)->assertSet('approvalPolicy.decision_modes.acknowledged', 'return')
            ->set('approvalPolicy.decision_modes.acknowledged', 'both')->set('approvalPolicy.decision_modes.approved', 'reject')
            ->call('saveApprovalPolicy')->assertHasNoErrors()->call('editApprovalPolicy', $policy->id)
            ->assertSet('approvalPolicy.decision_modes.approved', 'reject');
        $approvals = app(Approvals::class);
        $reason = 'Anggaran kegiatan belum disetujui.';
        Livewire::actingAs($this->manager)->test(ScmApprovals::class)->call('open', $first->id)
            ->assertDontSee('Reject request')->set('returnReason', $reason)
            ->call('decide', $approvals->next($first)->id, 'reject')->assertForbidden();
        $request = $this->pending('HO');
        $step = $approvals->next($request);
        $final = $request->approvals()->where('role', 'approved')->sole();
        Livewire::actingAs($this->coo)->test(ScmApprovals::class)->call('open', $request->id)
            ->set('returnReason', $reason)->call('decide', $final->id, 'reject')->assertForbidden();
        $this->actingAs($this->scm);
        $page->set('approvalPolicy.decision_modes.acknowledged', 'return')->call('saveApprovalPolicy')->assertHasNoErrors();
        Livewire::actingAs($this->manager)->test(ScmApprovals::class)->call('open', $request->id)
            ->assertSee('Reject request')->assertSee('Return to preparer for revision')
            ->set('returnReason', '        no        ')->call('decide', $step->id, 'reject')->assertHasErrors('reason')
            ->set('returnReason', $reason)->call('decide', $step->id, 'reject')->assertHasNoErrors()->assertSee('Rejected');
        $request->refresh();
        $this->assertSame('rejected', $request->displayStatus());
        $this->assertSame('cancelled', $final->fresh()->status);
        $this->assertFalse($request->hasPreparedSignature());
        $this->assertNull($approvals->next($request));
        $this->assertDatabaseHas('scm_audits', ['actor_id' => $this->manager->id, 'request_id' => $request->id,
            'action' => 'keputusan_persetujuan_ho', 'reason' => $reason]);
        Livewire::actingAs($this->staff)->test(PurchaseRequests::class)->set('statusFilter', 'rejected')
            ->assertSee($request->number)->assertDontSee($first->number)->call('open', $request->id)->assertSee($reason);
        $signed = app(Signatures::class)->sign($this->staff, $request->id, $request->version);
        $again = app(Workflow::class)->submit($this->staff, $signed->id, $signed->version);
        $this->assertSame($request->number, $again->number);
        $this->assertSame('approval', $again->displayStatus());
        $this->assertSame('return', $approvals->next($again)->decision_mode);
        $this->assertSame('rejected', $step->fresh()->status);
        $this->assertSame(2, $again->approval_round);
    }

    public function test_final_approver_can_reject_but_cannot_return_when_disabled(): void
    {
        app(ApprovalPolicies::class)->save($this->scm, $this->data(['decision_modes' => [...ApprovalPolicies::DEFAULT_DECISIONS, 'approved' => 'reject']]));
        $request = $this->pending(kind: 'SR');
        $approvals = app(Approvals::class);
        $request = $approvals->decide($this->manager, $request->id, $request->version, $approvals->next($request)->id, 'sign');
        $step = $approvals->next($request);
        $reason = 'Jasa tidak diperlukan untuk proyek ini.';
        Livewire::actingAs($this->coo)->test(ScmApprovals::class)->call('open', $request->id)
            ->assertDontSee('Return to preparer for revision')->assertSee('Reject request')
            ->set('returnReason', $reason)->call('decide', $step->id, 'return')->assertForbidden();
        $request = $approvals->decide($this->coo, $request->id, $request->version, $step->id, 'reject', $reason);
        $this->assertSame('rejected', $request->displayStatus());
        $this->assertSame('signed', $request->approvals()->where('role', 'acknowledged')->sole()->status);
        $this->assertNull($request->submitted_at);
        $this->expectException(ValidationException::class);
        app(Workflow::class)->submit($this->staff, $request->id, $request->version);
    }

    public function test_unknown_decision_mode_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(ApprovalPolicies::class)->save($this->scm, $this->data(['decision_modes' => [...ApprovalPolicies::DEFAULT_DECISIONS, 'approved' => 'unknown']]));
    }

    public function test_supervisor_and_optional_crosschecker_receive_their_own_options(): void
    {
        $supervisor = $this->actor('SPV Project', 'supervisor');
        $checker = $this->actor('Pemeriksa', 'manager');
        Livewire::actingAs($this->scm)->test(MasterApproval::class)
            ->set('approvalPolicy', $this->data(['supervisor_id' => $supervisor->id, 'crosschecker_id' => $checker->id, 'crosscheck_mode' => 'optional']))
            ->set('approvalPolicy.decision_modes.supervised', 'reject')
            ->set('approvalPolicy.decision_modes.crosschecked', 'both')->call('saveApprovalPolicy')->assertHasNoErrors();
        $request = $this->pending();
        $approvals = app(Approvals::class);
        $step = $approvals->next($request);
        $this->assertTrue($step->allowsDecision('reject'));
        $this->assertFalse($step->allowsDecision('return'));
        $request = $approvals->decide($supervisor, $request->id, $request->version, $step->id, 'sign');
        $request = $approvals->decide($this->manager, $request->id, $request->version, $approvals->next($request)->id, 'sign');
        $step = $approvals->next($request);
        $this->assertTrue($step->allowsDecision('skip'));
        $this->assertTrue($step->allowsDecision('reject'));
        Livewire::actingAs($checker)->test(ScmApprovals::class)->call('open', $request->id)
            ->set('returnReason', 'Lampiran spesifikasi belum sesuai.')->call('decide', $step->id, 'return')
            ->assertHasNoErrors()->assertSee('Revision required');
        $this->assertSame('returned', $request->fresh()->displayStatus());
    }

    public function test_admin_can_change_ho_signers_per_master_and_resubmission_preserves_the_previous_round(): void
    {
        $policies = app(ApprovalPolicies::class);
        $policy = $policies->save($this->scm, $this->data(['need_type' => 'HO', 'request_kind' => 'PR', 'approver_id' => $this->cbo->id]));
        $request = $this->pending('HO');
        $page = Livewire::actingAs($this->scm)->test(MasterApproval::class)
            ->call('editApprovalPolicy', $policy->id)->assertSet('approvalPolicy.require_ho_cbo', true)
            ->set('approvalPolicy.approver_id', (string) $this->coo->id)->call('saveApprovalPolicy')->assertHasErrors('scm')
            ->set('approvalPolicy.require_ho_cbo', false)->call('saveApprovalPolicy')->assertHasNoErrors()
            ->assertSee('CBO Optional')->call('editApprovalPolicy', $policy->id)->assertSet('approvalPolicy.require_ho_cbo', false);
        $this->assertSame($this->cbo->id, $request->approvals()->where('role', 'approved')->sole()->user_id);

        $approvals = app(Approvals::class);
        $request = $approvals->decide($this->manager, $request->id, $request->version, $approvals->next($request)->id, 'return', 'Koreksi alur persetujuan.');
        $this->assertSame('returned', $request->displayStatus());
        Livewire::actingAs($this->staff)->test(PurchaseRequests::class)->call('open', $request->id)
            ->assertSee('Approved by: COO II.')->assertDontSee('Approved by: CBO.');
        $request = app(Signatures::class)->sign($this->staff, $request->id, $request->version);
        $request = app(Workflow::class)->submit($this->staff, $request->id, $request->version);
        $this->assertSame('cancelled', $request->approvals()->where('round', 1)->where('role', 'approved')->sole()->status);
        $this->assertSame([$this->staff->id, $this->manager->id, $this->coo->id], $request->approvals()->where('round', 2)->pluck('user_id')->all());
        $request = $approvals->decide($this->manager, $request->id, $request->version, $approvals->next($request)->id, 'sign');
        $this->assertSame($this->coo->id, $approvals->next($request)->user_id);
        $request = $approvals->decide($this->coo, $request->id, $request->version, $approvals->next($request)->id, 'sign');
        $this->assertSame('submitted', $request->status);
        $this->actingAs($this->scm);
        $page->set('approvalPolicy.require_ho_cbo', true)->set('approvalPolicy.approver_id', $this->cbo->id)
            ->call('saveApprovalPolicy')->assertHasNoErrors();
        $this->assertTrue($policy->fresh()->require_ho_cbo);
    }

    public function test_optional_cbo_keeps_the_configured_crosscheck_mode_and_amount_escalation(): void
    {
        $policies = app(ApprovalPolicies::class);
        $policy = $policies->save($this->scm, $this->data(['need_type' => 'HO', 'request_kind' => 'SR', 'require_ho_cbo' => false,
            'crosschecker_id' => $this->cbo->id, 'crosscheck_mode' => 'above_limit', 'use_amount_escalation' => true]));
        $this->assertFalse($this->pending('HO', 'SR')->approvals()->where('role', 'crosschecked')->sole()->is_required);
        try {
            $this->pending('HO', 'SR', true);
            $this->fail('The high approver is missing.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('di atas Rp5 juta', $exception->getMessage());
        }
        $highApprover = $this->actor('COO III', 'coo-3');
        $policies->save($this->scm, [...$policy->toArray(), 'high_approver_id' => $highApprover->id]);
        $high = $this->pending('HO', 'SR', true);
        $this->assertTrue($high->approvals()->where('role', 'crosschecked')->sole()->is_required);
        $this->assertSame($highApprover->id, $high->approvals()->where('role', 'approved')->sole()->user_id);
        $this->expectException(ValidationException::class);
        $policies->save($this->scm, $this->data(['need_type' => 'HO', 'request_kind' => 'PR']));
    }

    public function test_project_master_still_validates_an_inactive_final_approver(): void
    {
        app(ApprovalPolicies::class)->save($this->scm, $this->data());
        $this->coo->employee->update(['is_active' => false]);
        $this->expectException(ValidationException::class);
        $this->pending();
    }

    public function test_migration_imports_existing_ho_route_without_changing_existing_requests_or_steps(): void
    {
        $route = app(Approvals::class)->saveRoute($this->scm, ['company' => 'APCA', 'department_id' => $this->department->id,
            'acknowledger_id' => $this->manager->id, 'cbo_id' => $this->cbo->id, 'cbo3_id' => $this->coo->id, 'version' => 0]);
        $request = $this->pending('HO');
        $snapshot = fn () => collect(['scm_requests', 'scm_request_approvals'])->map(fn ($table) => DB::table($table)->orderBy('id')->get()
            ->map(fn ($row) => collect((array) $row)->sortKeys()->all())->all())->all();
        $before = $snapshot();
        $migration = require database_path('migrations/2026_10_27_110000_create_scm_approval_policies.php');
        $migration->down();
        $migration->up();
        $policy = ApprovalPolicy::sole();
        $this->assertFalse($policy->uses_legacy_routing);
        $this->assertSame($route->id, $policy->legacy_route_id);
        $this->assertSame('HO', $policy->need_type);
        $this->assertSame($this->cbo->id, $policy->approver_id);
        $this->assertSame($this->coo->id, $policy->high_approver_id);
        $this->assertSame($before, $snapshot());
        $this->assertSame($this->manager->id, app(Approvals::class)->next($request->fresh())->user_id);
    }

    public function test_custom_master_is_not_overwritten_or_deleted_by_legacy_route_updates(): void
    {
        $route = app(Approvals::class)->saveRoute($this->scm, ['company' => 'APCA', 'department_id' => $this->department->id,
            'acknowledger_id' => $this->manager->id, 'cbo_id' => $this->cbo->id, 'cbo3_id' => $this->coo->id, 'version' => 0]);
        $policy = ApprovalPolicy::sole();
        app(ApprovalPolicies::class)->save($this->scm, $this->data(['need_type' => 'HO', 'approver_id' => $this->cbo->id, 'version' => $policy->version]));
        $other = $this->actor('Manager pengaturan lama', 'manager');
        app(Approvals::class)->saveRoute($this->scm, [...$route->getAttributes(), 'acknowledger_id' => $other->id]);
        $request = $this->pending('HO');
        $this->assertSame($this->manager->id, app(Approvals::class)->next($request)->user_id);
        $route->fresh()->delete();
        $this->assertSame(1, ApprovalPolicy::count());
        $this->assertNull($policy->fresh()->legacy_route_id);
        $this->assertSame(0, ApprovalRoute::count());
    }
}
