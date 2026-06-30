<?php
// ============================================================
// 1. تضمين الرأس والاتصال بقاعدة البيانات
// ============================================================
require_once 'header.php';

// التحقق من حالة تسجيل الدخول
$is_logged_in = isset($_SESSION['user_id']);
$user_role = $is_logged_in ? $_SESSION['role'] : '';
$user_name = $is_logged_in ? $_SESSION['full_name'] : '';
$branch_id = $is_logged_in ? ($_SESSION['branch_id'] ?? 0) : 0;

// ============================================================
// 2. جلب البيانات الإحصائية حسب الدور
// ============================================================
if ($is_logged_in) {
    $totalStudents = 0;
    $totalBranches = 0;
    $totalTeachers = 0;
    $pendingRequests = 0;
    $monthlyPaid = 0;
    $unpaidCount = 0;
    $activeUsers = 0;
    $totalClasses = 0;
    $unpaidSalaries = 0;

    if (isset($conn) && $conn instanceof mysqli) {
        function safeQueryCount($conn, $query) {
            try {
                $result = $conn->query($query);
                if ($result && $result->num_rows > 0) {
                    $row = $result->fetch_row();
                    return (int) $row[0];
                }
                return 0;
            } catch (Exception $e) {
                return 0;
            }
        }

        $currentMonth = date('Y-m');

        if ($user_role == 'super_admin') {
            $totalStudents = safeQueryCount($conn, "SELECT COUNT(*) FROM students WHERE status = 'active'");
            $totalBranches = safeQueryCount($conn, "SELECT COUNT(*) FROM branches");
            $totalTeachers = safeQueryCount($conn, "SELECT COUNT(*) FROM teachers WHERE status = 'active'");
            $pendingRequests = safeQueryCount($conn, "SELECT COUNT(*) FROM students WHERE status = 'pending'");
            $monthlyPaid = safeQueryCount($conn, "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'paid' AND MONTH(payment_date) = MONTH(CURDATE()) AND YEAR(payment_date) = YEAR(CURDATE())");
            $unpaidCount = safeQueryCount($conn, "SELECT COUNT(*) FROM payments WHERE status = 'unpaid'");
            $activeUsers = safeQueryCount($conn, "SELECT COUNT(*) FROM users WHERE status = 'active'");
            $unpaidSalaries = safeQueryCount($conn, "SELECT COUNT(*) FROM teacher_salaries WHERE status = 'unpaid' AND salary_month = '$currentMonth'");
        }

        if ($user_role == 'branch_admin' && $branch_id > 0) {
            $totalStudents = safeQueryCount($conn, "SELECT COUNT(*) FROM students WHERE branch_id = $branch_id AND status = 'active'");
            $totalBranches = 1;
            $totalTeachers = safeQueryCount($conn, "SELECT COUNT(*) FROM teachers WHERE branch_id = $branch_id AND status = 'active'");
            $pendingRequests = safeQueryCount($conn, "SELECT COUNT(*) FROM students WHERE branch_id = $branch_id AND status = 'pending'");
            $monthlyPaid = safeQueryCount($conn, "SELECT COALESCE(SUM(p.amount), 0) FROM payments p JOIN students s ON p.student_id = s.id WHERE s.branch_id = $branch_id AND p.status = 'paid' AND MONTH(p.payment_date) = MONTH(CURDATE()) AND YEAR(payment_date) = YEAR(CURDATE())");
            $unpaidCount = safeQueryCount($conn, "SELECT COUNT(*) FROM payments p JOIN students s ON p.student_id = s.id WHERE s.branch_id = $branch_id AND p.status = 'unpaid'");
            $activeUsers = safeQueryCount($conn, "SELECT COUNT(*) FROM users WHERE branch_id = $branch_id AND status = 'active'");
            $unpaidSalaries = safeQueryCount($conn, "SELECT COUNT(*) FROM teacher_salaries ts JOIN teachers t ON ts.teacher_id = t.id WHERE t.branch_id = $branch_id AND ts.status = 'unpaid' AND ts.salary_month = '$currentMonth'");
        }
    }
}
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    .hero-section {
        background: linear-gradient(135deg, #144232 0%, #1a6b52 100%);
        border-radius: 0 0 40px 40px;
        padding: 30px 30px 20px 30px;
        margin-bottom: 30px;
        position: relative;
        overflow: hidden;
        box-shadow: 0 4px 20px rgba(20, 66, 50, 0.15);
        min-height: 200px;
    }
    .hero-section .hero-bg-shapes {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        pointer-events: none;
    }
    .hero-section .hero-bg-shapes .shape {
        position: absolute;
        border-radius: 50%;
        background: rgba(255,255,255,0.06);
    }
    .hero-section .hero-bg-shapes .shape-1 {
        width: 300px;
        height: 300px;
        top: -100px;
        right: -80px;
    }
    .hero-section .hero-bg-shapes .shape-2 {
        width: 150px;
        height: 150px;
        bottom: -50px;
        left: -50px;
    }
    .hero-section .hero-bg-shapes .shape-3 {
        width: 80px;
        height: 80px;
        bottom: 20px;
        right: 20px;
        background: rgba(16, 185, 129, 0.15);
    }
    .hero-content {
        position: relative;
        z-index: 2;
    }
    .hero-welcome h1 {
        font-size: 2.2rem;
        font-weight: 700;
        color: #fff;
        margin-bottom: 0.25rem;
    }
    .hero-welcome h1 span {
        color: #fcd34d;
    }
    .hero-welcome .hero-badges {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin: 0.5rem 0 0.75rem 0;
    }
    .hero-welcome .hero-badges .badge {
        font-size: 0.8rem;
        padding: 0.4rem 1rem;
        border-radius: 30px;
        background: rgba(255,255,255,0.15);
        color: #fff;
        backdrop-filter: blur(4px);
        border: 1px solid rgba(255,255,255,0.1);
    }
    .hero-welcome .hero-badges .badge i {
        margin-left: 0.3rem;
    }
    .hero-welcome .hero-desc {
        color: rgba(255,255,255,0.8);
        max-width: 550px;
        font-size: 0.95rem;
        margin-bottom: 0;
    }
    .hero-illustration {
        text-align: center;
        color: rgba(255,255,255,0.2);
        font-size: 5rem;
    }

    .stat-card {
        background: rgba(255,255,255,0.95);
        backdrop-filter: blur(4px);
        border: 1px solid rgba(255,255,255,0.2);
        border-radius: 14px;
        padding: 1rem 0.75rem;
        transition: transform 0.2s, box-shadow 0.2s;
        height: 100%;
        box-shadow: 0 2px 8px rgba(0,0,0,0.04);
    }
    .stat-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 12px 24px rgba(0,0,0,0.08);
    }
    .stat-card .stat-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.3rem;
        flex-shrink: 0;
    }
    .stat-card .stat-info h6 {
        font-size: 0.7rem;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        color: #6c757d;
        margin-bottom: 0;
        font-weight: 600;
    }
    .stat-card .stat-info h3 {
        font-size: 1.6rem;
        font-weight: 700;
        margin-bottom: 0;
        line-height: 1.2;
    }
    .stat-primary .stat-icon { background: rgba(13, 110, 253, 0.12); color: #0d6efd; }
    .stat-success .stat-icon { background: rgba(25, 135, 84, 0.12); color: #198754; }
    .stat-warning .stat-icon { background: rgba(255, 193, 7, 0.12); color: #ffc107; }
    .stat-danger .stat-icon { background: rgba(220, 53, 69, 0.12); color: #dc3545; }
    .stat-info .stat-icon { background: rgba(13, 202, 240, 0.12); color: #0dcaf0; }
    .stat-secondary .stat-icon { background: rgba(108, 117, 125, 0.12); color: #6c757d; }
    .stat-dark .stat-icon { background: rgba(33, 37, 41, 0.12); color: #212529; }
    .stat-purple .stat-icon { background: rgba(111, 66, 193, 0.12); color: #6f42c1; }

    .feature-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        transition: all 0.3s ease;
        box-shadow: 0 4px 6px rgba(0,0,0,0.02);
    }
    .feature-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 10px 20px rgba(5, 150, 105, 0.08);
        border-color: #059669;
    }
    .icon-box {
        width: 55px;
        height: 55px;
        background-color: rgba(5, 150, 105, 0.1);
        color: #059669;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }

    @media (max-width: 768px) {
        .hero-section {
            border-radius: 0;
            padding: 20px 20px 10px;
        }
        .hero-welcome h1 {
            font-size: 1.6rem;
        }
        .hero-illustration {
            display: none;
        }
        .stat-card .stat-info h3 {
            font-size: 1.3rem;
        }
    }
</style>

<div class="container my-4">

    <?php if (!$is_logged_in): ?>
        <div class="hero-section text-center">
            <h1 class="display-5 fw-bold mb-3"><?php echo __('مرحباً بكم في محظرة التقوى', 'Bienvenue à la Mahdhara El-Takwa'); ?></h1>
            <p class="lead mb-4 max-w-2xl mx-auto">
                <?php echo __('المنصة الإلكترونية الشاملة لإدارة الحلقات القرآنية، متابعة الحفظ والأداء الأكاديمي، وضبط الدفعات المالية بكل سهولة وأمان.', 'La plateforme électronique complète pour la gestion des cercles coraniques et le suivi des performances.'); ?>
            </p>
            <div class="d-flex justify-content-center gap-3 flex-wrap">
                <a href="login.php" class="btn btn-light btn-lg px-4 fw-bold text-success" style="border-radius: 10px;">
                    <i class="fa-solid fa-right-to-bracket me-1"></i> <?php echo __('تسجيل الدخول', 'Se connecter'); ?>
                </a>
                <a href="register_parent.php" class="btn btn-outline-light btn-lg px-4 fw-bold" style="border-radius: 10px;">
                    <i class="fa-solid fa-user-plus me-1"></i> <?php echo __('إنشاء حساب ولي أمر', 'Créer un compte parent'); ?>
                </a>
            </div>
        </div>

    <?php else: ?>
        <div class="hero-section">
            <div class="hero-bg-shapes">
                <div class="shape shape-1"></div>
                <div class="shape shape-2"></div>
                <div class="shape shape-3"></div>
            </div>

            <div class="hero-content">
                <div class="row align-items-center">
                    <div class="col-lg-8">
                        <div class="hero-welcome">
                            <h1>
                                <?php echo __('مرحباً،', 'Bonjour, '); ?>
                                <span><?= htmlspecialchars($user_name) ?></span>
                            </h1>
                            <div class="hero-badges">
                                <span class="badge">
                                    <i class="fas fa-user-shield"></i>
                                    <?php 
                                        if($user_role == 'super_admin') echo __('مدير المنصة', 'Super Admin');
                                        elseif($user_role == 'branch_admin') echo __('مدير الفرع', 'Admin de Branche');
                                        elseif($user_role == 'teacher') echo __('أستاذ', 'Enseignant');
                                        elseif($user_role == 'parent') echo __('ولي أمر', 'Parent');
                                        elseif($user_role == 'monitor') echo __('مراقب', 'Moniteur');
                                    ?>
                                </span>
                                <span class="badge">
                                    <i class="fas fa-calendar-day"></i> <?= date('Y-m-d') ?>
                                </span>
                                <span class="badge">
                                    <i class="fas fa-clock"></i> <?= date('H:i') ?>
                                </span>
                                <span class="badge">
                                    <i class="fas fa-history"></i> <?= $_SESSION['last_login'] ?? __('آخر دخول غير معروف', 'Dernière connexion inconnue') ?>
                                </span>
                            </div>
                            <p class="hero-desc">
                                <?php 
                                    if ($user_role == 'super_admin') {
                                        echo __('يمكنك من هنا إدارة جميع الطلاب والفروع والرسوم والتقارير ومتابعة حالة المنصة من مكان واحد.', 'Vous pouvez gérer ici tous les étudiants, les branches, les frais et les rapports, et suivre l\'état de la plateforme en un seul endroit.');
                                    } elseif ($user_role == 'branch_admin') {
                                        echo __('يمكنك من هنا إدارة فرعك والطلاب والشيوخ والرسوم الخاصة بفرعك.', 'Vous pouvez gérer ici votre branche, les élèves, les enseignants et les frais de votre branche.');
                                    } elseif ($user_role == 'monitor' || $user_role == 'teacher') {
                                        echo __('يمكنك من هنا إنشاء لوائح الحضور اليومية ومتابعة أرشيف الحضور.', 'Vous pouvez créer des listes de présence quotidiennes et consulter les archives.');
                                    } elseif ($user_role == 'parent') {
                                        echo __('يمكنك من هنا متابعة أبنائك وحضورهم ومدفوعاتهم.', 'Vous pouvez suivre vos enfants, leur présence et leurs paiements.');
                                    }
                                ?>
                            </p>
                        </div>
                    </div>
                    <div class="col-lg-4 d-none d-lg-block text-center hero-illustration">
                        <i class="fas fa-chart-line"></i>
                    </div>
                </div>

                <?php if ($user_role == 'super_admin' || $user_role == 'branch_admin'): ?>
                <div class="row g-3 mt-3">
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="stat-card stat-primary">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-2"><i class="fas fa-user-graduate"></i></div>
                                <div class="stat-info">
                                    <h6><?php echo $user_role == 'super_admin' ? __('إجمالي الطلاب', 'Total Élèves') : __('طلاب فرعي', 'Élèves de ma branche'); ?></h6>
                                    <h3><?= number_format($totalStudents) ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php if ($user_role == 'super_admin'): ?>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="stat-card stat-success">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-2"><i class="fas fa-school"></i></div>
                                <div class="stat-info">
                                    <h6><?php echo __('عدد الفروع', 'Branches'); ?></h6>
                                    <h3><?= number_format($totalBranches) ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="stat-card stat-warning">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-2"><i class="fas fa-chalkboard-teacher"></i></div>
                                <div class="stat-info">
                                    <h6><?php echo $user_role == 'super_admin' ? __('الشيوخ', 'Enseignants') : __('شيوخ فرعي', 'Enseignants de ma branche'); ?></h6>
                                    <h3><?= number_format($totalTeachers) ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="stat-card stat-danger">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-2"><i class="fas fa-file-signature"></i></div>
                                <div class="stat-info">
                                    <h6><?php echo $user_role == 'super_admin' ? __('طلبات جديدة', 'Nouvelles demandes') : __('طلبات فرعي', 'Demandes de ma branche'); ?></h6>
                                    <h3><?= number_format($pendingRequests) ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="stat-card stat-info">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-2"><i class="fas fa-money-bill-wave"></i></div>
                                <div class="stat-info">
                                    <h6><?php echo $user_role == 'super_admin' ? __('الرسوم المحصلة (شهر)', 'Frais encaissés (mois)') : __('رسوم محصلة (شهر)', 'Frais encaissés (mois)'); ?></h6>
                                    <h3><?= number_format($monthlyPaid, 0) ?> MRU</h3>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="stat-card stat-secondary">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-2"><i class="fas fa-exclamation-triangle"></i></div>
                                <div class="stat-info">
                                    <h6><?php echo $user_role == 'super_admin' ? __('رسوم غير مدفوعة', 'Frais impayés') : __('رسوم غير مدفوعة (فرعي)', 'Frais impayés (ma branche)'); ?></h6>
                                    <h3><?= number_format($unpaidCount) ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php if ($user_role == 'super_admin'): ?>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="stat-card stat-dark">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-2"><i class="fas fa-users"></i></div>
                                <div class="stat-info">
                                    <h6><?php echo __('مستخدمين نشطين', 'Utilisateurs actifs'); ?></h6>
                                    <h3><?= number_format($activeUsers) ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="stat-card stat-purple">
                            <div class="d-flex align-items-center">
                                <div class="stat-icon me-2"><i class="fas fa-coins"></i></div>
                                <div class="stat-info">
                                    <h6><?php echo $user_role == 'super_admin' ? __('رواتب غير مدفوعة (شهر)', 'Salaires impayés (mois)') : __('رواتب غير مدفوعة (فرعي)', 'Salaires impayés (ma branche)'); ?></h6>
                                    <h3><?= number_format($unpaidSalaries) ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <h3 class="fw-bold text-dark mb-4"><?php echo __('الخدمات المتاحة لك', 'Services disponibles'); ?></h3>

        <div class="row g-4">
            
            <?php if ($user_role == 'parent'): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="card feature-card h-100 p-3">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="icon-box"><i class="fa-solid fa-child-reaching"></i></div>
                            <h5 class="fw-bold mb-0 text-dark"><?php echo __('تسجيل الأبناء', 'Inscrire mes enfants'); ?></h5>
                        </div>
                        <p class="text-muted small"><?php echo __('تقديم طلب تسجيل جديد لأحد أبنائك.', 'Inscrire un nouvel enfant.'); ?></p>
                        <a href="register_student.php" class="btn btn-sm btn-success mt-auto fw-bold p-2" style="border-radius: 8px;">
                            <?php echo __('ابدأ التسجيل الآن', 'Commencer l\'inscription'); ?>
                        </a>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="card feature-card h-100 p-3">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="icon-box"><i class="fa-solid fa-chart-line"></i></div>
                            <h5 class="fw-bold mb-0 text-dark"><?php echo __('متابعة الأداء الأكاديمي', 'Suivi Académique'); ?></h5>
                        </div>
                        <p class="text-muted small"><?php echo __('متابعة الحفظ والمراجعة والحضور.', 'Suivi de la mémorisation et de la présence.'); ?></p>
                        <a href="my_children.php" class="btn btn-sm btn-outline-success mt-auto fw-bold p-2" style="border-radius: 8px;">
                            <?php echo __('عرض قائمة الأبناء', 'Voir mes enfants'); ?>
                        </a>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="card feature-card h-100 p-3">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="icon-box"><i class="fa-solid fa-wallet"></i></div>
                            <h5 class="fw-bold mb-0 text-dark"><?php echo __('المدفوعات والرسوم', 'Paiements & Frais'); ?></h5>
                        </div>
                        <p class="text-muted small"><?php echo __('متابعة الفواتير والمدفوعات.', 'Suivre les factures et paiements.'); ?></p>
                        <a href="parent_billing.php" class="btn btn-sm btn-outline-success mt-auto fw-bold p-2" style="border-radius: 8px;">
                            <?php echo __('كشف الحساب المالي', 'Relevé financier'); ?>
                        </a>
                    </div>
                </div>

                <div class="col-md-6 col-lg-4">
                    <div class="card feature-card h-100 p-3">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="icon-box" style="background-color: rgba(245, 158, 11, 0.1); color: #f59e0b;">
                                <i class="fa-solid fa-calendar-check"></i>
                            </div>
                            <h5 class="fw-bold mb-0 text-dark"><?php echo __('سجل حضور أبنائي', 'Présence de mes enfants'); ?></h5>
                        </div>
                        <p class="text-muted small"><?php echo __('عرض تقارير الحضور والغياب.', 'Consulter les rapports de présence.'); ?></p>
                        <a href="child_attendance.php" class="btn btn-sm btn-outline-warning mt-auto fw-bold p-2" style="border-radius: 8px;">
                            <?php echo __('عرض السجل', 'Voir les rapports'); ?>
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($user_role == 'super_admin' || $user_role == 'branch_admin'): ?>
                
                <!-- ===== بطاقة طلبات التسجيل (للمدير العام ومدير الفرع) ===== -->
                <div class="col-md-6">
                    <div class="card feature-card h-100 p-3">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="icon-box"><i class="fa-solid fa-clipboard-list"></i></div>
                            <h5 class="fw-bold mb-0 text-dark">
                                <?php echo $user_role == 'super_admin' ? __('طلبات التسجيل الواردة', 'Demandes d\'inscription') : __('طلبات تسجيل فرعي', 'Demandes de ma branche'); ?>
                            </h5>
                        </div>
                        <p class="text-muted small">
                            <?php echo $user_role == 'super_admin' 
                                ? __('مراجعة طلبات الانضمام الجديدة لجميع الفروع وقبولها أو رفضها.', 'Gérer les nouvelles demandes de toutes les branches.') 
                                : __('مراجعة طلبات الانضمام الجديدة لفرعك وقبولها أو رفضها.', 'Gérer les nouvelles demandes de votre branche.'); ?>
                        </p>
                        <div class="d-flex justify-content-between align-items-center mt-2">
                            <span class="badge bg-warning text-dark px-3 py-2">
                                <i class="fa-solid fa-clock me-1"></i> <?php echo __('معلقة', 'En attente'); ?>: <?= $pendingRequests ?>
                            </span>
                            <a href="admin_requests.php" class="btn btn-sm btn-success mt-auto fw-bold p-2" style="border-radius: 8px;">
                                <i class="fa-solid fa-eye me-1"></i> <?php echo __('عرض الطلبات', 'Voir les demandes'); ?>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card feature-card h-100 p-3">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="icon-box"><i class="fa-solid fa-user-graduate"></i></div>
                            <h5 class="fw-bold mb-0 text-dark"><?php echo $user_role == 'super_admin' ? __('إدارة الطلاب النشطين', 'Gestion des élèves') : __('إدارة طلاب فرعي', 'Gestion des élèves de ma branche'); ?></h5>
                        </div>
                        <p class="text-muted small"><?php echo $user_role == 'super_admin' ? __('عرض وإدارة جميع الطلاب.', 'Gérer tous les élèves.') : __('عرض وإدارة طلاب فرعك.', 'Gérer les élèves de votre branche.'); ?></p>
                        <a href="active_students.php" class="btn btn-sm btn-success mt-auto fw-bold p-2 w-100" style="border-radius: 8px;">
                            <i class="fa-solid fa-arrow-pointer me-1"></i> <?php echo __('دخول الإدارة', 'Accéder à la gestion'); ?>
                        </a>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card feature-card h-100 p-3" style="border-inline-start: 4px solid #8b5cf6 !important;">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="icon-box" style="background-color: rgba(139, 92, 246, 0.1); color: #8b5cf6;">
                                <i class="fa-solid fa-chalkboard-user"></i>
                            </div>
                            <h5 class="fw-bold mb-0 text-dark"><?php echo $user_role == 'super_admin' ? __('شؤون الشيوخ', 'Gestion des enseignants') : __('شؤون شيوخ فرعي', 'Gestion des enseignants de ma branche'); ?></h5>
                        </div>
                        <p class="text-muted small">
                            <?php echo $user_role == 'super_admin' ? __('إدارة جميع الشيوخ ورواتبهم.', 'Gérer tous les enseignants et leurs salaires.') : __('إدارة شيوخ فرعك ورواتبهم.', 'Gérer les enseignants de votre branche et leurs salaires.'); ?>
                        </p>
                        <div class="d-flex gap-3 mt-2 flex-wrap">
                            <span class="badge bg-light text-dark border px-3 py-2">
                                <i class="fa-solid fa-users text-primary"></i> <?php echo __('عدد الشيوخ', 'Total'); ?>: <?= $totalTeachers ?>
                            </span>
                            <?php if ($unpaidSalaries > 0): ?>
                                <span class="badge bg-danger text-white px-3 py-2">
                                    <i class="fa-solid fa-exclamation-circle"></i> <?php echo __('رواتب غير مدفوعة', 'Salaires impayés'); ?>: <?= $unpaidSalaries ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-success text-white px-3 py-2">
                                    <i class="fa-solid fa-check-circle"></i> <?php echo __('جميع الرواتب مدفوعة', 'Tous les salaires payés'); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <a href="manage_teachers.php" class="btn btn-sm btn-success mt-auto fw-bold p-2" style="border-radius: 8px; background-color: #8b5cf6; border-color: #8b5cf6;">
                            <i class="fa-solid fa-arrow-pointer me-1"></i> <?php echo __('دخول الإدارة', 'Accéder à la gestion'); ?>
                        </a>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card feature-card h-100 p-3" style="border-inline-start: 4px solid #10b981 !important;">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="icon-box" style="background-color: rgba(16, 185, 129, 0.1); color: #10b981;"><i class="fa-solid fa-sack-dollar"></i></div>
                            <h5 class="fw-bold mb-0 text-dark"><?php echo $user_role == 'super_admin' ? __('الحسابات والرسوم المالية', 'Gestion Financière') : __('الحسابات المالية لفرعي', 'Gestion Financière de ma branche'); ?></h5>
                        </div>
                        <p class="text-muted small"><?php echo $user_role == 'super_admin' ? __('إدارة فواتير جميع الفروع.', 'Gérer les factures de toutes les branches.') : __('إدارة فواتير طلاب فرعك.', 'Gérer les factures des élèves de votre branche.'); ?></p>
                        <a href="manage_payments.php" class="btn btn-sm btn-success mt-auto fw-bold p-2" style="border-radius: 8px; background-color: #10b981; border-color: #10b981;">
                            <i class="fa-solid fa-calculator me-1"></i> <?php echo __('فتح النظام المالي', 'Ouvrir la finance'); ?>
                        </a>
                    </div>
                </div>

                <?php if ($user_role == 'branch_admin'): ?>
                <div class="col-md-6">
                    <div class="card feature-card h-100 p-3" style="border-inline-start: 4px solid #0ea5e9 !important;">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="icon-box" style="background-color: rgba(14, 165, 233, 0.1); color: #0ea5e9;">
                                <i class="fa-solid fa-user-shield"></i>
                            </div>
                            <h5 class="fw-bold mb-0 text-dark"><?php echo __('إدارة المراقبين', 'Gestion des moniteurs'); ?></h5>
                        </div>
                        <p class="text-muted small">
                            <?php echo __('إنشاء حسابات مراقبين لمتابعة حضور وغياب الطلاب في فرعك.', 'Créer des comptes moniteurs pour suivre la présence des élèves dans votre branche.'); ?>
                        </p>
                        <a href="manage_monitors.php" class="btn btn-sm btn-info mt-auto fw-bold p-2" style="border-radius: 8px; color: #fff; background-color: #0ea5e9; border-color: #0ea5e9;">
                            <i class="fa-solid fa-arrow-pointer me-1"></i> <?php echo __('دخول الإدارة', 'Accéder à la gestion'); ?>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($user_role == 'super_admin'): ?>
                    <div class="col-12">
                        <div class="card feature-card h-100 p-3" style="border-inline-start: 4px solid #dc2626 !important;">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <div class="icon-box" style="background-color: rgba(220, 38, 38, 0.1); color: #dc2626;"><i class="fa-solid fa-screwdriver-wrench"></i></div>
                                <h5 class="fw-bold mb-0 text-dark"><?php echo __('إدارة الفروع والتعيينات العليا', 'Contrôle des Branches & Admins'); ?></h5>
                            </div>
                            <p class="text-muted small"><?php echo __('صلاحيات الإدارة العليا لإنشاء محاظر جديدة وتعيين المدراء.', 'Gestion exclusive des succursales et nomination des directeurs.'); ?></p>
                            <a href="super_dashboard.php" class="btn btn-sm btn-danger mt-auto fw-bold p-2" style="border-radius: 8px;">
                                <i class="fa-solid fa-gears me-1"></i> <?php echo __('فتح لوحة التحكم العليا', 'Ouvrir la console'); ?>
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

            <?php endif; ?>

<!-- ===== بطاقة إنشاء لائحة الحضور (للمراقب والمعلم فقط) ===== -->
<?php if (in_array($user_role, ['teacher', 'monitor'])): ?>
    <div class="col-md-6">
        <div class="card feature-card h-100 p-3" style="border-inline-start: 4px solid #f59e0b !important;">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="icon-box" style="background-color: rgba(245, 158, 11, 0.1); color: #f59e0b;">
                    <i class="fa-solid fa-clipboard-check"></i>
                </div>
                <h5 class="fw-bold mb-0 text-dark"><?php echo __('إنشاء لائحة حضور', 'Créer une liste de présence'); ?></h5>
            </div>
            <p class="text-muted small"><?php echo __('تسجيل حضور وغياب الطلاب اليومي، مع أرشفة اللوائح.', 'Enregistrer la présence quotidienne des élèves et archiver les listes.'); ?></p>
            <div class="d-flex gap-2 mt-auto">
                <a href="create_attendance.php" class="btn btn-sm btn-warning fw-bold p-2" style="border-radius: 8px; color: #fff; background-color: #f59e0b; border-color: #f59e0b;">
                    <i class="fa-solid fa-plus me-1"></i> <?php echo __('لائحة جديدة', 'Nouvelle liste'); ?>
                </a>
                <a href="attendance_archive.php" class="btn btn-sm btn-outline-secondary fw-bold p-2" style="border-radius: 8px;">
                    <i class="fa-solid fa-archive me-1"></i> <?php echo __('الأرشيف', 'Archives'); ?>
                </a>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ===== بطاقة أرشيف الحضور (للمدير العام ومدير الفرع) ===== -->
<?php if (in_array($user_role, ['super_admin', 'branch_admin'])): ?>
    <div class="col-md-6">
        <div class="card feature-card h-100 p-3" style="border-inline-start: 4px solid #6b7280 !important;">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="icon-box" style="background-color: rgba(107, 114, 128, 0.1); color: #6b7280;">
                    <i class="fa-solid fa-archive"></i>
                </div>
                <h5 class="fw-bold mb-0 text-dark"><?php echo __('أرشيف الحضور', 'Archives de présence'); ?></h5>
            </div>
            <p class="text-muted small"><?php echo ($user_role == 'super_admin') ? __('عرض جميع لوائح الحضور لجميع الفروع.', 'Voir toutes les listes de présence.') : __('عرض لوائح الحضور الخاصة بفرعك.', 'Voir les listes de présence de votre branche.'); ?></p>
            <a href="attendance_archive.php" class="btn btn-sm btn-secondary mt-auto fw-bold p-2" style="border-radius: 8px;">
                <i class="fa-solid fa-eye me-1"></i> <?php echo __('عرض الأرشيف', 'Voir les archives'); ?>
            </a>
        </div>
    </div>
<?php endif; ?>
        </div>
    <?php endif; ?>

</div>

<?php require_once 'footer.php'; ?>