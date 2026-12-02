<?php

namespace App\Models;

use App\Services\ModuleAccessService;
use Illuminate\Database\Eloquent\Model;

class ModuleAvailability extends Model
{
    protected $fillable = [
        'module_key',
        'label',
        'is_enabled',
    ];

    protected static function booted(): void
    {
        static::saved(static fn () => app(ModuleAccessService::class)->clearCache());
        static::deleted(static fn () => app(ModuleAccessService::class)->clearCache());
    }

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }
}
