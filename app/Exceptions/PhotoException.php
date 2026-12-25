<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A file that can't be stored or made into an album photo; the message is safe to show to the user.
 */
class PhotoException extends RuntimeException {}
