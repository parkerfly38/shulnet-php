<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment, refund, gift or correction in a GL batch, with its balanced lines.
 *
 * @property list<array{account_id: ?int, code: string, name: string, description: string, cents: int}> $lines
 *                                                                                                             positive cents are debits, negative are credits
 */
class GLBatchEntry extends Model
{
    protected $table = 'gl_batch_entries';

    protected $fillable = [
        'gl_batch_id', 'source', 'entry_date', 'amount', 'reference', 'member_id', 'name', 'method', 'transaction_id', 'lines',
    ];

    protected $casts = [
        'entry_date' => 'immutable_date',
        'amount' => 'decimal:2',
        'member_id' => 'integer',
        'lines' => 'array',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(GLBatch::class, 'gl_batch_id');
    }
}
