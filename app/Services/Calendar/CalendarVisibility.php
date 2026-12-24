<?php

namespace App\Services\Calendar;

use App\Models\Board;
use App\Models\Calendar;
use App\Models\Event;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One audience per calendar, from Calendar.board_id, Calendar.members_only and Calendar.public.
 *
 * board_id set → that board
 * else members_only → members only
 * else public → public
 * else → administrators only
 *
 * A board term is current when Board membership.term_end_date is null or on/after today.
 */
class CalendarVisibility
{
    public const AUDIENCE_PUBLIC = 'public';

    public const AUDIENCE_MEMBERS = 'members_only';

    public const AUDIENCE_BOARD = 'board';

    public const AUDIENCE_ADMINISTRATORS = 'administrators';

    public function audience(Calendar $calendar): string
    {
        if ($calendar->board_id) {
            return self::AUDIENCE_BOARD;
        }

        if ($calendar->members_only) {
            return self::AUDIENCE_MEMBERS;
        }

        if ($calendar->public) {
            return self::AUDIENCE_PUBLIC;
        }

        return self::AUDIENCE_ADMINISTRATORS;
    }

    public function audienceLabel(Calendar $calendar): string
    {
        return match ($this->audience($calendar)) {
            self::AUDIENCE_PUBLIC => 'Public',
            self::AUDIENCE_MEMBERS => 'Members only',
            self::AUDIENCE_BOARD => 'Board: '.($calendar->board?->name ?? ''),
            default => 'Administrators only',
        };
    }

    /** @return list<int> */
    public function currentBoardIds(?Member $member): array
    {
        if (! $member) {
            return [];
        }

        return $member->activeBoards()
            ->pluck('boards.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function hasCurrentTerm(?Member $member, int $boardId): bool
    {
        return in_array($boardId, $this->currentBoardIds($member), true);
    }

    public function calendarsVisibleTo(?User $user): Builder
    {
        $member = $user?->member;

        if (! $member) {
            return Calendar::query()->publiclyVisible();
        }

        $boardIds = $this->currentBoardIds($member);

        return Calendar::query()->where(function (Builder $query) use ($boardIds) {
            $query->where(fn (Builder $inner) => $inner->visibleToMembers());

            if ($boardIds !== []) {
                $query->orWhereIn('board_id', $boardIds);
            }
        });
    }

    public function eventsVisibleTo(?User $user): Builder
    {
        $member = $user?->member;

        if (! $member) {
            return Event::query()->publiclyVisible();
        }

        $boardIds = $this->currentBoardIds($member);

        return Event::query()->where('public', true)->where(function (Builder $query) use ($boardIds) {
            $query->whereHas('calendar', fn (Builder $calendar) => $calendar->visibleToMembers());

            if ($boardIds !== []) {
                $query->orWhereHas('calendar', fn (Builder $calendar) => $calendar->whereIn('board_id', $boardIds));
            }
        });
    }

    /** Listed events on board calendars this member may see. */
    public function boardEventsFor(Member $member): Builder
    {
        $boardIds = $this->currentBoardIds($member);

        return Event::query()
            ->where('public', true)
            ->whereHas('calendar', fn (Builder $calendar) => $calendar->whereIn('board_id', $boardIds !== [] ? $boardIds : [0]));
    }

    /** @return Collection<int, Calendar> */
    public function calendarsForBoardMember(Board $board, ?Member $member): Collection
    {
        if (! $this->hasCurrentTerm($member, $board->id)) {
            return collect();
        }

        return $board->calendars()->orderBy('name')->get(['id', 'name', 'slug', 'description']);
    }
}
