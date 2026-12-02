<?php

namespace App\Filament\Resources\WorkShifts;

use App\Filament\Resources\WorkShifts\Pages\CreateWorkShift;
use App\Filament\Resources\WorkShifts\Pages\EditWorkShift;
use App\Filament\Resources\WorkShifts\Pages\ListWorkShifts;
use App\Models\WorkShift;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class WorkShiftResource extends Resource
{
    protected static ?string $model = WorkShift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return 'Attendance Report';
    }

    public static function getNavigationLabel(): string
    {
        return 'Shift & Jam Kerja';
    }

    public static function getModelLabel(): string
    {
        return 'Shift Kerja';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Shift & Jam Kerja';
    }

    public static function getNavigationSort(): ?int
    {
        return 12;
    }

    protected static function canManage(): bool
    {
        $user = auth()->user();

        return $user !== null
            && $user->isActiveForAccess()
            && $user->hasPermission('attendance.shifts');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canManage();
    }

    public static function canViewAny(): bool
    {
        return static::canManage();
    }

    public static function canCreate(): bool
    {
        return static::canManage();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canManage();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canManage();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Kode Shift')
                ->required()
                ->unique(ignoreRecord: true)
                ->maxLength(100),

            TextInput::make('name')
                ->label('Nama Shift')
                ->required()
                ->maxLength(255),

            TimePicker::make('clock_in_time')
                ->label('Jam Masuk')
                ->seconds(false)
                ->default('08:00')
                ->required(),

            TimePicker::make('clock_out_time')
                ->label('Jam Pulang')
                ->seconds(false)
                ->default('17:00')
                ->required(),

            TextInput::make('work_duration_minutes')
                ->label('Durasi Kerja (Menit)')
                ->numeric()
                ->default(540)
                ->helperText('540 menit = 9 jam (mis. 08:00 - 17:00)')
                ->required(),

            TextInput::make('late_tolerance_minutes')
                ->label('Toleransi Telat (Menit)')
                ->numeric()
                ->default(60)
                ->helperText('60 menit = maksimal masuk jam 09:00 sebelum merah')
                ->required(),

            TextInput::make('overtime_leave_threshold_minutes')
                ->label('Syarat Overtime Leave (Menit)')
                ->numeric()
                ->default(300)
                ->helperText('300 menit = 5 jam lembur (mis. pulang ≥ 22:00 dapat +1 saldo)')
                ->required(),

            CheckboxList::make('work_days')
                ->label('Hari Kerja')
                ->options([
                    'mon' => 'Senin',
                    'tue' => 'Selasa',
                    'wed' => 'Rabu',
                    'thu' => 'Kamis',
                    'fri' => 'Jumat',
                    'sat' => 'Sabtu',
                    'sun' => 'Minggu',
                ])
                ->default(['mon', 'tue', 'wed', 'thu', 'fri'])
                ->columns(4)
                ->columnSpanFull(),

            Toggle::make('is_flexible_shift')
                ->label('Jam Pulang Mengikuti Jam Masuk (Flexi-Time)')
                ->default(true),

            Toggle::make('is_default')
                ->label('Shift Default')
                ->default(false),

            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama Shift')->searchable()->sortable(),
                TextColumn::make('clock_in_time')->label('Masuk'),
                TextColumn::make('clock_out_time')->label('Pulang'),
                TextColumn::make('late_tolerance_minutes')->label('Toleransi (m)'),
                IconColumn::make('is_flexible_shift')->label('Flexi')->boolean(),
                IconColumn::make('is_default')->label('Default')->boolean(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkShifts::route('/'),
            'create' => CreateWorkShift::route('/create'),
            'edit' => EditWorkShift::route('/{record}/edit'),
        ];
    }
}
