<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One campaign email to one member, and what became of it. */
class EmailDelivery extends Model
{
    /** Claimed by a run. Left like this only if the run died, so it may or may not have gone out. */
    public const SENDING = 'sending';

    /** The mail provider has it. */
    public const SENT = 'sent';

    public const DELIVERED = 'delivered';

    /** The address doesn't work. It is also in email_bounces. */
    public const BOUNCED = 'bounced';

    /** Not sent, or refused for a reason other than a bad address. */
    public const FAILED = 'failed';

    /** Not sent, because the address bounced before. */
    public const SKIPPED = 'skipped';

    public const STATUSES = [self::SENDING, self::SENT, self::DELIVERED, self::BOUNCED, self::FAILED, self::SKIPPED];

    protected $fillable = ['campaign_email_id', 'member_id', 'email', 'token', 'status', 'error', 'sent_at', 'opened_at', 'clicked_at', 'complained_at'];

    protected $hidden = ['token'];

    protected $casts = [
        'sent_at' => 'datetime',
        'opened_at' => 'datetime',
        'clicked_at' => 'datetime',
        'complained_at' => 'datetime',
    ];

    public function campaignEmail(): BelongsTo
    {
        return $this->belongsTo(CampaignEmail::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
