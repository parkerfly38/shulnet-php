<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A fundraising drive (High Holy Day appeal, capital campaign, Kol Nidre pledges). Not to be confused
 * with EmailCampaign, which is a newsletter subscription list.
 */
class FundraisingCampaign extends Model
{
    use Auditable;

    public const STATUSES = ['draft', 'active', 'closed'];

    protected $fillable = [
        'name',
        'slug',
        'description',
        'goal_amount',
        'starts_on',
        'ends_on',
        'status',
        'gl_account_id',
        'compare_campaign_id',
        'is_public',
        'show_donor_wall',
        'thank_you_message',
    ];

    protected $casts = [
        'goal_amount' => 'decimal:2',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_public' => 'boolean',
        'show_donor_wall' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $campaign) {
            if (blank($campaign->slug)) {
                $campaign->slug = self::uniqueSlug($campaign->name);
            }
        });
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'campaign';
        $slug = $base;
        $n = 2;

        while (self::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    public function giftLevels(): HasMany
    {
        return $this->hasMany(GiftLevel::class, 'campaign_id')->orderBy('amount');
    }

    public function pledges(): HasMany
    {
        return $this->hasMany(Pledge::class, 'campaign_id');
    }

    public function gifts(): HasMany
    {
        return $this->hasMany(Gift::class, 'campaign_id');
    }

    public function appeals(): HasMany
    {
        return $this->hasMany(FundraisingAppeal::class, 'campaign_id');
    }

    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }

    public function compareCampaign(): BelongsTo
    {
        return $this->belongsTo(self::class, 'compare_campaign_id');
    }

    /** Open to gifts from the public page and the member portal. */
    public function isAcceptingGifts(): bool
    {
        return $this->status === 'active'
            && (! $this->starts_on || ! $this->starts_on->isFuture())
            && (! $this->ends_on || ! $this->ends_on->endOfDay()->isPast());
    }

    /**
     * The highest gift level the amount reaches, if any.
     */
    public function levelFor(float $amount): ?GiftLevel
    {
        return $this->giftLevels->filter(fn (GiftLevel $level) => $amount >= (float) $level->amount)
            ->sortByDesc(fn (GiftLevel $level) => (float) $level->amount)
            ->first();
    }

    public function auditLabel(): string
    {
        return 'Fundraising campaign '.$this->name;
    }
}
