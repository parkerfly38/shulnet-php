<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Smoke tests: every spreadsheet export downloads without error.
 */
class ExportsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['roles' => [UserRole::Admin]]);
    }

    public function test_report_exports_download(): void
    {
        $this->actingAs($this->admin());

        foreach (['members', 'invoices', 'students', 'financial-summary', 'yahrzeit'] as $export) {
            $this->post("/admin/reports/export/{$export}", ['start_date' => '2026-01-01', 'end_date' => '2026-12-31'])
                ->assertSuccessful()
                ->assertDownload();
        }
    }

    public function test_other_exports_download(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin/gl-batch/export?start_date=2026-01-01&end_date=2026-12-31')->assertSuccessful()->assertDownload();

        $event = Event::factory()->create();
        $this->get("/admin/events/{$event->id}/export-rsvps")->assertSuccessful()->assertDownload();
    }
}
