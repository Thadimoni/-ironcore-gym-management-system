<?php

require_once __DIR__ . '/auth.php';

// Only members can access payment results.
if (($_SESSION['role'] ?? '') !== 'member') {
    header('Location: admin-dashboard.php');
    exit;
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$paymentId = filter_var($_SESSION['payment_id'] ?? null, FILTER_VALIDATE_INT);
$result = $_SESSION['payment_result'] ?? null;

if (
    $userId === false ||
    $userId < 1 ||
    $paymentId === false ||
    $paymentId < 1 ||
    !is_string($result) ||
    !in_array($result, ['success', 'failed'], true)
) {
    unset($_SESSION['payment_result'], $_SESSION['payment_id']);
    header('Location: dashboard.php');
    exit;
}

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

try {

    // Retrieve the exact payment and its associated subscription.
    $stmt = $pdo->prepare("
        SELECT
            p.id AS payment_id,
            p.amount,
            p.currency,
            p.transaction_reference,
            p.payment_type,
            p.target_plan_id,
            p.status AS payment_status,

            s.status AS subscription_status,
            s.payment_status AS subscription_payment_status,
            s.start_date,
            s.end_date,

            current_plan.plan_name AS current_plan_name,
            target_plan.plan_name AS target_plan_name

        FROM payments p

        INNER JOIN subscriptions s
            ON s.id = p.subscription_id

        INNER JOIN membership_plans current_plan
            ON current_plan.id = s.plan_id

        LEFT JOIN membership_plans target_plan
            ON target_plan.id = p.target_plan_id

        WHERE p.id = :payment_id
          AND p.user_id = :user_id
          AND p.status = :payment_status
    ");

    $stmt->execute([
        ':payment_id' => $paymentId,
        ':user_id' => $userId,
        ':payment_status' => $result === 'success'
            ? 'successful'
            : 'failed'
    ]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        throw new Exception('Payment result could not be found.');
    }

    $isUpgrade = $payment['payment_type'] === 'upgrade';

    // Determine the plan to display.
    if ($isUpgrade && $result === 'failed') {

        if (empty($payment['target_plan_name'])) {
            throw new Exception('Upgrade target plan could not be found.');
        }

        // Show the attempted upgrade plan.
        $displayPlanName = $payment['target_plan_name'];

    } else {

        // For successful upgrades and ordinary subscriptions,
        // the subscription now points to the correct plan.
        $displayPlanName = $payment['current_plan_name'];
    }

    // Clear the result session only after successfully retrieving it.
    unset(
        $_SESSION['payment_result'],
        $_SESSION['payment_id']
    );

} catch (Throwable $e) {

    error_log('Payment result error: ' . $e->getMessage());

    http_response_code(500);

    exit('Unable to load your payment result. Please contact the administrator.');
}

function h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Payment Result | IRONCORE</title>

    <link rel="stylesheet" href="style.css">

    <style>
        .payment-result-section {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px 20px;
            background: #111;
        }

        .payment-result-card {
            width: 100%;
            max-width: 460px;
            padding: 30px;
            background: #1b1b1b;
            border: 1px solid #333;
            border-radius: 12px;
            color: #fff;
            text-align: center;
        }

        .payment-result-card h1 {
            font-size: 25px;
            margin-bottom: 12px;
        }

        .payment-result-card p {
            color: #aaa;
            line-height: 1.7;
        }

        .result-status {
            margin: 22px 0;
            padding: 15px;
            border-radius: 6px;
            font-weight: 700;
        }

        .result-success {
            color: #7ee0a0;
            background: rgba(46, 204, 113, 0.12);
        }

        .result-failed {
            color: #ff8585;
            background: rgba(231, 76, 60, 0.12);
        }

        .result-details {
            margin: 20px 0;
            text-align: left;
        }

        .result-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #333;
        }

        .result-row span {
            color: #aaa;
        }

        .result-row strong {
            text-align: right;
        }

        .result-button {
            display: block;
            width: 100%;
            padding: 14px;
            margin-top: 20px;
            border-radius: 6px;
            background: #ff6b00;
            color: #fff;
            text-decoration: none;
            font-weight: 700;
        }

        .retry-link {
            display: inline-block;
            margin-top: 18px;
            color: #ff6b00;
            text-decoration: none;
        }

        @media (max-width: 500px) {
            .payment-result-card {
                padding: 24px 18px;
            }
        }
    </style>
</head>

<body>

<section class="payment-result-section">
    <div class="payment-result-card">

        <?php if ($result === 'success'): ?>

            <h1>Payment Successful!</h1>

            <div class="result-status result-success">
                Your demo payment was successful.
            </div>

            <p>
                <?php if ($isUpgrade): ?>
                    Congratulations! Your IRONCORE membership has been upgraded successfully.
                <?php else: ?>
                    Your IRONCORE membership has been activated successfully.
                <?php endif; ?>
            </p>

            <div class="result-details">

                <div class="result-row">
                    <span>Membership Plan</span>
                    <strong><?= h($displayPlanName) ?></strong>
                </div>

                <div class="result-row">
                    <span>Amount</span>
                    <strong>
                        <?= h($payment['currency']) ?>
                        <?= number_format((float) $payment['amount'], 2) ?>
                    </strong>
                </div>

                <div class="result-row">
                    <span>Payment Status</span>
                    <strong>Paid</strong>
                </div>

                <div class="result-row">
                    <span>Membership Status</span>
                    <strong>Active</strong>
                </div>

                <div class="result-row">
                    <span>Start Date</span>
                    <strong><?= date('d M Y', strtotime($payment['start_date'])) ?></strong>
                </div>

                <div class="result-row">
                    <span>End Date</span>
                    <strong><?= date('d M Y', strtotime($payment['end_date'])) ?></strong>
                </div>

            </div>

            <a href="dashboard.php" class="result-button">
                GO TO DASHBOARD
            </a>

        <?php else: ?>

            <h1>Payment Failed</h1>

            <div class="result-status result-failed">
                Your demo payment was unsuccessful.
            </div>

                <p>
                        <?php if ($isUpgrade): ?>
                            Your upgrade payment was unsuccessful. Your existing
                            membership remains active and unchanged.
                        <?php else: ?>
                            Your payment was not completed. Your membership remains
                            pending and has not been activated.
                        <?php endif; ?>
                    </p>
                                <div class="result-details">

                <div class="result-row">
                    <span>Membership Plan</span>
                    <strong><?= h($displayPlanName) ?></strong>
                </div>

                <div class="result-row">
                    <span>Amount</span>
                    <strong>
                        <?= h($payment['currency']) ?>
                        <?= number_format((float) $payment['amount'], 2) ?>
                    </strong>
                </div>

                <div class="result-row">
                    <span>Payment Status</span>
                    <strong>Failed</strong>
                </div>

                    <div class="result-row">
                        <span>Membership Status</span>
                        <strong>
                            <?= $isUpgrade ? 'Active' : 'Pending' ?>
                        </strong>
                    </div>

                    <?php if ($isUpgrade): ?>
                        <div class="result-row">
                            <span>Current Membership</span>
                            <strong><?= h($payment['current_plan_name']) ?></strong>
                        </div>
                    <?php endif; ?>

            </div>

            <form action="retry-payment.php" method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= h($_SESSION['csrf_token'] ?? '') ?>"
            >

            <input
                type="hidden"
                name="payment_id"
                value="<?= h($payment['payment_id']) ?>"
            >

            <button type="submit" class="result-button">
                TRY PAYMENT AGAIN
            </button>

        </form>

        <a href="dashboard.php" class="retry-link">
            RETURN TO DASHBOARD
        </a>

        <?php endif; ?>

        <p style="font-size: 12px; margin-top: 18px;">
            Local demo simulation only. No real payment was made.
        </p>

    </div>
</section>

</body>
</html>
