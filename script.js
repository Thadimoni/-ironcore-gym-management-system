/* =========================================
   IRONCORE HERO CAROUSEL
========================================= */
const heroSlider = document.querySelector(".hero-slider");

if (heroSlider) {
    const slides = heroSlider.querySelectorAll(".hero-slide");
    const prevButton = document.querySelector(".slider-prev");
    const nextButton = document.querySelector(".slider-next");
    const dots = heroSlider.querySelectorAll(".slider-dot");

    let currentSlide = 0;
    let slideInterval;

    function showSlide(index) {
        slides[currentSlide].classList.remove("is-active");
        slides[currentSlide].setAttribute("aria-hidden", "true");

        if (dots[currentSlide]) {
            dots[currentSlide].classList.remove("is-active");
            dots[currentSlide].setAttribute("aria-pressed", "false");
        }

        currentSlide = (index + slides.length) % slides.length;

        slides[currentSlide].classList.add("is-active");
        slides[currentSlide].setAttribute("aria-hidden", "false");

        if (dots[currentSlide]) {
            dots[currentSlide].classList.add("is-active");
            dots[currentSlide].setAttribute("aria-pressed", "true");
        }
    }

    function nextSlide() {
        showSlide(currentSlide + 1);
    }

    function previousSlide() {
        showSlide(currentSlide - 1);
    }

    function startAutoSlide() {
        stopAutoSlide();
        slideInterval = setInterval(nextSlide, 6000);
    }

    function stopAutoSlide() {
        clearInterval(slideInterval);
    }

    if (prevButton) {
        prevButton.addEventListener("click", function() {
            previousSlide();
            startAutoSlide();
        });
    }

    if (nextButton) {
        nextButton.addEventListener("click", function() {
            nextSlide();
            startAutoSlide();
        });
    }

    dots.forEach(function(dot, index) {
        dot.addEventListener("click", function() {
            showSlide(index);
            startAutoSlide();
        });
    });

    heroSlider.addEventListener("mouseenter", stopAutoSlide);
    heroSlider.addEventListener("mouseleave", startAutoSlide);

    startAutoSlide();
}

// Mobile Navigation
const menuToggle = document.getElementById("menu-toggle");
const navMenu = document.getElementById("nav-menu");

if (menuToggle && navMenu) {

    menuToggle.addEventListener("click", function () {
        navMenu.classList.toggle("active");

        const isOpen = navMenu.classList.contains("active");

        menuToggle.setAttribute("aria-expanded", isOpen);
        menuToggle.setAttribute(
            "aria-label",
            isOpen ? "Close navigation" : "Open navigation"
        );
        menuToggle.innerHTML = isOpen ? "✕" : "☰";
    });

    // Close menu when a navigation link is clicked
    const navLinks = navMenu.querySelectorAll("a");

    navLinks.forEach(function(link) {
        link.addEventListener("click", function() {
            navMenu.classList.remove("active");
            menuToggle.setAttribute("aria-expanded", "false");
            menuToggle.setAttribute("aria-label", "Open navigation");
            menuToggle.innerHTML = "☰";
        });
    });
}
