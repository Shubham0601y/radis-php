<?php

declare(strict_types=1);

namespace Radis\Exceptions;

use RuntimeException;
use Throwable;

class RadisError extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly mixed $details = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }
}