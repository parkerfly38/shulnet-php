<?php

namespace App\Enums;

/**
 * Parts of ShulNET an admin can take out of the menus on the Modules page (App\Services\Modules\ModulePolicy).
 * Menu items name theirs in resources/js/components/app-sidebar.tsx; items without one always show.
 */
enum Module: string
{
    // People
    case MemberDirectory = 'member_directory';
    case PersonalDates = 'personal_dates';
    case Rides = 'rides';
    case Leadership = 'leadership';
    case School = 'school';

    // Finance
    case Membership = 'membership';
    case Invoices = 'invoices';
    case Statements = 'statements';
    case Fundraising = 'fundraising';
    case PurimBaskets = 'purim_baskets';
    case Accounting = 'accounting';

    // Calendar and ritual
    case Events = 'events';
    case ServiceSchedule = 'service_schedule';
    case Bookings = 'bookings';
    case Yahrzeits = 'yahrzeits';
    case Seating = 'seating';
    case Gabbai = 'gabbai';
    case Cemetery = 'cemetery';

    // Communication
    case Campaigns = 'campaigns';
    case Texts = 'texts';
    case Banners = 'banners';
    case LobbyDisplay = 'lobby_display';
    case Website = 'website';
    case PhotoAlbums = 'photo_albums';

    // Office tools
    case Notes = 'notes';
    case Forms = 'forms';
    case Reports = 'reports';
    case PdfTemplates = 'pdf_templates';
    case DataMigration = 'data_migration';

    public function label(): string
    {
        return match ($this) {
            self::MemberDirectory => 'Member Directory',
            self::PersonalDates => 'My Dates',
            self::Rides => 'Ride Sharing',
            self::Leadership => 'Committees & Boards',
            self::School => 'School',
            self::Membership => 'Membership Dues',
            self::Invoices => 'Invoices & Payments',
            self::Statements => 'Statements',
            self::Fundraising => 'Fundraising',
            self::PurimBaskets => 'Purim Baskets',
            self::Accounting => 'Accounting',
            self::Events => 'Calendars & Events',
            self::ServiceSchedule => 'Service Schedule',
            self::Bookings => 'Bookings',
            self::Yahrzeits => 'Yahrzeits',
            self::Seating => 'High Holy Day Seating',
            self::Gabbai => 'Gabbai Dashboard',
            self::Cemetery => 'Cemetery',
            self::Campaigns => 'Email Campaigns',
            self::Texts => 'Text Messages',
            self::Banners => 'Banners',
            self::LobbyDisplay => 'Lobby Display',
            self::Website => 'Website Content',
            self::PhotoAlbums => 'Photo Albums',
            self::Notes => 'Notes & Tasks',
            self::Forms => 'Forms & Sign-ups',
            self::Reports => 'Reports',
            self::PdfTemplates => 'PDF Templates',
            self::DataMigration => 'Data Migration',
        };
    }

    /** Which menu items go with it. */
    public function description(): string
    {
        return match ($this) {
            self::MemberDirectory => 'The directory members search, and its settings',
            self::PersonalDates => 'Birthdays, anniversaries and yahrzeits members add in the member portal',
            self::Rides => 'Ride requests and volunteer drivers',
            self::Leadership => 'Leadership dashboard, committees and boards, and the member pages for them',
            self::School => 'Students, classes, attendance, grades, tuition tiers, and My Students in the member portal',
            self::Membership => 'Membership tiers and membership billing',
            self::Invoices => 'Invoices, reminders, autopay, and payment methods in the member portal',
            self::Statements => 'Account and tax statements',
            self::Fundraising => 'Campaigns, pledges and gifts, and My Pledges in the member portal',
            self::PurimBaskets => 'Shalach manot orders',
            self::Accounting => 'Chart of accounts and GL batches',
            self::Events => 'Calendars, events, and My Events in the member portal',
            self::ServiceSchedule => 'Service times and the weekly schedule',
            self::Bookings => 'Room and item bookings',
            self::Yahrzeits => 'Yahrzeits, reminders, and My Yahrzeits in the member portal',
            self::Seating => 'Seat maps and seat assignments',
            self::Gabbai => 'Torah readings, honors and aliyah pledges',
            self::Cemetery => 'Gravesites, deeds and interments',
            self::Campaigns => 'Email campaigns and email templates',
            self::Texts => 'Text messages to members',
            self::Banners => 'Announcements on the sign-in page and dashboards',
            self::LobbyDisplay => 'The settings for the TV screen in the lobby',
            self::Website => 'Website pages, templates and assets',
            self::PhotoAlbums => 'Photo albums in the office and in the member portal',
            self::Notes => 'Notes, tasks and the notification bell',
            self::Forms => 'Custom forms, and sign-ups in the member portal',
            self::Reports => 'Reports and data exports',
            self::PdfTemplates => 'Templates for letters and other PDFs',
            self::DataMigration => 'Imports from other synagogue software',
        };
    }

    /** The heading it is listed under on the Modules page. */
    public function group(): string
    {
        return match ($this) {
            self::MemberDirectory, self::PersonalDates, self::Rides, self::Leadership, self::School => 'People',
            self::Membership, self::Invoices, self::Statements, self::Fundraising, self::PurimBaskets, self::Accounting => 'Finance',
            self::Events, self::ServiceSchedule, self::Bookings, self::Yahrzeits, self::Seating, self::Gabbai, self::Cemetery => 'Calendar & Ritual',
            self::Campaigns, self::Texts, self::Banners, self::LobbyDisplay, self::Website, self::PhotoAlbums => 'Communication',
            self::Notes, self::Forms, self::Reports, self::PdfTemplates, self::DataMigration => 'Office Tools',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
