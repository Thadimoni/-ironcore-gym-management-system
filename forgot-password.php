<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');


require_once __DIR__ . '/session.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/vendor/autoload.php';


$error = '';
$notice = '';
$email = '';

// Generate CSRF token.
if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $emailInput = $_POST['email'] ?? null;
    $csrfToken = $_POST['csrf_token'] ?? null;
    $sessionToken = $_SESSION['csrf_token'] ?? null;

    if (!is_string($emailInput) || !is_string($csrfToken)) {

        $error = 'Invalid form submission. Please try again.';

    } elseif (
        !is_string($sessionToken) ||
        $sessionToken === '' ||
        $csrfToken === '' ||
        !hash_equals($sessionToken, $csrfToken)
    ) {

        $error = 'Invalid request. Please refresh and try again.';

    } else {

        $email = strtolower(trim($emailInput));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $error = 'Please enter a valid email address.';

        } else {


        try {

            // Get and validate the visitor's IP address.
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';

            if (!filter_var($ipAddress, FILTER_VALIDATE_IP)) {
                throw new RuntimeException('Invalid IP address.');
            }

            // Count requests within the last 15 minutes.
            $rateLimit = $pdo->prepare("
                SELECT COUNT(*)
                FROM password_reset_attempts
                WHERE email = :email
                  AND ip_address = :ip_address
                  AND attempted_at >= CURRENT_TIMESTAMP - INTERVAL '15 minutes'
            ");

            $rateLimit->execute([
                ':email' => $email,
                ':ip_address' => $ipAddress
            ]);

            $attemptCount = (int) $rateLimit->fetchColumn();


                // Count all password reset requests from this IP
                // within the last 15 minutes, regardless of email.
                $ipRateLimit = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM password_reset_attempts
                    WHERE ip_address = :ip_address
                    AND attempted_at >= CURRENT_TIMESTAMP - INTERVAL '15 minutes'
                ");

                $ipRateLimit->execute([
                    ':ip_address' => $ipAddress
                ]);

                $ipAttemptCount = (int) $ipRateLimit->fetchColumn();


            // Maximum of 5 requests within 15 minutes.
            if ($attemptCount >= 5 || $ipAttemptCount >= 20) {

                $error = 'Too many password reset requests. Please try again after 15 minutes.';

            } else {

                // Record the request, even if the email does not exist.
                $recordAttempt = $pdo->prepare("
                    INSERT INTO password_reset_attempts
                        (email, ip_address)
                    VALUES
                        (:email, :ip_address)
                ");

                $recordAttempt->execute([
                    ':email' => $email,
                    ':ip_address' => $ipAddress
                ]);

                // Occasionally prune old attempt records.
                if (random_int(1, 50) === 1) {
                    $pdo->exec("DELETE FROM password_reset_attempts
                                WHERE attempted_at < CURRENT_TIMESTAMP - INTERVAL '1 day'");
                }

                // Find an active account.
            $stmt = $pdo->prepare("
            SELECT id, email, full_name
            FROM users
            WHERE LOWER(email) = LOWER(:email)
            AND is_active = TRUE
            LIMIT 1
        ");

                $stmt->execute([
                    ':email' => $email
                ]);

                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user) {

                    // Generate a secure reset token.
                    $token = bin2hex(random_bytes(32));

                    // Store only the SHA-256 hash.
                    $tokenHash = hash('sha256', $token);

                    $pdo->beginTransaction();

                    // Invalidate previous unused reset links.
                    $invalidate = $pdo->prepare("
                        UPDATE password_resets
                        SET used_at = CURRENT_TIMESTAMP
                        WHERE user_id = :user_id
                          AND used_at IS NULL
                    ");

                    $invalidate->execute([
                        ':user_id' => $user['id']
                    ]);

                    // Save the new reset token.
                    $insert = $pdo->prepare("
                        INSERT INTO password_resets
                            (user_id, token_hash, expires_at)
                        VALUES
                            (:user_id, :token_hash,
                             CURRENT_TIMESTAMP + INTERVAL '30 minutes')
                    ");

                    $insert->execute([
                        ':user_id' => $user['id'],
                        ':token_hash' => $tokenHash
                    ]);

                    $pdo->commit();

                    // Build reset link using the configured application URL.
                    // Build the password reset link.

                        $resetLink = APP_BASE_URL .
                            '/reset-password.php?token=' .
                            urlencode($token);

                        // Send the password reset email.
                        try {

                            $mail = new PHPMailer(true);

                            // Gmail SMTP configuration.
                            $mail->isSMTP();
                            $mail->Host = SMTP_HOST;
                            $mail->SMTPAuth = true;
                            $mail->Username = SMTP_USERNAME;
                            $mail->Password = SMTP_PASSWORD;
                            $mail->SMTPSecure = SMTP_ENCRYPTION;
                            $mail->Port = SMTP_PORT;
                            // Email sender.
                            $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);

                            // Email recipient.
                            $mail->addAddress(
                                $user['email'],
                                $user['full_name']
                            );

                            // Email content.
                            $mail->isHTML(true);
                            $mail->CharSet = 'UTF-8';
                            $mail->Subject = 'Reset Your Ironcore Password';

                            $safeName = htmlspecialchars(
                                $user['full_name'],
                                ENT_QUOTES,
                                'UTF-8'
                            );

                            $safeResetLink = htmlspecialchars(
                                $resetLink,
                                ENT_QUOTES,
                                'UTF-8'
                            );

                            $mail->Body = "
                                <h2>Password Reset Request</h2>

                                <p>Hello {$safeName},</p>

                                <p>
                                    We received a request to reset your Ironcore account password.
                                </p>

                                <p>
                                    Click the button below to create a new password:
                                </p>

                                <p>
                                    <a href=\"{$safeResetLink}\">
                                        Reset My Password
                                    </a>
                                </p>

                                <p>
                                    This link expires in 30 minutes.
                                </p>

                                <p>
                                    If you did not request this reset, you can ignore this email.
                                </p>

                                <p>Ironcore Gym</p>
                            ";

                            $mail->AltBody =
                                "Hello {$user['full_name']},\n\n" .
                                "We received a request to reset your Ironcore password.\n\n" .
                                "Use this link to reset your password:\n" .
                                $resetLink . "\n\n" .
                                "This link expires in 30 minutes.\n\n" .
                                "If you did not request this reset, ignore this email.";

                            $mail->send();

                             } catch (Throwable $mailError) {

                            // Invalidate the reset token if email delivery fails.
                            try {
                                $invalidateFailedEmail = $pdo->prepare("
                                    UPDATE password_resets
                                    SET used_at = CURRENT_TIMESTAMP
                                    WHERE token_hash = :token_hash
                                    AND used_at IS NULL
                                ");

                                $invalidateFailedEmail->execute([
                                    ':token_hash' => $tokenHash
                                ]);

                            } catch (Throwable $cleanupError) {
                                error_log(
                                    'Ironcore failed reset-token cleanup: ' .
                                    $cleanupError->getMessage()
                                );
                            }

                            // Log the email delivery error.
                            error_log(
                                'Ironcore password reset email error: ' .
                                $mailError->getMessage()
                            );
                        }
                                        }

                // Do not reveal whether an account exists.
                        $notice = 'Your request was received. If an active account exists, reset instructions will be emailed if delivery succeeds. This page does not confirm account or delivery status. If no email arrives, contact support.';
                    }

                    } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

            error_log('Password reset request error: ' . $e->getMessage());

            $error = 'Unable to process your request. Please try again.';
        }
            } // Closes email validation else
        } // Closes input and CSRF validation else
    } // Closes POST request



?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | IRONCORE</title>
    <link rel="stylesheet" href="style.css">
</head>

<body class="auth-page">

<div class="auth-container">

    <a href="index.php" class="auth-logo">
        IRONCORE<span>.</span>
    </a>

    <div class="auth-card">

        <h1>Forgot Password?</h1>

        <p class="auth-subtitle">
            Enter your registered email address to request a password reset.
        </p>

        <?php if ($error): ?>
            <div class="auth-message error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($notice): ?>
            <div class="auth-message" role="status">
                <?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="forgot-password.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="auth-form-group">
                <label for="email">Email Address</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Enter your registered email"
                    value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="email"
                    required
                >
            </div>

            <button type="submit" class="auth-submit">
                REQUEST RESET LINK
            </button>

        </form>



        <p class="auth-login-link">
            Remember your password?
            <a href="login.php">Back to Login</a>
        </p>

    </div>

</div>

</body>
</html>
