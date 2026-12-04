<?php
declare(strict_types=1);

/**
 * Central session configuration for Ironcore.
 */

require_once __DIR__ . '/config.php';

// Configure session security before starting the session.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');

// Use the canonical application URL as well as direct HTTPS detection.
$requestIsSecure = (
    !empty($_SERVER['HTTPS']) &&
    strtolower((string) $_SERVER['HTTPS']) !== 'off'
);
$appUsesHttps = strtolower((string) parse_url(
    APP_BASE_URL,
    PHP_URL_SCHEME
)) === 'https';
$isSecure = $requestIsSecure || $appUsesHttps;

// Set a dedicated session name.
session_name('IRONCORESESSID');

// Configure the session cookie.
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $isSecure,
    'httponly' => true,
    'samesite' => 'Lax'
]);

// Start the session only if it is not already active.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
