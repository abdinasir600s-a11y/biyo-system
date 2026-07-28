<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Customer Registration (auth/register.php)
 * ============================================================================
 * 
 * Boggan wuxuu u oggolaanayaa macaamiisha cusub in ay is-diiwaangeliyaan.
 * Customer keliya ayaa is-diiwaangelin kara (Admin abuuraa shaqaalaha).
 * 
 * REGISTRATION FLOW:
 * 1. Form validation (username, email, password required)
 * 2. AuthService::registerCustomer() → email unique check, hash, insert
 * 3. Success → Redirect link login page
 * 4. Error → Show message + retry
 * 
 * FIELDS: username, email, phone (optional), password
 * UI: Premium split-screen (image + form), phone numeric-only validation
 * ============================================================================
 */
$pageTitle = "Sign Up";
require_once __DIR__ . '/../includes/auth_service.php';

if (AuthService::isLoggedIn()) {
    header("Location: " . $auth->getRolePath($_SESSION['role'] ?? ''));
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($email) || empty($password)) {
        $error = 'Fadlan buuxi dhamaan meelaha loo baahan yahay!';
    } else {
        if (preg_match("/[^\p{L}' -]/u", $username)) {
            $error = 'Magaca buuxa waa xarfo kaliya. Number, dhibic, ama symbol lama ogola.';
        } else {
            $res = $auth->registerCustomer($_POST);
            if ($res['status'] === 'success') {
                // Toos ugu gee Login page-ka (Clean URL)
                header("Location: /biyo-system/auth/login.php?registered=1");
                exit();
            } else {
                $error = $res['message'];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up | Sahal Water Delivery</title>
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
        body { background: var(--bg-light); min-height: 100vh; overflow-x: hidden; }
        
        .auth-container {
            display: flex;
            min-height: 100vh;
            width: 100%;
        }

        .auth-image-side {
            flex: 1.2;
            background: linear-gradient(rgba(7, 142, 152, 0.4), rgba(2, 102, 106, 0.7)), url('/biyo-system/assets/img/service.png') center/cover no-repeat;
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
            max-width: 450px;
            text-align: center;
        }

        .logo-box { display: flex; align-items: center; justify-content: center; gap: 10px; margin-bottom: 30px; }
        .logo-box img { height: 45px; }
        .logo-box span { font-size: 1.8rem; font-weight: 900; color: var(--primary); }

        .auth-card h2 { font-size: 2rem; color: var(--text-dark); margin-bottom: 10px; }
        .auth-card p.subtitle { color: var(--text-muted); margin-bottom: 30px; font-size: 0.95rem; }

        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; text-align: left; }
        .form-group { margin-bottom: 18px; text-align: left; }
        .form-group.full { grid-column: span 2; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; font-size: 0.85rem; color: var(--text-dark); }
        .form-control {
            width: 100%;
            padding: 12px 18px;
            border: 2px solid #eee;
            border-radius: 12px;
            font-size: 0.95rem;
            transition: 0.3s;
            background: #fdfdfd;
        }
        .form-control:focus { border-color: var(--primary); outline: none; background: white; box-shadow: 0 5px 15px rgba(7, 142, 152, 0.1); }
        .field-live-error { display:none; color:#dc2626; font-size:.8rem; font-weight:700; margin-top:6px; }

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
            margin-top: 5px;
        }
        .btn-auth:hover { background: var(--primary-dark); transform: translateY(-2px); box-shadow: 0 10px 20px rgba(7, 142, 152, 0.2); }

        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 25px;
            font-size: 0.9rem;
            text-align: left;
            border-left: 5px solid;
        }
        .alert-error { background: #ffe5e5; color: #d63031; border-color: #d63031; }
        .alert-success { background: #dff9fb; color: #009432; border-color: #009432; }

        .auth-footer { margin-top: 25px; color: var(--text-muted); font-size: 0.9rem; }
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
            .form-grid { grid-template-columns: 1fr; }
            .form-group.full { grid-column: span 1; }
        }

        @media (max-width: 767px) {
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
                margin-bottom: 22px;
                flex-wrap: wrap;
            }

            .logo-box span {
                font-size: 1.35rem;
                line-height: 1.15;
            }

            .auth-card h2 {
                font-size: 1.65rem;
            }

            .auth-card p.subtitle {
                margin-bottom: 24px;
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
                font-size: 1.45rem;
            }

            .form-control {
                padding: 11px 14px;
            }
        }
    </style>
</head>
<body>

<div class="auth-container">
    <div class="auth-image-side">
        <div class="auth-image-content">
            <h1>Ku soo biir <br> Sahal Community</h1>
            <p>Maamul biyo-dalbashadaada si hufan. Sahal Water Delivery ayaad u adeegayso macaamiishaada si aad u hesho biyo nadiif ah.</p>
        </div>
    </div>
    
    <div class="auth-form-side">
        <div class="auth-card">
            <div class="logo-box">
                <img src="/biyo-system/assets/img/logo.png" alt="Logo">
                <span>Sahal Water</span>
            </div>
            
            <h2>Samayso Akoon</h2>
            <p class="subtitle">Ku biir kumannaan Soomaali ah oo isticmaala Sahal Water.</p>
            
            <div id="toast-container" class="toast-container"></div>

            <form method="POST">
                <div class="form-grid">
                    <div class="form-group full">
                        <label>Magaca Buuxa</label>
                        <input type="text" name="username" class="form-control js-name-only" placeholder="Tusaale: Ahmed Ali" pattern="[\p{L}' -]+" title="Magaca waa xarfo kaliya. Number ama symbol lama ogola." required autofocus>
                    </div>
                    
                    <div class="form-group full">
                        <label>Email Address</label>
                        <input type="email" name="email" class="form-control" placeholder="name@example.com" required>
                    </div>

                    <div class="form-group full">
                        <label>Mobile Number</label>
                        <input type="text" name="phone" class="form-control js-phone-only" placeholder="25261XXXXXXX" inputmode="numeric" pattern="\d{6,20}" title="Phone number waa number kaliya.">
                    </div>
                    
                    <div class="form-group full" style="position: relative;">
                        <label>Password</label>
                        <input type="password" name="password" id="password" class="form-control" placeholder="••••••••" required>
                        <i class="fa-solid fa-eye" id="togglePassword" style="position: absolute; right: 20px; top: 38px; cursor: pointer; color: var(--text-muted);"></i>
                    </div>
                </div>
                
                <button type="submit" class="btn-auth">
                    Abuur Akoon-ka <i class="fa-solid fa-user-plus" style="margin-left: 8px;"></i>
                </button>
            </form>
            
            <div class="auth-footer">
                Mar hore miyaad is-diiwaangelisay? <a href="/biyo-system/login.php">Soo gal Page-ka</a>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const usernameInput = document.querySelector('input[name="username"]');
    const phoneInput = document.querySelector('input[name="phone"]');
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');

    const getFieldMessage = (input) => {
        let msg = input.parentElement.querySelector('.field-live-error');
        if (!msg) {
            msg = document.createElement('small');
            msg.className = 'field-live-error';
            input.insertAdjacentElement('afterend', msg);
        }
        return msg;
    };

    const showFieldMessage = (input, message, options = {}) => {
        const msg = getFieldMessage(input);
        const { invalid = false, timeout = 2600 } = options;
        msg.textContent = message;
        msg.style.display = 'block';
        msg.dataset.liveWarning = invalid ? '0' : '1';
        input.setCustomValidity(invalid ? message : '');
        clearTimeout(msg._hideTimer);
        if (!invalid && timeout) {
            msg._hideTimer = setTimeout(() => {
                if (msg.dataset.liveWarning === '1') {
                    msg.style.display = 'none';
                }
            }, timeout);
        }
    };

    const clearFieldMessage = (input) => {
        const msg = input.parentElement.querySelector('.field-live-error');
        if (msg) {
            clearTimeout(msg._hideTimer);
            msg.style.display = 'none';
            msg.dataset.liveWarning = '0';
        }
        input.setCustomValidity('');
    };

    const filterInputChars = (input, allowedCharRegex, message) => {
        const value = input.value;
        const cleaned = Array.from(value).filter((char) => allowedCharRegex.test(char)).join('');
        if (value !== cleaned) {
            input.value = cleaned;
            showFieldMessage(input, message, { invalid: false });
            return false;
        }
        clearFieldMessage(input);
        return true;
    };

    if (usernameInput) {
        usernameInput.addEventListener('input', function() {
            filterInputChars(usernameInput, /^[\p{L}' -]$/u, 'Magaca halkaan wuxuu aqbalayaa xarfo kaliya. Number iyo symbol lama ogola.');
        });
    }

    if (phoneInput) {
        phoneInput.setAttribute('inputmode', 'numeric');
        phoneInput.addEventListener('input', function() {
            const clean = filterInputChars(phoneInput, /^\d$/, 'Phone number waa number kaliya. Qoraal, xaraf, ama symbol lama ogola.');
            if (!clean) return;
            if (phoneInput.value !== '' && !/^\d{6,20}$/.test(phoneInput.value)) {
                showFieldMessage(phoneInput, 'Phone number waa inuu noqdaa 6 ilaa 20 digit.', { invalid: true, timeout: 0 });
            }
        });
        phoneInput.addEventListener('blur', function() {
            if (phoneInput.value === '' || /^\d{6,20}$/.test(phoneInput.value)) {
                clearFieldMessage(phoneInput);
            }
        });
    }

    // Password Visibility Toggle
    if (togglePassword && passwordInput) {
        togglePassword.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
    }

    // Custom Validation Messages
    const inputs = document.querySelectorAll('input[required]');
    inputs.forEach(input => {
        input.addEventListener('invalid', function() {
            this.setCustomValidity('Fadlan meeshan ha ka tagin, waa muhiim!');
        });
        input.addEventListener('input', function() {
            this.setCustomValidity('');
        });
    });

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

    // Trigger error toast if PHP error exists
    <?php if ($error): ?>
        showToast("<?php echo $error; ?>", "error");
    <?php endif; ?>
});
</script>
</body>
</html>


