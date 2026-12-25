<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What one member sends in a basket campaign. Change it through App\Services\PurimBaskets\BasketOrders. */
class BasketOrder extends Model
{
    use Auditable;

    protected $fillable = ['basket_campaign_id', 'member_id', 'card_name', 'send_to_all', 'reciprocate', 'invoice_id'];

    protected $casts = [
        'send_to_all' => 'boolean',
        'reciprocate' => 'boolean',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(BasketCampaign::class, 'basket_campaign_id');
    }

    /** The sender. */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** Until the campaign is closed, only the recipients the sender picked; "send to all" has none yet. */
    public function gifts(): HasMany
    {
        return $this->hasMany(BasketGift::class);
    }

    /** @param  list<int>  $memberIds */
    public function addGifts(array $memberIds, bool $returned = false): void
    {
        foreach (array_chunk($memberIds, 200) as $chunk) {
            BasketGift::insert(array_map(fn (int $id) => [
                'basket_order_id' => $this->id,
                'member_id' => $id,
                'is_returned' => $returned,
            ], $chunk));
        }
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function auditLabel(): string
    {
        return 'Purim basket order #'.$this->getKey();
    }
}
