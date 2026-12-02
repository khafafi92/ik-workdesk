<?php

namespace App\Filament\Resources\Tickets;

use App\Filament\Resources\Tickets\Pages\CreateTicket;
use App\Filament\Resources\Tickets\Pages\EditTicket;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Filament\Resources\Tickets\Schemas\TicketForm;
use App\Filament\Resources\Tickets\Tables\TicketsTable;
use App\Models\Ticket;
use App\Models\User;
use App\Support\BadgeCache;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TicketResource extends Resource
{
    protected static ?string $model = Ticket::class;

    protected static ?string $slug = 'service-desk';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?string $recordTitleAttribute = 'ticket_no';

    public static function getGloballySearchableAttributes(): array
    {
        return [
            'ticket_no',
            'subject',
            'employee.name',
            'workTasks.employee.name',
        ];
    }

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return "{$record->ticket_no} — {$record->subject}";
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Requester' => $record->employee?->name ?? '-',
            'Status' => str($record->status)->replace('_', ' ')->title()->toString(),
        ];
    }

    // pembatasan

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user !== null
            && (
                $user->hasPermission('tickets.view')
                || $user->hasPermission('tickets.create')
                || $user->hasPermission('tickets.manage')
            );
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with([
                'employee.department',
                'assignments.department',
                'workTasks.employee',
                'permitCompany',
                'permitKbli',
            ]);

        $user = auth()->user();

        if (
            ! $user
            || (
                ! $user->hasPermission('tickets.view')
                && ! $user->hasPermission('tickets.manage')
            )
        ) {
            return $query->whereRaw('1 = 0');
        }

        if (
            $user->is_admin === true
            || $user->hasRole('system-admin')
        ) {
            return $query;
        }

        $employeeId = $user->employee?->id;
        $departmentIds = $user->accessibleDepartmentIds();
        $hasDepartmentScope = static::currentUserHasDepartmentScope();

        return $query->where(
            function (Builder $ticketQuery) use (
                $employeeId,
                $departmentIds,
                $hasDepartmentScope
            ): void {
                if ($employeeId) {
                    $ticketQuery->where(
                        'employee_id',
                        $employeeId
                    );
                }

                if ($hasDepartmentScope && ! empty($departmentIds)) {
                    $ticketQuery
                        ->orWhereIn(
                            'requester_department_id',
                            $departmentIds
                        )
                        ->orWhereIn(
                            'handler_department_id',
                            $departmentIds
                        )
                        ->orWhereHas(
                            'assignments',
                            fn (Builder $assignmentQuery) => $assignmentQuery->whereIn(
                                'department_id',
                                $departmentIds
                            )
                        );
                }
            }
        );
    }

    // agar ticket yang dibuat dapat dilihat oleh orang lain sesuai dengan departement.
    protected static function currentUserHasDepartmentScope(): bool
    {
        $user = auth()->user();

        return $user !== null
            && (
                $user->is_admin === true
                || $user->hasRole('system-admin')
                || $user->hasPermission('tickets.manage')
                || $user->hasPermission('tickets.view')
                || $user->hasRole('department-manager')
            );
    }

    // end pembatasan

    protected static function currentUserCanAccessTicket(
        Model $record
    ): bool {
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

        $employeeId = $user->employee?->id;

        if (
            $employeeId
            && (int) $record->employee_id === (int) $employeeId
        ) {
            return true;
        }

        if (! static::currentUserHasDepartmentScope()) {
            return false;
        }

        $departmentIds = $user->accessibleDepartmentIds();

        return in_array(
            (int) $record->requester_department_id,
            $departmentIds,
            true
        )
            || in_array(
                (int) $record->handler_department_id,
                $departmentIds,
                true
            )
            || $record->assignments()
                ->whereIn(
                    'department_id',
                    $departmentIds
                )
                ->exists();
    }

    public static function canView(Model $record): bool
    {
        $user = auth()->user();

        return $user !== null
            && (
                $user->hasPermission('tickets.view')
                || $user->hasPermission('tickets.manage')
            )
            && static::currentUserCanAccessTicket($record);
    }

    public static function canCreate(): bool
    {
        return auth()->user()
            ?->hasPermission('tickets.create') === true;
    }

    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();

        if (
            $record instanceof Ticket
            && static::canReviseRejectedLegalRequest($record, $user)
        ) {
            return true;
        }

        if (
            ! $user
            || ! $user->hasPermission('tickets.manage')
            || ! static::currentUserCanAccessTicket($record)
        ) {
            return false;
        }

        if ($user->is_admin || $user->hasRole('system-admin')) {
            return true;
        }

        if (
            $record->workTasks()
                ->where('status', '!=', 'planned')
                ->exists()
        ) {
            return false;
        }

        if (
            $user->employee
            && (int) $record->employee_id === (int) $user->employee->id
        ) {
            return true;
        }

        return ! $record->workTasks()
            ->where('approval_status', 'pending')
            ->whereIn('department_id', $user->accessibleDepartmentIds())
            ->exists();
    }

    public static function canPromoteToCollaborative(Ticket $ticket): bool
    {
        $user = auth()->user();

        return $user !== null
            && $user->hasPermission('tickets.manage')
            && static::currentUserCanAccessTicket($ticket)
            && $ticket->workflow_type !== 'collaborative'
            && ! in_array($ticket->status, ['resolved', 'closed', 'cancel', 'cancelled', 'rejected'], true);
    }

    public static function canReviseRejectedLegalRequest(
        Ticket $ticket,
        ?User $user = null
    ): bool {
        $user ??= auth()->user();

        if (! $user || $ticket->status !== 'rejected') {
            return false;
        }

        if ($user->is_admin || $user->hasRole('system-admin')) {
            return $ticket->workTasks()
                ->where('approval_status', 'rejected')
                ->exists();
        }

        return $user->employee?->id !== null
            && (int) $ticket->employee_id === (int) $user->employee->id
            && $ticket->workTasks()
                ->where('approval_status', 'rejected')
                ->exists();
    }

    public static function canDelete(Model $record): bool
    {
        $user = auth()->user();

        return $user !== null
            && (
                $user->is_admin === true
                || $user->hasRole('system-admin')
            )
            && static::currentUserCanAccessTicket($record);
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
        return TicketForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TicketsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getNavigationLabel(): string
    {
        return __('Service Desk');
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if (! $user) {
            return null;
        }

        return BadgeCache::remember('tickets', (int) $user->id, static function () use ($user): ?string {
            $query = Ticket::query()->where('status', 'open');

            if ($user->is_admin === true || $user->hasRole('system-admin')) {
                $count = $query->count();
            } else {
                $departmentIds = $user->accessibleDepartmentIds();

                if (empty($departmentIds)) {
                    return null;
                }

                $count = $query
                    ->whereIn('handler_department_id', $departmentIds)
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
        return __('Service Desk');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Service Desk');
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Service Desk';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTickets::route('/'),
            'create' => CreateTicket::route('/create'),
            'view' => ViewTicket::route('/{record}'),
            'edit' => EditTicket::route('/{record}/edit'),
        ];
    }
}
