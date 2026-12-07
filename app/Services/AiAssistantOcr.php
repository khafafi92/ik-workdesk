<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class AiAssistantOcr
{
    public function readPages(string $original): array
    {
        $wsl = config('services.tanya_aku_ocr.wsl');
        $runtime = $wsl
            ? ['wsl.exe', '--distribution', $wsl, '--exec', 'sh', 'services/tanya-aku-ocr/podman-wsl.sh']
            : ['podman'];
        $command = [...$runtime, 'run', '--rm', '-i', '--pull=never', '--network=none',
            '--cap-drop=all', '--security-opt=no-new-privileges', '--read-only',
            '--tmpfs=/tmp:rw,nosuid,nodev,size=512m', '--timeout=120', 'localhost/ik-workdesk-ocr:1'];
        $input = fopen($original, 'rb');
        if (! $input) {
            throw new AiAssistantException('File kerja OCR tidak dapat dibuka.');
        }
        try {
            $process = new Process($command, base_path(), input: $input, timeout: 140);
            $text = '';
            $process->disableOutput()->run(function (string $type, string $bytes) use (&$text): void {
                if ($type === Process::OUT) {
                    if (strlen($text) + strlen($bytes) > 8 * 1024 * 1024) {
                        throw new AiAssistantException('Teks hasil OCR terlalu besar.');
                    }
                    $text .= $bytes;
                }
            });
            if (! $process->isSuccessful()) {
                throw new AiAssistantException('OCR gagal memproses PDF (kode '.($process->getExitCode() ?? '-').').');
            }

            $pages = explode("\f", rtrim($text, "\f"));

            return array_combine(range(1, count($pages)), $pages);
        } finally {
            fclose($input);
        }
    }
}
