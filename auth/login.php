<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Login Page (auth/login.php)
 * ============================================================================
 * 
 * Boggan wuxuu maamulaa galitaanka system-ka (Multi-role Login).
 * 
 * LOGIN FLOW:
 * Email + Password → Direct login for all roles (Admin, Driver, Customer)
 * Success → Session creation + redirect role panel
 * Failed → Error message + retry
 * 
 * ROLE REDIRECTS:
 * - Admin → /biyo-system/admin
 * - Driver → /biyo-system/admin (driver panel)
 * - Customer → /biyo-system/customer
 * 
 * UI: Premium split-screen design (image + form)
 * ============================================================================
 */
$pageTitle = "Login";
require_once __DIR__ . '/../includes/auth_service.php';

if (AuthService::isLoggedIn()) {
    header("Location: " . $auth->getRolePath($_SESSION['role'] ?? ''));
    exit();
}

$error = '';
$step = 1; 
$pending_user_id = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['login'])) {
        $res = $auth->login($_POST['email'], $_POST['password']);
        if ($res['status'] === 'success') {
            header("Location: " . $auth->getRolePath($res['role']));
            exit();
        } else {
            $error = $res['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Sahal Water Delivery</title>
    <?php $logoVer = @filemtime(__DIR__ . '/../assets/img/logo.png') ?: time(); ?>
    <link rel="icon" type="image/png" href="/biyo-system/assets/img/logo.png?v=<?php echo $logoVer; ?>">
    <link rel="shortcut icon" type="image/png" href="/biyo-system/assets/img/logo.png?v=<?php echo $logoVer; ?>">
    <link rel="apple-touch-icon" href="/biyo-system/assets/img/logo.png?v=<?php echo $logoVer; ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        :root {
            --primary: #078E98;
            --primary-dark: #02666A;
            --accent: #75CAD0;
            --bg-light: #DBE9F0;
            --text-dark: #1a2b3c;
            --text-muted: #5a6b7d;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Inter', sans-serif; }
        body { background: var(--bg-light); height: 100vh; overflow: hidden; }
        
        .auth-container {
            display: flex;
            height: 100vh;
            width: 100%;
        }

        .auth-image-side {
            flex: 1.2;
            background: linear-gradient(rgba(7, 142, 152, 0.6), rgba(2, 102, 106, 0.8)), url('/biyo-system/assets/img/hero.png') center/cover no-repeat;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 50px;
            color: white;
            text-align: left;
        }

        .auth-image-content { max-width: 600px; }
        .auth-image-content h1 { font-size: 3.5rem; font-weight: 800; margin-bottom: 20px; line-height: 1.1; }
        .auth-image-content p { font-size: 1.2rem; opacity: 0.9; line-height: 1.6; }

        .auth-form-side {
            flex: 0.8;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px;
            box-shadow: -10px 0 30px rgba(0,0,0,0.05);
        }

        .auth-card {
            width: 100%;
            max-width: 420px;
            text-align: center;
        }

        .logo-box { display: flex; align-items: center; justify-content: center; gap: 10px; margin-bottom: 40px; }
        .logo-box img { height: 45px; }
        .logo-box span { font-size: 1.8rem; font-weight: 900; color: var(--primary); }

        .auth-card h2 { font-size: 2.2rem; color: var(--text-dark); margin-bottom: 10px; }
        .auth-card p.subtitle { color: var(--text-muted); margin-bottom: 40px; font-size: 1rem; }

        .form-group { margin-bottom: 20px; text-align: left; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; font-size: 0.9rem; color: var(--text-dark); }
        .form-control {
            width: 100%;
            padding: 14px 20px;
            border: 2px solid #eee;
            border-radius: 12px;
            font-size: 1rem;
            transition: 0.3s;
            background: #fdfdfd;
        }
        .form-control:focus { border-color: var(--primary); outline: none; background: white; box-shadow: 0 5px 15px rgba(7, 142, 152, 0.1); }

        .btn-auth {
            width: 100%;
            padding: 16px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1.1rem;
            font-weight: 700;
            cursor: pointer;
            transition: 0.3s;
            margin-top: 10px;
        }
        .btn-auth:hover { background: var(--primary-dark); transform: translateY(-2px); box-shadow: 0 10px 20px rgba(7, 142, 152, 0.2); }

        .alert {
            background: #ffe5e5;
            color: #d63031;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 25px;
            font-size: 0.9rem;
            text-align: left;
            border-left: 5px solid #d63031;
        }

        .auth-footer { margin-top: 30px; color: var(--text-muted); font-size: 0.95rem; }
        .auth-footer a { color: var(--primary); font-weight: 700; text-decoration: none; }

        /* Toast Styling */
        .toast-container {
            position: fixed;
            top: 30px;
            right: 30px;
            z-index: 9999;
        }
        .toast {
            background: white;
            padding: 16px 25px;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 10px;
            transform: translateX(120%);
            transition: 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            border-left: 6px solid var(--primary);
            min-width: 300px;
        }
        .toast.show { transform: translateX(0); }
        .toast.error { border-left-color: #d63031; }
        .toast.success { border-left-color: #009432; }
        .toast i { font-size: 1.2rem; }
        .toast.error i { color: #d63031; }
        .toast.success i { color: #009432; }
        .toast-content { font-size: 0.95rem; font-weight: 600; color: var(--text-dark); }

        @media (max-width: 1024px) {
            .auth-container {
                flex-direction: column;
            }
            .auth-image-side {
                display: flex;
                flex: 0 0 auto;
                min-height: 240px;
                padding: 32px 24px;
                text-align: center;
            }
            .auth-image-content h1 {
                font-size: 2.4rem;
            }
            .auth-image-content p {
                font-size: 1rem;
            }
            .auth-form-side { flex: 1; }
        }

        @media (max-width: 767px) {
            body {
                height: auto;
                min-height: 100vh;
                overflow-y: auto;
                overflow-x: hidden;
            }

            .auth-container {
                min-height: 100vh;
                height: auto;
            }

            .auth-form-side {
                padding: 28px 18px;
                align-items: flex-start;
            }

            .auth-image-side {
                min-height: 190px;
                padding: 24px 18px;
            }

            .auth-image-content h1 {
                font-size: 1.85rem;
                margin-bottom: 10px;
            }

            .auth-image-content p {
                font-size: .9rem;
                line-height: 1.45;
            }

            .auth-card {
                max-width: 100%;
                padding: 16px 0;
            }

            .logo-box {
                margin-bottom: 24px;
                flex-wrap: wrap;
            }

            .logo-box span {
                font-size: 1.35rem;
                line-height: 1.15;
            }

            .auth-card h2 {
                font-size: 1.7rem;
            }

            .auth-card p.subtitle {
                margin-bottom: 26px;
            }

            .form-control,
            .btn-auth {
                min-height: 46px;
            }

            .toast-container {
                top: 12px;
                right: 12px;
                left: 12px;
            }

            .toast {
                min-width: 0;
                width: 100%;
            }
        }

        @media (max-width: 374px) {
            .auth-image-side {
                min-height: 160px;
                padding: 20px 12px;
            }

            .auth-image-content h1 {
                font-size: 1.55rem;
            }

            .auth-form-side {
                padding: 20px 12px;
            }

            .logo-box span {
                font-size: 1.18rem;
            }

            .auth-card h2 {
                font-size: 1.5rem;
            }

            .form-control {
                padding: 12px 14px;
            }
        }
    </style>
</head>
<body>

<div class="auth-container">
    <div class="auth-image-side">
        <div class="auth-image-content">
            <h1>Ku soo dhowow <br> Sahal Portal</h1>
            <p>Maamul dalabaadkaaga iyo biyahaaga hal meel oo sugan. Biyo nadiif ah (Clean Water), Sahal Water ayaad u adeegayso macaamiishaada.</p>
        </div>
    </div>
    
    <div class="auth-form-side">
        <div class="auth-card">
            <div class="logo-box">
                <img src="/biyo-system/assets/img/logo.png" alt="Logo">
                <span>Sahal Water Delivery</span>
            </div>
            
            <div id="toast-container" class="toast-container"></div>

                <h2>Soo Gal</h2>
                <p class="subtitle">Fadlan geli macluumaadkaaga si aad u bilowdo.</p>

                <form method="POST">
                    <div class="form-group">
                        <label>Email Address</label>
                        <input type="email" name="email" class="form-control" placeholder="name@example.com" required autofocus>
                    </div>
                    
                    <div class="form-group" style="position: relative;">
                        <label>Password</label>
                        <input type="password" name="password" id="password" class="form-control" placeholder="••••••••" required>
                        <i class="fa-solid fa-eye" id="togglePassword" style="position: absolute; right: 20px; top: 40px; cursor: pointer; color: var(--text-muted);"></i>
                    </div>
                    
                    <button type="submit" name="login" class="btn-auth">
                        Login <i class="fa-solid fa-right-to-bracket" style="margin-left: 8px;"></i>
                    </button>
                </form>
                
                <script>
                    const togglePassword = document.querySelector('#togglePassword');
                    const password = document.querySelector('#password');
                    togglePassword.addEventListener('click', function (e) {
                        const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
                        password.setAttribute('type', type);
                        this.classList.toggle('fa-eye-slash');
                    });
                </script>
                
                <div class="auth-footer">
                    Ma haysatid Akoon? <a href="/biyo-system/register.php">Is-diiwaangeli Hada</a>
                </div>
        </div>
    </div>
</div>

<script>
    // Toast Function
    function showToast(message, type = 'success') {
        const container = document.getElementById('toast-container');
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        const icon = type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation';
        
        toast.innerHTML = `
            <i class="fa-solid ${icon}"></i>
            <div class="toast-content">${message}</div>
        `;
        
        container.appendChild(toast);
        setTimeout(() => toast.classList.add('show'), 10);
        
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 500);
        }, 4000);
    }

    // Trigger toast based on URL or PHP error
    window.addEventListener('DOMContentLoaded', () => {
        <?php if ($error): ?>
            showToast("<?php echo $error; ?>", "error");
        <?php endif; ?>

        <?php if (isset($_GET['registered'])): ?>
            showToast("Akoon-kaaga waa la sameeyay! Fadlan gal (Login).", "success");
        <?php endif; ?>
    });
</script>

</body>
</html>
