<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Calendar extends Model
{
    use HasFactory;

    protected $table = 'calendars';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'members_only',
        'public',
    ];

    protected $casts = [
        'members_only' => 'boolean',
        'public' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Every calendar gets a unique slug for its public page and feed address.
        static::saving(function (Calendar $calendar) {
            if (blank($calendar->slug)) {
                $calendar->slug = static::uniqueSlug($calendar->name, $calendar->id);
            } else {
                $calendar->slug = Str::lower($calendar->slug);
            }
        });
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'calendar';
        $slug = $base;

        for ($i = 2; static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** Calendars anyone may see without logging in. Members-only wins over public. */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('public', true)->where('members_only', false);
    }

    /** Calendars a logged-in member may see: public ones and members-only ones. */
    public function scopeVisibleToMembers(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('public', true)->orWhere('members_only', true));
    }

    public function isPubliclyVisible(): bool
    {
        return $this->public && ! $this->members_only;
    }
}
