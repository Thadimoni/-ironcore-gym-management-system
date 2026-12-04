<?php
$page_title = "Our Trainers | IRONCORE";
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
                <li><a href="programs.php">Programs</a></li>
                <li><a class="active" href="trainers.php">Trainers</a></li>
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

    <!-- TRAINERS HERO -->
    <section class="trainers-hero">
        <div class="trainers-hero-content">
            <p class="eyebrow">MEET YOUR TRAINING TEAM</p>

            <h1>
                TRAIN WITH THE <span>BEST.</span><br>
                BECOME YOUR BEST.
            </h1>

            <p>
                Behind every great fitness journey is the right guidance.
                Meet the team dedicated to helping you build strength,
                improve performance and reach your fitness goals.
            </p>

            <a href="#our-trainers" class="button button-primary">
                MEET OUR TRAINERS
            </a>
        </div>
    </section>

    <!-- TRAINER PROFILES -->
    <section class="trainers-main" id="our-trainers">

        <div class="section-heading">
            <p class="eyebrow">THE PEOPLE BEHIND YOUR PROGRESS</p>
            <h2>MEET OUR <span>TRAINERS.</span></h2>
            <p>
                Professional guidance, practical experience and
                a commitment to helping you become stronger.
            </p>
        </div>

        <div class="trainers-grid">

            <!-- TRAINER ONE -->
            <article class="trainer-profile-card">

                <div class="trainer-profile-image">
                    <img src="img/Sarah.jpeg" alt="Sarah, strength coach" loading="lazy">
                    <span class="trainer-tag">STRENGTH COACH</span>
                </div>

                <div class="trainer-profile-info">
                    <p class="trainer-specialty">STRENGTH & MUSCLE DEVELOPMENT</p>
                    <h3>Sarah</h3>

                    <p>
                        Focused on helping members develop strength,
                        build muscle and improve their overall
                        weight-training performance.
                    </p>

                    <a href="contact.php" class="text-link">
                        TRAIN WITH US →
                    </a>
                </div>

            </article>

            <!-- TRAINER TWO -->
            <article class="trainer-profile-card">

                <div class="trainer-profile-image">
                    <img src="img/Michael.jpeg" alt="Michael, personal trainer" loading="lazy">
                    <span class="trainer-tag">PERSONAL TRAINER</span>
                </div>

                <div class="trainer-profile-info">
                    <p class="trainer-specialty">PERSONAL FITNESS COACHING</p>
                    <h3>Michael</h3>

                    <p>
                        Dedicated to providing personalized fitness
                        guidance and helping individuals stay
                        consistent with their training goals.
                    </p>

                    <a href="contact.php" class="text-link">
                        TRAIN WITH US →
                    </a>
                </div>

            </article>

            <!-- TRAINER THREE -->
            <article class="trainer-profile-card">

                <div class="trainer-profile-image">
                    <img src="img/David.jpeg" alt="David, conditioning coach" loading="lazy">
                    <span class="trainer-tag">CONDITIONING COACH</span>
                </div>

                <div class="trainer-profile-info">
                    <p class="trainer-specialty">CARDIO & ENDURANCE</p>
                    <h3>David</h3>

                    <p>
                        Focused on cardiovascular conditioning,
                        stamina development and improving
                        overall physical performance.
                    </p>

                    <a href="contact.php" class="text-link">
                        TRAIN WITH US →
                    </a>
                </div>

            </article>

        </div>

    </section>

    <!-- TRAINING MESSAGE -->
    <section class="trainers-cta">
        <div class="trainers-cta-content">

            <p class="eyebrow">YOUR GOALS. OUR COMMITMENT.</p>

            <h2>GREAT TRAINING STARTS WITH <span>GREAT GUIDANCE.</span></h2>

            <p>
                Whether you're beginning your fitness journey or
                pushing towards a new personal best, IRONCORE is
                ready to help you take the next step.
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
