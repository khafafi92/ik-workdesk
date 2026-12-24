<?php

namespace App\Livewire;

use App\Models\Scm\ReceiptRoute;
use App\Models\User;
use App\Services\Scm\Access;
use App\Services\Scm\ApprovalPolicies;
use App\Services\Scm\ReceiptRoutes;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ScmReceiptSettings extends Component
{
    public array $rows = [];

    #[Locked]
    public array $versions = [];

    public function mount(): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $routes = ReceiptRoute::all()->keyBy(fn ($route) => $route->company.'-'.$route->need_type);
        foreach (array_keys(ApprovalPolicies::NEED_TYPES) as $needType) {
            foreach (array_keys(config('scm.companies')) as $company) {
                $key = $company.'-'.$needType;
                $this->loadRow($key, $routes->get($key));
            }
        }
    }

    private function loadRow(string $key, ?ReceiptRoute $route): void
    {
        $this->versions[$key] = $route?->version ?? 0;
        $this->rows[$key] = ['receiver_id' => $route?->receiver_id ?? '', 'supervisor_id' => $route?->supervisor_id ?? '',
            'is_active' => $route?->is_active ?? false];
    }

    public function save(string $key, ReceiptRoutes $routes): void
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        abort_unless(isset($this->versions[$key]) && is_array($this->rows[$key] ?? null), 422);
        [$company, $needType] = explode('-', $key);
        $this->resetValidation();
        try {
            $route = $routes->save(auth()->user(), $company, $needType, $this->rows[$key], $this->versions[$key]);
        } catch (ValidationException $exception) {
            $this->addError('rows.'.$key, collect($exception->errors())->flatten()->first());

            return;
        }
        $this->loadRow($key, $route);
        Notification::make()->title(__('Pengaturan penerima tersimpan.'))->success()->send();
    }

    public function render()
    {
        abort_unless(Access::has(auth()->user(), 'scm.configure'), 403);
        $users = User::with(['employee.department', 'roles.permissions', 'directPermissions'])->orderBy('name')->get();
        $options = [];
        foreach ($this->versions as $key => $version) {
            [$company, $needType] = explode('-', $key);
            $options[$key] = $users->filter(fn ($user) => ReceiptRoutes::eligible($user, $company, $needType))
                ->mapWithKeys(fn ($user) => [$user->id => implode(' · ', array_filter([$user->name, $user->employee?->department?->name]))]);
        }

        return view('livewire.scm-receipt-settings', compact('options'));
    }
}
