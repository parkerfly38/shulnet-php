<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Event extends Model
{
    use HasFactory;

    protected $table = 'event';

    protected $fillable = [
        'name',
        'tagline',
        'event_start',
        'event_end',
        'registration_required',
        'registration_starts',
        'registration_ends',
        'earlybird',
        'earlybird_starts',
        'earlybird_ends',
        'registration_closed',
        'maxrsvp',
        'members_only',
        'allow_guests',
        'max_guests',
        'description',
        'rsvp_message',
        'online',
        'online_url',
        'all_day',
        'public',
        'location',
        'calendar_id',
        'series_id',
        'original_start',
        'is_exception',
        'worship_service_id',
        'service_date',
        'zoom_meeting_id',
        'zoom_join_url',
        'zoom_start_url',
        'zoom_password',
        'zoom_registration_url',
    ];

    // event_start and event_end stay uncast: they are wall-clock times in the site time zone,
    // and the pages read them as "Y-m-d H:i:s" strings. Use startsAt() / endsAt() for Carbon.
    protected $casts = [
        'is_exception' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Service times made by the schedule remember what the office changes by hand.
        static::updating(fn (Event $event) => $event->worship_service_id ? WorshipService::eventChanged($event) : null);
        static::deleted(fn (Event $event) => $event->worship_service_id ? WorshipService::eventDeleted($event) : null);
    }

    public function calendar(): BelongsTo
    {
        return $this->belongsTo(Calendar::class);
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(EventSeries::class, 'series_id');
    }

    /** The regular service this is one date of, when the service schedule made it. */
    public function worshipService(): BelongsTo
    {
        return $this->belongsTo(WorshipService::class);
    }

    /** Events anyone may see without logging in: listed, not members-only, on a public calendar. */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('public', true)
            ->where('members_only', false)
            ->whereHas('calendar', fn ($q) => $q->publiclyVisible()->whereNull('board_id'));
    }

    /** Events a logged-in member may see: listed, on a public or members-only calendar. */
    public function scopeVisibleToMembers(Builder $query): Builder
    {
        return $query->where('public', true)
            ->whereHas('calendar', fn ($q) => $q->visibleToMembers()->whereNull('board_id'));
    }

    /** Events that overlap [$from, $to] (wall-clock times). */
    public function scopeBetween(Builder $query, Carbon $from, Carbon $to): Builder
    {
        return $query->where('event_start', '<=', $to->format('Y-m-d H:i:s'))
            ->where(fn ($q) => $q
                ->where('event_end', '>=', $from->format('Y-m-d H:i:s'))
                ->orWhere(fn ($q) => $q->whereNull('event_end')->where('event_start', '>=', $from->format('Y-m-d H:i:s'))));
    }

    public function isPubliclyVisible(): bool
    {
        $this->loadMissing('calendar');

        return (bool) $this->public && ! $this->members_only && $this->calendar?->isPubliclyVisible();
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->event_start);
    }

    public function endsAt(): ?Carbon
    {
        return $this->event_end ? Carbon::parse($this->event_end) : null;
    }

    /** People already registered (each RSVP counts at least one, plus its guests), not counting cancelled RSVPs. */
    public function registeredCount(): int
    {
        return (int) $this->rsvps()->where('status', '!=', 'cancelled')->sum(DB::raw('CASE WHEN quantity < 1 THEN 1 ELSE quantity END + guests'));
    }

    /** Places left under maxrsvp, or null when there is no limit. */
    public function spotsRemaining(): ?int
    {
        if (! $this->maxrsvp) {
            return null;
        }

        return max(0, (int) $this->maxrsvp - $this->registeredCount());
    }

    /**
     * Why registration is not possible right now, or null when it is open.
     * Shared by the member portal and the public guest form.
     */
    public function registrationClosedReason(): ?string
    {
        $now = now();

        if (! $this->registration_required) {
            return 'Registration is not available for this event.';
        }
        if ($this->startsAt()->lt($now)) {
            return 'This event has already started.';
        }
        if ($this->registration_starts && Carbon::parse($this->registration_starts)->gt($now)) {
            return 'Registration for this event has not yet opened.';
        }
        if (($this->registration_ends && Carbon::parse($this->registration_ends)->lt($now))
            || ($this->registration_closed && Carbon::parse($this->registration_closed)->lt($now))) {
            return 'Registration for this event has closed.';
        }
        if ($this->spotsRemaining() === 0) {
            return 'This event is full.';
        }

        return null;
    }

    public function ticketTypes(): HasMany
    {
        return $this->hasMany(EventTicketType::class)->orderBy('sort_order');
    }

    public function rsvps(): HasMany
    {
        return $this->hasMany(EventRSVP::class);
    }
}
