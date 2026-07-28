<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Landing Page (landing/index.php)
 * ============================================================================
 * 
 * Boggan waa bogga hore ee website-ka (Homepage / Marketing page).
 * Admin-ka wuxuu toos ugu redirect-gareynyaa admin dashboard.
 * 
 * SECTIONS:
 * 1. Hero: Cinwaan weyn + CTA buttons + Hero image
 * 2. Stats Bar: Counter animation (25000 liitir, 500 macaamiil, 50 tanker)
 * 3. Services: 3 service cards (Delivery, Ceel Management, Ordering)
 * 4. Showcase: 2 sawirood oo system-ka muujinaya
 * 5. Contact CTA: Phone number + "Dalbo Hada" button
 * 6. Footer: Contact, links, social media
 * 
 * INCLUDES: header.php, navbar.php, footer.php
 * ============================================================================
 */
require_once __DIR__ . '/../includes/auth_service.php';

// Admin goes to admin dashboard; customers/non-admin can stay on home page.
if (AuthService::isLoggedIn() && strtolower($_SESSION['role'] ?? '') === 'admin') {
    header("Location: /biyo-system/admin/index.php");
    exit();
}

$pageTitle = "Pure Water for a Better Tomorrow";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<main class="landing-page">
    <!-- Hero Section -->
    <section class="hero">
        <div class="hero-content">
            <span class="hero-kicker">Biyo nadiif ah, waqtigii aad u baahato</span>
            <h2>
                <span class="hero-title-line">Nidaamka Maamulka</span>
                <span class="hero-title-line">biyo <span class="pill-text">dhaaminta</span></span>
            </h2>
            <p>Biyo nadiif ah, degdeg ah, iyo adeeg hufan. Waxaan kuu keenaynaa biyo tayo leh meel kasta oo aad joogto.</p>
            <div class="hero-btns">
                <?php if (isset($_SESSION['role'])): ?>
                    <a href="/biyo-system/home" class="btn btn-primary">
                        Dib ugu noqo Home <i class="fa-solid fa-house"></i>
                    </a>
                <?php else: ?>
                    <a href="/biyo-system/register.php" class="btn btn-primary">Bilow Hada <i class="fa-solid fa-arrow-right"></i></a>
                    <a href="#services" class="btn btn-outline">Adeegyada</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="hero-image">
            <img src="/biyo-system/assets/img/hero.png" alt="Water delivery tanker at a water source">
        </div>
    </section>

    <!-- Stats Bar -->
    <section class="stats-section" aria-label="Sahal Water Delivery statistics">
        <div class="stats-container animate">
            <div class="stat-item">
                <span class="count" data-target="25000">0</span>
                <p>Liitir Biyo ah</p>
            </div>
            <div class="stat-item">
                <span class="count" data-target="500">0</span>
                <p>Macaamiil</p>
            </div>
            <div class="stat-item">
                <span class="count" data-target="50">0</span>
                <p>Booyado (Tankers)</p>
            </div>
        </div>
    </section>

    <!-- Services Section -->
    <section id="services">
        <div class="section-header">
            <h2>Adeegyadayada Gaarka Ah</h2>
            <p>Waxaan bixinaa adeegyo biyo oo dhamaystiran.</p>
        </div>

        <div class="services-grid">
            <div class="card animate">
                <i class="fa-solid fa-truck-droplet"></i>
                <h3>Geynta Biyaha</h3>
                <p>Waxaan kuu keenaynaa biyo nadiif ah oo loogu talagalay cabitaanka iyo isticmaalka guriga.</p>
            </div>
            <div class="card animate">
                <i class="fa-solid fa-industry"></i>
                <h3>Maamulka Ceelasha</h3>
                <p>Nidaam casri ah oo lagu maamulo soo saarista iyo qaybinta biyaha ceelasha.</p>
            </div>
            <div class="card animate">
                <i class="fa-solid fa-calendar-check"></i>
                <h3>Dalbashada Cad</h3>
                <p>Si fudud u dalbo biyaha adigoo jooga gurigaaga ama xafiiskaaga.</p>
            </div>
        </div>
    </section>

    <!-- Image Showcase Section -->
    <section class="showcase-section">
        <div class="section-header">
            <h2>Muuqaalka Nidaamka</h2>
            <p>Arag sida aan u shaqayno iyo tayada biyaha aan bixino.</p>
        </div>

        <div class="showcase-grid">
            <div class="showcase-img animate">
                <img src="/biyo-system/assets/img/hero.png" alt="Water source and tanker operation">
            </div>
            <div class="showcase-img animate">
                <img src="/biyo-system/assets/img/service.png" alt="Water delivery service">
            </div>
        </div>
    </section>

    <!-- Contact CTA -->
    <section id="contact" class="contact-section">
        <div class="cta-banner animate">
            <h2>Ma u baahan tahay Biyo Nadiif Ah?</h2>
            <p>Nala soo xiriir hada si aad u hesho adeeg hufan oo degdeg ah.</p>
            <div class="cta-actions">
                <a href="tel:+252612023660" class="btn cta-phone">
                    <i class="fa-solid fa-phone"></i> +252 61202 3660
                </a>
                <a href="/biyo-system/register.php" class="btn cta-order">
                    Dalbo Hada
                </a>
            </div>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
