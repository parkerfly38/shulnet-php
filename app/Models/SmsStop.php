<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A number that texted STOP and hasn't texted START since. */
class SmsStop extends Model
{
    protected $fillable = ['phone'];
}
