<?php
require_once __DIR__ . '/session.php';

require_once 'database.php';

// Generate CSRF token
if (empty($_SESSION['contact_csrf'])) {
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
}

$success = '';
$error = '';

$full_name = '';
$email = '';
$subject = '';
$message = '';

// Process contact form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $csrf_token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['contact_csrf'], $csrf_token)) {
        $error = "Invalid form submission. Please refresh and try again.";

    } elseif (
        $full_name === '' ||
        $email === '' ||
        $subject === '' ||
        $message === ''
    ) {
        $error = "Please complete all fields.";

    } elseif (
        strlen($full_name) > 150 ||
        strlen($email) > 150 ||
        strlen($subject) > 200
    ) {
        $error = "Some of your entries are too long.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } elseif (strlen($message) > 10000) {
        $error = "Your message is too long. Please shorten it.";

    } else {

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO contact_messages
                (full_name, email, subject, message)
                VALUES (:full_name, :email, :subject, :message)"
            );

            $stmt->execute([
                ':full_name' => $full_name,
                ':email' => $email,
                ':subject' => $subject,
                ':message' => $message
            ]);

            $_SESSION['contact_success'] =
                "Thank you for contacting IRONCORE! Your message has been received.";

            $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));

            header("Location: contact.php");
            exit;

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = "Unable to send your message right now. Please try again.";
        }
    }
}

// Retrieve success message after redirect
if (!empty($_SESSION['contact_success'])) {
    $success = $_SESSION['contact_success'];
    unset($_SESSION['contact_success']);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Contact Us | IRONCORE</title>

    <link rel="stylesheet" href="style.css">
</head>

<body class="contact-page">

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
                    <li><a href="membership.php">Membership</a></li>
                    <li><a href="contact.php" class="active">Contact</a></li>
                </ul>

            </div>

            <a href="register.php" class="header-join">
                JOIN NOW <span>→</span>
            </a>

        </nav>

    </header>


    <!-- CONTACT HERO -->
    <section class="contact-hero">

        <div class="contact-hero-content">

            <p class="dashboard-label">WE'D LOVE TO HEAR FROM YOU</p>

            <h1>
                GET IN <span>TOUCH</span>
            </h1>

            <p>
                Have questions about our programs, membership or training?
                Send us a message and we'll be happy to hear from you.
            </p>

        </div>

    </section>


    <!-- CONTACT SECTION -->
    <main class="contact-container">

        <div class="contact-heading">

            <p class="dashboard-label">CONTACT IRONCORE</p>

            <h2>Let's Start a Conversation</h2>

            <p>
                Complete the form below and send us your message.
            </p>

        </div>


        <div class="contact-content">

            <!-- CONTACT INFORMATION -->
            <div class="contact-info">

                <h3>Get In Touch</h3>

                <p>
                    Whether you're interested in joining the gym,
                    learning about our training programs or simply
                    have a question, we're here to help.
                </p>

                <div class="contact-info-item">
                    <span class="contact-info-icon">01</span>
                    <div>
                        <h4>Membership Enquiries</h4>
                        <p>Ask us about our available membership plans.</p>
                    </div>
                </div>

                <div class="contact-info-item">
                    <span class="contact-info-icon">02</span>
                    <div>
                        <h4>Training Programmes</h4>
                        <p>Find out which training programme suits your goals.</p>
                    </div>
                </div>

                <div class="contact-info-item">
                    <span class="contact-info-icon">03</span>
                    <div>
                        <h4>General Enquiries</h4>
                        <p>Send us your questions, feedback or suggestions.</p>
                    </div>
                </div>

            </div>


            <!-- CONTACT FORM -->
            <div class="contact-form-wrapper">

                <h3>Send Us a Message</h3>

                <p class="contact-form-intro">
                    Fill in your details and we'll receive your message.
                </p>


                <?php if ($success): ?>

                    <div class="contact-alert contact-success">
                        <?php echo htmlspecialchars($success); ?>
                    </div>

                <?php endif; ?>


                <?php if ($error): ?>

                    <div class="contact-alert contact-error">
                        <?php echo htmlspecialchars($error); ?>
                    </div>

                <?php endif; ?>


                <form action="contact.php" method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo htmlspecialchars($_SESSION['contact_csrf']); ?>"
                    >

                    <div class="contact-form-group">

                        <label for="full_name">Full Name</label>

                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            placeholder="Enter your full name"
                            maxlength="150"
                            value="<?php echo htmlspecialchars($full_name); ?>"
                            autocomplete="name"
                            required
                        >

                    </div>


                    <div class="contact-form-group">

                        <label for="email">Email Address</label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your email address"
                            maxlength="150"
                            value="<?php echo htmlspecialchars($email); ?>"
                            autocomplete="email"
                            required
                        >

                    </div>


                    <div class="contact-form-group">

                        <label for="subject">Subject</label>

                        <input
                            type="text"
                            id="subject"
                            name="subject"
                            placeholder="What is your enquiry about?"
                            maxlength="200"
                            value="<?php echo htmlspecialchars($subject); ?>"
                            required
                        >

                    </div>


                    <div class="contact-form-group">

                        <label for="message">Your Message</label>

                        <textarea
                            id="message"
                            name="message"
                            rows="6"
                            maxlength="10000"
                            placeholder="Write your message here..."
                            required
                        ><?php echo htmlspecialchars($message); ?></textarea>

                    </div>


                    <button type="submit" class="contact-submit">
                        SEND MESSAGE <span>→</span>
                    </button>

                </form>

            </div>

        </div>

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
