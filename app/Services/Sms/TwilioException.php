<?php

namespace App\Services\Sms;

use RuntimeException;

/** Twilio refused a text, or couldn't be reached. */
class TwilioException extends RuntimeException
{
    private const OPTED_OUT = 21610;

    public function __construct(string $message, private readonly ?int $twilioCode = null, private readonly ?int $httpStatus = null)
    {
        parent::__construct($message);
    }

    /** The number texted STOP, though we may not have heard about it. */
    public function optedOut(): bool
    {
        return $this->twilioCode === self::OPTED_OUT;
    }

    /** Nothing was sent, and the same text can be tried again later. */
    public function tooFast(): bool
    {
        return $this->httpStatus === 429;
    }
}
