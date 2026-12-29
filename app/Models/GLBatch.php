<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One set of money movements handed to the accounting software, once. */
class GLBatch extends Model
{
    use Auditable;

    protected $table = 'gl_batches';

    protected $fillable = [
        'number', 'start_date', 'end_date', 'total_debits', 'entry_count', 'created_by_name', 'posted_at', 'voided_at',
    ];

    protected $casts = [
        'start_date' => 'immutable_date',
        'end_date' => 'immutable_date',
        'total_debits' => 'decimal:2',
        'entry_count' => 'integer',
        'posted_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(GLBatchEntry::class, 'gl_batch_id')->orderBy('entry_date')->orderBy('id');
    }

    public function status(): string
    {
        return match (true) {
            $this->voided_at !== null => 'voided',
            $this->posted_at !== null => 'posted',
            default => 'open',
        };
    }

    public function auditLabel(): string
    {
        return 'GL batch '.$this->number;
    }
}
