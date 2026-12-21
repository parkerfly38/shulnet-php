<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One source-system record (keyed by source, entity and the source's own ID) and the ShulNET row it became.
 */
class MigrationRecord extends Model
{
    protected $fillable = [
        'source',
        'entity',
        'source_id',
        'model_type',
        'model_id',
        'migration_import_id',
    ];
}
