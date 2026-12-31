<?php

namespace App\Models\Concerns;

use App\Models\Donor;
use App\Models\Member;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pledges and gifts come from either a member or a non-member donor.
 */
trait HasGiver
{
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class);
    }

    public function getGiverNameAttribute(): string
    {
        if ($this->member) {
            return trim($this->member->first_name.' '.$this->member->last_name);
        }

        return $this->donor?->full_name ?? 'Unknown';
    }

    public function getGiverEmailAttribute(): ?string
    {
        return $this->member?->email ?: $this->donor?->email;
    }

    /** One key per person, so a member and a donor with the same id never collide: "m12" or "d4". */
    public function getGiverKeyAttribute(): string
    {
        return $this->member_id ? 'm'.$this->member_id : 'd'.$this->donor_id;
    }

    /** The name to show publicly, honoring the anonymous flag. */
    public function getPublicNameAttribute(): string
    {
        return $this->is_anonymous ? 'Anonymous' : $this->giver_name;
    }

    public function getDedicationTextAttribute(): ?string
    {
        return match ($this->dedication_type) {
            'honor' => $this->dedication_name ? 'In honor of '.$this->dedication_name : null,
            'memory' => $this->dedication_name ? 'In memory of '.$this->dedication_name : null,
            default => null,
        };
    }
}
