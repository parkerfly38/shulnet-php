<?php

namespace App\Services\Sms;

use App\Models\Committee;
use App\Models\Event;
use App\Models\EventRSVP;
use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;

/** The people a text is meant for. Which of them agreed to texts is up to Consents. */
final readonly class Audience
{
    public const MEMBERS = 'members';

    public const COMMITTEE = 'committee';

    public const EVENT = 'event';

    public const CHOSEN = 'chosen';

    public const KINDS = [self::MEMBERS, self::COMMITTEE, self::EVENT, self::CHOSEN];

    private const NOT_COMING = 'cancelled';

    /** @param  list<int>  $memberIds  for chosen members */
    public function __construct(public string $kind, public ?int $id = null, public array $memberIds = []) {}

    /** @return Builder<Member> */
    public function members(): Builder
    {
        $living = Member::query()->where(fn (Builder $q) => $q->where('deceased', false)->orWhereNull('deceased'));

        return match ($this->kind) {
            self::MEMBERS => $living->where('member_type', 'member'),
            self::COMMITTEE => $living->whereHas('activeCommittees', fn (Builder $q) => $q->where('committees.id', $this->id)),
            self::EVENT => $living->whereHas('rsvps', fn (Builder $q) => $q->where('event_id', $this->id)->where('status', '!=', self::NOT_COMING)),
            self::CHOSEN => $living->whereIn('id', $this->memberIds),
        };
    }

    /** Event registrations with no member record. They have no way to agree to texts, so they get none. */
    public function guests(): int
    {
        return $this->kind === self::EVENT
            ? EventRSVP::where('event_id', $this->id)->whereNull('member_id')->where('status', '!=', self::NOT_COMING)->count()
            : 0;
    }

    /** The committee or event, for the log. */
    public function name(): ?string
    {
        return match ($this->kind) {
            self::COMMITTEE => Committee::whereKey($this->id)->value('name'),
            self::EVENT => Event::whereKey($this->id)->value('name'),
            default => null,
        };
    }
}
