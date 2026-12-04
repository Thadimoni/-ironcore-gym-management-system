<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function redirectWithMessage(string $message, string $type = 'error'): void
{
    $_SESSION['booking_message'] = $message;
    $_SESSION['booking_message_type'] = $type;

    header('Location: dashboard.php#bookings');
    exit;
}

// Only POST requests are accepted.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php#bookings');
    exit;
}


// Only members can cancel their bookings.
if (($_SESSION['role'] ?? '') !== 'member') {
    redirectWithMessage('Only members can cancel class bookings.');
}

// Verify CSRF token.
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

// Validate booking ID.
$bookingId = filter_input(
    INPUT_POST,
    'booking_id',
    FILTER_VALIDATE_INT
);

if (!$bookingId || $bookingId < 1) {
    redirectWithMessage('Invalid booking selected.');
}

$userId = (int) $_SESSION['user_id'];

try {
    $pdo->beginTransaction();

    /*
     * Find the schedule associated with this member's booking.
     * This initial lookup does not modify any records.
     */
    $lookupStmt = $pdo->prepare("
        SELECT schedule_id
        FROM bookings
        WHERE id = :booking_id
          AND user_id = :user_id
        LIMIT 1
    ");

    $lookupStmt->execute([
        ':booking_id' => $bookingId,
        ':user_id' => $userId
    ]);

    $scheduleId = $lookupStmt->fetchColumn();

    if (!$scheduleId) {
        throw new Exception('Booking not found.');
    }

    /*
     * Lock the schedule first.
     * This uses the same locking order as book-class.php.
     */
    $scheduleStmt = $pdo->prepare("
        SELECT
            cs.id,
            cs.schedule_date,
            cs.start_time,
            cs.status,
            cs.available_slots,
            fc.capacity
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
        throw new Exception('The class schedule could not be found.');
    }


    if (strtolower((string) $schedule['status']) !== 'scheduled') {
    throw new Exception('This class is no longer available for cancellation.');
}



    /*
     * Lock and recheck the booking after locking the schedule.
     */
    $bookingStmt = $pdo->prepare("
        SELECT id, status
        FROM bookings
        WHERE id = :booking_id
          AND user_id = :user_id
        FOR UPDATE
    ");

    $bookingStmt->execute([
        ':booking_id' => $bookingId,
        ':user_id' => $userId
    ]);

    $booking = $bookingStmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        throw new Exception('Booking not found.');
    }

    if (strtolower((string) $booking['status']) !== 'booked') {
        throw new Exception('This booking can no longer be cancelled.');
    }

    /*
     * Cancellation is allowed only before the class starts.
     * PostgreSQL compares the scheduled date and start time
     * against the database's current timestamp.
     */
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
        throw new Exception('You can no longer cancel this class because it has already started.');
    }

    /*
     * Cancel the booking.
     */
    $cancelStmt = $pdo->prepare("
        UPDATE bookings
        SET status = 'cancelled',
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :booking_id
          AND user_id = :user_id
          AND status = 'booked'
    ");

    $cancelStmt->execute([
        ':booking_id' => $bookingId,
        ':user_id' => $userId
    ]);

    if ($cancelStmt->rowCount() !== 1) {
        throw new Exception('The booking could not be cancelled. Please try again.');
    }

    /*
     * Restore one available space without exceeding
     * the fitness class's original capacity.
     */
    $restoreStmt = $pdo->prepare("
        UPDATE class_schedules
        SET available_slots = LEAST(
            available_slots + 1,
            :capacity
        )
        WHERE id = :schedule_id
    ");

    $restoreStmt->execute([
        ':capacity' => (int) $schedule['capacity'],
        ':schedule_id' => $scheduleId
    ]);

    if ($restoreStmt->rowCount() !== 1) {
        throw new Exception('Unable to restore the available class space.');
    }

    $pdo->commit();

    redirectWithMessage(
        'Your class booking has been cancelled successfully.',
        'success'
    );

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Class cancellation database error: ' . $e->getMessage());

    redirectWithMessage(
        'We could not cancel your booking. Please try again.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e instanceof Exception) {
        redirectWithMessage($e->getMessage());
    }

    error_log('Class cancellation error: ' . $e->getMessage());

    redirectWithMessage(
        'Something went wrong while cancelling your booking.'
    );
}
