<?php
declare(strict_types=1);

/**
 * Ironcore application configuration.
 */

date_default_timezone_set('Africa/Lagos');

// Private settings (database, SMTP, overrides) live in config.local.php.
require_once __DIR__ . '/config.local.php';

// Defaults for anything config.local.php does not define.
if (!defined('APP_BASE_URL')) {
    define('APP_BASE_URL', 'http://localhost/Ironcore');
}

// Demo payments are OFF unless config.local.php explicitly enables them.
if (!defined('DEMO_PAYMENTS')) {
    define('DEMO_PAYMENTS', false);
}

if (!defined('SMTP_PORT')) {
    define('SMTP_PORT', 465);
}

if (!defined('SMTP_ENCRYPTION')) {
    define('SMTP_ENCRYPTION', 'ssl');
}
