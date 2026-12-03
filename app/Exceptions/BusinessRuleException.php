<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Raised when an action violates a system business rule; rendered as a flash error message.
 */
class BusinessRuleException extends RuntimeException {}
