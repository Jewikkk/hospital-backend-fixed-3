<?php

namespace App\Services;

use RuntimeException;

/**
 * Raised when the HR1 (Core HR) database cannot be reached or queried —
 * wrong credentials, missing tables, network failure. Anything else the
 * importer skips is a SKIP, not an exception.
 */
class Hr1SyncException extends RuntimeException {}
