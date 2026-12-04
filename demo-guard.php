<?php
declare(strict_types=1);

/**
 * Blocks the demo payment pages unless DEMO_PAYMENTS is explicitly
 * enabled in config.local.php. Replaces the old spoofable HTTP_HOST check.
 */

require_once __DIR__ . '/config.php';

if (DEMO_PAYMENTS !== true) {
    http_response_code(403);
    exit('Demo payments are disabled on this server.');
}
