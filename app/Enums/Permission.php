<?php

namespace App\Enums;

/**
 * Feature areas of the admin panel. Routes are gated with the `permission:<value>`
 * middleware, and roles are granted areas in UserRole::permissions().
 * The Admin role bypasses every check.
 */
enum Permission: string
{
    // Admin-only system areas (granted to no other role)
    case Users = 'users';
    case Settings = 'settings';

    // Synagogue operations
    case Members = 'members';
    case Finance = 'finance';
    case Notes = 'notes';
    case Events = 'events';
    case Yahrzeits = 'yahrzeits';
    case Seating = 'seating';
    case Campaigns = 'campaigns';
    case Forms = 'forms';
    case Gabbai = 'gabbai';
    case Content = 'content';
    case Banners = 'banners';
    case Reports = 'reports';

    // Departments
    case Leadership = 'leadership';
    case School = 'school';
    case Cemetery = 'cemetery';

    public static function values(): array
    {
        return array_map(fn ($permission) => $permission->value, self::cases());
    }
}
