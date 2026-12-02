<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(UserRole ...$roles): User
    {
        return User::factory()->create(['roles' => $roles]);
    }

    public function test_admin_has_every_permission(): void
    {
        $admin = $this->userWith(UserRole::Admin);

        foreach (Permission::cases() as $permission) {
            $this->assertTrue($admin->hasPermission($permission), $permission->value);
        }
    }

    public function test_portal_roles_are_not_staff(): void
    {
        foreach ([UserRole::Member, UserRole::Parent, UserRole::Student] as $role) {
            $this->assertFalse($role->isStaff(), $role->value);
            $this->assertSame([], $role->permissions());
        }
    }

    public function test_teacher_works_in_the_school_area_only(): void
    {
        $this->assertTrue(UserRole::Teacher->isStaff());
        $this->assertSame([Permission::School], UserRole::Teacher->permissions());
        $this->assertSame('admin.school.dashboard', UserRole::Teacher->homeRoute());
    }

    public function test_only_admin_can_manage_users_and_settings(): void
    {
        foreach (UserRole::cases() as $role) {
            $expected = $role === UserRole::Admin;
            $this->assertSame($expected, $role->hasPermission(Permission::Users), $role->value);
            $this->assertSame($expected, $role->hasPermission(Permission::Settings), $role->value);
        }
    }

    public function test_permissions_combine_across_roles(): void
    {
        $user = $this->userWith(UserRole::Gabbai, UserRole::CemeteryAdmin);

        $this->assertTrue($user->hasPermission(Permission::Gabbai));
        $this->assertTrue($user->hasPermission(Permission::Cemetery));
        $this->assertFalse($user->hasPermission(Permission::School));
        $this->assertTrue($user->hasAnyPermission(['school', 'cemetery']));
        $this->assertFalse($user->hasPermission('not-a-permission'));
    }

    public static function routeAccessProvider(): array
    {
        return [
            'school admin -> school' => [UserRole::SchoolAdmin, '/admin/school', true],
            'school admin -> tuition tiers' => [UserRole::SchoolAdmin, '/admin/school-tuition-tiers', true],
            'teacher -> tuition tiers' => [UserRole::Teacher, '/admin/school-tuition-tiers', false],
            'teacher -> school dashboard' => [UserRole::Teacher, '/admin/school', true],
            'school admin -> members' => [UserRole::SchoolAdmin, '/admin/members', false],
            'school admin -> gravesites' => [UserRole::SchoolAdmin, '/admin/gravesites', false],
            'cemetery admin -> gravesites' => [UserRole::CemeteryAdmin, '/admin/gravesites', true],
            'cemetery admin -> deeds' => [UserRole::CemeteryAdmin, '/admin/deeds', true],
            'cemetery admin -> yahrzeits' => [UserRole::CemeteryAdmin, '/admin/yahrzeits', true],
            'cemetery admin -> invoices' => [UserRole::CemeteryAdmin, '/admin/invoices', false],
            'gabbai -> gabbai' => [UserRole::Gabbai, '/admin/gabbai', true],
            'gabbai -> member search api' => [UserRole::Gabbai, '/api/admin/members/search?q=a', true],
            'gabbai -> members' => [UserRole::Gabbai, '/admin/members', false],
            'gabbai -> school' => [UserRole::Gabbai, '/admin/school', false],
            'board officer -> committees' => [UserRole::BoardOfficer, '/admin/committees', true],
            'board officer -> reports' => [UserRole::BoardOfficer, '/admin/reports', true],
            'board officer -> campaigns' => [UserRole::BoardOfficer, '/admin/campaigns', false],
            'synagogue admin -> members' => [UserRole::SynagogueAdmin, '/admin/members', true],
            'synagogue admin -> invoices' => [UserRole::SynagogueAdmin, '/admin/invoices', true],
            'synagogue admin -> users' => [UserRole::SynagogueAdmin, '/admin/users', false],
            'synagogue admin -> settings' => [UserRole::SynagogueAdmin, '/admin/settings', false],
            'synagogue admin -> school' => [UserRole::SynagogueAdmin, '/admin/school', false],
            'member -> gabbai' => [UserRole::Member, '/admin/gabbai', false],
            'teacher -> committees' => [UserRole::Teacher, '/admin/committees', false],
        ];
    }

    #[DataProvider('routeAccessProvider')]
    public function test_route_access(UserRole $role, string $uri, bool $allowed): void
    {
        $response = $this->actingAs($this->userWith($role))->get($uri);

        if ($allowed) {
            $response->assertSuccessful();
        } else {
            $response->assertForbidden();
        }
    }

    public function test_admin_reaches_every_area(): void
    {
        $admin = $this->userWith(UserRole::Admin);

        foreach (['/admin/users', '/admin/settings', '/admin/school', '/admin/gravesites', '/admin/gabbai', '/admin/committees', '/admin/members'] as $uri) {
            $this->actingAs($admin)->get($uri)->assertSuccessful();
        }
    }

    public function test_only_admin_can_change_roles(): void
    {
        $target = $this->userWith(UserRole::Member);

        $this->actingAs($this->userWith(UserRole::SynagogueAdmin))
            ->putJson("/api/admin/users/{$target->id}/roles", ['roles' => ['admin']])
            ->assertForbidden();

        $this->actingAs($this->userWith(UserRole::Admin))
            ->putJson("/api/admin/users/{$target->id}/roles", ['roles' => ['gabbai', 'member']])
            ->assertOk();

        $this->assertTrue($target->fresh()->hasRole(UserRole::Gabbai));
    }

    public function test_only_school_staff_can_export_student_data(): void
    {
        foreach ([UserRole::BoardOfficer, UserRole::SynagogueAdmin] as $role) {
            $this->actingAs($this->userWith($role))
                ->post('/admin/reports/export/students')
                ->assertForbidden();

            // Other report exports stay available to them
            $this->actingAs($this->userWith($role))
                ->post('/admin/reports/export/members')
                ->assertSuccessful();
        }

        $this->actingAs($this->userWith(UserRole::Admin))
            ->post('/admin/reports/export/students')
            ->assertSuccessful();
    }

    public function test_dashboard_sends_department_roles_to_their_area(): void
    {
        $this->actingAs($this->userWith(UserRole::Gabbai))
            ->get('/dashboard')
            ->assertRedirect(route('admin.gabbai.dashboard'));

        $this->actingAs($this->userWith(UserRole::CemeteryAdmin))
            ->get('/dashboard')
            ->assertRedirect(route('gravesites.index'));
    }

    public function test_every_route_permission_names_a_real_permission(): void
    {
        $valid = Permission::values();

        foreach (app('router')->getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'permission:')) {
                    continue;
                }

                foreach (explode(',', substr($middleware, strlen('permission:'))) as $permission) {
                    $this->assertContains($permission, $valid, "Route {$route->uri()} uses unknown permission \"{$permission}\"");
                }
            }
        }
    }
}
