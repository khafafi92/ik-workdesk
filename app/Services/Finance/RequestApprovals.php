<?php

namespace App\Services\Finance;

use App\Models\FinanceRequest;
use App\Models\FinanceRequestPolicy;
use App\Models\Scm\ApprovalPolicy;
use App\Models\Scm\ApprovalRoute;
use App\Models\User;
use App\Services\ApprovalRequester;
use App\Services\Scm\Access;
use App\Services\Scm\ApprovalPolicies;
use App\Services\Scm\Approvals;
use App\Services\Scm\Workflow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RequestApprovals
{
    private const STEPS = [
        'payment' => ['Approved'],
        'reimbursement' => ['Approved', 'Checked', 'Received'],
    ];

    public static function steps(string $kind, string $company): array
    {
        return self::usesVoucherMaster($kind, $company) ? ['Acknowledged', 'Approved'] : self::STEPS[$kind];
    }

    private static function usesVoucherMaster(string $kind, string $company): bool
    {
        return $company === 'KPMOG' && in_array($kind, ['payment', 'expense_report'], true);
    }

    public static function canConfigure(?User $user): bool
    {
        return Access::has($user, 'scm.configure');
    }

    public static function companies(string $kind): array
    {
        return match ($kind) {
            'expense_report' => ['KPMOG'],
            'reimbursement' => ['APCA'],
            default => FinanceRequest::COMPANIES,
        };
    }

    public function save(User $actor, string $company, string $kind, array $reviewers, int $version, int $departmentId = 0, ?int $expectedPolicyId = null, int $requesterId = 0): void
    {
        abort_unless(self::canConfigure($actor), 403);
        abort_unless(isset(self::STEPS[$kind]) && in_array($company, self::companies($kind), true), 422);
        Validator::make(['department' => $departmentId], [
            'department' => ['integer', Rule::when($departmentId !== 0, Rule::exists('departments', 'id'))],
        ])->validate();
        $scope = ['company' => $company, 'kind' => $kind, 'approval_department_id' => $departmentId, 'requester_id' => $requesterId];
        $reviewers = Validator::make(['reviewers' => $reviewers], [
            'reviewers' => 'required|array|list|size:'.count(self::steps($kind, $company)),
            'reviewers.*' => 'required|integer|distinct|exists:users,id',
        ], ['reviewers.*.distinct' => 'Pilih akun yang berbeda untuk setiap tahap.'])->validate()['reviewers'];
        $reviewers = array_values(array_map('intval', $reviewers));
        ApprovalRequester::validate($requesterId, self::usesVoucherMaster($kind, $company) ? array_slice($reviewers, 1) : $reviewers);
        $users = User::with('employee')->findMany($reviewers)->keyBy('id');
        foreach ($reviewers as $step => $id) {
            if (! $users->get($id)?->isActiveForAccess()) {
                throw ValidationException::withMessages(["reviewers.$step" => 'Pilih akun yang masih aktif.']);
            }
        }

        try {
            DB::transaction(function () use ($actor, $scope, $reviewers, $version, $expectedPolicyId): void {
                $policy = FinanceRequestPolicy::where($scope)->lockForUpdate()->first();
                if (($policy?->version ?? 0) !== $version || ($expectedPolicyId !== null && $policy?->id !== $expectedPolicyId)) {
                    throw ValidationException::withMessages(['policy' => 'Aturan sudah diperbarui. Muat ulang sebelum menyimpan.']);
                }
                $before = $policy?->reviewers;
                $policy ??= new FinanceRequestPolicy($scope);
                $policy->fill(['reviewers' => $reviewers, 'version' => $version + 1])->save();
                app(Workflow::class)->audit($actor, $policy, 'master_approval_finance_request', [
                    ...$scope, 'before' => $before, 'after' => $reviewers, 'version' => $policy->version,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['policy' => 'Aturan sudah diperbarui. Muat ulang sebelum menyimpan.']);
        }
    }

    public function delete(User $actor, string $company, string $kind, int $id, int $version): int
    {
        abort_unless(self::canConfigure($actor), 403);
        abort_unless(isset(self::STEPS[$kind]) && in_array($company, self::companies($kind), true), 422);

        return DB::transaction(function () use ($actor, $company, $kind, $id, $version): int {
            $policy = FinanceRequestPolicy::where(compact('company', 'kind'))->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($policy->version !== $version) {
                throw ValidationException::withMessages(['policy' => 'Aturan sudah diperbarui. Muat ulang sebelum menghapus.']);
            }
            app(Workflow::class)->audit($actor, $policy, 'delete_finance_request_approval_policy', [
                'company' => $company, 'kind' => $kind, 'approval_department_id' => $policy->approval_department_id,
                'requester_id' => $policy->requester_id, 'before' => $policy->reviewers, 'version' => $policy->version,
            ]);
            $policy->delete();

            return (int) $policy->approval_department_id;
        }, 3);
    }

    public function plan(FinanceRequest $request): array
    {
        $usesVoucherMaster = self::usesVoucherMaster($request->kind, $request->company);
        $masterKind = $usesVoucherMaster ? 'payment' : $request->kind;
        $policy = FinanceRequestPolicy::where(['company' => $request->company, 'kind' => $masterKind])
            ->whereIn('approval_department_id', [0, (int) $request->department_id])
            ->whereIn('requester_id', [0, $request->requesterId()])->orderByDesc('requester_id')
            ->orderByDesc('approval_department_id')->first();
        $steps = self::steps($request->kind, $request->company);
        $reviewers = $policy?->reviewersForSteps() ?? [];
        if (count($reviewers) !== count($steps) || in_array('', $reviewers, true)) {
            if (! $usesVoucherMaster && ($scmPlan = $this->planFromScm($request))) {
                return $scmPlan;
            }

            if ($usesVoucherMaster) {
                throw ValidationException::withMessages(['request' => 'Tetapkan Acknowledged by dan Approved by di Master Approval PV / ER sebelum mengirim pengajuan.']);
            }

            throw ValidationException::withMessages(['request' => $policy
                ? 'Lengkapi semua tahap approval di Master Approval sebelum pengajuan dikirim.'
                : 'Aturan approval belum tersedia di Master Approval untuk perusahaan dan departemen ini. Hubungi pengelola Master Approval.']);
        }
        if ($usesVoucherMaster && (int) $reviewers[0] === $request->requesterId()) {
            array_shift($reviewers);
            array_shift($steps);
        }
        $users = User::with('employee')->findMany($reviewers)->keyBy('id');

        return array_map(function ($label, $step) use ($request, $users, $reviewers): array {
            $user = $users->get($reviewers[$step] ?? null);
            if (! $user?->isActiveForAccess() || (int) $user->id === $request->requesterId()) {
                throw ValidationException::withMessages(['request' => "Tahap {$label} memerlukan approver aktif yang berbeda dari pemohon. Hubungi pengelola Master Approval."]);
            }

            return ['step' => $step + 1, 'label' => $label, 'user_id' => $user->id, 'reviewer_name' => $user->name];
        }, $steps, array_keys($steps));
    }

    private function planFromScm(FinanceRequest $request): ?array
    {
        if (! $request->company || ! $request->department_id) {
            return null;
        }

        $high = (int) ($request->total_minor ?? 0) > Approvals::LIMIT_MINOR;
        $source = $request->procurement;
        $policy = app(ApprovalPolicies::class)->find($request->company, (int) $request->department_id, $source?->need_type ?? 'HO', $source ? 'PR' : 'ALL');
        if (! $source) {
            $policy ??= ApprovalPolicy::where('company', $request->company)
                ->where('requester_id', 0)
                ->where('department_id', (int) $request->department_id)
                ->first();
        }

        $steps = [];

        if ($policy && ! $policy->uses_legacy_routing) {
            $approverId = ($high && $policy->use_amount_escalation && $policy->high_approver_id)
                ? $policy->high_approver_id
                : $policy->approver_id;

            if ($policy->supervisor_id && (int) $policy->supervisor_id !== $request->requesterId()) {
                $steps[] = ['label' => 'Supervisor', 'user_id' => (int) $policy->supervisor_id];
            }
            if ($policy->acknowledger_id && (int) $policy->acknowledger_id !== $request->requesterId()) {
                $steps[] = ['label' => 'Acknowledged', 'user_id' => (int) $policy->acknowledger_id];
            }
            $crosscheckRequired = $policy->crosschecker_id
                && ($policy->crosscheck_mode === 'always'
                    || ($policy->crosscheck_mode === 'above_limit' && $high));
            if ($crosscheckRequired && (int) $policy->crosschecker_id !== $request->requesterId()) {
                $steps[] = ['label' => 'Crosschecked', 'user_id' => (int) $policy->crosschecker_id];
            }
            if ($approverId) {
                $steps[] = ['label' => 'Approved', 'user_id' => (int) $approverId];
            }
        } elseif ($route = ApprovalRoute::where('company', $request->company)->where('department_id', (int) $request->department_id)->first()) {
            $approverId = ($high && $route->cbo3_id) ? $route->cbo3_id : $route->cbo_id;

            if ($route->acknowledger_id && (int) $route->acknowledger_id !== $request->requesterId()) {
                $steps[] = ['label' => 'Acknowledged', 'user_id' => (int) $route->acknowledger_id];
            }
            if ($route->cbo_id && (int) $route->cbo_id !== (int) $approverId && (int) $route->cbo_id !== $request->requesterId()) {
                $steps[] = ['label' => 'Crosschecked', 'user_id' => (int) $route->cbo_id];
            }
            if ($approverId) {
                $steps[] = ['label' => 'Approved', 'user_id' => (int) $approverId];
            }
        } else {
            return null;
        }

        if ($steps === []) {
            return null;
        }

        $users = User::with('employee')->findMany(array_column($steps, 'user_id'))->keyBy('id');
        $resolved = [];

        foreach ($steps as $index => $step) {
            $user = $users->get($step['user_id']);
            if (! $user?->isActiveForAccess() || (int) $user->id === $request->requesterId()) {
                throw ValidationException::withMessages([
                    'request' => "Tahap {$step['label']} di Master Approval memerlukan approver aktif yang berbeda dari pemohon.",
                ]);
            }

            $resolved[] = [
                'step' => $index + 1,
                'label' => $step['label'],
                'user_id' => $user->id,
                'reviewer_name' => $user->name,
            ];
        }

        return $resolved;
    }
}
