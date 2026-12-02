<?php

namespace App\Services;

use RuntimeException;
use Throwable;

/**
 * A Supply Chain API failure.
 *
 * $terminal = true  -> 4xx (the payload/contract was rejected; retrying the
 *                       same request is pointless). Treated as final.
 * $terminal = false -> 5xx / transport / timeout (a retry may succeed).
 */
class SupplyChainApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $terminal = false,
        public readonly ?int $status = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
