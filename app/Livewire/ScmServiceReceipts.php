<?php

namespace App\Livewire;

use App\Services\Scm\ServiceReceipts;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class ScmServiceReceipts extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $orderId;

    #[Locked]
    public bool $readOnly;

    #[Locked]
    public string $token;

    #[Locked]
    public ?int $correctingId = null;

    public bool $confirmReuse = false;

    public array $receipt = [];

    public $evidence;

    public function mount(int $orderId, bool $readOnly = false): void
    {
        $this->orderId = $orderId;
        $this->readOnly = $readOnly;
        $this->resetForm();
    }

    public function startCorrection(int $id, ServiceReceipts $service): void
    {
        abort_unless(auth()->check() && ! $this->readOnly, 403);
        $order = $service->order(auth()->user(), $this->orderId);
        abort_unless($service->canReceive(auth()->user(), $order), 403);
        $target = $service->latestReport($order);
        if (! $target || $target->id !== $id || ! $service->canCorrect($order, $target)) {
            Notification::make()->title(__('The report is locked or has changed. Reload the PO.'))->warning()->send();

            return;
        }
        $this->resetForm();
        $this->correctingId = $id;
        $this->receipt['received_on'] = $target->received_on->toDateString();
        $this->receipt['reference'] = $target->reference;
    }

    public function cancelCorrection(): void
    {
        $this->resetForm();
    }

    public function updatedEvidence(): void
    {
        $this->confirmReuse = false;
        $this->resetValidation('confirm_reuse');
    }

    public function save(ServiceReceipts $service): void
    {
        abort_unless(auth()->check() && ! $this->readOnly, 403);
        $saved = $service->receive(auth()->user(), $this->orderId, [
            ...$this->receipt, 'token' => $this->token, 'corrects_id' => $this->correctingId,
            'confirm_reuse' => $this->confirmReuse,
        ], $this->evidence);
        $this->resetForm();

        Notification::make()->title($saved->corrects_id ? __('Progress correction saved.') : __('Penerimaan jasa tersimpan.'))->success()->send();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->correctingId = null;
        $this->confirmReuse = false;
        $this->token = (string) Str::uuid();
        $this->receipt = ['received_on' => today()->toDateString(), 'reference' => '', 'notes' => '', 'progress' => '', 'quantities' => []];
        $this->evidence = null;
    }

    public function render(): View
    {
        abort_unless(auth()->check(), 403);
        $service = app(ServiceReceipts::class);
        $order = $service->order(auth()->user(), $this->orderId);
        $history = $order->serviceReceipts()->with('lines')->latest('id')->get()->keyBy('id');
        $progress = $service->progress($order, $history);
        $canRecord = ! $this->readOnly && $service->canReceive(auth()->user(), $order);

        $latest = $history->firstWhere('progress_bps', '!==', null);
        $canCorrect = $canRecord && $latest && $service->canCorrect($order, $latest);

        return view('livewire.scm-service-receipts', compact('order', 'progress', 'history', 'canRecord', 'latest', 'canCorrect'));
    }
}
