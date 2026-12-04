<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="IRONCORE FITNESS - Build strength, improve fitness and push beyond your limits.">
    <title>IRONCORE FITNESS | Train Harder</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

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
                aria-controls="nav-menu"
            >
                ☰
            </button>

            <div class="nav-menu" id="nav-menu">
                <ul>
                    <li><a class="active" href="index.php">Home</a></li>
                    <li><a href="about.php">About</a></li>
                    <li><a href="programs.php">Programs</a></li>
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

        <!-- Hero Slider -->
        <section
            class="hero-slider"
            id="home"
            aria-label="Featured IRONCORE training"
        >

            <div
                class="hero-slide is-active"
                style="--hero-image: url('img/hero-male.png');"
                aria-hidden="false"
            >
                <div class="hero-content">
                    <p class="eyebrow">WELCOME TO IRONCORE FITNESS</p>

                    <h1>
                        PUSH YOUR LIMITS.<br>
                        <span>BUILD YOUR STRENGTH.</span>
                    </h1>

                    <p class="hero-description">
                        Build strength, improve your fitness and become the strongest
                        version of yourself with IRONCORE FITNESS.
                    </p>

                    <div class="hero-actions">
                        <a class="button button-primary" href="register.php">
                            JOIN NOW ↗
                        </a>

                        <a class="button button-outline" href="programs.php">
                            ▷ EXPLORE PROGRAMS
                        </a>
                    </div>
                </div>
            </div>

            <div
                class="hero-slide"
                style="--hero-image: url('img/hero-female.jpg');"
                aria-hidden="true"
            >
                <div class="hero-content">
                    <p class="eyebrow">STRONGER EVERY DAY</p>

                    <h2>
                        OWN YOUR POWER.<br>
                        <span>REDEFINE YOUR LIMITS.</span>
                    </h2>

                    <p class="hero-description">
                        Train with purpose, build confidence and make every session count.
                    </p>

                    <div class="hero-actions">
                        <a class="button button-primary" href="register.php">
                            START YOUR JOURNEY ↗
                        </a>

                        <a class="button button-outline" href="trainers.php">
                            MEET OUR TRAINERS
                        </a>
                    </div>
                </div>
            </div>

            <div
                class="hero-slide"
                style="--hero-image: url('img/hero-gym.jpg');"
                aria-hidden="true"
            >
                <div class="hero-content">
                    <p class="eyebrow">YOUR GOALS. YOUR COMMITMENT.</p>

                    <h2>
                        BUILT FOR PROGRESS.<br>
                        <span>MADE FOR YOU.</span>
                    </h2>

                    <p class="hero-description">
                        Find your training style in a focused environment designed
                        to keep you moving forward.
                    </p>

                    <div class="hero-actions">
                        <a class="button button-primary" href="membership.php">
                            VIEW MEMBERSHIPS ↗
                        </a>

                        <a class="button button-outline" href="programs.php">
                            EXPLORE PROGRAMS
                        </a>
                    </div>
                </div>
            </div>

            <button
                class="slider-arrow slider-prev"
                type="button"
                aria-label="Previous slide"
            >
                ‹
            </button>

            <button
                class="slider-arrow slider-next"
                type="button"
                aria-label="Next slide"
            >
                ›
            </button>

            <div class="slider-dots" role="group" aria-label="Choose hero slide">
                <button
                    class="slider-dot is-active"
                    type="button"
                    aria-label="Show slide 1"
                    aria-pressed="true"
                ></button>

                <button
                    class="slider-dot"
                    type="button"
                    aria-label="Show slide 2"
                    aria-pressed="false"
                ></button>

                <button
                    class="slider-dot"
                    type="button"
                    aria-label="Show slide 3"
                    aria-pressed="false"
                ></button>
            </div>

        </section>

        <!-- Homepage Highlights -->
        <section class="home-highlights" aria-label="Explore IRONCORE">

            <article class="highlight-card">
                <div class="highlight-icon">✦</div>
                <p class="eyebrow">WHO WE ARE</p>

                <h2>
                    MORE THAN A GYM.<br>
                    <span>A COMMUNITY.</span>
                </h2>

                <p>
                    Build discipline, confidence and a stronger lifestyle
                    in a community that keeps you moving.
                </p>

                <a class="text-link" href="about.php">
                    DISCOVER OUR STORY →
                </a>
            </article>

            <article class="highlight-card">
                <div class="highlight-icon">↗</div>
                <p class="eyebrow">OUR PROGRAMS</p>

                <h2>
                    FIND YOUR<br>
                    TRAINING STYLE.
                </h2>

                <p>
                    Explore strength training, personal coaching and cardio conditioning.
                </p>

                <a class="text-link" href="programs.php">
                    EXPLORE PROGRAMS →
                </a>
            </article>

            <article class="highlight-card">
                <div class="highlight-icon">♟</div>
                <p class="eyebrow">MEET OUR TEAM</p>

                <h2>
                    TRAIN WITH<br>
                    THE BEST.
                </h2>

                <p>
                    Meet the coaches ready to support your fitness journey.
                </p>

                <a class="text-link" href="trainers.php">
                    MEET OUR TRAINERS →
                </a>
            </article>

            <article class="highlight-card">
                <div class="highlight-icon">♛</div>
                <p class="eyebrow">YOUR FITNESS JOURNEY</p>

                <h2>
                    INVEST IN<br>
                    YOURSELF.
                </h2>

                <p>
                    Choose a membership plan that fits your goals.
                </p>

                <a class="text-link" href="membership.php">
                    VIEW MEMBERSHIP PLANS →
                </a>
            </article>

        </section>

        <!-- About Preview -->
        <section class="about-preview">

            <div class="about-preview-copy">
                <p class="eyebrow">ABOUT IRONCORE</p>

                <h2>
                    MORE THAN A GYM.<br>
                    <span>A LIFESTYLE.</span>
                </h2>

                <p>
                    At IRONCORE FITNESS, we're committed to helping you reach
                    your fitness goals through expert training, modern equipment
                    and a supportive community.
                </p>

                <a class="button button-primary" href="about.php">
                    LEARN MORE →
                </a>
            </div>

            <div
                class="about-preview-image"
                role="img"
                aria-label="Modern gym training floor"
            ></div>

        </section>

        <!-- Programs Preview -->
        <section class="programs-preview">

            <div class="section-heading">
                <p class="eyebrow">OUR PROGRAMS</p>
                <h2>FIND YOUR <span>TRAINING STYLE</span></h2>
            </div>

            <div class="program-preview-grid">

                <article class="program-preview-card program-strength">
                    <div>
                        <h3>Strength Training</h3>
                        <p>
                            Build muscle, develop strength and improve endurance.
                        </p>
                    </div>
                </article>

                <article class="program-preview-card program-personal">
                    <div>
                        <h3>Personal Training</h3>
                        <p>
                            Get individual coaching and a plan designed around your goals.
                        </p>
                    </div>
                </article>

                <article class="program-preview-card program-cardio">
                    <div>
                        <h3>Cardio &amp; Conditioning</h3>
                        <p>
                            Improve cardiovascular health, stamina and overall fitness.
                        </p>
                    </div>
                </article>

            </div>

            <a class="text-link centered-link" href="programs.php">
                EXPLORE ALL PROGRAMS →
            </a>

        </section>

        <!-- Trainers Preview -->
        <section class="trainers-preview">

            <div class="section-heading">
                <p class="eyebrow">MEET OUR TEAM</p>
                <h2>TRAIN WITH THE BEST</h2>
            </div>

            <div class="trainer-preview-grid">

                <article class="trainer-preview-card">
                    <img
                        src="img/David.jpeg"
                        alt="David Johnson, Strength Coach"
                        loading="lazy"
                    >

                    <div>
                        <h3>David Johnson</h3>
                        <p>Strength Coach</p>
                    </div>
                </article>

                <article class="trainer-preview-card">
                    <img
                        src="img/Sarah.jpeg"
                        alt="Sarah Williams, Personal Fitness Trainer"
                        loading="lazy"
                    >

                    <div>
                        <h3>Sarah Williams</h3>
                        <p>Personal Fitness Trainer</p>
                    </div>
                </article>

                <article class="trainer-preview-card">
                    <img
                        src="img/Michael.jpeg"
                        alt="Michael James, Cardio and Conditioning Coach"
                        loading="lazy"
                    >

                    <div>
                        <h3>Michael James</h3>
                        <p>Cardio &amp; Conditioning Coach</p>
                    </div>
                </article>

            </div>

            <a class="text-link centered-link" href="trainers.php">
                MEET ALL OUR TRAINERS →
            </a>

        </section>

        <!-- Membership Call to Action -->
        <section class="membership-cta">

            <div class="membership-cta-copy">
                <p class="eyebrow">YOUR FITNESS JOURNEY STARTS HERE</p>

                <h2>INVEST IN YOURSELF.</h2>

                <p>
                    Choose a membership that matches your goals and take
                    the next step towards a stronger you.
                </p>

                <a class="button button-primary" href="membership.php">
                    EXPLORE MEMBERSHIP PLANS →
                </a>
            </div>

        </section>

    </main>

    <!-- Footer -->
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

        <a href="#home" class="back-to-top">
            Back to Top ↑
        </a>

        <p class="copyright">
            © <span id="year">2026</span> IRONCORE FITNESS. All rights reserved.
        </p>

    </footer>

    <script src="script.js?v=2"></script>

</body>
</html>
