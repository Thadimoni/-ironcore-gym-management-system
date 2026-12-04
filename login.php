<?php
require_once __DIR__ . '/session.php';

require_once 'database.php';

// Redirect users who are already logged in.
if (!empty($_SESSION["user_id"])) {
    if (($_SESSION["role"] ?? "") === "admin") {
        header("Location: admin-dashboard.php");
    } else {
        header("Location: dashboard.php");
    }
    exit;
}

$error = "";
$email = "";
$dummyPasswordHash = '$2y$10$IRRGxcAMjfbn6Fg0.Dmhd.XRDg6OgYQMik/V4QpFEpwHO2IfM3oTq';

// Generate CSRF token.
if (
    !is_string($_SESSION["csrf_token"] ?? null) ||
    $_SESSION["csrf_token"] === ''
) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $emailInput = $_POST["email"] ?? "";
    $password = $_POST["password"] ?? "";
    $csrfToken = $_POST["csrf_token"] ?? "";
    $sessionToken = $_SESSION["csrf_token"] ?? "";

    if (
        !is_string($emailInput) ||
        !is_string($password) ||
        !is_string($csrfToken)
    ) {
        $error = "Invalid form submission. Please try again.";

    } elseif (
        !is_string($sessionToken) ||
        $csrfToken === "" ||
        !hash_equals($sessionToken, $csrfToken)
    ) {
        $error = "Invalid request. Please refresh the page and try again.";

    } else {
        $email = strtolower(trim($emailInput));

        if (empty($email) || empty($password)) {

            $error = "Please enter your email and password.";

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $error = "Please enter a valid email address.";

        } else {

            try {
    // Get the visitor's IP address.
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';

    if (!filter_var($ipAddress, FILTER_VALIDATE_IP)) {
        throw new RuntimeException("Unable to identify client IP address.");
    }

    // Count failed login attempts within the last 15 minutes.
    $limitSql = "SELECT COUNT(*)
                 FROM login_attempts
                 WHERE email = :email
                 AND ip_address = :ip_address
                 AND successful = FALSE
                 AND attempted_at >= CURRENT_TIMESTAMP - INTERVAL '15 minutes'";

    $limitStmt = $pdo->prepare($limitSql);

    $limitStmt->execute([
        ':email' => $email,
        ':ip_address' => $ipAddress
    ]);

    $failedAttempts = (int) $limitStmt->fetchColumn();

    // Failed attempts from this IP across ALL emails (stops email rotation).
    $ipLimitStmt = $pdo->prepare("SELECT COUNT(*)
                 FROM login_attempts
                 WHERE ip_address = :ip_address
                 AND successful = FALSE
                 AND attempted_at >= CURRENT_TIMESTAMP - INTERVAL '15 minutes'");

    $ipLimitStmt->execute([':ip_address' => $ipAddress]);

    $ipFailedAttempts = (int) $ipLimitStmt->fetchColumn();

    if ($failedAttempts >= 5 || $ipFailedAttempts >= 30) {

        $error = "Too many failed login attempts. Please try again in 15 minutes.";

    } else {

        // Find the active user account.
        $sql = "SELECT id, full_name, email, password_hash, role, session_version
        FROM users
        WHERE email = :email
        AND is_active = TRUE
        LIMIT 1";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([":email" => $email]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $passwordHash = $user
            ? $user["password_hash"]
            : $dummyPasswordHash;
        $passwordIsValid = password_verify($password, $passwordHash);

        if ($user && $passwordIsValid) {

            // Record successful login.
            $recordSql = "INSERT INTO login_attempts
                          (email, ip_address, successful)
                          VALUES (:email, :ip_address, TRUE)";

            $recordStmt = $pdo->prepare($recordSql);

            $recordStmt->execute([
                ':email' => $email,
                ':ip_address' => $ipAddress
            ]);

            // Clear earlier failures so they do not count against the next login.
            $clearStmt = $pdo->prepare("DELETE FROM login_attempts
                          WHERE email = :email
                          AND ip_address = :ip_address
                          AND successful = FALSE");

            $clearStmt->execute([
                ':email' => $email,
                ':ip_address' => $ipAddress
            ]);

            // Prevent session fixation.
            session_regenerate_id(true);

            $_SESSION["user_id"] = $user["id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["email"] = $user["email"];
            $_SESSION["role"] = $user["role"];

            $_SESSION["session_version"] = (int) $user["session_version"];

            // Generate a fresh CSRF token.

            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

            // Redirect according to account role.
            if ($user["role"] === "admin") {
                header("Location: admin-dashboard.php");
            } else {
                header("Location: dashboard.php");
            }

            exit;

        } else {

            // Record failed login attempt.
            $recordSql = "INSERT INTO login_attempts
                          (email, ip_address, successful)
                          VALUES (:email, :ip_address, FALSE)";

            $recordStmt = $pdo->prepare($recordSql);

            $recordStmt->execute([
                ':email' => $email,
                ':ip_address' => $ipAddress
            ]);

            $error = "Incorrect email or password.";

            // Occasionally prune old attempt records.
            if (random_int(1, 50) === 1) {
                $pdo->exec("DELETE FROM login_attempts
                            WHERE attempted_at < CURRENT_TIMESTAMP - INTERVAL '1 day'");
            }
        }
    }

} catch (PDOException $e) {

    error_log($e->getMessage());
    $error = "Something went wrong. Please try again.";

} catch (RuntimeException $e) {

    error_log('Login request error: ' . $e->getMessage());
    $error = "Something went wrong. Please try again.";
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

    <title>Login | IRONCORE</title>

    <link rel="stylesheet" href="style.css">
</head>

<body class="auth-page">

    <div class="auth-container">

        <a href="index.php" class="auth-logo">
            IRONCORE<span>.</span>
        </a>

        <div class="auth-card">

            <h1>Member Login</h1>

            <p class="auth-subtitle">
                Welcome back to IRONCORE.
                Sign in to your account.
            </p>

            <?php if ($error): ?>
                <div class="auth-message error">
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, 'UTF-8'); ?>"
                >

                <div class="auth-form-group">
                    <label for="email">Email Address</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                        placeholder="Enter your email"
                        autocomplete="email"
                        required
                    >
                </div>

                <div class="auth-form-group">
                    <label for="password">Password</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >
                </div>

            <p class="auth-forgot-link">
                <a href="forgot-password.php">Forgot Password?</a>
            </p>

                <button type="submit" class="auth-submit">
                    LOGIN
                </button>

            </form>

            <p class="auth-login-link">
                Don't have an account?
                <a href="register.php">Register here</a>
            </p>

            <a href="index.php" class="auth-back-link">
                ← Back to Home
            </a>

        </div>
    </div>

</body>
</html>