<?php

namespace App\Filament\Resources\WorkTasks;

use App\Filament\Resources\WorkTasks\Pages\CreateWorkTask;
use App\Filament\Resources\WorkTasks\Pages\EditWorkTask;
use App\Filament\Resources\WorkTasks\Pages\ListWorkTasks;
use App\Filament\Resources\WorkTasks\Pages\ViewWorkTask;
use App\Filament\Resources\WorkTasks\RelationManagers\ActivityHistoryRelationManager;
use App\Filament\Resources\WorkTasks\Schemas\WorkTaskForm;
use App\Filament\Resources\WorkTasks\Tables\WorkTasksTable;
use App\Models\WorkTask;
use App\Support\BadgeCache;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WorkTaskResource extends Resource
{
    protected static ?string $model = WorkTask::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $recordTitleAttribute = 'task_no';

    // pembatasan

    // Supaya admin tetap lihat menu walaupun belum diberi permission manual
    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        return $user !== null
            && (
                $user->is_admin === true
                || $user->hasRole('system-admin')
                || $user->hasPermission('worklogs.view')
                || $user->hasPermission('worklogs.manage')
                || $user->hasPermission('legal-tasks.approve')
            );
    }

    // end pembatasan

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with([
                'category',
                'employee',
                'completedBy',
                'approvedBy',
                'rejectedBy',
                'ticket.category',
                'ticket.permitCompany',
                'ticket.permitKbli',
                'ticket.employee.department',
                'ticket.handlerDepartment',
                'ticket.requesterDepartment',
                'department',
                'project',
            ]);

        $user = auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (
            $user->is_admin === true
            || $user->hasRole('system-admin')
        ) {
            return $query;
        }

        $canApproveLegalTasks = $user->hasPermission('legal-tasks.approve');
        $canViewWorkLogs = $user->hasPermission('worklogs.view')
            || $user->hasPermission('worklogs.manage');

        if (! $canApproveLegalTasks && ! $canViewWorkLogs) {
            return $query->whereRaw('1 = 0');
        }

        $employeeId = $user->employee?->id;
        $departmentIds = $user->accessibleDepartmentIds();
        $hasDepartmentScope = static::currentUserHasDepartmentScope();

        if (
            ! $canApproveLegalTasks
            && ! $employeeId
            && (empty($departmentIds) || ! $hasDepartmentScope)
        ) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(
            function (Builder $workTaskQuery) use (
                $canApproveLegalTasks,
                $canViewWorkLogs,
                $employeeId,
                $departmentIds,
                $hasDepartmentScope
            ): void {
                // CBO melihat seluruh lifecycle keputusan Legal, bukan hanya inbox Pending.
                if ($canApproveLegalTasks) {
                    $workTaskQuery->whereNotNull('approval_status');
                }

                if (! $canViewWorkLogs) {
                    return;
                }

                // Tampilkan work log dari ticket milik employee ini (sebagai requester)
                if ($employeeId) {
                    $workTaskQuery->orWhereHas(
                        'ticket',
                        fn (Builder $ticketQuery) => $ticketQuery->where('employee_id', $employeeId)
                    );
                }

                if ($hasDepartmentScope && ! empty($departmentIds)) {
                    // Setiap department hanya melihat Work Log miliknya sendiri.
                    $workTaskQuery->orWhereIn('department_id', $departmentIds);
                }
            }
        );
    }

    // end pembatasan

    protected static function currentUserHasDepartmentScope(): bool
    {
        $user = auth()->user();

        return $user !== null
            && (
                $user->is_admin === true
                || $user->hasRole('system-admin')
                || $user->hasPermission('worklogs.manage')
                || $user->hasPermission('worklogs.view')
                || $user->hasRole('department-manager')
            );
    }

    // end pembatasan

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user !== null
            && (
                $user->hasPermission('worklogs.view')
                || $user->hasPermission('worklogs.manage')
                || $user->hasPermission('legal-tasks.approve')
            );
    }

    public static function canView(Model $record): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        if (
            $user->is_admin === true
            || $user->hasRole('system-admin')
        ) {
            return true;
        }

        if (
            $record instanceof WorkTask
            && $user->hasPermission('legal-tasks.approve')
            && $record->approval_status !== null
        ) {
            return true;
        }

        return (
            $user->hasPermission('worklogs.view')
            || $user->hasPermission('worklogs.manage')
            || $user->hasPermission('legal-tasks.approve')
        )
            && (
                (
                    $user->employee?->id
                    && (int) $record->ticket?->employee_id
                        === (int) $user->employee->id
                )
                || (
                    static::currentUserHasDepartmentScope()
                    && $user->canAccessDepartment(
                        $record->department_id
                    )
                )
            );
    }

    // end

    public static function canCreate(): bool
    {
        return auth()->user()
            ?->hasPermission('worklogs.manage') === true;
    }

    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();

        return $record instanceof WorkTask
            && $record->canUpdateExecutionBy($user);
    }

    public static function canDelete(Model $record): bool
    {
        $user = auth()->user();

        return $user !== null
            && (
                $user->is_admin === true
                || $user->hasRole('system-admin')
            )
            && static::canView($record);
    }

    public static function canDeleteAny(): bool
    {
        $user = auth()->user();

        return $user !== null
            && (
                $user->is_admin === true
                || $user->hasRole('system-admin')
            );
    }

    // end pembatasan

    public static function form(Schema $schema): Schema
    {
        return WorkTaskForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WorkTasksTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ActivityHistoryRelationManager::class,
        ];
    }

    public static function getNavigationLabel(): string
    {
        return __('Work Logs');
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if (! $user) {
            return null;
        }

        return BadgeCache::remember('work_tasks', (int) $user->id, static function () use ($user): ?string {
            if ($user->hasPermission('legal-tasks.approve')) {
                $count = WorkTask::query()->where('approval_status', 'pending')->count();
            } elseif ($user->is_admin === true || $user->hasRole('system-admin')) {
                $count = WorkTask::query()->where('status', 'planned')->count();
            } else {
                $departmentIds = $user->accessibleDepartmentIds();

                if (empty($departmentIds)) {
                    return null;
                }

                $count = WorkTask::query()
                    ->where('status', 'planned')
                    ->whereIn('department_id', $departmentIds)
                    ->count();
            }

            return $count > 0 ? (string) $count : null;
        });
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getModelLabel(): string
    {
        return __('Work Log');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Work Logs');
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Daily Reports';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkTasks::route('/'),
            'create' => CreateWorkTask::route('/create'),
            'view' => ViewWorkTask::route('/{record}'),
            'edit' => EditWorkTask::route('/{record}/edit'),
        ];
    }
}
