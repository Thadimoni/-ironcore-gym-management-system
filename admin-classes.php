<?php

require_once __DIR__ . '/auth.php';

// Admin-only access.
if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: dashboard.php");
    exit;
}
// Escape output safely.
function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$adminName = $_SESSION['full_name'] ?? 'Administrator';
$success = $_SESSION['class_success'] ?? '';
unset($_SESSION['class_success']);

$error = '';
$editingClass = null;

// Generate CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle form submissions.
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

        try {

            // CREATE OR UPDATE CLASS.
            if ($action === 'save') {

                $classId = filter_input(INPUT_POST, 'class_id', FILTER_VALIDATE_INT);
                $classNameInput = $_POST['class_name'] ?? '';
                $descriptionInput = $_POST['description'] ?? '';
                $trainerId = $_POST['trainer_id'] ?? '';
                $duration = filter_input(INPUT_POST, 'duration_minutes', FILTER_VALIDATE_INT);
                $difficultyInput = $_POST['difficulty_level'] ?? '';
                $capacity = filter_input(INPUT_POST, 'capacity', FILTER_VALIDATE_INT);

                if (
                    !is_string($classNameInput) ||
                    !is_string($descriptionInput) ||
                    !is_string($difficultyInput) ||
                    (!is_string($trainerId) && !is_int($trainerId))
                ) {
                    throw new Exception("Invalid class details submitted.");
                }

                $className = trim($classNameInput);
                $description = trim($descriptionInput);
                $difficulty = trim($difficultyInput);

                if ($classId === false) {
                    throw new Exception("Invalid class selected.");
                }

                if ($className === '') {
                    throw new Exception("Please enter a class name.");
                }

                if ($duration === false || $duration === null || $duration < 1) {
                    throw new Exception("Enter a valid class duration.");
                }

                if ($capacity === false || $capacity === null || $capacity < 1) {
                    throw new Exception("Enter a valid class capacity.");
                }

                // Database accepts lowercase difficulty values only.
                $allowedLevels = ['beginner', 'intermediate', 'advanced'];

                if (!in_array($difficulty, $allowedLevels, true)) {
                    throw new Exception("Please select a valid difficulty level.");
                }

                // Validate selected trainer.
                $trainerId = $trainerId === ''
                    ? null
                    : filter_var($trainerId, FILTER_VALIDATE_INT);

                if ($trainerId !== null && $trainerId === false) {
                    throw new Exception("Invalid trainer selected.");
                }

                if ($trainerId !== null) {

                    $stmt = $pdo->prepare("
                        SELECT id
                        FROM trainers
                        WHERE id = :id
                        AND is_active = TRUE
                    ");

                    $stmt->execute([':id' => $trainerId]);

                    if (!$stmt->fetchColumn()) {
                        throw new Exception("The selected trainer is unavailable.");
                    }
                }

                if ($classId && $classId > 0) {

                    // Update the class and its upcoming sessions atomically.
                    $pdo->beginTransaction();

                    // Capacity cannot drop below bookings that already exist.
                    $stmt = $pdo->prepare("
                        SELECT COALESCE(MAX(booked), 0)
                        FROM (
                            SELECT COUNT(b.id) AS booked
                            FROM class_schedules cs
                            LEFT JOIN bookings b
                                ON b.schedule_id = cs.id
                               AND b.status = 'booked'
                            WHERE cs.class_id = :id
                              AND cs.status = 'scheduled'
                              AND cs.schedule_date >= CURRENT_DATE
                            GROUP BY cs.id
                        ) counts
                    ");
                    $stmt->execute([':id' => $classId]);
                    $maxBooked = (int)$stmt->fetchColumn();

                    if ($capacity < $maxBooked) {
                        throw new Exception(
                            "An upcoming session already has {$maxBooked} bookings, so capacity cannot be lower than that."
                        );
                    }

                    $stmt = $pdo->prepare("
                        UPDATE fitness_classes
                        SET
                            class_name = :class_name,
                            description = :description,
                            trainer_id = :trainer_id,
                            duration_minutes = :duration,
                            difficulty_level = :difficulty,
                            capacity = :capacity
                        WHERE id = :id
                    ");

                    $stmt->execute([
                        ':class_name' => $className,
                        ':description' => $description !== '' ? $description : null,
                        ':trainer_id' => $trainerId,
                        ':duration' => $duration,
                        ':difficulty' => $difficulty,
                        ':capacity' => $capacity,
                        ':id' => $classId
                    ]);

                    if ($stmt->rowCount() === 0) {
                        throw new Exception("Class not found.");
                    }

                    // Keep open slots on upcoming sessions in step with the new capacity.
                    $stmt = $pdo->prepare("
                        UPDATE class_schedules cs
                        SET available_slots = :capacity - (
                            SELECT COUNT(*)
                            FROM bookings b
                            WHERE b.schedule_id = cs.id
                              AND b.status = 'booked'
                        )
                        WHERE cs.class_id = :id
                          AND cs.status = 'scheduled'
                          AND cs.schedule_date >= CURRENT_DATE
                    ");
                    $stmt->execute([
                        ':capacity' => $capacity,
                        ':id' => $classId
                    ]);

                    $pdo->commit();

                    $_SESSION['class_success'] = "Class updated successfully.";

                } else {

                    // Create new class.
                    $stmt = $pdo->prepare("
                        INSERT INTO fitness_classes (
                            class_name,
                            description,
                            trainer_id,
                            duration_minutes,
                            difficulty_level,
                            capacity,
                            is_active
                        )
                        VALUES (
                            :class_name,
                            :description,
                            :trainer_id,
                            :duration,
                            :difficulty,
                            :capacity,
                            TRUE
                        )
                    ");

                    $stmt->execute([
                        ':class_name' => $className,
                        ':description' => $description !== '' ? $description : null,
                        ':trainer_id' => $trainerId,
                        ':duration' => $duration,
                        ':difficulty' => $difficulty,
                        ':capacity' => $capacity
                    ]);

                    $_SESSION['class_success'] = "New fitness class created successfully.";
                }

                header("Location: admin-classes.php");
                exit;

            // ACTIVATE OR DEACTIVATE CLASS.
            } elseif ($action === 'toggle') {

                $classId = filter_input(INPUT_POST, 'class_id', FILTER_VALIDATE_INT);

                if (!$classId || $classId < 1) {
                    throw new Exception("Invalid class selected.");
                }

                $stmt = $pdo->prepare("
                    UPDATE fitness_classes
                    SET is_active = NOT is_active
                    WHERE id = :id
                ");

                $stmt->execute([':id' => $classId]);

                if ($stmt->rowCount() === 0) {
                    throw new Exception("Class not found.");
                }

                $_SESSION['class_success'] = "Class status updated successfully.";

                header("Location: admin-classes.php");
                exit;

            } else {
                throw new Exception("Invalid action submitted.");
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());
            $error = "Unable to save the class. Please check your entries and try again.";

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}

// Load class for editing.
if (isset($_GET['edit'])) {

    $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);

    if ($editId && $editId > 0) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM fitness_classes
            WHERE id = :id
        ");

        $stmt->execute([':id' => $editId]);
        $editingClass = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

// Load active trainers and all fitness classes.
try {

    $stmt = $pdo->query("
        SELECT id, full_name
        FROM trainers
        WHERE is_active = TRUE
        ORDER BY full_name ASC
    ");

    $trainers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
        SELECT
            fc.*,
            t.full_name AS trainer_name
        FROM fitness_classes fc
        LEFT JOIN trainers t ON fc.trainer_id = t.id
        ORDER BY fc.created_at DESC, fc.id DESC
    ");

    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Unable to load fitness classes. Please try again.");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Class Management | IRONCORE Admin</title>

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

            <a href="admin-classes.php" class="sidebar-link active">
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
                <strong>Class Management</strong>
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
                <h1>Fitness Classes</h1>

                <p>
                    Create, organize and manage your gym's fitness classes.
                </p>
            </div>

        </section>

        <!-- ALERTS -->
        <?php if ($success !== ''): ?>

            <div class="admin-alert success">
                <?php echo h($success); ?>
            </div>

        <?php endif; ?>

        <?php if ($error !== ''): ?>

            <div class="admin-alert error">
                <?php echo h($error); ?>
            </div>

        <?php endif; ?>

        <!-- CREATE / EDIT CLASS -->
        <section class="dashboard-section">

            <div class="section-heading">

                <div>
                    <span class="section-kicker">CLASS MANAGEMENT</span>

                    <h2>
                        <?php echo $editingClass ? 'Edit Class' : 'Create New Class'; ?>
                    </h2>
                </div>

            </div>

            <form method="POST" action="admin-classes.php" class="subscription-manage-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo h($_SESSION['csrf_token']); ?>"
                >

                <input type="hidden" name="action" value="save">

                <input
                    type="hidden"
                    name="class_id"
                    value="<?php echo (int)($editingClass['id'] ?? 0); ?>"
                >

                <div class="form-group">
                    <label for="class_name">Class Name</label>

                    <input
                        type="text"
                        id="class_name"
                        name="class_name"
                        placeholder="e.g. Strength Training"
                        value="<?php echo h($editingClass['class_name'] ?? ''); ?>"
                        maxlength="255"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="description">Description</label>

                    <textarea
                        id="description"
                        name="description"
                        rows="4"
                        placeholder="Describe this fitness class..."
                    ><?php echo h($editingClass['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="trainer_id">Assign Trainer</label>

                    <select id="trainer_id" name="trainer_id">

                        <option value="">No trainer assigned</option>

                        <?php foreach ($trainers as $trainer): ?>

                            <option
                                value="<?php echo (int)$trainer['id']; ?>"
                                <?php echo (string)($editingClass['trainer_id'] ?? '') === (string)$trainer['id'] ? 'selected' : ''; ?>
                            >
                                <?php echo h($trainer['full_name']); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label for="duration_minutes">Duration (Minutes)</label>

                    <input
                        type="number"
                        id="duration_minutes"
                        name="duration_minutes"
                        min="1"
                        value="<?php echo h($editingClass['duration_minutes'] ?? '60'); ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="difficulty_level">Difficulty Level</label>

                    <select id="difficulty_level" name="difficulty_level" required>

                        <option value="">Select difficulty</option>

                        <?php
                        $levels = [
                            'beginner' => 'Beginner',
                            'intermediate' => 'Intermediate',
                            'advanced' => 'Advanced'
                        ];

                        $currentLevel = strtolower($editingClass['difficulty_level'] ?? '');

                        foreach ($levels as $value => $label):
                        ?>

                            <option
                                value="<?php echo h($value); ?>"
                                <?php echo $currentLevel === $value ? 'selected' : ''; ?>
                            >
                                <?php echo h($label); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label for="capacity">Class Capacity</label>

                    <input
                        type="number"
                        id="capacity"
                        name="capacity"
                        min="1"
                        value="<?php echo h($editingClass['capacity'] ?? '20'); ?>"
                        required
                    >
                </div>

                <button type="submit" class="dashboard-primary-btn">
                    <?php echo $editingClass ? 'UPDATE CLASS' : 'CREATE CLASS'; ?>
                </button>

                <?php if ($editingClass): ?>

                    <a href="admin-classes.php" class="message-view-link">
                        CANCEL EDITING
                    </a>

                <?php endif; ?>

            </form>

        </section>

        <!-- CLASS DIRECTORY -->
        <section class="dashboard-section">

            <div class="section-heading">

                <div>
                    <span class="section-kicker">CLASS DIRECTORY</span>
                    <h2>All Fitness Classes</h2>
                </div>

            </div>

            <div class="dashboard-table-wrap">

                <table class="dashboard-table">

                    <thead>
                        <tr>
                            <th>Class</th>
                            <th>Trainer</th>
                            <th>Duration</th>
                            <th>Difficulty</th>
                            <th>Capacity</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($classes)): ?>

                            <tr>
                                <td colspan="7" class="dashboard-empty">
                                    No fitness classes have been created yet.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($classes as $class): ?>

                                <tr>

                                    <td>
                                        <strong><?php echo h($class['class_name']); ?></strong>
                                    </td>

                                    <td>
                                        <?php echo h($class['trainer_name'] ?? 'Not assigned'); ?>
                                    </td>

                                    <td>
                                        <?php echo (int)$class['duration_minutes']; ?> mins
                                    </td>

                                    <td>
                                        <?php
                                        echo h(
                                            ucfirst($class['difficulty_level'] ?? '')
                                            ?: '—'
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php echo (int)$class['capacity']; ?>
                                    </td>

                                    <td>

                                        <span class="status-badge <?php echo $class['is_active'] ? 'status-success' : 'status-danger'; ?>">
                                            <?php echo $class['is_active'] ? 'Active' : 'Inactive'; ?>
                                        </span>

                                    </td>

                                    <td>

                                        <a
                                            href="admin-classes.php?edit=<?php echo (int)$class['id']; ?>"
                                            class="message-view-link"
                                        >
                                            EDIT
                                        </a>

                                        <form
                                            method="POST"
                                            action="admin-classes.php"
                                            style="display:inline;"
                                            onsubmit="return confirm('Are you sure you want to change this class status?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?php echo h($_SESSION['csrf_token']); ?>"
                                            >

                                            <input type="hidden" name="action" value="toggle">

                                            <input
                                                type="hidden"
                                                name="class_id"
                                                value="<?php echo (int)$class['id']; ?>"
                                            >

                                            <button type="submit" class="message-view-link">
                                                <?php echo $class['is_active'] ? 'DEACTIVATE' : 'ACTIVATE'; ?>
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <p class="member-result-count">
                Showing <?php echo count($classes); ?> fitness class(es).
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
