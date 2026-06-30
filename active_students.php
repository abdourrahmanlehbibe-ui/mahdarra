<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'config.php';

if (!function_exists('__')) {
    function __($ar, $fr) {
        return ($_SESSION['lang'] ?? 'ar') == 'ar' ? $ar : $fr;
    }
}

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['super_admin', 'branch_admin'])) {
    echo '<script>window.location.href = "login.php";</script>';
    exit;
}

include_once 'header.php';

$user_branch_id = $_SESSION['branch_id'] ?? 0;
$user_role = $_SESSION['role'] ?? 'branch_admin';

$selected_month = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']) 
                  ? $_GET['month'] 
                  : date('Y-m');
list($selected_year, $selected_month_num) = explode('-', $selected_month);

// ============================================================
// جلب أول وكيل موجود في النظام (افتراضي)
// ============================================================
$default_parent_id = 1;
$res = $conn->query("SELECT id FROM users WHERE role = 'parent' ORDER BY id LIMIT 1");
if ($res && $res->num_rows > 0) {
    $row = $res->fetch_assoc();
    $default_parent_id = $row['id'];
}

// ============================================================
// معالجة حذف الطالب
// ============================================================
if (isset($_POST['action']) && $_POST['action'] == 'delete_student') {
    $student_id = intval($_POST['student_id']);
    if ($user_role == 'super_admin') {
        $delete_query = "UPDATE students SET status = 'inactive' WHERE id = ?";
        $stmt = $conn->prepare($delete_query);
        $stmt->bind_param("i", $student_id);
    } else {
        $delete_query = "UPDATE students SET status = 'inactive' WHERE id = ? AND branch_id = ?";
        $stmt = $conn->prepare($delete_query);
        $stmt->bind_param("ii", $student_id, $user_branch_id);
    }
    if ($stmt->execute()) {
        echo "<script>alert('".__('تم حذف الطالب بنجاح', 'Élève supprimé avec succès')."'); window.location.href='active_students.php?month=$selected_month';</script>";
    }
    exit;
}

// ============================================================
// معالجة تعديل الطالب (مع التحقق من تكرار البريد الإلكتروني)
// ============================================================
if (isset($_POST['action']) && $_POST['action'] == 'edit_student') {
    $student_id = intval($_POST['student_id']);
    
    // ===== معالجة parent_id =====
    $parent_id_raw = isset($_POST['parent_id']) ? $_POST['parent_id'] : '';
    if ($parent_id_raw === '' || $parent_id_raw === null || $parent_id_raw === '0') {
        $parent_id = $default_parent_id;
    } else {
        $parent_id = intval($parent_id_raw);
        if ($parent_id <= 0) {
            $parent_id = $default_parent_id;
        } else {
            $check = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'parent'");
            $check->bind_param("i", $parent_id);
            $check->execute();
            $check->store_result();
            if ($check->num_rows == 0) {
                $parent_id = $default_parent_id;
            }
            $check->close();
        }
    }
    
    $branch_id = intval($_POST['branch_id'] ?? 0);
    $name_ar = htmlspecialchars($_POST['name_ar']);
    $name_fr = htmlspecialchars($_POST['name_fr']);
    $birth_date = $_POST['birth_date'];
    $level = htmlspecialchars($_POST['level']);
    $fee_amount = floatval($_POST['fee_amount']);
    $status = $_POST['student_status'] ?? 'active';
    
    $p_name = htmlspecialchars($_POST['parent_name']);
    $p_phone = htmlspecialchars($_POST['parent_phone']);
    $p_email = htmlspecialchars(trim($_POST['parent_email'] ?? ''));
    
    if ($user_role == 'branch_admin') {
        $branch_id = $user_branch_id;
    }
    
    // 1. تحديث بيانات الطالب
    if ($user_role == 'super_admin') {
        $update_student = "UPDATE students SET parent_id = ?, branch_id = ?, name_ar = ?, name_fr = ?, birth_date = ?, level = ?, fee_amount = ?, status = ? WHERE id = ?";
        $stmt1 = $conn->prepare($update_student);
        $stmt1->bind_param("iissssdsi", $parent_id, $branch_id, $name_ar, $name_fr, $birth_date, $level, $fee_amount, $status, $student_id);
    } else {
        $update_student = "UPDATE students SET parent_id = ?, name_ar = ?, name_fr = ?, birth_date = ?, level = ?, fee_amount = ?, status = ? WHERE id = ? AND branch_id = ?";
        $stmt1 = $conn->prepare($update_student);
        $stmt1->bind_param("issssdsii", $parent_id, $name_ar, $name_fr, $birth_date, $level, $fee_amount, $status, $student_id, $user_branch_id);
    }
    $stmt1->execute();
    $stmt1->close();
    
    // 2. تحديث بيانات الوكيل مع التحقق الصارم من البريد الإلكتروني
    if ($parent_id !== null && $parent_id > 0) {
        // جلب البريد الإلكتروني الحالي للوكيل
        $current_email = '';
        $stmt = $conn->prepare("SELECT email FROM users WHERE id = ?");
        $stmt->bind_param("i", $parent_id);
        $stmt->execute();
        $stmt->bind_result($current_email);
        $stmt->fetch();
        $stmt->close();
        
        // التحقق من البريد الإلكتروني الجديد
        $email_to_update = $p_email;
        $email_error = false;
        
        if (!empty($email_to_update)) {
            // إذا كان البريد الإلكتروني الجديد مختلف عن الحالي، نتحقق من عدم استخدامه من قبل وكيل آخر
            if ($email_to_update != $current_email) {
                $email_check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $email_check->bind_param("si", $email_to_update, $parent_id);
                $email_check->execute();
                $email_check->store_result();
                if ($email_check->num_rows > 0) {
                    $email_error = true;
                    $error_message = "البريد الإلكتروني \"$email_to_update\" مستخدم من قبل وكيل آخر. يرجى استخدام بريد إلكتروني مختلف.";
                }
                $email_check->close();
            }
        }
        
        if ($email_error) {
            echo "<script>alert('$error_message'); window.location.href='active_students.php?month=$selected_month';</script>";
            exit;
        }
        
        // بناء استعلام التحديث
        $update_parent = "UPDATE users SET full_name = ?, phone = ?";
        $params = [$p_name, $p_phone];
        $types = "ss";
        
        if (!empty($email_to_update) && $email_to_update != $current_email) {
            $update_parent .= ", email = ?";
            $params[] = $email_to_update;
            $types .= "s";
        }
        
        $update_parent .= " WHERE id = ?";
        $params[] = $parent_id;
        $types .= "i";
        
        $stmt2 = $conn->prepare($update_parent);
        $stmt2->bind_param($types, ...$params);
        $stmt2->execute();
        $stmt2->close();
    }
    
    echo "<script>alert('".__('تم تحديث البيانات بنجاح', 'Données mises à jour')."'); window.location.href='active_students.php?month=$selected_month';</script>";
    exit;
}

// ============================================================
// جلب قائمة الفروع (للسوبر أدمن)
// ============================================================
$branches = [];
if ($user_role == 'super_admin') {
    $res = $conn->query("SELECT id, name_ar FROM branches ORDER BY name_ar");
    while ($row = $res->fetch_assoc()) {
        $branches[] = $row;
    }
}

// ============================================================
// جلب قائمة أولياء الأمور
// ============================================================
$parents = [];
$res = $conn->query("SELECT id, full_name, email, phone FROM users WHERE role = 'parent' ORDER BY full_name");
while ($row = $res->fetch_assoc()) {
    $parents[] = $row;
}

// ============================================================
// بناء الاستعلام
// ============================================================
if ($user_role == 'super_admin' || $user_branch_id == 0) {
    $query = "SELECT s.id, s.parent_id, s.branch_id, s.name_ar, s.name_fr, s.birth_date, s.level, s.fee_amount, s.status, s.created_at,
                     p.full_name AS parent_name, p.phone AS parent_phone, p.email AS parent_email,
                     b.name_ar AS branch_name,
                     COALESCE(pay.status, 'unpaid') AS payment_status
              FROM students s
              LEFT JOIN users p ON s.parent_id = p.id
              LEFT JOIN branches b ON s.branch_id = b.id
              LEFT JOIN (
                  SELECT student_id, status
                  FROM payments
                  WHERE (student_id, payment_date) IN (
                      SELECT student_id, MAX(payment_date)
                      FROM payments
                      GROUP BY student_id
                  )
              ) pay ON s.id = pay.student_id
              WHERE MONTH(s.created_at) = ? AND YEAR(s.created_at) = ?
              ORDER BY s.id DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $selected_month_num, $selected_year);
} else {
    $query = "SELECT s.id, s.parent_id, s.branch_id, s.name_ar, s.name_fr, s.birth_date, s.level, s.fee_amount, s.status, s.created_at,
                     p.full_name AS parent_name, p.phone AS parent_phone, p.email AS parent_email,
                     b.name_ar AS branch_name,
                     COALESCE(pay.status, 'unpaid') AS payment_status
              FROM students s
              LEFT JOIN users p ON s.parent_id = p.id
              LEFT JOIN branches b ON s.branch_id = b.id
              LEFT JOIN (
                  SELECT student_id, status
                  FROM payments
                  WHERE (student_id, payment_date) IN (
                      SELECT student_id, MAX(payment_date)
                      FROM payments
                      GROUP BY student_id
                  )
              ) pay ON s.id = pay.student_id
              WHERE s.branch_id = ? AND MONTH(s.created_at) = ? AND YEAR(s.created_at) = ?
              ORDER BY s.id DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iii", $user_branch_id, $selected_month_num, $selected_year);
}

$stmt->execute();
$result = $stmt->get_result();
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">

<style>
    .table-card { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 4px 12px rgba(0,0,0,0.03); padding: 1.5rem; }
    .page-header-title { color: #144232; font-weight: 700; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 10px; }
    .main-table thead { background-color: #144232 !important; color: #fff !important; }
    .main-table thead th { font-weight: 600; padding: 8px 10px; border: none; white-space: nowrap; font-size: 0.75rem; }
    .badge-level { padding: 0.25rem 0.6rem; border-radius: 6px; font-size: 0.7rem; font-weight: 600; background-color: #e0f2fe; color: #0369a1; }
    .badge-paid { background-color: #d1fae5; color: #065f46; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .badge-unpaid { background-color: #fee2e2; color: #991b1b; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .badge-active { background-color: #d1fae5; color: #065f46; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .badge-inactive { background-color: #fee2e2; color: #991b1b; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .badge-pending { background-color: #fef3c7; color: #d97706; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .filter-bar { background: #f8f9fa; padding: 0.75rem 1rem; border-radius: 12px; margin-bottom: 1.5rem; }
    .month-selector { max-width: 180px; }
    .fee-amount { font-weight: 700; color: #059669; }
    .parent-email { color: #6c757d; font-size: 0.7rem; }
    .table td { vertical-align: middle; font-size: 0.85rem; padding: 6px 8px; }
    .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.7rem; }
    .modal-lg { max-width: 800px; }
</style>
        <a href="index.php" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-bold" style="border-radius: 8px;">
            <i class="fa-solid fa-house me-1"></i> <?php echo __('الرئيسية', 'Accueil'); ?>
        </a>

<div class="container-fluid px-4">
    <h3 class="page-header-title">
        <i class="fa-solid fa-user-graduate" style="color: #10b981;"></i>
        <span><?php echo __('إدارة الطلاب (جميع البيانات)', 'Gestion des étudiants (toutes les données)'); ?></span>
    </h3>

    <div class="filter-bar d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="badge bg-light text-dark border me-2"><i class="fa-regular fa-calendar me-1"></i> <?= $selected_month ?></span>
            <span class="badge bg-light text-dark border"><i class="fa-solid fa-users me-1"></i> <?= $result->num_rows ?></span>
        </div>
        <form action="active_students.php" method="GET" class="d-flex gap-2 align-items-center">
            <label class="form-label fw-bold mb-0 small"><?php echo __('الشهر:', 'Mois:'); ?></label>
            <input type="month" name="month" class="form-control form-control-sm month-selector" value="<?= $selected_month ?>" onchange="this.form.submit()">
        </form>
    </div>

    <div class="table-card">
        <div class="table-responsive">
            <table id="studentsTable" class="table table-striped table-hover main-table dt-responsive nowrap" style="width:100%">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>parent_id</th>
                        <th>branch_id</th>
                        <th><?php echo __('الاسم (عربي)', 'Nom AR'); ?></th>
                        <th><?php echo __('الاسم (فرنسي)', 'Nom FR'); ?></th>
                        <th><?php echo __('الميلاد', 'Naissance'); ?></th>
                        <th><?php echo __('المستوى', 'Niveau'); ?></th>
                        <th><?php echo __('المبلغ', 'Frais'); ?></th>
                        <th><?php echo __('حالة الطالب', 'Statut'); ?></th>
                        <th><?php echo __('الوكيل', 'Tuteur'); ?></th>
                        <th><?php echo __('هاتف الوكيل', 'Tél.'); ?></th>
                        <th><?php echo __('بريد الوكيل', 'Email'); ?></th>
                        <th><?php echo __('الحالة المالية', 'Financier'); ?></th>
                        <th><?php echo __('تاريخ التسجيل', 'Inscription'); ?></th>
                        <th class="text-center"><?php echo __('إجراء', 'Action'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()): ?>
                    <?php
                        $payment_status = $row['payment_status'] ?? 'unpaid';
                        $status_label = ($payment_status == 'paid') 
                                        ? '<span class="badge-paid">✅ مدفوع</span>'
                                        : '<span class="badge-unpaid">❌ غير مدفوع</span>';
                        
                        $student_status = $row['status'] ?? 'pending';
                        if ($student_status == 'active') {
                            $status_badge = '<span class="badge-active">✅ نشط</span>';
                        } elseif ($student_status == 'pending') {
                            $status_badge = '<span class="badge-pending">⏳ قيد الانتظار</span>';
                        } else {
                            $status_badge = '<span class="badge-inactive">⛔ غير نشط</span>';
                        }
                    ?>
                    <tr>
                        <td><?= $row['id'] ?></td>
                        <td><?= $row['parent_id'] ?></td>
                        <td><?= $row['branch_id'] ?></td>
                        <td class="fw-bold text-dark"><?= htmlspecialchars($row['name_ar']) ?></td>
                        <td class="text-secondary"><?= htmlspecialchars($row['name_fr']) ?></td>
                        <td><?= $row['birth_date'] ?></td>
                        <td><span class="badge-level"><?= htmlspecialchars($row['level']) ?></span></td>
                        <td class="fee-amount"><?= number_format($row['fee_amount'] ?? 0, 0) ?> MRU</td>
                        <td><?= $status_badge ?></td>
                        <td><?= htmlspecialchars($row['parent_name'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($row['parent_phone'] ?? '-') ?></td>
                        <td class="parent-email"><?= htmlspecialchars($row['parent_email'] ?? '-') ?></td>
                        <td><?= $status_label ?></td>
                        <td><?= date('Y-m-d', strtotime($row['created_at'])) ?></td>
                        <td class="text-center">
                            <div class="btn-group gap-1">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded edit-btn" 
                                        data-id="<?= $row['id'] ?>"
                                        data-parent-id="<?= $row['parent_id'] ?>"
                                        data-branch-id="<?= $row['branch_id'] ?>"
                                        data-namear="<?= htmlspecialchars($row['name_ar']) ?>"
                                        data-namefr="<?= htmlspecialchars($row['name_fr']) ?>"
                                        data-birth="<?= $row['birth_date'] ?>"
                                        data-level="<?= htmlspecialchars($row['level']) ?>"
                                        data-fee="<?= $row['fee_amount'] ?? 0 ?>"
                                        data-student-status="<?= $row['status'] ?? 'pending' ?>"
                                        data-pname="<?= htmlspecialchars($row['parent_name']) ?>"
                                        data-pphone="<?= htmlspecialchars($row['parent_phone']) ?>"
                                        data-pemail="<?= htmlspecialchars($row['parent_email']) ?>">
                                    <i class="fa-regular fa-pen-to-square"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger rounded delete-btn" 
                                        data-id="<?= $row['id'] ?>"
                                        data-name="<?= htmlspecialchars($row['name_ar']) ?>">
                                    <i class="fa-regular fa-trash-can"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- مودال التعديل -->
<!-- ============================================================ -->
<div class="modal fade" id="editStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="" method="POST" class="modal-content" id="editForm">
            <input type="hidden" name="action" value="edit_student">
            <input type="hidden" name="student_id" id="edit_student_id">
            
            <div class="modal-header" style="background: linear-gradient(135deg, #144232, #1a6b52); color: #fff;">
                <h5 class="modal-title fw-bold">
                    <i class="fa-regular fa-pen-to-square me-2" style="color: #10b981;"></i> 
                    <?php echo __('تعديل جميع بيانات الطالب والوكيل', 'Modifier toutes les données'); ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <h6 class="fw-bold text-success border-bottom pb-2"><i class="fa-solid fa-user-graduate me-2"></i> <?php echo __('بيانات الطالب', 'Informations de l\'élève'); ?></h6>
                    </div>
                    
                    <?php if ($user_role == 'super_admin'): ?>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small"><?php echo __('الفرع', 'Branche'); ?></label>
                        <select name="branch_id" id="edit_branch_id" class="form-select form-select-sm">
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['name_ar']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php else: ?>
                        <input type="hidden" name="branch_id" id="edit_branch_id" value="<?= $user_branch_id ?>">
                    <?php endif; ?>
                    
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small"><?php echo __('رقم الوكيل (parent_id)', 'ID Tuteur'); ?></label>
                        <select name="parent_id" id="edit_parent_id" class="form-select form-select-sm">
                            <?php foreach ($parents as $p): ?>
                                <option value="<?= $p['id'] ?>">
                                    <?= htmlspecialchars($p['full_name']) ?> (<?= htmlspecialchars($p['email']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted"><?php echo __('يجب اختيار وكيل', 'Vous devez choisir un tuteur'); ?></small>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small"><?php echo __('الاسم بالعربية', 'Nom AR'); ?> <span class="text-danger">*</span></label>
                        <input type="text" name="name_ar" id="edit_name_ar" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small"><?php echo __('الاسم بالفرنسية', 'Nom FR'); ?> <span class="text-danger">*</span></label>
                        <input type="text" name="name_fr" id="edit_name_fr" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small"><?php echo __('تاريخ الميلاد', 'Date naissance'); ?> <span class="text-danger">*</span></label>
                        <input type="date" name="birth_date" id="edit_birth_date" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small"><?php echo __('المستوى', 'Niveau'); ?> <span class="text-danger">*</span></label>
                        <select name="level" id="edit_level" class="form-select form-select-sm" required>
                            <option value="alphabet"><?php echo __('مستوى التهجي', 'Alphabet'); ?></option>
                            <option value="dix_1"><?php echo __('العشر الأول', '1er Dixième'); ?></option>
                            <option value="dix_2"><?php echo __('العشر الثاني', '2ème Dixième'); ?></option>
                            <option value="dix_3"><?php echo __('العشر الثالث', '3ème Dixième'); ?></option>
                            <option value="dix_4"><?php echo __('العشر الرابع', '4ème Dixième'); ?></option>
                            <option value="dix_5"><?php echo __('العشر الخامس', '5ème Dixième'); ?></option>
                            <option value="dix_6"><?php echo __('العشر السادس', '6ème Dixième'); ?></option>
                            <option value="silka"><?php echo __('السلكة', 'Silka'); ?></option>
                            <option value="rasm"><?php echo __('الرسم', 'Rasm'); ?></option>
                            <option value="fiqh_lang"><?php echo __('الفقه واللغة', 'Fiqh & Langue'); ?></option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small text-success"><i class="fa-solid fa-money-bill me-1"></i> <?php echo __('المبلغ الشهري (MRU)', 'Frais mensuels'); ?></label>
                        <input type="number" name="fee_amount" id="edit_fee_amount" class="form-control form-control-sm" step="0.01" min="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small"><?php echo __('حالة الطالب', 'Statut'); ?></label>
                        <select name="student_status" id="edit_student_status" class="form-select form-select-sm">
                            <option value="active"><?php echo __('نشط', 'Actif'); ?></option>
                            <option value="pending"><?php echo __('قيد الانتظار', 'En attente'); ?></option>
                            <option value="inactive"><?php echo __('غير نشط', 'Inactif'); ?></option>
                            <option value="rejected"><?php echo __('مرفوض', 'Rejeté'); ?></option>
                        </select>
                    </div>
                    
                    <div class="col-12 mt-3">
                        <h6 class="fw-bold text-success border-bottom pb-2"><i class="fa-solid fa-user-tie me-2"></i> <?php echo __('بيانات الوكيل (ولي الأمر)', 'Informations du Tuteur'); ?></h6>
                    </div>
                    
                    <div class="col-12">
                        <label class="form-label fw-semibold small text-success"><i class="fa-solid fa-user-shield"></i> <?php echo __('اسم ولي الأمر', 'Nom du tuteur'); ?> <span class="text-danger">*</span></label>
                        <input type="text" name="parent_name" id="edit_parent_name" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small"><?php echo __('رقم هاتف الوكيل', 'Téléphone'); ?></label>
                        <input type="text" name="parent_phone" id="edit_parent_phone" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small"><?php echo __('البريد الإلكتروني', 'Email'); ?></label>
                        <input type="email" name="parent_email" id="edit_parent_email" class="form-control form-control-sm" placeholder="exemple@email.com">
                    </div>
                </div>
            </div>
            
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><?php echo __('إلغاء', 'Annuler'); ?></button>
                <button type="submit" class="btn btn-success btn-sm px-4" style="background-color: #144232; border-color: #144232;">
                    <i class="fa-solid fa-save me-1"></i> <?php echo __('حفظ التغييرات', 'Enregistrer'); ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================================ -->
<!-- مودال الحذف -->
<!-- ============================================================ -->
<div class="modal fade" id="deleteStudentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form action="" method="POST" class="modal-content">
            <input type="hidden" name="action" value="delete_student">
            <input type="hidden" name="student_id" id="delete_student_id">
            <div class="modal-body text-center py-4">
                <i class="fa-solid fa-triangle-exclamation text-danger mb-3" style="font-size: 2.5rem;"></i>
                <h5 class="fw-bold mb-2"><?php echo __('هل أنت متأكد؟', 'Êtes-vous sûr ?'); ?></h5>
                <p class="text-muted small mb-4"><?php echo __('سيتم نقل الطالب <span id="del_name" class="fw-bold text-dark"></span> إلى الأرشيف غير النشط.', 'L\'élève sera archivé.'); ?></p>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="btn btn-light border px-3" data-bs-dismiss="modal"><?php echo __('تراجع', 'Annuler'); ?></button>
                    <button type="submit" class="btn btn-danger px-3"><?php echo __('نعم، تأكيد الحذف', 'Oui, Supprimer'); ?></button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ============================================================ -->
<!-- السكربتات -->
<!-- ============================================================ -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    var isRtl = $('html').attr('dir') === 'rtl';
    
    $('#studentsTable').DataTable({
        responsive: true,
        pageLength: 10,
        order: [[0, "desc"]],
        language: isRtl ? {
            search: "🔍 بحث سريع:",
            lengthMenu: "عرض _MENU_ طلاب في الصفحة",
            info: "عرض من _START_ إلى _END_ من أصل _TOTAL_ طالب",
            infoEmpty: "لا يوجد طلاب لعرضهم",
            zeroRecords: "لم يتم العثور على أي نتائج مطابقة",
            paginate: { first: "الأول", previous: "السابق", next: "التالي", last: "الأخير" }
        } : {
            search: "🔍 Recherche:",
            lengthMenu: "Afficher _MENU_ élèves",
            info: "Affichage de _START_ à _END_ sur _TOTAL_ élèves",
            infoEmpty: "Aucun élève à afficher",
            zeroRecords: "Aucun résultat trouvé",
            paginate: { first: "Premier", previous: "Précédent", next: "Suivant", last: "Dernier" }
        }
    });

    // ===== زر التعديل =====
    $(document).on('click', '.edit-btn', function() {
        var btn = $(this);
        $('#edit_student_id').val(btn.data('id'));
        $('#edit_parent_id').val(btn.data('parent-id'));
        $('#edit_branch_id').val(btn.data('branch-id'));
        $('#edit_name_ar').val(btn.data('namear'));
        $('#edit_name_fr').val(btn.data('namefr'));
        $('#edit_birth_date').val(btn.data('birth'));
        $('#edit_level').val(btn.data('level'));
        $('#edit_fee_amount').val(btn.data('fee'));
        $('#edit_student_status').val(btn.data('student-status') || 'active');
        $('#edit_parent_name').val(btn.data('pname') || '');
        $('#edit_parent_phone').val(btn.data('pphone') || '');
        $('#edit_parent_email').val(btn.data('pemail') || '');
        $('#editStudentModal').modal('show');
    });

    // ===== زر الحذف =====
    $(document).on('click', '.delete-btn', function() {
        $('#delete_student_id').val($(this).data('id'));
        $('#del_name').text($(this).data('name'));
        $('#deleteStudentModal').modal('show');
    });
});
</script>
</body>
</html>