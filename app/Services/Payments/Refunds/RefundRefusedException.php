<?php

namespace App\Services\Payments\Refunds;

/** No money moved. The message is safe to show to staff. */
class RefundRefusedException extends \RuntimeException {}
