# TOCA Compliance Review — Shulnet

**Date:** 2026-12-09
**Baseline:** `main` @ `704798d`
**Method:** file size, git churn since 2026-01-01, and where domain logic sits, per [`resources/TOCA.md`](../resources/TOCA.md)
**Repo size:** app ~28k lines / 225 PHP files · frontend ~58k lines / 269 TSX files · 52 tests (7 unit, 45 feature) · 110 migrations

---

## Scores

| Dimension | Score | Evidence |
|-----------|:-----:|----------|
| Context Isolation | 4 / 10 | The member portal and the admin home each mix billing, school, ritual, and events in one controller and one page. |
| Component Coupling | 4 / 10 | `Member`, the shared Inertia props, admin routes, the sidebar, and `types/index.d.ts` sit on the path of unrelated features. |
| Architectural Clarity | 6 / 10 | Laravel layers and split route files are easy to name. Hot paths still skip the Actions and Services that quieter domains already use. |
| AI Parallelization | 5 / 10 | School, seating, cemetery, and campaigns can move apart. Member fields, nav, admin routes, shared types, and dashboard cards collide. |
| Independent Testability | 5 / 10 | Seven unit tests cover calendar, reports, payments, settings, and roles. Forty-five feature tests boot the app. Several large controllers have no focused test. |
| Token Optimization | 4 / 10 | The largest controllers and pages are also among the most-changed files of 2026. |

**Overall: 4.7 / 10**

## Core finding

The largest files are also the files that change. `MemberController` (877 lines, 26 commits in 2026), `DashboardController` (937 lines, 21 commits), and `MemberDashboardController` (1,502 lines, 20 commits) sit on the member and admin home paths. Shared types, the sidebar, and the route files collect unrelated features in the same places. School, seating, billing, payments, and the Hebrew calendar already show the smaller shape: a service, and in several cases a unit test. The highest-churn paths did not follow that pattern.

## Context hotspots

Ranked by lines and 2026 change frequency. Commits are commits since 2026-01-01 that touched the file. `financial.tsx` did not appear in the top 30, so its commit count is under 10.

| File | Lines | Commits 2026 | Why it costs context |
|------|------:|-------------:|----------------------|
| `app/Http/Controllers/Member/MemberDashboardController.php` | 1,502 | 20 | One index path reads invoices, students, yahrzeits, events, notes, payments, and gabbai assignments. 19 public methods. |
| `resources/js/pages/admin/dashboard.tsx` | 1,645 | 17 | Admin home UI for many domains in one page component. |
| `resources/js/pages/members/show.tsx` | 1,380 | 12 | Member profile page carries family, billing, school, and ritual UI together. |
| `resources/js/pages/admin/reports/financial.tsx` | 1,293 | under 10 | Large report page. Lower churn than the member and dashboard hubs. |
| `app/Http/Controllers/DashboardController.php` | 937 | 21 | Admin dashboard query surface. Five public methods, cross-domain reads. |
| `app/Http/Controllers/MemberController.php` | 877 | 26 | Highest-churn controller. CRUD, onboarding, and relationships in one class. 24 public methods. |
| `app/Http/Controllers/InvoiceController.php` | 679 | 13 | Billing behavior still lives in the controller beside `MembershipBillingService`. |
| `app/Http/Controllers/YahrzeitController.php` | 610 | 17 | Ritual calendar flow is a large controller even though `HebrewCalendarService` exists. |
| `resources/js/types/index.d.ts` | 577 | 33 | Page prop types for the whole app share one file. |
| `resources/js/components/app-sidebar.tsx` | 475 | 32 | Every new screen edits the same navigation component. |
| `routes/admin.php` | 483 | 18 | Admin features register in one route file. |
| `routes/web.php` | 51 | 56 | Small file, highest churn. New routes still pass through it. |
| `app/Models/Member.php` | 277 | 23 | Identity model is also the join point for unrelated features. |
| `app/Http/Middleware/HandleInertiaRequests.php` | 196 | 18 | Every page load shares notes, banners, Hebrew date, and payment setup. |

### Structural coupling beyond single files

- **Member dashboard read** — `MemberDashboardController::index` loads `Invoice`, `Student`, `Yahrzeit`, `Event`, `Note`, `Payment`, and `GabbaiAssignment` in one method. A portal change requires those domains at once.
- **Shared Inertia props** — `HandleInertiaRequests` loads notes, banners, the Hebrew date, and payment setup on every response. A yahrzeit page pays for payment and banner code it does not render.
- **Registration hubs** — `routes/web.php` (56 commits), `routes/admin.php`, `app-sidebar.tsx`, and `types/index.d.ts` are where unrelated features meet.
- **Uneven extraction** — `app/Actions` exists for members, invoices, yahrzeits, students, and events, and 17 services exist, but the hottest controllers still query models directly.

### Positive examples worth replicating

- **`HebrewCalendarService`** — own class, injected where ritual dates are needed, covered by `HebrewCalendarServiceTest`.
- **`FinancialReportService`**, **`PaymentService`**, and **`SettingsService`** — same pattern, each with a unit test.
- **Seating** — `app/Http/Controllers/Seating/` plus `SeatingService`.
- **`app/Actions`** — members, invoices, yahrzeits, students, and events already have an action folder.
- **Split route files** — `routes/admin.php`, `school.php`, `member.php`, `settings.php`, and `public.php`.
- **Payment gateways** — separate classes, including `AuthorizeNetPaymentGateway`.
- **`app/Ai/Tools`** — one class per tool.

## Recommendations

### Tier 1 — Low effort

1. **Name the hubs in `AGENTS.md`.** An agent asked to change seating or a yahrzeit letter has no map of shared hubs, so it opens `MemberDashboardController`, `types/index.d.ts`, and the sidebar. A short list of isolated clusters (calendar, billing, seating, school, payments) and the hub files does not shrink those files, and it stops a session from loading a 1,500-line controller for a change that does not touch it.
2. **Colocate new page types.** `types/index.d.ts` gained 33 commits in 2026 because every page prop type lands there. Put new Inertia prop types next to the page. Leave a barrel only for props that are truly shared. New pages stop paying a 577-line read, and two page PRs stop editing the same type file.
3. **Put new domain behavior in Actions or Services.** Hebrew calendar, financial reports, seating, and billing already have a service. The next feature added to `MemberController` or `DashboardController` increases a file everyone already has to read. For new work, add an Action or Service and a focused test. Do not grow `MemberDashboardController`.

### Tier 2 — Medium term

1. **Split the member dashboard by section.** `MemberDashboardController` is 1,502 lines and 19 public methods. Move each section into its own controller under `app/Http/Controllers/Member`, which already exists as a namespace. Portal bugs become local, and two agents can change yahrzeits and invoices without sharing the file.
2. **Compose the admin dashboard from existing services.** `DashboardController` (937 lines, 21 commits) and `resources/js/pages/admin/dashboard.tsx` (1,645 lines, 17 commits) are the admin home. Have the controller call `FinancialReportService` and `MembershipBillingService`, and split the page into section components.
3. **Split shared types and the sidebar config.** `types/index.d.ts` and `app-sidebar.tsx` are the two highest-churn frontend files after `routes/web.php`. Move domain types to domain files. Move the nav item list to a data module the sidebar renders.
4. **Thin `MemberController` into `app/Actions/Members`.** The controller has 24 public methods and 26 commits. `Actions/Members` already exists and is not where the churn went. Leave HTTP in the controller. Move onboarding and relationships into one action per use case.

### Tier 3 — Long term

1. **Keep `Member` as identity.** `Member.php` is the join point for school, cemetery, ritual, billing, and portal features. Leave identity, contact, and roles on `Member`. Let school, cemetery, and ritual models own their relationships and be loaded by the feature that needs them.
2. **Shrink shared Inertia props.** Share auth, locale, and permissions globally. Load banners, unseen notes, and payment setup as deferred or page-level props.
3. **Make the big pages compositions.** `members/show.tsx` and `admin/dashboard.tsx` are page-level god components. Keep the page as layout and data loading. Move each tab or card into a component with its own props type.

## AI agent parallelization map

| Work area | Parallel-safe today? | Blocker / boundary |
|-----------|:--------------------:|--------------------|
| School gradebook, attendance, exams, subjects | Yes | Own controllers, pages, and tests |
| Seating charts and seasons | Yes | `Http/Controllers/Seating` plus `SeatingService` |
| Yahrzeit letters | Yes, beside the calendar service | `YahrzeitController` is still large |
| Cemetery deeds, interments, gravesites | Yes | Separate controllers from the member portal |
| Email campaigns, banners, HTML pages | Yes | Own controllers |
| A new member field | No | `Member.php` and `MemberController` |
| A nav item | No | `app-sidebar.tsx` |
| An admin route | No | `routes/admin.php` and `routes/web.php` |
| A shared page prop | No | `types/index.d.ts` or `HandleInertiaRequests` |
| A dashboard card | No | `DashboardController` and `admin/dashboard.tsx`, or the member dashboard |

Rule of thumb from 2026 history: two features can proceed in parallel when neither touches `Member`, the member or admin dashboard, `app-sidebar.tsx`, `types/index.d.ts`, or the route registration files.

## Assessment summary

Shulnet is a Laravel and Inertia monolith with real isolated slices — Hebrew calendar, financial reports, payments, settings, and seating — that the highest-churn surfaces have not adopted. The member portal, the admin home, and member CRUD account for a small share of the files and a large share of 2026 edits. Splitting those controllers and pages by section, and stopping new work from landing in the shared type, sidebar, and route files, is the path that raises every TOCA dimension.
