<?php

namespace App\Filament\Resources\AttendanceLocations;

use App\Filament\Resources\AttendanceLocations\Pages\CreateAttendanceLocation;
use App\Filament\Resources\AttendanceLocations\Pages\EditAttendanceLocation;
use App\Filament\Resources\AttendanceLocations\Pages\ListAttendanceLocations;
use App\Models\AttendanceLocation;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AttendanceLocationResource extends Resource
{
    protected static ?string $model = AttendanceLocation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return 'Attendance Report';
    }

    public static function getNavigationLabel(): string
    {
        return 'Lokasi Absen';
    }

    public static function getModelLabel(): string
    {
        return 'Lokasi Absen';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Lokasi Absen';
    }

    public static function getNavigationSort(): ?int
    {
        return 11;
    }

    protected static function canManage(): bool
    {
        $user = auth()->user();

        return $user !== null
            && $user->isActiveForAccess()
            && $user->hasPermission('attendance.locations');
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
                ->label('Kode Lokasi')
                ->required()
                ->unique(ignoreRecord: true)
                ->maxLength(100),

            TextInput::make('name')
                ->label('Nama Lokasi')
                ->required()
                ->maxLength(255),

            Textarea::make('address')
                ->label('Alamat')
                ->rows(2)
                ->columnSpanFull(),

            Toggle::make('is_flexible')
                ->label('Flexible Location (Bebas Radius)')
                ->live(),

            TextInput::make('radius_meters')
                ->label('Radius (Meter)')
                ->numeric()
                ->minValue(0)
                ->default(100)
                ->required(),

            TextInput::make('latitude')
                ->label('Latitude')
                ->numeric()
                ->step('any')
                ->nullable(),

            TextInput::make('longitude')
                ->label('Longitude')
                ->numeric()
                ->step('any')
                ->nullable(),

            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama Lokasi')->searchable()->sortable(),
                TextColumn::make('radius_meters')->label('Radius (m)')->sortable(),
                TextColumn::make('latitude')->label('Latitude'),
                TextColumn::make('longitude')->label('Longitude'),
                IconColumn::make('is_flexible')->label('Flexible')->boolean(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttendanceLocations::route('/'),
            'create' => CreateAttendanceLocation::route('/create'),
            'edit' => EditAttendanceLocation::route('/{record}/edit'),
        ];
    }
}
