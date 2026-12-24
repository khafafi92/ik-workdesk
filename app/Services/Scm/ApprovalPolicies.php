<?php

namespace App\Services\Scm;

use App\Models\Scm\ApprovalPolicy;
use App\Models\Scm\ApprovalRoute;
use App\Models\User;
use App\Services\ApprovalRequester;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ApprovalPolicies
{
    public const NEED_TYPES = ['HO' => 'Kebutuhan HO', 'PROJECT' => 'Kebutuhan Project'];

    public const KINDS = ['ALL' => 'PR dan SR', 'PR' => 'PR', 'SR' => 'SR'];

    public const DECISION_MODES = ['return' => 'Minta revisi', 'reject' => 'Tolak', 'both' => 'Minta revisi atau tolak'];

    public const DEFAULT_DECISIONS = ['supervised' => 'return', 'acknowledged' => 'return', 'crosschecked' => 'return', 'approved' => 'return'];

    public const CROSSCHECK_MODES = ['always' => 'Wajib', 'above_limit' => 'Wajib di atas Rp5 juta, opsional lainnya', 'optional' => 'Opsional'];

    public static function defaults(): array
    {
        return ['company' => 'APCA', 'department_id' => '', 'need_type' => 'HO', 'request_kind' => 'ALL',
            'requester_id' => 0, 'decision_modes' => self::DEFAULT_DECISIONS,
            'supervisor_id' => '', 'acknowledger_id' => '', 'crosschecker_id' => '', 'approver_id' => '',
            'require_ho_cbo' => true, 'use_amount_escalation' => true, 'high_approver_id' => '', 'crosscheck_mode' => 'above_limit', 'version' => 0];
    }

    public function find(string $company, int $departmentId, string $needType, string $kind, int $requesterId = 0): ?ApprovalPolicy
    {
        return ApprovalPolicy::where('company', $company)->where('department_id', $departmentId)->where('need_type', $needType)
            ->whereIn('requester_id', [0, $requesterId])->orderByDesc('requester_id')
            ->whereIn('request_kind', [$kind, 'ALL'])->orderByRaw('CASE WHEN request_kind = ? THEN 0 ELSE 1 END', [$kind])->first();
    }

    public function isCbo(User $user): bool
    {
        $user->loadMissing(['employee', 'roles']);

        return $user->employee?->position_level === 'cbo'
            || preg_match('/\bCBO\b|Chief\s+Business\s+Officer/i', $user->employee?->position ?? '') === 1
            || $user->roles->contains(fn ($role) => $role->is_active && $role->code === 'cbo')
            || ApprovalRoute::where('cbo_id', $user->id)->exists();
    }

    private function validateSigner(User $user, string $needType): void
    {
        if (! $user->isActiveForAccess()) {
            throw ValidationException::withMessages(['scm' => 'Penandatangan harus memakai akun aktif.']);
        }
        if ($needType === 'PROJECT' && $this->isCbo($user)) {
            throw ValidationException::withMessages(['scm' => 'CBO hanya untuk kebutuhan HO dan tidak dapat ditetapkan pada approval Project.']);
        }
    }

    private function requireHoCbo(?User $crosschecker, User $approver): void
    {
        if (! $this->isCbo($approver) && (! $crosschecker || ! $this->isCbo($crosschecker))) {
            throw ValidationException::withMessages(['scm' => 'Aturan HO ini mewajibkan CBO. Pilih CBO pada Crosschecked by atau Approved by.']);
        }
    }

    public function save(User $actor, array $data, ?int $expectedPolicyId = null): ApprovalPolicy
    {
        abort_unless(Access::has($actor, 'scm.configure'), 403);
        $data = Validation::make($data, [
            'company' => ['required', Rule::in(array_keys(config('scm.companies')))],
            'department_id' => 'required|integer|exists:departments,id',
            'need_type' => ['required', Rule::in(array_keys(self::NEED_TYPES))],
            'request_kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'requester_id' => 'sometimes|required|integer|min:0',
            'require_ho_cbo' => 'sometimes|boolean',
            'decision_modes' => ['nullable', 'array:'.implode(',', array_keys(self::DEFAULT_DECISIONS)), 'required_array_keys:'.implode(',', array_keys(self::DEFAULT_DECISIONS))],
            'decision_modes.*' => ['required', 'string', Rule::in(array_keys(self::DECISION_MODES))],
            'supervisor_id' => 'nullable|integer|exists:users,id', 'acknowledger_id' => 'nullable|integer|exists:users,id',
            'crosschecker_id' => 'nullable|integer|exists:users,id', 'approver_id' => 'required|integer|exists:users,id',
            'use_amount_escalation' => 'required|boolean', 'high_approver_id' => 'nullable|integer|exists:users,id',
            'crosscheck_mode' => ['required', Rule::in(array_keys(self::CROSSCHECK_MODES))], 'version' => 'required|integer|min:0',
        ])->validate();
        $data['version'] = (int) $data['version'];
        $data['requester_id'] = (int) ($data['requester_id'] ?? 0);
        $data['require_ho_cbo'] = $data['need_type'] !== 'HO' || (bool) ($data['require_ho_cbo'] ?? true);
        if (! $data['use_amount_escalation']) {
            $data['high_approver_id'] = null;
        }
        ApprovalRequester::validate($data['requester_id'], [$data['crosschecker_id'] ?? null, $data['approver_id'], $data['high_approver_id'] ?? null]);
        foreach (['supervisor_id', 'acknowledger_id', 'crosschecker_id', 'approver_id', 'high_approver_id'] as $field) {
            if (! empty($data[$field])) {
                $this->validateSigner(User::findOrFail($data[$field]), $data['need_type']);
            }
        }
        if ($data['need_type'] === 'HO' && $data['require_ho_cbo']) {
            $crosschecker = ! empty($data['crosschecker_id']) ? User::findOrFail($data['crosschecker_id']) : null;
            $this->requireHoCbo($crosschecker, User::findOrFail($data['approver_id']));
            if ($data['use_amount_escalation'] && ! empty($data['high_approver_id'])) {
                $this->requireHoCbo($crosschecker, User::findOrFail($data['high_approver_id']));
            }
        }

        return DB::transaction(function () use ($actor, $data, $expectedPolicyId): ApprovalPolicy {
            $policy = ApprovalPolicy::where(collect($data)->only(['company', 'department_id', 'need_type', 'request_kind', 'requester_id'])->all())->lockForUpdate()->first();
            if (($policy?->version ?? 0) !== $data['version'] || ($expectedPolicyId !== null && $policy?->id !== $expectedPolicyId)) {
                throw ValidationException::withMessages(['scm' => $policy && $data['version'] === 0
                    ? 'Aturan untuk pemohon dan cakupan ini sudah ada. Gunakan Edit pada daftar master atau pilih pemohon lain.'
                    : 'Master approval berubah. Buka ulang sebelum menyimpan.']);
            }
            unset($data['version']);
            $modes = $data['decision_modes'] ?? $policy?->decision_modes ?? self::DEFAULT_DECISIONS;
            $data['decision_modes'] = $modes == self::DEFAULT_DECISIONS ? null : $modes;
            $before = $policy?->getAttributes();
            $policy ??= new ApprovalPolicy;
            $policy->fill([...$data, 'uses_legacy_routing' => false, 'legacy_route_id' => null]);
            $policy->version = ($policy->version ?? 0) + 1;
            $policy->save();
            app(Workflow::class)->audit($actor, $policy, 'pengaturan_master_approval', ['before' => $before, 'after' => $policy->getAttributes()]);

            return $policy;
        });
    }

    public function delete(User $actor, int $id, int $version): void
    {
        abort_unless(Access::has($actor, 'scm.configure'), 403);
        DB::transaction(function () use ($actor, $id, $version): void {
            $policy = ApprovalPolicy::query()->lockForUpdate()->findOrFail($id);
            if ((int) $policy->version !== $version) {
                throw ValidationException::withMessages(['scm' => 'Master approval berubah. Muat ulang sebelum menghapus.']);
            }
            $legacy = (int) $policy->requester_id === 0 && $policy->need_type === 'HO' && $policy->request_kind === 'ALL'
                ? ApprovalRoute::where('company', $policy->company)->where('department_id', $policy->department_id)->lockForUpdate()->first()
                : null;
            $legacyCbo = $legacy ? User::find($legacy->cbo_id) : null;
            $wasCbo = $legacyCbo && $this->isCbo($legacyCbo);
            app(Workflow::class)->audit($actor, $policy, 'hapus_master_approval', ['before' => $policy->getAttributes(), 'legacy_route' => $legacy?->getAttributes()]);
            $policy->delete();
            $legacy?->delete();
            if ($wasCbo && ! $this->isCbo($legacyCbo) && ApprovalPolicy::where('need_type', 'HO')->where('require_ho_cbo', true)
                ->where(fn ($query) => $query->where('crosschecker_id', $legacyCbo->id)->orWhere('approver_id', $legacyCbo->id)
                    ->orWhere('high_approver_id', $legacyCbo->id))->exists()) {
                throw ValidationException::withMessages(['scm' => 'Penandatangan CBO masih dipakai master HO lain. Tetapkan jabatan CBO di data Employee sebelum menghapus master ini.']);
            }
        });
    }

    public function syncLegacy(ApprovalRoute $route): void
    {
        $policy = ApprovalPolicy::where('company', $route->company)->where('department_id', $route->department_id)
            ->where('need_type', 'HO')->where('request_kind', 'ALL')->where('requester_id', 0)->first();
        if ($policy && ! $policy->uses_legacy_routing && $policy->legacy_route_id === null) {
            return;
        }
        $legacyRouting = $policy?->uses_legacy_routing ?? true;
        $policy ??= new ApprovalPolicy;
        $policy->fill(['company' => $route->company, 'department_id' => $route->department_id, 'need_type' => 'HO', 'request_kind' => 'ALL',
            'acknowledger_id' => $route->acknowledger_id, 'crosschecker_id' => $route->cbo_id, 'approver_id' => $route->cbo_id,
            'use_amount_escalation' => true, 'high_approver_id' => $route->cbo3_id, 'crosscheck_mode' => 'above_limit',
            'uses_legacy_routing' => $legacyRouting, 'legacy_route_id' => $route->id, 'version' => $route->version])->save();
    }

    public function plan(User $actor, string $company, int $departmentId, bool $high, string $needType, string $kind): ?array
    {
        $policy = $this->find($company, $departmentId, $needType, $kind, $actor->id);
        if (! $policy || $policy->uses_legacy_routing) {
            if ($needType === 'HO') {
                return null;
            }
            throw ValidationException::withMessages(['scm' => 'Master approval Project untuk perusahaan, divisi, dan jenis PR/SR ini belum diatur.']);
        }
        $policy->load(['supervisor', 'acknowledger', 'crosschecker', 'approver', 'highApprover']);
        if ($high && $policy->use_amount_escalation && ! $policy->high_approver_id) {
            throw ValidationException::withMessages(['scm' => 'Approved by untuk pengajuan di atas Rp5 juta belum ditetapkan pada master approval.']);
        }
        $approver = $high && $policy->use_amount_escalation ? $policy->highApprover : $policy->approver;
        foreach (array_filter([$policy->supervisor, $policy->acknowledger, $policy->crosschecker, $approver]) as $signer) {
            $this->validateSigner($signer, $needType);
        }
        $requireCbo = $needType === 'HO' && ($policy->require_ho_cbo ?? true);
        if ($requireCbo) {
            $this->requireHoCbo($policy->crosschecker, $approver);
        }

        return ['is_custom' => true, 'route' => $policy, 'supervisor' => $policy->supervisor, 'acknowledger' => $policy->acknowledger,
            'crosschecker' => $policy->crosschecker, 'approver' => $approver,
            'crosscheck_required' => $policy->crosschecker !== null && ($policy->crosscheck_mode === 'always'
                || ($policy->crosscheck_mode === 'above_limit' && $high) || ($requireCbo && ! $this->isCbo($approver))),
            'manager_request' => $policy->acknowledger_id === $actor->id];
    }
}
