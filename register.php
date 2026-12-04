<?php
require_once __DIR__ . '/session.php';
require_once 'database.php';

// Redirect users who are already logged in.
if (isset($_SESSION['user_id'])) {
    if (($_SESSION['role'] ?? 'member') === 'admin') {
        header("Location: admin-dashboard.php");
    } else {
        header("Location: dashboard.php");
    }
    exit;
}

$success = "";
$error = "";

$full_name = "";
$email = "";
$phone = "";

// Generate CSRF token.
if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $sessionToken = $_SESSION['csrf_token'] ?? null;
    $csrfToken = $_POST["csrf_token"] ?? null;
    $fullNameInput = $_POST["full_name"] ?? "";
    $emailInput = $_POST["email"] ?? "";
    $phoneInput = $_POST["phone"] ?? "";
    $passwordInput = $_POST["password"] ?? "";
    $confirmPasswordInput = $_POST["confirm_password"] ?? "";

    if (
        !is_string($sessionToken) ||
        !is_string($csrfToken) ||
        $csrfToken === '' ||
        !hash_equals($sessionToken, $csrfToken)
    ) {
        $error = "Invalid form submission. Please refresh and try again.";

    } elseif (
        !is_string($fullNameInput) ||
        !is_string($emailInput) ||
        !is_string($phoneInput) ||
        !is_string($passwordInput) ||
        !is_string($confirmPasswordInput)
    ) {
        $error = "Please submit valid form values.";

    } else {
        $full_name = trim($fullNameInput);
        $email = strtolower(trim($emailInput));
        $phone = trim($phoneInput);
        $password = $passwordInput;
        $confirm_password = $confirmPasswordInput;

        if (
            empty($full_name) ||
            empty($email) ||
            empty($password) ||
            empty($confirm_password)
        ) {
            $error = "Please complete all required fields.";

        } elseif (mb_strlen($full_name, 'UTF-8') > 100) {
            $error = "Your name is too long.";

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";

        } elseif (mb_strlen($email, 'UTF-8') > 150) {
            $error = "Your email address is too long.";

        } elseif ($phone !== '' && mb_strlen($phone, 'UTF-8') > 20) {
            $error = "Your phone number is too long.";

        } elseif (strlen($password) < 8) {
            $error = "Your password must contain at least 8 characters.";

        } elseif (strlen($password) > 4096) {
            $error = "Your password is too long.";

        } elseif ($password !== $confirm_password) {
            $error = "Your passwords do not match.";

        } else {
            try {
                $password_hash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $sql = "INSERT INTO users
                        (full_name, email, phone, password_hash)
                        VALUES
                        (:full_name, :email, :phone, :password_hash)";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                    ":full_name" => $full_name,
                    ":email" => $email,
                    ":phone" => $phone !== "" ? $phone : null,
                    ":password_hash" => $password_hash
                ]);

                $success = "Account created successfully! You can now log in.";

                $full_name = "";
                $email = "";
                $phone = "";

                // Generate a fresh token after successful registration.
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            } catch (PDOException $e) {

                if ($e->getCode() === "23505") {
                    $error = "This email address is already registered.";
                } else {
                    error_log($e->getMessage());
                    $error = "Something went wrong. Please try again.";
                }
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

    <title>Create Account | IRONCORE</title>

    <link rel="stylesheet" href="style.css">
</head>

<body class="auth-page">

    <div class="auth-container">

        <a href="index.php" class="auth-logo">
            IRONCORE<span>.</span>
        </a>

        <div class="auth-card">

            <h1>Create Your Account</h1>

            <p class="auth-subtitle">
                Join IRONCORE and start your fitness journey.
            </p>

            <?php if ($success): ?>
                <div class="auth-message success">
                    <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
                    <a href="login.php">Go to Login</a>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="auth-message error">
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"
                >

                <div class="auth-form-group">
                    <label for="full_name">Full Name</label>
                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        value="<?php echo htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8'); ?>"
                        placeholder="Enter your full name"
                        maxlength="100"
                        autocomplete="name"
                        required
                    >
                </div>

                <div class="auth-form-group">
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                        placeholder="Enter your email"
                        maxlength="150"
                        autocomplete="email"
                        required
                    >
                </div>

                <div class="auth-form-group">
                    <label for="phone">Phone Number</label>
                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        value="<?php echo htmlspecialchars($phone, ENT_QUOTES, 'UTF-8'); ?>"
                        placeholder="Enter your phone number"
                        maxlength="20"
                        autocomplete="tel"
                    >
                </div>

                <div class="auth-form-group">
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="At least 8 characters"
                        minlength="8"
                        maxlength="4096"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <div class="auth-form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Enter your password again"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <button type="submit" class="auth-submit">
                    CREATE ACCOUNT
                </button>

            </form>

            <p class="auth-login-link">
                Already have an account?
                <a href="login.php">Login here</a>
            </p>

            <a href="index.php" class="auth-back-link">
                ← Back to Home
            </a>

        </div>
    </div>

</body>
</html>
