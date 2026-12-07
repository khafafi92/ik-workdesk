<?php

namespace App\Http\Controllers;

use App\Filament\Pages\AiAssistantChat;
use App\Models\AiAssistantMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiAssistantAttachmentController extends Controller
{
    public function show(Request $request, AiAssistantMessage $message, int $index): StreamedResponse
    {
        abort_unless(AiAssistantChat::canAccess() && (int) $message->user_id === (int) $request->user()->id, 403);

        $attachments = $message->attachmentsList();
        $attachment = $attachments[$index] ?? null;

        abort_unless(
            is_array($attachment)
            && isset($attachment['path'])
            && Storage::disk('local')->exists($attachment['path']),
            404,
        );

        $filename = $attachment['name'] ?: basename($attachment['path']);
        $isInlinePreviewable = AiAssistantMessage::isImageAttachment($attachment)
            || strtolower((string) ($attachment['mime'] ?? '')) === 'application/pdf';
        $headers = [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($request->boolean('inline') && $isInlinePreviewable) {
            $headers['Content-Type'] = $attachment['mime'];

            return Storage::disk('local')->response($attachment['path'], $filename, $headers);
        }

        return Storage::disk('local')->download($attachment['path'], $filename, $headers);
    }
}
