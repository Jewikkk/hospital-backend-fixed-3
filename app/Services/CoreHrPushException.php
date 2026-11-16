<?php

namespace App\Services;

use RuntimeException;

/**
 * Raised when the Core HR push fails for a transient reason (DNS,
 * connection refused, timeout, 5xx). The queued job lets this propagate so
 * the queue retries it; CoreHrPushTerminalException-ish 4xx responses are
 * handled without throwing (no retry — the request itself was rejected).
 */
class CoreHrPushException extends RuntimeException {}
