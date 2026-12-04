<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/notify.php';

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
$success = $_SESSION['schedule_success'] ?? '';
unset($_SESSION['schedule_success']);

$error = '';
$editingSchedule = null;

$allowedStatuses = ['scheduled', 'completed', 'cancelled'];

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

            if ($action !== 'save') {
                throw new Exception("Invalid action submitted.");
            }

            $scheduleId = filter_input(
                INPUT_POST,
                'schedule_id',
                FILTER_VALIDATE_INT
            );

            $classId = filter_input(
                INPUT_POST,
                'class_id',
                FILTER_VALIDATE_INT
            );

            $scheduleDateInput = $_POST['schedule_date'] ?? '';
            $startTimeInput = $_POST['start_time'] ?? '';
            $statusInput = $_POST['status'] ?? '';

            if (
                !is_string($scheduleDateInput) ||
                !is_string($startTimeInput) ||
                !is_string($statusInput)
            ) {
                throw new Exception("Invalid schedule details submitted.");
            }

            $scheduleDate = trim($scheduleDateInput);
            $startTime = trim($startTimeInput);
            $status = trim($statusInput);

            if ($scheduleId === false || $scheduleId === null) {
                throw new Exception("Invalid schedule selection.");
            }

            if (!$classId || $classId < 1) {
                throw new Exception("Please select a fitness class.");
            }

            // Retrieve active class details and capacity.
            $stmt = $pdo->prepare("
                SELECT id, duration_minutes, capacity
                FROM fitness_classes
                WHERE id = :id
                AND is_active = TRUE
            ");

            $stmt->execute([':id' => $classId]);

            $selectedClass = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$selectedClass) {
                throw new Exception(
                    "The selected fitness class is unavailable."
                );
            }

            $classDuration = (int)$selectedClass['duration_minutes'];
            $classCapacity = (int)$selectedClass['capacity'];

            if ($classDuration < 1 || $classCapacity < 1) {
                throw new Exception(
                    "The selected fitness class has invalid settings."
                );
            }

            // Validate schedule date.
            $dateObject = DateTime::createFromFormat(
                '!Y-m-d',
                $scheduleDate
            );

            if (
                !$dateObject ||
                $dateObject->format('Y-m-d') !== $scheduleDate
            ) {
                throw new Exception("Please enter a valid schedule date.");
            }

            // Validate start time.
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime)) {
                throw new Exception("Please enter a valid start time.");
            }

            // Calculate end time automatically.
            $startDateTime = DateTimeImmutable::createFromFormat(
                '!H:i',
                $startTime
            );

            if (!$startDateTime) {
                throw new Exception(
                    "Unable to calculate the schedule end time."
                );
            }

            $endDateTime = $startDateTime->modify(
                '+' . $classDuration . ' minutes'
            );

            // Prevent schedules from crossing midnight.
            if ($endDateTime->format('Y-m-d') !== $startDateTime->format('Y-m-d')) {
                throw new Exception(
                    "This class would end after midnight. Please choose an earlier start time."
                );
            }

            $endTime = $endDateTime->format('H:i:s');

            // Validate status.
            if (!in_array($status, $allowedStatuses, true)) {
                throw new Exception("Please select a valid schedule status.");
            }

            /*
             * CREATE NEW SCHEDULE
             *
             * Available slots automatically inherit the class capacity.
             */
            if ($scheduleId === 0) {

                $stmt = $pdo->prepare("
                    INSERT INTO class_schedules (
                        class_id,
                        schedule_date,
                        start_time,
                        end_time,
                        available_slots,
                        status
                    )
                    VALUES (
                        :class_id,
                        :schedule_date,
                        :start_time,
                        :end_time,
                        :available_slots,
                        :status
                    )
                ");

                $stmt->execute([
                    ':class_id' => $classId,
                    ':schedule_date' => $scheduleDate,
                    ':start_time' => $startTime,
                    ':end_time' => $endTime,
                    ':available_slots' => $classCapacity,
                    ':status' => $status
                ]);

                $_SESSION['schedule_success'] =
                    "New class schedule created successfully with {$classCapacity} available slots.";

            } else {

                /*
                 * UPDATE EXISTING SCHEDULE
                 *
                 * Lock the schedule while checking its bookings and
                 * calculating its remaining availability.
                 */
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT *
                    FROM class_schedules
                    WHERE id = :id
                    FOR UPDATE
                ");

                $stmt->execute([':id' => $scheduleId]);

                $existingSchedule = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$existingSchedule) {
                    throw new Exception("The selected schedule was not found.");
                }

                // Count members with active bookings.
                $stmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM bookings
                    WHERE schedule_id = :schedule_id
                    AND status = 'booked'
                ");

                $stmt->execute([':schedule_id' => $scheduleId]);

                $activeBookings = (int)$stmt->fetchColumn();

                // Cancelling or completing a session settles its bookings.
                $oldStatus = strtolower((string)$existingSchedule['status']);

                if ($activeBookings > 0 && $oldStatus === 'scheduled' && $status === 'cancelled') {

                    $stmt = $pdo->prepare("
                        SELECT class_name FROM fitness_classes WHERE id = :id
                    ");
                    $stmt->execute([':id' => $existingSchedule['class_id']]);
                    $className = (string)$stmt->fetchColumn();

                    $stmt = $pdo->prepare("
                        UPDATE bookings
                        SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP
                        WHERE schedule_id = :schedule_id
                          AND status = 'booked'
                        RETURNING user_id
                    ");
                    $stmt->execute([':schedule_id' => $scheduleId]);

                    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $memberId) {
                        createNotification(
                            $pdo,
                            (int)$memberId,
                            'Class cancelled',
                            $className . ' on ' .
                                date('D, M j', strtotime($existingSchedule['schedule_date'])) . ' at ' .
                                date('g:i A', strtotime($existingSchedule['start_time'])) .
                                ' has been cancelled. Your booking was removed.',
                            'booking'
                        );
                    }

                    $activeBookings = 0;

                } elseif ($activeBookings > 0 && $oldStatus === 'scheduled' && $status === 'completed') {

                    // Mark remaining bookings as attended so they do not stay "booked" forever.
                    $stmt = $pdo->prepare("
                        UPDATE bookings
                        SET status = 'attended', updated_at = CURRENT_TIMESTAMP
                        WHERE schedule_id = :schedule_id
                          AND status = 'booked'
                    ");
                    $stmt->execute([':schedule_id' => $scheduleId]);

                    $activeBookings = 0;
                }

                // Do not move existing member reservations to another class/date.
                if ($activeBookings > 0) {

                    if (
                        (int)$existingSchedule['class_id'] !== $classId ||
                        $existingSchedule['schedule_date'] !== $scheduleDate
                    ) {
                        throw new Exception(
                            "This schedule already has member bookings. You cannot change its fitness class or date."
                        );
                    }
                }

                // Prevent capacity from falling below existing bookings.
                if ($activeBookings > $classCapacity) {
                    throw new Exception(
                        "The class capacity is smaller than the number of existing bookings. Increase the class capacity before updating this schedule."
                    );
                }

                // Recalculate remaining slots.
                $remainingSlots = $classCapacity - $activeBookings;

                $stmt = $pdo->prepare("
                    UPDATE class_schedules
                    SET
                        class_id = :class_id,
                        schedule_date = :schedule_date,
                        start_time = :start_time,
                        end_time = :end_time,
                        available_slots = :available_slots,
                        status = :status
                    WHERE id = :id
                ");

                $stmt->execute([
                    ':class_id' => $classId,
                    ':schedule_date' => $scheduleDate,
                    ':start_time' => $startTime,
                    ':end_time' => $endTime,
                    ':available_slots' => $remainingSlots,
                    ':status' => $status,
                    ':id' => $scheduleId
                ]);

                $pdo->commit();

                $_SESSION['schedule_success'] =
                    "Class schedule updated successfully. {$remainingSlots} booking slots remain.";
            }

            header("Location: admin-schedules.php");
            exit;

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $error = "Unable to save the schedule. Please check your entries and try again.";

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}

// Load schedule for editing.
if (isset($_GET['edit'])) {

    $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);

    if ($editId && $editId > 0) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM class_schedules
            WHERE id = :id
        ");

        $stmt->execute([':id' => $editId]);

        $editingSchedule = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

// Load active fitness classes and all schedules.
try {

    $stmt = $pdo->query("
        SELECT id, class_name
        FROM fitness_classes
        WHERE is_active = TRUE
        ORDER BY class_name ASC
    ");

    $fitnessClasses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
        SELECT
            cs.*,
            fc.class_name
        FROM class_schedules cs
        INNER JOIN fitness_classes fc
            ON cs.class_id = fc.id
        ORDER BY
            cs.schedule_date DESC,
            cs.start_time DESC,
            cs.id DESC
    ");

    $schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());
    die("Unable to load class schedules. Please try again.");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Schedule Management | IRONCORE Admin</title>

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

            <a href="admin-schedules.php" class="sidebar-link active">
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
                <strong>Schedule Management</strong>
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

                <h1>Class Schedules</h1>

                <p>
                    Organize class sessions, manage available slots and schedule dates.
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


        <!-- CREATE / EDIT SCHEDULE -->
        <section class="dashboard-section">

            <div class="section-heading">

                <div>
                    <span class="section-kicker">SCHEDULE MANAGEMENT</span>

                    <h2>
                        <?php echo $editingSchedule ? 'Edit Schedule' : 'Create New Schedule'; ?>
                    </h2>
                </div>

            </div>


            <form method="POST" action="admin-schedules.php" class="subscription-manage-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo h($_SESSION['csrf_token']); ?>"
                >

                <input type="hidden" name="action" value="save">

                <input
                    type="hidden"
                    name="schedule_id"
                    value="<?php echo (int)($editingSchedule['id'] ?? 0); ?>"
                >


                <div class="form-group">

                    <label for="class_id">Select Fitness Class</label>

                    <select id="class_id" name="class_id" required>

                        <option value="">Choose a fitness class</option>

                        <?php foreach ($fitnessClasses as $fitnessClass): ?>

                            <option
                                value="<?php echo (int)$fitnessClass['id']; ?>"
                                <?php echo (string)($editingSchedule['class_id'] ?? '') === (string)$fitnessClass['id'] ? 'selected' : ''; ?>
                            >
                                <?php echo h($fitnessClass['class_name']); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <?php if (empty($fitnessClasses)): ?>

                        <small>No active fitness classes are available. Create or activate a class first.</small>

                    <?php endif; ?>

                </div>


                <div class="form-group">

                    <label for="schedule_date">Schedule Date</label>

                    <input
                        type="date"
                        id="schedule_date"
                        name="schedule_date"
                        value="<?php echo h($editingSchedule['schedule_date'] ?? ''); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="start_time">Start Time</label>

                    <input
                        type="time"
                        id="start_time"
                        name="start_time"
                        value="<?php echo h(isset($editingSchedule['start_time']) ? substr($editingSchedule['start_time'], 0, 5) : ''); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="status">Schedule Status</label>

                    <select id="status" name="status" required>

                        <?php
                        $currentStatus = $editingSchedule['status'] ?? 'scheduled';

                        $statusLabels = [
                            'scheduled' => 'Scheduled',
                            'completed' => 'Completed',
                            'cancelled' => 'Cancelled'
                        ];

                        foreach ($statusLabels as $value => $label):
                        ?>

                            <option
                                value="<?php echo h($value); ?>"
                                <?php echo $currentStatus === $value ? 'selected' : ''; ?>
                            >
                                <?php echo h($label); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <button
                    type="submit"
                    class="dashboard-primary-btn"
                    <?php echo empty($fitnessClasses) ? 'disabled' : ''; ?>
                >
                    <?php echo $editingSchedule ? 'UPDATE SCHEDULE' : 'CREATE SCHEDULE'; ?>
                </button>


                <?php if ($editingSchedule): ?>

                    <a href="admin-schedules.php" class="message-view-link">
                        CANCEL EDITING
                    </a>

                <?php endif; ?>

            </form>

            <p class="member-result-count">
                Available booking slots are automatically calculated from class capacity and existing bookings.
            </p>

        </section>


        <!-- SCHEDULE DIRECTORY -->

                <div class="dashboard-table-wrap schedule-directory-wrap">

                    <table class="dashboard-table schedule-directory-table">

                        <thead>
                            <tr>
                                <th>Fitness Class</th>
                                <th>Date</th>
                                <th>Start Time</th>
                                <th>End Time</th>
                                <th>Available Slots</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($schedules)): ?>

                                <tr class="schedule-empty-row">
                                    <td colspan="7" class="dashboard-empty">
                                        No class schedules have been created yet.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($schedules as $schedule): ?>

                                    <?php
                                    $statusClass = match ($schedule['status']) {
                                        'scheduled' => 'status-success',
                                        'completed' => 'status-success',
                                        'cancelled' => 'status-danger',
                                        default => 'status-neutral'
                                    };
                                    ?>

                                    <tr class="schedule-directory-row">

                                        <td data-label="Fitness Class">
                                            <strong><?php echo h($schedule['class_name']); ?></strong>
                                        </td>

                                        <td data-label="Date">
                                            <?php echo h(date('M d, Y', strtotime($schedule['schedule_date']))); ?>
                                        </td>

                                        <td data-label="Start Time">
                                            <?php echo h(date('g:i A', strtotime($schedule['start_time']))); ?>
                                        </td>

                                        <td data-label="End Time">
                                            <?php echo h(date('g:i A', strtotime($schedule['end_time']))); ?>
                                        </td>

                                        <td data-label="Available Slots">
                                            <?php echo (int)$schedule['available_slots']; ?>
                                        </td>

                                        <td data-label="Status">
                                            <span class="status-badge <?php echo h($statusClass); ?>">
                                                <?php echo h(ucfirst($schedule['status'])); ?>
                                            </span>
                                        </td>

                                        <td data-label="Actions">
                                            <a
                                                href="admin-schedules.php?edit=<?php echo (int)$schedule['id']; ?>"
                                                class="message-view-link"
                                            >
                                                EDIT
                                            </a>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            <p class="member-result-count">
                Showing <?php echo count($schedules); ?> schedule(s).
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
