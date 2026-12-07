<?php

namespace App\Services;

use App\Jobs\RecognizeAiAssistantSource;
use App\Models\AiAssistantSource;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class AiAssistantSourceService
{
    private const MAX_EXCERPTS = 4;

    private const TERMS_TO_IGNORE = [
        'anda', 'agar', 'akan', 'atau', 'apa', 'apakah', 'bagi', 'bagaimana', 'berdasarkan', 'berapa',
        'bisa', 'buat', 'buatkan', 'cari', 'dalam', 'dan', 'dapat', 'dari', 'dengan', 'dimana',
        'dokumen', 'file', 'ini', 'itu', 'jelaskan', 'kapan', 'kepada', 'mana', 'mengapa', 'mengenai',
        'menurut', 'mohon', 'pada', 'referensi', 'ringkas', 'ringkasan', 'saja', 'saya', 'sebutkan',
        'seperti', 'siapa', 'soal', 'sumber', 'tentang', 'tersebut', 'tidak', 'tolong', 'untuk', 'yang',
        'about', 'and', 'are', 'can', 'document', 'explain', 'for', 'from', 'how', 'please',
        'should', 'source', 'summarize', 'that', 'the', 'this', 'what', 'when', 'where', 'which', 'with', 'would', 'you',
    ];

    public function __construct(private readonly AiAttachmentProcessor $attachments) {}

    public function saveFile(User $user, UploadedFile $file, string $title): AiAssistantSource
    {
        $fileName = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->store('ai-assistant-sources/'.$user->getKey(), 'local');
        if ($path === false) {
            throw new AiAssistantException('File sumber gagal disimpan. Coba unggah kembali.');
        }

        try {
            $pages = $this->attachments->sourcePages(Storage::disk('local')->path($path), $extension, config('services.tanya_aku_ocr.enabled'));

            return $this->saveSource(
                $user,
                $title !== '' ? $title : $fileName,
                $pages,
                $path,
                Str::substr($fileName, 0, 255),
            );
        } catch (Throwable $exception) {
            $this->attachments->cleanup([['path' => $path]]);

            throw $exception;
        }
    }

    public function saveText(User $user, string $title, string $content): AiAssistantSource
    {
        return $this->saveSource($user, $title, [$content], note: $content);
    }

    public function delete(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id): void {
            $source = AiAssistantSource::query()->ownedBy($user)->lockForUpdate()->findOrFail($id);
            $source->delete();

            if ($source->file_path !== null) {
                DB::afterCommit(fn () => $this->attachments->cleanup([['path' => $source->file_path]]));
            }
        });
    }

    /** @return list<array{id: int, title: string, text: string, page: ?int}> */
    public function findExcerpts(User $user, string $question): array
    {
        $terms = $this->terms($question);
        if ($terms === []) {
            return [];
        }

        $minimumMatches = count($terms) >= 5 ? 2 : 1;
        $candidates = collect();
        $sources = AiAssistantSource::query()->ownedBy($user)->whereNull('ocr_status')->select(['id', 'title'])->withExists('chunks');

        foreach ($sources->lazyByIdDesc(50) as $source) {
            if (! $source->chunks_exists) {
                $this->indexLegacySource($user, $source->getKey());
            }
            $titleHits = count(array_intersect($terms, $this->terms($source->title)));
            $matches = collect();
            $titleMatch = null;

            foreach ($source->chunks()->lazyById(100) as $index => $chunk) {
                $text = $chunk->content;
                $hits = count(array_intersect($terms, $this->terms($text)));
                if ($hits < $minimumMatches && ! ($index === 0 && $titleHits >= $minimumMatches)) {
                    continue;
                }

                $candidate = [
                    'id' => (int) $source->getKey(),
                    'title' => $source->title,
                    'text' => $text,
                    'page' => $chunk->page,
                    'score' => 3 * $hits + 2 * $titleHits,
                ];
                if ($hits < $minimumMatches) {
                    $titleMatch = $candidate;

                    continue;
                }
                $matches->push($candidate);
                $matches = $matches->sortByDesc('score')->take(2)->values();
            }

            if ($matches->isEmpty() && $titleMatch !== null) {
                $matches->push($titleMatch);
            }
            $candidates = $candidates->concat($matches)->sortByDesc('score')->take(self::MAX_EXCERPTS)->values();
        }

        return $candidates->map(fn (array $excerpt): array => Arr::except($excerpt, 'score'))->all();
    }

    private function saveSource(
        User $user,
        string $title,
        iterable $pages,
        ?string $path = null,
        ?string $fileName = null,
        string $note = '',
    ): AiAssistantSource {
        return DB::transaction(function () use ($user, $title, $pages, $path, $fileName, $note) {
            $source = AiAssistantSource::query()->create([
                'user_id' => $user->getKey(),
                'title' => Str::substr($title, 0, 160),
                'content' => $note,
                'file_path' => $path,
                'file_name' => $fileName,
            ]);
            $this->indexOrQueue($source, $pages);

            return $source;
        });
    }

    private function indexLegacySource(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id): void {
            $source = AiAssistantSource::query()->ownedBy($user)->lockForUpdate()->find($id);
            if (! $source || $source->ocr_status !== null || $source->chunks()->exists()) {
                return;
            }

            $disk = Storage::disk('local');
            if ($source->file_path && $disk->exists($source->file_path)) {
                $pages = $this->attachments->sourcePages(
                    $disk->path($source->file_path),
                    strtolower(pathinfo($source->file_name, PATHINFO_EXTENSION)),
                    config('services.tanya_aku_ocr.enabled'),
                );
                try {
                    DB::transaction(fn () => $this->indexOrQueue($source, $pages));

                    return;
                } catch (AiAssistantException $exception) {
                    report($exception);
                }
            }

            $this->indexPages($source, [$source->content]);
        });
    }

    public function indexOcrResult(int $sourceId, array $pages): void
    {
        DB::transaction(function () use ($sourceId, $pages): void {
            $source = AiAssistantSource::query()->where('ocr_status', 'pending')->lockForUpdate()->find($sourceId);
            if ($source) {
                $preview = $this->indexPages($source, $pages);
                $source->update(['content' => $preview, 'ocr_status' => null]);
            }
        });
    }

    public function retryOcr(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id): void {
            $source = AiAssistantSource::query()->ownedBy($user)->lockForUpdate()->findOrFail($id);
            if ($source->ocr_status === 'failed' && config('services.tanya_aku_ocr.enabled')) {
                $source->update(['ocr_status' => 'pending']);
                RecognizeAiAssistantSource::dispatch($source->id)->beforeCommit();
            }
        });
    }

    private function indexOrQueue(AiAssistantSource $source, iterable $pages): void
    {
        $preview = $this->indexPages($source, $pages);
        if ($preview === null) {
            $source->chunks()->delete();
            $source->update(['ocr_status' => 'pending']);
            RecognizeAiAssistantSource::dispatch($source->id)->beforeCommit();
        } elseif ($source->file_path !== null) {
            $source->update(['content' => $preview]);
        }
    }

    private function indexPages(AiAssistantSource $source, iterable $pages): ?string
    {
        $batch = [];
        $preview = null;
        foreach ($pages as $number => $page) {
            if ($page === null) {
                return null;
            }
            $page = trim(str_replace("\0", '', mb_scrub($page, 'UTF-8')));
            $offset = 0;
            $length = strlen($page);
            while ($offset < $length && preg_match('/\G(?:.{1,1200}(?=\s|\z)|.{1,1200})/us', $page, $match, 0, $offset)) {
                $passage = $match[0];
                $offset += strlen($passage);
                if ($offset < $length && mb_strlen($passage) > 200) {
                    $overlap = mb_substr($passage, -160);
                    $offset -= strlen(preg_replace('/^\S*\s*/u', '', $overlap));
                }
                $text = trim($passage);
                if ($text === '' || $this->terms($text) === []) {
                    continue;
                }
                $preview ??= $text;
                $batch[] = [
                    'source_id' => $source->getKey(),
                    'page' => $number ?: null,
                    'content' => Crypt::encryptString($text),
                ];
                if (count($batch) === 100) {
                    $source->chunks()->insert($batch);
                    $batch = [];
                }
            }
        }
        if ($preview === null) {
            throw new AiAssistantException('Teks sumber tidak dapat dibaca. Untuk PDF hasil pindai, unggah versi yang teksnya bisa disalin.');
        }
        if ($batch !== []) {
            $source->chunks()->insert($batch);
        }

        return $preview;
    }

    private function terms(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]{2,}/u', mb_strtolower($text), $matches);

        return array_values(array_diff(array_unique($matches[0] ?? []), self::TERMS_TO_IGNORE));
    }
}
