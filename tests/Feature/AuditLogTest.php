<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Deed;
use App\Models\Invoice;
use App\Models\Note;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function note(array $attributes = []): Note
    {
        return Note::create($attributes + [
            'item_scope' => 'Member',
            'name' => 'Pastoral visit',
            'note_text' => 'Visit scheduled',
            'visibility' => 'Admin',
            'priority' => 'Medium',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['roles' => [UserRole::Admin]]);
    }

    private function logsFor($model)
    {
        return AuditLog::where('auditable_type', $model->getMorphClass())->where('auditable_id', $model->getKey())->orderBy('id')->get();
    }

    public function test_changes_record_who_and_before_after_values(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $invoice = Invoice::factory()->create(['total' => 3600]);
        $invoice->update(['total' => 1800]);
        $invoice->delete();

        $logs = $this->logsFor($invoice);
        $this->assertSame(['created', 'updated', 'deleted'], $logs->pluck('event')->all());

        $updated = $logs[1];
        $this->assertSame(AuditLog::CATEGORY_CHANGE, $updated->category);
        $this->assertSame($admin->id, $updated->user_id);
        $this->assertSame($admin->name, $updated->user_name);
        $this->assertEquals(3600, $updated->changes['total']['old']);
        $this->assertEquals(1800, $updated->changes['total']['new']);
        $this->assertArrayNotHasKey('updated_at', $updated->changes);
        $this->assertStringStartsWith('Invoice ', $updated->description);
    }

    public function test_saving_without_real_changes_writes_nothing(): void
    {
        $invoice = Invoice::factory()->create();
        $before = AuditLog::count();

        $invoice->touch();
        $invoice->update(['total' => $invoice->total]);

        $this->assertSame($before, AuditLog::count());
    }

    public function test_changes_without_a_signed_in_user_are_attributed_to_system(): void
    {
        $deed = Deed::factory()->create();

        $log = $this->logsFor($deed)->first();
        $this->assertNull($log->user_id);
        $this->assertSame('System', $log->user_name);
    }

    public function test_sensitive_fields_are_logged_without_values(): void
    {
        $this->actingAs($this->admin());
        $note = $this->note(['note_text' => 'Hospitalised, family asked for privacy']);
        $note->update(['note_text' => 'Recovering at home']);

        foreach ($this->logsFor($note) as $log) {
            $this->assertStringNotContainsString('Hospitalised', json_encode($log->changes));
            $this->assertStringNotContainsString('Recovering', json_encode($log->changes));
        }

        $updated = $this->logsFor($note)->firstWhere('event', 'updated');
        $this->assertEquals(['old' => '[redacted]', 'new' => '[redacted]'], $updated->changes['note_text']);
    }

    public function test_role_and_password_changes_are_security_events(): void
    {
        $this->actingAs($this->admin());
        $user = User::factory()->create(['roles' => [UserRole::Member]]);

        $user->setRoles([UserRole::Member, UserRole::Gabbai]);
        $roleLog = $this->logsFor($user)->last();
        $this->assertSame(AuditLog::CATEGORY_SECURITY, $roleLog->category);
        $this->assertSame('["member"]', $roleLog->changes['roles']['old']);
        $this->assertSame('["member","gabbai"]', $roleLog->changes['roles']['new']);

        $user->update(['password' => 'a-new-password']);
        $passwordLog = $this->logsFor($user)->last();
        $this->assertSame(AuditLog::CATEGORY_SECURITY, $passwordLog->category);
        $this->assertSame('[redacted]', $passwordLog->changes['password']['new']);
        $this->assertStringNotContainsString('$2y$', json_encode($passwordLog->changes));
    }

    public function test_entries_cannot_be_edited_or_deleted(): void
    {
        $log = app(AuditLogger::class)->security('login', null, 'Signed in');

        try {
            $log->update(['description' => 'tampered']);
            $this->fail('Audit entries should not be editable.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_auditing_can_be_paused_for_seeding(): void
    {
        $before = AuditLog::count();

        AuditLogger::withoutAuditing(fn () => Invoice::factory()->create());

        $this->assertSame($before, AuditLog::count());
    }

    public function test_sign_in_and_failed_sign_in_are_recorded(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);
        $failed = AuditLog::where('event', 'login_failed')->latest('id')->first();
        $this->assertSame($user->email, $failed->metadata['email']);
        // The attempt targets the account but is not attributed to its owner
        $this->assertSame($user->id, $failed->auditable_id);
        $this->assertNull($failed->user_id);
        $this->assertSame('Unknown', $failed->user_name);
        $this->assertStringNotContainsString('wrong-password', json_encode($failed->toArray()));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $login = AuditLog::where('event', 'login')->latest('id')->first();
        $this->assertSame($user->id, $login->user_id);
        $this->assertSame(AuditLog::CATEGORY_SECURITY, $login->category);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_exports_are_recorded_as_access(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/role-report/export')->assertOk();

        $log = AuditLog::where('event', 'exported')->latest('id')->first();
        $this->assertSame(AuditLog::CATEGORY_ACCESS, $log->category);
        $this->assertSame('Role report export', $log->description);
        $this->assertSame($admin->id, $log->user_id);
    }

    public function test_viewing_a_note_is_recorded(): void
    {
        $admin = $this->admin();
        $note = $this->note();

        $this->actingAs($admin)->get("/admin/notes/{$note->id}")->assertOk();

        $log = AuditLog::where('event', 'viewed')->latest('id')->first();
        $this->assertSame('Note', $log->description);
        $this->assertSame($note->id, $log->auditable_id);
    }

    public function test_only_admins_can_see_the_audit_log_and_role_report(): void
    {
        $synagogueAdmin = User::factory()->create(['roles' => [UserRole::SynagogueAdmin]]);

        foreach (['/admin/audit-log', '/admin/role-report', '/admin/role-report/export'] as $uri) {
            $this->actingAs($synagogueAdmin)->get($uri)->assertForbidden();
        }

        $this->actingAs($this->admin())
            ->get('/admin/audit-log?category=security')
            ->assertInertia(fn ($page) => $page->component('admin/audit-log/index')->has('logs.data'));
    }

    public function test_record_history_endpoint_returns_entries_for_one_record(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $invoice = Invoice::factory()->create();
        $invoice->update(['notes' => 'Payment plan agreed']);
        Invoice::factory()->create();

        $this->getJson("/admin/audit-log/record?type=invoice&id={$invoice->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.event', 'updated')
            ->assertJsonPath('data.0.user_name', $admin->name);
    }

    public function test_role_report_lists_staff_and_flags_accounts(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['last_login_at' => now(), 'two_factor_confirmed_at' => now()])->saveQuietly();
        $gabbai = User::factory()->withoutTwoFactor()->create(['roles' => [UserRole::Gabbai, UserRole::Member], 'name' => 'Gabbai Person']);
        User::factory()->create(['roles' => [UserRole::Member]]);

        $this->actingAs($admin)
            ->get('/admin/role-report')
            ->assertInertia(fn ($page) => $page
                ->component('admin/role-report')
                ->where('summary.staff', 2)
                ->where('summary.admins', 1)
                ->where('summary.without_two_factor', 1)
                ->where('summary.inactive', 1)
                ->where('users', fn ($users) => collect($users)->firstWhere('id', $gabbai->id)['flags'] === ['No two-factor', 'Never signed in'])
                ->where('roles', fn ($roles) => collect($roles)->firstWhere('value', 'gabbai')['holders'][0]['name'] === 'Gabbai Person'));
    }

    public function test_prune_removes_entries_past_their_retention(): void
    {
        config(['audit.retention_days.access' => 30, 'audit.retention_days.change' => 365]);
        $logger = app(AuditLogger::class);

        $oldAccess = $logger->access('exported', 'Old export');
        $newAccess = $logger->access('exported', 'New export');
        $oldChange = $logger->security('login', null, 'Old sign-in');
        AuditLog::whereKey([$oldAccess->id, $oldChange->id])->toBase()->update(['created_at' => now()->subDays(60)]);

        $this->artisan('audit:prune')->assertSuccessful();

        $this->assertDatabaseMissing('audit_logs', ['id' => $oldAccess->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $newAccess->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $oldChange->id]);
    }
}
