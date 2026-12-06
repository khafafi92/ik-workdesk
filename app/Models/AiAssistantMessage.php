<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiAssistantMessage extends Model
{
    protected $fillable = [
        'user_id',
        'thread_id',
        'role',
        'response_mode',
        'uses_personal_sources',
        'source_references',
        'source_quotes',
        'content',
        'attachments',
        'prompt_tokens',
        'completion_tokens',
        'provider',
        'model',
    ];

    protected function casts(): array
    {
        return [
            'thread_id' => 'integer',
            'uses_personal_sources' => 'boolean',
            'source_references' => 'array',
            'source_quotes' => 'encrypted:array',
            'attachments' => 'array',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(AiAssistantThread::class, 'thread_id');
    }

    public function renderedMarkdown(): string
    {
        return Str::markdown($this->content, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    /**
     * @return list<array{name: string, mime: string, size: int, path: string}>
     */
    public function attachmentsList(): array
    {
        return array_values(array_filter(
            $this->attachments ?? [],
            fn ($item): bool => is_array($item) && isset($item['path'], $item['name']),
        ));
    }

    /**
     * @param  array{name?: string, mime?: string}  $attachment
     */
    public static function isImageAttachment(array $attachment): bool
    {
        $mime = strtolower((string) ($attachment['mime'] ?? ''));

        return in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
    }
}
