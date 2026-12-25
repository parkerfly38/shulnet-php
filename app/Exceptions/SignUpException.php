<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A sign-up that can't be made or cancelled; the message is safe to show to the user.
 */
class SignUpException extends RuntimeException {}
