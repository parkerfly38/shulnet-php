<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A Purim basket order or campaign change that can't be made; the message is safe to show to the user.
 */
class BasketException extends RuntimeException {}
