<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';

// Only allow POST requests.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

// Session already expired: nothing to log out of.
if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// Validate CSRF token.
$sessionToken = $_SESSION["csrf_token"] ?? "";
$csrfToken = $_POST["csrf_token"] ?? "";

if (
    !is_string($sessionToken) ||
    !is_string($csrfToken) ||
    $sessionToken === "" ||
    $csrfToken === "" ||
    !hash_equals($sessionToken, $csrfToken)
) {
    http_response_code(403);
    exit("Invalid request. Please try again.");
}

// Clear session data.
$_SESSION = [];

// Remove the session cookie.
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        [
            "expires" => time() - 42000,
            "path" => $params["path"],
            "domain" => $params["domain"],
            "secure" => $params["secure"],
            "httponly" => $params["httponly"],
            "samesite" => $params["samesite"]
        ]
    );
}

// Destroy the session.
session_destroy();

// Redirect to login.
header("Location: login.php");
exit;
