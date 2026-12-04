<?php

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

require_once __DIR__ . '/session.php';

require_once 'database.php';

$error = '';
$success = '';
$tokenInput = $_GET['token'] ?? '';
$token = is_string($tokenInput) ? trim($tokenInput) : '';

$tokenIsValid = preg_match('/\A[a-f0-9]{64}\z/i', $token) === 1;

// Generate CSRF token.
if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Check whether the reset link is valid.
if ($tokenIsValid) {
    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare("
        SELECT pr.id, pr.user_id
        FROM password_resets pr
        INNER JOIN users u ON u.id = pr.user_id
        WHERE pr.token_hash = :token_hash
          AND pr.used_at IS NULL
          AND pr.expires_at > CURRENT_TIMESTAMP
          AND u.is_active = TRUE
        LIMIT 1
    ");

    $stmt->execute([':token_hash' => $tokenHash]);
    $resetRecord = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$resetRecord) {
        $tokenIsValid = false;
    }
} else {
    $resetRecord = false;
}

// Process new password submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenIsValid) {

        $csrfToken = $_POST['csrf_token'] ?? null;
        $password = $_POST['password'] ?? null;
        $confirmPassword = $_POST['confirm_password'] ?? null;

        if (
            !is_string($csrfToken) ||
            !is_string($password) ||
            !is_string($confirmPassword)
        ) {
            $error = 'Invalid form submission. Please try again.';

        } elseif (
            !is_string($_SESSION['csrf_token'] ?? null) ||
            $_SESSION['csrf_token'] === '' ||
            !hash_equals($_SESSION['csrf_token'], $csrfToken)
        ) {
            $error = 'Invalid request. Please refresh and try again.';

        } elseif (strlen($password) < 8) {
            $error = 'Your password must contain at least 8 characters.';

        } elseif (strlen($password) > 4096) {
            $error = 'Your password is too long.';

        } elseif ($password !== $confirmPassword) {
            $error = 'The passwords do not match.';

        } else {
            try {
                    $pdo->beginTransaction();

            // Lock and recheck the reset token.
            $stmt = $pdo->prepare("
                SELECT pr.id, pr.user_id
                FROM password_resets pr
                INNER JOIN users u ON u.id = pr.user_id
                WHERE pr.token_hash = :token_hash
                  AND pr.used_at IS NULL
                  AND pr.expires_at > CURRENT_TIMESTAMP
                  AND u.is_active = TRUE
                FOR UPDATE OF pr
            ");

            $stmt->execute([':token_hash' => $tokenHash]);
            $resetRecord = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$resetRecord) {
                throw new RuntimeException(
                    'This reset link is invalid, expired, or has already been used.'
                );
            }

            // Hash the new password.
            $passwordHash = password_hash(

                $password,
                PASSWORD_DEFAULT
            );

            if ($passwordHash === false) {
                throw new RuntimeException(
                    'Unable to secure your new password. Please try again.'
                );
            }


           // Update the user's password and invalidate existing sessions.
            $updateUser = $pdo->prepare("
                UPDATE users
                SET password_hash = :password_hash,
                    session_version = session_version + 1,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :user_id
            ");

            $updateUser->execute([
                ':password_hash' => $passwordHash,
                ':user_id' => $resetRecord['user_id']
            ]);

            if ($updateUser->rowCount() !== 1) {
            throw new RuntimeException(
                'Unable to update your password. Please try again.'
            );

          }


            // Mark this reset link as used.
            $updateReset = $pdo->prepare("
                UPDATE password_resets
                SET used_at = CURRENT_TIMESTAMP
                WHERE id = :reset_id
            ");

            $updateReset->execute([
                ':reset_id' => $resetRecord['id']
            ]);

            // Invalidate any other outstanding reset links.
            $invalidateOthers = $pdo->prepare("
                UPDATE password_resets
                SET used_at = CURRENT_TIMESTAMP
                WHERE user_id = :user_id
                  AND used_at IS NULL
            ");

            $invalidateOthers->execute([
                ':user_id' => $resetRecord['user_id']
            ]);

            $pdo->commit();

            $success = 'Your password has been reset successfully. You can now log in.';

            $tokenIsValid = false;

            unset($_SESSION['csrf_token']);

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e instanceof RuntimeException) {
                $error = $e->getMessage();
            } else {
                error_log('Password reset error: ' . $e->getMessage());
                $error = 'Unable to reset your password. Please try again.';
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reset Password | IRONCORE</title>

    <link rel="stylesheet" href="style.css">
</head>

<body class="auth-page">

<div class="auth-container">

    <a href="index.php" class="auth-logo">
        IRONCORE<span>.</span>
    </a>

    <div class="auth-card">

        <h1>Reset Password</h1>

        <p class="auth-subtitle">
            Create a new password for your account.
        </p>

        <?php if ($error): ?>
            <div class="auth-message error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>

            <div class="auth-message success">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>

            <p class="auth-login-link">
                <a href="login.php">Proceed to Login</a>
            </p>

        <?php elseif (!$tokenIsValid): ?>

            <?php if (!$error): ?>
                <div class="auth-message error">
                    This password reset link is invalid, expired, or has already been used.
                </div>
            <?php endif; ?>

            <p class="auth-login-link">
                <a href="forgot-password.php">Request a New Reset Link</a>
            </p>

        <?php else: ?>

            <form method="POST"
                  action="reset-password.php?token=<?= urlencode($token) ?>">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="auth-form-group">
                    <label for="password">New Password</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter new password"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <div class="auth-form-group">
                    <label for="confirm_password">Confirm New Password</label>

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Confirm new password"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <button type="submit" class="auth-submit">
                    RESET PASSWORD
                </button>

            </form>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
