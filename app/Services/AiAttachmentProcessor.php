<?php

namespace App\Services;

use App\Enums\AiProvider;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Smalot\PdfParser\Config as PdfParserConfig;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;
use ZipArchive;

class AiAttachmentProcessor
{
    public const MAX_TEXT_CHARS = 45000;

    private const MAX_SPREADSHEET_ROWS = 400;

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    private const TEXT_EXTENSIONS = [
        'txt', 'md', 'markdown', 'csv', 'tsv', 'json', 'xml', 'log', 'yml', 'yaml', 'html', 'htm', 'sql',
    ];

    public function userDirectory(User $user): string
    {
        $slug = Str::slug((string) ($user->name ?? 'user')) ?: 'user';

        return 'ai-assistant-attachments/'.$slug.'-'.$user->getKey();
    }

    /**
     * Store uploaded files on the private local disk and return attachment metadata.
     *
     * @param  array<int, UploadedFile>  $files
     * @return list<array{name: string, mime: string, size: int, path: string}>
     */
    public function storeUploads(User $user, array $files): array
    {
        $stored = [];
        $directory = $this->userDirectory($user);

        try {
            foreach ($files as $file) {
                if (! $file instanceof UploadedFile) {
                    throw new AiAssistantException('Lampiran tidak valid. Unggah kembali file.');
                }

                $mime = (string) ($file->getMimeType() ?: 'application/octet-stream');
                $size = (int) ($file->getSize() ?: 0);
                $path = $file->store($directory, 'local');
                if ($path === false) {
                    throw new AiAssistantException('Gagal menyimpan lampiran.');
                }

                $stored[] = [
                    'name' => $file->getClientOriginalName() ?: basename($path),
                    'mime' => $mime,
                    'size' => $size,
                    'path' => $path,
                ];
            }
        } catch (Throwable $exception) {
            $this->cleanup($stored);

            throw $exception;
        }

        return $stored;
    }

    /**
     * Store generated binary image bytes into the user's private folder.
     *
     * @return array{name: string, mime: string, size: int, path: string}
     */
    public function storeGeneratedImage(User $user, string $bytes, string $prefix): array
    {
        $mime = @getimagesizefromstring($bytes)['mime'] ?? null;
        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'image/png' => 'png',
            default => throw new AiAssistantException('Penyedia AI mengembalikan file gambar yang tidak valid.'),
        };
        $filename = $prefix.'-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.'.$ext;
        $path = $this->userDirectory($user).'/'.$filename;

        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new AiAssistantException('Gagal menyimpan gambar yang dihasilkan.');
        }

        return [
            'name' => $filename,
            'mime' => $mime,
            'size' => strlen($bytes),
            'path' => $path,
        ];
    }

    /**
     * Delete stored attachment files if a request fails before persistence.
     *
     * @param  list<array{path: string}>  $attachments
     */
    public function cleanup(array $attachments): void
    {
        foreach ($attachments as $attachment) {
            $path = $attachment['path'] ?? null;
            if (is_string($path) && $path !== '') {
                try {
                    Storage::disk('local')->delete($path);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }
    }

    /**
     * Prepare attachment payloads for a specific AI provider.
     *
     * @param  list<array{name: string, mime: string, size: int, path: string}>  $attachments
     * @return list<array{kind: string, name: string, mime: string, base64?: string, text?: string}>
     */
    public function prepareForProvider(AiProvider $provider, array $attachments): array
    {
        $prepared = [];

        foreach ($attachments as $attachment) {
            $path = $attachment['path'];
            $name = $attachment['name'];
            $mime = strtolower((string) ($attachment['mime'] ?? 'application/octet-stream'));
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if (! Storage::disk('local')->exists($path)) {
                throw new AiAssistantException("Lampiran \"{$name}\" tidak ditemukan. Unggah kembali file.");
            }

            $absolutePath = Storage::disk('local')->path($path);
            $isImage = str_starts_with($mime, 'image/') || in_array($ext, self::IMAGE_EXTENSIONS, true);
            $isPdf = $mime === 'application/pdf' || $ext === 'pdf';

            if ($isImage) {
                if ($provider === AiProvider::Sumopod) {
                    throw new AiAssistantException('Penyedia API kompatibel OpenAI belum mendukung lampiran gambar di Tanya Aku. Pilih OpenAI, Gemini, atau Claude untuk analisis gambar.');
                }
                if ($provider === AiProvider::DeepSeek) {
                    throw new AiAssistantException('Model DeepSeek belum mendukung lampiran gambar/foto. Pilih OpenAI, Gemini, atau Claude untuk analisa gambar.');
                }

                $bytes = Storage::disk('local')->get($path);
                $prepared[] = [
                    'kind' => 'image',
                    'name' => $name,
                    'mime' => str_starts_with($mime, 'image/') ? $mime : $this->guessImageMime($ext),
                    'base64' => base64_encode($bytes),
                ];

                continue;
            }

            if ($isPdf) {
                if (! in_array($provider, [AiProvider::DeepSeek, AiProvider::Sumopod], true)) {
                    $bytes = Storage::disk('local')->get($path);
                    $prepared[] = [
                        'kind' => 'pdf',
                        'name' => $name,
                        'mime' => 'application/pdf',
                        'base64' => base64_encode($bytes),
                    ];

                    continue;
                }

                $text = $this->extractPdfText($absolutePath);
                if ($text === '') {
                    throw new AiAssistantException("Lampiran PDF \"{$name}\" tidak memiliki teks yang bisa dibaca oleh {$provider->label()}. Gunakan OpenAI, Gemini, atau Claude untuk membaca PDF ini.");
                }

                $prepared[] = [
                    'kind' => 'text',
                    'name' => $name,
                    'mime' => 'application/pdf',
                    'text' => $text,
                ];

                continue;
            }

            $text = $this->extractDocumentText($absolutePath, $ext);
            if ($text === null || trim($text) === '') {
                throw new AiAssistantException("Isi dokumen \"{$name}\" tidak dapat dibaca atau formatnya belum didukung.");
            }

            $prepared[] = [
                'kind' => 'text',
                'name' => $name,
                'mime' => $mime,
                'text' => $text,
            ];
        }

        return $prepared;
    }

    private function guessImageMime(string $ext): string
    {
        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/png',
        };
    }

    /** @return iterable<int, ?string> A null page defers the document to the OCR worker. */
    public function sourcePages(string $absolutePath, string $extension, bool $deferScans = false): iterable
    {
        if ($extension !== 'pdf') {
            $text = match ($extension) {
                'docx' => $this->extractDocxText($absolutePath, truncate: false),
                'txt', 'md', 'csv' => file_get_contents($absolutePath),
                default => null,
            };
            yield 0 => (string) $text;

            return;
        }

        $config = new PdfParserConfig;
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(16 * 1024 * 1024);

        try {
            $document = (new PdfParser([], $config))->parseFile($absolutePath);
            $hasImages = $deferScans && $document->hasObjectsByType('XObject', 'Image');
            $number = 0;
            foreach ($document->getPages() as $page) {
                $text = $page->getText();
                $needsOcr = $deferScans && (! preg_match('/[\p{L}\p{N}]/u', $text)
                    || ($hasImages && preg_match_all('/[\p{L}\p{N}]+/u', $text) <= 12));
                yield ++$number => $needsOcr ? null : $text;
            }
        } catch (Throwable $e) {
            throw new AiAssistantException('Teks sumber tidak dapat dibaca. Periksa apakah PDF dapat dibuka dan teksnya bisa disalin.', previous: $e);
        }
    }

    private function extractDocumentText(string $absolutePath, string $ext): ?string
    {
        if (in_array($ext, self::TEXT_EXTENSIONS, true)) {
            $raw = @file_get_contents($absolutePath);

            return is_string($raw) ? $this->truncateText($raw) : null;
        }

        if (in_array($ext, ['xlsx', 'xls', 'ods'], true)) {
            return $this->extractSpreadsheetText($absolutePath);
        }

        if ($ext === 'docx') {
            return $this->extractDocxText($absolutePath);
        }

        if ($ext === 'pptx') {
            return $this->extractPptxText($absolutePath);
        }

        return null;
    }

    private function extractSpreadsheetText(string $absolutePath): ?string
    {
        try {
            $spreadsheet = IOFactory::load($absolutePath);
            $chunks = [];

            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $rows = $sheet->toArray(null, true, true, false);
                $lines = [];
                $rowCount = 0;

                foreach ($rows as $row) {
                    $cells = array_map(
                        fn ($value): string => trim(str_replace(["\r", "\n", "\t"], ' ', (string) ($value ?? ''))),
                        $row,
                    );

                    if (implode('', $cells) === '') {
                        continue;
                    }

                    $lines[] = implode(' | ', $cells);
                    $rowCount++;

                    if ($rowCount >= self::MAX_SPREADSHEET_ROWS) {
                        $lines[] = '... (baris selanjutnya dipotong)';
                        break;
                    }
                }

                if ($lines !== []) {
                    $chunks[] = '### Sheet: '.$sheet->getTitle()."\n".implode("\n", $lines);
                }
            }

            return $chunks !== [] ? $this->truncateText(implode("\n\n", $chunks)) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function extractDocxText(string $absolutePath, bool $truncate = true): ?string
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }

        $zip = new ZipArchive;
        if ($zip->open($absolutePath) !== true) {
            return null;
        }

        if (! $truncate && ($zip->statName('word/document.xml')['size'] ?? 0) > 32 * 1024 * 1024) {
            $zip->close();
            throw new AiAssistantException('Isi DOCX terlalu besar setelah dibuka. Bagi dokumen menjadi beberapa file.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (! is_string($xml) || $xml === '') {
            return null;
        }

        $withBreaks = preg_replace('/<\/w:(p|tr|tc)>/i', "\n", $xml) ?? $xml;
        $text = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", trim($text)) ?? trim($text);

        return $truncate ? $this->truncateText($text) : $text;
    }

    private function extractPptxText(string $absolutePath): ?string
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }

        $zip = new ZipArchive;
        if ($zip->open($absolutePath) !== true) {
            return null;
        }

        $slides = [];
        for ($i = 1; $i <= 80; $i++) {
            $xml = $zip->getFromName("ppt/slides/slide{$i}.xml");
            if (! is_string($xml)) {
                break;
            }

            $withBreaks = preg_replace('/<\/a:p>/i', "\n", $xml) ?? $xml;
            $text = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_XML1, 'UTF-8');
            $text = trim($text);
            if ($text !== '') {
                $slides[] = "### Slide {$i}\n{$text}";
            }
        }

        $zip->close();

        return $slides !== [] ? $this->truncateText(implode("\n\n", $slides)) : null;
    }

    private function extractPdfText(string $absolutePath): string
    {
        $raw = @file_get_contents($absolutePath);
        if (! is_string($raw) || $raw === '') {
            return '';
        }

        $texts = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $matches)) {
            foreach ($matches[1] as $stream) {
                $decoded = @gzuncompress($stream);
                if ($decoded === false) {
                    $decoded = @gzinflate($stream);
                }
                $source = is_string($decoded) ? $decoded : $stream;

                if (preg_match_all('/\(([^()]*)\)\s*Tj/s', $source, $tjMatches)) {
                    foreach ($tjMatches[1] as $part) {
                        $texts[] = $this->unescapePdfString($part);
                    }
                }
                if (preg_match_all('/\[(.*?)\]\s*TJ/s', $source, $tjArrayMatches)) {
                    foreach ($tjArrayMatches[1] as $arrayBody) {
                        if (preg_match_all('/\(([^()]*)\)/s', $arrayBody, $inner)) {
                            $texts[] = implode('', array_map($this->unescapePdfString(...), $inner[1]));
                        }
                    }
                }
            }
        }

        $joined = trim(preg_replace('/\s+/', ' ', implode(' ', $texts)) ?? '');

        return $this->truncateText($joined);
    }

    private function unescapePdfString(string $value): string
    {
        return str_replace(['\\(', '\\)', '\\\\', '\\n', '\\r', '\\t'], ['(', ')', '\\', "\n", "\r", "\t"], $value);
    }

    private function truncateText(string $text): string
    {
        if (mb_strlen($text, 'UTF-8') <= self::MAX_TEXT_CHARS) {
            return $text;
        }

        return mb_substr($text, 0, self::MAX_TEXT_CHARS, 'UTF-8')."\n\n... (konten file dipotong karena melebihi batas panjang)";
    }
}
