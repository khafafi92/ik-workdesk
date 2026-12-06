<?php

namespace App\Jobs;

use App\Models\AiAssistantSource;
use App\Services\AiAssistantOcr;
use App\Services\AiAssistantSourceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RecognizeAiAssistantSource implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 155;

    public bool $failOnTimeout = true;

    public function __construct(public int $sourceId)
    {
        $this->onConnection('database')->onQueue('tanya-aku-ocr');
    }

    public function handle(AiAssistantOcr $ocr, AiAssistantSourceService $sources): void
    {
        $source = AiAssistantSource::query()->where('ocr_status', 'pending')->find($this->sourceId);
        if (! $source) {
            return;
        }

        $pages = $ocr->readPages(Storage::disk('local')->path($source->file_path));
        $sources->indexOcrResult($this->sourceId, $pages);
    }

    public function failed(?Throwable $exception): void
    {
        AiAssistantSource::query()->whereKey($this->sourceId)->where('ocr_status', 'pending')
            ->update(['ocr_status' => 'failed']);
    }
}
