<?php

namespace App\Services;

use App\Enums\AiProvider;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

class AiAssistantException extends RuntimeException
{
    public static function connectionFailure(AiProvider $provider, ConnectionException $exception): self
    {
        $cause = $exception->getPrevious();
        $context = $cause instanceof ConnectException || $cause instanceof RequestException
            ? $cause->getHandlerContext()
            : [];
        $name = $provider->label();
        $message = match ($context['errno'] ?? null) {
            28 => "Permintaan ke {$name} melewati batas waktu. Coba kirim lagi atau pilih model lain yang tersedia.",
            6, 7 => "Server WorkDesk gagal terhubung ke {$name}. Minta administrator memeriksa koneksi server.",
            default => "Koneksi ke {$name} terganggu. Coba kirim lagi.",
        };

        return new self($message, previous: $exception);
    }
}
