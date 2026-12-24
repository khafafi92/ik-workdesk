<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ApprovalRequester
{
    public static function validate(int $id, array $mandatoryReviewers): void
    {
        if ($id === 0) {
            return;
        }
        if (! User::with('employee')->find($id)?->isActiveForAccess()) {
            throw ValidationException::withMessages(['requester_id' => __('Pilih pemohon dengan akun aktif.')]);
        }
        if (in_array($id, array_map('intval', $mandatoryReviewers), true)) {
            throw ValidationException::withMessages(['requester_id' => __('Pilih pejabat lain untuk tahap wajib. Pemohon tidak boleh menyetujui pengajuannya sendiri.')]);
        }
    }

    public static function options(Collection $users): array
    {
        return [0 => __('Semua pemohon')] + $users->filter(fn (User $user) => $user->isActiveForAccess())
            ->mapWithKeys(fn (User $user) => [$user->id => implode(' · ', array_filter([$user->name, $user->employee?->department?->name]))])
            ->all();
    }
}
