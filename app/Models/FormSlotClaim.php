<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A member's hold on a slot. Deleting it frees the slot; use App\Services\SignUps\SlotClaims, which also handles the charge. */
class FormSlotClaim extends Model
{
    use Auditable;

    /** Fields not recorded in the audit log. */
    protected array $auditExclude = ['reminded_at'];

    protected $fillable = [
        'form_slot_id',
        'member_id',
        'form_submission_id',
        'price',
        'invoice_id',
        'invoice_item_id',
        'reminded_at',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'reminded_at' => 'datetime',
    ];

    public function slot(): BelongsTo
    {
        return $this->belongsTo(FormSlot::class, 'form_slot_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(FormSubmission::class, 'form_submission_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    public function auditLabel(): string
    {
        return 'Sign-up for slot #'.$this->form_slot_id;
    }
}
