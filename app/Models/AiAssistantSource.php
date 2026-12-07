<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiAssistantSource extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'content',
        'file_path',
        'file_name',
        'ocr_status',
    ];

    protected $hidden = ['content', 'file_path'];

    protected function casts(): array
    {
        return ['content' => 'encrypted'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(AiAssistantSourceChunk::class, 'source_id');
    }

    #[Scope]
    protected function ownedBy(Builder $query, User $user): void
    {
        $query->where('user_id', $user->getKey());
    }
}
