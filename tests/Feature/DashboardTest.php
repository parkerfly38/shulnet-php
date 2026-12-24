<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\RideRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $this->actingAs($user = User::factory()->create());

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_admin_dashboard_includes_upcoming_ride_requests(): void
    {
        $admin = User::factory()->admin()->create();
        $requester = Member::factory()->create(['first_name' => 'Rider', 'last_name' => 'Member']);
        $driver = Member::factory()->create(['first_name' => 'Driver', 'last_name' => 'Member']);
        $rideRequest = RideRequest::create([
            'requester_id' => $requester->id,
            'driver_id' => $driver->id,
            'service_at' => now()->addDays(2),
            'pickup_location' => '123 Main Street',
            'passenger_count' => 1,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('admin/dashboard')
                ->has('upcomingRideRequests', 1)
                ->where('upcomingRideRequests.0.id', $rideRequest->id)
                ->where('upcomingRideRequests.0.requester.name', 'Rider Member')
                ->where('upcomingRideRequests.0.driver.name', 'Driver Member')
            );
    }

    public function test_admin_dashboards_count_members_joined_by_month(): void
    {
        $this->travelTo('2026-06-15 12:00:00');
        $admin = User::factory()->admin()->create();
        Member::factory()->count(2)->create(['member_type' => 'member', 'created_at' => '2026-02-10 12:00:00']);
        Member::factory()->create(['member_type' => 'member', 'created_at' => '2026-05-10 12:00:00']);
        Member::factory()->create(['member_type' => 'member', 'created_at' => '2025-05-10 12:00:00']);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page
                ->where('membersJoinedData.1', ['month' => 'Feb', 'members' => 2])
                ->where('membersJoinedData.4', ['month' => 'May', 'members' => 1])
                ->where('membersJoinedData.5', ['month' => 'Jun', 'members' => 0]));

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/dashboard')->assertOk()
            ->assertJsonPath('members_joined_data.1.members', 2)
            ->assertJsonPath('members_joined_data.4.members', 1);
    }
}
