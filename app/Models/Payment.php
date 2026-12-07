<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use Auditable;

    /** Sensitive fields: the audit log notes the change but not the values. */
    protected array $auditRedact = ['payment_details'];

    use HasFactory;
    protected $fillable = [
        'invoice_id',
        'member_id',
        'amount',
        'payment_method',
        'transaction_id',
        'status',
        'payment_details',
        'paid_at',
    ];

    protected $casts = [
        'payment_details' => 'array',
        'paid_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function auditLabel(): string
    {
        return 'Payment #'.$this->getKey().' on invoice #'.$this->invoice_id;
    }
}
