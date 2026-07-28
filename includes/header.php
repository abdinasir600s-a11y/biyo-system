<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Public Header (includes/header.php)
 * ============================================================================
 *
 * This file provides the HTML <head> section for public pages (landing, login, register).
 * It includes meta tags, favicon, Google Fonts, Font Awesome, and custom CSS.
 * ============================================================================
 */
?>
<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<?php $logoVer = @filemtime(__DIR__ . '/../assets/img/logo.png') ?: time(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- SEO: Description meta tag -->
    <meta name="description" content="Water Tanker System - Reliable Water Delivery and Ceel Management.">
    <!-- Dynamic Page Title -->
    <title><?php echo isset($pageTitle) ? $pageTitle . ' | ' : ''; ?>Biyo</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="/biyo-system/assets/img/logo.png?v=<?php echo $logoVer; ?>">
    <link rel="apple-touch-icon" href="/biyo-system/assets/img/logo.png?v=<?php echo $logoVer; ?>">

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="/biyo-system/assets/css/style.css?v=<?php echo time(); ?>">
</head>
<body class="<?php echo isset($_COOKIE['theme']) && $_COOKIE['theme'] == 'dark' ? 'dark-mode' : ''; ?>">
