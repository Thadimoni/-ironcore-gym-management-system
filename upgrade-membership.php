<?php

require_once __DIR__ . '/auth.php';

// Only members can upgrade.
if (($_SESSION['role'] ?? '') !== 'member') {
    header("Location: admin-dashboard.php");
    exit;
}

// Only accept POST requests.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: membership.php");
    exit;
}

// Validate CSRF token.
$sessionToken = $_SESSION['csrf_token'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($sessionToken) ||
    $sessionToken === '' ||
    !is_string($submittedToken) ||
    $submittedToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit('Invalid form submission. Please refresh and try again.');
}

$userId = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($userId === false || $userId < 1) {
    http_response_code(403);
    exit('Invalid session. Please sign in again.');
}

$planId = filter_input(
    INPUT_POST,
    'plan_id',
    FILTER_VALIDATE_INT
);

if ($planId === false || $planId === null || $planId < 1) {
    http_response_code(400);
    exit('Invalid membership plan selected.');
}

try {

    $pdo->beginTransaction();

    // Lock and retrieve the member's current subscription.
    $currentStmt = $pdo->prepare("
        SELECT
            s.id,
            s.plan_id,
            s.end_date,
            GREATEST(0, s.end_date - CURRENT_DATE) AS remaining_days,
            s.status,
            s.payment_status,
            mp.plan_name,
            mp.price,
            mp.duration_days
        FROM subscriptions s
        INNER JOIN membership_plans mp
            ON mp.id = s.plan_id
        WHERE s.user_id = :user_id
          AND s.status = 'active'
          AND s.payment_status = 'paid'
          AND s.end_date >= CURRENT_DATE
        ORDER BY s.id DESC
        LIMIT 1
        FOR UPDATE OF s
    ");

    $currentStmt->execute([
        ':user_id' => $userId
    ]);

    $current = $currentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$current) {
        throw new DomainException(
            'You need an active membership to upgrade.'
        );
    }

    $subscriptionId = (int) $current['id'];

    // Retrieve the selected active plan.
    $targetStmt = $pdo->prepare("
        SELECT
            id,
            plan_name,
            price,
            duration_days
        FROM membership_plans
        WHERE id = :plan_id
          AND is_active = TRUE
    ");

    $targetStmt->execute([
        ':plan_id' => $planId
    ]);

    $target = $targetStmt->fetch(PDO::FETCH_ASSOC);

    if (!$target) {
        throw new DomainException(
            'The selected membership plan is unavailable.'
        );
    }

    // Prevent selecting the same plan or a lower-priced plan.
    if ((float) $target['price'] <= (float) $current['price']) {
        throw new DomainException(
            'You can only upgrade to a higher-priced membership plan.'
        );
    }

    // Check whether an upgrade payment is already pending.
    $pendingStmt = $pdo->prepare("
        SELECT id, target_plan_id
        FROM payments
        WHERE subscription_id = :subscription_id
          AND user_id = :user_id
          AND payment_type = 'upgrade'
          AND status = 'pending'
        ORDER BY created_at DESC, id DESC
        LIMIT 1
        FOR UPDATE
    ");

    $pendingStmt->execute([
        ':subscription_id' => $subscriptionId,
        ':user_id' => $userId
    ]);

    $pendingPayment = $pendingStmt->fetch(PDO::FETCH_ASSOC);

    if ($pendingPayment) {

        // Allow the member to continue the same pending upgrade.
        if ((int) $pendingPayment['target_plan_id'] !== $planId) {
            throw new DomainException(
                'You already have a pending upgrade payment. Please complete or resolve it first.'
            );
        }

        $_SESSION['subscription_id'] = $subscriptionId;

        $pdo->commit();

        header("Location: payment-checkout.php");
        exit;
    }

    $remainingDays = (int) $current['remaining_days'];

    // Calculate the unused value of the current membership.
    $currentDailyValue =
        (float) $current['price'] /
        (int) $current['duration_days'];

    $unusedCredit = $currentDailyValue * $remainingDays;

    // Calculate the prorated upgrade amount.
    $upgradeAmount = round(
        (float) $target['price'] - $unusedCredit,
        2
    );

    if ($upgradeAmount <= 0) {
        throw new DomainException(
            'Unable to calculate a valid upgrade payment.'
        );
    }

    // Generate a unique transaction reference.
    $transactionReference =
        'IRONCORE-' . strtoupper(bin2hex(random_bytes(8)));

    // Create the pending upgrade payment.
    $paymentInsert = $pdo->prepare("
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
            :status,
            :payment_type,
            :target_plan_id
        )
        RETURNING id
    ");

    $paymentInsert->execute([
        ':user_id' => $userId,
        ':subscription_id' => $subscriptionId,
        ':plan_id' => $current['plan_id'],
        ':amount' => $upgradeAmount,
        ':currency' => 'NGN',
        ':payment_method' => 'Demo Payment',
        ':transaction_reference' => $transactionReference,
        ':status' => 'pending',
        ':payment_type' => 'upgrade',
        ':target_plan_id' => $planId
    ]);

    if ($paymentInsert->fetchColumn() === false) {
        throw new RuntimeException('The upgrade payment was not created.');
    }

    // Preserve the existing subscription ID for checkout.
    $_SESSION['subscription_id'] = $subscriptionId;

    $pdo->commit();

    header("Location: payment-checkout.php");
    exit;

} catch (DomainException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(409);

    exit(
        htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Membership upgrade error: ' . $e->getMessage()
    );

    http_response_code(500);

    exit(
        'Unable to process your upgrade request. Please try again.'
    );
}
