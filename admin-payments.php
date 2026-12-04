<?php

require_once __DIR__ . '/auth.php';

// Admin-only access.
if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: dashboard.php");
    exit;
}

// Admin information.
$adminName = $_SESSION['full_name'] ?? 'Administrator';

// Safe output helper.
function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Initialize variables.
$success = '';
$error = '';
$searchInput = $_GET['search'] ?? '';

if (!is_string($searchInput)) {
    $search = '';
    $error = 'Invalid search input.';
} else {
    $search = trim($searchInput);
}

$stats = [
    'total_payments' => 0,
    'total_paid' => 0,
    'pending_payments' => 0,
    'failed_payments' => 0
];

$payments = [];

try {

    // =========================================
    // PAYMENT STATISTICS
    // =========================================

    $statsQuery = $pdo->query("
        SELECT
            COUNT(*) AS total_payments,

            COALESCE(
                SUM(
                    CASE
                        WHEN LOWER(status) IN ('successful', 'paid')
                        THEN amount
                        ELSE 0
                    END
                ), 0
            ) AS total_paid,

            COUNT(*) FILTER (
                WHERE LOWER(status) = 'pending'
            ) AS pending_payments,

            COUNT(*) FILTER (
                WHERE LOWER(status) = 'failed'
            ) AS failed_payments

        FROM payments
    ");

    $stats = $statsQuery->fetch(PDO::FETCH_ASSOC);


    // =========================================
    // LOAD PAYMENT RECORDS
    // =========================================

    $sql = "
        SELECT
            p.id,
            p.user_id,
            p.subscription_id,
            p.amount,
            p.currency,
            p.payment_method,
            p.transaction_reference,
            p.status,
            p.paid_at,
            p.created_at,
            u.full_name,
            u.email

        FROM payments p

        LEFT JOIN users u
            ON p.user_id = u.id
    ";

    $params = [];

    if ($search !== '') {

        $sql .= "
            WHERE
                u.full_name ILIKE :search_name
                OR p.transaction_reference ILIKE :search_reference
        ";

        $searchValue = '%' . $search . '%';

        $params[':search_name'] = $searchValue;
        $params[':search_reference'] = $searchValue;
    }

    $sql .= " ORDER BY p.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());

    $error = "Unable to load payment records.";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Payment Management | IRONCORE Admin</title>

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

            <a href="admin-subscriptions.php" class="sidebar-link">
                <span>▤</span> Subscriptions
            </a>

            <a href="admin-payments.php" class="sidebar-link active">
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

        <!-- TOPBAR -->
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
                <strong>Payment Management</strong>
            </div>

            <div class="topbar-user">
                <div class="topbar-avatar">A</div>
                <span><?php echo h($adminName); ?></span>
            </div>

        </header>


        <!-- WELCOME -->
        <section class="dashboard-welcome">

            <div>

                <span class="welcome-label">
                    PAYMENT MANAGEMENT
                </span>

                <h1>Payment Management</h1>

                <p>
                    Monitor, review and manage IRONCORE member payments.
                </p>

            </div>

        </section>


        <!-- ALERTS -->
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


        <!-- PAYMENT STATISTICS -->
        <section class="dashboard-stats">

            <div class="stat-card">

                <div class="stat-icon">₦</div>

                <span class="summary-label">
                    TOTAL PAYMENTS
                </span>

                <h2>
                    <?php echo number_format((int)$stats['total_payments']); ?>
                </h2>

                <p class="stat-description">
                    All recorded transactions
                </p>

            </div>


            <div class="stat-card">

                <div class="stat-icon">✓</div>

                <span class="summary-label">
                    TOTAL AMOUNT PAID
                </span>

                <h2>
                    ₦<?php echo number_format((float)$stats['total_paid'], 2); ?>
                </h2>

                <p class="stat-description">
                    Successfully paid amount
                </p>

            </div>


            <div class="stat-card">

                <div class="stat-icon">●</div>

                <span class="summary-label">
                    PENDING PAYMENTS
                </span>

                <h2>
                    <?php echo number_format((int)$stats['pending_payments']); ?>
                </h2>

                <p class="stat-description">
                    Awaiting payment confirmation
                </p>

            </div>


            <div class="stat-card">

                <div class="stat-icon">!</div>

                <span class="summary-label">
                    FAILED PAYMENTS
                </span>

                <h2>
                    <?php echo number_format((int)$stats['failed_payments']); ?>
                </h2>

                <p class="stat-description">
                    Unsuccessful transactions
                </p>

            </div>

        </section>


        <!-- PAYMENT RECORDS -->
        <section class="dashboard-section">

            <div class="section-heading">

                <div>
                    <span class="section-kicker">
                        TRANSACTION HISTORY
                    </span>

                    <h2>All Payments</h2>
                </div>

            </div>


            <!-- SEARCH -->
            <form
                method="GET"
                action="admin-payments.php"
                class="member-search-form"
            >

                <input
                    type="search"
                    name="search"
                    placeholder="Search by member name or transaction reference..."
                    value="<?php echo h($search); ?>"
                >

                <button type="submit">
                    SEARCH
                </button>

                <?php if ($search !== ''): ?>

                    <a href="admin-payments.php">
                        CLEAR
                    </a>

                <?php endif; ?>

            </form>


            <!-- PAYMENTS TABLE -->

            <!-- PAYMENTS TABLE -->
            <div class="dashboard-table-wrap payment-table-wrap">

                <table class="dashboard-table payment-directory-table">

                    <thead>
                        <tr>
                            <th>Member</th>
                            <th>Amount</th>
                            <th>Payment Method</th>
                            <th>Transaction Reference</th>
                            <th>Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($payments)): ?>

                            <tr class="payment-empty-row">
                                <td colspan="6" class="dashboard-empty">
                                    <?php
                                    echo $search !== ''
                                        ? 'No payments matched your search.'
                                        : 'No payment records found.';
                                    ?>
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($payments as $payment): ?>

                                <?php
                                $paymentStatus = strtolower(trim($payment['status'] ?? 'unknown'));

                                $statusClass = match ($paymentStatus) {
                                    'successful', 'paid' => 'status-active',
                                    'pending' => 'status-pending',
                                    'failed' => 'status-inactive',
                                    default => 'status-neutral'
                                };
                                ?>

                                <tr class="payment-directory-row">

                                    <td data-label="Member">
                                        <strong>
                                            <?php echo h($payment['full_name'] ?? 'Member unavailable'); ?>
                                        </strong>
                                    </td>

                                    <td data-label="Amount">
                                        <?php echo h($payment['currency'] ?: 'NGN'); ?>
                                        <?php echo number_format((float)$payment['amount'], 2); ?>
                                    </td>

                                    <td data-label="Payment Method">
                                        <?php echo h($payment['payment_method'] ?: '—'); ?>
                                    </td>

                                    <td data-label="Transaction Reference">
                                        <span class="payment-reference">
                                            <?php echo h($payment['transaction_reference'] ?: '—'); ?>
                                        </span>
                                    </td>

                                    <td data-label="Date">
                                        <?php
                                        echo !empty($payment['created_at'])
                                            ? h(date('d M Y', strtotime($payment['created_at'])))
                                            : '—';
                                        ?>
                                    </td>

                                    <td data-label="Status">
                                        <span class="status-badge <?php echo h($statusClass); ?>">
                                            <?php echo h(ucfirst($paymentStatus)); ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- RESULT COUNT -->
            <p class="member-result-count">

                Showing <?php echo count($payments); ?>
                payment(s).

            </p>

        </section>


        <!-- FOOTER -->
        <footer class="dashboard-footer">

            © 2026 IRONCORE FITNESS. Admin Control Panel.

        </footer>

    </main>

</div>


<!-- SIDEBAR SCRIPT -->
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
