<?php

namespace App\Http\Controllers;

use App\Filament\Pages\AiAssistantSourcesPage;
use App\Models\AiAssistantSource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiAssistantSourceController extends Controller
{
    public function download(Request $request, int $source): StreamedResponse
    {
        abort_unless(AiAssistantSourcesPage::canAccess(), 403);

        $source = AiAssistantSource::query()->ownedBy($request->user())->findOrFail($source);
        $headers = [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($source->file_path === null) {
            $filename = (Str::slug($source->title) ?: 'referensi-tanya-aku').'.txt';

            return response()->streamDownload(function () use ($source): void {
                echo $source->content;
            }, $filename, [...$headers, 'Content-Type' => 'text/plain; charset=UTF-8']);
        }

        abort_unless(Storage::disk('local')->exists($source->file_path), 404);

        return Storage::disk('local')->download($source->file_path, $source->file_name, $headers);
    }
}
