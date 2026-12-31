<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChartOfAccount extends Model
{
    use Auditable;

    protected $fillable = [
        'account_code',
        'account_name',
        'quickbooks_name',
        'account_type',
        'tax_deductible',
        'description',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'tax_deductible' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'gl_account_id');
    }

    /**
     * Scope to get only active accounts
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to get accounts by type
     */
    public function scopeOfType($query, $type)
    {
        return $query->where('account_type', $type);
    }

    /**
     * Get formatted account display name
     */
    public function getFormattedNameAttribute(): string
    {
        return "{$this->account_code} - {$this->account_name}";
    }
}
