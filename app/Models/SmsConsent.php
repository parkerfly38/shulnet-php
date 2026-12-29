<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a member said about texts, and the number it is about. Change it through App\Services\Sms\Consents. */
class SmsConsent extends Model
{
    use Auditable;

    /** Where the latest answer came from. */
    public const MEMBER = 'member';

    public const OFFICE = 'office';

    public const TEXT = 'text';

    protected $fillable = ['member_id', 'phone', 'opted_in', 'source'];

    protected $casts = ['opted_in' => 'boolean'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function auditLabel(): string
    {
        return 'Text message consent of '.trim("{$this->member?->first_name} {$this->member?->last_name}");
    }
}
