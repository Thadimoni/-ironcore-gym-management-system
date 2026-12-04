<?php
require_once __DIR__ . '/auth.php';

// Only members can access membership selection.
if (($_SESSION['role'] ?? '') !== 'member') {
    header("Location: admin-dashboard.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Ensure a CSRF token exists.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Membership benefits.
$benefits = [
    "Basic" => [
        "Gym access"
    ],
    "Premium" => [
        "Gym access",
        "Group fitness classes"
    ],
    "Elite" => [
        "Full gym access",
        "Group fitness classes",
        "Personal training"
    ]
];

$currentMembership = null;
$pendingUpgradePlanId = null;

try {
    // Get active membership plans.
    $stmt = $pdo->prepare(
        "SELECT id, plan_name, description, price, duration_days
         FROM membership_plans
         WHERE is_active = TRUE
         ORDER BY price ASC"
    );

    $stmt->execute();
    $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Find the member's current active, paid and unexpired membership.
    $stmt = $pdo->prepare(
        "SELECT
            s.id,
            s.plan_id,
            s.start_date,
            s.end_date,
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
         ORDER BY s.created_at DESC, s.id DESC
         LIMIT 1"
    );

    $stmt->execute([':user_id' => $userId]);
    $currentMembership = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    // Check whether this membership already has a pending upgrade payment.
    if ($currentMembership) {
        $stmt = $pdo->prepare(
            "SELECT p.target_plan_id
             FROM payments p
             WHERE p.subscription_id = :subscription_id
               AND p.user_id = :user_id
               AND p.payment_type = 'upgrade'
               AND p.status = 'pending'
             ORDER BY p.created_at DESC, p.id DESC
             LIMIT 1"
        );

        $stmt->execute([
            ':subscription_id' => $currentMembership['id'],
            ':user_id' => $userId
        ]);

        $pendingUpgradePlanId = $stmt->fetchColumn();

        if ($pendingUpgradePlanId !== false) {
            $pendingUpgradePlanId = (int) $pendingUpgradePlanId;
        } else {
            $pendingUpgradePlanId = null;
        }
    }

} catch (PDOException $e) {
    error_log($e->getMessage());
    die("Unable to load membership plans. Please try again later.");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Membership Plans | IRONCORE</title>

    <link rel="stylesheet" href="style.css">
</head>

<body class="membership-page">

    <!-- MAIN NAVIGATION -->
    <header class="site-header">

        <nav class="site-nav">

            <a href="index.php" class="logo">
                IRON<span>CORE</span>.
            </a>

            <button
                class="menu-toggle"
                id="menu-toggle"
                type="button"
                aria-label="Open navigation"
                aria-expanded="false"
                aria-controls="nav-menu">
                ☰
            </button>

            <div class="nav-menu" id="nav-menu">

                <ul>
                    <li><a href="index.php">Home</a></li>
                    <li><a href="about.php">About</a></li>
                    <li><a href="programs.php">Programs</a></li>
                    <li><a href="trainers.php">Trainers</a></li>
                    <li><a href="membership.php" class="active">Membership</a></li>
                    <li><a href="contact.php">Contact</a></li>
                </ul>

            </div>

            <a href="register.php" class="header-join">
                JOIN NOW <span>→</span>
            </a>

        </nav>

    </header>


    <!-- MEMBERSHIP HERO -->
    <section class="membership-hero">

        <div class="membership-hero-content">

            <p class="dashboard-label">INVEST IN YOURSELF</p>

            <h1>
                CHOOSE YOUR <span>MEMBERSHIP</span>
            </h1>

            <p>
                The right commitment. The right environment.
                Your journey to a stronger you starts here.
            </p>

        </div>

    </section>


    <!-- MEMBERSHIP PLANS -->
    <main class="membership-container">

        <div class="membership-heading">

            <p class="dashboard-label">FIND YOUR FIT</p>

            <h2>Membership Plans</h2>

            <p>
                Choose the plan that matches your fitness goals
                and gives you the support you need.
            </p>

        </div>


        <?php if (count($plans) > 0): ?>

            <div class="membership-grid">

                <?php foreach ($plans as $plan): ?>

                    <?php
                    $isPremium = $plan["plan_name"] === "Premium";
                    ?>

                    <div class="membership-card <?php echo $isPremium ? 'membership-featured' : ''; ?>">

                        <?php if ($isPremium): ?>
                            <div class="membership-popular">
                                MOST POPULAR
                            </div>
                        <?php endif; ?>


                        <h3>
                            <?php echo htmlspecialchars($plan["plan_name"]); ?>
                        </h3>


                        <p class="membership-description">
                            <?php echo htmlspecialchars($plan["description"] ?? ""); ?>
                        </p>


                        <div class="membership-price">

                            ₦<?php echo number_format((float)$plan["price"]); ?>

                            <span>
                                / <?php echo (int)$plan["duration_days"]; ?> days
                            </span>

                        </div>


                        <div class="membership-divider"></div>


                        <p class="membership-includes">
                            PLAN INCLUDES
                        </p>


                        <ul class="membership-benefits">

                            <?php foreach ($benefits[$plan["plan_name"]] ?? [] as $benefit): ?>

                                <li>
                                    <span>✓</span>
                                    <?php echo htmlspecialchars($benefit); ?>
                                </li>

                            <?php endforeach; ?>

                        </ul>


                        <div class="membership-duration">

                            Membership duration:

                            <strong>
                                <?php echo (int)$plan["duration_days"]; ?> days
                            </strong>

                        </div>


<?php
$isCurrentPlan = (
    $currentMembership &&
    (int) $currentMembership['plan_id'] === (int) $plan['id']
);

$isHigherPlan = (
    $currentMembership &&
    (float) $plan['price'] > (float) $currentMembership['price']
);

$canUpgrade = $currentMembership && $isHigherPlan;

$canContinuePendingUpgrade = (
    $pendingUpgradePlanId !== null &&
    $pendingUpgradePlanId === (int) $plan['id']
);

$isBlockedByPendingUpgrade = (
    $pendingUpgradePlanId !== null &&
    !$canContinuePendingUpgrade
);
?>

<?php if ($isCurrentPlan): ?>

    <button type="button" class="membership-select" disabled>
        CURRENT PLAN
    </button>

<?php elseif ($currentMembership && !$canUpgrade): ?>

    <button type="button" class="membership-select" disabled>
        <?php echo $plan['price'] < $currentMembership['price']
            ? 'LOWER PLAN'
            : 'CURRENT PLAN'; ?>
    </button>

<?php elseif ($isBlockedByPendingUpgrade): ?>

    <button type="button" class="membership-select" disabled>
        UPGRADE PENDING
    </button>

<?php else: ?>

                <form
                    action="<?php echo $currentMembership
                        ? 'upgrade-membership.php'
                        : 'subscribe.php'; ?>"
                    method="POST"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo htmlspecialchars(
                            $_SESSION['csrf_token'],
                            ENT_QUOTES,
                            'UTF-8'
                        ); ?>"
                    >

                    <input
                        type="hidden"
                        name="plan_id"
                        value="<?php echo (int) $plan['id']; ?>"
                    >

                    <button type="submit" class="membership-select">
                        <?php
                        echo $currentMembership
                            ? ($canContinuePendingUpgrade
                                ? 'CONTINUE PAYMENT'
                                : 'UPGRADE PLAN')
                            : 'SELECT PLAN';
                        ?>
                        <span>→</span>
                    </button>

                </form>

            <?php endif; ?>



                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <p class="membership-empty">
                No membership plans are currently available.
            </p>

        <?php endif; ?>


        <a href="dashboard.php" class="membership-return">
            ← Return to Dashboard
        </a>

    </main>


    <!-- SHARED FOOTER -->
    <footer class="site-footer">

        <div class="footer-brand">

            <a href="index.php" class="logo">
                IRON<span>CORE</span>.
            </a>

            <p>Build strength. Stay disciplined. Be unstoppable.</p>

        </div>


        <div class="footer-links">

            <a href="index.php">Home</a>
            <a href="about.php">About</a>
            <a href="programs.php">Programs</a>
            <a href="trainers.php">Trainers</a>
            <a href="membership.php">Membership</a>
            <a href="contact.php">Contact</a>

        </div>


        <a href="#" class="back-to-top">
            Back to Top ↑
        </a>


        <p class="copyright">
            © <span id="year">2026</span> IRONCORE FITNESS. All rights reserved.
        </p>

    </footer>


    <script src="script.js?v=2"></script>

</body>
</html>