<?php

namespace Tests\Feature;

use App\Enums\Module;
use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use App\Services\Modules\ModulePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModulesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['roles' => [UserRole::Admin]]);
    }

    /** @return list<string> */
    private function allBut(Module ...$off): array
    {
        return array_values(array_diff(Module::values(), array_column($off, 'value')));
    }

    public function test_every_module_is_on_at_first(): void
    {
        $this->actingAs($this->admin())->get('/admin/modules')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('settings/modules')
                ->has('modules', count(Module::cases()))
                ->where('modules', fn ($modules) => collect($modules)->every('enabled', true))
                ->where('disabledModules', []));
    }

    public function test_turning_modules_off_and_on_reaches_the_menus(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->from('/admin/modules')
            ->put('/admin/modules', ['enabled' => $this->allBut(Module::School, Module::Cemetery)])
            ->assertRedirect('/admin/modules')->assertSessionHasNoErrors();
        $this->get('/admin/modules')->assertInertia(fn ($page) => $page->where('disabledModules', ['school', 'cemetery']));

        $this->put('/admin/modules', ['enabled' => Module::values()])->assertSessionHasNoErrors();
        $this->assertSame([], ModulePolicy::disabled());
    }

    public function test_every_module_can_be_off(): void
    {
        $this->actingAs($this->admin())->putJson('/admin/modules', ['enabled' => []])->assertRedirect();

        $this->assertSame(Module::values(), ModulePolicy::disabled());
    }

    public function test_an_unknown_module_is_refused(): void
    {
        $this->actingAs($this->admin())->put('/admin/modules', ['enabled' => ['settings']])->assertSessionHasErrors('enabled.0');
    }

    // Only the menus change.
    public function test_pages_of_a_module_that_is_off_still_open(): void
    {
        ModulePolicy::save([]);

        $this->actingAs($this->admin())->get('/admin/gravesites')->assertOk();
    }

    public function test_only_those_with_the_settings_permission_choose_modules(): void
    {
        $member = User::factory()->create(['roles' => [UserRole::Member]]);

        $this->actingAs($member)->get('/admin/modules')->assertForbidden();
        $this->put('/admin/modules', ['enabled' => []])->assertForbidden();
        $this->assertSame([], ModulePolicy::disabled());
    }

    public function test_general_settings_leaves_the_choice_out(): void
    {
        $this->assertTrue(Setting::where('key', ModulePolicy::DISABLED)->exists());
        $this->actingAs($this->admin())->get('/admin/settings')->assertInertia(fn ($page) => $page->missing('settings.modules'));
    }

    // A module no menu item names would do nothing, and a misspelled one could never be hidden.
    public function test_the_menu_and_the_module_list_agree(): void
    {
        preg_match_all("/^\s+module: '(\w+)',$/m", file_get_contents(resource_path('js/components/app-sidebar.tsx')), $matches);

        $this->assertEqualsCanonicalizing(Module::values(), array_values(array_unique($matches[1])));
    }

    // A misspelled name would leave the card up for good.
    public function test_dashboard_cards_name_real_modules(): void
    {
        foreach (['admin', 'member'] as $dashboard) {
            preg_match_all("/isModuleOn\\('(\w+)'\\)/", file_get_contents(resource_path("js/pages/{$dashboard}/dashboard.tsx")), $matches);

            $this->assertNotEmpty($matches[1]);
            $this->assertSame([], array_diff($matches[1], Module::values()));
        }
    }
}
