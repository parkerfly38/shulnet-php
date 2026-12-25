<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One text the office wrote, sent to many members. */
class SmsBatch extends Model
{
    use Auditable;

    protected $fillable = ['body', 'audience', 'audience_name', 'created_by_name'];

    public function messages(): HasMany
    {
        return $this->hasMany(SmsMessage::class);
    }

    public function auditLabel(): string
    {
        return 'Text message #'.$this->id;
    }
}
