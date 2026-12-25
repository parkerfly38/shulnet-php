<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A booking that can't be made or changed; the message is safe to show to the user.
 */
class BookingException extends RuntimeException {}
