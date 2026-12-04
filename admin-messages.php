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

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";
$selectedMessage = null;

// Handle message actions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($sessionToken) ||
        !is_string($token) ||
        !hash_equals($sessionToken, $token)
    ) {
        $error = "Invalid request. Please refresh and try again.";

    } else {
        $action = $_POST['action'] ?? '';
        $messageId = filter_input(INPUT_POST, 'message_id', FILTER_VALIDATE_INT);

        if (!$messageId || $messageId < 1) {
            $error = "Invalid message selected.";

        } else {
            try {
                if ($action === 'mark_read') {
                    $stmt = $pdo->prepare("
                        UPDATE contact_messages
                        SET status = 'read'
                        WHERE id = :id
                    ");
                    $stmt->execute([':id' => $messageId]);

                    $success = "Message marked as read.";

                } elseif ($action === 'mark_unread') {
                    $stmt = $pdo->prepare("
                        UPDATE contact_messages
                        SET status = 'unread'
                        WHERE id = :id
                    ");
                    $stmt->execute([':id' => $messageId]);

                    $success = "Message marked as unread.";

                } elseif ($action === 'delete') {
                    $stmt = $pdo->prepare("
                        DELETE FROM contact_messages
                        WHERE id = :id
                    ");
                    $stmt->execute([':id' => $messageId]);

                    $success = "Message deleted successfully.";

                } else {
                    $error = "Unknown action.";
                }

            } catch (PDOException $e) {
                error_log($e->getMessage());
                $error = "Unable to complete that action. Please try again.";
            }
        }
    }
}

// Load all contact messages.
try {
    $stmt = $pdo->query("
        SELECT id, full_name, email, subject, message, status, created_at
        FROM contact_messages
        ORDER BY created_at DESC
    ");

    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM contact_messages
        WHERE status = 'unread'
    ");

    $unreadCount = (int)$stmt->fetchColumn();

    // Load a selected message for reading.
    if (isset($_GET['view'])) {
        $viewId = filter_input(INPUT_GET, 'view', FILTER_VALIDATE_INT);

        if ($viewId && $viewId > 0) {
            $stmt = $pdo->prepare("
                SELECT id, full_name, email, subject, message, status, created_at
                FROM contact_messages
                WHERE id = :id
            ");

            $stmt->execute([':id' => $viewId]);
            $selectedMessage = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    }

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Unable to load contact messages.");
}

$adminName = $_SESSION['full_name'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Contact Messages | IRONCORE Admin</title>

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

            <a href="admin-payments.php" class="sidebar-link">
                <span>₦</span> Payments
            </a>

            <a href="admin-classes.php" class="sidebar-link">
                <span>▣</span> Classes
            </a>

            <a href="admin-schedules.php" class="sidebar-link">
                <span>◷</span> Schedules
            </a>

            <a href="admin-messages.php" class="sidebar-link active">
                <span>✉</span> Messages

                <?php if ($unreadCount > 0): ?>
                    <span class="sidebar-count">
                        <?php echo $unreadCount; ?>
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
                <strong>Contact Messages</strong>
            </div>

            <div class="topbar-user">
                <div class="topbar-avatar">A</div>
                <span><?php echo h($adminName); ?></span>
            </div>

        </header>

        <section class="dashboard-welcome">
            <div>
                <span class="welcome-label">COMMUNICATION CENTER</span>
                <h1>Contact Messages</h1>
                <p>Manage enquiries and messages sent through your website.</p>
            </div>
        </section>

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

        <section class="dashboard-stats">

            <div class="stat-card">
                <div class="stat-icon">✉</div>
                <span class="summary-label">TOTAL MESSAGES</span>
                <h2><?php echo count($messages); ?></h2>
                <p class="stat-description">All website enquiries</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">●</div>
                <span class="summary-label">UNREAD MESSAGES</span>
                <h2><?php echo $unreadCount; ?></h2>
                <p class="stat-description">Messages awaiting attention</p>
            </div>

        </section>

        <!-- MESSAGE READER -->
        <?php if ($selectedMessage): ?>

            <section class="dashboard-section">
                <div class="section-heading">
                    <div>
                        <span class="section-kicker">MESSAGE DETAILS</span>
                        <h2><?php echo h($selectedMessage['subject']); ?></h2>
                    </div>
                    <a href="admin-messages.php" class="message-back-link">
                        ← Back to Messages
                    </a>
                </div>

                <div class="message-detail-card">

                    <div class="message-sender">
                        <strong><?php echo h($selectedMessage['full_name']); ?></strong>
                        <a href="mailto:<?php echo h($selectedMessage['email']); ?>">
                            <?php echo h($selectedMessage['email']); ?>
                        </a>
                    </div>

                    <p class="message-date">
                        Received:
                        <?php echo h(date('d M Y, h:i A', strtotime($selectedMessage['created_at']))); ?>
                    </p>

                    <div class="message-body">
                        <?php echo nl2br(h($selectedMessage['message'])); ?>
                    </div>

                    <div class="message-actions">

                        <?php if ($selectedMessage['status'] === 'unread'): ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
                                <input type="hidden" name="message_id" value="<?php echo (int)$selectedMessage['id']; ?>">
                                <input type="hidden" name="action" value="mark_read">

                                <button type="submit" class="message-action-btn">
                                    MARK AS READ
                                </button>
                            </form>
                        <?php else: ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
                                <input type="hidden" name="message_id" value="<?php echo (int)$selectedMessage['id']; ?>">
                                <input type="hidden" name="action" value="mark_unread">

                                <button type="submit" class="message-action-btn">
                                    MARK AS UNREAD
                                </button>
                            </form>
                        <?php endif; ?>

                        <a
                            href="mailto:<?php echo h($selectedMessage['email']); ?>"
                            class="message-reply-btn"
                        >
                            REPLY BY EMAIL
                        </a>

                        <form method="POST" onsubmit="return confirm('Are you sure you want to delete this message?');">
                            <input type="hidden" name="csrf_token" value="<?php echo h($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="message_id" value="<?php echo (int)$selectedMessage['id']; ?>">
                            <input type="hidden" name="action" value="delete">

                            <button type="submit" class="message-delete-btn">
                                DELETE MESSAGE
                            </button>
                        </form>

                    </div>

                </div>
            </section>

        <?php endif; ?>

        <!-- MESSAGE LIST -->
        <section class="dashboard-section">

        <div class="dashboard-table-wrap message-inbox-wrap">

                    <table class="dashboard-table message-inbox-table">

                        <thead>
                            <tr>
                                <th>Sender</th>
                                <th>Subject</th>
                                <th>Date Received</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($messages)): ?>

                                <tr class="message-inbox-empty">
                                    <td colspan="5" class="dashboard-empty">
                                        You don't have any messages yet.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($messages as $message): ?>

                                    <tr class="message-inbox-row">

                                        <td data-label="Sender">
                                            <div class="inbox-sender">
                                                <strong><?php echo h($message['full_name']); ?></strong>
                                                <small><?php echo h($message['email']); ?></small>
                                            </div>
                                        </td>

                                        <td data-label="Subject">
                                            <?php echo h($message['subject']); ?>
                                        </td>

                                        <td data-label="Date Received">
                                            <?php echo h(date('d M Y', strtotime($message['created_at']))); ?>
                                        </td>

                                        <td data-label="Status">
                                            <span class="status-badge <?php echo $message['status'] === 'unread' ? 'status-pending' : 'status-success'; ?>">
                                                <?php echo h(ucfirst($message['status'])); ?>
                                            </span>
                                        </td>

                                        <td data-label="Action">
                                            <a
                                                href="admin-messages.php?view=<?php echo (int)$message['id']; ?>"
                                                class="message-view-link"
                                            >
                                                VIEW MESSAGE →
                                            </a>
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
