<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;

class DocumentNumberGenerator
{
    public function next(string $prefix, int $padding = 4): string
    {
        return $prefix.str_pad((string) $this->reserve($prefix), $padding, '0', STR_PAD_LEFT);
    }

    public function reserve(string $prefix, ?Closure $initialNumber = null): int
    {
        if ($initialNumber === null || ! DB::table('document_sequences')->where('prefix', $prefix)->exists()) {
            DB::table('document_sequences')->insertOrIgnore([
                'prefix' => $prefix,
                'next_number' => $initialNumber ? $initialNumber() : 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return DB::transaction(function () use ($prefix): int {
            $sequence = DB::table('document_sequences')
                ->where('prefix', $prefix)
                ->lockForUpdate()
                ->first();

            $number = (int) $sequence->next_number;

            DB::table('document_sequences')
                ->where('prefix', $prefix)
                ->update([
                    'next_number' => $number + 1,
                    'updated_at' => now(),
                ]);

            return $number;
        });
    }
}
