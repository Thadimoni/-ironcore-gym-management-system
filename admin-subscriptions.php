<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/notify.php';

// Admin-only access.
if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: dashboard.php");
    exit;
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatSubscriptionDate($value) {
    if (!is_string($value) || $value === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date('d M Y', $timestamp);
}

$searchInput = $_GET['search'] ?? '';
$selectedSubscription = null;
$error = '';

if (!is_string($searchInput)) {
    $search = '';
    $error = 'Invalid search input.';
} else {
    $search = trim($searchInput);
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle subscription management actions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $token = $_POST['csrf_token'] ?? '';
    $subscriptionId = filter_input(INPUT_POST, 'subscription_id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';

    if (
        !is_string($sessionToken) ||
        !is_string($token) ||
        !hash_equals($sessionToken, $token)
    ) {
        $error = "Invalid request. Please refresh and try again.";

    } elseif (!$subscriptionId || $subscriptionId < 1) {
        $error = "Invalid subscription selected.";

    } elseif (!in_array($action, ['activate', 'cancel', 'extend'], true)) {
        $error = "Invalid subscription action.";

    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id, user_id, status, payment_status
                FROM subscriptions
                WHERE id = :id
                FOR UPDATE
            ");

            $stmt->execute([':id' => $subscriptionId]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$record) {
                throw new Exception("Subscription not found.");
            }

            if ($action === 'activate') {

                if (strtolower($record['payment_status']) !== 'paid') {
                    throw new Exception("Payment must be verified before activation.");
                }

                $stmt = $pdo->prepare("
                    UPDATE subscriptions
                    SET status = 'active'
                    WHERE id = :id
                ");
                $stmt->execute([':id' => $subscriptionId]);

                createNotification($pdo, (int) $record['user_id'], 'Membership activated',
                    'Your membership has been activated by an administrator.', 'membership');

                $_SESSION['subscription_flash'] = "Subscription activated successfully.";

            } elseif ($action === 'cancel') {

                $stmt = $pdo->prepare("
                    UPDATE subscriptions
                    SET status = 'cancelled'
                    WHERE id = :id
                ");
                $stmt->execute([':id' => $subscriptionId]);

                // Void any payment still waiting on this subscription.
                $stmt = $pdo->prepare("
                    UPDATE payments
                    SET status = 'failed'
                    WHERE subscription_id = :id
                      AND status = 'pending'
                ");
                $stmt->execute([':id' => $subscriptionId]);

                createNotification($pdo, (int) $record['user_id'], 'Membership cancelled',
                    'Your membership has been cancelled. Contact us if you think this is a mistake.', 'membership');

                $_SESSION['subscription_flash'] = "Subscription cancelled successfully.";

            } elseif ($action === 'extend') {

                if (strtolower($record['payment_status']) !== 'paid') {
                    throw new Exception("Payment must be verified before extension.");
                }

                $days = filter_input(INPUT_POST, 'days', FILTER_VALIDATE_INT);

                if (!$days || $days < 1 || $days > 365) {
                    throw new Exception("Enter an extension between 1 and 365 days.");
                }

                $stmt = $pdo->prepare("
                    UPDATE subscriptions
                    SET end_date = GREATEST(end_date, CURRENT_DATE) + CAST(:days AS INTEGER)
                    WHERE id = :id
                ");

                $stmt->execute([
                    ':days' => $days,
                    ':id' => $subscriptionId
                ]);

                createNotification($pdo, (int) $record['user_id'], 'Membership extended',
                    "Your membership has been extended by {$days} days.", 'membership');

                $_SESSION['subscription_flash'] = "Subscription extended by {$days} days.";
            }

            $pdo->commit();

            header("Location: admin-subscriptions.php?view=" . $subscriptionId);
            exit;

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Admin subscription error: ' . $e->getMessage());
            $error = "Unable to update this subscription. Please try again.";

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());
            $error = "Unable to update this subscription. Please try again.";
        }
    }
}

$success = $_SESSION['subscription_flash'] ?? '';
unset($_SESSION['subscription_flash']);

try {
    // Subscription statistics.
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total_subscriptions,
            COUNT(*) FILTER (WHERE status = 'active' AND end_date >= CURRENT_DATE) AS active_subscriptions,
            COUNT(*) FILTER (WHERE payment_status = 'unpaid') AS unpaid_subscriptions
        FROM subscriptions
    ");

    $subscriptionStats = $stmt->fetch(PDO::FETCH_ASSOC);

    // Load subscriptions with member and plan information.
    $sql = "
        SELECT
            s.id,
            s.user_id,
            s.plan_id,
            s.start_date,
            s.end_date,
            s.status,
            s.payment_status,
            s.created_at,
            u.full_name,
            u.email,
            u.phone,
            mp.plan_name,
            mp.price,
            mp.duration_days
        FROM subscriptions s
        LEFT JOIN users u ON s.user_id = u.id
        LEFT JOIN membership_plans mp ON s.plan_id = mp.id
        WHERE 1 = 1
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            AND (
                u.full_name ILIKE :search_name
                OR u.email ILIKE :search_email
                OR mp.plan_name ILIKE :search_plan
            )
        ";

        $searchTerm = '%' . $search . '%';

        $params[':search_name'] = $searchTerm;
        $params[':search_email'] = $searchTerm;
        $params[':search_plan'] = $searchTerm;
    }

    $sql .= " ORDER BY s.created_at DESC, s.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $subscriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Load an individual subscription when requested.
    if (isset($_GET['view'])) {
        $viewId = filter_input(INPUT_GET, 'view', FILTER_VALIDATE_INT);

        if ($viewId && $viewId > 0) {
            $stmt = $pdo->prepare("
                SELECT
                    s.id,
                    s.user_id,
                    s.plan_id,
                    s.start_date,
                    s.end_date,
                    s.status,
                    s.payment_status,
                    s.created_at,
                    u.full_name,
                    u.email,
                    u.phone,
                    mp.plan_name,
                    mp.price,
                    mp.duration_days
                FROM subscriptions s
                LEFT JOIN users u ON s.user_id = u.id
                LEFT JOIN membership_plans mp ON s.plan_id = mp.id
                WHERE s.id = :id
            ");

            $stmt->execute([':id' => $viewId]);
            $selectedSubscription = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    }

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Unable to load subscription records. Please try again.");
}

$adminName = $_SESSION['full_name'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Subscription Management | IRONCORE Admin</title>

    <link rel="stylesheet" href="style.css">
</head>

<body class="member-dashboard admin-dashboard">

<div class="dashboard-layout">

    <!-- SIDEBAR -->
    <aside class="dashboard-sidebar" id="admin-sidebar">

        <a href="index.php" class="dashboard-brand">
            IRON<span>CORE</span>.
        </a>

        <div class="sidebar-member">
            <div class="sidebar-avatar">A</div>

            <div>
                <strong><?php echo h($adminName); ?></strong>
                <span>Administrator</span>
            </div>
        </div>

        <p class="sidebar-label">ADMIN MENU</p>

        <nav class="sidebar-nav">

                <a href="admin-dashboard.php" class="sidebar-link">
                    <span>▦</span> Dashboard
                </a>

                <a href="admin-members.php" class="sidebar-link">
                    <span>♙</span> Members
                </a>

                <a href="admin-subscriptions.php" class="sidebar-link active">
                    <span>▤</span> Subscriptions
                </a>

                <a href="admin-payments.php" class="sidebar-link">
                    <span>₦</span> Payments
                </a>

                <a href="admin-classes.php" class="sidebar-link">
                    <span>▣</span> Classes
                </a>

                <a href="admin-schedules.php" class="sidebar-link">
                    <span>◷</span> Schedules
                </a>

                <a href="admin-messages.php" class="sidebar-link">
                    <span>✉</span> Messages
                </a>

            </nav>

        <div class="sidebar-bottom">

            <a href="index.php" class="sidebar-link">
                <span>↗</span> Visit Website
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

    <!-- MAIN CONTENT -->
    <main class="dashboard-main">

        <header class="dashboard-topbar">

            <button
                type="button"
                class="sidebar-toggle"
                id="sidebar-toggle"
                aria-label="Toggle sidebar"
            >
                ☰
            </button>

            <div>
                <span class="topbar-label">ADMINISTRATION</span>
                <strong>Subscription Management</strong>
            </div>

            <div class="topbar-user">
                <div class="topbar-avatar">A</div>
                <span><?php echo h($adminName); ?></span>
            </div>

        </header>

        <!-- WELCOME -->
        <section class="dashboard-welcome">

            <div>
                <span class="welcome-label">SUBSCRIPTION MANAGEMENT</span>
                <h1>Member Subscriptions</h1>
                <p>Monitor membership plans, subscription periods and payment statuses.</p>
            </div>

        </section>


        <!-- ACTION MESSAGES -->

            <?php if ($success): ?>
                <div class="admin-alert success">
                    <?php echo h($success); ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="admin-alert error">
                    <?php echo h($error); ?>
                </div>
            <?php endif; ?>

        <!-- STATISTICS -->
        <section class="dashboard-stats">

            <div class="stat-card">
                <div class="stat-icon">▤</div>
                <span class="summary-label">TOTAL SUBSCRIPTIONS</span>
                <h2><?php echo number_format((int)$subscriptionStats['total_subscriptions']); ?></h2>
                <p class="stat-description">All subscription records</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">✓</div>
                <span class="summary-label">ACTIVE SUBSCRIPTIONS</span>
                <h2><?php echo number_format((int)$subscriptionStats['active_subscriptions']); ?></h2>
                <p class="stat-description">Currently active subscriptions</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">₦</div>
                <span class="summary-label">UNPAID SUBSCRIPTIONS</span>
                <h2><?php echo number_format((int)$subscriptionStats['unpaid_subscriptions']); ?></h2>
                <p class="stat-description">Awaiting payment</p>
            </div>

        </section>

        <!-- SUBSCRIPTION DETAILS -->
        <?php if ($selectedSubscription): ?>

            <section class="dashboard-section">

                <div class="section-heading">

                    <div>
                        <span class="section-kicker">SUBSCRIPTION INFORMATION</span>
                        <h2>Subscription #<?php echo (int)$selectedSubscription['id']; ?></h2>
                    </div>

                    <a href="admin-subscriptions.php" class="message-back-link">
                        ← Back to Subscriptions
                    </a>

                </div>

                <div class="member-detail-card">

                    <div class="member-detail-avatar">
                        <?php
                        echo h(strtoupper(substr(
                            $selectedSubscription['full_name'] ?? 'M',
                            0,
                            1
                        )));
                        ?>
                    </div>

                    <div class="member-detail-info">

                        <h3><?php echo h($selectedSubscription['full_name'] ?? 'Member unavailable'); ?></h3>

                        <p>
                            <strong>Email:</strong>
                            <?php echo h($selectedSubscription['email'] ?? '—'); ?>
                        </p>

                        <p>
                            <strong>Phone:</strong>
                            <?php echo h($selectedSubscription['phone'] ?? '—'); ?>
                        </p>

                        <p>
                            <strong>Membership Plan:</strong>
                            <?php echo h($selectedSubscription['plan_name'] ?? 'Plan unavailable'); ?>
                        </p>

                        <p>
                            <strong>Plan Price:</strong>
                            ₦<?php echo number_format((float)($selectedSubscription['price'] ?? 0), 2); ?>
                        </p>

                        <p>
                            <strong>Duration:</strong>
                            <?php echo (int)($selectedSubscription['duration_days'] ?? 0); ?> days
                        </p>

                        <p>
                            <strong>Start Date:</strong>
                            <?php echo h(date('d M Y', strtotime($selectedSubscription['start_date']))); ?>
                        </p>

                        <p>
                            <strong>End Date:</strong>
                            <?php echo h(date('d M Y', strtotime($selectedSubscription['end_date']))); ?>
                        </p>

                        <p>
                            <strong>Subscription Status:</strong>
                            <span class="status-badge status-neutral">
                                <?php echo h(ucfirst($selectedSubscription['status'])); ?>
                            </span>
                        </p>

                        <p>
                            <strong>Payment Status:</strong>
                            <span class="status-badge <?php echo strtolower($selectedSubscription['payment_status']) === 'paid' ? 'status-success' : 'status-danger'; ?>">
                                <?php echo h(ucfirst($selectedSubscription['payment_status'])); ?>
                            </span>
                        </p>

                        <p>
                            <strong>Created:</strong>
                            <?php echo h(formatSubscriptionDate($selectedSubscription['created_at'] ?? null)); ?>
                        </p>

                    </div>

                </div>

        </section>

            <!-- MANAGE SUBSCRIPTION -->
        <section class="dashboard-section">

                <div class="section-heading">
                    <div>
                        <span class="section-kicker">ADMINISTRATION</span>
                        <h2>Manage Subscription</h2>
                    </div>
                </div>

                <form class="subscription-manage-form" method="POST" action="admin-subscriptions.php?view=<?php echo (int)$selectedSubscription['id']; ?>">

                    <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">

                    <input type="hidden" name="subscription_id" value="<?php echo (int)$selectedSubscription['id']; ?>">

                <button type="submit" name="action" value="activate">
                    Activate Subscription
                </button>

                <button
                    type="submit"
                    name="action"
                    value="cancel"
                    onclick="return confirm('Are you sure you want to cancel this subscription?');"
                >
                    Cancel Subscription
                </button>

            <div class="subscription-extend-group">

       <div class="subscription-extend-field">
        <label for="days">Extend by (days)</label>

        <input
            type="number"
            name="days"
            id="days"
            min="1"
            max="365"
            value="30"
            required
        >
    </div>

    <button type="submit" name="action" value="extend">
        Extend Subscription
    </button>

</div>

            </form>


        </section>

        <?php elseif (isset($_GET['view'])): ?>

            <div class="admin-alert error">
                The selected subscription could not be found.
            </div>

        <?php endif; ?>


        <!-- SEARCH AND SUBSCRIPTION DIRECTORY -->
        <section class="dashboard-section">

            <div class="section-heading">

                <div>
                    <span class="section-kicker">SUBSCRIPTION DIRECTORY</span>
                    <h2>All Subscriptions</h2>
                </div>

            </div>

            <form method="GET" action="admin-subscriptions.php" class="member-search-form">

                <input
                    type="search"
                    name="search"
                    placeholder="Search member or membership plan..."
                    value="<?php echo h($search); ?>"
                >

                <button type="submit">SEARCH</button>

                <?php if ($search !== ''): ?>
                    <a href="admin-subscriptions.php">CLEAR</a>
                <?php endif; ?>

            </form>

            <div class="dashboard-table-wrap">

                <table class="dashboard-table">

                    <thead>
                        <tr>
                            <th>Member</th>
                            <th>Membership Plan</th>
                            <th>Amount</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Subscription</th>
                            <th>Payment</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($subscriptions)): ?>

                            <tr>
                                <td colspan="8" class="dashboard-empty">
                                    <?php echo $search !== ''
                                        ? 'No subscriptions matched your search.'
                                        : 'No subscription records found.'; ?>
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($subscriptions as $subscription): ?>

                                <tr>

                                    <td>
                                        <strong><?php echo h($subscription['full_name'] ?? 'Member unavailable'); ?></strong>
                                    </td>

                                    <td>
                                        <?php echo h($subscription['plan_name'] ?? 'Plan unavailable'); ?>
                                    </td>

                                    <td>
                                        ₦<?php echo number_format((float)($subscription['price'] ?? 0), 2); ?>
                                    </td>

                                    <td>
                                        <?php echo h(date('d M Y', strtotime($subscription['start_date']))); ?>
                                    </td>

                                    <td>
                                        <?php echo h(date('d M Y', strtotime($subscription['end_date']))); ?>
                                    </td>

                                    <td>
                                        <span class="status-badge status-neutral">
                                            <?php echo h(ucfirst($subscription['status'])); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="status-badge <?php echo strtolower($subscription['payment_status']) === 'paid' ? 'status-success' : 'status-danger'; ?>">
                                            <?php echo h(ucfirst($subscription['payment_status'])); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a
                                            href="admin-subscriptions.php?view=<?php echo (int)$subscription['id']; ?><?php echo $search !== '' ? '&search=' . urlencode($search) : ''; ?>"
                                            class="message-view-link"
                                        >
                                            VIEW DETAILS →
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <p class="member-result-count">
                Showing <?php echo count($subscriptions); ?> subscription(s).
            </p>

        </section>

        <footer class="dashboard-footer">
            © 2026 IRONCORE FITNESS. Admin Control Panel.
        </footer>

    </main>

</div>

<script>
const sidebar = document.getElementById('admin-sidebar');
const toggle = document.getElementById('sidebar-toggle');

if (sidebar && toggle) {
    toggle.addEventListener('click', () => {
        sidebar.classList.toggle('sidebar-open');
    });

    document.querySelectorAll('.sidebar-nav a').forEach(link => {
        link.addEventListener('click', () => {
            sidebar.classList.remove('sidebar-open');
        });
    });
}
</script>

</body>
</html>
