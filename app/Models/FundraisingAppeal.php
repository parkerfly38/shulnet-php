<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A solicitation email sent to a chosen audience for a campaign. */
class FundraisingAppeal extends Model
{
    use Auditable;

    public const AUDIENCES = ['all_members', 'not_given', 'lapsed', 'open_pledges'];

    protected $fillable = ['campaign_id', 'subject', 'body', 'audience', 'sent_count', 'sent_at', 'sent_by'];

    protected $casts = [
        'sent_at' => 'datetime',
        'sent_count' => 'integer',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(FundraisingCampaign::class, 'campaign_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function auditLabel(): string
    {
        return 'Fundraising appeal '.$this->subject;
    }
}
