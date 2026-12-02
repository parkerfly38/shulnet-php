<?php

namespace Tests\Feature;

use App\Enums\DashboardView;
use App\Enums\UserRole;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViewSwitchingTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $roles, bool $withMemberProfile = false): User
    {
        $user = User::factory()->create(['roles' => $roles]);

        if ($withMemberProfile) {
            Member::factory()->create(['user_id' => $user->id]);
        }

        return $user->fresh();
    }

    public function test_staff_member_defaults_to_admin_view_and_can_switch(): void
    {
        $user = $this->userWith([UserRole::Admin, UserRole::Member], withMemberProfile: true);
        $this->actingAs($user);

        $this->assertTrue($user->canSwitchViews());
        $this->assertSame(DashboardView::Admin, $user->getActiveView());
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->component('admin/dashboard'));

        $this->post(route('view.switch'), ['view' => 'member'])->assertRedirect(route('member.dashboard'));
        $this->assertSame('member', session('active_view'));
        $this->assertSame(DashboardView::Member, $user->fresh()->getActiveView());
        $this->get(route('dashboard'))->assertRedirect(route('member.dashboard'));

        $this->post(route('view.switch'), ['view' => 'admin'])->assertRedirect(route('dashboard'));
        $this->assertSame(DashboardView::Admin, $user->fresh()->getActiveView());
    }

    public function test_members_only_never_see_the_switch(): void
    {
        $user = $this->userWith([UserRole::Member], withMemberProfile: true);
        $this->actingAs($user);

        $this->assertFalse($user->canSwitchViews());
        $this->assertSame(DashboardView::Member, $user->getActiveView());
        $this->post(route('view.switch'), ['view' => 'admin'])->assertForbidden();

        $this->get(route('member.dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('viewSwitch.enabled', false)
                ->where('viewSwitch.activeView', 'member')
                ->where('auth.user.permissions', []));
    }

    public function test_portal_only_roles_cannot_switch(): void
    {
        $user = $this->userWith([UserRole::Parent, UserRole::Student, UserRole::Member], withMemberProfile: true);

        $this->assertFalse($user->canSwitchViews());
        $this->actingAs($user)->post(route('view.switch'), ['view' => 'admin'])->assertForbidden();
    }

    public function test_teacher_member_switches_between_school_dashboard_and_member_portal(): void
    {
        $user = $this->userWith([UserRole::Teacher, UserRole::Member], withMemberProfile: true);
        $this->actingAs($user);

        $this->assertTrue($user->canSwitchViews());
        $this->assertSame(DashboardView::Admin, $user->getActiveView());
        $this->get(route('dashboard'))->assertRedirect(route('admin.school.dashboard'));
        $this->get(route('admin.school.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('viewSwitch.enabled', true)
                ->where('auth.user.permissions', ['school']));

        $this->post(route('view.switch'), ['view' => 'member'])->assertRedirect(route('member.dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('member.dashboard'));

        $this->post(route('view.switch'), ['view' => 'admin'])->assertRedirect(route('admin.school.dashboard'));
    }

    public function test_teacher_stays_out_of_other_admin_areas(): void
    {
        $user = $this->userWith([UserRole::Teacher]);

        $this->actingAs($user)->get(route('members.index'))->assertForbidden();
        $this->actingAs($user)->get(route('notes.index'))->assertForbidden();
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('admin.school.dashboard'));
    }

    public function test_staff_without_a_member_portal_stays_in_admin_view(): void
    {
        $user = $this->userWith([UserRole::Gabbai]);

        $this->assertFalse($user->canSwitchViews());
        $this->assertSame(DashboardView::Admin, $user->getActiveView());

        $this->actingAs($user)->post(route('view.switch'), ['view' => 'member'])->assertForbidden();
        $this->actingAs($user)->withSession(['active_view' => 'member'])
            ->get(route('dashboard'))
            ->assertRedirect(route('admin.gabbai.dashboard'));
    }

    public function test_admin_view_navigation_combines_all_staff_roles(): void
    {
        $user = $this->userWith([UserRole::Gabbai, UserRole::SchoolAdmin, UserRole::Member], withMemberProfile: true);
        $this->actingAs($user);

        $this->get('/admin/gabbai')
            ->assertInertia(fn ($page) => $page
                ->where('viewSwitch.enabled', true)
                ->where('viewSwitch.activeView', 'admin')
                ->where('auth.user.permissions', fn ($permissions) => collect(['gabbai', 'school', 'yahrzeits', 'events', 'notes'])
                    ->every(fn ($p) => collect($permissions)->contains($p))
                    && ! collect($permissions)->contains('members')));

        $this->post(route('view.switch'), ['view' => 'member']);

        $this->get(route('member.dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('viewSwitch.activeView', 'member')
                ->where('auth.user.permissions', []));
    }

    public function test_switching_to_admin_lands_on_the_users_area(): void
    {
        $user = $this->userWith([UserRole::SchoolAdmin, UserRole::Member], withMemberProfile: true);

        $this->actingAs($user)
            ->post(route('view.switch'), ['view' => 'admin'])
            ->assertRedirect(route('admin.school.dashboard'));
    }

    public function test_invalid_view_is_rejected(): void
    {
        $user = $this->userWith([UserRole::Admin, UserRole::Member], withMemberProfile: true);

        $this->actingAs($user)
            ->post(route('view.switch'), ['view' => 'teacher'])
            ->assertSessionHasErrors('view');
    }

    public function test_available_views_endpoint(): void
    {
        $this->actingAs($this->userWith([UserRole::Admin, UserRole::Member], withMemberProfile: true))
            ->getJson(route('view.available'))
            ->assertOk()
            ->assertJson([
                'enabled' => true,
                'views' => [
                    ['value' => 'admin', 'label' => 'Admin View'],
                    ['value' => 'member', 'label' => 'Member View'],
                ],
                'active_view' => 'admin',
            ]);

        $this->actingAs($this->userWith([UserRole::Member]))
            ->getJson(route('view.available'))
            ->assertJson(['enabled' => false, 'views' => [], 'active_view' => 'member']);
    }
}
