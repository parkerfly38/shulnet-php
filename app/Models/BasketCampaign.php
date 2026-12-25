<?php

namespace App\Models;

use App\Services\Events\ICalendar;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One year's Purim baskets. The rules are in App\Services\PurimBaskets. */
class BasketCampaign extends Model
{
    use Auditable;

    protected $fillable = ['name', 'description', 'greeting', 'closes_on', 'price', 'all_price', 'gl_account_id', 'left_out', 'is_open'];

    protected $casts = [
        'closes_on' => 'date:Y-m-d',
        'price' => 'decimal:2',
        'all_price' => 'decimal:2',
        'left_out' => 'array',
        'is_open' => 'boolean',
        'closed_at' => 'datetime',
    ];

    public function orders(): HasMany
    {
        return $this->hasMany(BasketOrder::class);
    }

    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }

    /** Whether members can order now. Until it is closed, the office can order at any time. */
    public function takesOrders(): bool
    {
        return $this->is_open && ! $this->closed_at && $this->closes_on->toDateString() >= now(ICalendar::timezone())->toDateString();
    }

    public function auditLabel(): string
    {
        return 'Purim baskets '.$this->name;
    }
}
