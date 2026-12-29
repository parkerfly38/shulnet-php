<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

/** An address that doesn't work. Read and written through App\Services\EmailDelivery\Bounces. */
class EmailBounce extends Model
{
    use Auditable;

    protected $fillable = ['email', 'reason'];

    public function auditLabel(): string
    {
        return 'Bounced address '.$this->email;
    }
}
