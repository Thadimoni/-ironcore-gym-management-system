<?php
require_once __DIR__ . '/auth.php';

// Only administrators can access this dashboard.
if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: dashboard.php");
    exit;
}

// Escape output safely.
function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatDashboardDate($value) {
    if (!is_string($value) || $value === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date('d M Y', $timestamp);
}

try {
    // Total registered members.
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'member'
    ");
    $totalMembers = (int)$stmt->fetchColumn();

    // Active subscriptions.
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM subscriptions
        WHERE status = 'active'
          AND end_date >= CURRENT_DATE
    ");
    $activeSubscriptions = (int)$stmt->fetchColumn();

    // Pending payments.
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM payments
        WHERE status = 'pending'
    ");
    $pendingPayments = (int)$stmt->fetchColumn();

    // Unread contact messages.
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM contact_messages
        WHERE status = 'unread'
    ");
    $unreadMessages = (int)$stmt->fetchColumn();

    // Latest registered members.
    $stmt = $pdo->query("
        SELECT id, full_name, email, created_at, is_active
        FROM users
        WHERE role = 'member'
        ORDER BY created_at DESC
        LIMIT 5
    ");
    $recentMembers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Latest subscriptions.
    $stmt = $pdo->query("
        SELECT
            s.id,
            s.status,
            s.payment_status,
            s.created_at,
            u.full_name,
            mp.plan_name
        FROM subscriptions s
        JOIN users u ON s.user_id = u.id
        JOIN membership_plans mp ON s.plan_id = mp.id
        ORDER BY s.created_at DESC
        LIMIT 5
    ");
    $recentSubscriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Latest payments.
    $stmt = $pdo->query("
        SELECT
            p.amount,
            p.currency,
            p.status,
            p.created_at,
            u.full_name
        FROM payments p
        LEFT JOIN users u ON p.user_id = u.id
        ORDER BY p.created_at DESC
        LIMIT 5
    ");
    $recentPayments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Unable to load the admin dashboard. Please try again.");
}

$adminName = $_SESSION['full_name'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | IRONCORE</title>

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

            <a href="admin-dashboard.php#overview" class="sidebar-link active">
                <span>▦</span> Dashboard
            </a>

            <a href="admin-members.php" class="sidebar-link">
                <span>♙</span> Members
            </a>

            <a href="admin-subscriptions.php" class="sidebar-link">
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

                <?php if ($unreadMessages > 0): ?>
                    <span class="sidebar-count">
                        <?php echo $unreadMessages; ?>
                    </span>
                <?php endif; ?>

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
    <main class="dashboard-main" id="overview">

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
                <strong>Control Panel</strong>
            </div>

            <div class="topbar-user">
                <div class="topbar-avatar">A</div>
                <span><?php echo h($adminName); ?></span>
            </div>
        </header>

        <!-- WELCOME -->
        <section class="dashboard-welcome">
            <div>
                <span class="welcome-label">IRONCORE MANAGEMENT</span>
                <h1>Welcome back, <?php echo h($adminName); ?>.</h1>
                <p>
                    Here's an overview of your gym's activities and performance.
                </p>
            </div>

            <a href="index.php" class="dashboard-primary-btn">
                VIEW WEBSITE →
            </a>
        </section>

        <!-- STATISTICS -->
        <section class="dashboard-stats">

            <div class="stat-card">
                <div class="stat-icon">♙</div>
                <span class="summary-label">TOTAL MEMBERS</span>
                <h2><?php echo number_format($totalMembers); ?></h2>
                <p class="stat-description">Registered member accounts</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">▤</div>
                <span class="summary-label">ACTIVE SUBSCRIPTIONS</span>
                <h2><?php echo number_format($activeSubscriptions); ?></h2>
                <p class="stat-description">Subscriptions marked active</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">₦</div>
                <span class="summary-label">PENDING PAYMENTS</span>
                <h2><?php echo number_format($pendingPayments); ?></h2>
                <p class="stat-description">Payments awaiting processing</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">✉</div>
                <span class="summary-label">UNREAD MESSAGES</span>
                <h2><?php echo number_format($unreadMessages); ?></h2>
                <p class="stat-description">Messages from website visitors</p>
            </div>

        </section>

        <!-- RECENT MEMBERS -->
        <section class="dashboard-section" id="members">

            <div class="section-heading">
                <div>
                    <span class="section-kicker">MEMBER ACTIVITY</span>
                    <h2>Recent Members</h2>
                </div>
            </div>

            <div class="dashboard-table-wrap recent-members-wrap">
                <table class="dashboard-table recent-members-table">
                    <thead>
                        <tr>
                            <th>Member</th>
                            <th>Email Address</th>
                            <th>Date Joined</th>
                            <th>Account Status</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (empty($recentMembers)): ?>
                            <tr class="recent-members-empty">
                                <td colspan="4" class="dashboard-empty">
                                    No members registered yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentMembers as $member): ?>
                                <tr class="recent-member-row">
                                    <td data-label="Member">
                                        <strong><?php echo h($member['full_name']); ?></strong>
                                    </td>

                                    <td data-label="Email Address">
                                        <?php echo h($member['email']); ?>
                                    </td>

                                    <td data-label="Date Joined">
                                        <?php echo h(formatDashboardDate($member['created_at'] ?? null)); ?>
                                    </td>

                                    <td data-label="Account Status">
                                        <span class="status-badge <?php echo $member['is_active'] ? 'status-success' : 'status-danger'; ?>">
                                            <?php echo $member['is_active'] ? 'Active' : 'Inactive'; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- RECENT SUBSCRIPTIONS -->
        <section class="dashboard-section" id="subscriptions">

            <div class="section-heading">
                <div>
                    <span class="section-kicker">MEMBERSHIP ACTIVITY</span>
                    <h2>Recent Subscriptions</h2>
                </div>
            </div>

            <div class="dashboard-table-wrap subscription-table-wrap">
                <table class="dashboard-table subscription-table">
                    <thead>
                        <tr>
                            <th>Member</th>
                            <th>Membership Plan</th>
                            <th>Subscription Status</th>
                            <th>Payment Status</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (empty($recentSubscriptions)): ?>
                            <tr class="subscription-empty-row">
                                <td colspan="4" class="dashboard-empty">
                                    No subscriptions available yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentSubscriptions as $subscription): ?>
                                <tr class="subscription-row">

                                    <td data-label="Member">
                                        <strong>
                                            <?php echo h($subscription['full_name']); ?>
                                        </strong>
                                    </td>

                                    <td data-label="Membership Plan">
                                        <?php echo h($subscription['plan_name']); ?>
                                    </td>

                                    <td data-label="Subscription Status">
                                        <span class="status-badge status-neutral">
                                            <?php echo h(ucfirst($subscription['status'])); ?>
                                        </span>
                                    </td>

                                    <td data-label="Payment Status">
                                        <span class="status-badge <?php echo strtolower($subscription['payment_status']) === 'paid' ? 'status-success' : 'status-pending'; ?>">
                                            <?php echo h(ucfirst($subscription['payment_status'])); ?>
                                        </span>
                                    </td>

                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </section>

        <!-- RECENT PAYMENTS -->
        <section class="dashboard-section" id="payments">
            <div class="section-heading">
                <div>
                    <span class="section-kicker">FINANCIAL MANAGEMENT</span>
                    <h2>Recent Payments</h2>
                </div>

                <a href="admin-payments.php" class="dashboard-primary-btn">
                    VIEW ALL PAYMENTS
                </a>
            </div>

            <div class="dashboard-table-wrap subscription-table-wrap">
                <table class="dashboard-table subscription-table">
                    <thead>
                        <tr>
                            <th>Member</th>
                            <th>Amount</th>
                            <th>Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (empty($recentPayments)): ?>
                            <tr class="subscription-empty-row">
                                <td colspan="4" class="dashboard-empty">
                                    No payments recorded yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentPayments as $payment): ?>
                                <?php
                                $paymentStatus = strtolower(trim($payment['status'] ?? 'unknown'));

                                $paymentClass = match ($paymentStatus) {
                                    'successful', 'paid' => 'status-active',
                                    'pending' => 'status-pending',
                                    'failed' => 'status-inactive',
                                    default => 'status-neutral'
                                };
                                ?>
                                <tr class="subscription-row">

                                    <td data-label="Member">
                                        <strong>
                                            <?php echo h($payment['full_name'] ?? 'Member unavailable'); ?>
                                        </strong>
                                    </td>

                                    <td data-label="Amount">
                                        <?php echo h($payment['currency'] ?: 'NGN'); ?>
                                        <?php echo number_format((float) $payment['amount'], 2); ?>
                                    </td>

                                    <td data-label="Date">
                                        <?php echo h(formatDashboardDate($payment['created_at'] ?? null)); ?>
                                    </td>

                                    <td data-label="Status">
                                        <span class="status-badge <?php echo h($paymentClass); ?>">
                                            <?php echo h(ucfirst($paymentStatus)); ?>
                                        </span>
                                    </td>

                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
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
