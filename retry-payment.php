<?php

require_once __DIR__ . '/auth.php';

// Only members can retry payments.
if (($_SESSION['role'] ?? '') !== 'member') {
    header('Location: admin-dashboard.php');
    exit;
}

require_once __DIR__ . '/demo-guard.php';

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
    $submittedToken === '' ||
    !is_string($sessionToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit('Invalid request. Please return to your dashboard.');
}

// Validate user and payment IDs.
$userId = (int) ($_SESSION['user_id'] ?? 0);

$paymentId = filter_var(
    $_POST['payment_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($userId <= 0 || $paymentId === false || $paymentId <= 0) {
    http_response_code(400);
    exit('Invalid payment request.');
}

try {

    $pdo->beginTransaction();

    // Retrieve and lock the failed payment and its subscription.
    $stmt = $pdo->prepare("
        SELECT
            p.id,
            p.subscription_id,
            p.plan_id,
            p.amount,
            p.currency,
            p.payment_method,
            p.payment_type,
            p.target_plan_id,
            p.status AS payment_status,

            s.plan_id AS subscription_plan_id,
            s.status AS subscription_status,
            s.payment_status AS subscription_payment_status,
            s.end_date,

            current_plan.price AS current_plan_price,
            current_plan.is_active AS current_plan_active,

            target_plan.price AS target_plan_price,
            target_plan.is_active AS target_plan_active

        FROM payments p

        INNER JOIN subscriptions s
            ON s.id = p.subscription_id

        INNER JOIN membership_plans current_plan
            ON current_plan.id = s.plan_id

        LEFT JOIN membership_plans target_plan
            ON target_plan.id = p.target_plan_id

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

    // Only failed payments can be retried.
    if ($record['payment_status'] !== 'failed') {
        throw new Exception('This payment is not eligible for retry.');
    }

    $paymentType = $record['payment_type'];

    $subscriptionStatus = strtolower(
        $record['subscription_status']
    );

    $subscriptionPaymentStatus = strtolower(
        $record['subscription_payment_status']
    );

    $originalPlanId = $record['plan_id'];
    $currentPlanId = $record['subscription_plan_id'];

    if (
        $originalPlanId === null ||
        (int) $originalPlanId !== (int) $currentPlanId
    ) {
        throw new Exception(
            'The original payment plan no longer matches the subscription.'
        );
    }

    // Validate the original payment type and subscription state.
    if ($paymentType === 'subscription') {

        if (
            $subscriptionStatus !== 'pending' ||
            $subscriptionPaymentStatus !== 'unpaid' ||
            !$record['current_plan_active']
        ) {
            throw new Exception(
                'This subscription payment cannot be retried.'
            );
        }

        $targetPlanId = null;

    } elseif ($paymentType === 'upgrade') {

        // A failed upgrade must leave the existing membership active.
        if (
            $subscriptionStatus !== 'active' ||
            $subscriptionPaymentStatus !== 'paid' ||
            $record['end_date'] < date('Y-m-d')
        ) {
            throw new Exception(
                'The existing membership has no remaining eligible days for this upgrade retry.'
            );
        }

        $targetPlanId = $record['target_plan_id'];

        if (
            $targetPlanId === null ||
            $record['target_plan_price'] === null ||
            !$record['target_plan_active'] ||
            (float) $record['target_plan_price'] <=
                (float) $record['current_plan_price']
        ) {
            throw new Exception(
                'The original upgrade plan is no longer valid.'
            );
        }

    } else {

        throw new Exception('Unknown payment type.');

    }

    // Preserve the original payment amount.
    $originalAmount = number_format(
        (float) $record['amount'],
        2,
        '.',
        ''
    );

    // Check whether a pending payment already exists.
    $pendingCheck = $pdo->prepare("
        SELECT
            id,
            plan_id,
            amount,
            currency,
            payment_method,
            payment_type,
            target_plan_id

        FROM payments

        WHERE subscription_id = :subscription_id
          AND user_id = :user_id
          AND status = 'pending'

        ORDER BY created_at DESC, id DESC

        LIMIT 1

        FOR UPDATE
    ");

    $pendingCheck->execute([
        ':subscription_id' => $record['subscription_id'],
        ':user_id' => $userId
    ]);

    $existingPendingPayment = $pendingCheck->fetch(PDO::FETCH_ASSOC);

    if ($existingPendingPayment) {

        $pendingAmount = number_format(
            (float) $existingPendingPayment['amount'],
            2,
            '.',
            ''
        );

        $samePlan = (
            (int) $existingPendingPayment['plan_id'] ===
            (int) $originalPlanId
        );

        $sameTargetPlan = (
            $targetPlanId === null
                ? $existingPendingPayment['target_plan_id'] === null
                : (
                    (int) $existingPendingPayment['target_plan_id'] ===
                    (int) $targetPlanId
                )
        );

        $samePayment = (
            $existingPendingPayment['payment_type'] === $paymentType &&
            $samePlan &&
            $sameTargetPlan &&
            $pendingAmount === $originalAmount &&
            $existingPendingPayment['currency'] === $record['currency'] &&
            $existingPendingPayment['payment_method'] === $record['payment_method']
        );

        if (!$samePayment) {
            throw new Exception(
                'Another pending payment exists. Please resolve it first.'
            );
        }

    } else {

        // Generate a unique transaction reference.
        $transactionReference =
            'IRONCORE-' . strtoupper(bin2hex(random_bytes(8)));

        // Create a new pending payment using the original payment details.
        $insert = $pdo->prepare("
            INSERT INTO payments (
                user_id,
                subscription_id,
                plan_id,
                amount,
                currency,
                payment_method,
                transaction_reference,
                status,
                payment_type,
                target_plan_id
            )
            VALUES (
                :user_id,
                :subscription_id,
                :plan_id,
                :amount,
                :currency,
                :payment_method,
                :transaction_reference,
                'pending',
                :payment_type,
                :target_plan_id
            )
            RETURNING id
        ");

        $insert->execute([
            ':user_id' => $userId,
            ':subscription_id' => $record['subscription_id'],
            ':plan_id' => $originalPlanId,
            ':amount' => $originalAmount,
            ':currency' => $record['currency'],
            ':payment_method' => $record['payment_method'],
            ':transaction_reference' => $transactionReference,
            ':payment_type' => $paymentType,
            ':target_plan_id' => $targetPlanId
        ]);

        $newPaymentId = (int) $insert->fetchColumn();
    }

    // Commit the new or reused pending payment.
    $pdo->commit();

    // Restore the subscription reference for checkout.
    $_SESSION['subscription_id'] = (int) $record['subscription_id'];

    // Generate a fresh CSRF token.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    header('Location: payment-checkout.php');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Payment retry error: ' . $e->getMessage());

    http_response_code(400);

    exit(
        'Unable to retry this payment. Please return to your dashboard.'
    );
}
