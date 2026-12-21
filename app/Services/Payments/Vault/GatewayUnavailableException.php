<?php

namespace App\Services\Payments\Vault;

/** Nothing was charged, and the member's payment method isn't the reason (bad credentials, rate limit). */
class GatewayUnavailableException extends \RuntimeException {}
