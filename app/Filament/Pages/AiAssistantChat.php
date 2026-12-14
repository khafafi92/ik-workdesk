<?php

namespace App\Filament\Pages;

use App\Enums\AiProvider;
use App\Models\AiAssistantMessage;
use App\Models\AiAssistantSettings;
use App\Models\AiAssistantSource;
use App\Models\AiAssistantThread;
use App\Services\AiAssistantException;
use App\Services\AiChatService;
use App\Services\ModuleAccessService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AiAssistantChat extends Page
{
    use WithFileUploads;

    private const ATTACHMENT_ERRORS = [
        'attachments.*.file' => 'Lampiran tidak valid. Pilih kembali file.',
        'attachments.*.max' => 'Ukuran lampiran maksimal 10 MB per file.',
        'attachments.*.mimes' => 'Format lampiran tidak didukung. Pilih dokumen, spreadsheet, file teks, atau gambar.',
    ];

    protected static ?string $slug = 'ask-me';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected string $view = 'filament.pages.ai-assistant-chat';

    public string $question = '';

    public string $provider = '';

    public string $modelSelection = '';

    #[Locked]
    public ?int $threadId = null;

    #[Locked]
    public bool $startingNewChat = false;

    public string $threadSearch = '';

    public string $responseMode = 'default';

    public string $answerSource = 'model';

    #[Locked]
    public ?int $editingThreadId = null;

    public string $editingThreadTitle = '';

    public string $threadInstruction = '';

    public bool $showInstructionPanel = false;

    public array $attachments = [];

    public array $incomingAttachments = [];

    public function mount(): void
    {
        $this->provider = AiAssistantSettings::defaultProvider() ?? '';
        $this->modelSelection = $this->provider;
        $this->threadId = $this->latestThreadIdForProvider($this->provider);
        $this->syncThreadInstruction();
    }

    public function updatedProvider(): void
    {
        $this->modelSelection = $this->provider;
        $this->switchProvider();
    }

    public function updatedModelSelection(): void
    {
        [$provider] = explode(':', $this->modelSelection, 2);

        if ($provider !== $this->provider) {
            $this->provider = $provider;
            $this->switchProvider();
        } else {
            $this->resetValidation(['provider', 'modelSelection']);
        }
    }

    private function switchProvider(): void
    {
        if (! in_array($this->provider, ['openai', 'gemini'], true) && $this->responseMode === 'image') {
            $this->responseMode = 'default';
        }

        $this->startingNewChat = false;
        $this->threadId = $this->latestThreadIdForProvider($this->provider);
        $this->syncThreadInstruction();
        $this->showInstructionPanel = false;
        $this->reset('question', 'attachments', 'answerSource');
        $this->cancelRenameThread();
        $this->resetValidation();
        $this->dispatch('ik-ai-scroll-bottom');
    }

    public function newThread(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->threadId = null;
        $this->startingNewChat = true;
        $this->threadInstruction = '';
        $this->showInstructionPanel = false;
        $this->reset('question', 'attachments', 'threadSearch', 'answerSource');
        $this->cancelRenameThread();
        $this->resetValidation();
        $this->dispatch('ik-ai-scroll-bottom');
    }

    public function selectThread(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $thread = AiAssistantThread::query()
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        $this->threadId = $thread->getKey();
        if ($this->provider !== $thread->provider) {
            $this->provider = $thread->provider;
            $this->modelSelection = $thread->provider;
        }
        $this->startingNewChat = false;
        $this->threadInstruction = (string) ($thread->system_instruction ?? '');
        $this->showInstructionPanel = false;
        $this->reset('question', 'attachments', 'answerSource');
        $this->cancelRenameThread();
        $this->resetValidation();
        $this->dispatch('ik-ai-scroll-bottom');
    }

    public function togglePinThread(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $thread = AiAssistantThread::query()
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        $thread->update(['is_pinned' => ! $thread->is_pinned]);
    }

    public function saveThreadInstruction(): void
    {
        abort_unless(static::canAccess(), 403);

        $validated = $this->validate([
            'threadInstruction' => ['nullable', 'string', 'max:1000'],
        ]);

        $instruction = trim((string) ($validated['threadInstruction'] ?? ''));
        $this->threadInstruction = $instruction;

        if ($this->threadId !== null) {
            AiAssistantThread::query()
                ->where('user_id', auth()->id())
                ->whereKey($this->threadId)
                ->update(['system_instruction' => $instruction !== '' ? $instruction : null]);
        }

        $this->showInstructionPanel = false;
    }

    public function deleteThread(int $id): void
    {
        abort_unless(static::canAccess(), 403);

        app(AiChatService::class)->deleteThread(auth()->user(), $id);

        if ($this->editingThreadId === $id) {
            $this->cancelRenameThread();
        }

        if ($this->threadId === $id) {
            $this->startingNewChat = false;
            $this->threadId = $this->latestThreadIdForProvider($this->provider);
            $this->syncThreadInstruction();
            $this->showInstructionPanel = false;
            $this->reset('question', 'attachments', 'answerSource');
            $this->resetValidation();
            $this->dispatch('ik-ai-scroll-bottom');
        }
    }

    public function updatedIncomingAttachments(): void
    {
        if ($this->incomingAttachments === []) {
            return;
        }

        $incoming = $this->incomingAttachments;
        $this->incomingAttachments = [];
        $this->resetValidation(['incomingAttachments', 'incomingAttachments.*', 'attachments', 'attachments.*']);

        if (count($this->attachments) + count($incoming) > 5) {
            $this->addError('attachments', 'Maksimal 5 lampiran per pesan. Hapus lampiran sebelum menambah file.');

            return;
        }

        validator(['attachments' => $incoming], $this->attachmentRules(), self::ATTACHMENT_ERRORS)->validate();
        $this->attachments = array_merge($this->attachments, $incoming);
    }

    public function removeAttachment(int $index): void
    {
        unset($this->attachments[$index]);
        $this->attachments = array_values($this->attachments);
        $this->resetValidation(['attachments', 'attachments.*']);
    }

    public function startRenameThread(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $thread = AiAssistantThread::query()
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        $this->editingThreadId = $thread->getKey();
        $this->editingThreadTitle = $thread->title;
    }

    public function saveThreadTitle(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->editingThreadId === null) {
            return;
        }

        $this->editingThreadTitle = trim($this->editingThreadTitle);
        $validated = $this->validate([
            'editingThreadTitle' => ['required', 'string', 'max:160'],
        ]);

        AiAssistantThread::query()
            ->where('user_id', auth()->id())
            ->whereKey($this->editingThreadId)
            ->update(['title' => trim($validated['editingThreadTitle'])]);

        $this->cancelRenameThread();
    }

    public function cancelRenameThread(): void
    {
        $this->editingThreadId = null;
        $this->editingThreadTitle = '';
        $this->resetValidation('editingThreadTitle');
    }

    public function regenerate(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->threadId === null) {
            return;
        }

        $this->resetValidation('question');

        try {
            app(AiChatService::class)->regenerate(
                auth()->user(),
                $this->threadId,
                model: $this->selectedAdditionalModel(),
            );
        } catch (AiAssistantException $exception) {
            throw ValidationException::withMessages([
                'question' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title(__('Response unavailable'))
                ->body(__('Try again later or contact your administrator.'))
                ->danger()
                ->send();

            return;
        }

        $this->dispatch('ik-ai-scroll-bottom');
    }

    public function editLastQuestion(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->threadId === null) {
            return;
        }

        $lastUser = AiAssistantMessage::query()
            ->where('user_id', auth()->id())
            ->where('thread_id', $this->threadId)
            ->where('role', 'user')
            ->latest('id')
            ->first();

        if ($lastUser) {
            $this->question = $lastUser->content;
            $this->dispatch('ik-ai-focus-question');
        }
    }

    public function exportThread(): ?StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        if ($this->threadId === null) {
            return null;
        }

        $thread = AiAssistantThread::query()
            ->where('user_id', auth()->id())
            ->findOrFail($this->threadId);

        $messages = $thread->messages()->orderBy('id')->get();
        $lines = ["# {$thread->title}\n"];

        foreach ($messages as $message) {
            $speaker = $message->role === 'user' ? 'Anda' : 'Tanya Aku ('.($message->model ?: $message->provider).')';
            $lines[] = "## {$speaker}";
            if ($message->attachmentsList() !== []) {
                $names = implode(', ', array_column($message->attachmentsList(), 'name'));
                $lines[] = "_Lampiran: {$names}_";
            }
            $lines[] = $message->content."\n";
            if ($message->source_references) {
                $lines[] = 'Sumber yang dikirim';
                $quotes = $message->source_quotes ?? [];
                foreach ($message->source_references as $label => $reference) {
                    $page = isset($reference['page']) ? " (halaman {$reference['page']})" : '';
                    $lines[] = "- [{$label}] {$reference['title']}{$page}";
                    if (isset($quotes[$label])) {
                        $lines[] = '> '.preg_replace('/\R/u', "\n> ", $quotes[$label]);
                    }
                }
            }
        }

        $filename = (Str::slug($thread->title) ?: 'percakapan-tanya-aku').'.md';

        return response()->streamDownload(function () use ($lines): void {
            echo implode("\n\n", $lines);
        }, $filename, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }

    public static function canAccess(): bool
    {
        return auth()->check()
            && app(ModuleAccessService::class)->isNavigationGroupEnabled(static::getNavigationGroup());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Collaboration';
    }

    public static function getNavigationLabel(): string
    {
        return __('Ask Me');
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public function getTitle(): string|Htmlable
    {
        return __('Ask Me');
    }

    public function getHeading(): string|Htmlable
    {
        return __('Ask Me');
    }

    public function send(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->question = trim($this->question);

        $settings = AiAssistantSettings::query()->available()->where('provider', $this->provider)
            ->first(['provider', 'model', 'additional_models']);

        $validated = $this->validate([
            'question' => ['required_without:attachments', 'nullable', 'string', 'max:4000'],
            'provider' => ['required', Rule::in($settings ? [$settings->provider] : [])],
            'modelSelection' => ['required', Rule::in($settings ? array_keys($this->modelOptions($settings)) : [])],
            'responseMode' => ['required', Rule::in(['default', 'concise', 'analysis', 'code', 'image'])],
            'answerSource' => ['required', Rule::in(['model', 'personal'])],
            'threadInstruction' => ['nullable', 'string', 'max:1000'],
            ...$this->attachmentRules(),
        ], self::ATTACHMENT_ERRORS);

        $createdThread = null;
        $wasStartingNewChat = $this->startingNewChat;
        if ($this->threadId === null) {
            $titleSource = trim((string) ($validated['question'] ?? ''));
            if ($titleSource === '' && ! empty($this->attachments)) {
                $first = $this->attachments[0];
                $titleSource = method_exists($first, 'getClientOriginalName')
                    ? $first->getClientOriginalName()
                    : 'Lampiran baru';
            }

            $wasLegacyThread = ! $this->startingNewChat;

            $createdThread = AiAssistantThread::query()->create([
                'user_id' => auth()->id(),
                'provider' => $validated['provider'],
                'title' => Str::limit($titleSource !== '' ? $titleSource : 'Percakapan baru', 80),
                'system_instruction' => trim($this->threadInstruction) !== '' ? trim($this->threadInstruction) : null,
            ]);

            if ($wasLegacyThread) {
                AiAssistantMessage::query()
                    ->where('user_id', auth()->id())
                    ->where('provider', $validated['provider'])
                    ->whereNull('thread_id')
                    ->update(['thread_id' => $createdThread->getKey()]);
            }

            $this->threadId = $createdThread->getKey();
            $this->startingNewChat = false;
        }

        try {
            app(AiChatService::class)->respond(
                auth()->user(),
                trim((string) ($validated['question'] ?? '')),
                $validated['provider'],
                $this->attachments,
                $this->threadId,
                $validated['responseMode'],
                $validated['answerSource'] === 'personal',
                model: $this->selectedAdditionalModel(),
            );
        } catch (AiAssistantException $exception) {
            if ($createdThread !== null && ! $createdThread->messages()->exists()) {
                $createdThread->delete();
                $this->threadId = null;
                $this->startingNewChat = $wasStartingNewChat;
            }

            throw ValidationException::withMessages([
                'question' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            if ($createdThread !== null && ! $createdThread->messages()->exists()) {
                $createdThread->delete();
                $this->threadId = null;
                $this->startingNewChat = $wasStartingNewChat;
            }

            report($exception);

            Notification::make()
                ->title(__('Response unavailable'))
                ->body(__('Try again later or contact your administrator.'))
                ->danger()
                ->send();

            return;
        }

        $this->reset('question', 'attachments');
        $this->dispatch('ik-ai-scroll-bottom');
    }

    private function attachmentRules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['bail', 'file', 'max:10240', 'mimes:pdf,docx,xls,xlsx,pptx,txt,md,csv,json,xml,log,yml,yaml,jpg,jpeg,png,webp,gif'],
        ];
    }

    protected function getViewData(): array
    {
        $availableProviders = AiAssistantSettings::query()->available()
            ->orderBy('id')
            ->get(['provider', 'model', 'additional_models', 'monthly_token_limit', 'allows_personal_sources'])
            ->keyBy('provider');
        $availableModels = $availableProviders->mapWithKeys(function (AiAssistantSettings $settings): array {
            $providerLabel = AiProvider::from($settings->provider)->label();

            return array_map(fn (string $model): string => "{$providerLabel}: {$model}", $this->modelOptions($settings));
        });

        $threads = $this->provider !== ''
            ? AiAssistantThread::query()
                ->where('user_id', auth()->id())
                ->where('provider', $this->provider)
                ->when(
                    trim($this->threadSearch) !== '',
                    fn ($query) => $query->where('title', 'like', '%'.trim($this->threadSearch).'%'),
                )
                ->orderByDesc('is_pinned')
                ->latest('updated_at')
                ->limit(30)
                ->get()
            : collect();

        $messages = collect();
        if ($this->threadId !== null) {
            $messages = AiAssistantMessage::query()
                ->where('user_id', auth()->id())
                ->where('thread_id', $this->threadId)
                ->latest('id')
                ->limit(60)
                ->get()
                ->reverse()
                ->values();
        } elseif (! $this->startingNewChat && $threads->isEmpty() && $this->provider !== '') {
            $messages = AiAssistantMessage::query()
                ->where('user_id', auth()->id())
                ->where('provider', $this->provider)
                ->whereNull('thread_id')
                ->latest('id')
                ->limit(40)
                ->get()
                ->reverse()
                ->values();
        }

        $currentSettings = $availableProviders->get($this->provider);
        $tokenLimit = (int) ($currentSettings?->monthly_token_limit ?? 0);
        $usedTokens = $this->provider !== ''
            ? app(AiChatService::class)->monthlyTokenUsage($this->provider)
            : 0;
        $remainingTokens = max(0, $tokenLimit - $usedTokens);
        $usagePercent = $tokenLimit > 0 ? min(100, (int) round(($usedTokens / $tokenLimit) * 100)) : 0;

        $threadTokens = (int) $messages->sum(
            fn (AiAssistantMessage $message): int => (int) ($message->prompt_tokens ?? 0) + (int) ($message->completion_tokens ?? 0),
        );
        $referenceIds = $messages->flatMap(fn (AiAssistantMessage $message): array => array_column($message->source_references ?? [], 'id'))->unique();
        $existingReferences = $referenceIds->isEmpty() ? collect() : AiAssistantSource::query()
            ->ownedBy(auth()->user())->whereKey($referenceIds->all())->pluck('id')->flip();
        $sourceCounts = AiAssistantSource::query()->ownedBy(auth()->user())
            ->selectRaw("COALESCE(ocr_status, 'ready') AS state, COUNT(*) AS total")
            ->groupBy('ocr_status')->pluck('total', 'state');

        return [
            'availableModels' => $availableModels,
            'selectedModelLabel' => $availableModels->get($this->modelSelection),
            'providerLabel' => AiProvider::tryFrom($this->provider)?->label() ?? 'AI provider',
            'threads' => $threads,
            'messages' => $messages,
            'assistantAvailable' => $availableModels->isNotEmpty(),
            'selectedModelAvailable' => $availableModels->has($this->modelSelection),
            'personalSourcesAllowed' => $currentSettings?->allows_personal_sources ?? false,
            'personalSourceCount' => (int) $sourceCounts->get('ready', 0),
            'hasPendingSources' => $sourceCounts->has('pending'),
            'hasFailedSources' => $sourceCounts->has('failed'),
            'existingReferences' => $existingReferences,
            'tokenLimit' => $tokenLimit,
            'usedTokens' => $usedTokens,
            'remainingTokens' => $remainingTokens,
            'usagePercent' => $usagePercent,
            'threadTokens' => $threadTokens,
        ];
    }

    private function modelOptions(AiAssistantSettings $settings): array
    {
        return collect($settings->modelIds())
            ->mapWithKeys(fn (string $model): array => [
                ($model === $settings->model ? $settings->provider : "{$settings->provider}:{$model}") => $model,
            ])
            ->all();
    }

    private function selectedAdditionalModel(): ?string
    {
        return explode(':', $this->modelSelection, 2)[1] ?? null;
    }

    private function syncThreadInstruction(): void
    {
        if ($this->threadId === null) {
            $this->threadInstruction = '';

            return;
        }

        $this->threadInstruction = (string) (AiAssistantThread::query()
            ->where('user_id', auth()->id())
            ->whereKey($this->threadId)
            ->value('system_instruction') ?? '');
    }

    private function latestThreadIdForProvider(string $provider): ?int
    {
        if ($provider === '') {
            return null;
        }

        return AiAssistantThread::query()
            ->where('user_id', auth()->id())
            ->where('provider', $provider)
            ->orderByDesc('is_pinned')
            ->latest('updated_at')
            ->value('id');
    }
}
