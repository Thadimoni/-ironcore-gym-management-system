<?php

require_once __DIR__ . '/auth.php';

// Only members can access payment checkout.
if (($_SESSION['role'] ?? '') !== 'member') {
    header('Location: admin-dashboard.php');
    exit;
}

require_once __DIR__ . '/demo-guard.php';

$userId = $_SESSION['user_id'];
$subscriptionId = $_SESSION['subscription_id'] ?? null;

if (!$subscriptionId) {
    header('Location: dashboard.php');
    exit;
}

function h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Create a CSRF token for the payment form.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

try {
    // Retrieve this member's subscription and its plan.
    $subscriptionQuery = $pdo->prepare("
        SELECT
            s.id,
            s.status,
            s.payment_status,
            s.start_date,
            s.end_date,
            mp.plan_name,
            mp.price,
            mp.duration_days
        FROM subscriptions s
        JOIN membership_plans mp ON mp.id = s.plan_id
        WHERE s.id = :subscription_id
          AND s.user_id = :user_id
        LIMIT 1
    ");

    $subscriptionQuery->execute([
        ':subscription_id' => $subscriptionId,
        ':user_id' => $userId
    ]);

    $subscription = $subscriptionQuery->fetch(PDO::FETCH_ASSOC);

    if (!$subscription) {
        unset($_SESSION['subscription_id']);
        header('Location: dashboard.php');
        exit;
    }

// Determine the expected payment type from the subscription state.
$expectedPaymentType = (
    $subscription['payment_status'] === 'paid'
        ? 'upgrade'
        : 'subscription'
);

// Retrieve the latest pending payment of the expected type.
$paymentQuery = $pdo->prepare("
    SELECT
        p.id,
        p.amount,
        p.currency,
        p.transaction_reference,
        p.status,
        p.payment_type,
        p.target_plan_id,
        target.plan_name AS target_plan_name,
        target.duration_days AS target_duration_days

    FROM payments p

    LEFT JOIN membership_plans target
        ON target.id = p.target_plan_id

    WHERE p.subscription_id = :subscription_id
      AND p.user_id = :user_id
      AND p.status = 'pending'
      AND p.payment_type = :payment_type

    ORDER BY p.created_at DESC, p.id DESC

    LIMIT 1
");

$paymentQuery->execute([
    ':subscription_id' => $subscriptionId,
    ':user_id' => $userId,
    ':payment_type' => $expectedPaymentType
]);

$payment = $paymentQuery->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Payment checkout error: ' . $e->getMessage());
    http_response_code(500);
    exit('Something went wrong while loading your payment. Please try again.');
}

if (
    $subscription['payment_status'] !== 'paid' &&
    strtolower((string) $subscription['status']) !== 'pending'
) {
    // Cancelled or expired subscriptions cannot be paid for.
    $payment = false;
}

if (!$payment) {

    if ($subscription['payment_status'] === 'paid') {
        header('Location: dashboard.php');
        exit;
    }

    $paymentUnavailable = true;

} else {

    $paymentUnavailable = false;

    // Determine which plan checkout should display.
    if ($payment['payment_type'] === 'upgrade') {

        if (
            empty($payment['target_plan_id']) ||
            empty($payment['target_plan_name']) ||
            empty($payment['target_duration_days'])
        ) {
            error_log('Upgrade payment is missing its target plan.');
            http_response_code(500);
            exit('Unable to load the selected upgrade plan.');
        }

        $displayPlanName = $payment['target_plan_name'];
        $displayDuration = $payment['target_duration_days'];

    } elseif ($payment['payment_type'] === 'subscription') {

        $displayPlanName = $subscription['plan_name'];
        $displayDuration = $subscription['duration_days'];

    } else {

        error_log('Invalid payment type encountered.');
        http_response_code(500);
        exit('Unable to process this payment.');
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demo Payment Checkout | IRONCORE</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .demo-checkout-section {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 50px 20px;
            background: #111;
        }

        .demo-checkout-card {
            width: 100%;
            max-width: 550px;
            padding: 35px;
            background: #1b1b1b;
            border: 1px solid #333;
            border-radius: 12px;
            color: #fff;
        }

        .demo-checkout-card h1 {
            margin-bottom: 10px;
            font-size: 28px;
        }

        .demo-checkout-card .checkout-intro {
            color: #aaa;
            margin-bottom: 25px;
            line-height: 1.6;
        }

        .demo-notice {
            padding: 13px 15px;
            margin-bottom: 25px;
            background: rgba(255, 107, 0, 0.12);
            border-left: 3px solid #ff6b00;
            color: #ffc49e;
            font-size: 14px;
            line-height: 1.5;
        }

        .checkout-detail {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid #333;
        }

        .checkout-detail span:first-child {
            color: #aaa;
        }

        .checkout-detail strong {
            text-align: right;
        }

        .checkout-total {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 22px 0;
            font-size: 18px;
        }

        .checkout-total strong {
            color: #ff6b00;
            font-size: 25px;
        }

        .demo-payment-form {
            display: grid;
            gap: 12px;
            margin-top: 15px;
        }

        .demo-payment-button {
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 6px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
        }

        .demo-success-button {
            background: #ff6b00;
            color: #fff;
        }

        .demo-failure-button {
            background: #333;
            color: #fff;
            border: 1px solid #666;
        }

        .demo-payment-button:hover {
            opacity: 0.88;
        }

        .checkout-back-link {
            display: inline-block;
            margin-top: 22px;
            color: #ff6b00;
            text-decoration: none;
        }

        .payment-unavailable {
            color: #ddd;
            line-height: 1.7;
        }

        @media (max-width: 500px) {
            .demo-checkout-card {
                padding: 25px 20px;
            }

            .demo-checkout-card h1 {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

<section class="demo-checkout-section">
    <div class="demo-checkout-card">

        <h1>Payment Checkout</h1>

        <p class="checkout-intro">
            Complete your IRONCORE membership payment using our local demo checkout.
        </p>

        <div class="demo-notice">
            <strong>Demo Mode:</strong>
            This is a local payment simulation. No real money will be charged
            and no card details are required.
        </div>

        <?php if ($paymentUnavailable): ?>

            <div class="payment-unavailable">
                <h2>Payment unavailable</h2>
                <p>
                    We couldn't find a pending payment for this subscription.
                    Please return to your dashboard or contact the administrator.
                </p>

                <a href="dashboard.php" class="checkout-back-link">
                    Return to Dashboard
                </a>
            </div>

        <?php else: ?>

            <div class="checkout-detail">
                <span>Membership Plan</span>
                <strong><?= h($displayPlanName) ?></strong>
            </div>

            <div class="checkout-detail">
                <span>Duration</span>
                <strong><?= h($displayDuration) ?> days</strong>
            </div>

            <div class="checkout-detail">
                <span>Transaction Reference</span>
                <strong><?= h($payment['transaction_reference']) ?></strong>
            </div>

            <div class="checkout-total">
                <span>Total Amount</span>
                <strong>
                    <?= h($payment['currency']) ?>
                    <?= number_format((float) $payment['amount'], 2) ?>
                </strong>
            </div>

            <form action="process-demo-payment.php" method="POST" class="demo-payment-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= h($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="payment_id"
                    value="<?= h($payment['id']) ?>"
                >

                <button
                    type="submit"
                    name="payment_action"
                    value="success"
                    class="demo-payment-button demo-success-button"
                >
                    Simulate Successful Payment
                </button>

                <button
                    type="submit"
                    name="payment_action"
                    value="fail"
                    class="demo-payment-button demo-failure-button"
                >
                    Simulate Failed Payment
                </button>

            </form>

            <a href="dashboard.php" class="checkout-back-link">
                Cancel and Return to Dashboard
            </a>

        <?php endif; ?>

    </div>
</section>

</body>
</html>
