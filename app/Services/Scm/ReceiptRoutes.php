<?php

namespace App\Services\Scm;

use App\Models\Scm\Procurement;
use App\Models\Scm\ReceiptRoute;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReceiptRoutes
{
    public static function eligible(User $user, string $company, string $needType): bool
    {
        return Access::has($user, 'scm.process')
            || Access::has($user, $needType === 'HO' ? 'ga.process' : 'scm.process-'.strtolower($company));
    }

    public static function forRequest(Procurement $request, bool $lock = false): ?ReceiptRoute
    {
        return ReceiptRoute::where('company', $request->company)->where('need_type', $request->need_type)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    public function save(User $actor, string $company, string $needType, array $input, int $version): ReceiptRoute
    {
        abort_unless(Access::has($actor, 'scm.configure'), 403);
        abort_unless(isset(config('scm.companies')[$company], ApprovalPolicies::NEED_TYPES[$needType]), 422);
        $required = Rule::requiredIf(fn () => (bool) ($input['is_active'] ?? false));
        $data = Validation::make($input, [
            'receiver_id' => [$required, 'nullable', 'integer', 'exists:users,id'],
            'supervisor_id' => [$required, 'nullable', 'integer', 'exists:users,id'],
            'is_active' => 'required|boolean',
        ], [], ['receiver_id' => __('Penerima'), 'supervisor_id' => __('Atasan penerima')])->validate();
        foreach (['receiver_id', 'supervisor_id'] as $field) {
            $data[$field] = filled($data[$field] ?? null) ? (int) $data[$field] : null;
            if ($data['is_active'] && ! self::eligible(User::findOrFail($data[$field]), $company, $needType)) {
                throw ValidationException::withMessages([$field => __('Pilih akun aktif dengan izin pengadaan yang sesuai.')]);
            }
        }
        if ($data['receiver_id'] && $data['receiver_id'] === $data['supervisor_id']) {
            throw ValidationException::withMessages(['supervisor_id' => __('Penerima dan atasan harus berbeda.')]);
        }
        $scope = ['company' => $company, 'need_type' => $needType];
        $conflict = __('Aturan penerimaan berubah. Muat ulang halaman sebelum menyimpan.');
        try {
            return DB::transaction(function () use ($actor, $scope, $data, $version, $conflict) {
                $route = ReceiptRoute::where($scope)->lockForUpdate()->first();
                if (($route?->version ?? 0) !== $version) {
                    throw ValidationException::withMessages(['route' => $conflict]);
                }
                $before = $route?->getAttributes();
                $route ??= new ReceiptRoute($scope);
                $route->fill([...$data, 'version' => $version + 1])->save();
                app(Workflow::class)->audit($actor, $route, 'pengaturan_penerima_pengadaan', [
                    'before' => $before, 'after' => $route->getAttributes(),
                ]);

                return $route;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['route' => $conflict]);
        }
    }
}
