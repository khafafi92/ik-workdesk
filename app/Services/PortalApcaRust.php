<?php

namespace App\Services;

use App\Services\Scm\Access;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

class PortalApcaRust
{
    public function enabled(): bool
    {
        return (bool) config('services.portal_apca_rust.enabled');
    }

    public function pagesEnabled(): bool
    {
        return $this->enabled() && (bool) config('services.portal_apca_rust.pages');
    }

    public function url(): string
    {
        $url = rtrim((string) config('services.portal_apca_rust.url'), '/');
        if (! preg_match('/\Ahttp:\/\/127\.0\.0\.1:([1-9]\d{0,4})\z/', $url, $matches) || (int) $matches[1] > 65535) {
            throw new LogicException('Portal APCA Rust requires an HTTP URL on 127.0.0.1.');
        }

        return $url;
    }

    public function token(): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new LogicException('Configure APP_KEY before starting Portal APCA Rust.');
        }

        return hash_hmac('sha256', 'ik-workdesk:portal-apca-rust', $key);
    }

    public function read(string $endpoint, array $input): array
    {
        try {
            $response = Http::baseUrl($this->url())
                ->withToken($this->token())
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(1)
                ->timeout(5)
                ->post($endpoint, $input);
        } catch (ConnectionException $error) {
            report($error);
            abort(503, 'Portal APCA sedang tidak tersedia.');
        }

        if ($response->notFound()) {
            abort(404);
        }

        if ($response->ok() && is_array($data = $response->json())) {
            return $data;
        }

        Log::warning('Portal APCA Rust returned an unexpected response.', ['status' => $response->status()]);
        abort(503, 'Portal APCA sedang tidak tersedia.');
    }

    public function forward(Request $request, string $endpoint, array $query = [], bool $file = false): Response
    {
        $user = $request->user();
        $viewer = base64_encode(json_encode([
            'id' => $user?->id,
            'name' => $user?->name,
            'can_manage' => Access::has($user, 'portal.apca.manage'),
            'csrf' => str_starts_with($endpoint, '/ui/manage') ? $request->session()->token() : '',
            'app_name' => config('app.name', 'IK WorkDesk'),
        ], JSON_THROW_ON_ERROR));

        $client = Http::baseUrl($this->url())
            ->withToken($this->token())
            ->withHeaders(['X-Portal-Context' => $viewer])
            ->withoutRedirecting()
            ->connectTimeout(2)
            ->timeout($file || $request->isMethod('POST') ? 120 : 10);

        if ($file) {
            $client->withOptions(['stream' => true, 'decode_content' => false]);
            foreach (['Range', 'If-Range', 'If-Modified-Since'] as $header) {
                if ($request->headers->has($header)) {
                    $client->withHeaders([$header => $request->headers->get($header)]);
                }
            }
        }

        $streams = [];
        try {
            $batch = $endpoint === '/ui/manage' && $request->isMethod('POST') ? $request->file('qms_batch') : null;
            if ($batch !== null) {
                $boundary = $request->input('qms_boundary');
                abort_unless(
                    $batch instanceof UploadedFile && $batch->isValid()
                        && is_string($boundary) && preg_match('/\A[a-zA-Z0-9-]{1,70}\z/', $boundary),
                    422,
                    'Berkas unggahan tidak dapat dibaca.',
                );
                $source = fopen($batch->getPathname(), 'rb');
                abort_unless(is_resource($source), 422, 'Berkas unggahan tidak dapat dibaca.');
                $streams[] = $source;
                $upstream = $client->withBody($source, 'multipart/form-data; boundary='.$boundary)->post($endpoint);
            } elseif ($request->isMethod('POST')) {
                $client->asMultipart();
                foreach (['photos' => 'photos[]', 'attachment' => 'attachment', 'documents' => 'documents[]', 'pdfs' => 'pdfs[]'] as $key => $part) {
                    $files = $request->file($key, []);
                    foreach (is_array($files) ? $files : [$files] as $upload) {
                        abort_unless($upload instanceof UploadedFile && $upload->isValid(), 422, 'Berkas unggahan tidak dapat dibaca.');
                        $source = fopen($upload->getPathname(), 'rb');
                        abort_unless(is_resource($source), 422, 'Berkas unggahan tidak dapat dibaca.');
                        $streams[] = $source;
                        $client->attach($part, $source, $upload->getClientOriginalName());
                    }
                }
                $fields = array_filter($request->only([
                    'action', 'id', 'photo_id', 'section', 'sub_section', 'qms_group', 'title', 'summary',
                    'content', 'video_url', 'video_url_2', 'event_start_date', 'event_end_date', 'event_start_time', 'event_end_time',
                    'event_location', 'is_published', 'is_pinned',
                ]), 'is_scalar');
                if ($request->has('video_url_2') && $request->input('video_url_2') === null) {
                    $fields['video_url_2'] = '';
                }
                $upstream = $client->post($endpoint, $fields);
            } else {
                $upstream = $client->send($request->isMethod('HEAD') ? 'HEAD' : 'GET', $endpoint, ['query' => $query]);
            }
        } catch (ConnectionException $error) {
            report($error);
            abort(503, 'Portal APCA sedang tidak tersedia.');
        } finally {
            foreach ($streams as $stream) {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        if (in_array($upstream->status(), [403, 404], true)) {
            abort($upstream->status());
        }
        if ($upstream->serverError() || $upstream->status() === 401) {
            Log::warning('Portal APCA Rust page request failed.', ['status' => $upstream->status()]);
            abort(503, 'Portal APCA sedang tidak tersedia.');
        }

        $headers = [];
        foreach (['Content-Type', 'Cache-Control', 'X-Content-Type-Options'] as $header) {
            if ($upstream->header($header) !== '') {
                $headers[$header] = $upstream->header($header);
            }
        }
        if ($upstream->status() === 303) {
            $location = $upstream->header('Location');
            abort_unless(preg_match('~\A/portal-apca/kelola(?:[?#]|\z)~', $location), 503);
            $headers['Location'] = $location;
        }
        if (! $file) {
            return response($upstream->body(), $upstream->status(), $headers);
        }

        foreach (['Content-Disposition', 'Content-Range', 'Content-Length', 'Accept-Ranges', 'Last-Modified'] as $header) {
            if ($upstream->header($header) !== '') {
                $headers[$header] = $upstream->header($header);
            }
        }

        $body = $upstream->toPsrResponse()->getBody();

        return response()->stream(function () use ($body): void {
            try {
                while (! $body->eof() && ! connection_aborted()) {
                    echo $body->read(65536);
                    flush();
                }
            } finally {
                $body->close();
            }
        }, $upstream->status(), $headers);
    }
}
