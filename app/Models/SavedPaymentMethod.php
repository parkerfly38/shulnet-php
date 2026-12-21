<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A card or bank account a member saved at the payment processor. This row holds the processor's tokens and
 * enough to recognize the method (brand or bank, last four digits), never the number itself.
 */
class SavedPaymentMethod extends Model
{
    use Auditable, SoftDeletes;

    public const TYPE_CARD = 'card';

    public const TYPE_BANK = 'bank';

    public const TYPES = [self::TYPE_CARD, self::TYPE_BANK];

    protected $fillable = [
        'member_id', 'processor', 'type', 'gateway_customer_id', 'gateway_method_id',
        'label', 'last4', 'exp_month', 'exp_year', 'is_default',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'exp_month' => 'integer',
        'exp_year' => 'integer',
    ];

    /** Tokens never reach the browser, and the audit log records them as redacted. */
    protected $hidden = ['gateway_customer_id', 'gateway_method_id'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function isBank(): bool
    {
        return $this->type === self::TYPE_BANK;
    }

    /** "Visa ending in 4242" */
    public function displayName(): string
    {
        $name = $this->label ?: ($this->isBank() ? 'Bank account' : 'Card');

        return $this->last4 ? "{$name} ending in {$this->last4}" : $name;
    }

    /** @return array{id: int, type: string, name: string, expires: ?string, expired: bool, is_default: bool} */
    public function summary(): array
    {
        $hasExpiry = $this->exp_month && $this->exp_year;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->displayName(),
            'expires' => $hasExpiry ? sprintf('%02d/%d', $this->exp_month, $this->exp_year) : null,
            'expired' => $hasExpiry && now()->startOfMonth()->gt(now()->setDate($this->exp_year, $this->exp_month, 1)->startOfMonth()),
            'is_default' => $this->is_default,
        ];
    }

    public function auditLabel(): string
    {
        return 'Saved payment method '.$this->displayName();
    }
}
