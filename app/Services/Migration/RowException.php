<?php

namespace App\Services\Migration;

/**
 * A row that can't be imported. The runner rolls back that row's writes, reports the message and moves on.
 */
class RowException extends \RuntimeException {}
