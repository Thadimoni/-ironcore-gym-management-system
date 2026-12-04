<?php
declare(strict_types=1);

/**
 * Copy this file to config.local.php and fill in real values.
 * config.local.php is gitignored and must never be committed.
 */

// Database
define('DB_HOST', 'localhost');
define('DB_PORT', '5432');
define('DB_NAME', 'ironcore_db');
define('DB_USERNAME', 'your_db_user');
define('DB_PASSWORD', 'your_db_password');

// Public URL of the site, no trailing slash (used in password reset emails).
define('APP_BASE_URL', 'http://localhost/Ironcore');

// Demo payment simulator: true on local/dev, false (or omit) on a live server.
define('DEMO_PAYMENTS', true);

// SMTP (password reset emails)
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 465);
define('SMTP_ENCRYPTION', 'ssl'); // Use 'tls' with SMTP port 587.
define('SMTP_USERNAME', 'you@example.com');
define('SMTP_PASSWORD', 'app-password');
define('SMTP_FROM_EMAIL', 'you@example.com');
define('SMTP_FROM_NAME', 'Ironcore Gym');
