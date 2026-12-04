<?php

require_once __DIR__ . '/auth.php';

// Only members can access subscription confirmation.
if (($_SESSION['role'] ?? '') !== 'member') {
    header('Location: admin-dashboard.php');
    exit;
}

// Ensure a subscription reference exists.
if (empty($_SESSION["subscription_id"])) {
    header("Location: dashboard.php");
    exit;
}

$userId = (int) $_SESSION["user_id"];
$subscriptionId = (int) $_SESSION["subscription_id"];

try {
    $stmt = $pdo->prepare(
        "SELECT
            s.id,
            s.start_date,
            s.end_date,
            s.status,
            s.payment_status,
            m.plan_name,
            m.price
         FROM subscriptions s
         JOIN membership_plans m ON s.plan_id = m.id
         WHERE s.id = :subscription_id
         AND s.user_id = :user_id
         LIMIT 1"
    );

    $stmt->execute([
        "subscription_id" => $subscriptionId,
        "user_id" => $userId
    ]);

    $subscription = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$subscription) {
        unset($_SESSION["subscription_id"]);
        header("Location: dashboard.php");
        exit;
    }

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Unable to load your subscription details.");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Subscription Confirmation | IRONCORE</title>

    <link rel="stylesheet" href="style.css">
</head>

<body class="membership-page">

    <main class="membership-container">

        <div class="membership-card subscription-confirmation-card">

            <h2>Subscription Created!</h2>

            <p class="confirmation-intro">
                Your membership selection has been recorded successfully.
            </p>

            <div class="confirmation-details">

                <div class="confirmation-row">
                    <span>Plan</span>
                    <strong>
                        <?php echo htmlspecialchars($subscription["plan_name"]); ?>
                    </strong>
                </div>

                <div class="confirmation-row">
                    <span>Amount</span>
                    <strong>
                        ₦<?php echo number_format((float)$subscription["price"]); ?>
                    </strong>
                </div>

                <div class="confirmation-row">
                    <span>Start Date</span>
                    <strong>
                        <?php echo date("d M Y", strtotime($subscription["start_date"])); ?>
                    </strong>
                </div>

                <div class="confirmation-row">
                    <span>End Date</span>
                    <strong>
                        <?php echo date("d M Y", strtotime($subscription["end_date"])); ?>
                    </strong>
                </div>

                <div class="confirmation-row">
                    <span>Subscription Status</span>
                    <strong class="pending-text">
                        <?php echo htmlspecialchars(ucfirst($subscription["status"])); ?>
                    </strong>
                </div>

                <div class="confirmation-row">
                    <span>Payment Status</span>
                    <strong class="pending-text">
                        <?php echo htmlspecialchars(ucfirst($subscription["payment_status"])); ?>
                    </strong>
                </div>

            </div>

            <p class="confirmation-notice">
                Your membership will become active after successful payment verification.
            </p>

            <a href="payment-checkout.php" class="membership-select confirmation-button">
                PROCEED TO PAYMENT
            </a>


            <a href="dashboard.php" class="subscription-dashboard-link">
                RETURN TO DASHBOARD
            </a>

        </div>

    </main>

</body>
</html>
