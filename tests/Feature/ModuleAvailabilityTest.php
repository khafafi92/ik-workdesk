<?php

namespace Tests\Feature;

use App\Filament\GlobalSearch\ContextualGlobalSearchProvider;
use App\Filament\Pages\AiAssistantChat;
use App\Filament\Pages\AiAssistantSourcesPage;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\LanguageSettings;
use App\Filament\Pages\ModuleAccessSettingsPage;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\AiAssistantSource;
use App\Models\ModuleAvailability;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ModuleAccessService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class ModuleAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_only_system_administrators_can_open_module_settings(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get(ModuleAccessSettingsPage::getUrl())
            ->assertForbidden();

        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->get(ModuleAccessSettingsPage::getUrl())
            ->assertOk()
            ->assertSee('Collaboration')
            ->assertSee('aria-label="Procurement"', false);

        $visibleGroups = collect(Filament::getCurrentOrDefaultPanel()->getNavigation())
            ->map(fn ($group): ?string => $group->getLabel())
            ->all();

        $this->assertContains('Collaboration', $visibleGroups);
        $this->assertContains('Pengadaan', $visibleGroups);
        $this->assertContains('Pengaturan Sistem', $visibleGroups);
    }

    public function test_module_settings_recheck_admin_access_on_the_next_request_in_the_same_session(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $url = ModuleAccessSettingsPage::getUrl();
        Auth::login($user);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get($url)->assertOk();

        User::whereKey($user->id)->update(['is_admin' => false]);
        Auth::forgetGuards();
        $this->get($url)->assertForbidden();
        $this->assertAuthenticatedAs($user);
    }

    public function test_administrator_can_disable_a_module_for_everyone_and_keep_settings_access(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $module = collect(app(ModuleAccessService::class)->modules())
            ->firstWhere('label', 'Collaboration');

        $this->assertNotNull($module);

        Livewire::actingAs($admin)
            ->test(ModuleAccessSettingsPage::class)
            ->set("data.modules.{$module['key']}", false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('module_availabilities', [
            'module_key' => $module['key'],
            'is_enabled' => false,
        ]);

        $user = User::factory()->create(['is_admin' => false]);
        $source = AiAssistantSource::create(['user_id' => $user->id, 'title' => 'Reference', 'content' => 'Test']);
        $this->actingAs($user)
            ->get(AiAssistantChat::getUrl())
            ->assertForbidden();
        $this->get(AiAssistantSourcesPage::getUrl())->assertForbidden();
        $this->get(route('ai-assistant.source.download', $source))->assertForbidden();
        $this->get(Dashboard::getUrl())->assertOk()->assertDontSee('href="'.AiAssistantChat::getUrl().'"', false);

        $visibleGroups = collect(Filament::getCurrentOrDefaultPanel()->getNavigation())
            ->map(fn ($group): ?string => $group->getLabel())
            ->all();
        $this->assertNotContains('Collaboration', $visibleGroups);

        $this->actingAs($admin)
            ->get(AiAssistantChat::getUrl())
            ->assertForbidden();

        $this->app->forgetScopedInstances();

        $visibleGroups = collect(Filament::getCurrentOrDefaultPanel()->getNavigation())
            ->map(fn ($group): ?string => $group->getLabel())
            ->all();

        $this->assertNotContains('Collaboration', $visibleGroups);
        $this->assertContains('Pengaturan Sistem', $visibleGroups);
        $this->get(ModuleAccessSettingsPage::getUrl())->assertOk();
    }

    public function test_enabled_modules_still_require_the_existing_role_permissions(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)
            ->get(TicketResource::getUrl())
            ->assertForbidden();
    }

    public function test_main_menu_can_be_disabled_without_blocking_the_panel_entry_point(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        ModuleAvailability::create(['module_key' => 'menu-utama', 'label' => 'Menu Utama', 'is_enabled' => false]);

        $this->get(Dashboard::getUrl())->assertRedirect(LanguageSettings::getUrl());
        $this->get(route('dashboard'))->assertRedirect(LanguageSettings::getUrl());
        $this->get(LanguageSettings::getUrl())->assertOk();
        $menu = collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems());
        $this->assertFalse($menu->contains(fn ($item) => $item->getUrl() === Dashboard::getUrl()));
    }

    public function test_disabled_ltro_blocks_legacy_monitoring_and_import_routes(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(route('ltro.monitoring'))->assertOk();
        ModuleAvailability::create(['module_key' => 'ltro-management', 'label' => 'LTRO Management', 'is_enabled' => false]);

        $this->get(route('ltro.monitoring'))->assertForbidden();
        $this->get(route('daily.input'))->assertForbidden();
        $this->get(route('availability.ltro-1b'))->assertForbidden();
        $this->post(route('mttr-records.import'))->assertForbidden();
    }

    public function test_search_hides_results_for_a_disabled_module(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $ticket = Ticket::create(['ticket_no' => 'AUDIT-NAV-014', 'subject' => 'Search fixture']);
        $url = TicketResource::getUrl('view', ['record' => $ticket]);
        $this->get(Dashboard::getUrl())->assertOk();
        $search = app(ContextualGlobalSearchProvider::class);
        $this->assertContains($url, collect($search->getResults($ticket->ticket_no)->getCategories())->flatten(1)->pluck('url')->all());

        ModuleAvailability::create(['module_key' => 'service-desk', 'label' => 'Service Desk', 'is_enabled' => false]);
        $this->assertSame([], $search->getResults($ticket->ticket_no)->getCategories()->all());
        request()->headers->set('referer', TicketResource::getUrl());
        $this->assertSame([], $search->getResults($ticket->ticket_no)->getCategories()->all());
        $this->get($url)->assertForbidden();
    }

    public function test_unconfigured_modules_are_enabled_by_default(): void
    {
        $this->assertTrue(app(ModuleAccessService::class)->isEnabled('Collaboration'));
        $this->assertDatabaseCount('module_availabilities', 0);
    }
}
