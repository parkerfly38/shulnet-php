<?php

namespace App\Models;

use App\Traits\Auditable;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Traits\HasRoles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use Auditable;

    /** Changes to these fields are logged as security events. */
    protected array $auditSecurity = ['roles', 'is_default_admin', 'email', 'password', 'two_factor_secret', 'two_factor_confirmed_at'];

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'locale',
        'password',
        'roles',
        'is_default_admin',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_default_admin' => 'boolean',
        ];
    }

    /**
     * Get the member associated with this user.
     */
    public function member(): HasOne
    {
        return $this->hasOne(Member::class, 'user_id');
    }

    /**
     * Check if the user can be a default admin (must have admin role).
     */
    public function canBeDefaultAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    /**
     * Set this user as the default admin.
     * Only users with admin role can be set as default admin.
     */
    public function setAsDefaultAdmin(): bool
    {
        if (! $this->canBeDefaultAdmin()) {
            return false;
        }

        // Remove default admin status from all other users
        static::where('id', '!=', $this->id)->update(['is_default_admin' => false]);

        // Set this user as default admin
        $this->update(['is_default_admin' => true]);

        return true;
    }

    /**
     * Remove default admin status from this user.
     */
    public function removeDefaultAdmin(): void
    {
        $this->update(['is_default_admin' => false]);
    }

    /**
     * Get the default admin user.
     */
    public static function getDefaultAdmin(): ?self
    {
        return static::where('is_default_admin', true)->first();
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function activeDeviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class)->where('is_active', true);
    }

    /**
     * Whether the user has a member portal to look at (member role or linked member profile).
     */
    public function hasMemberPortal(): bool
    {
        return $this->isMember() || $this->member !== null;
    }

    /**
     * Only staff users who also have a member portal get the admin/member view switch.
     */
    public function canSwitchViews(): bool
    {
        return $this->isStaff() && $this->hasMemberPortal();
    }

    /**
     * The interface the user is working in. Staff default to the admin view;
     * non-staff are always in the member view.
     */
    public function getActiveView(): \App\Enums\DashboardView
    {
        if (! $this->isStaff()) {
            return \App\Enums\DashboardView::Member;
        }

        if ($this->canSwitchViews() && session('active_view') === \App\Enums\DashboardView::Member->value) {
            return \App\Enums\DashboardView::Member;
        }

        return \App\Enums\DashboardView::Admin;
    }

    /**
     * Feature areas to show in the navigation: everything the user's roles grant
     * while in the admin view, nothing in the member view.
     *
     * @return \App\Enums\Permission[]
     */
    public function navigationPermissions(): array
    {
        return $this->getActiveView() === \App\Enums\DashboardView::Admin ? $this->permissions() : [];
    }

    /**
     * Where a staff user lands in the admin view: the main admin dashboard when they
     * have synagogue-wide access, otherwise the area of their highest staff role.
     */
    public function staffHomeRoute(): string
    {
        if ($this->hasPermission(\App\Enums\Permission::Members)) {
            return 'dashboard';
        }

        foreach (\App\Enums\UserRole::cases() as $role) {
            if ($role->isStaff() && $this->hasRole($role)) {
                return $role->homeRoute();
            }
        }

        return 'dashboard';
    }

    public function auditLabel(): string
    {
        return 'User '.$this->name;
    }
}
