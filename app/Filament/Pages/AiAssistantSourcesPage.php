<?php

namespace App\Filament\Pages;

use App\Models\AiAssistantSource;
use App\Services\AiAssistantException;
use App\Services\AiAssistantSourceService;
use App\Services\AiAttachmentProcessor;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\Rule;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;

class AiAssistantSourcesPage extends Page
{
    use WithFileUploads;
    use WithPagination;

    protected static ?string $slug = 'ask-me/sources';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.ai-assistant-sources';

    public string $sourceType = 'file';

    public string $sourceTitle = '';

    public string $referenceText = '';

    public $document;

    public static function canAccess(): bool
    {
        return AiAssistantChat::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        return AiAssistantChat::getNavigationGroup();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Sumber Saya';
    }

    public function updatedSourceType(): void
    {
        $this->resetValidation();
    }

    public function saveSource(AiAssistantSourceService $service): void
    {
        abort_unless(static::canAccess(), 403);
        $this->sourceTitle = trim($this->sourceTitle);
        $this->referenceText = trim($this->referenceText);

        $data = $this->validate([
            'sourceType' => ['required', Rule::in(['file', 'text'])],
            'sourceTitle' => ['required_if:sourceType,text', 'nullable', 'string', 'max:160'],
            'document' => ['exclude_unless:sourceType,file', 'required', 'file', 'max:10240', 'mimes:pdf,docx,txt,md,csv', 'extensions:pdf,docx,txt,md,csv'],
            'referenceText' => ['exclude_unless:sourceType,text', 'required', 'string', 'max:'.AiAttachmentProcessor::MAX_TEXT_CHARS],
        ], [
            'sourceTitle.required_if' => 'Masukkan judul referensi.',
            'sourceTitle.max' => 'Judul sumber maksimal 160 karakter.',
            'document.required' => 'Pilih dokumen untuk diunggah.',
            'document.max' => 'Ukuran dokumen maksimal 10 MB.',
            'document.mimes' => 'Gunakan file PDF, DOCX, TXT, MD, atau CSV.',
            'document.extensions' => 'Gunakan file PDF, DOCX, TXT, MD, atau CSV.',
            'referenceText.required' => 'Masukkan teks referensi.',
            'referenceText.max' => 'Teks referensi maksimal 45.000 karakter.',
        ]);
        $errorField = $data['sourceType'] === 'file' ? 'document' : 'referenceText';

        try {
            if ($data['sourceType'] === 'file') {
                $service->saveFile(auth()->user(), $data['document'], $data['sourceTitle'] ?? '');
            } else {
                $service->saveText(auth()->user(), $data['sourceTitle'], $data['referenceText']);
            }
        } catch (AiAssistantException $exception) {
            $this->addError($errorField, $exception->getMessage());

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->addError($errorField, 'Sumber gagal disimpan. Coba lagi.');

            return;
        }

        $this->reset('sourceTitle', 'document', 'referenceText');
        $this->resetPage();
        Notification::make()->title('Sumber disimpan')->success()->send();
    }

    public function deleteSource(int $id, AiAssistantSourceService $service): void
    {
        abort_unless(static::canAccess(), 403);

        $service->delete(auth()->user(), $id);
        $this->resetPage();
        Notification::make()->title('Sumber dihapus')->success()->send();
    }

    public function retryOcr(int $id, AiAssistantSourceService $service): void
    {
        abort_unless(static::canAccess(), 403);
        $service->retryOcr(auth()->user(), $id);
    }

    protected function getViewData(): array
    {
        return [
            'sources' => AiAssistantSource::query()->ownedBy(auth()->user())->latest('id')
                ->paginate(12, ['id', 'title', 'file_name', 'ocr_status', 'created_at']),
        ];
    }
}
