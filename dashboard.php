<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

// Only members can access this dashboard.
if (($_SESSION["role"] ?? "") !== "member") {
    header("Location: admin-dashboard.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Booking flash message
$bookingMessage = $_SESSION['booking_message'] ?? '';
$bookingMessageType = $_SESSION['booking_message_type'] ?? '';

unset(
    $_SESSION['booking_message'],
    $_SESSION['booking_message_type']
);

try {
    // Get member details
    $stmt = $pdo->prepare(
        "SELECT id, full_name, email, phone, role, is_active, created_at
         FROM users
         WHERE id = :id
         LIMIT 1"
    );

    $stmt->execute([":id" => $userId]);
    $member = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$member || !$member["is_active"]) {
        session_unset();
        session_destroy();
        header("Location: login.php");
        exit;
    }

    // Get latest membership
    $stmt = $pdo->prepare(
        "SELECT
            s.id,
            s.start_date,
            s.end_date,
            s.status,
            s.payment_status,
            mp.plan_name,
            mp.price,
            mp.duration_days
         FROM subscriptions s
         JOIN membership_plans mp ON mp.id = s.plan_id
         WHERE s.user_id = :user_id
         ORDER BY s.created_at DESC, s.id DESC
         LIMIT 1"
    );

    $stmt->execute([":user_id" => $userId]);
    $membership = $stmt->fetch(PDO::FETCH_ASSOC);

    // An active subscription past its end date is expired.
    if (
        $membership &&
        strtolower((string) $membership["status"]) === "active" &&
        $membership["end_date"] < date("Y-m-d")
    ) {
        $membership["status"] = "expired";
    }

    // Count upcoming bookings
    $bookingCountStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM bookings b
    INNER JOIN class_schedules cs
        ON cs.id = b.schedule_id
    WHERE b.user_id = :user_id
      AND LOWER(b.status) = 'booked'
      AND LOWER(cs.status) = 'scheduled'
      AND (
          cs.schedule_date + cs.start_time
      ) > CURRENT_TIMESTAMP
");

    $bookingCountStmt->execute([
        ':user_id' => $userId
    ]);

    $bookingCount = (int) $bookingCountStmt->fetchColumn();

    // Get recent bookings and cancellation eligibility
    $stmt = $pdo->prepare(
        "SELECT
            b.id,
            b.status,
            b.booked_at,
            cs.schedule_date,
            cs.start_time,
            cs.end_time,
            cs.status AS schedule_status,
            fc.class_name,
            CASE
                WHEN b.status = 'booked'
                 AND cs.status = 'scheduled'
                 AND (cs.schedule_date + cs.start_time) > CURRENT_TIMESTAMP
                THEN TRUE
                ELSE FALSE
            END AS can_cancel
         FROM bookings b
         JOIN class_schedules cs ON cs.id = b.schedule_id
         JOIN fitness_classes fc ON fc.id = cs.class_id
         WHERE b.user_id = :user_id
         ORDER BY cs.schedule_date DESC, cs.start_time DESC
         LIMIT 5"
    );

    $stmt->execute([":user_id" => $userId]);
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Count payments
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM payments
         WHERE user_id = :user_id"
    );

    $stmt->execute([":user_id" => $userId]);
    $paymentCount = (int) $stmt->fetchColumn();

// Get recent payments
$stmt = $pdo->prepare(
    "SELECT
        p.id AS payment_id,
        p.subscription_id,
        p.amount,
        p.currency,
        p.status,
        p.payment_method,
        p.payment_type,
        p.plan_id,
        p.target_plan_id,
        p.created_at,

        original_plan.plan_name,
        target_plan.plan_name AS target_plan_name,

        s.status AS subscription_status,
        s.payment_status AS subscription_payment_status,
        s.end_date

    FROM payments p

    LEFT JOIN subscriptions s
        ON s.id = p.subscription_id

    LEFT JOIN membership_plans original_plan
        ON original_plan.id = p.plan_id

    LEFT JOIN membership_plans target_plan
        ON target_plan.id = p.target_plan_id

    WHERE p.user_id = :user_id

    ORDER BY p.created_at DESC, p.id DESC
    LIMIT 5"
);

$stmt->execute([":user_id" => $userId]);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Count unread notifications
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM notifications
         WHERE user_id = :user_id
         AND is_read = FALSE"
    );

    $stmt->execute([":user_id" => $userId]);
    $unreadCount = (int) $stmt->fetchColumn();

    // Get recent notifications
    $stmt = $pdo->prepare(
        "SELECT
            title,
            message,
            notification_type,
            is_read,
            created_at
         FROM notifications
         WHERE user_id = :user_id
         ORDER BY created_at DESC
         LIMIT 5"
    );

    $stmt->execute([":user_id" => $userId]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Unable to load your dashboard. Please try again later.");
}

$firstName = explode(" ", trim($member["full_name"]))[0];

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatDate($date): string
{
    return $date ? date("M d, Y", strtotime($date)) : "—";
}

function formatTime($time): string
{
    return $time ? date("g:i A", strtotime($time)) : "—";
}

function statusClass($status): string
{
    $status = strtolower((string) $status);

    if (in_array($status, [
        "active",
        "paid",
        "successful",
        "confirmed",
        "completed"
    ], true)) {
        return "status-success";
    }

    if (in_array($status, [
        "pending",
        "unpaid",
        "unread"
    ], true)) {
        return "status-pending";
    }

    if (in_array($status, [
        "cancelled",
        "canceled",
        "failed",
        "expired"
    ], true)) {
        return "status-danger";
    }

    return "status-neutral";
}

$membershipStatus = $membership["status"] ?? "No membership";
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Member Dashboard | IRONCORE</title>

    <link rel="stylesheet" href="style.css">
</head>

<body class="member-dashboard">

<div class="dashboard-layout">

    <aside class="dashboard-sidebar" id="dashboard-sidebar">

        <a href="index.php" class="dashboard-brand">
            IRON<span>CORE</span>.
        </a>

        <div class="sidebar-member">
            <div class="sidebar-avatar">
                <?php echo strtoupper(substr($firstName, 0, 1)); ?>
            </div>

            <div>
                <strong><?php echo h($firstName); ?></strong>
                <span>IRONCORE MEMBER</span>
            </div>
        </div>

        <p class="sidebar-label">MAIN MENU</p>

        <nav class="sidebar-nav">

            <a href="#overview" class="sidebar-link active">
                <span>▪</span> Dashboard
            </a>

            <a href="#membership" class="sidebar-link">
                <span>♛</span> My Membership
            </a>

            <a href="#bookings" class="sidebar-link">
                <span>▣</span> Class Bookings
            </a>

            <a href="#payments" class="sidebar-link">
                <span>₦</span> Payments
            </a>

            <a href="#notifications" class="sidebar-link">
                <span>♧</span> Notifications

                <?php if ($unreadCount > 0): ?>
                    <span class="sidebar-count">
                        <?php echo $unreadCount; ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="#profile" class="sidebar-link">
                <span>◎</span> My Profile
            </a>

        </nav>

        <div class="sidebar-bottom">

            <a href="index.php" class="sidebar-link">
                <span>↖</span> Visit Website
            </a>

                <form method="POST" action="logout.php">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"
                    >

                    <button type="submit" class="sidebar-link sidebar-logout">
                        <span>⇥</span> Log Out
                    </button>
                </form>

        </div>

    </aside>

    <main class="dashboard-main" id="overview">

        <header class="dashboard-topbar">

            <button
                class="sidebar-toggle"
                id="sidebar-toggle"
                type="button"
                aria-label="Toggle sidebar"
                aria-expanded="false"
            >
                ☰
            </button>

            <div>
                <span class="topbar-label">MEMBER PORTAL</span>
                <h2>Dashboard</h2>
            </div>

            <div class="topbar-user">
                <span class="topbar-avatar">
                    <?php echo strtoupper(substr($firstName, 0, 1)); ?>
                </span>

                <span><?php echo h($firstName); ?></span>
            </div>

        </header>

        <section class="dashboard-welcome">

            <div>
                <span class="welcome-label">YOUR FITNESS JOURNEY</span>

                <h1>Welcome back, <?php echo h($firstName); ?>!</h1>

                <p>
                    Stay focused, stay disciplined, and keep getting stronger.
                </p>
            </div>

            <a href="programs.php" class="dashboard-primary-btn">
                EXPLORE PROGRAMS →
            </a>

        </section>

        <section class="dashboard-stats">

            <div class="stat-card">
                <span class="stat-icon">♛</span>
                <p>MY MEMBERSHIP</p>

                <h3>
                    <?php
                    echo $membership
                        ? h($membership["plan_name"])
                        : "None";
                    ?>
                </h3>

                <span class="stat-description">
                    <?php echo h(ucfirst($membershipStatus)); ?>
                </span>
            </div>

            <div class="stat-card">
                <span class="stat-icon">▣</span>
                <p>UPCOMING BOOKINGS</p>

                <h3><?php echo $bookingCount; ?></h3>

                <span class="stat-description">
                    Scheduled classes
                </span>
            </div>

            <div class="stat-card">
                <span class="stat-icon">₦</span>
                <p>PAYMENT RECORDS</p>

                <h3><?php echo $paymentCount; ?></h3>

                <span class="stat-description">
                    Transactions recorded
                </span>
            </div>

            <div class="stat-card">
                <span class="stat-icon">♧</span>
                <p>UNREAD NOTIFICATIONS</p>

                <h3><?php echo $unreadCount; ?></h3>

                <span class="stat-description">
                    New updates
                </span>
            </div>

        </section>

        <!-- MEMBERSHIP SECTION -->
        <section class="dashboard-section" id="membership">

            <div class="section-heading">

                <div>
                    <span class="section-kicker">YOUR PLAN</span>
                    <h2>My Membership</h2>
                </div>

                <a href="membership.php">View plans →</a>

            </div>

            <?php if ($membership): ?>

                <div class="membership-summary-card">

                    <div>
                        <span class="summary-label">CURRENT PLAN</span>

                        <h3>
                            <?php echo h($membership["plan_name"]); ?>
                        </h3>

                        <p>
                            ₦<?php echo number_format((float) $membership["price"], 2); ?>
                            / <?php echo (int) $membership["duration_days"]; ?> days
                        </p>
                    </div>

                    <div class="membership-summary-details">

                        <div>
                            <span>Subscription status</span>

                            <strong class="<?php echo statusClass($membership["status"]); ?>">
                                <?php echo h(ucfirst($membership["status"])); ?>
                            </strong>
                        </div>

                        <div>
                            <span>Payment status</span>

                            <strong class="<?php echo statusClass($membership["payment_status"]); ?>">
                                <?php echo h(ucfirst($membership["payment_status"])); ?>
                            </strong>
                        </div>

                        <div>
                            <span>Start date</span>

                            <strong>
                                <?php echo formatDate($membership["start_date"]); ?>
                            </strong>
                        </div>

                        <div>
                            <span>End date</span>

                            <strong>
                                <?php echo formatDate($membership["end_date"]); ?>
                            </strong>
                        </div>

                    </div>

                </div>

            <?php else: ?>

                <div class="dashboard-empty">
                    <p>You haven't selected a membership plan yet.</p>

                    <a href="membership.php" class="dashboard-primary-btn">
                        EXPLORE MEMBERSHIPS →
                    </a>
                </div>

            <?php endif; ?>

        </section>

        <!-- CLASS BOOKINGS SECTION -->
            <section class="dashboard-section" id="bookings">

                <div class="section-heading">
                    <div>
                        <span class="section-kicker">STAY CONSISTENT</span>
                        <h2>Recent Class Bookings</h2>
                    </div>

                    <a href="programs.php">Explore programs →</a>
                </div>

                <?php if ($bookingMessage): ?>
                    <div class="auth-message <?php echo h($bookingMessageType); ?>">
                        <?php echo h($bookingMessage); ?>
                    </div>
                <?php endif; ?>

                <?php if ($bookings): ?>

                    <div class="dashboard-table-wrap booking-table-wrap">

                        <table class="dashboard-table booking-table">

                            <thead>
                                <tr>
                                    <th>CLASS</th>
                                    <th>DATE</th>
                                    <th>TIME</th>
                                    <th>STATUS</th>
                                    <th>ACTION</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($bookings as $booking): ?>

                                    <tr>

                                        <td data-label="CLASS">
                                            <?php echo h($booking["class_name"]); ?>
                                        </td>

                                        <td data-label="DATE">
                                            <?php echo formatDate($booking["schedule_date"]); ?>
                                        </td>

                                        <td data-label="TIME">
                                            <?php echo formatTime($booking["start_time"]); ?>
                                        </td>

                                        <td data-label="STATUS">
                                            <span class="status-badge <?php echo statusClass($booking["status"]); ?>">
                                                <?php echo h(ucfirst($booking["status"])); ?>
                                            </span>
                                        </td>

                                        <td data-label="ACTION">

                                            <?php
                                            $canCancel = in_array(
                                                $booking['can_cancel'],
                                                [true, 't', '1', 1],
                                                true
                                            );
                                            ?>

                                            <?php if ($canCancel): ?>

                                                <form
                                                    action="cancel-booking.php"
                                                    method="POST"
                                                    onsubmit="return confirm('Are you sure you want to cancel this class booking?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?php echo h($_SESSION['csrf_token']); ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="booking_id"
                                                        value="<?php echo (int) $booking['id']; ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="cancel-booking-btn"
                                                    >
                                                        CANCEL BOOKING
                                                    </button>

                                                </form>

                                            <?php else: ?>

                                                &mdash;

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="dashboard-empty">
                        <p>You don't have any class bookings yet.</p>

                        <a href="programs.php">
                            Explore our programs →
                        </a>
                    </div>

                <?php endif; ?>

            </section>

        <!-- PAYMENTS SECTION -->
        <section class="dashboard-section" id="payments">

            <div class="section-heading">

                <div>
                    <span class="section-kicker">TRANSACTION HISTORY</span>
                    <h2>Recent Payments</h2>
                </div>

            </div>

            <?php if ($payments): ?>

                <div class="dashboard-table-wrap">

                    <table class="dashboard-table">

                        <thead>
                            <tr>
                                <th>MEMBERSHIP</th>
                                <th>AMOUNT</th>
                                <th>DATE</th>
                                <th>STATUS</th>
                                <th>ACTION</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($payments as $payment): ?>

                                <tr>

                                    <td>
                                            <?php
                                            $displayPaymentPlan = (
                                                ($payment['payment_type'] ?? '') === 'upgrade'
                                            )
                                                ? ($payment['target_plan_name'] ?? 'Upgrade')
                                                : ($payment['plan_name'] ?? 'Payment');

                                            echo h($displayPaymentPlan);
                                            ?>
                                        </td>

                                    <td>
                                        <?php echo h($payment["currency"]); ?>

                                        <?php echo number_format((float) $payment["amount"], 2); ?>
                                    </td>

                                    <td>
                                        <?php echo formatDate($payment["created_at"]); ?>
                                    </td>

                                    <td>
                                        <span class="status-badge <?php echo statusClass($payment["status"]); ?>">
                                            <?php echo h(ucfirst($payment["status"])); ?>
                                        </span>
                                    </td>

                                    <td>

                                      <?php
                                                    $canRetrySubscription = (
                                                        ($payment['payment_type'] ?? '') === 'subscription' &&
                                                        strtolower($payment['subscription_status'] ?? '') === 'pending' &&
                                                        strtolower($payment['subscription_payment_status'] ?? '') === 'unpaid'
                                                    );

                                                    $canRetryUpgrade = (
                                                        ($payment['payment_type'] ?? '') === 'upgrade' &&
                                                        !empty($payment['target_plan_id']) &&
                                                        strtolower($payment['subscription_status'] ?? '') === 'active' &&
                                                        strtolower($payment['subscription_payment_status'] ?? '') === 'paid' &&
                                                        !empty($payment['end_date']) &&
                                                        $payment['end_date'] >= date('Y-m-d')
                                                    );
                                                    ?>

                                                    <?php if (
                                                        strtolower($payment['status']) === 'failed' &&
                                                        ($canRetrySubscription || $canRetryUpgrade)
                                                    ): ?>

                                            <form action="retry-payment.php" method="POST">

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?php echo h($_SESSION['csrf_token']); ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="payment_id"
                                                    value="<?php echo (int) $payment["payment_id"]; ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="retry-payment-btn"
                                                >
                                                    RETRY PAYMENT
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            &mdash;

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="dashboard-empty">
                    <p>No payment records are available yet.</p>
                </div>

            <?php endif; ?>

        </section>

        <!-- NOTIFICATIONS SECTION -->
        <section class="dashboard-section" id="notifications">

            <div class="section-heading">

                <div>
                    <span class="section-kicker">STAY UPDATED</span>
                    <h2>Recent Notifications</h2>
                </div>

                <?php if ($unreadCount > 0): ?>
                    <form action="mark-notifications-read.php" method="POST">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo h($_SESSION['csrf_token']); ?>"
                        >
                        <button type="submit" class="retry-payment-btn">
                            MARK ALL AS READ
                        </button>
                    </form>
                <?php endif; ?>

            </div>

            <?php if ($notifications): ?>

                <div class="notification-list">

                    <?php foreach ($notifications as $notification): ?>

                        <article class="notification-item <?php echo !$notification["is_read"] ? "notification-unread" : ""; ?>">

                            <div class="notification-dot"></div>

                            <div class="notification-content">

                                <div class="notification-title-row">

                                    <h3>
                                        <?php echo h($notification["title"]); ?>
                                    </h3>

                                    <?php if (!$notification["is_read"]): ?>
                                        <span class="unread-label">NEW</span>
                                    <?php endif; ?>

                                </div>

                                <p>
                                    <?php echo h($notification["message"]); ?>
                                </p>

                                <span>
                                    <?php echo formatDate($notification["created_at"]); ?>
                                </span>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="dashboard-empty">
                    <p>You're all caught up. No notifications yet.</p>
                </div>

            <?php endif; ?>

        </section>

        <!-- PROFILE SECTION -->
        <section class="dashboard-section" id="profile">

            <div class="section-heading">

                <div>
                    <span class="section-kicker">ACCOUNT INFORMATION</span>
                    <h2>My Profile</h2>
                </div>

            </div>

            <div class="profile-summary">

                <div class="profile-summary-item">
                    <span>Full Name</span>
                    <strong>
                        <?php echo h($member["full_name"]); ?>
                    </strong>
                </div>

                <div class="profile-summary-item">
                    <span>Email Address</span>
                    <strong>
                        <?php echo h($member["email"]); ?>
                    </strong>
                </div>

                <div class="profile-summary-item">
                    <span>Phone Number</span>
                    <strong>
                        <?php echo h($member["phone"] ?: "Not provided"); ?>
                    </strong>
                </div>

                <div class="profile-summary-item">
                    <span>Member Since</span>
                    <strong>
                        <?php echo formatDate($member["created_at"]); ?>
                    </strong>
                </div>

                <div class="profile-summary-item">
                    <span>Account Status</span>
                    <strong class="status-success">
                        <?php echo $member["is_active"] ? "Active" : "Inactive"; ?>
                    </strong>
                </div>

            </div>

        </section>

        <footer class="dashboard-footer">

            <p>
                © <?php echo date("Y"); ?> IRONCORE FITNESS. All rights reserved.
            </p>

            <a href="index.php">Back to website ↑</a>

        </footer>

    </main>

</div>

<script>
const sidebar = document.getElementById("dashboard-sidebar");
const toggle = document.getElementById("sidebar-toggle");

toggle.addEventListener("click", function () {
    const isOpen = sidebar.classList.toggle("sidebar-open");

    toggle.setAttribute(
        "aria-expanded",
        isOpen ? "true" : "false"
    );
});

// Close the mobile sidebar after selecting a navigation link.
document.querySelectorAll(".sidebar-link[href^='#']").forEach(link => {
    link.addEventListener("click", function () {
        sidebar.classList.remove("sidebar-open");

        toggle.setAttribute("aria-expanded", "false");
    });
});
</script>

</body>
</html>
