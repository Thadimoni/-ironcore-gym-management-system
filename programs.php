<?php
require_once __DIR__ . '/session.php';

require_once 'database.php';

$page_title = "Our Programs | IRONCORE";

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$isLoggedIn = $userId !== false && $userId > 0;
$isAdmin = $isLoggedIn && (($_SESSION['role'] ?? '') === 'admin');
$isMember = $isLoggedIn && (($_SESSION['role'] ?? '') === 'member');

$userId = $isLoggedIn ? $userId : null;

// Generate CSRF token.
if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Retrieve booking feedback.
$bookingMessage = $_SESSION['booking_message'] ?? '';
$bookingMessageType = $_SESSION['booking_message_type'] ?? 'error';

if (!is_string($bookingMessage)) {
    $bookingMessage = '';
}

if (!in_array($bookingMessageType, ['success', 'error'], true)) {
    $bookingMessageType = 'error';
}

unset(
    $_SESSION['booking_message'],
    $_SESSION['booking_message_type']
);

try {
    $sql = "
        SELECT
            cs.id AS schedule_id,
            cs.schedule_date,
            cs.start_time,
            cs.end_time,
            cs.available_slots,
            cs.status AS schedule_status,

            fc.id AS class_id,
            fc.class_name,
            fc.description,
            fc.duration_minutes,
            fc.difficulty_level,

            t.full_name AS trainer_name,

            b.id AS booking_id,
            b.status AS booking_status

        FROM class_schedules cs

        INNER JOIN fitness_classes fc
            ON fc.id = cs.class_id

        LEFT JOIN trainers t
            ON t.id = fc.trainer_id

        LEFT JOIN bookings b
            ON b.schedule_id = cs.id
            AND b.user_id = :user_id
            AND b.status <> 'cancelled'

        WHERE
            cs.schedule_date >= CURRENT_DATE
            AND LOWER(cs.status) = 'scheduled'
            AND fc.is_active = TRUE

        ORDER BY
            cs.schedule_date ASC,
            cs.start_time ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':user_id' => $userId
    ]);

    $upcomingSchedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Programs schedule error: " . $e->getMessage());
    $upcomingSchedules = [];
    $scheduleError = true;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<!-- HEADER -->
<header class="site-header">
    <nav class="site-nav">
        <a href="index.php" class="logo">IRON<span>CORE</span>.</a>

        <button class="menu-toggle" id="menu-toggle"
            type="button"
            aria-label="Open navigation"
            aria-expanded="false"
            aria-controls="nav-menu">☰</button>

        <div class="nav-menu" id="nav-menu">
            <ul>
                <li><a href="index.php">Home</a></li>
                <li><a href="about.php">About</a></li>
                <li><a class="active" href="programs.php">Programs</a></li>
                <li><a href="trainers.php">Trainers</a></li>
                <li><a href="membership.php">Membership</a></li>
                <li><a href="contact.php">Contact</a></li>
            </ul>
        </div>

        <a href="register.php" class="header-join">
            JOIN NOW <span>→</span>
        </a>
    </nav>
</header>

<main>

    <!-- PROGRAMS HERO -->
    <section class="programs-hero">
        <div class="programs-hero-content">
            <p class="eyebrow">TRAIN WITH PURPOSE</p>

            <h1>
                FIND YOUR <span>STRENGTH.</span><br>
                BUILD YOUR BEST.
            </h1>

            <p>
                Every fitness journey is different. Discover training
                programs designed to help you build strength, improve
                endurance and achieve your personal fitness goals.
            </p>

            <a href="#our-programs" class="button button-primary">
                EXPLORE OUR PROGRAMS
            </a>
        </div>
    </section>

    <!-- OUR PROGRAMS -->
    <section class="programs-main" id="our-programs">

        <div class="section-heading">
            <p class="eyebrow">WHAT WE OFFER</p>
            <h2>TRAINING BUILT AROUND <span>YOU.</span></h2>
            <p>
                Choose a training experience that matches your goals
                and take the next step towards a stronger, healthier you.
            </p>
        </div>

        <div class="programs-grid">

            <!-- STRENGTH TRAINING -->
            <article class="program-detail-card program-detail-strength">
                <div class="program-detail-content">
                    <span class="program-number">01</span>
                    <h3>Strength Training</h3>

                    <p>
                        Build muscle, develop strength and improve
                        overall physical performance through structured
                        resistance and weight training.
                    </p>

                    <h4>FOCUS AREAS</h4>
                    <ul>
                        <li>Muscle development</li>
                        <li>Weight training</li>
                        <li>Strength and conditioning</li>
                        <li>Progressive fitness development</li>
                    </ul>

                    <a href="register.php" class="text-link">
                        GET STARTED →
                    </a>
                </div>
            </article>

            <!-- PERSONAL TRAINING -->
            <article class="program-detail-card program-detail-personal">
                <div class="program-detail-content">
                    <span class="program-number">02</span>
                    <h3>Personal Training</h3>

                    <p>
                        Get focused guidance and a personalized
                        training approach designed around your
                        individual fitness goals.
                    </p>

                    <h4>FOCUS AREAS</h4>
                    <ul>
                        <li>One-on-one coaching</li>
                        <li>Personalized workout plans</li>
                        <li>Exercise guidance</li>
                        <li>Fitness progress monitoring</li>
                    </ul>

                    <a href="register.php" class="text-link">
                        GET STARTED →
                    </a>
                </div>
            </article>

            <!-- CARDIO AND CONDITIONING -->
            <article class="program-detail-card program-detail-cardio">
                <div class="program-detail-content">
                    <span class="program-number">03</span>
                    <h3>Cardio & Conditioning</h3>

                    <p>
                        Improve cardiovascular fitness, build stamina
                        and develop endurance through engaging
                        conditioning workouts.
                    </p>

                    <h4>FOCUS AREAS</h4>
                    <ul>
                        <li>Cardiovascular endurance</li>
                        <li>Stamina development</li>
                        <li>Fitness conditioning</li>
                        <li>Overall physical performance</li>
                    </ul>

                    <a href="register.php" class="text-link">
                        GET STARTED →
                    </a>
                </div>
            </article>

        </div>

        <!-- UPCOMING CLASS SCHEDULES -->
        <div class="upcoming-classes" id="upcoming-classes">

            <div class="section-heading">
                <p class="eyebrow">TRAIN WITH US</p>
                <h2>UPCOMING <span>CLASSES.</span></h2>
                <p>
                    Explore our scheduled training sessions and find
                    a class that fits your fitness journey.
                </p>
            </div>

            <?php if ($bookingMessage): ?>
                <div class="auth-message <?= $bookingMessageType === 'success' ? 'success' : 'error'; ?>"
                     role="alert">
                    <?= htmlspecialchars($bookingMessage, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($scheduleError)): ?>

                <p class="schedule-empty">
                    We couldn't load the class schedules right now.
                    Please try again later.
                </p>

            <?php elseif (empty($upcomingSchedules)): ?>

                <p class="schedule-empty">
                    No upcoming classes are currently scheduled.
                    Please check back soon.
                </p>

            <?php else: ?>

                <div class="schedule-grid">

                    <?php foreach ($upcomingSchedules as $schedule): ?>

                        <?php
                            $scheduleDate = date(
                                'D, d M Y',
                                strtotime($schedule['schedule_date'])
                            );

                            $startTime = date(
                                'g:i A',
                                strtotime($schedule['start_time'])
                            );

                            $endTime = date(
                                'g:i A',
                                strtotime($schedule['end_time'])
                            );

                            $alreadyBooked = !empty($schedule['booking_id']);

                            $slots = (int) $schedule['available_slots'];

                            $description = trim(
                                (string) ($schedule['description'] ?? '')
                            );

                            if ($description === '') {
                                $description = 'Join this training session and work towards your fitness goals.';
                            }
                        ?>

                        <article class="schedule-card">

                            <div class="schedule-card-top">
                                <span class="eyebrow">CLASS SESSION</span>

                                <span class="schedule-status">
                                    SCHEDULED
                                </span>
                            </div>

                            <h3>
                                <?= htmlspecialchars(
                                    $schedule['class_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>
                            </h3>

                            <p class="schedule-description">
                                <?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8'); ?>
                            </p>

                            <div class="schedule-details">

                                <p>
                                    <strong>Trainer:</strong>
                                    <?= htmlspecialchars(
                                        $schedule['trainer_name'] ?? 'To be announced',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>
                                </p>

                                <p>
                                    <strong>Date:</strong>
                                    <?= htmlspecialchars($scheduleDate); ?>
                                </p>

                                <p>
                                    <strong>Time:</strong>
                                    <?= htmlspecialchars($startTime . ' - ' . $endTime); ?>
                                </p>

                                <p>
                                    <strong>Duration:</strong>
                                    <?= (int) $schedule['duration_minutes']; ?> minutes
                                </p>

                                <p>
                                    <strong>Difficulty:</strong>
                                    <?= htmlspecialchars(
                                        $schedule['difficulty_level'] ?? 'Not specified',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>
                                </p>

                            </div>

                            <div class="schedule-card-footer">

                                <span class="schedule-slots">
                                    <?= $slots; ?> spaces available
                                </span>

                                <?php if ($alreadyBooked): ?>

                                    <span class="booking-label">
                                        ALREADY BOOKED
                                    </span>

                                <?php elseif ($slots <= 0): ?>

                                    <span class="booking-label">
                                        FULLY BOOKED
                                    </span>

                                <?php elseif ($isAdmin): ?>

                                    <span class="booking-label">
                                        MEMBER BOOKING
                                    </span>

                                <?php elseif ($isMember): ?>

                                    <form method="POST" action="book-class.php">
                                        <input
                                            type="hidden"
                                            name="schedule_id"
                                            value="<?= (int) $schedule['schedule_id']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars(
                                                $_SESSION['csrf_token'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ); ?>"
                                        >

                                        <button type="submit" class="button button-primary">
                                            BOOK THIS CLASS
                                        </button>
                                    </form>

                                <?php else: ?>

                                    <a href="login.php" class="button button-primary">
                                        LOGIN TO BOOK
                                    </a>

                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </section>

    <!-- TRAINING APPROACH -->
    <section class="programs-approach">
        <div class="programs-approach-content">
            <p class="eyebrow">YOUR JOURNEY STARTS HERE</p>

            <h2>SHOW UP. PUT IN THE WORK. <span>GET RESULTS.</span></h2>

            <p>
                At IRONCORE, we believe progress comes from consistency,
                dedication and the right training environment. Whatever
                your starting point, we're here to help you move forward.
            </p>

            <a href="membership.php" class="button button-primary">
                EXPLORE MEMBERSHIP
            </a>
        </div>
    </section>

</main>

<!-- FOOTER -->
<footer class="site-footer">

    <div class="footer-brand">
        <a href="index.php" class="logo">IRON<span>CORE</span>.</a>
        <p>Build strength. Build discipline. Build yourself.</p>
    </div>

    <div class="footer-links">
        <a href="index.php">Home</a>
        <a href="about.php">About</a>
        <a href="programs.php">Programs</a>
        <a href="trainers.php">Trainers</a>
        <a href="membership.php">Membership</a>
        <a href="contact.php">Contact</a>
    </div>

    <a href="#" class="back-to-top">BACK TO TOP ↑</a>

    <p class="copyright">
        &copy; <?php echo date("Y"); ?> IRONCORE. All Rights Reserved.
    </p>

</footer>

<script src="script.js?v=2"></script>

</body>
</html>
