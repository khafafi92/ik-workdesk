<?php

namespace App\Filament\Pages;

use App\Enums\AiProvider;
use App\Models\AiAssistantMessage;
use App\Models\AiAssistantSettings;
use App\Models\AiAssistantSource;
use App\Services\AiChatService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AiAssistantSettingsPage extends Page
{
    protected static ?string $slug = 'ai-assistant-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected string $view = 'filament.pages.ai-assistant-settings';

    public string $model = 'gpt-4o-mini';

    public string $additionalModels = '';

    public string $provider = 'openai';

    public string $apiKey = '';

    public string $baseUrl = '';

    public string $monthlyTokenLimit = '';

    public bool $isEnabled = false;

    public bool $apiKeyConfigured = false;

    public bool $isDefault = false;

    public bool $allowsPersonalSources = true;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->is_admin === true || $user?->hasRole('system-admin') === true;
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
        return __('Ask Me Settings');
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public function getTitle(): string|Htmlable
    {
        return __('Ask Me Settings');
    }

    public function getHeading(): string|Htmlable
    {
        return __('Ask Me Settings');
    }

    public function mount(): void
    {
        $this->loadProvider();
    }

    public function updatedProvider(): void
    {
        $this->validateOnly('provider', ['provider' => ['required', Rule::enum(AiProvider::class)]]);
        $this->resetValidation();
        $this->loadProvider();
    }

    protected function loadProvider(): void
    {
        abort_unless(static::canAccess(), 403);
        $settings = AiAssistantSettings::current($this->provider);

        $this->apiKey = '';
        $this->baseUrl = $settings->base_url ?? '';
        $this->model = $settings->model;
        $this->additionalModels = implode("\n", $settings->additional_models ?? []);
        $this->monthlyTokenLimit = $settings->monthly_token_limit > 0
            ? (string) $settings->monthly_token_limit
            : '';
        $this->isEnabled = $settings->is_enabled;
        $this->apiKeyConfigured = $settings->hasApiKey();
        $this->isDefault = $settings->is_default;
        $this->allowsPersonalSources = $settings->allows_personal_sources ?? true;
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->model = trim($this->model);
        $this->apiKey = trim($this->apiKey);
        $this->baseUrl = rtrim(trim($this->baseUrl), '/');

        $validated = $this->validate([
            'provider' => ['required', Rule::enum(AiProvider::class)],
            'model' => ['required', 'string', 'max:100'],
            'additionalModels' => ['nullable', 'string', 'max:10000'],
            'apiKey' => ['nullable', 'string', 'max:500'],
            'baseUrl' => [$this->provider === 'sumopod' ? 'required' : 'nullable', 'string', 'max:500', 'url:https'],
            'monthlyTokenLimit' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'isEnabled' => ['boolean'],
            'isDefault' => ['boolean'],
            'allowsPersonalSources' => ['boolean'],
        ]);

        if ($this->provider === 'sumopod') {
            $urlParts = parse_url($validated['baseUrl']);
            if (! is_array($urlParts) || isset($urlParts['user']) || isset($urlParts['pass']) || isset($urlParts['query']) || isset($urlParts['fragment'])) {
                throw ValidationException::withMessages(['baseUrl' => 'Masukkan Base URL tanpa kredensial, parameter, atau fragmen.']);
            }
        }

        $additionalModels = collect(preg_split('/\r\n|\n|\r/', $validated['additionalModels'] ?? ''))
            ->map(fn (string $model): string => trim($model))
            ->reject(fn (string $model): bool => $model === '' || $model === $validated['model'])
            ->uniqueStrict()
            ->values();

        if ($additionalModels->contains(fn (string $model): bool => mb_strlen($model) > 100)) {
            throw ValidationException::withMessages(['additionalModels' => 'Panjang setiap ID model maksimal 100 karakter.']);
        }

        $settings = AiAssistantSettings::current($validated['provider']);
        $hasApiKey = filled($validated['apiKey']) || $settings->hasApiKey();

        if ($validated['isEnabled'] && ! $hasApiKey) {
            throw ValidationException::withMessages([
                'apiKey' => 'Enter an API key before enabling Ask Me.',
            ]);
        }

        $settings->model = trim($validated['model']);
        $settings->additional_models = $additionalModels->all();
        if ($this->provider === 'sumopod') {
            $settings->base_url = $validated['baseUrl'];
        }
        $settings->monthly_token_limit = (int) $validated['monthlyTokenLimit'];
        $settings->is_enabled = (bool) $validated['isEnabled'];
        $settings->is_default = $settings->is_enabled && $validated['isDefault'];
        $settings->allows_personal_sources = $validated['allowsPersonalSources'];

        if (filled($validated['apiKey'])) {
            $settings->api_key = trim($validated['apiKey']);
        }

        DB::transaction(function () use ($settings): void {
            if ($settings->is_default) {
                AiAssistantSettings::query()->where('id', '!=', $settings->id)->update(['is_default' => false]);
            }

            $settings->save();

            if (! AiAssistantSettings::query()->available()->where('is_default', true)->exists()) {
                AiAssistantSettings::query()->available()->orderBy('id')->first()?->update(['is_default' => true]);
            }
        });

        $this->isDefault = $settings->fresh()->is_default;
        $this->additionalModels = $additionalModels->implode("\n");
        $this->apiKey = '';
        $this->apiKeyConfigured = $settings->hasApiKey();

        Notification::make()
            ->title(__('Ask Me settings saved'))
            ->success()
            ->send();
    }

    protected function getViewData(): array
    {
        $settings = AiAssistantSettings::query()->where('provider', $this->provider)->first();
        $service = app(AiChatService::class);
        $usedTokens = $service->monthlyTokenUsage($this->provider);
        $limit = $settings?->monthly_token_limit ?? 0;
        $remainingTokens = max(0, $limit - $usedTokens);

        $userUsage = AiAssistantMessage::query()
            ->fromSub($service->monthlyUsage($this->provider), 'ai_assistant_messages')
            ->with('user:id,name')
            ->selectRaw('user_id, SUM(COALESCE(prompt_tokens, 0) + COALESCE(completion_tokens, 0)) as total_tokens, COUNT(*) as reply_count')
            ->groupBy('user_id')
            ->orderByDesc('total_tokens')
            ->limit(10)
            ->get();

        return [
            'providers' => AiProvider::options(),
            'providerLabel' => AiProvider::tryFrom($this->provider)?->label() ?? 'AI provider',
            'usedTokens' => $usedTokens,
            'limit' => $limit,
            'remainingTokens' => $remainingTokens,
            'remainingPercent' => $limit > 0
                ? (int) floor($remainingTokens / $limit * 100)
                : null,
            'periodLabel' => now()->translatedFormat('F Y'),
            'userUsage' => $userUsage,
            'personalSourceCount' => AiAssistantSource::query()->count(),
        ];
    }
}
