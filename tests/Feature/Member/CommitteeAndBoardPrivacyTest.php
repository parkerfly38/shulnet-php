<?php

namespace Tests\Feature\Member;

use App\Models\Board;
use App\Models\Committee;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The member portal's committee and board pages show fellow members' names, emails,
 * titles and terms. Nothing else from their records may reach the browser.
 */
class CommitteeAndBoardPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const VIEWER_PRIVATE = [
        'phone1' => '555-010-1111',
        'phone2' => '555-010-2222',
        'address_line_1' => '11 Viewer Private Lane',
        'dob' => '1961-02-03',
    ];

    private const FELLOW_PRIVATE = [
        'phone1' => '555-020-3333',
        'phone2' => '555-020-4444',
        'address_line_1' => '22 Fellow Private Road',
        'address_line_2' => 'Fellow Private Suite',
        'city' => 'Fellowprivateville',
        'zip' => '98989',
        'dob' => '1972-04-05',
    ];

    private User $user;

    private Member $viewer;

    private Member $fellow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->viewer = Member::factory()->create([
            'user_id' => $this->user->id,
            'first_name' => 'Avi',
            'last_name' => 'Viewer',
            ...self::VIEWER_PRIVATE,
        ]);
        $this->fellow = Member::factory()->create([
            'first_name' => 'Zelda',
            'last_name' => 'Fellow',
            'email' => 'zelda@example.com',
            ...self::FELLOW_PRIVATE,
        ]);
    }

    /** @return array<string, array{class-string<Committee|Board>, string}> */
    public static function groupTypes(): array
    {
        return [
            'committees' => [Committee::class, 'committees'],
            'boards' => [Board::class, 'boards'],
        ];
    }

    #[DataProvider('groupTypes')]
    public function test_show_sends_only_what_the_page_displays(string $model, string $plural): void
    {
        $singular = Str::singular($plural);
        $group = $this->createGroup($model);

        $response = $this->actingAs($this->user)->get("/member/{$plural}/{$group->id}");

        // Without etc(), assertInertia fails on any field that is not listed here.
        $response->assertOk()->assertInertia(fn ($page) => $page
            ->component("member/{$plural}/show")
            ->missing('member')
            ->has($singular, fn ($prop) => $prop
                ->where('id', $group->id)
                ->where('name', 'Ritual')
                ->where('description', 'Plans services')
                ->has('members', 2)
                ->has('members.1', fn ($member) => $member
                    ->where('id', $this->fellow->id)
                    ->where('first_name', 'Zelda')
                    ->where('last_name', 'Fellow')
                    ->where('email', 'zelda@example.com')
                    ->where('pivot', ['title' => 'Secretary', 'term_end_date' => '2020-12-31'])
                )
            )
            ->has('upcomingMeetings', 1)
            ->has('upcomingMeetings.0', fn ($meeting) => $meeting
                ->has('id')
                ->where('title', 'Planning')
                ->where('agenda', 'Holiday schedule')
                ->where('meeting_link', 'https://example.com/join')
                ->has('meeting_date')
            )
            ->has('reports', 1)
            ->has('reports.0', fn ($report) => $report
                ->has('id')
                ->where('title', 'Annual report')
                ->where('content', 'All is well')
                ->has('report_date')
            )
        );

        $this->assertNoPrivateDetails($response);
        $response->assertDontSee('host-only-start-link')->assertDontSee('host-only-password');
    }

    #[DataProvider('groupTypes')]
    public function test_index_sends_only_what_the_page_displays(string $model, string $plural): void
    {
        $group = $this->createGroup($model);

        $response = $this->actingAs($this->user)->get("/member/{$plural}");

        $response->assertOk()->assertInertia(fn ($page) => $page
            ->component("member/{$plural}/index")
            ->missing('member')
            ->has($plural, 1)
            ->has("{$plural}.0", fn ($prop) => $prop
                ->where('id', $group->id)
                ->where('name', 'Ritual')
                ->where('description', 'Plans services')
                ->where('members_count', 2)
                ->where('meetings_count', 2)
                ->where('upcoming_meetings_count', 1)
                ->where('pivot', ['title' => 'Chair', 'term_end_date' => null])
            )
        );

        $this->assertNoPrivateDetails($response);
    }

    #[DataProvider('groupTypes')]
    public function test_show_is_still_closed_to_members_outside_the_group(string $model, string $plural): void
    {
        $group = $model::create(['name' => 'Ritual']);

        $this->actingAs($this->user)->get("/member/{$plural}/{$group->id}")->assertForbidden();
    }

    /** @param class-string<Committee|Board> $model */
    private function createGroup(string $model): Committee|Board
    {
        $group = $model::create(['name' => 'Ritual', 'description' => 'Plans services']);
        $group->members()->attach($this->viewer, ['title' => 'Chair', 'term_start_date' => '2020-01-01']);
        $group->members()->attach($this->fellow, [
            'title' => 'Secretary',
            'term_start_date' => '2020-01-01',
            'term_end_date' => '2020-12-31',
        ]);
        $group->meetings()->create([
            'title' => 'Planning',
            'agenda' => 'Holiday schedule',
            'meeting_date' => now()->addWeek(),
            'meeting_link' => 'https://example.com/join',
            'zoom_start_url' => 'https://example.com/host-only-start-link',
            'zoom_password' => 'host-only-password',
        ]);
        $group->meetings()->create(['title' => 'Earlier', 'meeting_date' => now()->subWeek()]);
        $group->reports()->create([
            'title' => 'Annual report',
            'report_date' => '2026-01-15',
            'content' => 'All is well',
        ]);

        return $group;
    }

    private function assertNoPrivateDetails(TestResponse $response): void
    {
        foreach ([...array_values(self::VIEWER_PRIVATE), ...array_values(self::FELLOW_PRIVATE)] as $value) {
            $response->assertDontSee($value);
        }
    }
}
