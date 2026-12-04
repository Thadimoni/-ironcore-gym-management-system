<?php

require_once __DIR__ . '/auth.php';

// Admin-only access.
if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: dashboard.php");
    exit;
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatMemberDate($value) {
    if (!is_string($value) || $value === '') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date('d M Y', $timestamp);
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";

// Handle account activation and deactivation.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $memberId = filter_input(INPUT_POST, 'member_id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';

    // Validate CSRF token safely.
    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = "Invalid request. Please refresh and try again.";

    } elseif (!$memberId || $memberId < 1) {
        $error = "Invalid member selected.";

    } elseif (!in_array($action, ['activate', 'deactivate'], true)) {
        $error = "Invalid action.";

    } elseif ($memberId === (int)$_SESSION['user_id']) {
        $error = "You cannot deactivate your own administrator account.";

    } else {
        try {
            // Only member accounts can be changed here.
            $newStatus = ($action === 'activate');
            $statusValue = $newStatus ? 'TRUE' : 'FALSE';

            $sql = "
                UPDATE users
                SET is_active = $statusValue,
                    session_version = session_version + 1,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
                AND role = 'member'
                AND is_active IS DISTINCT FROM $statusValue
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':id' => $memberId
            ]);

            if ($stmt->rowCount() > 0) {
                $_SESSION['member_flash'] = $newStatus
                    ? "Member account activated successfully."
                    : "Member account deactivated successfully.";
            } else {
                $_SESSION['member_flash'] = "No member account was changed. Please check the selected account.";
            }

            // Prevent accidental resubmission.
            header("Location: admin-members.php");
            exit;

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = "Unable to update this account. Please try again.";
        }
    }
}

$success = $_SESSION['member_flash'] ?? "";
unset($_SESSION['member_flash']);

// Search members.
$searchInput = $_GET['search'] ?? '';

if (!is_string($searchInput)) {
    $search = '';
    $error = "Invalid search input.";
} else {
    $search = trim($searchInput);
}

try {
    $sql = "
        SELECT id, full_name, email, phone, role,
               is_active, created_at
        FROM users
        WHERE role = 'member'
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            AND (
                full_name ILIKE :search_name
                OR email ILIKE :search_email
            )
        ";

        $searchTerm = '%' . $search . '%';

        $params[':search_name'] = $searchTerm;
        $params[':search_email'] = $searchTerm;
    }

    $sql .= " ORDER BY created_at DESC, id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Dashboard statistics.
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total_members,
            COUNT(*) FILTER (WHERE is_active = TRUE) AS active_members,
            COUNT(*) FILTER (WHERE is_active = FALSE) AS inactive_members
        FROM users
        WHERE role = 'member'
    ");

    $memberStats = $stmt->fetch(PDO::FETCH_ASSOC);

    // Unread contact messages for the sidebar notification.
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM contact_messages
        WHERE status = 'unread'
    ");

    $unreadMessages = (int)$stmt->fetchColumn();

    // Optional individual member details.
    $selectedMember = null;

    if (isset($_GET['view'])) {
        $viewId = filter_input(INPUT_GET, 'view', FILTER_VALIDATE_INT);

        if ($viewId && $viewId > 0) {
            $stmt = $pdo->prepare("
                SELECT id, full_name, email, phone,
                       is_active, created_at
                FROM users
                WHERE id = :id
                AND role = 'member'
            ");

            $stmt->execute([':id' => $viewId]);
            $selectedMember = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    }

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Unable to load member records. Please try again.");
}

$adminName = $_SESSION['full_name'] ?? 'Administrator';

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Member Management | IRONCORE Admin</title>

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

            <a href="admin-members.php" class="sidebar-link active">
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
                    value="<?php echo h($_SESSION['csrf_token']); ?>"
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
                <strong>Member Management</strong>
            </div>

            <div class="topbar-user">
                <div class="topbar-avatar">A</div>
                <span><?php echo h($adminName); ?></span>
            </div>

        </header>

        <!-- WELCOME -->
        <section class="dashboard-welcome">
            <div>
                <span class="welcome-label">MEMBER MANAGEMENT</span>
                <h1>Registered Members</h1>
                <p>View and manage IRONCORE member accounts.</p>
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

        <!-- STATISTICS -->
        <section class="dashboard-stats">

            <div class="stat-card">
                <div class="stat-icon">♙</div>
                <span class="summary-label">TOTAL MEMBERS</span>
                <h2><?php echo number_format((int)$memberStats['total_members']); ?></h2>
                <p class="stat-description">Registered accounts</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">✓</div>
                <span class="summary-label">ACTIVE MEMBERS</span>
                <h2><?php echo number_format((int)$memberStats['active_members']); ?></h2>
                <p class="stat-description">Accounts currently active</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">●</div>
                <span class="summary-label">INACTIVE MEMBERS</span>
                <h2><?php echo number_format((int)$memberStats['inactive_members']); ?></h2>
                <p class="stat-description">Deactivated accounts</p>
            </div>

        </section>

        <!-- MEMBER DETAILS -->
        <?php if ($selectedMember): ?>

            <section class="dashboard-section">

                <div class="section-heading">
                    <div>
                        <span class="section-kicker">MEMBER INFORMATION</span>
                        <h2><?php echo h($selectedMember['full_name']); ?></h2>
                    </div>

                    <a href="admin-members.php" class="message-back-link">
                        ← Back to Members
                    </a>
                </div>

                <div class="member-detail-card">

                    <div class="member-detail-avatar">
                        <?php echo h(strtoupper(substr($selectedMember['full_name'], 0, 1))); ?>
                    </div>

                    <div class="member-detail-info">

                        <h3><?php echo h($selectedMember['full_name']); ?></h3>

                        <p>
                            <strong>Email:</strong>
                            <?php echo h($selectedMember['email']); ?>
                        </p>

                        <p>
                            <strong>Phone:</strong>
                            <?php echo h($selectedMember['phone'] ?: 'Not provided'); ?>
                        </p>

                        <p>
                            <strong>Joined:</strong>
                            <?php echo h(formatMemberDate($selectedMember['created_at'] ?? null)); ?>
                        </p>

                        <p>
                            <strong>Account status:</strong>

                            <span class="status-badge <?php echo $selectedMember['is_active'] ? 'status-success' : 'status-danger'; ?>">
                                <?php echo $selectedMember['is_active'] ? 'Active' : 'Inactive'; ?>
                            </span>
                        </p>

                    </div>

                    <?php if ($selectedMember['is_active']): ?>

                        <form method="POST" onsubmit="return confirm('Deactivate this member account?');">

                            <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="member_id" value="<?php echo (int)$selectedMember['id']; ?>">
                            <input type="hidden" name="action" value="deactivate">

                            <button type="submit" class="member-deactivate-btn">
                                DEACTIVATE ACCOUNT
                            </button>

                        </form>

                    <?php else: ?>

                        <form method="POST" onsubmit="return confirm('Activate this member account?');">

                            <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="member_id" value="<?php echo (int)$selectedMember['id']; ?>">
                            <input type="hidden" name="action" value="activate">

                            <button type="submit" class="member-activate-btn">
                                ACTIVATE ACCOUNT
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

            </section>

        <?php elseif (isset($_GET['view'])): ?>

            <div class="admin-alert error">
                The selected member could not be found.
            </div>

        <?php endif; ?>

        <!-- SEARCH -->
        <section class="dashboard-section">

            <div class="section-heading">
                <div>
                    <span class="section-kicker">MEMBER DIRECTORY</span>
                    <h2>All Members</h2>
                </div>
            </div>

            <form method="GET" action="admin-members.php" class="member-search-form">

                <input
                    type="search"
                    name="search"
                    placeholder="Search by name or email..."
                    value="<?php echo h($search); ?>"
                >

                <button type="submit">SEARCH</button>

                <?php if ($search !== ''): ?>
                    <a href="admin-members.php">CLEAR</a>
                <?php endif; ?>

            </form>

            <div class="dashboard-table-wrap member-directory-wrap">

                <table class="dashboard-table member-directory-table">

                    <thead>
                        <tr>
                            <th>Member</th>
                            <th>Email Address</th>
                            <th>Phone</th>
                            <th>Date Joined</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($members)): ?>

                            <tr class="member-empty-row">
                                <td colspan="6" class="dashboard-empty">
                                    <?php echo $search !== ''
                                        ? 'No members matched your search.'
                                        : 'No registered members found.'; ?>
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($members as $member): ?>

                                <tr class="member-directory-row">

                                    <td data-label="Member">
                                        <strong><?php echo h($member['full_name']); ?></strong>
                                    </td>

                                    <td data-label="Email Address">
                                        <?php echo h($member['email']); ?>
                                    </td>

                                    <td data-label="Phone">
                                        <?php echo h($member['phone'] ?: '—'); ?>
                                    </td>

                                    <td data-label="Date Joined">
                                        <?php echo h(formatMemberDate($member['created_at'] ?? null)); ?>
                                    </td>

                                    <td data-label="Status">
                                        <span class="status-badge <?php echo $member['is_active'] ? 'status-success' : 'status-danger'; ?>">
                                            <?php echo $member['is_active'] ? 'Active' : 'Inactive'; ?>
                                        </span>
                                    </td>

                                    <td data-label="Action">

                                        <a
                                            href="admin-members.php?view=<?php echo (int)$member['id']; ?><?php echo $search !== '' ? '&search=' . urlencode($search) : ''; ?>"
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

        </section>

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
