<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case SynagogueAdmin = 'synagogue_admin';
    case SchoolAdmin = 'school_admin';
    case CemeteryAdmin = 'cemetery_admin';
    case Gabbai = 'gabbai';
    case BoardOfficer = 'board_officer';
    case Member = 'member';
    case Teacher = 'teacher';
    case Parent = 'parent';
    case Student = 'student';

    /**
     * Get all role values as an array
     */
    public static function values(): array
    {
        return array_map(fn ($role) => $role->value, self::cases());
    }

    /**
     * Get a human-readable label for the role
     */
    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::SynagogueAdmin => 'Synagogue Administrator',
            self::SchoolAdmin => 'School Administrator',
            self::CemeteryAdmin => 'Cemetery Administrator',
            self::Gabbai => 'Gabbai',
            self::BoardOfficer => 'Board Officer',
            self::Member => 'Member',
            self::Teacher => 'Teacher',
            self::Parent => 'Parent',
            self::Student => 'Student',
        };
    }

    /**
     * Get all roles as label-value pairs
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }

    /**
     * The admin-panel feature areas this role can use.
     * Admin is a super admin and gets every area.
     *
     * @return Permission[]
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::SynagogueAdmin => [
                Permission::Members,
                Permission::Finance,
                Permission::Notes,
                Permission::Events,
                Permission::Yahrzeits,
                Permission::Seating,
                Permission::Campaigns,
                Permission::Texts,
                Permission::Fundraising,
                Permission::Forms,
                Permission::Gabbai,
                Permission::Content,
                Permission::Banners,
                Permission::Reports,
                Permission::Leadership,
            ],
            self::SchoolAdmin => [
                Permission::School,
                Permission::Tuition,
                Permission::Notes,
                Permission::Events,
            ],
            self::CemeteryAdmin => [
                Permission::Cemetery,
                Permission::Yahrzeits,
                Permission::Notes,
            ],
            self::Gabbai => [
                Permission::Gabbai,
                Permission::Yahrzeits,
                Permission::Events,
                Permission::Notes,
            ],
            self::BoardOfficer => [
                Permission::Leadership,
                Permission::Reports,
                Permission::Notes,
            ],
            // Teachers work in the school area; members with a teaching role switch between it and the member portal
            self::Teacher => [
                Permission::School,
            ],
            self::Member, self::Parent, self::Student => [],
        };
    }

    /**
     * Whether this role works in the admin panel (as opposed to a portal role).
     */
    public function isStaff(): bool
    {
        return $this->permissions() !== [];
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Where a user lands after switching into this role.
     */
    public function homeRoute(): string
    {
        return match ($this) {
            self::Member => 'member.dashboard',
            self::SchoolAdmin, self::Teacher => 'admin.school.dashboard',
            self::CemeteryAdmin => 'gravesites.index',
            self::Gabbai => 'admin.gabbai.dashboard',
            self::BoardOfficer => 'leadership.dashboard',
            default => 'dashboard',
        };
    }
}
