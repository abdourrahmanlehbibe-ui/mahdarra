<?php
// 1. تضمين ملف الرأس والاتصال بقاعدة البيانات
require_once 'header.php';

// حماية الصفحة: يسمح فقط لولي الأمر بالدخول
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'parent') {
    header("Location: login.php");
    exit;
}

$error = '';
$parent_id = $_SESSION['user_id'];

// 2. جلب الأبناء مع جلب آخر سجل متابعة يومي لكل ابن (إن وُجد) باستخدام Subquery ذكي
try {
    $query = "SELECT s.*, b.name_ar as branch_ar, b.name_fr as branch_fr,
                     dr.status as attendance_status, dr.notes, dr.attendance_date
              FROM students s 
              JOIN branches b ON s.branch_id = b.id 
              LEFT JOIN daily_records dr ON dr.student_id = s.id 
                   AND dr.attendance_date = (
                       SELECT MAX(attendance_date) 
                       FROM daily_records 
                       WHERE student_id = s.id
                   )
              WHERE s.parent_id = ? 
              ORDER BY s.id DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $parent_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $children = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (Exception $e) {
    $error = __('حدث خطأ أثناء جلب قائمة الأبناء ومتابعتهم.', 'Erreur lors du chargement des données.');
    $children = [];
}
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    .child-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        transition: all 0.2s ease;
    }
    .child-card:hover {
        box-shadow: 0 6px 15px rgba(0,0,0,0.04);
        border-color: #059669;
    }
    .status-badge-pending { background-color: #fef3c7; color: #d97706; }
    .status-badge-active { background-color: #d1fae5; color: #059669; }
    .status-badge-rejected { background-color: #fee2e2; color: #dc2626; }
    .daily-report-box {
        background-color: #f8fafc;
        border-radius: 10px;
        border-right: 4px solid #059669;
    }
</style>

<div class="container my-4">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-dark mb-1">
                <i class="fa-solid fa-children text-success me-2"></i>
                <?php echo __('قائمة الأبناء ومتابعتهم الحية', 'Mes enfants & Suivi en direct'); ?>
            </h2>
            <p class="text-muted small mb-0">
                <?php echo __('متابعة حالة الحضور اليومي، اللوح الجديد، والمراجعة التراثية مباشرة من المحظرة.', 'Suivez en temps réel les cours, le Loh et la révision de vos enfants.'); ?>
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="register_student.php" class="btn btn-sm btn-success px-3 py-2 fw-bold" style="border-radius: 8px;">
                <i class="fa-solid fa-user-plus me-1"></i> <?php echo __('تسجيل ابن جديد', 'Inscrire un enfant'); ?>
            </a>
            <a href="index.php" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-bold" style="border-radius: 8px;">
                <i class="fa-solid fa-house me-1"></i> <?php echo __('الرئيسية', 'Accueil'); ?>
            </a>
        </div>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger border-0 small rounded-3 mb-3"><?php echo $error; ?></div>
    <?php endif; ?>

    <?php if (empty($children)): ?>
        <div class="text-center py-5 bg-white rounded-3 border p-4">
            <div class="text-muted display-2 mb-3"><i class="fa-solid fa-user-graduate opacity-20"></i></div>
            <h5 class="fw-bold text-secondary"><?php echo __('لم تقم بتسجيل أي من أبنائك حتى الآن', 'Aucun enfant inscrit pour le moment'); ?></h5>
            <p class="text-muted small mb-4"><?php echo __('يمكنك البدء في تقديم طلب تسجيل لأبنائك في حلقاتنا القرآنية والتراثية عبر الإنترنت بسهولة.', 'Vous pouvez commencer à inscrire vos enfants facilement.'); ?></p>
            <a href="register_student.php" class="btn btn-success fw-bold px-4" style="border-radius: 10px;">
                <?php echo __('ابدأ تسجيل ابنك الآن', 'Inscrire un enfant maintenant'); ?>
            </a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($children as $child): ?>
                <div class="col-md-6">
                    <div class="card child-card p-3 h-100 d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h5 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($child['name_ar']); ?></h5>
                                <div class="text-muted small font-monospace" style="font-size: 12px;"><?php echo htmlspecialchars($child['name_fr']); ?></div>
                            </div>
                            <span class="badge px-3 py-1.5 rounded-pill small fw-bold 
                                <?php 
                                    if($child['status'] == 'pending') echo 'status-badge-pending';
                                    elseif($child['status'] == 'active') echo 'status-badge-active';
                                    else echo 'status-badge-rejected';
                                ?>">
                                <?php 
                                    if($child['status'] == 'pending') echo __('قيد الانتظار', 'En attente');
                                    elseif($child['status'] == 'active') echo __('مقبول / نشط', 'Accepté');
                                    else echo __('مرفوض', 'Refusé');
                                ?>
                            </span>
                        </div>

                        <div class="row g-2 small text-secondary mb-3">
                            <div class="col-6">
                                <i class="fa-solid fa-mosque me-1 opacity-70"></i> 
                                <strong><?php echo __('الفرع:', 'Branche:'); ?></strong> <?php echo __($child['branch_ar'], $child['branch_fr']); ?>
                            </div>
                            <div class="col-6">
                                <i class="fa-solid fa-book-open-reader me-1 opacity-70"></i> 
                                <strong><?php echo __('المستوى:', 'Niveau:'); ?></strong> 
                                <?php 
                                    if($child['level'] == 'alphabet') echo __('التهجي', 'Alphabet');
                                    elseif(strpos($child['level'], 'dix_') !== false) echo __('العشر ', 'Dixième ') . str_replace('dix_', '', $child['level']);
                                    elseif($child['level'] == 'silka') echo __('السلكة', 'Silka');
                                    elseif($child['level'] == 'rasm') echo __('الرسم', 'Rasm');
                                    elseif($child['level'] == 'fiqh_lang') echo __('الفقه واللغة', 'Fiqh');
                                ?>
                            </div>
                        </div>

                        <?php if ($child['status'] == 'active'): ?>
                            <div class="daily-report-box p-3 mt-auto">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark small"><i class="fa-solid fa-bolt text-warning me-1"></i> <?php echo __('آخر متابعة يومية:', 'Dernier suivi:'); ?></span>
                                    <?php if (!empty($child['attendance_date'])): ?>
                                        <span class="badge bg-secondary font-monospace" style="font-size: 10px;"><?php echo $child['attendance_date']; ?></span>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($child['attendance_date'])): ?>
                                    <div class="small mb-1">
                                        <strong class="text-secondary"><?php echo __('حالة الحضور:', 'Présence:'); ?></strong>
                                        <span class="fw-bold <?php echo $child['attendance_status'] == 'present' ? 'text-success' : 'text-danger'; ?>">
                                            <?php echo $child['attendance_status'] == 'present' ? __('حاضر', 'Présent') : __('غائب', 'Absent'); ?>
                                        </span>
                                    </div>
                                    <div class="small">
                                        <strong class="text-secondary"><?php echo __('ملاحظات:', 'Notes:'); ?></strong>
                                        <span class="text-dark fw-semibold"><?php echo !empty($child['notes']) ? htmlspecialchars($child['notes']) : __('لا يوجد', 'Aucune'); ?></span>
                                    </div>
                                <?php else: ?>
                                    <div class="text-muted small text-center py-1">
                                        <i class="fa-solid fa-hourglass-start me-1"></i> <?php echo __('لم يتم تدوين أي لوح له اليوم بعد.', 'Pas encore de rapport pour aujourd\'hui.'); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'footer.php'; ?>