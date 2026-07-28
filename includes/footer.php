<!-- 
  ============================================================================
  BIYO SYSTEM - Public Footer (includes/footer.php)
  ============================================================================
  
  Filekan waa footer-ka bogga dadweynaha (landing page).
  Wuxuu ka kooban yahay 4 qaybood:
  1. Brand Info: Logo + description (Soomaali)
  2. Contact Info: Goobta, telefoon, email
  3. Quick Links: Home, Services, Register
  4. Social Media: Facebook, Twitter, Instagram
  + Bottom bar: Copyright + slogan
  + JavaScript: Theme toggle, navbar scroll, counter animation
  ============================================================================
-->

<!-- ═══════════════════════════════════════════════════════ -->
<!-- FOOTER SECTION                                          -->
<!-- ═══════════════════════════════════════════════════════ -->
<footer class="footer">
    <div class="footer-grid">
        <!-- Column 1: Brand & Description -->
        <div class="footer-col">
            <div class="nav-logo" style="margin-bottom: 1.5rem;">
                <img src="/biyo-system/assets/img/logo.png" alt="Biyo Logo" style="height: 40px; width: auto;">
                <span>Sahal Water Delivery</span>
            </div>
            <p style="color: var(--text-muted); line-height: 1.8;">
                Nidaamka Maamulka Ceel-Biyoodka waa xalka ugu habboon ee lagu helo biyo nadiif ah oo tayo leh. Waxaan diyaar u nahay inaan kuu soo adeegno meel kasta oo aad joogto.
            </p>
        </div>
        <!-- Column 2: Contact Information (Xiriirka) -->
        <div class="footer-col">
            <h4>Xiriirka</h4>
            <ul>
                <li><a href="#"><i class="fa-solid fa-location-dot"></i> Mogadishu, Somalia</a></li>
                <li><a href="tel:+25261000000"><i class="fa-solid fa-phone"></i> +252 61202 3660</a></li>
                <li><a href="mailto:info@sahalwater.com"><i class="fa-solid fa-envelope"></i> info@sahalwater.com</a></li>
            </ul>
        </div>
        <!-- Column 3: Quick Links -->
        <div class="footer-col">
            <h4>Quick Links</h4>
            <ul>
                <li><a href="/biyo-system/home">Home</a></li>
                <li><a href="#services">Services</a></li>
                <li><a href="/biyo-system/register">Register</a></li>
            </ul>
        </div>
        <!-- Column 4: Social Media Links -->
        <div class="footer-col">
            <h4>Social Media</h4>
            <div style="display: flex; gap: 1rem; font-size: 1.5rem;">
                <a href="#"><i class="fa-brands fa-facebook"></i></a>
                <a href="#"><i class="fa-brands fa-twitter"></i></a>
                <a href="#"><i class="fa-brands fa-instagram"></i></a>
            </div>
        </div>
    </div>
    
    <!-- Bottom Bar: Copyright -->
    <div class="bottom-bar">
        <p>&copy; <?php echo date('Y'); ?> Sahal Water Delivery - Water Tanker System. All rights reserved.</p>
        <p>Built for clean water delivery</p>
    </div>
</footer>

<!-- ═══════════════════════════════════════════════════════ -->
<!-- GLOBAL JAVASCRIPT (Landing Page)                        -->
<!-- ═══════════════════════════════════════════════════════ -->
<script>
    // ── THEME TOGGLE (Dark/Light Mode) ──
    // Button-ka #themeToggle marka la gujiyo, dark-mode class ayaa la toggle-gareynyaa
    const themeBtn = document.getElementById('themeToggle');
    if (themeBtn) {
        const body = document.body;
        const themeIcon = themeBtn.querySelector('i');

        /**
         * toggleTheme() - Bedelka dark/light mode
         * Cookie-ga ayaa la kaydinayaa 30 maalmood
         */
        function toggleTheme() {
            body.classList.toggle('dark-mode');
            const isDark = body.classList.contains('dark-mode');
            themeIcon.className = isDark ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
            document.cookie = "theme=" + (isDark ? 'dark' : 'light') + "; path=/; max-age=" + (60*60*24*30);
        }
        themeBtn.addEventListener('click', toggleTheme);
        // Haddii dark mode horey loo doortay, icon-ka sun u beddel
        if (body.classList.contains('dark-mode')) themeIcon.className = 'fa-solid fa-sun';
    }

    // ── NAVBAR SCROLL EFFECT ──
    // Marka bogga la scroll-gareeyo, navbar background wuu isbedelaa
    const navbar = document.querySelector('.navbar');
    if (navbar) {
        window.addEventListener('scroll', () => {
            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');    // Background ku dar
            } else {
                navbar.classList.remove('scrolled'); // Background ka saar
            }
        });
    }

    const publicMenuToggle = document.getElementById('publicMenuToggle');
    const publicNavLinks = document.getElementById('publicNavLinks');
    if (publicMenuToggle && publicNavLinks) {
        publicMenuToggle.addEventListener('click', () => {
            publicNavLinks.classList.toggle('show');
        });
        publicNavLinks.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => publicNavLinks.classList.remove('show'));
        });
    }

    // ── COUNTER ANIMATION (Tirooyinka landing page) ──
    // Stats section-ka tirooyinku waxay si tartiib ah u koraan (0 → target)
    const counters = document.querySelectorAll('.count');
    const speed = 200; // Xawaaraha animation-ka

    /**
     * startCounters() - Bilawga tiro animation-ka
     * Tiro kasta waxay si tartiib ah u baxdaa 0-ka ilaa target-ka
     */
    const startCounters = () => {
        counters.forEach(counter => {
            const updateCount = () => {
                const target = +counter.getAttribute('data-target'); // Target number
                const count = +counter.innerText;                    // Tiroda hadda
                const inc = target / speed;                          // Increment

                if (count < target) {
                    counter.innerText = Math.ceil(count + inc);
                    setTimeout(updateCount, 1); // Recursive call ilaa target la gaaro
                } else {
                    counter.innerText = target + (target > 500 ? '+' : '');
                }
            };
            updateCount();
        });
    };

    // ── INTERSECTION OBSERVER ──
    // Tirooyinku waxay bilaabmaan marka section-ku viewport-ka soo galo
    const counterObserver = new IntersectionObserver((entries) => {
        if(entries[0] && entries[0].isIntersecting) {
            startCounters();
            counterObserver.disconnect(); // Hal mar keliya bilow
        }
    }, { threshold: 0.5 });

    if(counters.length > 0) counterObserver.observe(counters[0]);
</script>
</body>
</html>
