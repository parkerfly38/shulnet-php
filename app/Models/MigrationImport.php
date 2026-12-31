<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An uploaded export from another synagogue management system, waiting to be mapped, dry-run and committed.
 * See App\Services\Migration\README.md.
 */
class MigrationImport extends Model
{
    public const STATUS_UPLOADED = 'uploaded';

    public const STATUS_DRY_RUN = 'dry_run';

    public const STATUS_COMMITTED = 'committed';

    protected $fillable = [
        'source',
        'entity',
        'original_filename',
        'path',
        'headers',
        'row_count',
        'column_map',
        'value_maps',
        'status',
        'dry_run_summary',
        'dry_run_at',
        'commit_summary',
        'committed_at',
        'user_id',
    ];

    protected $casts = [
        'headers' => 'array',
        'column_map' => 'array',
        'value_maps' => 'array',
        'dry_run_summary' => 'array',
        'commit_summary' => 'array',
        'dry_run_at' => 'datetime',
        'committed_at' => 'datetime',
        'row_count' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(MigrationRecord::class);
    }
}
