<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A named giving tier, such as Chai at $180, used for suggested amounts and donor recognition. */
class GiftLevel extends Model
{
    use Auditable;

    protected $table = 'fundraising_gift_levels';

    protected $fillable = ['campaign_id', 'name', 'amount', 'description', 'sort_order'];

    protected $casts = [
        'amount' => 'decimal:2',
        'sort_order' => 'integer',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(FundraisingCampaign::class, 'campaign_id');
    }

    public function auditLabel(): string
    {
        return 'Gift level '.$this->name;
    }
}
