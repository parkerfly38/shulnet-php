<?php

namespace App\Services\EmailDelivery;

/** One thing a mail provider told us about one email. */
final readonly class DeliveryReport
{
    public const DELIVERED = 'delivered';

    /** The address doesn't work. */
    public const BOUNCED = 'bounced';

    /** Given up on for another reason. */
    public const FAILED = 'failed';

    public const OPENED = 'opened';

    public const CLICKED = 'clicked';

    public const COMPLAINED = 'complained';

    /** @param string|null $token the email's EmailDelivery token; null for mail that isn't from a campaign */
    public function __construct(
        public string $type,
        public string $email,
        public ?string $token = null,
        public ?string $reason = null,
    ) {}
}
