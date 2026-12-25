<?php

namespace App\Enums;

/**
 * Feature areas of the admin panel. Routes are gated with the `permission:<value>`
 * middleware, and roles are granted areas in UserRole::permissions().
 * The Admin role bypasses every check.
 */
enum Permission: string
{
    // Admin-only areas (granted to no other role)
    case Users = 'users';
    case Settings = 'settings';
    case Audit = 'audit';

    // Synagogue operations
    case Members = 'members';
    case Finance = 'finance';
    case Notes = 'notes';
    case Events = 'events';
    case Yahrzeits = 'yahrzeits';
    case Seating = 'seating';
    case Campaigns = 'campaigns';
    case Texts = 'texts';
    case Fundraising = 'fundraising';
    case Forms = 'forms';
    case Gabbai = 'gabbai';
    case Content = 'content';
    case Banners = 'banners';
    case Reports = 'reports';

    // Departments
    case Leadership = 'leadership';
    case School = 'school';
    case Tuition = 'tuition';
    case Cemetery = 'cemetery';

    public function label(): string
    {
        return match ($this) {
            self::Users => 'Users',
            self::Settings => 'Settings',
            self::Audit => 'Audit',
            self::Members => 'Members',
            self::Finance => 'Finance',
            self::Notes => 'Notes & Tasks',
            self::Events => 'Calendars & Events',
            self::Yahrzeits => 'Yahrzeits',
            self::Seating => 'Seating',
            self::Campaigns => 'Email Campaigns',
            self::Texts => 'Text Messages',
            self::Fundraising => 'Fundraising',
            self::Forms => 'Forms',
            self::Gabbai => 'Gabbai',
            self::Content => 'Website Content',
            self::Banners => 'Banners',
            self::Reports => 'Reports',
            self::Leadership => 'Leadership',
            self::School => 'School',
            self::Tuition => 'Tuition',
            self::Cemetery => 'Cemetery',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Users => 'User accounts, roles, password and two-factor resets',
            self::Settings => 'General and email settings, PDF templates, API tokens',
            self::Audit => 'Audit log and role report',
            self::Members => 'Members, membership tiers, global search, admin dashboard',
            self::Finance => 'Invoices, membership billing, GL batch, chart of accounts',
            self::Notes => 'Notes and tasks',
            self::Events => 'Calendars, events, ticket types, RSVPs, room and item bookings',
            self::Yahrzeits => 'Yahrzeits and reminder letters',
            self::Seating => 'High Holy Day seating',
            self::Campaigns => 'Email campaigns and email templates',
            self::Texts => 'Text messages to members, and the log of texts sent',
            self::Fundraising => 'Fundraising campaigns, pledges, gifts, donor letters and tax receipts',
            self::Forms => 'Custom forms and submissions',
            self::Gabbai => 'Gabbai dashboard, honors, anniversaries',
            self::Content => 'HTML pages, templates, assets',
            self::Banners => 'Banners and push notifications',
            self::Reports => 'Reports and data exports',
            self::Leadership => 'Leadership dashboard, boards, committees, meetings',
            self::School => 'School, students, classes, grades',
            self::Tuition => 'School tuition tiers',
            self::Cemetery => 'Gravesites, deeds, interments',
        };
    }

    public static function values(): array
    {
        return array_map(fn ($permission) => $permission->value, self::cases());
    }
}
