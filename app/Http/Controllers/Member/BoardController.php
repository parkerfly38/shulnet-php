<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Services\Calendar\CalendarVisibility;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BoardController extends Controller
{
    /**
     * Display a listing of boards the authenticated member belongs to.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $member = $user->member;

        if (!$member) {
            return redirect()->route('member.dashboard')
                ->with('error', 'You must be associated with a member account to view boards.');
        }

        $boards = $member->boards()
            ->withCount(['members', 'meetings'])
            ->get()
            ->map(function ($board) {
                // Get upcoming meetings count
                $upcomingMeetingsCount = $board->meetings()
                    ->where('meeting_date', '>=', now())
                    ->count();
                
                return [
                    ...$board->only(['id', 'name', 'description', 'members_count', 'meetings_count']),
                    'upcoming_meetings_count' => $upcomingMeetingsCount,
                    'pivot' => $board->pivot->only(['title', 'term_end_date']),
                ];
            });

        return Inertia::render('member/boards/index', [
            'boards' => $boards,
        ]);
    }

    /**
     * Display the specified board.
     */
    public function show(Request $request, Board $board, CalendarVisibility $visibility)
    {
        $user = $request->user();
        $member = $user->member;

        if (!$member) {
            return redirect()->route('member.dashboard')
                ->with('error', 'You must be associated with a member account.');
        }

        // Verify the member belongs to this board
        if (!$board->members()->where('members.id', $member->id)->exists()) {
            abort(403, 'You do not have access to this board.');
        }

        // Fellow members can see this page, so send only what it displays, never whole records.
        $members = $board->members()
            ->orderBy('first_name')
            ->get()
            ->map(fn ($fellowMember) => [
                ...$fellowMember->only(['id', 'first_name', 'last_name', 'email']),
                'pivot' => $fellowMember->pivot->only(['title', 'term_end_date']),
            ]);

        // Get upcoming meetings
        $upcomingMeetings = $board->meetings()
            ->where('meeting_date', '>=', now())
            ->orderBy('meeting_date', 'asc')
            ->get()
            ->map->only(['id', 'title', 'agenda', 'meeting_date', 'meeting_link']);

        // Get recent reports
        $reports = $board->reports()
            ->latest()
            ->limit(10)
            ->get()
            ->map->only(['id', 'title', 'report_date', 'content']);

        $calendars = $visibility->calendarsForBoardMember($board, $member)
            ->map(fn ($calendar) => [
                'id' => $calendar->id,
                'name' => $calendar->name,
                'slug' => $calendar->slug,
                'description' => $calendar->description,
                'url' => '/calendar?calendar='.$calendar->slug,
            ])
            ->values();

        return Inertia::render('member/boards/show', [
            'board' => [
                ...$board->only(['id', 'name', 'description']),
                'members' => $members,
            ],
            'upcomingMeetings' => $upcomingMeetings,
            'reports' => $reports,
            'calendars' => $calendars,
        ]);
    }
}
