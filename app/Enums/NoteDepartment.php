<?php

namespace App\Enums;

use App\Models\User;

/**
 * Which department a note belongs to. A note with no department is a general
 * synagogue note, visible only to Administrators and Synagogue Administrators.
 * See Note::scopeVisibleTo() for the full visibility rules.
 */
enum NoteDepartment: string
{
    case School = 'school';
    case Cemetery = 'cemetery';
    case Gabbai = 'gabbai';

    public function label(): string
    {
        return match ($this) {
            self::School => 'School',
            self::Cemetery => 'Cemetery',
            self::Gabbai => 'Gabbai',
        };
    }

    /**
     * The role whose holders see this department's notes.
     */
    public function role(): UserRole
    {
        return match ($this) {
            self::School => UserRole::SchoolAdmin,
            self::Cemetery => UserRole::CemeteryAdmin,
            self::Gabbai => UserRole::Gabbai,
        };
    }

    public static function values(): array
    {
        return array_map(fn ($department) => $department->value, self::cases());
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn ($department) => ['value' => $department->value, 'label' => $department->label()], self::cases());
    }

    /**
     * Departments whose notes the user sees because of their roles.
     *
     * @return self[]
     */
    public static function forUser(User $user): array
    {
        return array_values(array_filter(self::cases(), fn ($department) => $user->hasRole($department->role())));
    }

    /**
     * Whether the user sees general (untagged) synagogue notes.
     */
    public static function seesGeneral(User $user): bool
    {
        return $user->hasAnyRole([UserRole::Admin, UserRole::SynagogueAdmin]);
    }

    /**
     * The department a new note gets when its author doesn't choose one:
     * shul admins write general notes, department staff write to their department.
     */
    public static function defaultFor(?User $user): ?self
    {
        if (! $user || self::seesGeneral($user)) {
            return null;
        }

        return self::forUser($user)[0] ?? null;
    }
}
