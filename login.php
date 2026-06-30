<?php
/**
 * Login Page - محظرة التقوى
 * صفحة تسجيل دخول مستقلة (بدون header.php)
 */

require_once 'config.php';

// إذا كان المستخدم مسجل دخوله، وجهه للرئيسية
if (isset($_SESSION['user_id'])) {
    echo '<script>window.location.href = "index.php";</script>';
    exit;
}

$error = '';
$email = '';

// معالجة تسجيل الدخول
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = "Veuillez saisir l'email et le mot de passe.";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['branch_id'] = $user['branch_id'] ?? null;

                // ✅ JavaScript Redirect بدلاً من header()
                echo '<script>window.location.href = "index.php";</script>';
                exit;
            } else {
                $error = 'Identifiants incorrects, veuillez reessayer.';
            }
        } catch (PDOException $e) {
            $error = 'Une erreur est survenue lors de la connexion.';
        }
    }
}

$dir = getDirection();
$lang_html = $_SESSION['lang'];
?><!DOCTYPE html>
<html lang="<?php echo $lang_html; ?>" dir="<?php echo $dir; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - Mahdhara At-Taqwa</title>

    <?php if ($dir == 'rtl'): ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css">
    <?php else: ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <?php endif; ?>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&family=Poppins:wght@400;500;600&family=Amiri:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --primary-color: #1a5f3c;
            --primary-dark: #0d3d26;
            --primary-light: #2d8a5e;
            --accent-gold: #c9a84c;
            --accent-gold-light: #e0c878;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: <?php echo $dir == 'rtl' ? "'Cairo', sans-serif" : "'Poppins', sans-serif"; ?>;
            min-height: 100vh;
            overflow-x: hidden;
        }

        .login-container {
            min-height: 100vh;
            display: flex;
        }

        /* ===== BRAND SIDE ===== */
        .brand-side {
            flex: 1;
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary-color) 50%, var(--primary-light) 100%);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 60px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .brand-side::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(201, 168, 76, 0.15) 0%, transparent 70%);
            border-radius: 50%;
            animation: pulse-glow 4s ease-in-out infinite;
        }

        .brand-side::after {
            content: '';
            position: absolute;
            bottom: -30%;
            left: -10%;
            width: 400px;
            height: 400px;
            background: radial-gradient(circle, rgba(255,255,255,0.05) 0%, transparent 70%);
            border-radius: 50%;
        }

        @keyframes pulse-glow {
            0%, 100% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.2); opacity: 0.8; }
        }

        .brand-logo {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, var(--accent-gold) 0%, var(--accent-gold-light) 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            color: var(--primary-dark);
            margin-bottom: 25px;
            box-shadow: 0 10px 30px rgba(201, 168, 76, 0.4);
            position: relative;
            z-index: 1;
        }

        .brand-title {
            font-family: 'Amiri', serif;
            font-size: 2.8rem;
            font-weight: 700;
            color: var(--accent-gold);
            margin-bottom: 15px;
            text-shadow: 0 2px 10px rgba(0,0,0,0.3);
            position: relative;
            z-index: 1;
        }

        .brand-text {
            font-size: 1.1rem;
            max-width: 450px;
            color: rgba(255,255,255,0.9);
            line-height: 1.7;
            position: relative;
            z-index: 1;
        }

        .brand-mosque {
            position: absolute;
            bottom: 20px;
            font-size: 6rem;
            color: rgba(201, 168, 76, 0.1);
        }

        /* ===== FORM SIDE ===== */
        .form-side {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px;
            background: #f8fafc;
            position: relative;
        }

        .login-box {
            width: 100%;
            max-width: 420px;
            background: #ffffff;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.08);
            border: 1px solid #e2e8f0;
        }

        .login-title {
            color: #0f172a;
            font-weight: 700;
            font-size: 1.75rem;
            margin-bottom: 8px;
        }

        .login-subtitle {
            color: #64748b;
            font-size: 0.9rem;
            margin-bottom: 25px;
        }

        .input-group-custom {
            position: relative;
            margin-bottom: 20px;
        }

        .input-group-custom i {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            transition: color 0.3s;
            <?php echo $dir == 'rtl' ? 'right: 15px;' : 'left: 15px;'; ?>
        }

        .input-custom {
            width: 100%;
            padding: 14px 15px;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            background-color: #f8fafc;
            font-size: 0.95rem;
            color: #334155;
            transition: all 0.3s ease;
            <?php echo $dir == 'rtl' ? 'padding-right: 45px;' : 'padding-left: 45px;'; ?>
        }

        .input-custom:focus {
            background-color: #ffffff;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(26, 95, 60, 0.15);
            outline: none;
        }

        .input-custom:focus + i {
            color: var(--primary-color);
        }

        .btn-login {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-light) 100%);
            color: #ffffff !important;
            font-weight: 600;
            padding: 14px;
            border-radius: 12px;
            border: none;
            width: 100%;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(26, 95, 60, 0.3);
            position: relative;
            overflow: hidden;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(26, 95, 60, 0.4);
        }

        .btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s;
        }

        .btn-login:hover::before {
            left: 100%;
        }

        .lang-switcher {
            position: absolute;
            top: 20px;
            <?php echo $dir == 'rtl' ? 'left: 20px;' : 'right: 20px;'; ?>
            z-index: 10;
        }

        .lang-switcher a {
            display: flex;
            align-items: center;
            gap: 8px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 25px;
            padding: 0.5rem 1rem;
            color: #334155;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 500;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
        }

        .lang-switcher a:hover {
            border-color: var(--primary-color);
            color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(26, 95, 60, 0.15);
        }

        .register-link {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s;
        }

        .register-link:hover {
            color: var(--primary-dark);
        }

        .alert-custom {
            border: none;
            border-radius: 10px;
            padding: 12px 16px;
            font-size: 0.9rem;
            margin-bottom: 20px;
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 991px) {
            .login-container { flex-direction: column; }
            .brand-side { 
                min-height: 300px; 
                padding: 40px 20px;
            }
            .brand-title { font-size: 2rem; }
            .form-side { padding: 30px 20px; }
            .login-box { padding: 30px 25px; }
        }
    </style>
</head>
<body>

<div class="login-container">

    <!-- BRAND SIDE -->
    <div class="brand-side">
        <div class="brand-logo">
            <i class="fa-solid fa-book-open"></i>
        </div>
        <h1 class="brand-title">Mahdhara At-Taqwa</h1>
        <p class="brand-text">
            Plateforme complete pour la gestion des mahdharas et des branches educatives, alliant authenticite et technologie moderne.
        </p>
        <div class="brand-mosque">
            <i class="fa-solid fa-mosque"></i>
        </div>
    </div>

    <!-- FORM SIDE -->
    <div class="form-side">

        <!-- Language Switcher -->
        <div class="lang-switcher">
            <?php if ($_SESSION['lang'] == 'ar'): ?>
                <a href="?changelang=fr">
                    <i class="fa-solid fa-globe"></i> Francais
                </a>
            <?php else: ?>
                <a href="?changelang=ar">
                    <i class="fa-solid fa-globe"></i> Arabe
                </a>
            <?php endif; ?>
        </div>

        <div class="login-box">

            <div class="text-center mb-4">
                <h2 class="login-title">Connexion</h2>
                <p class="login-subtitle">Bienvenue, connectez-vous a votre espace</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-custom">
                    <i class="fa-solid fa-circle-exclamation me-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST">

                <div class="input-group-custom">
                    <input type="email" name="email" class="input-custom" 
                           placeholder="Adresse e-mail" required 
                           value="<?php echo htmlspecialchars($email); ?>">
                    <i class="fa-solid fa-envelope"></i>
                </div>

                <div class="input-group-custom mb-4">
                    <input type="password" name="password" class="input-custom" 
                           placeholder="Mot de passe" required>
                    <i class="fa-solid fa-lock"></i>
                </div>

                <button type="submit" class="btn-login mb-3">
                    <i class="fa-solid fa-right-to-bracket me-2"></i> Se connecter
                </button>

                <div class="text-center mt-3">
                    <span class="text-muted small d-block mb-2">
                        Vous n'avez pas de compte parent ?
                    </span>
                    <a href="register_parent.php" class="register-link small">
                        <i class="fa-solid fa-user-plus me-1"></i> Creer un compte parent
                    </a>
                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>