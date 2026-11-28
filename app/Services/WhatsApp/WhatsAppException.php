<?php

namespace App\Services\WhatsApp;

use RuntimeException;
use Throwable;

/**
 * The WhatsApp Cloud API did not accept a message.
 */
class WhatsAppException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = false, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
