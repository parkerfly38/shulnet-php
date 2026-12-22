<?php

namespace App\Services\Statements;

/** Statements can't be emailed at all; the message tells staff what to do. */
class StatementEmailException extends \RuntimeException {}
