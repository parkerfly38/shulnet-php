<?php

namespace App\Services\Payments\Vault;

/** The processor definitely did not take the money. The message is safe to show the member. */
class PaymentDeclinedException extends \RuntimeException {}
