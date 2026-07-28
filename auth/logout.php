<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Logout Handler (auth/logout.php)
 * ============================================================================
 * 
 * Filekan wuxuu maamulaa ka bixitaanka system-ka (Logout).
 * 
 * SHAQADA:
 * 1. Session-ka bilow (haddii uusan bilaaban)
 * 2. Session data oo dhan tirtir (session_unset)
 * 3. Session burburin (session_destroy)
 * 4. Redirect homepage (landing page)
 * ============================================================================
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }
session_unset();    // Dhammaan session variables ka nadiifi
session_destroy();  // Session-ka oo dhan burburin
header("Location: /biyo-system/index.php"); // Redirect to home/landing via .htaccess
exit();
?>
