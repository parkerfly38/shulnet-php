<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One sender's part in one recipient's basket. */
class BasketGift extends Model
{
    public $timestamps = false;

    protected $fillable = ['basket_order_id', 'member_id', 'is_returned'];

    protected $casts = ['is_returned' => 'boolean'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(BasketOrder::class, 'basket_order_id');
    }

    /** The recipient. */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
