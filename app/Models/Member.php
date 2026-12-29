<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Member extends Model
{
    use Auditable;

    /** Fields not recorded in the audit log. */
    protected array $auditExclude = ['lastlogin', 'lastaction'];

    /** @use HasFactory<\Database\Factories\MemberFactory> */
    use HasFactory;

    /** The private calendar feed secret never goes to pages or the API. */
    protected $hidden = ['calendar_token'];

    protected $fillable = [
        'member_type',
        'last_renewal',
        'lastaction',
        'lastlogin',
        'email',
        'phone1',
        'phone2',
        'address_line_1',
        'address_line_2',
        'city',
        'state',
        'zip',
        'country',
        'dob',
        'first_name',
        'last_name',
        'middle_name',
        'title',
        'gender',
        'aliyah',
        'bnaimitzvahdate',
        'chazanut',
        'tribe',
        'dvartorah',
        'deceased',
        'father_hebrew_name',
        'mother_hebrew_name',
        'hebrew_name',
        'briabatorah',
        'maftir',
        'anniversary_date',
        'parent_id',
        'user_id',
        'no_invoice_reminders',
    ];

    protected $casts = [
        'dob' => 'date',
        'bnaimitzvahdate' => 'date',
        'anniversary_date' => 'date',
        'last_renewal' => 'date',
        'lastaction' => 'datetime',
        'lastlogin' => 'datetime',
        'aliyah' => 'boolean',
        'chazanut' => 'boolean',
        'dvartorah' => 'boolean',
        'deceased' => 'boolean',
        'briabatorah' => 'boolean',
        'maftir' => 'boolean',
        'no_invoice_reminders' => 'boolean',
        // What the member shows in the directory; read and written through DirectoryPolicy
        'directory_choices' => 'array',
    ];

    protected static function booted(): void
    {
        // Yahrzeits the office hasn't accepted belong to this member alone, so they go too.
        static::deleting(fn (Member $member) => $member->unofficialYahrzeits()->get()->each->delete());
    }

    /** Yahrzeits this member added that are not in the office's list. */
    public function unofficialYahrzeits(): BelongsToMany
    {
        return $this->yahrzeits()->unofficial();
    }

    /** Birthdays and anniversaries this member added. For this member's eyes only. */
    public function personalEvents(): HasMany
    {
        return $this->hasMany(PersonalEvent::class);
    }

    /**
     * Get the official yahrzeits associated with this member.
     */
    public function yahrzeits(): BelongsToMany
    {
        return $this->belongsToMany(Yahrzeit::class, 'member_yahrzeit')
            ->withPivot('relationship')
            ->withTimestamps();
    }

    /**
     * Get all membership periods for this member.
     */
    public function pledges(): HasMany
    {
        return $this->hasMany(Pledge::class);
    }

    public function gifts(): HasMany
    {
        return $this->hasMany(Gift::class);
    }

    public function membershipPeriods(): HasMany
    {
        return $this->hasMany(MembershipPeriod::class);
    }

    /**
     * Get active membership periods.
     */
    public function activeMembershipPeriods(): HasMany
    {
        return $this->hasMany(MembershipPeriod::class)
            ->where(function ($query) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', now());
            });
    }

    /**
     * Check if member has an active membership.
     */
    public function hasActiveMembership(): bool
    {
        return $this->membershipPeriods()
            ->where(function ($query) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', now());
            })
            ->exists();
    }

    /**
     * Get the parent record associated with this member.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(ParentModel::class, 'parent_id');
    }

    /**
     * Get the user associated with this member.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get all relationships where this member is the primary member.
     */
    public function relationships(): HasMany
    {
        return $this->hasMany(MemberRelationship::class, 'member_id');
    }

    /**
     * Get all relationships where this member is the related member.
     */
    public function inverseRelationships(): HasMany
    {
        return $this->hasMany(MemberRelationship::class, 'related_member_id');
    }

    /**
     * Get all related members (children, spouses, siblings, etc.).
     */
    public function relatedMembers(): BelongsToMany
    {
        return $this->belongsToMany(Member::class, 'member_relationships', 'member_id', 'related_member_id')
            ->withPivot('id', 'relationship_type')
            ->withTimestamps();
    }

    /**
     * Get all members who have a relationship to this member.
     */
    public function relatedBy(): BelongsToMany
    {
        return $this->belongsToMany(Member::class, 'member_relationships', 'related_member_id', 'member_id')
            ->withPivot('id', 'relationship_type')
            ->withTimestamps();
    }

    /**
     * Get family members (children) - convenience method for backward compatibility.
     */
    public function familyMembers()
    {
        return $this->relatedMembers()->wherePivot('relationship_type', 'child')
            ->orWherePivot('relationship_type', 'son')
            ->orWherePivot('relationship_type', 'daughter');
    }

    /**
     * Get parent member - convenience method for backward compatibility.
     */
    public function parentMember()
    {
        return $this->relatedBy()->wherePivot('relationship_type', 'parent');
    }

    /**
     * Get all email campaigns this member is subscribed to.
     */
    public function campaigns(): BelongsToMany
    {
        return $this->belongsToMany(EmailCampaign::class, 'campaign_subscriptions')
            ->withPivot('status', 'confirmation_token', 'confirmed_at', 'unsubscribed_at')
            ->withTimestamps();
    }

    /**
     * The secret in this member's private calendar feed URL, created on first use.
     */
    public function calendarFeedToken(): string
    {
        if (! $this->calendar_token) {
            $this->forceFill(['calendar_token' => \Illuminate\Support\Str::random(40)])->saveQuietly();
        }

        return $this->calendar_token;
    }

    /** A new feed URL; the old one stops working. */
    public function resetCalendarFeedToken(): string
    {
        $this->forceFill(['calendar_token' => \Illuminate\Support\Str::random(40)])->saveQuietly();

        return $this->calendar_token;
    }

    /**
     * Get all event RSVPs for this member.
     */
    public function rsvps(): HasMany
    {
        return $this->hasMany(EventRSVP::class);
    }

    public function seatAssignments(): HasMany
    {
        return $this->hasMany(SeatAssignment::class);
    }

    public function rideRequests(): HasMany
    {
        return $this->hasMany(RideRequest::class, 'requester_id');
    }

    public function claimedRideRequests(): HasMany
    {
        return $this->hasMany(RideRequest::class, 'driver_id');
    }

    /**
     * Get all email records for this member.
     */
    public function emailRecords(): HasMany
    {
        return $this->hasMany(EmailRecord::class);
    }

    /** What the member said about text messages. To decide whether to text them, ask App\Services\Sms\Consents. */
    public function smsConsent(): HasOne
    {
        return $this->hasOne(SmsConsent::class);
    }

    /**
     * Get committees this member belongs to.
     */
    public function committees(): BelongsToMany
    {
        return $this->belongsToMany(Committee::class, 'committee_member')
            ->withPivot('title', 'term_start_date', 'term_end_date')
            ->withTimestamps()
            ->orderByPivot('term_start_date', 'desc');
    }

    /**
     * Get active committee memberships (end date in future or null).
     */
    public function activeCommittees(): BelongsToMany
    {
        return $this->committees()
            ->where(function ($query) {
                $query->whereNull('committee_member.term_end_date')
                    ->orWhere('committee_member.term_end_date', '>=', now()->toDateString());
            });
    }

    /**
     * Get boards this member belongs to.
     */
    public function boards(): BelongsToMany
    {
        return $this->belongsToMany(Board::class, 'board_member')
            ->withPivot('title', 'term_start_date', 'term_end_date')
            ->withTimestamps()
            ->orderByPivot('term_start_date', 'desc');
    }

    /**
     * Get active board memberships (end date in future or null).
     */
    public function activeBoards(): BelongsToMany
    {
        return $this->boards()
            ->where(function ($query) {
                $query->whereNull('board_member.term_end_date')
                    ->orWhere('board_member.term_end_date', '>=', now()->toDateString());
            });
    }

    public function auditLabel(): string
    {
        return 'Member '.trim($this->first_name.' '.$this->last_name);
    }
}
