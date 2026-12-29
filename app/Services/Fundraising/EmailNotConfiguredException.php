<?php

namespace App\Services\Fundraising;

use RuntimeException;

/** Raised when fundraising email is sent before Email Settings has a sender address. */
class EmailNotConfiguredException extends RuntimeException {}
