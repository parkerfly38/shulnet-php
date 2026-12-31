# ShulNET 2.0

A modern synagogue management system built with Laravel and React.

## Overview

ShulNET is a comprehensive web application designed to help synagogues manage their members, religious school, events, yahrzeits, finances, leadership, communications, cemetery and ritual life in one place. It features a clean, modern interface, Hebrew calendar integration, an English/Spanish/Hebrew (RTL) interface, REST APIs for mobile apps and WordPress, and an AI assistant for administrators.

This is a replacement for the previous open source solution based on Zenbership.  It is a complete ground-up rewrite designed to use best of breed, contemporary technology that is approachable for small organizations to maintain and extend.

## Features

### Member Management
- Complete member profiles with personal and contact information
- Jewish/Hebrew details (Hebrew names, tribe, B'nai Mitzvah dates)
- Membership period tracking with invoice linking
- Role-based access control (Admin, Office, Member, Guest)
- Member types: Member, Contact, Prospect, Former Member
- **Member Onboarding Workflow** - Step-by-step wizard for onboarding new members with membership tier selection and automatic invoice generation
- **Family Relationships** - Link related members (spouses, children, etc.)
- **Notes and Member Care Alerts** - Notes on member records, with care alerts (Hospitalized, Mourning, Immediate Follow-Up, Other Emergency) surfaced on the dashboard
- **Excel Import** - Bulk import members from a downloadable template
- **Data Migration** - Move from another synagogue management system: map an export's columns and values, dry-run it, then import people and households, charges, payments, pledges, yahrzeits, seats and honors. Re-importing never duplicates records

### Member Portal
- Personal dashboard, profile editing and linked students
- View and pay invoices online
- View yahrzeits and request changes
- **My dates** - Add yahrzeits, and birthdays and anniversaries of family and friends, by Hebrew or civil date. They appear only on that member's calendar and in their private iCal feed, at `/member/my-dates`
- Register for events
- Request or volunteer for rides to services
- View their committees, boards, meetings and reports

### School Management
- **Student Management** - Complete student profiles with parent/guardian linking
- **School Tuition Tiers** - Configurable tuition pricing (Full, Multi-Child Discount, Scholarships, Payment Plans)
- **Student Onboarding Workflow** - Multi-step wizard to:
  - Add multiple students at once
  - Link to existing parents or create new parent records
  - Convert members to parents automatically
  - Select tuition tiers with quantity-based pricing
  - Generate invoices for tuition payments
- **Academics** - Class definitions, subjects, teachers, exams and grades (class, subject and exam)
- **Attendance** - Attendance records by class and student
- **School API** - Token-authenticated API for teacher and parent mobile apps (see [MOBILE_SCHOOL_API.md](MOBILE_SCHOOL_API.md))

### Event Management
- Multiple calendars (public or members-only) and event creation
- **Public calendar** at `/calendar` (month view, upcoming list, event pages) and an embeddable website widget, showing only public calendars and events to visitors
- **iCal feeds** - A subscribable feed per public calendar (`/calendar/feeds/{slug}.ics`) and a private, resettable feed per member
- **Recurring events** - Daily, weekly or monthly repeats ending on a date or after a count; edit or delete one event or the whole series
- **Guest registration** - Non-members register (and pay by card through Stripe or Authorize.Net) on a public event's page; RSVPs link to a contact record
- Event RSVP tracking with Excel export
- Ticket type management
- Event policies and permissions
- **Zoom Integration** - Automatic Zoom meeting creation and registration for events and meetings (see [ZOOM_INTEGRATION.md](ZOOM_INTEGRATION.md))

### Room and Item Bookings
- **Bookings** - Members ask at `/member/bookings` for rooms and items, such as a Torah scroll, within the hours and limits the office sets. The office approves requests at `/admin/bookings`, on a calendar only staff see, and can book directly
- Two bookings can't be approved for the same time. An optional fee is invoiced on approval

### Fundraising
- Campaigns with goals, gift levels and a fund (GL account)
- Pledges billed to members' invoices in installments, plus gifts from members and non-member donors
- Thank-you letters, pledge reminders and appeals by email or print
- Public giving page with online card and bank account payments, a donor wall and an embeddable progress thermometer
- Purim baskets at `/admin/purim-baskets`: members send shalach manot to chosen members or everyone, returned baskets are matched, each sender gets one invoice, and labels and cards list every sender
- Year-end tax receipts across all campaigns, lapsed-donor lists, year-over-year comparison and pledge aging (see [FUNDRAISING_README.md](FUNDRAISING_README.md))

### Committee and Board Management
- **Committee Management** - Create and manage synagogue committees
- **Board Management** - Track board of directors and governance
- **Member Terms** - Assign members to committees/boards with titles and term dates
- **Meeting Management** - Schedule meetings with agendas, Zoom links, and email invitations
- **Meeting Minutes** - Attach minutes to meetings after they occur
- **Reports** - Create and publish committee and board reports with date and content
- **Member Portal** - Members can view their committees/boards, upcoming meetings, and reports
- **Leadership Dashboard** - Executive overview with metrics, upcoming meetings, term expirations, and monthly reports

### Member Directory
- Members search for each other by name in the member portal and through `GET /api/member/directory`. Only current members with a login can open it
- Each member chooses whether to be listed and whether to show their household, phones, email and address. Hidden details never leave the server
- Off by default. The office opens it, sets the defaults and prints a copy at `/admin/member-directory` (see [app/Services/MemberDirectory/README.md](app/Services/MemberDirectory/README.md))

### Zmanim, Holidays and Parsha
- Daily zmanim, candle lighting and havdalah for the synagogue's location, calculated on the server with no outside service
- Holidays, fasts, Rosh Chodesh, special Shabbatot and the weekly parsha, for Israel or the diaspora
- Shown on the admin and member dashboards, in an embeddable website widget at `/calendar/zmanim`, and at `GET /api/public/jewish-calendar` for the mobile app
- Enter the latitude and longitude under Settings → Jewish Calendar Settings (see [app/Services/JewishCalendar/README.md](app/Services/JewishCalendar/README.md))

### Service Schedule
- Service times from rules at `/admin/service-schedule`: a fixed time or minutes before or after a zman, with rounding, by kind of day (weekday, Shabbat, eve, Yom Tov, Chol HaMoed, Rosh Chodesh, fast day, Chanukah and Purim)
- Put on a calendar three months ahead, so they also appear on the public calendar and in iCal feeds. Dates changed or cancelled by hand are kept
- Weekly schedule by email, on the day and hour you choose, and as a printable sheet. The email is off by default (see [app/Services/WorshipSchedule/README.md](app/Services/WorshipSchedule/README.md))

### Lobby Display
- A full-screen page for a TV in the lobby, at a secret address: zmanim, service times, this week's yahrzeits, announcements from banners, upcoming events and campaign progress take turns
- Choose the panels, their order, the layout, the timing and the language at `/admin/lobby-display`. Off by default
- Updates itself, runs for weeks, and is written for the old browsers in smart TVs (see [app/Services/LobbyDisplay/README.md](app/Services/LobbyDisplay/README.md))

### Yahrzeit Tracking
- Hebrew calendar integration
- Yahrzeit date management
- Hebrew month filtering and monthly yahrzeit lists
- **Automatic reminders** - Email, push notifications and texts to mourners a set number of days before each yahrzeit, with an optional second reminder and a preview of what is coming up, at `/admin/yahrzeit-reminders`. Off by default; `php artisan yahrzeits:send-reminders --dry-run` lists what would go out
- **Yahrzeits from members** - Yahrzeits members add wait at `/admin/yahrzeits/review`, out of every list, report and reminder, until the office accepts them, links them to one already in the list, or declines them (see [app/Services/PersonalDates/README.md](app/Services/PersonalDates/README.md))
- Automatic date conversions
- Excel import and export

### Ritual Life (Gabbai)
- **Honors Scheduling** - Assign members to aliyot and other honors by service date, with annual or triennial Torah reading cycle support
- **Honor History** - Honors each member received over a date range, and members not honored in a chosen number of months (never honored first), by kind of honor, with Excel export, at `/admin/gabbai/history`
- **Anniversaries and B'nai Mitzvah** - Upcoming wedding anniversaries and B'nai Mitzvah anniversaries for a date range
- **Aliyah Pledges** - Unpaid aliyah pledges from invoice line items

### High Holy Day Seating
- **Seat maps** - Upload a floor plan of the sanctuary and place seats on it, one at a time or a row at a time, grouped into color-coded sections
- **Member and non-member pricing** - Each seat has its own member and non-member price
- **Admin assignment** - Pick seats on the map, assign them to a member and invoice them in one step
- **Member self-service** - Members choose seats on the map and pay by card or add the charge to their account
- **Renewals** - Hold last year's seats for their holders until a renewal deadline before general sales open
- See [SEATING_README.md](SEATING_README.md)

### Rides to Services
- Members request rides to services with pickup location and passenger count
- Volunteer drivers claim open requests from the member portal

### Cemetery Management
- **Gravesites** - Cemetery, section, row and plot, status, dimensions, GPS coordinates, perpetual care and monument inscriptions
- **Deeds** - Plot ownership records linked to members
- **Interments** - Burial records with Hebrew name, dates, funeral home and officiating rabbi

### Financial Management
- Invoice creation and tracking
- Invoice items and line-by-line details
- Invoice aging reports
- Membership period billing
- **Automated dues billing** - Nightly generation of membership dues invoices on anniversary or fixed-date schedules (see [MEMBERSHIP_BILLING_README.md](MEMBERSHIP_BILLING_README.md))
- **Automated invoice generation** from onboarding workflows
- **Online payments** - Members pay invoices through Stripe, PayPal or Authorize.Net (selected in Settings)
- **Bank account (ACH) payments** - Members and donors pay from a bank account through Stripe ACH Direct Debit or Authorize.Net eCheck. Payments show as pending until the bank settles them; failed or returned debits reopen the invoice and email the finance staff
- **Print functionality** for invoices (index and edit pages)
- **Email invoices** with PDF attachments
- **Chart of Accounts and GL Batches** - Map revenue to GL accounts and hand payments to QuickBooks Online or other accounting software in balanced batches, each payment once (see [GL_BATCH_EXPORT_README.md](GL_BATCH_EXPORT_README.md))
- **Saved payment methods and autopay** - Members save cards and bank accounts (kept by Stripe or Authorize.Net, never here) and can have invoices charged on their due date. Failed charges are retried on a schedule you set, then the member is emailed and the invoice flagged. The office sees who is on autopay at `/admin/autopay`
- **Invoice reminders** - Email members before and after the due date on a schedule you set at `/admin/invoice-reminders`, by invoice type, with an editable message and pay-now link. Off by default; `php artisan invoices:send-reminders --dry-run` lists what would go out
- **Refunds** - Refund all or part of a payment from the invoice page, through Stripe, PayPal or Authorize.Net, or record one made by check. The invoice reopens, linked campaign gifts and tax receipts are reduced, and the audit log records who, how much and why
- **Statements** - Account statements (opening balance, charges, payments, closing balance, aging) and year-end tax statements that separate deductible contributions from seats, tuition and benefit value. Print or email them for everyone or a filtered list, with a send log. Members download their own at `/member/statements`
- **Financial Reports** - Income summary, outstanding balances, aging, revenue by source, member growth, tuition revenue, payment methods, event revenue and budget vs. actual
- **Exports** - Members, invoices, students, financial summaries and yahrzeits

### AI Assistant
- Chat widget for administrators that answers questions from live data ("Who has a yahrzeit this week?", "Which families owe more than $500?")
- 11 read-only tools covering members, yahrzeits, events, RSVPs, students, invoices, financial reports and the Hebrew calendar
- OpenAI by default via the Laravel AI SDK; Ollama, Anthropic, Gemini and other providers are a configuration change
- Admin role enforced on the route and on every tool call; conversations persist for 30 days
- See [AI_ASSISTANT.md](AI_ASSISTANT.md)

### Content Management (HTML Publisher)
- **HTML Page Management** - Create and publish web pages with rich text editor
- **Template System** - Reusable templates with headers, footers, and custom CSS
- **Asset Library** - Upload and manage images and files with metadata
- **Photo Albums** - Public or members-only albums at `/photo-albums`, with bulk upload, thumbnails and code to put an album on a page (see `app/Services/PhotoAlbums/README.md`)
- **Multi-Storage Support** - Local, Amazon S3 or CloudFlare R2
- **SEO Optimization** - Meta descriptions, keywords, and custom slugs
- **Publishing Workflow** - Draft and published states with scheduling
- **Navigation Management** - Control which pages appear in site navigation
- **Public Website** - Published pages are served at `/{slug}` without login, with a generated menu and a configurable home page

### Email Campaign Management
- **Campaign Creation** - Manage multiple email campaigns and newsletters
- **Subscriber Management** - Member subscription tracking with opt-in/opt-out
- **Double Opt-in Support** - Confirmation emails for verified subscriptions
- **Campaign Emails** - Send newsletters and announcements to subscribers
- **Delivery statistics** - Sent, delivered, bounced, opened and clicked for each campaign email, reported by Mailgun or SendGrid. Addresses that bounce are flagged on the member's page and skipped from then on. Open and click tracking is off by default (see [app/Services/EmailDelivery/README.md](app/Services/EmailDelivery/README.md))
- **Bulk Operations** - Subscribe multiple members at once
- **Email Templates** - Reusable templates with variable substitution
- **Compliance** - CAN-SPAM and GDPR-ready features

### Text Messages
- **Texts through Twilio** - Short-notice news to all members, a committee, an event's registrants or chosen members, at `/admin/text-messages`. Off by default (see [app/Services/Sms/README.md](app/Services/Sms/README.md))
- **Consent** - Only members who agreed are texted. STOP and START replies update their choice
- **Quiet hours and delivery log** - Texts wait until quiet hours end, and each recipient's delivery status is kept
- **Reminders by text** - Optional for yahrzeits, honors and invoices

### Banners and Push Notifications
- Site and app banners targeted by audience, with start and end dates
- Optional push notifications to mobile apps through Firebase Cloud Messaging
- Public banner feed for the WordPress plugin (see [BANNER_SYSTEM_README.md](BANNER_SYSTEM_README.md) and [FIREBASE_IMPLEMENTATION.md](FIREBASE_IMPLEMENTATION.md))

### Forms and PDF Templates
- **Forms** - Build forms, preview them, accept public submissions and review responses
- **Sign-up sheets** - Forms with dated slots that members take in the member portal, for meal trains, kiddush sponsorships and learning, with optional prices, reminder emails and a link to member care alerts
- **PDF Templates** - HTML templates with merge fields for generating letters and documents as PDFs

### Integrations and APIs
- **REST API** - Sanctum token API for admin, member and school mobile apps (see [REACT_NATIVE_API.md](REACT_NATIVE_API.md)), with OpenAPI docs generated by Scramble
- **API Tokens** - Admins issue and revoke tokens at `/admin/api-tokens`
- **WordPress Plugin** - Shows ShulNET banners on a WordPress site by auto-display, shortcode or widget (see [wordpress-plugin/README.md](wordpress-plugin/README.md))

### Platform
- **Multilingual** - English, Spanish and Hebrew with right-to-left layout
- **Two-factor authentication** for user accounts
- **Role switching** - Users with several roles switch between them without signing out
- **Global search** across the admin area

### Modules
- Admins choose which modules appear in the menus and on the dashboards, for the office and for members, at `/admin/modules`. All are on at first
- Presentation only: pages, APIs, scheduled jobs and data of a hidden module keep working (see [app/Services/Modules/README.md](app/Services/Modules/README.md))

### Dashboard
- Members joined trend analysis (line chart)
- Current Hebrew month yahrzeits
- Upcoming events preview
- Open invoices by aging (0-30, 31-60, 61-90, 90+ days)
- Member care alerts
- **Quick action workflows** - One-click access to member and student onboarding

## Tech Stack

### Backend
- **Laravel 13.x** - PHP framework, version 12.x prior to October 2026
- **Inertia.js** - Server-side rendering for React
- **SQLite** - Database (configurable for MySQL/PostgreSQL/SQL Server)
- **Fortify** - Authentication, including two-factor
- **Sanctum** - API tokens for mobile apps and integrations
- **Laravel AI SDK** - AI assistant agent and tools
- **Scramble** - OpenAPI documentation
- **DomPDF** and **Laravel Excel** - PDF generation, imports and exports

### Frontend
- **React 19.x** - UI library
- **TypeScript** - Type safety
- **Tailwind CSS 4.x** - Styling
- **Recharts** - Data visualization
- **Radix UI** - Accessible components

## Installation

### Prerequisites
- PHP 8.4.1 or higher (required by Laravel 13)
- Composer
- Node.js 18+ and npm
- SQLite (or MySQL/PostgreSQL/SQL Server)

### Setup

1. **Clone the repository**
   ```bash
   git clone <repository-url>
   cd shulnet-php
   ```

2. **Install PHP dependencies**
   ```bash
   composer install
   ```

3. **Install JavaScript dependencies**
   ```bash
   npm install
   ```

4. **Configure environment**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Back up the generated `APP_KEY` somewhere safe. Payment, email, SMS and Zoom secrets entered in Settings are encrypted with it, and can't be read without it (see [SECURITY.md](SECURITY.md)).

5. **Configure database**
   
   Edit `.env` and set your database connection. For SQLite (default):
   ```env
   DB_CONNECTION=sqlite
   DB_DATABASE=/absolute/path/to/database/database.sqlite
   ```

6. **Run migrations**
   ```bash
   touch database/database.sqlite  # If using SQLite
   php artisan migrate
   ```

7. **Seed the database (optional but recommended)**
   ```bash
   php artisan db:seed
   ```
   
   This will populate:
   - Membership tiers (Individual, Family, Student, Senior, etc.)
   - School tuition tiers (Full Tuition, Discounts, Scholarships, Payment Plans)
   - Sample members and parents (for testing)
   - Sample committees and boards with members
   - HTML templates, pages, and assets (for content management demo)

8. **Build assets**
   ```bash
   npm run build
   ```

## Development

### Running the development server

1. **Start the Laravel server**
   ```bash
   php artisan serve
   ```

2. **Start the Vite dev server** (in another terminal)
   ```bash
   npm run dev
   ```

3. **Access the application**
   
   Open your browser to `http://localhost:8000`

### Development commands

```bash
# Run tests
php artisan test

# Run type checking
npm run type-check

# Run linting
npm run lint

# Format code
npm run format
```

### Internationalization (i18n) and RTL

The UI supports English (`en`), Spanish (`es`) and Hebrew (`he`, right-to-left).

- **Translations** live in `lang/{locale}.json`. Keys are the English strings; missing keys fall back to English.
- **In React**, use the hook:
  ```tsx
  const { t } = useTranslation(); // resources/js/hooks/use-translation.ts
  <Button>{t('Save')}</Button>
  <p>{t('Hello, :name', { name: user.name })}</p>
  ```
- **Locale resolution** (`SetLocale` middleware): the user's saved `users.locale`, then the `locale` cookie, then the app default.
- **Switching language**: the `LanguageSwitcher` component (auth screens and sidebar) PATCHes `/settings/locale`.
- **RTL**: `<html dir>` is set from the locale and Radix `DirectionProvider` is configured. Use Tailwind logical classes (`ms-`, `me-`, `ps-`, `pe-`, `text-start`, `start-`, `end-`) instead of `ml-`/`mr-`/`left-`/`right-`.
- **Adding a language**: add its code to `supported_locales` in `config/app.php`, create `lang/xx.json`, and add its label to the language switcher.
- Spanish and Hebrew translations are a first draft and should be reviewed by native speakers. The Hebrew *calendar* features are independent of the UI language.

## Deployment

### Versioning

The application version lives in the `VERSION` file in the project root. It ships with each deployment and is shown in the sidebar and the API docs. For a release, update `VERSION`, commit it, and tag the commit `v` plus the version (for example `v1.0.9.3`). If you cache config (`php artisan config:cache`), re-run it after deploying so the new version is picked up.

### TinyMCE Installation

TinyMCE is excluded from the repository (listed in `.gitignore`) and must be installed during deployment.

**Copy TinyMCE files to the public directory:**

```bash
# After running npm install, copy TinyMCE to public directory
cp -r node_modules/tinymce public/
```

This copies the complete TinyMCE library (version 8.6.0) to `public/tinymce/`, which is required by the Rich Text Editor component at `/tinymce/tinymce.min.js`.

**Deployment Checklist:**
1. Run `npm install` to install all dependencies
2. Copy TinyMCE: `cp -r node_modules/tinymce public/`
3. Build assets: `npm run build`
4. Clear caches: `php artisan optimize:clear`
5. Run migrations: `php artisan migrate --force`

### Production Build

When deploying to production:

```bash
# Install dependencies
composer install --no-dev --optimize-autoloader
npm install

# Copy TinyMCE to public directory
cp -r node_modules/tinymce public/

# Build frontend assets
npm run build

# Optimize Laravel
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## Project Structure

```
app/
├── Actions/          # Reusable queries shared by controllers and AI tools (Fortify actions too)
├── Ai/
│   ├── Agents/       # AdminAssistant agent
│   └── Tools/        # Read-only tools the assistant can call
├── Console/
│   └── Commands/     # Scheduled commands (dues, push notifications, AI pruning)
├── Enums/            # Enum definitions (UserRole, MemberCareAlert)
├── Http/
│   ├── Controllers/  # Application controllers
│   │   ├── Member/   # Member-facing controllers
│   ├── Middleware/   # Custom middleware
│   └── Requests/     # Form requests
├── Mail/             # Mailable classes
│   ├── InvoiceMail.php
│   └── MeetingInvitationMail.php
├── Models/           # Eloquent models
│   ├── Member.php
│   ├── Student.php
│   ├── ParentModel.php
│   ├── Committee.php
│   ├── Board.php
│   ├── Meeting.php
│   ├── Report.php
│   ├── MembershipTier.php
│   ├── SchoolTuitionTier.php
│   ├── HtmlPage.php
│   ├── HtmlTemplate.php
│   ├── HtmlAsset.php
│   ├── Invoice.php
│   └── ...
├── Policies/         # Authorization policies
├── Services/         # Business logic services
│   ├── HebrewCalendarService.php
│   ├── FinancialReportService.php
│   ├── MembershipBillingService.php
│   ├── PaymentService.php        # Stripe, PayPal and Authorize.Net gateways
│   ├── Payments/                 # Bank account (ACH) payments, settlement, and saved payment methods
│   ├── Autopay/                  # Charging invoices on their due date, retries
│   ├── InvoiceReminders/         # Reminder emails for unpaid invoices
│   ├── Bookings/                 # Booking rooms and items: availability, approval, conflicts and fees
│   ├── PersonalDates/            # Dates members add for themselves, and office review of their yahrzeits
│   ├── YahrzeitReminders/        # Automatic reminders to mourners
│   ├── AssetLibrary/             # Where asset library files are stored: this server, S3 or R2
│   ├── PhotoAlbums/              # Photo albums, thumbnails and who can see them
│   ├── PurimBaskets/             # Purim basket orders, matching, invoices, labels and cards
│   ├── SignUps/                  # Sign-up sheets: slots, invoices and reminders
│   ├── EmailDelivery/            # Campaign statistics, delivery reports and bounced addresses
│   ├── Sms/                      # Text messages through Twilio, consent and quiet hours
│   ├── FirebaseService.php
│   ├── ZoomService.php
│   └── SettingsService.php
└── Traits/           # Reusable traits

resources/
├── css/              # Stylesheets
├── js/
│   ├── components/   # React components
│   │   └── ui/       # shadcn/ui components
│   ├── layouts/      # Layout components
│   ├── ├── html-publisher/
│   │   │   ├── pages/
│   │   │   ├── templates/
│   │   │   └── assets/
│   │   pages/        # Inertia pages
│   │   ├── dashboard.tsx
│   │   ├── members/
│   │   ├── invoices/
│   │   ├── member/   # Member-facing pages
│   │   │   ├── committees/
│   │   │   └── boards/
│   │   └── admin/
│   │       ├── committees/
│   │       ├── boards/
│   │       ├── meetings/
│   │       ├── reports/
│   │       ├── leadership/
│   │       ├── membership-tiers/
│   │       └── school-tuition-tiers/
│   └── types/        # TypeScript definitions
└── views/            # Blade templates
    └── emails/       # Email templates
        ├── invoice.blade.php
        └── meeting-invitation.blade.php

database/
├── factories/        # Model factories
├── migrations/       # Database migrations
└── seeders/          # Demo data, one seeder per feature; DatabaseSeeder runs them all
    └── Concerns/     # What the feature seeders share
```

## Key Features Explained

### Onboarding Workflows

The dashboard provides streamlined onboarding workflows for both members and students:

**Member Onboarding (4 steps):**
1. **Member Details** - Basic information (name, email, phone, address, etc.)
2. **Additional Details** - Jewish/Hebrew information, dates, etc.
3. **Membership Tier** - Select tier with pricing and billing period
4. **Review & Invoice** - Confirm details and optionally create an invoice

**Student Onboarding (4 steps):**
1. **Student Details** - Add one or multiple students with all information
2. **Parent Selection** - Choose from existing parents, convert a member to parent, or create new parent
3. **Tuition Tier** - Select school tuition tier (Full, Multi-Child Discount, Scholarships, Payment Plans)
4. **Review & Invoice** - Confirm details and optionally create an invoice

Both workflows support:
- Automatic invoice generation with customizable dates
- Email invoice delivery with PDF attachments
- Real-time validation
- Step-by-step progress tracking

### School Tuition Tiers

Configurable tuition pricing options including:
- **Full Tuition** - $5,000/annual
- **Multi-Child Discount** - $4,000/annual
- **Scholarship Tiers** - Full, 50%, and 25% scholarships
- **Payment Plans** - Semester ($2,750) and Monthly ($500) options
- **Negotiated Tuition** - Custom pricing for special cases

Each tier includes:
- Detailed feature descriptions
- Flexible billing periods (annual, semester, monthly, custom)
- Quantity-based pricing for multiple students

### Hebrew Calendar Integration

The system includes a `HebrewCalendarService` that converts Gregorian dates to Hebrew dates using PHP's `jdtojewish()` function. This enables:
- Yahrzeit tracking by Hebrew month
- Hebrew date display throughout the application
- Accurate Hebrew calendar calculations

Zmanim, holidays and the weekly parsha are in `app/Services/JewishCalendar`.

### Role-Based Access Control

Users are assigned roles that determine their permissions:
- **Admin** - Full system access
- **Office** - Administrative functions
- **Member** - Limited member functions
- **Guest** - Read-only access

See `app/Enums/UserRole.php` and `app/Traits/HasRoles.php` for implementation details.

### Membership Periods

Track member status over time with:
- Begin and end dates
- Membership types
- Optional invoice linking
- Active/expired status tracking

### Invoice Management

Comprehensive invoicing features:
- Multiple invoice statuses (draft, open, paid, overdue, cancelled)
- Line-item support with quantity and pricing
- Recurring invoice scheduling
- Invoice aging reports (0-30, 31-60, 61-90, 90+ days)
- Print functionality for physical copies
- Email delivery with PDF attachments
- Polymorphic relationships (invoiceable to Members or Parents)

### Content Management System

The HTML Publisher provides a complete content management system for creating and publishing web pages:

**Page Management:**
- Rich text editor with full formatting capabilities
- SEO-friendly URLs with customizable slugs
- Meta descriptions and keywords for search optimization
- Draft and published states with publication scheduling
- Navigation menu integration (show/hide pages)
- Sort order control for menu placement
- Per-page header/footer overrides

**Public Website:**
- Live pages (published, and not scheduled for later) are served at `/{slug}` with no login; drafts, archived and future pages return 404
- Settings → Website Content: **Website Home Page** serves a page at `/` in place of the welcome screen; **Website Folder** moves pages under a prefix such as `/site/about`
- A menu is generated from live pages marked "Show in navigation", in sort order; put `{{site_navigation}}` in a header, navigation or footer to place it
- Served by a fallback route (`PublicSiteController`), so application routes always win and page slugs that clash with them are rejected
- Custom domains: point DNS at the server, set `APP_URL`, and give your web server or reverse proxy the domain (see `public/user-docs/content-management.html`)

**Template System:**
- Create reusable templates with headers and footers
- Custom CSS per template
- Template inheritance - pages can use templates or standalone content
- Track template usage across pages
- Visual template preview

**Asset Library:**
- Upload images and files with drag-and-drop support
- Automatic image dimension detection
- Alt text for accessibility
- Multiple storage provider support:
  - Local storage (default)
  - Amazon S3
  - CloudFlare R2
- Asset metadata tracking (file size, MIME type, dimensions)
- Copy-to-clipboard for easy insertion into pages

**Use Cases:**
- Public-facing website pages
- Community newsletters and announcements
- Event landing pages
- Educational content and resources
- Board meeting minutes and documents

Access the HTML Publisher at `/admin/html-pages` in the application.

### Committee and Board Management

The system provides comprehensive tools for managing synagogue committees and the board of directors:

**Committee and Board Structure:**
- Create and manage multiple committees (e.g., Ritual, Education, Social Action)
- Track board of directors with descriptions and responsibilities
- Add members to committees/boards with specific titles and term dates
- Term tracking with start and end dates for accountability
- Active member counts and roster management

**Meeting Management:**
- Schedule meetings with date, time, and agenda
- Add virtual meeting links (Zoom, Teams, etc.)
- Email automatic meeting invitations to all committee/board members
- Attach minutes after meetings for record-keeping
- Track upcoming and past meetings
- View meeting history with searchable records

**Reports System:**
- Create committee and board reports with title, date, and rich content
- Publish monthly reports and activity summaries
- Track report history for transparency
- View all reports by committee or board

**Member Portal:**
- Members can view "My Committees" and "My Boards"
- Access to upcoming meeting schedules
- View other committee/board members with contact information
- Read published reports and minutes
- Stay informed about committee activities

**Leadership Dashboard:**
- Executive overview at `/admin/leadership`
- Real-time statistics:
  - Total committees and boards with member counts
  - Upcoming meetings in next 30 days
  - Terms expiring in next 60 days
- Upcoming and recent meeting lists
- Term expiration tracking with color-coded urgency:
  - Red: Terms ending within 14 days
  - Yellow: Terms ending within 30 days
  - Gray: Terms ending within 60 days
- Monthly report summaries
- Quick access to committee and board management

**Use Cases:**
- Board of Directors governance
- Committee roster management
- Meeting coordination and documentation
- Term rotation tracking
- Organizational transparency
- Member engagement and participation

Access committee management at `/admin/committees` and board management at `/admin/boards`.

## Documentation

**User guide:** step-by-step documentation for administrators, office staff and members is served by the app at `/user-docs/` (linked as "Documentation" in the sidebar). The source is in [public/user-docs](public/user-docs/index.html).

**Developer guides** in this repository:

- **[AI Assistant](AI_ASSISTANT.md)** - Admin assistant, tools, providers and conversation retention
- **[Roles and Permissions](ROLES_README.md)** - Developer guide to the role system
- **[Committees and Boards](COMMITTEES_BOARDS_README.md)** - Committees, boards, meetings, minutes and reports
- **[Membership Billing](MEMBERSHIP_BILLING_README.md)** and **[Quickstart](MEMBERSHIP_BILLING_QUICKSTART.md)** - Automated dues generation
- **[GL Batches](GL_BATCH_EXPORT_README.md)** - Chart of accounts and batches for accounting software
- **[Fundraising Campaigns](FUNDRAISING_README.md)** - Pledges, gifts, donor letters, appeals, online giving and tax receipts
- **[High Holy Day Seating](SEATING_README.md)** - Seat maps, seat assignment, member seat sales and renewals
- **[Banner System](BANNER_SYSTEM_README.md)** - Banners and push notifications
- **[Firebase](FIREBASE_IMPLEMENTATION.md)** - Push notification setup
- **[Zoom Integration](ZOOM_INTEGRATION.md)** - Zoom meetings for events and committee meetings
- **[HTML Publisher Seeded Content](HTML_PUBLISHER_SEEDED_CONTENT.md)** - Demo pages, templates and assets
- **[Mobile API](REACT_NATIVE_API.md)** - REST API for React Native and other mobile apps
- **[Mobile School API](MOBILE_SCHOOL_API.md)** - Teacher and parent app endpoints
- **[Microsoft SQL Server](SQLSERVER_README.md)** - Setup, and how it differs from the other databases
- **[WordPress Plugin](wordpress-plugin/README.md)** - Showing ShulNET banners on WordPress

Interactive API documentation is generated by Scramble at `/docs/api`.

## Configuration

### Database

The application supports multiple database drivers. Edit `.env`:

```env
# SQLite (default)
DB_CONNECTION=sqlite

# MySQL
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=shulnet
DB_USERNAME=root
DB_PASSWORD=

# PostgreSQL
DB_CONNECTION=pgsql

# Microsoft SQL Server (see SQLSERVER_README.md)
DB_CONNECTION=sqlsrv
DB_PORT=1433
```

### Mail

Configure mail settings in `.env` for invoice and notification emails:

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_ENCRYPTION=null
MAIL_FROM_ADDRESS="hello@example.com"
MAIL_FROM_NAME="${APP_NAME}"
```

### AI Assistant

The assistant uses the provider named by `AI_PROVIDER` (OpenAI when unset). Providers are defined in `config/ai.php`.

```env
# OpenAI
AI_PROVIDER=openai
OPENAI_API_KEY=sk-...

# Or a local Ollama model, keeping data on your own server
AI_PROVIDER=ollama
OLLAMA_URL=http://localhost:11434
OLLAMA_MODEL=gemma4:12b
```

See [AI_ASSISTANT.md](AI_ASSISTANT.md) for details.

### Payments, Zoom and Push Notifications

Each integration is optional and configured in `.env` (keys are read in `config/services.php`):

```env
STRIPE_PUBLIC_KEY=
STRIPE_SECRET_KEY=
PAYPAL_CLIENT_ID=
PAYPAL_SECRET=
PAYPAL_MODE=sandbox   # or production
PAYPAL_CURRENCY=USD
AUTHORIZE_NET_API_LOGIN_ID=
AUTHORIZE_NET_TRANSACTION_KEY=
AUTHORIZE_NET_ENVIRONMENT=sandbox

FIREBASE_CREDENTIALS=/storage/firebase/firebase-credentials.json
```

Choose the active payment processor in Settings (`/admin/settings`). Zoom and Twilio credentials are entered there too, under Integrations, not in `.env`. In Twilio, send incoming messages to `/webhooks/twilio/incoming` on your site, so that STOP and START work.

Mail is set up at `/admin/email-settings`: SMTP, Mailgun, SendGrid or AWS SES. For delivery statistics and bounce handling, use Mailgun or SendGrid and give it the webhook address shown there. SendGrid belongs to Twilio, but its account and API key are separate from the ones used for texts.

### Scheduled Jobs

Recurring tasks are defined in `routes/console.php` and run by Laravel's scheduler. The scheduler does nothing on its own: your server must invoke `php artisan schedule:run` **every minute**.

| Command | Schedule | Purpose |
|---------|----------|---------|
| `banners:send-push-notifications` | Every 15 minutes | Sends push notifications for pending banners |
| `membership:generate-dues` | Daily at 01:00 | Generates membership dues invoices based on billing settings (anniversary or fixed date) |
| `yahrzeits:send-reminders` | Daily at 13:00 | Reminds mourners of upcoming yahrzeits, if turned on |
| `signups:send-reminders` | Daily at 13:00 | Emails members about the sign-up sheet slots they took, on the days each sheet asks for |
| `sms:send` | Every minute | Sends waiting text messages, outside quiet hours |
| `services:generate` | Daily at 09:00 | Puts service times on the calendar, three months ahead |
| `services:email-schedule` | Hourly | Emails members the weekly service schedule at the chosen day and hour, if turned on |
| `ai:prune-conversations --days=30` | Daily at 02:00 | Deletes admin assistant conversations inactive for more than 30 days |

Times use the application timezone (`APP_TIMEZONE`).

**Enable the scheduler** with a single cron entry on the server:

```bash
* * * * * cd /path/to/shulnet-php && php artisan schedule:run >> /dev/null 2>&1
```

For local development you can run `php artisan schedule:work` instead. The bundled Docker image runs the scheduler for you: supervisor starts a `laravel-scheduler` program (`schedule:work`) alongside PHP-FPM, nginx and the queue worker, so no host cron entry is needed. If you run multiple container replicas, run the scheduler on only one of them (or use `->onOneServer()` with a shared cache) to avoid duplicate runs.

**Useful commands:**

```bash
php artisan schedule:list                          # Show all scheduled tasks and next run times
php artisan schedule:test                          # Pick a scheduled task and run it now
php artisan membership:generate-dues --dry-run     # Preview dues invoices without creating them
php artisan membership:generate-dues --date=2026-09-01   # Check renewals as of a given date
php artisan membership:generate-dues --force       # Generate even if auto-generation is disabled
php artisan ai:prune-conversations --days=14       # Prune with a different retention window
```

**Changing a schedule or retention window:** edit the `Schedule::command(...)` entries in `routes/console.php`. For example, change `--days=30` there to keep assistant conversations for a different period. The assistant widget also ignores conversations older than 30 days when restoring history, which is set in `AdminChatController::show`.

### Asset Storage

Configure asset storage for the HTML Publisher in `.env`:

```env
# Amazon S3. Local storage needs no settings here.
AWS_ACCESS_KEY_ID=your-key-id
AWS_SECRET_ACCESS_KEY=your-secret-key
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=your-bucket-name
AWS_URL=https://cdn.example.org   # optional: a CDN in front of the bucket

# CloudFlare R2 uses the same settings, with an R2 API token's keys and:
AWS_DEFAULT_REGION=auto
AWS_ENDPOINT=https://<account-id>.r2.cloudflarestorage.com
AWS_URL=https://photos.example.org   # the bucket's public address
```

Choose the provider in Settings (`/admin/settings`) under "Image & File Storage". It applies to new files; existing ones stay where they are. If CloudFlare R2 is chosen with no bucket set, or Azure is chosen (not supported yet), files stay on this server.

In the bucket, let the public read `html-assets/*` only. **Keep `members-only/*` private**: it holds the photos in members-only albums, which ShulNET sends to members itself. An R2 bucket's public address opens everything in it, so add a rule in CloudFlare that blocks `/members-only/`.

Photo uploads need PHP's `gd` extension with JPEG and WebP support. The server's upload limit (`upload_max_filesize`, `post_max_size` and, for nginx, `client_max_body_size`) caps the size of each photo, up to 20 MB.

## Testing

```bash
# Run all tests
php artisan test

# Run specific test file
php artisan test tests/Feature/AdminChatTest.php

# Run with coverage
php artisan test --coverage
```

## Docker

Release images are available here:
https://hub.docker.com/repository/docker/parkerfly38/shulnet-php/general

```bash
docker pull parkerfly38/shulnet-php:latest
```

### Supply Chain Attestations

All Docker images are built with supply chain attestations for enhanced security and transparency:

- **🔐 Provenance Attestation** - Cryptographic proof of how, when, and where the image was built
- **📦 SBOM (Software Bill of Materials)** - Complete inventory of all software components and dependencies
- **🎯 GitHub Artifact Attestations** - Traceability from source code to deployment

**Benefits:**
- Verify image integrity and authenticity
- Track vulnerabilities across all dependencies
- Meet compliance requirements (SLSA, SSDF, SOC 2)
- Complete transparency into what's inside each image

**View Attestations:**
```bash
# View provenance
docker buildx imagetools inspect <imagename> --format '{{ json .Provenance }}'

# View SBOM
docker buildx imagetools inspect <imagename> --format '{{ json .SBOM }}'
```

**Build Locally:**
```bash
# Single platform, loaded to Docker
docker build -t shulnet-php:local .

# With provenance and SBOM attestations
docker buildx build --provenance=true --sbom=true -t shulnet-php:local --load .
```

The image runs PHP-FPM, nginx, the queue worker and the scheduler under supervisor.

## Security

To report a vulnerability, see [SECURITY.md](SECURITY.md). Please don't open a public issue. It also covers how ShulNET stores credentials, rotating `APP_KEY`, and a hardening checklist for production installs.

## Contributing

1. Create a feature branch
2. Make your changes
3. Make sure to create appropriate tests
4. Run tests and linting
5. Submit a pull request against the current, in-progress version branch

## License

Copyright (c) 2026 Brian Kresge

This program is free software: you can redistribute it and/or modify it under the terms of the GNU Affero General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the [LICENSE](LICENSE) file for the full text.

If you modify ShulNet and make it available to users over a network, you must offer those users the complete corresponding source code of your modified version.

Releases prior to this change were distributed under the MIT License and remain available under those terms.

The WordPress plugin in `wordpress-plugin/` is licensed separately under GPL v2 or later.

## Support

For issues and questions, please contact the development team.
