<?php

require_once __DIR__ . '/auth.php';

// Only members can subscribe.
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

$userId = (int) $_SESSION['user_id'];

$planId = filter_input(
    INPUT_POST,
    'plan_id',
    FILTER_VALIDATE_INT
);

if (!$planId || $planId < 1) {
    die("Invalid membership plan selected.");
}

try {
    // Confirm that the selected plan exists and is active.
    try {
        $stmt = $pdo->prepare("
            SELECT
                id,
                plan_name,
                price,
                duration_days
            FROM membership_plans
            WHERE id = :plan_id
              AND is_active = TRUE
        ");

        error_log('SUBSCRIBE DEBUG: Plan statement prepared successfully. Plan ID: ' . $planId);

        $stmt->execute([
            ':plan_id' => $planId
        ]);

        error_log('SUBSCRIBE DEBUG: Plan statement executed successfully.');
    } catch (PDOException $e) {
        error_log('SUBSCRIBE PLAN QUERY ERROR: ' . $e->getMessage());
        throw $e;
    }

    $plan = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        throw new Exception("This membership plan is unavailable.");
    }

    // Start the transaction after confirming the plan is available.
    $pdo->beginTransaction();
    error_log('SUBSCRIBE DEBUG: Transaction started successfully.');

    // Expire stale pending subscriptions (never paid, term already over)
    // and void their waiting payments, so they cannot block a new selection.
    $expire = $pdo->prepare("
        UPDATE subscriptions
        SET status = 'expired'
        WHERE user_id = :user_id
          AND status = 'pending'
          AND end_date < CURRENT_DATE
        RETURNING id
    ");
    error_log('SUBSCRIBE DEBUG: About to expire old subscriptions');
    $expire->execute([':user_id' => $userId]);
    error_log('SUBSCRIBE DEBUG: Expiry query executed');

    foreach ($expire->fetchAll(PDO::FETCH_COLUMN) as $expiredId) {
        $pdo->prepare("
            UPDATE payments SET status = 'failed'
            WHERE subscription_id = :id AND status = 'pending'
        ")->execute([':id' => $expiredId]);
    }

    // Check for an existing pending or active subscription.
    $check = $pdo->prepare("
        SELECT
            s.id,
            s.status,
            s.payment_status,
            s.plan_id,
            mp.price
        FROM subscriptions s
        INNER JOIN membership_plans mp
            ON s.plan_id = mp.id
        WHERE s.user_id = :user_id
        AND s.status IN ('pending', 'active')
        AND s.end_date >= CURRENT_DATE
        ORDER BY s.id DESC
        LIMIT 1
        FOR UPDATE OF s
    ");

    $check->execute([
        ':user_id' => $userId
    ]);
    error_log('SUBSCRIBE DEBUG: Existing subscription query executed successfully.');

    $existing = $check->fetch(PDO::FETCH_ASSOC);


    // If a pending subscription already exists,
    // make sure it has a corresponding payment record.
    if ($existing) {

        $subscriptionId = (int) $existing['id'];

        if (
            strtolower($existing['status']) === 'pending' &&
            (int) $existing['plan_id'] !== (int) $planId
        ) {
            // The member picked a different plan before paying:
            // switch the pending subscription and its pending payment.
            $today = new DateTimeImmutable('today');
            $newEnd = $today->modify('+' . (int) $plan['duration_days'] . ' days');

            try {
                $updateSubscription = $pdo->prepare("
                    UPDATE subscriptions
                    SET plan_id = :plan_id,
                        start_date = :start_date,
                        end_date = :end_date
                    WHERE id = :id
                ");

                $updateSubscription->execute([
                    ':plan_id' => $planId,
                    ':start_date' => $today->format('Y-m-d'),
                    ':end_date' => $newEnd->format('Y-m-d'),
                    ':id' => $subscriptionId
                ]);

                error_log('SUBSCRIBE DEBUG: Subscription update executed successfully.');

            } catch (PDOException $e) {
                error_log('SUBSCRIBE SUBSCRIPTION UPDATE ERROR: ' . $e->getMessage());
                throw $e;
            }

            $switchPayment = $pdo->prepare("
                UPDATE payments
                SET plan_id = :plan_id, amount = :amount
                WHERE subscription_id = :id
                  AND status = 'pending'
                  AND payment_type = 'subscription'
            ");
            $switchPayment->execute([
                ':plan_id' => $planId,
                ':amount' => $plan['price'],
                ':id' => $subscriptionId
            ]);

            // Earlier payment already failed: open a fresh pending one.
            if ($switchPayment->rowCount() === 0) {
                $pdo->prepare("
                    INSERT INTO payments (
                        user_id, subscription_id, plan_id, amount, currency,
                        payment_method, transaction_reference, status
                    )
                    VALUES (
                        :user_id, :subscription_id, :plan_id, :amount, 'NGN',
                        'Demo Payment', :reference, 'pending'
                    )
                ")->execute([
                    ':user_id' => $userId,
                    ':subscription_id' => $subscriptionId,
                    ':plan_id' => $planId,
                    ':amount' => $plan['price'],
                    ':reference' => 'IRONCORE-' . strtoupper(bin2hex(random_bytes(8)))
                ]);
            }

            $existing['plan_id'] = $planId;
            $existing['price'] = $plan['price'];
        }

        if (strtolower($existing['status']) === 'pending') {

            $paymentCheck = $pdo->prepare("
                SELECT id
                FROM payments
                WHERE subscription_id = :subscription_id
                  AND user_id = :user_id
                  AND status = 'pending'
                  AND payment_type = 'subscription'
                LIMIT 1
            ");

            $paymentCheck->execute([
                ':subscription_id' => $subscriptionId,
                ':user_id' => $userId
            ]);

            $existingPayment = $paymentCheck->fetchColumn();

            // Create the missing payment record if necessary.
            if (!$existingPayment) {

                $transactionReference =
                    'IRONCORE-' . strtoupper(bin2hex(random_bytes(8)));

                $paymentInsert = $pdo->prepare("
                    INSERT INTO payments (
                        user_id,
                        subscription_id,
                        plan_id,
                        amount,
                        currency,
                        payment_method,
                        transaction_reference,
                        status
                    )
                    VALUES (
                        :user_id,
                        :subscription_id,
                        :plan_id,
                        :amount,
                        :currency,
                        :payment_method,
                        :transaction_reference,
                        :status
                    )
                ");

                $paymentInsert->execute([
                    ':user_id' => $userId,
                    ':subscription_id' => $subscriptionId,
                    ':plan_id' => $existing['plan_id'],
                    ':amount' => $existing['price'],
                    ':currency' => 'NGN',
                    ':payment_method' => 'Demo Payment',
                    ':transaction_reference' => $transactionReference,
                    ':status' => 'pending'
                ]);
            }
        }

        $pdo->commit();

        $_SESSION['subscription_id'] = $subscriptionId;

        header("Location: subscription-success.php");
        exit;
    }


    // Calculate subscription dates.
    $startDate = new DateTimeImmutable('today');

    $endDate = $startDate->modify(
        '+' . (int) $plan['duration_days'] . ' days'
    );


    // Create the pending subscription.
    $insert = $pdo->prepare("
        INSERT INTO subscriptions (
            user_id,
            plan_id,
            start_date,
            end_date,
            status,
            payment_status
        )
        VALUES (
            :user_id,
            :plan_id,
            :start_date,
            :end_date,
            :status,
            :payment_status
        )
        RETURNING id
    ");

    $insert->execute([
        ':user_id' => $userId,
        ':plan_id' => $planId,
        ':start_date' => $startDate->format('Y-m-d'),
        ':end_date' => $endDate->format('Y-m-d'),
        ':status' => 'pending',
        ':payment_status' => 'unpaid'
    ]);

    $subscriptionId = (int) $insert->fetchColumn();


    // Generate a unique transaction reference.
    $transactionReference =
        'IRONCORE-' . strtoupper(bin2hex(random_bytes(8)));


    // Create the corresponding pending payment.
    $paymentInsert = $pdo->prepare("
        INSERT INTO payments (
            user_id,
            subscription_id,
            plan_id,
            amount,
            currency,
            payment_method,
            transaction_reference,
            status
        )
        VALUES (
            :user_id,
            :subscription_id,
            :plan_id,
            :amount,
            :currency,
            :payment_method,
            :transaction_reference,
            :status
        )
    ");

    $paymentInsert->execute([
        ':user_id' => $userId,
        ':subscription_id' => $subscriptionId,
        ':plan_id' => $planId,
        ':amount' => $plan['price'],
        ':currency' => 'NGN',
        ':payment_method' => 'Demo Payment',
        ':transaction_reference' => $transactionReference,
        ':status' => 'pending'
    ]);


    // Save subscription ID in the session.
    $_SESSION['subscription_id'] = $subscriptionId;


    // Commit both records together.
    $pdo->commit();


    // Redirect to the existing confirmation page.
    header("Location: subscription-success.php");
    exit;


} catch (Throwable $e) {

    // Roll back both inserts if anything fails.
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

   error_log((string) $e);

    // A parallel request already created this member's pending subscription.
    if ($e instanceof PDOException && $e->getCode() === '23505') {
        header("Location: membership.php");
        exit;
    }

    die(
        "Unable to process your membership selection. Please try again."
    );
}
