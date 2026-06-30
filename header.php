<?php
/**
 * Header - محظرة التقوى
 * تصميم عصري مع تنظيم الجهة اليسرى
 */

require_once 'config.php';

// معالجة تغيير اللغة
if (isset($_GET['changelang'])) {
    $_SESSION['lang'] = ($_GET['changelang'] == 'fr') ? 'fr' : 'ar';
    header("Location: " . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

$dir = getDirection();
$lang_html = $_SESSION['lang'];

// جلب اسم الفرع
if (isset($_SESSION['user_id']) && in_array($_SESSION['role'], ['branch_admin', 'monitor', 'teacher'])) {
    if (!isset($_SESSION['branch_name']) && isset($_SESSION['branch_id']) && $_SESSION['branch_id'] > 0) {
        $stmt = $conn->prepare("SELECT name_ar FROM branches WHERE id = ?");
        $stmt->bind_param("i", $_SESSION['branch_id']);
        $stmt->execute();
        $stmt->bind_result($branch_name);
        $stmt->fetch();
        $stmt->close();
        $_SESSION['branch_name'] = $branch_name ?? 'فرع غير محدد';
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang_html; ?>" dir="<?php echo $dir; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo __(MAHDHARA_NAME_AR, MAHDHARA_NAME_FR); ?></title>

    <?php if ($dir == 'rtl'): ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css">
    <?php else: ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <?php endif; ?>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --nav-dark-bg: #0a0f1a;
            --primary-emerald: #10b981;
            --gold: #c9a84c;
            --bg-light: #f4f7f5;
            --text-dark: #1e293b;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: <?php echo $dir == 'rtl' ? "'Cairo', sans-serif" : "'Poppins', sans-serif"; ?>;
            background-color: var(--bg-light);
            color: var(--text-dark);
            min-height: 100vh;
            padding-top: 72px;
        }

        /* ===== الهيدر الثابت ===== */
        .custom-split-header {
            background: linear-gradient(135deg, #0a0f1a 0%, #0d3d26 50%, #1a6b52 100%);
            width: 100%;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            border-bottom: 2px solid rgba(201, 168, 76, 0.2);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
            padding: 0 1.5rem;
        }

        .header-flex-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            min-height: 72px;
            max-width: 1400px;
            margin: 0 auto;
        }

        /* ===== الجهة اليسرى (مرتبة في صف واحد) ===== */
        .left-section {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }

        /* ===== أيقونة تسجيل الخروج ===== */
        .logout-btn {
            display: flex;
            align-items: center;
            gap: 4px;
            color: rgba(255, 255, 255, 0.6);
            font-size: 0.8rem;
            font-weight: 500;
            text-decoration: none;
            padding: 0.3rem 0.8rem;
            border-radius: 30px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.06);
            transition: all 0.25s ease;
            white-space: nowrap;
        }
        .logout-btn:hover {
            background: rgba(239, 68, 68, 0.12);
            border-color: rgba(239, 68, 68, 0.2);
            color: #f87171;
            transform: translateY(-1px);
        }
        .logout-btn i {
            font-size: 0.9rem;
        }
        .logout-btn .btn-text {
            display: inline;
        }

        /* ===== بروفايل المستخدم ===== */
        .compact-profile-card {
            display: flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.06);
            padding: 0.15rem 0.7rem 0.15rem 0.4rem;
            border-radius: 30px;
            transition: all 0.2s;
        }
        .compact-profile-card:hover {
            background: rgba(255, 255, 255, 0.08);
            border-color: rgba(255, 255, 255, 0.12);
        }

        .profile-avatar {
            width: 28px;
            height: 28px;
            background: linear-gradient(135deg, #10b981, #059669);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-weight: 700;
            font-size: 0.7rem;
            flex-shrink: 0;
        }

        .profile-details {
            display: flex;
            flex-direction: column;
            line-height: 1.15;
        }

        .profile-username {
            color: #ffffff;
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .profile-userrole {
            color: rgba(255, 255, 255, 0.35);
            font-size: 0.55rem;
            font-weight: 500;
            white-space: nowrap;
        }

        /* ===== زر اللغة ===== */
        .lang-btn {
            color: rgba(255, 255, 255, 0.5);
            font-size: 0.7rem;
            font-weight: 600;
            text-decoration: none;
            padding: 0.2rem 0.6rem;
            border-radius: 6px;
            transition: all 0.2s;
            border: 1px solid transparent;
            white-space: nowrap;
        }
        .lang-btn:hover {
            color: #ffffff;
            border-color: rgba(255, 255, 255, 0.1);
            background: rgba(255, 255, 255, 0.05);
        }

        /* ===== الجانب الأيمن: الشعار + اسم المحظرة + اسم الفرع ===== */
        .brand-main {
            display: flex;
            align-items: center;
            gap: 12px;
            flex: 1;
            justify-content: flex-end;
        }

        .brand-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            background: rgba(255, 255, 255, 0.06);
            border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.05);
            color: #c9a84c;
            font-size: 1.3rem;
            flex-shrink: 0;
            transition: all 0.3s;
        }
        .brand-icon:hover {
            background: rgba(201, 168, 76, 0.1);
            border-color: rgba(201, 168, 76, 0.15);
        }

        .brand-name-group {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            line-height: 1.1;
        }

        .brand-name {
            font-family: 'Cairo', serif;
            font-size: 2.2rem;
            font-weight: 800;
            color: #ffffff;
            text-shadow: 0 4px 20px rgba(16, 185, 129, 0.15), 0 2px 8px rgba(0, 0, 0, 0.2);
            letter-spacing: 2px;
            background: linear-gradient(135deg, #ffffff 60%, #c9a84c 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            white-space: nowrap;
        }

        .brand-sub {
            color: rgba(255, 255, 255, 0.15);
            font-size: 0.5rem;
            font-weight: 400;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-top: 1px;
        }

        /* ===== اسم الفرع ===== */
        .branch-tag {
            display: flex;
            align-items: center;
            gap: 5px;
            padding: 0.2rem 0.9rem;
            background: rgba(201, 168, 76, 0.12);
            border: 1px solid rgba(201, 168, 76, 0.15);
            border-radius: 30px;
            font-size: 0.75rem;
            font-weight: 600;
            color: #fcd34d;
            white-space: nowrap;
            transition: all 0.3s;
        }
        .branch-tag:hover {
            background: rgba(201, 168, 76, 0.2);
            border-color: rgba(201, 168, 76, 0.25);
        }
        .branch-tag i {
            color: #fbbf24;
            font-size: 0.7rem;
        }

        /* ===== الموبايل ===== */
        @media (max-width: 991px) {
            body { padding-top: 60px; }
            .custom-split-header { padding: 0 0.8rem; }
            .header-flex-wrapper { min-height: 60px; }

            .brand-name { font-size: 1.6rem; }
            .brand-icon { width: 32px; height: 32px; font-size: 1rem; }
            .branch-tag { font-size: 0.6rem; padding: 0.1rem 0.6rem; }
            .brand-sub { display: none; }
            .profile-username { font-size: 0.7rem; }
            .profile-avatar { width: 24px; height: 24px; font-size: 0.65rem; }
            .profile-userrole { font-size: 0.5rem; }
            .logout-btn { font-size: 0.7rem; padding: 0.2rem 0.6rem; }
            .logout-btn .btn-text { display: none; } /* إخفاء نص "خروج" في الموبايل */
        }

        @media (max-width: 480px) {
            .brand-name { font-size: 1.2rem; }
            .brand-icon { width: 28px; height: 28px; font-size: 0.85rem; }
            .branch-tag { font-size: 0.5rem; padding: 0.05rem 0.4rem; gap: 3px; }
            .profile-username { font-size: 0.6rem; max-width: 60px; overflow: hidden; text-overflow: ellipsis; }
            .profile-userrole { font-size: 0.45rem; }
            .profile-avatar { width: 22px; height: 22px; font-size: 0.55rem; }
            .logout-btn { font-size: 0.6rem; padding: 0.15rem 0.4rem; }
            .compact-profile-card { padding: 0.15rem 0.4rem; gap: 4px; }
            .lang-btn { font-size: 0.6rem; padding: 0.15rem 0.4rem; }
            .left-section { gap: 5px; }
        }
    </style>
</head>
<body>

<header class="custom-split-header">
    <div class="header-flex-wrapper">

        <!-- ===== الجهة اليسرى (مرتبة) ===== -->
        <div class="left-section">
            
            <?php if (isset($_SESSION['user_id'])): ?>
                <!-- أيقونة خروج -->
                <a href="logout.php" class="logout-btn" title="<?php echo __('تسجيل الخروج', 'Déconnexion'); ?>">
                    <i class="fa-solid fa-right-from-bracket"></i>
                    <span class="btn-text"><?php echo __('خروج', 'Quitter'); ?></span>
                </a>

                <!-- بروفايل المستخدم -->
                <div class="compact-profile-card">
                    <div class="profile-avatar">
                        <?php echo strtoupper(mb_substr($_SESSION['full_name'] ?? 'U', 0, 1, 'UTF-8')); ?>
                    </div>
                    <div class="profile-details">
                        <span class="profile-username" title="<?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?>">
                            <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?>
                        </span>
                        <span class="profile-userrole">
                            <?php 
                            $roles = array(
                                'super_admin' => __('مدير عام', 'Super Admin'),
                                'branch_admin' => __('مدير فرع', 'Gérant'),
                                'teacher' => __('معلم', 'Enseignant'),
                                'parent' => __('ولي أمر', 'Parent'),
                                'monitor' => __('مراقب', 'Moniteur')
                            );
                            echo $roles[$_SESSION['role']] ?? $_SESSION['role'];
                            ?>
                        </span>
                    </div>
                </div>

            <?php else: ?>
                <!-- زر تسجيل الدخول -->
                <a href="login.php" class="logout-btn" style="color: #10b981;">
                    <i class="fa-solid fa-right-to-bracket"></i>
                    <span><?php echo __('دخول', 'Connexion'); ?></span>
                </a>
            <?php endif; ?>

            <!-- زر اللغة -->
            <a href="?changelang=<?php echo ($_SESSION['lang'] == 'ar') ? 'fr' : 'ar'; ?>" class="lang-btn">
                <i class="fa-solid fa-globe"></i> <?php echo ($_SESSION['lang'] == 'ar') ? 'FR' : 'AR'; ?>
            </a>

        </div>

        <!-- ===== الجهة اليمنى: شعار + اسم المحظرة + اسم الفرع ===== -->
        <div class="brand-main">
            <div class="brand-icon">
                <i class="fa-solid fa-book-open"></i>
            </div>

            <div class="brand-name-group">
                <span class="brand-name">محظرة التقوى</span>
                <span class="brand-sub">SYSTÈME DE GESTION</span>
            </div>

            <?php if (isset($_SESSION['user_id']) && in_array($_SESSION['role'], ['branch_admin', 'monitor', 'teacher']) && isset($_SESSION['branch_name'])): ?>
                <span class="branch-tag" title="<?php echo htmlspecialchars($_SESSION['branch_name']); ?>">
                    <i class="fa-solid fa-location-dot"></i>
                    <?php echo htmlspecialchars($_SESSION['branch_name']); ?>
                </span>
            <?php endif; ?>
        </div>

    </div>
</header>

<main class="py-4">
    <div class="container">