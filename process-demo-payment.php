<?php

require_once __DIR__ . '/auth.php';

// Only members can process demo payments.
if (($_SESSION['role'] ?? '') !== 'member') {
    header('Location: admin-dashboard.php');
    exit;
}

require_once __DIR__ . '/demo-guard.php';
require_once __DIR__ . '/notify.php';

// Only accept POST requests.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

// Verify CSRF token.
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';

if (
    !is_string($submittedToken) ||
    !is_string($sessionToken) ||
    $submittedToken === '' ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit('Invalid request. Please return to checkout and try again.');
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);

if ($userId === false || $userId < 1) {
    http_response_code(403);
    exit('Invalid session. Please sign in again.');
}

$paymentId = filter_input(
    INPUT_POST,
    'payment_id',
    FILTER_VALIDATE_INT
);

$paymentAction = $_POST['payment_action'] ?? '';

if (!$paymentId || $paymentId < 1) {
    exit('Invalid payment request.');
}

if (!in_array($paymentAction, ['success', 'fail'], true)) {
    exit('Invalid payment action.');
}

try {

    $pdo->beginTransaction();

    // Retrieve and lock the payment and its subscription.
    $stmt = $pdo->prepare("
        SELECT
            p.id AS payment_id,
            p.subscription_id,
            p.amount,
            p.payment_type,
            p.target_plan_id,
            p.status AS payment_status,

            s.plan_id AS current_plan_id,
            s.start_date,
            s.end_date,
            s.status AS subscription_status,
            s.payment_status AS subscription_payment_status

        FROM payments p

        INNER JOIN subscriptions s
            ON s.id = p.subscription_id

        WHERE p.id = :payment_id
          AND p.user_id = :user_id
          AND s.user_id = :user_id

        FOR UPDATE OF p, s
    ");

    $stmt->execute([
        ':payment_id' => $paymentId,
        ':user_id' => $userId
    ]);

    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$record) {
        throw new Exception('Payment record not found.');
    }

    // Prevent duplicate payment processing.
    if ($record['payment_status'] !== 'pending') {
        throw new Exception('This payment has already been processed.');
    }

    $paymentType = $record['payment_type'];

    if (!in_array($paymentType, ['subscription', 'upgrade'], true)) {
        throw new Exception('Invalid payment type.');
    }

    $subscriptionId = (int) $record['subscription_id'];

    // Validate the subscription according to payment type.
    if ($paymentType === 'subscription') {

        if (
            $record['subscription_status'] !== 'pending' ||
            $record['subscription_payment_status'] !== 'unpaid'
        ) {
            throw new Exception('This subscription is unavailable.');
        }

    } elseif ($paymentType === 'upgrade') {

        if (
            $record['subscription_status'] !== 'active' ||
            $record['subscription_payment_status'] !== 'paid' ||
            $record['end_date'] < date('Y-m-d')
        ) {
            throw new Exception('Your current membership is no longer eligible for this upgrade.');
        }

        if (
            empty($record['target_plan_id']) ||
            (int) $record['target_plan_id'] < 1
        ) {
            throw new Exception('Upgrade target plan is missing.');
        }
    }

    if ($paymentAction === 'success') {

        // For upgrades, validate the target plan again.
        if ($paymentType === 'upgrade') {

            $targetStmt = $pdo->prepare("
                SELECT
                    id,
                    price,
                    duration_days
                FROM membership_plans
                WHERE id = :target_plan_id
                  AND is_active = TRUE
            ");

            $targetStmt->execute([
                ':target_plan_id' => $record['target_plan_id']
            ]);

            $targetPlan = $targetStmt->fetch(PDO::FETCH_ASSOC);

            if (!$targetPlan) {
                throw new Exception('The upgrade plan is unavailable.');
            }

            // Confirm that the target is still a higher-priced plan.
            $currentPlanStmt = $pdo->prepare("
                SELECT price
                FROM membership_plans
                WHERE id = :current_plan_id
            ");

            $currentPlanStmt->execute([
                ':current_plan_id' => $record['current_plan_id']
            ]);

            $currentPlanPrice = $currentPlanStmt->fetchColumn();

            if (
                $currentPlanPrice === false ||
                (float) $targetPlan['price'] <= (float) $currentPlanPrice
            ) {
                throw new Exception('This is not a valid membership upgrade.');
            }

            // Activate the payment.
            $paymentUpdate = $pdo->prepare("
                UPDATE payments
                SET status = 'successful',
                    paid_at = CURRENT_TIMESTAMP
                WHERE id = :payment_id
                  AND user_id = :user_id
                  AND status = 'pending'
            ");

            $paymentUpdate->execute([
                ':payment_id' => $paymentId,
                ':user_id' => $userId
            ]);

            // Update the existing subscription.
            // The new membership starts immediately with its full duration.
            $subscriptionUpdate = $pdo->prepare("
                UPDATE subscriptions
                SET plan_id = :plan_id,
                    start_date = CURRENT_DATE,
                    end_date = CURRENT_DATE + CAST(:duration_days AS INTEGER),
                    status = 'active',
                    payment_status = 'paid'
                WHERE id = :subscription_id
                  AND user_id = :user_id
                  AND status = 'active'
                  AND payment_status = 'paid'
                  AND end_date >= CURRENT_DATE
            ");

            $subscriptionUpdate->execute([
                ':plan_id' => $targetPlan['id'],
                ':duration_days' => (int) $targetPlan['duration_days'],
                ':subscription_id' => $subscriptionId,
                ':user_id' => $userId
            ]);

        } else {

            // Successful ordinary subscription payment.
            $paymentUpdate = $pdo->prepare("
                UPDATE payments
                SET status = 'successful',
                    paid_at = CURRENT_TIMESTAMP
                WHERE id = :payment_id
                  AND user_id = :user_id
                  AND status = 'pending'
            ");

            $paymentUpdate->execute([
                ':payment_id' => $paymentId,
                ':user_id' => $userId
            ]);

            // Activate the pending subscription. The membership term
            // starts today, on the day payment succeeds.
            $subscriptionUpdate = $pdo->prepare("
                UPDATE subscriptions s
                SET status = 'active',
                    payment_status = 'paid',
                    start_date = CURRENT_DATE,
                    end_date = CURRENT_DATE + mp.duration_days
                FROM membership_plans mp
                WHERE mp.id = s.plan_id
                  AND s.id = :subscription_id
                  AND s.user_id = :user_id
                  AND s.status = 'pending'
                  AND s.payment_status = 'unpaid'
            ");

            $subscriptionUpdate->execute([
                ':subscription_id' => $subscriptionId,
                ':user_id' => $userId
            ]);
        }

        // Ensure both database updates succeeded.
        if (
            $paymentUpdate->rowCount() !== 1 ||
            $subscriptionUpdate->rowCount() !== 1
        ) {
            throw new Exception('Unable to complete the payment update.');
        }

        createNotification(
            $pdo,
            $userId,
            $paymentType === 'upgrade' ? 'Membership upgraded' : 'Membership activated',
            'Your payment of NGN ' . number_format((float) $record['amount'], 2) .
                ' was successful and your membership is now active.',
            'payment'
        );

        $_SESSION['payment_result'] = 'success';

    } else {

        // Record the failed payment.
        $paymentUpdate = $pdo->prepare("
            UPDATE payments
            SET status = 'failed'
            WHERE id = :payment_id
              AND user_id = :user_id
              AND status = 'pending'
        ");

        $paymentUpdate->execute([
            ':payment_id' => $paymentId,
            ':user_id' => $userId
        ]);

        if ($paymentUpdate->rowCount() !== 1) {
            throw new Exception('Unable to record the failed payment.');
        }

        // Do not modify the subscription.
        // For an upgrade, the existing membership remains active.
        // For a new subscription, it remains pending and unpaid.

        createNotification(
            $pdo,
            $userId,
            'Payment failed',
            'Your payment of NGN ' . number_format((float) $record['amount'], 2) .
                ' was not completed. You can retry it from your dashboard.',
            'payment'
        );

        $_SESSION['payment_result'] = 'failed';
    }

    // Commit all changes.
    $pdo->commit();

    $_SESSION['subscription_id'] = $subscriptionId;
    $_SESSION['payment_id'] = $paymentId;

    unset($_SESSION['csrf_token']);

    header('Location: payment-result.php');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Demo payment processing error: ' . $e->getMessage());

    http_response_code(500);

    exit('Unable to process your payment. Please try again or contact the administrator.');
}
