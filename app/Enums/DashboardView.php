<?php

namespace App\Enums;

/**
 * The two interfaces a user can work in. Staff users who also have a member
 * portal can switch between them; everyone else stays in the one that fits.
 */
enum DashboardView: string
{
    case Admin = 'admin';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin View',
            self::Member => 'Member View',
        };
    }

    public static function values(): array
    {
        return array_map(fn ($view) => $view->value, self::cases());
    }
}
