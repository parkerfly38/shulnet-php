<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Committee;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CommitteeController extends Controller
{
    /**
     * Display a listing of committees the authenticated member belongs to.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $member = $user->member;

        if (!$member) {
            return redirect()->route('member.dashboard')
                ->with('error', 'You must be associated with a member account to view committees.');
        }

        $committees = $member->committees()
            ->withCount(['members', 'meetings'])
            ->get()
            ->map(function ($committee) {
                // Get upcoming meetings count
                $upcomingMeetingsCount = $committee->meetings()
                    ->where('meeting_date', '>=', now())
                    ->count();
                
                return [
                    ...$committee->only(['id', 'name', 'description', 'members_count', 'meetings_count']),
                    'upcoming_meetings_count' => $upcomingMeetingsCount,
                    'pivot' => $committee->pivot->only(['title', 'term_end_date']),
                ];
            });

        return Inertia::render('member/committees/index', [
            'committees' => $committees,
        ]);
    }

    /**
     * Display the specified committee.
     */
    public function show(Request $request, Committee $committee)
    {
        $user = $request->user();
        $member = $user->member;

        if (!$member) {
            return redirect()->route('member.dashboard')
                ->with('error', 'You must be associated with a member account.');
        }

        // Verify the member belongs to this committee
        if (!$committee->members()->where('members.id', $member->id)->exists()) {
            abort(403, 'You do not have access to this committee.');
        }

        // Fellow members can see this page, so send only what it displays, never whole records.
        $members = $committee->members()
            ->orderBy('first_name')
            ->get()
            ->map(fn ($fellowMember) => [
                ...$fellowMember->only(['id', 'first_name', 'last_name', 'email']),
                'pivot' => $fellowMember->pivot->only(['title', 'term_end_date']),
            ]);

        // Get upcoming meetings
        $upcomingMeetings = $committee->meetings()
            ->where('meeting_date', '>=', now())
            ->orderBy('meeting_date', 'asc')
            ->get()
            ->map->only(['id', 'title', 'agenda', 'meeting_date', 'meeting_link']);

        // Get recent reports
        $reports = $committee->reports()
            ->latest()
            ->limit(10)
            ->get()
            ->map->only(['id', 'title', 'report_date', 'content']);

        return Inertia::render('member/committees/show', [
            'committee' => [
                ...$committee->only(['id', 'name', 'description']),
                'members' => $members,
            ],
            'upcomingMeetings' => $upcomingMeetings,
            'reports' => $reports,
        ]);
    }
}
