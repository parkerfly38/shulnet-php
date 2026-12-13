<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Someone who gives but is not a member: a contact record, not a membership. */
class Donor extends Model
{
    use Auditable;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'address_line_1',
        'address_line_2',
        'city',
        'state',
        'zip',
        'country',
        'notes',
    ];

    public function gifts(): HasMany
    {
        return $this->hasMany(Gift::class);
    }

    public function pledges(): HasMany
    {
        return $this->hasMany(Pledge::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Reuse the donor with this email, so repeat givers keep one record.
     */
    public static function findOrCreateFrom(array $data): self
    {
        $email = isset($data['email']) ? mb_strtolower(trim($data['email'])) : null;

        $donor = $email ? self::whereRaw('LOWER(email) = ?', [$email])->first() : null;

        if ($donor) {
            $donor->fill(array_filter($data, fn ($v) => filled($v)))->save();

            return $donor;
        }

        return self::create($data);
    }

    public function auditLabel(): string
    {
        return 'Donor '.$this->full_name;
    }
}
