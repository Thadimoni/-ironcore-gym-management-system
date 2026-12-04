<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/database.php';

// Ensure the user is logged in.
if (empty($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

try {
    // Retrieve the current account status and session version.
    $stmt = $pdo->prepare("
        SELECT is_active, session_version
        FROM users
        WHERE id = :user_id
        LIMIT 1
    ");

    $stmt->execute([
        ':user_id' => $_SESSION['user_id']
    ]);

    $account = $stmt->fetch(PDO::FETCH_ASSOC);

    // Reject invalid, inactive, or outdated sessions.
    if (
        !$account ||
        !$account['is_active'] ||
        !isset($_SESSION['session_version']) ||
        (int) $_SESSION['session_version'] !== (int) $account['session_version']
    ) {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite']
            ]);
        }

        session_destroy();

        header("Location: login.php");
        exit;
    }

} catch (PDOException $e) {
    error_log('Authentication error: ' . $e->getMessage());

    http_response_code(500);
    exit("Unable to verify your account. Please try again later.");
}
