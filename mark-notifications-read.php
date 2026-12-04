<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (($_SESSION['role'] ?? '') !== 'member') {
    header('Location: admin-dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php#notifications');
    exit;
}

$sessionToken = $_SESSION['csrf_token'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($sessionToken) ||
    !is_string($submittedToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit('Invalid request. Please return to your dashboard.');
}

try {
    $stmt = $pdo->prepare("
        UPDATE notifications
        SET is_read = TRUE
        WHERE user_id = :user_id
          AND is_read = FALSE
    ");

    $stmt->execute([':user_id' => (int) $_SESSION['user_id']]);

} catch (PDOException $e) {
    error_log('Mark notifications read error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to mark notifications as read. Please try again later.');
}

header('Location: dashboard.php#notifications');
exit;
