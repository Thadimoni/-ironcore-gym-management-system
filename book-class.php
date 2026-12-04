<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/notify.php';

/**
 * Store a message and return the user to the programs page.
 */
function redirectWithMessage(string $message, string $type = 'error'): void
{
    $_SESSION['booking_message'] = $message;
    $_SESSION['booking_message_type'] = $type;

    header('Location: programs.php');
    exit;
}

// Only POST requests are accepted.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: programs.php');
    exit;
}


// Only members can book classes.
if (($_SESSION['role'] ?? '') !== 'member') {
    redirectWithMessage('Only members can book fitness classes.');
}

// Verify the CSRF token.
$sessionToken = $_SESSION['csrf_token'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($sessionToken) ||
    !is_string($submittedToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    redirectWithMessage('Your request could not be verified. Please try again.');
}

// Validate the selected schedule ID.
$scheduleId = filter_input(
    INPUT_POST,
    'schedule_id',
    FILTER_VALIDATE_INT
);

if (!$scheduleId || $scheduleId < 1) {
    redirectWithMessage('Invalid class schedule selected.');
}

$userId = (int) $_SESSION['user_id'];

try {
    $pdo->beginTransaction();

    /*
     * Lock the schedule row.
     *
     * This prevents two booking requests from reducing the
     * available slots at the same time.
     */
    $scheduleStmt = $pdo->prepare("
        SELECT
            cs.id,
            cs.schedule_date,
            cs.start_time,
            cs.available_slots,
            cs.status,
            fc.is_active,
            fc.class_name
        FROM class_schedules cs
        INNER JOIN fitness_classes fc
            ON fc.id = cs.class_id
        WHERE cs.id = :schedule_id
        FOR UPDATE OF cs
    ");

    $scheduleStmt->execute([
        ':schedule_id' => $scheduleId
    ]);

    $schedule = $scheduleStmt->fetch(PDO::FETCH_ASSOC);

    if (!$schedule) {
        throw new Exception('The selected class schedule does not exist.');
    }

    // The class itself must still be active.
    if ($schedule['is_active'] !== true &&
        $schedule['is_active'] !== 't' &&
        $schedule['is_active'] !== '1' &&
        $schedule['is_active'] !== 1) {
        throw new Exception('This fitness class is currently unavailable.');
    }

  // Only scheduled classes that have not started can be booked.
if (strtolower((string) $schedule['status']) !== 'scheduled') {
    throw new Exception('This class is no longer available for booking.');
}

$timeStmt = $pdo->prepare("
    SELECT (
        CAST(:schedule_date AS date) +
        CAST(:start_time AS time)
    ) > CURRENT_TIMESTAMP
");

$timeStmt->execute([
    ':schedule_date' => $schedule['schedule_date'],
    ':start_time' => $schedule['start_time']
]);

$classHasNotStarted = $timeStmt->fetchColumn();

if (
    $classHasNotStarted !== true &&
    $classHasNotStarted !== 't' &&
    $classHasNotStarted !== '1' &&
    $classHasNotStarted !== 1
) {
    throw new Exception('This class has already started or is no longer available for booking.');
}

    /*
     * Confirm that the member has an active and fully paid
     * subscription covering today's date.
     */
    // The membership must be active today AND still cover the class date,
    // and its plan must include group classes.
    $membershipStmt = $pdo->prepare("
        SELECT s.id, mp.plan_name
        FROM subscriptions s
        INNER JOIN membership_plans mp ON mp.id = s.plan_id
        WHERE s.user_id = :user_id
          AND s.status = 'active'
          AND s.payment_status = 'paid'
          AND s.start_date <= CURRENT_DATE
          AND s.end_date >= CURRENT_DATE
        ORDER BY s.end_date DESC
        LIMIT 1
    ");

    $membershipStmt->execute([
        ':user_id' => $userId
    ]);

    $activeMembership = $membershipStmt->fetch(PDO::FETCH_ASSOC);

    if (!$activeMembership) {
        throw new Exception(
            'You need an active, fully paid membership to book a fitness class.'
        );
    }

    // Plans that include group fitness classes.
    $classPlans = ['Premium', 'Elite'];

    if (!in_array($activeMembership['plan_name'], $classPlans, true)) {
        throw new Exception(
            'Your plan does not include group fitness classes. Upgrade to Premium or Elite to book.'
        );
    }

    $coverStmt = $pdo->prepare("
        SELECT 1
        FROM subscriptions
        WHERE id = :id
          AND end_date >= CAST(:schedule_date AS date)
    ");

    $coverStmt->execute([
        ':id' => $activeMembership['id'],
        ':schedule_date' => $schedule['schedule_date']
    ]);

    if (!$coverStmt->fetchColumn()) {
        throw new Exception(
            'Your membership ends before this class. Renew or upgrade to book it.'
        );
    }

    // Prevent the same member from booking the same class twice.
    $duplicateStmt = $pdo->prepare("
        SELECT id
        FROM bookings
        WHERE user_id = :user_id
          AND schedule_id = :schedule_id
          AND status <> 'cancelled'
        LIMIT 1
    ");

    $duplicateStmt->execute([
        ':user_id' => $userId,
        ':schedule_id' => $scheduleId
    ]);

    if ($duplicateStmt->fetchColumn()) {
        throw new Exception('You have already booked this class.');
    }

    // Confirm that a slot is available.
    if ((int) $schedule['available_slots'] < 1) {
        throw new Exception('Sorry, this class is fully booked.');
    }

    // Create the booking.
    $bookingStmt = $pdo->prepare("
        INSERT INTO bookings (
            user_id,
            schedule_id,
            status
        )
        VALUES (
            :user_id,
            :schedule_id,
            'booked'
        )
    ");

    $bookingStmt->execute([
        ':user_id' => $userId,
        ':schedule_id' => $scheduleId
    ]);

    // Reduce available slots by one.
    $updateSlotsStmt = $pdo->prepare("
        UPDATE class_schedules
        SET available_slots = available_slots - 1
        WHERE id = :schedule_id
          AND available_slots > 0
    ");

    $updateSlotsStmt->execute([
        ':schedule_id' => $scheduleId
    ]);

    if ($updateSlotsStmt->rowCount() !== 1) {
        throw new Exception('Unable to reserve a slot. Please try again.');
    }

    createNotification(
        $pdo,
        $userId,
        'Class booked',
        'You are booked for ' . $schedule['class_name'] . ' on ' .
            date('D, M j', strtotime($schedule['schedule_date'])) . ' at ' .
            date('g:i A', strtotime($schedule['start_time'])) . '.',
        'booking'
    );

    // Save the booking, slot update and notification together.
    $pdo->commit();

    redirectWithMessage(
        'Your class booking was successful!',
        'success'
    );

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // PostgreSQL unique constraint violation.
    if ($e->getCode() === '23505') {
        redirectWithMessage('You have already booked this class.');
    }

    error_log('Class booking database error: ' . $e->getMessage());

    redirectWithMessage(
        'We could not complete your booking. Please try again.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Expected booking validation messages.
    if ($e instanceof Exception) {
        redirectWithMessage($e->getMessage());
    }

    error_log('Class booking error: ' . $e->getMessage());

    redirectWithMessage(
        'Something went wrong while booking your class.'
    );
}
