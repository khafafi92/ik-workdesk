<?php

namespace App\Services\Scm;

use App\Models\Scm\ApprovalPolicy;
use App\Models\Scm\ApprovalRoute;
use App\Models\Scm\CbeApproval;
use App\Models\Scm\CbeApprovalPolicy;
use App\Models\Scm\Procurement;
use App\Models\Scm\ReceiptRoute;
use App\Models\Scm\RequestApproval;
use App\Models\User;
use App\Services\Travel\TravelAccess;
use App\Support\RequestMemo;
use Illuminate\Database\Eloquent\Builder;

class Access
{
    public static function has(?User $user, string $permission): bool
    {
        if (! $user || ! $user->isActiveForAccess()) {
            return false;
        }
        if ($user->isSystemAdministrator()) {
            return true;
        }
        $user->loadMissing(['directPermissions', 'roles.permissions']);

        return $user->directPermissions->contains(fn ($p) => $p->is_active && $p->code === $permission)
            || $user->roles->contains(fn ($role) => $role->is_active && $role->permissions->contains(fn ($p) => $p->is_active && $p->code === $permission));
    }

    public static function manages(?User $user, ?Procurement $request = null): bool
    {
        if ($user?->isSystemAdministrator()) {
            return true;
        }
        if (! $user || ! self::hasProcessingPermission($user)) {
            return false;
        }

        return ! $request || self::scopeProcessing(Procurement::whereKey($request->id), $user)->exists();
    }

    private static function hasProcessingPermission(User $user): bool
    {
        return self::has($user, 'scm.process') || self::has($user, 'ga.process')
            || self::has($user, 'scm.process-kpmog') || self::has($user, 'scm.process-apca');
    }

    public static function canProcessNeedType(?User $user, string $needType): bool
    {
        return self::has($user, 'scm.process') || ($needType === 'HO'
            ? self::has($user, 'ga.process')
            : self::has($user, 'scm.process-kpmog') || self::has($user, 'scm.process-apca'));
    }

    public static function scopeProcessing(Builder $query, User $user, ?string $needType = null, bool $includeSupervised = false): Builder
    {
        if ($needType !== null) {
            $query->where('need_type', $needType);
        }
        if ($user->isSystemAdministrator()) {
            return $query;
        }
        if (! self::hasProcessingPermission($user)) {
            return $query->whereRaw('1 = 0');
        }

        $matching = ReceiptRoute::select('id')
            ->whereColumn('scm_receipt_routes.company', 'scm_requests.company')
            ->whereColumn('scm_receipt_routes.need_type', 'scm_requests.need_type');
        $assigned = (clone $matching)->where('is_active', true)
            ->where(function ($route) use ($user, $includeSupervised) {
                $route->where('receiver_id', $user->id);
                if ($includeSupervised) {
                    $route->orWhere('supervisor_id', $user->id);
                }
            });

        $departments = $user->accessibleDepartmentIds();

        return $query->whereNotIn('status', ['draft', 'approval'])
            ->where(function ($records) use ($user, $matching, $assigned, $includeSupervised, $departments) {
                $records->where(fn ($pending) => $pending->where('status', 'submitted')->whereExists($assigned->toBase()))
                    ->orWhere(fn ($unconfigured) => $unconfigured->where('status', 'submitted')
                        ->whereNotExists($matching->toBase())->whereIn('department_id', $departments))
                    ->orWhere(fn ($legacy) => $legacy->where('status', '!=', 'submitted')
                        ->whereNull('receipt_supervisor_id')->whereIn('department_id', $departments))
                    ->orWhere(fn ($received) => $received->where('status', '!=', 'submitted')
                        ->whereNotNull('receipt_supervisor_id')->where('scm_pic_id', $user->id));
                if ($includeSupervised) {
                    $records->orWhere(fn ($received) => $received->where('status', '!=', 'submitted')
                        ->where('receipt_supervisor_id', $user->id));
                }
            })
            ->when(! self::has($user, 'scm.process'), fn ($query) => $query->where(function ($scope) use ($user): void {
                $scope->whereRaw('1 = 0');
                if (self::has($user, 'ga.process')) {
                    $scope->orWhere('need_type', 'HO');
                }
                foreach (['KPMOG', 'APCA'] as $company) {
                    if (self::has($user, 'scm.process-'.strtolower($company))) {
                        $scope->orWhere(fn ($project) => $project->where('need_type', 'PROJECT')->where('company', $company));
                    }
                }
            }));
    }

    public static function canChooseRequester(?User $user, string $kind): bool
    {
        return in_array($kind, ['PR', 'SR'], true) && $user?->isSystemAdministrator();
    }

    public static function canSignRequestedBy(?User $user, string $kind, int $requesterId): bool
    {
        return self::has($user, 'scm.request')
            && ($requesterId === (int) $user->id || ($kind === 'PR' && $user->isSystemAdministrator()));
    }

    public static function authors(User $user, Procurement $request): bool
    {
        return $user->isSystemAdministrator() || (self::has($user, 'scm.request') && (int) $request->requester_id === (int) $user->id);
    }

    public static function scopeMine(Builder $query, User $user): Builder
    {
        if ($user->isSystemAdministrator()) {
            return $query;
        }

        return $query->where(function ($query) use ($user): void {
            if (! self::has($user, 'scm.request')) {
                $query->whereRaw('1 = 0');

                return;
            }
            $query->where('requester_id', $user->id);
        });
    }

    public static function approves(?User $user): bool
    {
        if ($user?->isSystemAdministrator()) {
            return true;
        }

        if (! $user || ! $user->isActiveForAccess()) {
            return false;
        }

        return RequestMemo::remember("scm.approves.{$user->id}", static fn (): bool => (
            ApprovalRoute::where('acknowledger_id', $user->id)->orWhere('cbo_id', $user->id)->orWhere('cbo3_id', $user->id)->exists()
            || ApprovalPolicy::where('supervisor_id', $user->id)->orWhere('acknowledger_id', $user->id)->orWhere('crosschecker_id', $user->id)
                ->orWhere('approver_id', $user->id)->orWhere('high_approver_id', $user->id)->exists()
            || RequestApproval::where('user_id', $user->id)->where('role', '!=', 'requested')->exists()
            || CbeApproval::where('user_id', $user->id)->where('role', '!=', 'prepared')->exists()
            || CbeApprovalPolicy::where('acknowledger_id', $user->id)->orWhere('crosschecker_id', $user->id)->orWhere('approver_id', $user->id)->exists()
        ));
    }

    public static function signs(?User $user): bool
    {
        return self::has($user, 'scm.request') || self::manages($user) || self::approves($user)
            || TravelAccess::canCreate($user, 'spd') || TravelAccess::canCreate($user, 'lpj')
            || self::has($user, 'travel.approve');
    }

    public static function viewsRequest(User $user, Procurement $request): bool
    {
        return self::authors($user, $request)
            || self::scopeProcessing(Procurement::whereKey($request->id), $user, includeSupervised: true)->exists()
            || ($user->isActiveForAccess()
            && $request->approvals()->where('user_id', $user->id)->where('role', '!=', 'requested')->exists());
    }

    public static function views(User $user, Procurement $request): bool
    {
        return self::authors($user, $request) || self::manages($user, $request);
    }

    public static function scope(Builder $query, User $user): Builder
    {
        if ($user->isSystemAdministrator()) {
            return $query;
        }

        return $query->where(function ($query) use ($user): void {
            $query->where(fn ($own) => self::scopeMine($own, $user));
            if (self::manages($user)) {
                $query->orWhere(fn ($q) => self::scopeProcessing($q, $user));
            }
        });
    }
}
