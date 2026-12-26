<?php

namespace App\Services\EmailDelivery;

/** Everyone an email was for has an address that bounced before. */
class BouncedAddressException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('Not sent: an earlier email to this address bounced.'));
    }
}
