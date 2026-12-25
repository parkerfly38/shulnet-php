<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Queries return only official yahrzeits. Ones members added themselves stay out of every list, report, reminder
 * and feed until the office accepts them; unofficial() finds those. See App\Services\PersonalDates\README.md.
 */
class Yahrzeit extends Model
{
    public const OFFICIAL = 'official';

    public const PENDING = 'pending';

    public const DECLINED = 'declined';

    /** Name of the global scope that hides unofficial yahrzeits. */
    public const OFFICIAL_ONLY = 'official_only';

    use Auditable;

    use HasFactory;

    protected $table = 'yahrzeit';

    protected $fillable = [
        'name',
        'hebrew_name',
        'date_of_death',
        'hebrew_day_of_death',
        'hebrew_month_of_death',
        'hebrew_year_of_death',
        'observance_type',
        'notes',
    ];

    /** review_status is not fillable: only App\Services\PersonalDates changes it. */
    protected $attributes = ['review_status' => self::OFFICIAL];

    protected $casts = [
        'date_of_death' => 'date',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(self::OFFICIAL_ONLY, fn (Builder $query) => $query->where($query->qualifyColumn('review_status'), self::OFFICIAL));
    }

    /** Added by a member, and waiting for the office or declined by it. */
    public function scopeUnofficial(Builder $query): void
    {
        $query->withoutGlobalScope(self::OFFICIAL_ONLY)->where($query->qualifyColumn('review_status'), '!=', self::OFFICIAL);
    }

    /**
     * Get the members associated with this yahrzeit.
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Member::class, 'member_yahrzeit')
            ->withPivot('relationship')
            ->withTimestamps();
    }

    public function auditLabel(): string
    {
        return 'Yahrzeit for '.$this->name;
    }
}
