<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\EventRSVP;
use App\Models\User;

class EventRSVPPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::Events);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, EventRSVP $eventRSVP): bool
    {
        return $user->hasPermission(Permission::Events);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::Events);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, EventRSVP $eventRSVP): bool
    {
        return $user->hasPermission(Permission::Events);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, EventRSVP $eventRSVP): bool
    {
        return $user->hasPermission(Permission::Events);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, EventRSVP $eventRSVP): bool
    {
        return $user->hasPermission(Permission::Events);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, EventRSVP $eventRSVP): bool
    {
        return $user->hasPermission(Permission::Events);
    }
}
