# User Roles System

This Laravel application now includes a comprehensive and combinable user roles system that allows users to have multiple roles simultaneously.

## Available Roles

### Staff roles (admin panel)

- **Admin** (`admin`) - Super administrator with access to everything
- **Synagogue Administrator** (`synagogue_admin`) - Day-to-day synagogue operations
- **School Administrator** (`school_admin`) - Religious/Hebrew school
- **Cemetery Administrator** (`cemetery_admin`) - Cemetery management
- **Gabbai** (`gabbai`) - Honors, Torah readings and yahrzeits
- **Board Officer** (`board_officer`) - Boards, committees and reports
- **Teacher** (`teacher`) - The school area (classes, gradebook, attendance, students)

### Portal roles

- **Member** (`member`) - Basic member access
- **Parent** (`parent`) - Parent/guardian access
- **Student** (`student`) - Student access

## Permissions

Admin-panel features are grouped into areas (`App\Enums\Permission`). Each role is
granted a set of areas in `UserRole::permissions()`, which is the one place to change
who can see what. The Admin role is granted every area.

| Area | What it covers | Admin | Synagogue Admin | School Admin | Cemetery Admin | Gabbai | Board Officer | Teacher |
|---|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| `users` | Users, roles, 2FA resets | ✓ | | | | | | |
| `settings` | General/email settings, PDF templates, API tokens | ✓ | | | | | | |
| `audit` | Audit log and role report | ✓ | | | | | | |
| `members` | Members, membership tiers, global search, admin dashboard | ✓ | ✓ | | | | | |
| `finance` | Invoices, membership billing, GL batch, chart of accounts | ✓ | ✓ | | | | | |
| `campaigns` | Email campaigns and email templates | ✓ | ✓ | | | | | |
| `texts` | Text messages to members, and the log of texts sent | ✓ | ✓ | | | | | |
| `forms` | Custom forms | ✓ | ✓ | | | | | |
| `content` | HTML pages, templates, assets | ✓ | ✓ | | | | | |
| `banners` | Banners | ✓ | ✓ | | | | | |
| `seating` | High Holy Day seating | ✓ | ✓ | | | | | |
| `events` | Calendars, events, RSVPs, room and item bookings | ✓ | ✓ | ✓ | | ✓ | | |
| `yahrzeits` | Yahrzeits and reminder letters | ✓ | ✓ | | ✓ | ✓ | | |
| `gabbai` | Gabbai dashboard, honors, anniversaries | ✓ | ✓ | | | ✓ | | |
| `leadership` | Leadership dashboard, boards, committees, meetings | ✓ | ✓ | | | | ✓ | |
| `reports` | Reports and data exports (the student export also needs `school`) | ✓ | ✓ | | | | ✓ | |
| `school` | School, students, classes, grades, school API | ✓ | | ✓ | | | | ✓ |
| `tuition` | School tuition tiers | ✓ | | ✓ | | | | |
| `cemetery` | Gravesites, deeds, interments | ✓ | | | ✓ | | | |
| `notes` | Notes & tasks | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | |

The AI assistant and API token management stay Admin-only.

### Note departments

The `notes` area lets a role open Notes & Tasks. Which notes it then sees depends on each
note's department (`App\Enums\NoteDepartment`, column `notes.department`):

| Note | Who sees it |
|---|---|
| General (no department) | Administrator, Synagogue Administrator |
| School | Administrator, School Administrator |
| Cemetery | Administrator, Cemetery Administrator |
| Gabbai | Administrator, Gabbai |

Everyone also sees notes assigned to them and notes they wrote (`notes.created_by`, set
automatically). Board Officers therefore see only their own and assigned notes.

New notes default to the author's department: shul admins write general notes, and a School
Administrator, Cemetery Administrator or Gabbai writes to their own department. The author can
change it, for example to hand a note to another department or to the synagogue office. Notes
created before departments existed are general.

The rules live in `Note::scopeVisibleTo()` (lists, statistics, API) and `Note::isVisibleTo()`
(`NotePolicy`, used on view, edit, update, delete and the calendar download).

### How it is enforced

- **Routes** - `routes/admin.php`, `routes/school.php` and the `/api/admin` routes use the
  `permission` middleware. `permission` alone requires any staff role; `permission:cemetery`
  requires that area; `permission:members,gabbai` requires any of them.
- **Users** - `$user->hasPermission(Permission::Cemetery)` checks every role the user holds;
  `$user->isStaff()` checks for any staff role.
- **Views** - staff users who also have a member portal (the member role or a linked
  member profile) get an Admin View / Member View toggle in the user menu. Members and
  other portal-only roles never see it. The choice is kept in the session (`active_view`).
- **Sidebar** - in the admin view, the shared `auth.user.permissions` prop holds the
  combined areas of *all* the user's roles, and each nav item declares the area it needs.
  In the member view it is empty and only the member portal navigation shows.
- **Landing page** - in the admin view, `/dashboard` shows the admin dashboard to users
  with `members`; other staff go to the area of their highest staff role
  (`UserRole::homeRoute()`).

## Features

- **Combinable Roles**: Users can have multiple roles (e.g., a user can be both a Teacher and a Parent)
- **Type-Safe**: Uses PHP enums for type safety
- **Database Efficient**: Stores roles as JSON in a single column
- **Query Scopes**: Built-in query scopes for filtering users by roles
- **Convenience Methods**: Easy-to-use methods for checking and managing roles
- **Factory States**: Pre-built factory states for testing
- **Middleware**: Role-based access control middleware

## Basic Usage

### Creating Users with Roles

```php
use App\Enums\UserRole;
use App\Models\User;

// Create user with single role
$admin = User::factory()->create([
    'roles' => [UserRole::Admin]
]);

// Create user with multiple roles
$teacherParent = User::factory()->create([
    'roles' => [UserRole::Teacher, UserRole::Parent]
]);

// Using factory states
$admin = User::factory()->admin()->create();
$teacher = User::factory()->teacher()->create();
$multiRole = User::factory()->withRoles([UserRole::Teacher, UserRole::Parent])->create();
```

### Managing Roles

```php
$user = User::find(1);

// Add a role
$user->addRole(UserRole::Teacher);

// Remove a role
$user->removeRole(UserRole::Student);

// Set roles (replaces all existing)
$user->setRoles([UserRole::Admin, UserRole::Teacher]);
```

### Checking Roles

```php
// Check for specific role
if ($user->hasRole(UserRole::Admin)) {
    // User is admin
}

// Check for any of multiple roles
if ($user->hasAnyRole([UserRole::Teacher, UserRole::Admin])) {
    // User is either teacher or admin
}

// Check for all roles
if ($user->hasAllRoles([UserRole::Teacher, UserRole::Parent])) {
    // User has both teacher and parent roles
}

// Convenience methods
if ($user->isAdmin()) { /* ... */ }
if ($user->isTeacher()) { /* ... */ }
if ($user->isParent()) { /* ... */ }
if ($user->isStudent()) { /* ... */ }
if ($user->isMember()) { /* ... */ }
```

### Database Queries

```php
// Find all admins
$admins = User::withRole(UserRole::Admin)->get();

// Find users with any of the specified roles
$teachersAndParents = User::withAnyRole([UserRole::Teacher, UserRole::Parent])->get();

// Find users without roles
$usersWithoutRoles = User::whereNull('roles')->get();
```

### Getting Role Information

```php
// Get role labels as string
echo $user->role_labels; // "Administrator, Teacher"

// Get all available roles
$allRoles = UserRole::cases();
$roleValues = UserRole::values(); // ['admin', 'member', 'teacher', 'parent', 'student']
$roleOptions = UserRole::options(); // ['admin' => 'Administrator', ...]
```

## Middleware

The system includes two middleware classes for protecting routes:

### RoleMiddleware (Requires ANY of the specified roles)

```php
// In your routes
Route::get('/admin', [AdminController::class, 'index'])
    ->middleware(['auth', 'role:admin']);

Route::get('/teaching', [TeachingController::class, 'index'])
    ->middleware(['auth', 'role:teacher,admin']); // Teacher OR Admin
```

### RequireAllRolesMiddleware (Requires ALL specified roles)

```php
Route::get('/teacher-parent-portal', [PortalController::class, 'index'])
    ->middleware(['auth', 'require-all-roles:teacher,parent']); // Teacher AND Parent
```

Don't forget to register these middleware in your `bootstrap/app.php` or wherever you configure middleware:

```php
// Add to your middleware aliases
->withMiddleware(function (Middleware $middleware) {
    $middleware->alias([
        'role' => \App\Http\Middleware\RoleMiddleware::class,
        'require-all-roles' => \App\Http\Middleware\RequireAllRolesMiddleware::class,
    ]);
})
```

## API Controller

A `RoleController` is included with endpoints for:

- `GET /api/users/roles` - List all users with their roles
- `PUT /api/users/{user}/roles` - Update user roles
- `POST /api/users/{user}/roles/add` - Add a role to user
- `DELETE /api/users/{user}/roles/remove` - Remove a role from user
- `GET /api/users/by-role` - Get users by specific role
- `GET /api/user/admin-check` - Check current user's admin access

## Testing

The system includes comprehensive tests in `tests/Feature/UserRolesTest.php`. Run them with:

```bash
php artisan test --filter UserRolesTest
```

## Database Schema

The system adds a `roles` JSON column to the `users` table:

```php
// Migration automatically created
Schema::table('users', function (Blueprint $table) {
    $table->json('roles')->nullable()->after('email');
});
```

## Seeder

Run the included seeder to create sample users with different roles:

```bash
php artisan db:seed --class=RolesSeeder
```

## Example Use Cases

1. **School Management System**: A teacher who is also a parent can access both teaching tools and parent portals
2. **Multi-tenant Application**: Users can be admins of one organization and members of another
3. **Learning Management System**: Someone can be both a teacher and a student in different contexts
4. **Community Platform**: Users can have member access and also serve as moderators (admin)

## Migration Commands

To set up the roles system:

```bash
# Run the migration
php artisan migrate

# Seed sample data
php artisan db:seed --class=RolesSeeder

# Run tests
php artisan test --filter UserRolesTest
```

## Files Created/Modified

- `app/Enums/UserRole.php` - Role enum definition
- `app/Traits/HasRoles.php` - Role management trait
- `app/Models/User.php` - Updated to use HasRoles trait
- `app/Http/Controllers/RoleController.php` - API controller for role management
- `app/Http/Middleware/RoleMiddleware.php` - Role-based access middleware
- `app/Http/Middleware/RequireAllRolesMiddleware.php` - Middleware requiring all roles
- `database/migrations/*_add_roles_to_users_table.php` - Database migration
- `database/factories/UserFactory.php` - Updated with role factory states
- `database/seeders/RolesSeeder.php` - Sample data seeder
- `tests/Feature/UserRolesTest.php` - Comprehensive tests
- `example-roles-usage.php` - Usage examples

This system provides a flexible, type-safe, and efficient way to manage user roles in your Laravel application.
## Role Report

**System → Role Report** (`/admin/role-report`, Admin only via the `audit` area) shows:

- every staff account with its roles, whether two-factor is on, and its last sign-in;
- accounts that need attention: no two-factor, inactive (no sign-in for
  `AUDIT_INACTIVE_AFTER_DAYS`, default 90), or never signed in;
- who holds each staff role, and the full role-to-area access matrix (generated from
  `UserRole::permissions()`, so it always matches what the code enforces).

It can be printed or exported as CSV for an annual board sign-off. Exports are themselves logged.

## Audit Trail

Everything is written to the `audit_logs` table and shown at **System → Audit Log**
(`/admin/audit-log`). Invoice and deed pages also show a History panel to users with the
`audit` area.

| Category | What is recorded |
|---|---|
| Changes | Create / update / delete of invoices, invoice lines, payments, membership periods, chart of accounts, seat assignments, members, deeds, gravesites, interments, students, notes, users, yahrzeits and settings, with before/after values per field |
| Security | Sign-ins (web and API), failed sign-ins, sign-outs, lockouts, wrong two-factor codes, recovery-code use, password resets and reset links, API token creation, and any change to a user's roles, email, password, two-factor or default-admin flag |
| Access | Data exports (members, invoices, students, financial summary, yahrzeits, RSVPs, GL batch, role report) and views of notes, student records and financial reports |

Each entry stores who acted (with a name snapshot), when, the record, the IP address and
whether it came from the web, the API or a console job (shown as "System").

### Adding auditing to a model

```php
use App\Traits\Auditable;

class Pledge extends Model
{
    use Auditable;

    protected array $auditRedact = ['hardship_reason']; // logged as changed, value hidden
    protected array $auditExclude = ['last_viewed_at']; // not logged at all
    protected array $auditSecurity = [];                // changes logged as security events

    public function auditLabel(): string
    {
        return 'Pledge #'.$this->id;
    }
}
```

Register it in `AuditLog::auditableTypes()` to make it filterable and to use the History
panel (`<RecordHistory type="pledge" id={pledge.id} />`). To log access to another
sensitive route, add `->middleware('audit:viewed,Pledge')` or `audit:exported,...`.

### Safeguards

- **Sensitive values are never stored.** Note text, payment details, student allergies and
  accommodations, cause of death, setting values (gateway keys, SMTP passwords) and anything
  in a model's `$hidden` (password hashes, two-factor secrets) are logged as changed but the
  values are recorded as `[redacted]`. Failed sign-ins record the email tried, never the password.
- **Append-only.** The app has no way to edit or delete entries; the model refuses updates
  and deletes.
- **Bulk changes are covered.** Imports run as the signed-in user; scheduled jobs such as
  dues generation are recorded as "System". Note that query-builder bulk updates
  (`Model::where(...)->update()`) bypass model events and are not logged.
- **Seeding is excluded.** `DatabaseSeeder` runs inside `AuditLogger::withoutAuditing()`.

### Retention

`php artisan audit:prune` runs daily at 03:00 (`--dry-run` to preview). Defaults, set in
`config/audit.php`:

| Category | Kept for | Setting |
|---|---|---|
| Changes | 7 years | `AUDIT_RETENTION_CHANGE_DAYS` |
| Security | 7 years | `AUDIT_RETENTION_SECURITY_DAYS` |
| Access | 2 years | `AUDIT_RETENTION_ACCESS_DAYS` |

Set a value to `0` to keep that category forever.
