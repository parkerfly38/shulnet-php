<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Who holds which staff role, what each role can do, and accounts that need attention.
 */
class RoleReportController extends Controller
{
    public function index(): Response
    {
        $staff = $this->staffUsers();
        $staffRoles = array_values(array_filter(UserRole::cases(), fn (UserRole $role) => $role->isStaff()));

        return Inertia::render('admin/role-report', [
            'generatedAt' => now()->toIso8601String(),
            'inactiveAfterDays' => $this->inactiveAfterDays(),
            'summary' => [
                'staff' => $staff->count(),
                'admins' => $staff->filter(fn ($u) => in_array(UserRole::Admin->value, $u['roles'], true))->count(),
                'without_two_factor' => $staff->where('two_factor_enabled', false)->count(),
                'inactive' => $staff->where('inactive', true)->count(),
            ],
            'roles' => array_map(fn (UserRole $role) => [
                'value' => $role->value,
                'label' => $role->label(),
                'permissions' => array_map(fn (Permission $p) => $p->value, $role->permissions()),
                'holders' => $staff->filter(fn ($u) => in_array($role->value, $u['roles'], true))
                    ->map(fn ($u) => ['id' => $u['id'], 'name' => $u['name'], 'email' => $u['email']])
                    ->values(),
            ], $staffRoles),
            'permissions' => array_map(fn (Permission $p) => [
                'value' => $p->value,
                'label' => $p->label(),
                'description' => $p->description(),
            ], Permission::cases()),
            'users' => $staff->values(),
        ]);
    }

    public function export(): StreamedResponse
    {
        $staff = $this->staffUsers();

        return response()->streamDownload(function () use ($staff) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Roles', 'Areas', 'Two-factor', 'Last sign-in', 'Flags']);

            foreach ($staff as $user) {
                fputcsv($out, [
                    $user['name'],
                    $user['email'],
                    implode('; ', $user['role_labels']),
                    implode('; ', $user['permissions']),
                    $user['two_factor_enabled'] ? 'Yes' : 'No',
                    $user['last_login_at'] ?? 'Never',
                    implode('; ', $user['flags']),
                ]);
            }

            fclose($out);
        }, 'role-report-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @return Collection<int, array>
     */
    private function staffUsers(): Collection
    {
        $staffRoleValues = array_map(
            fn (UserRole $role) => $role->value,
            array_filter(UserRole::cases(), fn (UserRole $role) => $role->isStaff()),
        );
        $cutoff = now()->subDays($this->inactiveAfterDays());

        return User::withAnyRole($staffRoleValues)
            ->orderBy('name')
            ->get()
            ->map(function (User $user) use ($cutoff) {
                $twoFactor = $user->two_factor_confirmed_at !== null;
                $inactive = $user->last_login_at === null || $user->last_login_at->lt($cutoff);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => array_map(fn (UserRole $r) => $r->value, $user->roles),
                    'role_labels' => array_map(fn (UserRole $r) => $r->label(), $user->roles),
                    'permissions' => array_map(fn (Permission $p) => $p->value, $user->permissions()),
                    'two_factor_enabled' => $twoFactor,
                    'last_login_at' => $user->last_login_at?->toIso8601String(),
                    'inactive' => $inactive,
                    'is_default_admin' => (bool) $user->is_default_admin,
                    'flags' => array_values(array_filter([
                        $twoFactor ? null : 'No two-factor',
                        $inactive ? ($user->last_login_at ? 'Inactive' : 'Never signed in') : null,
                    ])),
                ];
            });
    }

    private function inactiveAfterDays(): int
    {
        return (int) config('audit.inactive_after_days', 90);
    }
}
