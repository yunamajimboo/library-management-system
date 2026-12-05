<?php

namespace App\Exceptions;

use RuntimeException;

/** Thrown when an action breaks a library policy; the message is safe to show to staff. */
class LibraryRuleException extends RuntimeException
{
    public function __construct(string $message, public array $errors = [])
    {
        parent::__construct($message);
    }
}
