<?php
declare(strict_types=1);

/**
 * Create an in-app notification for a member.
 *
 * Call this inside the caller's transaction so the notification is
 * committed (or rolled back) together with the change it describes.
 */
function createNotification(
    PDO $pdo,
    int $userId,
    string $title,
    string $message,
    string $type = 'general'
): void {
    $allowedTypes = ['general', 'payment', 'membership', 'booking', 'announcement'];

    if (!in_array($type, $allowedTypes, true)) {
        $type = 'general';
    }

    $stmt = $pdo->prepare("
        INSERT INTO notifications (user_id, title, message, notification_type)
        VALUES (:user_id, :title, :message, :type)
    ");

    $stmt->execute([
        ':user_id' => $userId,
        ':title' => mb_substr($title, 0, 150),
        ':message' => $message,
        ':type' => $type
    ]);
}
