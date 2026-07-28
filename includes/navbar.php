<!-- 
  ============================================================================
  BIYO SYSTEM - Public Navbar (includes/navbar.php)
  ============================================================================
  
  Filekan waa navigation bar-ka bogga dadweynaha (landing page).
  Wuxuu muujiyaa: Logo, Nav links (Home, Services, Contact),
  Theme toggle (dark/light), iyo Login/Register buttons.
  
  LOGIC:
  - Haddii isticmaaluhu logged in yahay → Home + Logout buttons
  - Haddii uusan logged in aheyn → Login + Sign Up buttons
  ============================================================================
-->
<header class="navbar">
    <!-- Logo & Brand Name -->
    <div class="nav-logo">
        <img src="/biyo-system/assets/img/logo.png" alt="Biyo Logo" style="height: 40px; width: auto;">
        <span>Sahal Water Delivery</span>
    </div>
    <button id="publicMenuToggle" class="public-menu-toggle" type="button" aria-label="Open navigation" title="Menu">
        <i class="fa-solid fa-bars"></i>
    </button>
    
    <!-- Navigation Links (Xidhiidhiyaha bogga) -->
    <nav id="publicNavLinks" class="nav-links">
        <a href="/biyo-system/index.php">Home</a>
        <a href="#services">Services</a>
        <a href="#contact">Contact</a>
    </nav>
    
    <!-- Action Buttons (Theme Toggle + Auth Buttons) -->
    <div class="nav-actions">
        <!-- Dark/Light Mode Toggle Button -->
        <button id="themeToggle" class="theme-toggle">
            <i class="fa-solid fa-moon"></i>
        </button>
        <?php if (isset($_SESSION['role'])): ?>
            <!-- ═══ LOGGED IN: Home + Logout ═══ -->
            <a href="/biyo-system/index.php" class="btn btn-outline">Home</a>
            <a href="/biyo-system/logout.php" class="btn btn-primary">Logout</a>
        <?php else: ?>
            <!-- ═══ NOT LOGGED IN: Login + Sign Up ═══ -->
            <a href="/biyo-system/login.php" class="btn btn-outline">Login</a>
            <a href="/biyo-system/register.php" class="btn btn-primary">Sign Up</a>
        <?php endif; ?>
    </div>
</header>
