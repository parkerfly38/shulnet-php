<?php

namespace App\Services\Payments;

/**
 * A bank payment the processor refused, or one whose details don't match what was asked for.
 * The message is safe to show the payer.
 */
class BankPaymentException extends \RuntimeException {}
