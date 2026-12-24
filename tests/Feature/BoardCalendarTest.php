<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Calendar;
use App\Models\Event;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BoardCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow('2026-12-24 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_staff_can_assign_a_calendar_to_a_board(): void
    {
        $admin = User::factory()->admin()->create();
        $board = Board::create(['name' => 'Board of Directors']);

        $this->actingAs($admin)->post('/admin/calendars', [
            'name' => 'Board Planning',
            'board_id' => $board->id,
            'public' => false,
            'members_only' => false,
        ])->assertRedirect('/admin/calendars')->assertSessionHasNoErrors();

        $calendar = Calendar::where('name', 'Board Planning')->firstOrFail();
        $this->assertSame($board->id, $calendar->board_id);
        $this->assertFalse($calendar->public);
        $this->assertFalse($calendar->members_only);

        $this->actingAs($admin)->get("/admin/calendars/{$calendar->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('calendar.board_id', $board->id)
                ->where('calendar.board.name', 'Board of Directors'));
    }

    public function test_board_assignment_cannot_be_combined_with_public_or_members_only(): void
    {
        $admin = User::factory()->admin()->create();
        $board = Board::create(['name' => 'Board of Directors']);

        $this->actingAs($admin)->post('/admin/calendars', [
            'name' => 'Board Planning',
            'board_id' => $board->id,
            'public' => true,
            'members_only' => false,
        ])->assertSessionHasErrors('board_id');

        $this->assertSame(0, Calendar::count());
    }

    public function test_current_board_member_sees_the_board_calendar_and_its_events(): void
    {
        [$board, $calendar, $event] = $this->boardCalendarWithEvent();
        $user = $this->memberUser();
        $this->addToBoard($board, $user->member);

        $this->actingAs($user)
            ->get('/calendar?month=2026-12')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('calendars', 1)
                ->where('calendars.0.slug', $calendar->slug)
                ->has('monthEvents', 1)
                ->where('monthEvents.0.name', $event->name));

        $this->actingAs($user)
            ->get('/calendar?calendar='.$calendar->slug)
            ->assertOk();
    }

    public function test_visitors_cannot_see_board_calendar_events_or_public_feeds(): void
    {
        [, $calendar, $event] = $this->boardCalendarWithEvent();

        $this->get('/calendar?month=2026-12')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('calendars', 0)->has('monthEvents', 0));

        $this->get('/calendar?calendar='.$calendar->slug)->assertNotFound();
        $this->get("/calendar/events/{$event->id}")->assertNotFound();
        $this->get('/calendar/feeds/'.$calendar->slug.'.ics')->assertNotFound();
        $this->post("/calendar/events/{$event->id}/register", [
            'first_name' => 'A',
            'last_name' => 'B',
            'email' => 'a@example.org',
            'quantity' => 1,
        ])->assertNotFound();
    }

    public function test_member_whose_board_term_ended_cannot_see_the_board_calendar(): void
    {
        [$board, $calendar] = $this->boardCalendarWithEvent();
        $user = $this->memberUser();
        $this->addToBoard($board, $user->member, '2026-12-23');

        $this->actingAs($user)
            ->get('/calendar?month=2026-12')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('calendars', 0)->has('monthEvents', 0));

        $this->actingAs($user)->get('/calendar?calendar='.$calendar->slug)->assertNotFound();
    }

    public function test_public_and_members_only_calendars_keep_their_audiences(): void
    {
        $public = Calendar::create(['name' => 'Community', 'public' => true, 'members_only' => false]);
        $members = Calendar::create(['name' => 'Members', 'public' => false, 'members_only' => true]);
        Event::create([
            'calendar_id' => $public->id,
            'name' => 'Purim Carnival',
            'event_start' => '2026-12-28 18:00:00',
            'event_end' => '2026-12-28 20:00:00',
            'public' => true,
            'members_only' => false,
            'online' => false,
            'all_day' => false,
        ]);
        Event::create([
            'calendar_id' => $members->id,
            'name' => 'Member shiur',
            'event_start' => '2026-12-29 19:00:00',
            'event_end' => '2026-12-29 20:00:00',
            'public' => true,
            'members_only' => false,
            'online' => false,
            'all_day' => false,
        ]);

        $this->get('/calendar?month=2026-12')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('calendars', 1)
                ->where('calendars.0.slug', 'community')
                ->has('monthEvents', 1)
                ->where('monthEvents.0.name', 'Purim Carnival'));

        $this->actingAs($this->memberUser())
            ->get('/calendar?month=2026-12')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('calendars', 2)->has('monthEvents', 2));
    }

    public function test_deleting_the_board_makes_the_calendar_administrators_only(): void
    {
        [$board, $calendar] = $this->boardCalendarWithEvent();
        $admin = User::factory()->admin()->create();

        $board->delete();

        $calendar->refresh();
        $this->assertNull($calendar->board_id);
        $this->assertFalse($calendar->public);
        $this->assertFalse($calendar->members_only);

        $this->actingAs($admin)->get("/admin/calendars/{$calendar->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('calendar.board_id', null)
                ->where('audience', 'Administrators only'));
    }

    public function test_board_member_can_open_the_calendar_from_the_member_board_page(): void
    {
        [$board, $calendar] = $this->boardCalendarWithEvent();
        $user = $this->memberUser();
        $this->addToBoard($board, $user->member);

        $this->actingAs($user)
            ->get("/member/boards/{$board->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('calendars', 1)
                ->where('calendars.0.slug', $calendar->slug)
                ->where('calendars.0.url', '/calendar?calendar='.$calendar->slug));
    }

    public function test_member_feed_includes_board_events_only_for_a_current_board_member(): void
    {
        [$board, , $event] = $this->boardCalendarWithEvent();
        $boardUser = $this->memberUser();
        $this->addToBoard($board, $boardUser->member);
        $otherUser = $this->memberUser();

        $boardIcs = $this->get('/calendar/feeds/member/'.$boardUser->member->calendarFeedToken().'.ics')
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString($event->name, $boardIcs);

        $otherIcs = $this->get('/calendar/feeds/member/'.$otherUser->member->calendarFeedToken().'.ics')
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString($event->name, $otherIcs);
    }

    public function test_board_member_without_events_permission_cannot_edit_calendars(): void
    {
        [$board, $calendar] = $this->boardCalendarWithEvent();
        $user = $this->memberUser();
        $this->addToBoard($board, $user->member);

        $this->actingAs($user)->get('/admin/calendars')->assertForbidden();
        $this->actingAs($user)->get("/admin/calendars/{$calendar->id}/edit")->assertForbidden();
        $this->actingAs($user)->put("/admin/calendars/{$calendar->id}", [
            'name' => 'Hijacked',
            'public' => false,
            'members_only' => false,
        ])->assertForbidden();
    }

    public function test_create_form_accepts_a_board_audience_and_docs_name_real_audiences(): void
    {
        $admin = User::factory()->admin()->create();
        $board = Board::create(['name' => 'Board of Directors']);

        $this->actingAs($admin)->get('/admin/calendars/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('calendars/create')
                ->has('boards', 1)
                ->where('boards.0.name', 'Board of Directors'));

        $this->actingAs($admin)->post('/admin/calendars', [
            'name' => 'Board Planning',
            'board_id' => $board->id,
            'public' => false,
            'members_only' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $docs = file_get_contents(public_path('user-docs/calendars.html'));
        $this->assertIsString($docs);
        $this->assertStringNotContainsString('specific users', $docs);
        $this->assertStringContainsString('Administrators only', $docs);
        $this->assertStringContainsString('Board', $docs);
    }

    public function test_changing_a_calendar_audience_is_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $board = Board::create(['name' => 'Board of Directors']);
        $calendar = Calendar::create([
            'name' => 'Board Planning',
            'public' => false,
            'members_only' => false,
        ]);

        $this->actingAs($admin)->put("/admin/calendars/{$calendar->id}", [
            'name' => 'Board Planning',
            'board_id' => $board->id,
            'public' => false,
            'members_only' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue(
            \App\Models\AuditLog::where('auditable_type', $calendar->getMorphClass())
                ->where('auditable_id', $calendar->id)
                ->where('event', 'updated')
                ->exists()
        );
    }

    public function test_a_person_on_two_boards_sees_both_board_calendars(): void
    {
        [$firstBoard, $firstCalendar] = $this->boardCalendarWithEvent();
        $secondBoard = Board::create(['name' => 'Ritual Committee Board']);
        $secondCalendar = Calendar::create([
            'name' => 'Ritual Planning',
            'board_id' => $secondBoard->id,
            'public' => false,
            'members_only' => false,
        ]);
        $user = $this->memberUser();
        $this->addToBoard($firstBoard, $user->member);
        $this->addToBoard($secondBoard, $user->member);

        $this->actingAs($user)
            ->get('/calendar?month=2026-12')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('calendars', 2)
                ->where('calendars.0.slug', $firstCalendar->slug)
                ->where('calendars.1.slug', $secondCalendar->slug));
    }

    public function test_a_board_with_no_current_members_can_still_be_assigned(): void
    {
        $admin = User::factory()->admin()->create();
        $board = Board::create(['name' => 'Empty Board']);

        $this->actingAs($admin)->post('/admin/calendars', [
            'name' => 'Empty Board Planning',
            'board_id' => $board->id,
            'public' => false,
            'members_only' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $calendar = Calendar::where('name', 'Empty Board Planning')->firstOrFail();
        $this->assertSame($board->id, $calendar->board_id);

        $this->actingAs($this->memberUser())
            ->get('/calendar?calendar='.$calendar->slug)
            ->assertNotFound();
    }

    public function test_member_who_is_not_on_the_board_cannot_see_the_board_calendar(): void
    {
        [, $calendar, $event] = $this->boardCalendarWithEvent();
        $user = $this->memberUser();

        $this->actingAs($user)
            ->get('/calendar?month=2026-12')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('calendars', 0)
                ->has('monthEvents', 0));

        $this->actingAs($user)->get('/calendar?calendar='.$calendar->slug)->assertNotFound();
        $this->actingAs($user)->get("/calendar/events/{$event->id}")->assertNotFound();
    }

    public function test_member_dashboard_hides_events_the_member_cannot_see(): void
    {
        [$board, , $boardEvent] = $this->boardCalendarWithEvent();
        $staffCalendar = Calendar::create([
            'name' => 'Staff Only',
            'public' => false,
            'members_only' => false,
        ]);
        Event::create([
            'calendar_id' => $staffCalendar->id,
            'name' => 'Staff only meeting',
            'event_start' => '2026-12-29 19:00:00',
            'event_end' => '2026-12-29 20:00:00',
            'public' => true,
            'members_only' => false,
            'online' => false,
            'all_day' => false,
        ]);
        $publicCalendar = Calendar::create([
            'name' => 'Community',
            'public' => true,
            'members_only' => false,
        ]);
        Event::create([
            'calendar_id' => $publicCalendar->id,
            'name' => 'Public notice',
            'event_start' => '2026-12-30 18:00:00',
            'event_end' => '2026-12-30 19:00:00',
            'public' => true,
            'members_only' => false,
            'online' => false,
            'all_day' => false,
        ]);

        $boardUser = $this->memberUser();
        $this->addToBoard($board, $boardUser->member);
        $otherUser = $this->memberUser();

        $this->actingAs($boardUser)
            ->get('/member/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('events', 2)
                ->where('events.0.title', $boardEvent->name)
                ->where('events.1.title', 'Public notice'));

        $this->actingAs($otherUser)
            ->get('/member/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('events', 1)
                ->where('events.0.title', 'Public notice'));

        $this->actingAs($otherUser)
            ->getJson('/api/member/dashboard')
            ->assertOk()
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.title', 'Public notice');
    }

    public function test_ended_board_term_hides_the_event_on_the_member_dashboard(): void
    {
        [$board] = $this->boardCalendarWithEvent();
        $user = $this->memberUser();
        $this->addToBoard($board, $user->member, '2026-12-23');

        $this->actingAs($user)
            ->get('/member/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('events', 0));
    }

    public function test_member_cannot_register_for_a_board_event_they_cannot_see(): void
    {
        [, , $event] = $this->boardCalendarWithEvent();
        $event->update(['registration_required' => true]);
        $user = $this->memberUser();

        $this->actingAs($user)
            ->post("/member/events/{$event->id}/register", [
                'quantity' => 1,
            ])
            ->assertNotFound();
    }

    /** @return array{0: Board, 1: Calendar, 2: Event} */
    private function boardCalendarWithEvent(): array
    {
        $board = Board::create(['name' => 'Board of Directors']);
        $calendar = Calendar::create([
            'name' => 'Board Planning',
            'board_id' => $board->id,
            'public' => false,
            'members_only' => false,
        ]);
        $event = Event::create([
            'calendar_id' => $calendar->id,
            'name' => 'Budget review',
            'event_start' => '2026-12-28 19:00:00',
            'event_end' => '2026-12-28 21:00:00',
            'public' => true,
            'members_only' => false,
            'online' => false,
            'all_day' => false,
        ]);

        return [$board, $calendar, $event];
    }

    private function memberUser(): User
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        return $user->refresh();
    }

    private function addToBoard(Board $board, Member $member, ?string $termEnd = null): void
    {
        $board->members()->attach($member->id, [
            'title' => 'Trustee',
            'term_start_date' => '2026-01-01',
            'term_end_date' => $termEnd,
        ]);
    }
}
