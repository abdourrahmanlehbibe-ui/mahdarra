<?php
// 1. تضمين ملف الرأس والاتصال بقاعدة البيانات
require_once 'header.php';

// حماية الصفحة: يسمح فقط للمدير العام ومدير الفرع بالدخول
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['super_admin', 'branch_admin'])) {
    header("Location: index.php");
    exit;
}

$error = '';
$success = '';
$user_role = $_SESSION['role'];
$admin_branch_id = $_SESSION['branch_id'];

// 2. معالجة عمليات القبول أو الرفض (POST)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'], $_POST['student_id'])) {
    $student_id = intval($_POST['student_id']);
    $action = $_POST['action']; // إما 'approve' أو 'reject'
    $new_status = ($action === 'approve') ? 'active' : 'rejected';

    try {
        // إذا كان مدير فرع، نتأكد أولاً أن الطالب ينتمي لنفس فرعه زيادة في الأمان
        if ($user_role === 'branch_admin') {
            $check_stmt = $pdo->prepare("SELECT branch_id FROM students WHERE id = ?");
            $check_stmt->execute([$student_id]);
            $student = $check_stmt->fetch();
            
            if (!$student || $student['branch_id'] != $admin_branch_id) {
                throw new Exception(__('غير مصرح لك بتعديل بيانات هذا الطالب.', 'Vous n\'êtes pas autorisé à modifier cet élève.'));
            }
        }

        // تحديث حالة الطالب في قاعدة البيانات
        $update_stmt = $pdo->prepare("UPDATE students SET status = ? WHERE id = ?");
        $update_stmt->execute([$new_status, $student_id]);

        if ($action === 'approve') {
            $success = __('تم قبول الطالب بنجاح ونقله إلى القائمة النشطة.', 'L\'élève a été accepté avec succès.');
        } else {
            $success = __('تم رفض طلب التسجيل المحدود.', 'La demande d\'inscription a été refusée.');
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    } catch (PDOException $e) {
        $error = __('حدث خطأ أثناء تحديث حالة الطالب.', 'Erreur lors de la mise à jour du statut.');
    }
}

// 3. جلب الطلبات المعلقة (pending) بناءً على صلاحية المدير
try {
    if ($user_role === 'super_admin') {
        // المدير العام يرى كل شيء
        $query = "SELECT s.*, b.name_ar as branch_ar, b.name_fr as branch_fr, u.full_name as parent_name 
                  FROM students s
                  JOIN branches b ON s.branch_id = b.id
                  JOIN users u ON s.parent_id = u.id
                  WHERE s.status = 'pending'
                  ORDER BY s.id DESC";
        $stmt = $pdo->query($query);
    } else {
        // مدير الفرع يرى فرعه فقط
        $query = "SELECT s.*, b.name_ar as branch_ar, b.name_fr as branch_fr, u.full_name as parent_name 
                  FROM students s
                  JOIN branches b ON s.branch_id = b.id
                  JOIN users u ON s.parent_id = u.id
                  WHERE s.status = 'pending' AND s.branch_id = ?
                  ORDER BY s.id DESC";
        $stmt = $pdo->prepare($query);
        $stmt->execute([$admin_branch_id]);
    }
    $pending_students = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = __('حدث خطأ أثناء جلب طلبات التسجيل.', 'Erreur lors du chargement des demandes.');
    $pending_students = [];
}
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    .admin-card {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 4px 12px rgba(0,0,0,0.02);
    }
    .table-responsive {
        border-radius: 12px;
        overflow: hidden;
    }
    .table thead {
        background-color: #f1f5f9;
        color: #334155;
    }
    .badge-level {
        background-color: #e0f2fe;
        color: #0369a1;
        font-weight: 600;
    }
</style>

<div class="container my-4">
    
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-dark mb-1">
                <i class="fa-solid fa-clipboard-list text-success me-2"></i>
                <?php echo __('طلبات التسجيل الواردة', 'Demandes d\'inscription reçues'); ?>
            </h2>
            <p class="text-muted small mb-0">
                <?php echo __('مراجعة طلبات الانضمام الجديدة للمحظرة واتخاذ إجراء القبول أو الرفض.', 'Valider ou refuser les nouvelles demandes d\'inscription.'); ?>
            </p>
        </div>
        <a href="index.php" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-bold" style="border-radius: 8px;">
            <i class="fa-solid fa-house me-1"></i> <?php echo __('الرئيسية', 'Accueil'); ?>
        </a>
    </div>

    <!-- عرض رسائل النجاح أو الخطأ -->
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger border-0 small rounded-3 mb-3"><?php echo $error; ?></div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success border-0 small rounded-3 mb-3 text-center">
            <i class="fa-solid fa-circle-check me-1"></i> <?php echo $success; ?>
        </div>
    <?php endif; ?>

    <div class="card admin-card p-4">
        <?php if (empty($pending_students)): ?>
            <!-- في حال عدم وجود طلبات -->
            <div class="text-center py-5">
                <div class="text-muted display-1 mb-3"><i class="fa-solid fa-folder-open opacity-30"></i></div>
                <h5 class="fw-bold text-secondary"><?php echo __('لا توجد طلبات تسجيل معلقة حالياً', 'Aucune demande en attente pour le moment'); ?></h5>
                <p class="text-muted small"><?php echo __('عندما يقوم أولياء الأمور بتسجيل أبنائهم ستظهر طلباتهم هنا فوراً.', 'Les nouvelles inscriptions s\'afficheront ici.'); ?></p>
            </div>
        <?php else: ?>
            
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="p-3 border-0 small fw-bold text-uppercase"><?php echo __('اسم الطالب', 'Nom de l\'élève'); ?></th>
                            <th class="p-3 border-0 small fw-bold text-uppercase"><?php echo __('المستوى التراثي', 'Niveau'); ?></th>
                            <th class="p-3 border-0 small fw-bold text-uppercase"><?php echo __('الفرع', 'Branche'); ?></th>
                            <th class="p-3 border-0 small fw-bold text-uppercase"><?php echo __('ولي الأمر', 'Parent'); ?></th>
                            <th class="p-3 border-0 small fw-bold text-uppercase text-center"><?php echo __('الإجراءات', 'Actions'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_students as $student): ?>
                            <tr>
                                <td class="p-3 border-bottom">
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($student['name_ar']); ?></div>
                                    <div class="text-muted small font-monospace"><?php echo htmlspecialchars($student['name_fr']); ?></div>
                                </td>
                                <td class="p-3 border-bottom">
                                    <span class="badge badge-level px-2 py-1.5 rounded">
                                        <?php 
                                            // تحويل الرموز النصية إلى مسميات واضحة ومترجمة للمدير
                                            if($student['level'] == 'alphabet') echo __('مستوى التهجي', 'Alphabet');
                                            elseif(strpos($student['level'], 'dix_') !== false) {
                                                $num = str_replace('dix_', '', $student['level']);
                                                echo __('العشر ', 'Dixième ') . $num;
                                            }
                                            elseif($student['level'] == 'silka') echo __('السلكة', 'Silka');
                                            elseif($student['level'] == 'rasm') echo __('الرسم النبوي', 'Rasm');
                                            elseif($student['level'] == 'fiqh_lang') echo __('الفقه واللغة', 'Fiqh & Langue');
                                        ?>
                                    </span>
                                </td>
                                <td class="p-3 border-bottom small fw-semibold text-secondary">
                                    <?php echo __($student['branch_ar'], $student['branch_fr']); ?>
                                </td>
                                <td class="p-3 border-bottom small text-dark">
                                    <i class="fa-solid fa-user-tie text-muted me-1"></i>
                                    <?php echo htmlspecialchars($student['parent_name']); ?>
                                </td>
                                <td class="p-3 border-bottom text-center">
                                    <div class="d-flex justify-content-center gap-2">
                                        
                                        <!-- نموذج القبول -->
                                        <form action="admin_requests.php" method="POST" onsubmit="return confirm('<?php echo __('هل أنت متأكد من قبول هذا الطالب في المحظرة؟', 'Êtes-vous sûr d\'accepter cet élève ?'); ?>');">
                                            <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
                                            <input type="hidden" name="action" value="approve">
                                            <button type="submit" class="btn btn-sm btn-success px-2.5 py-1.5 rounded-3 fw-bold small">
                                                <i class="fa-solid fa-check me-1"></i> <?php echo __('قبول', 'Accepter'); ?>
                                            </button>
                                        </form>

                                        <!-- نموذج الرفض -->
                                        <form action="admin_requests.php" method="POST" onsubmit="return confirm('<?php echo __('هل أنت متأكد من رفض هذا الطلب؟', 'Êtes-vous sûr de refuser cette demande ?'); ?>');">
                                            <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
                                            <input type="hidden" name="action" value="reject">
                                            <button type="submit" class="btn btn-sm btn-outline-danger px-2.5 py-1.5 rounded-3 fw-bold small">
                                                <i class="fa-solid fa-xmark me-1"></i> <?php echo __('رفض', 'Refuser'); ?>
                                            </button>
                                        </form>

                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>
    </div>

</div>

<?php
// 4. تضمين ملف الخاتمة المشترك
require_once 'footer.php';
?>