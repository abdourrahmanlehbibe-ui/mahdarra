<?php
// ===== تفعيل عرض الأخطاء =====
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'config.php';

// ===== دالة الترجمة =====
if (!function_exists('__')) {
    function __($ar, $fr) {
        return ($_SESSION['lang'] ?? 'ar') == 'ar' ? $ar : $fr;
    }
}

// ===== التحقق من الصلاحية =====
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['super_admin', 'branch_admin'])) {
    echo '<script>window.location.href = "index.php";</script>';
    exit;
}

include_once 'header.php';

$user_branch_id = $_SESSION['branch_id'] ?? 0;
$user_role = $_SESSION['role'] ?? 'branch_admin';

$selected_month = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']) 
                  ? $_GET['month'] 
                  : date('Y-m');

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
// 1. معالجة إضافة شيخ جديد (مع التحقق من nni)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_teacher'])) {
    $branch_id = intval($_POST['branch_id'] ?? 0);
    $name_ar = htmlspecialchars(trim($_POST['name_ar']));
    $name_fr = htmlspecialchars(trim($_POST['name_fr']));
    $nni = trim($_POST['nni'] ?? '');
    $phone = htmlspecialchars(trim($_POST['phone'] ?? ''));
    $email = htmlspecialchars(trim($_POST['email'] ?? ''));
    $birth_place = htmlspecialchars(trim($_POST['birth_place'] ?? ''));
    $birth_date = $_POST['birth_date'] ?? null;
    $certificates = htmlspecialchars(trim($_POST['certificates'] ?? ''));
    $salary = floatval($_POST['salary'] ?? 0);
    $status = $_POST['status'] ?? 'active';

    if ($user_role == 'branch_admin') {
        $branch_id = $user_branch_id;
    }

    $errors = [];
    if (empty($name_ar)) $errors[] = "الاسم بالعربية مطلوب.";
    if (empty($name_fr)) $errors[] = "الاسم بالفرنسية مطلوب.";
    if ($salary < 0) $errors[] = "الراتب يجب أن يكون موجباً.";

    // التحقق من nni المكرر (إذا كان غير فارغ)
    if (!empty($nni)) {
        $check = $conn->prepare("SELECT id FROM teachers WHERE nni = ?");
        $check->bind_param("s", $nni);
        $check->execute();
        $check->store_result();
        if ($check->num_rows > 0) {
            $errors[] = "رقم NNI '$nni' موجود بالفعل لدى شيخ آخر. يرجى استخدام رقم مختلف.";
        }
        $check->close();
    }

    if (empty($errors)) {
        if (empty($nni)) {
            $nni = null;
        }
        $stmt = $conn->prepare("INSERT INTO teachers (branch_id, name_ar, name_fr, nni, phone, email, birth_place, birth_date, certificates, salary, status) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issssssssds", $branch_id, $name_ar, $name_fr, $nni, $phone, $email, $birth_place, $birth_date, $certificates, $salary, $status);
        if ($stmt->execute()) {
            $success = "تم إضافة الشيخ بنجاح.";
            echo '<script>window.location.href = "' . $_SERVER['PHP_SELF'] . '?month=' . $selected_month . '";</script>';
            exit;
        } else {
            $error = "خطأ في الإضافة: " . $conn->error;
        }
        $stmt->close();
    } else {
        $error = implode("<br>", $errors);
    }
}

// ============================================================
// 2. معالجة تعديل بيانات الشيخ (مع التحقق من nni)
// ============================================================
if (isset($_POST['action']) && $_POST['action'] == 'edit_teacher') {
    $teacher_id = intval($_POST['teacher_id']);
    $branch_id = intval($_POST['branch_id'] ?? 0);
    $name_ar = htmlspecialchars(trim($_POST['name_ar']));
    $name_fr = htmlspecialchars(trim($_POST['name_fr']));
    $nni = trim($_POST['nni'] ?? '');
    $phone = htmlspecialchars(trim($_POST['phone'] ?? ''));
    $email = htmlspecialchars(trim($_POST['email'] ?? ''));
    $birth_place = htmlspecialchars(trim($_POST['birth_place'] ?? ''));
    $birth_date = $_POST['birth_date'] ?? null;
    $certificates = htmlspecialchars(trim($_POST['certificates'] ?? ''));
    $salary = floatval($_POST['salary'] ?? 0);
    $status = $_POST['status'] ?? 'active';

    if ($user_role == 'branch_admin') {
        $branch_id = $user_branch_id;
    }

    $errors = [];
    if (empty($name_ar)) $errors[] = "الاسم بالعربية مطلوب.";
    if (empty($name_fr)) $errors[] = "الاسم بالفرنسية مطلوب.";
    if ($salary < 0) $errors[] = "الراتب يجب أن يكون موجباً.";

    // التحقق من nni المكرر (إذا كان غير فارغ)
    if (!empty($nni)) {
        $check = $conn->prepare("SELECT id FROM teachers WHERE nni = ? AND id != ?");
        $check->bind_param("si", $nni, $teacher_id);
        $check->execute();
        $check->store_result();
        if ($check->num_rows > 0) {
            $errors[] = "رقم NNI '$nni' موجود بالفعل لدى شيخ آخر. يرجى استخدام رقم مختلف.";
        }
        $check->close();
    }

    if (empty($errors)) {
        if (empty($nni)) {
            $nni = null;
        }
        $stmt = $conn->prepare("UPDATE teachers SET branch_id = ?, name_ar = ?, name_fr = ?, nni = ?, phone = ?, email = ?, birth_place = ?, birth_date = ?, certificates = ?, salary = ?, status = ? WHERE id = ?");
        $stmt->bind_param("issssssssdsi", $branch_id, $name_ar, $name_fr, $nni, $phone, $email, $birth_place, $birth_date, $certificates, $salary, $status, $teacher_id);
        if ($stmt->execute()) {
            $success = "تم تحديث بيانات الشيخ بنجاح.";
            echo '<script>window.location.href = "' . $_SERVER['PHP_SELF'] . '?month=' . $selected_month . '";</script>';
            exit;
        } else {
            $error = "خطأ في التحديث: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error = implode("<br>", $errors);
    }
}

// ============================================================
// 3. معالجة حذف شيخ
// ============================================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $teacher_id = intval($_GET['delete']);
    if ($user_role == 'branch_admin') {
        $stmt = $conn->prepare("DELETE FROM teachers WHERE id = ? AND branch_id = ?");
        $stmt->bind_param("ii", $teacher_id, $user_branch_id);
    } else {
        $stmt = $conn->prepare("DELETE FROM teachers WHERE id = ?");
        $stmt->bind_param("i", $teacher_id);
    }
    if ($stmt->execute()) {
        $success = "تم حذف الشيخ بنجاح.";
        echo '<script>window.location.href = "' . $_SERVER['PHP_SELF'] . '?month=' . $selected_month . '";</script>';
        exit;
    } else {
        $error = "خطأ في الحذف: " . $stmt->error;
    }
    $stmt->close();
}

// ============================================================
// 4. معالجة تغيير حالة راتب الشيخ (مدفوع / غير مدفوع)
// ============================================================
if (isset($_GET['toggle_salary']) && is_numeric($_GET['toggle_salary'])) {
    $teacher_id = intval($_GET['toggle_salary']);
    $salary_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');

    $stmt = $conn->prepare("SELECT id, status FROM teacher_salaries WHERE teacher_id = ? AND salary_month = ?");
    $stmt->bind_param("is", $teacher_id, $salary_month);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $new_status = ($row['status'] == 'paid') ? 'unpaid' : 'paid';
        $payment_date = ($new_status == 'paid') ? date('Y-m-d') : null;
        $update = $conn->prepare("UPDATE teacher_salaries SET status = ?, payment_date = ? WHERE id = ?");
        $update->bind_param("ssi", $new_status, $payment_date, $row['id']);
        if ($update->execute()) {
            $success = "تم تحديث حالة الراتب للشهر $salary_month.";
        } else {
            $error = "خطأ في التحديث: " . $update->error;
        }
        $update->close();
    } else {
        // لا يوجد سجل راتب، نقوم بإنشائه
        $salaryQuery = $conn->prepare("SELECT salary FROM teachers WHERE id = ?");
        $salaryQuery->bind_param("i", $teacher_id);
        $salaryQuery->execute();
        $salaryResult = $salaryQuery->get_result();
        $salaryRow = $salaryResult->fetch_assoc();
        $salaryAmount = $salaryRow['salary'] ?? 0;
        $salaryQuery->close();

        $insert = $conn->prepare("INSERT INTO teacher_salaries (teacher_id, salary_month, amount, status) VALUES (?, ?, ?, 'unpaid')");
        $insert->bind_param("isd", $teacher_id, $salary_month, $salaryAmount);
        if ($insert->execute()) {
            $success = "تم إنشاء سجل راتب جديد (غير مدفوع) للشهر $salary_month.";
        } else {
            $error = "خطأ في إنشاء سجل الراتب: " . $insert->error;
        }
        $insert->close();
    }
    $stmt->close();
    echo '<script>window.location.href = "' . $_SERVER['PHP_SELF'] . '?month=' . $salary_month . '";</script>';
    exit;
}

// ============================================================
// 5. توليد رواتب الشهر لجميع الشيوخ النشطين
// ============================================================
if (isset($_GET['generate_salaries']) && $_GET['generate_salaries'] == '1') {
    $salary_month = $selected_month;

    if ($user_role == 'branch_admin') {
        $stmt = $conn->prepare("SELECT id, salary FROM teachers WHERE branch_id = ? AND status = 'active'");
        $stmt->bind_param("i", $user_branch_id);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query("SELECT id, salary FROM teachers WHERE status = 'active'");
    }

    $inserted = 0;
    $skipped = 0;

    while ($teacher = $result->fetch_assoc()) {
        $check = $conn->prepare("SELECT id FROM teacher_salaries WHERE teacher_id = ? AND salary_month = ?");
        $check->bind_param("is", $teacher['id'], $salary_month);
        $check->execute();
        $check->store_result();
        
        if ($check->num_rows == 0) {
            $insert = $conn->prepare("INSERT INTO teacher_salaries (teacher_id, salary_month, amount, status) VALUES (?, ?, ?, 'unpaid')");
            $insert->bind_param("isd", $teacher['id'], $salary_month, $teacher['salary']);
            if ($insert->execute()) {
                $inserted++;
            }
            $insert->close();
        } else {
            $skipped++;
        }
        $check->close();
    }

    if ($inserted > 0) {
        $success = "تم توليد $inserted راتب جديد للشهر $salary_month.";
    } else {
        $success = "لا توجد رواتب جديدة للتوليد.";
    }
    echo '<script>window.location.href = "' . $_SERVER['PHP_SELF'] . '?month=' . $salary_month . '";</script>';
    exit;
}

// ============================================================
// 6. جلب بيانات الشيوخ للفرع المحدد مع رواتبهم للشهر المحدد
// ============================================================
$teachers = [];
if ($user_role == 'super_admin') {
    $query = "SELECT t.*, b.name_ar as branch_name,
                     ts.status as salary_status, ts.payment_date as salary_payment_date, ts.amount as salary_amount
              FROM teachers t
              LEFT JOIN branches b ON t.branch_id = b.id
              LEFT JOIN teacher_salaries ts ON t.id = ts.teacher_id AND ts.salary_month = ?
              ORDER BY t.id DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $selected_month);
} else {
    $query = "SELECT t.*, b.name_ar as branch_name,
                     ts.status as salary_status, ts.payment_date as salary_payment_date, ts.amount as salary_amount
              FROM teachers t
              LEFT JOIN branches b ON t.branch_id = b.id
              LEFT JOIN teacher_salaries ts ON t.id = ts.teacher_id AND ts.salary_month = ?
              WHERE t.branch_id = ?
              ORDER BY t.id DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("si", $selected_month, $user_branch_id);
}
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $teachers[] = $row;
}
$stmt->close();

// إحصائيات الشهر
$total = count($teachers);
$paid_count = 0;
$unpaid_count = 0;
foreach ($teachers as $t) {
    if (($t['salary_status'] ?? 'unpaid') == 'paid') {
        $paid_count++;
    } else {
        $unpaid_count++;
    }
}
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    .table-card { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 4px 12px rgba(0,0,0,0.03); padding: 1.5rem; }
    .page-header-title { color: #144232; font-weight: 700; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 10px; }
    .main-table thead { background-color: #144232 !important; color: #fff !important; }
    .main-table thead th { font-weight: 600; padding: 8px 10px; border: none; white-space: nowrap; font-size: 0.75rem; }
    .status-paid { background-color: #d1fae5; color: #059669; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .status-unpaid { background-color: #fee2e2; color: #dc2626; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .badge-active { background-color: #d1fae5; color: #065f46; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .badge-inactive { background-color: #fee2e2; color: #991b1b; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .filter-bar { background: #f8f9fa; padding: 0.75rem 1rem; border-radius: 12px; margin-bottom: 1.5rem; }
    .month-selector { max-width: 180px; }
    .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.7rem; }
    .modal-lg { max-width: 800px; }
    .teacher-detail { font-size: 0.8rem; color: #6c757d; }
    .section-title { font-weight: 700; color: #144232; border-bottom: 2px solid #10b981; padding-bottom: 0.5rem; margin-bottom: 1rem; }
    .form-card { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 1.5rem; }
</style>

<div class="container-fluid px-4">
    <!-- ===== العنوان ===== -->
    <h3 class="page-header-title">
        <i class="fa-solid fa-chalkboard-user" style="color: #10b981;"></i>
        <span><?php echo __('إدارة الشيوخ', 'Gestion des enseignants'); ?></span>
    </h3>
          <a href="index.php" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-bold" style="border-radius: 8px;">
            <i class="fa-solid fa-house me-1"></i> <?php echo __('الرئيسية', 'Accueil'); ?>
        </a>
  

    <!-- ===== شريط الفلترة ===== -->
    <div class="filter-bar d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="badge bg-light text-dark border me-2"><i class="fa-regular fa-calendar me-1"></i> <?= $selected_month ?></span>
            <span class="badge bg-light text-dark border me-2"><i class="fa-solid fa-users me-1"></i> <?= $total ?></span>
            <span class="badge bg-success text-white me-2">✅ مدفوع: <?= $paid_count ?></span>
            <span class="badge bg-danger text-white">❌ غير مدفوع: <?= $unpaid_count ?></span>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <form action="manage_teachers.php" method="GET" class="d-flex gap-2 align-items-center">
                <label class="form-label fw-bold mb-0 small"><?php echo __('الشهر:', 'Mois:'); ?></label>
                <input type="month" name="month" class="form-control form-control-sm month-selector" value="<?= $selected_month ?>" onchange="this.form.submit()">
            </form>
            <a href="manage_teachers.php?generate_salaries=1&month=<?= $selected_month ?>" class="btn btn-sm btn-success fw-bold" onclick="return confirm('سيتم إنشاء رواتب لجميع الشيوخ النشطين للشهر <?= $selected_month ?>. هل تريد المتابعة؟')">
                <i class="fa-solid fa-gears me-1"></i> توليد الرواتب
            </a>
        </div>
    </div>

    <!-- ===== جهة اليسار: نموذج إضافة شيخ جديد ===== -->
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="form-card">
                <h5 class="section-title"><i class="fa-solid fa-user-plus text-success me-2"></i> <?php echo __('إضافة شيخ جديد', 'Ajouter un enseignant'); ?></h5>
                <form method="POST">
                    <?php if ($user_role == 'super_admin'): ?>
                    <div class="mb-2">
                        <label class="form-label small fw-bold"><?php echo __('الفرع', 'Branche'); ?> <span class="text-danger">*</span></label>
                        <select name="branch_id" class="form-select form-select-sm" required>
                            <option value="">اختر...</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['name_ar']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php else: ?>
                        <input type="hidden" name="branch_id" value="<?= $user_branch_id ?>">
                    <?php endif; ?>
                    <div class="mb-2">
                        <label class="form-label small fw-bold"><?php echo __('الاسم بالعربية', 'Nom AR'); ?> <span class="text-danger">*</span></label>
                        <input type="text" name="name_ar" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold"><?php echo __('الاسم بالفرنسية', 'Nom FR'); ?> <span class="text-danger">*</span></label>
                        <input type="text" name="name_fr" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold">NNI</label>
                            <input type="text" name="nni" class="form-control form-control-sm" placeholder="اختياري">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold"><?php echo __('الهاتف', 'Téléphone'); ?></label>
                            <input type="text" name="phone" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold"><?php echo __('البريد الإلكتروني', 'Email'); ?></label>
                        <input type="email" name="email" class="form-control form-control-sm">
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold"><?php echo __('محل الميلاد', 'Lieu naissance'); ?></label>
                            <input type="text" name="birth_place" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold"><?php echo __('تاريخ الميلاد', 'Date naissance'); ?></label>
                            <input type="date" name="birth_date" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold"><?php echo __('الشهادات', 'Certificats'); ?></label>
                        <input type="text" name="certificates" class="form-control form-control-sm" placeholder="مثال: إجازة في القرآن">
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold"><?php echo __('الراتب (MRU)', 'Salaire'); ?></label>
                            <input type="number" name="salary" class="form-control form-control-sm" min="0" step="0.01" value="0">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold"><?php echo __('الحالة', 'Statut'); ?></label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="active">نشط</option>
                                <option value="inactive">غير نشط</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" name="add_teacher" class="btn btn-success w-100 fw-bold btn-sm"><i class="fa-solid fa-plus me-1"></i> إضافة الشيخ</button>
                </form>
            </div>
        </div>

        <!-- ===== جهة اليمين: الجداول ===== -->
        <div class="col-lg-8">

            <!-- ===== الجدول الأول: معلومات الشيوخ ===== -->
            <div class="table-card mb-4">
                <h5 class="section-title"><i class="fa-solid fa-address-card me-2"></i> <?php echo __('معلومات الشيوخ الشخصية', 'Informations personnelles'); ?></h5>
                <div class="table-responsive">
                    <table id="teachersTable" class="table table-striped table-hover main-table dt-responsive nowrap" style="width:100%">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th><?php echo __('الاسم (عربي)', 'Nom AR'); ?></th>
                                <th><?php echo __('الاسم (فرنسي)', 'Nom FR'); ?></th>
                                <th>NNI</th>
                                <th><?php echo __('الهاتف', 'Téléphone'); ?></th>
                                <th><?php echo __('البريد', 'Email'); ?></th>
                                <th><?php echo __('محل الميلاد', 'Lieu naiss.'); ?></th>
                                <th><?php echo __('الميلاد', 'Naissance'); ?></th>
                                <th><?php echo __('الشهادات', 'Certificats'); ?></th>
                                <th><?php echo __('الراتب', 'Salaire'); ?></th>
                                <th><?php echo __('الفرع', 'Branche'); ?></th>
                                <th><?php echo __('الحالة', 'Statut'); ?></th>
                                <th class="text-center"><?php echo __('إجراء', 'Action'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($teachers as $t): ?>
                            <tr>
                                <td><?= $t['id'] ?></td>
                                <td><?= htmlspecialchars($t['name_ar']) ?></td>
                                <td><?= htmlspecialchars($t['name_fr']) ?></td>
                                <td><?= htmlspecialchars($t['nni'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($t['phone'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($t['email'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($t['birth_place'] ?? '-') ?></td>
                                <td><?= $t['birth_date'] ?? '-' ?></td>
                                <td><?= htmlspecialchars($t['certificates'] ?? '-') ?></td>
                                <td><?= number_format($t['salary'], 0) ?> MRU</td>
                                <td><?= htmlspecialchars($t['branch_name'] ?? '-') ?></td>
                                <td>
                                    <span class="badge <?= $t['status'] == 'active' ? 'badge-active' : 'badge-inactive' ?>">
                                        <?= $t['status'] == 'active' ? '✅ نشط' : '⛔ غير نشط' ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded edit-btn" 
                                            data-id="<?= $t['id'] ?>"
                                            data-branch-id="<?= $t['branch_id'] ?>"
                                            data-namear="<?= htmlspecialchars($t['name_ar']) ?>"
                                            data-namefr="<?= htmlspecialchars($t['name_fr']) ?>"
                                            data-nni="<?= htmlspecialchars($t['nni']) ?>"
                                            data-phone="<?= htmlspecialchars($t['phone']) ?>"
                                            data-email="<?= htmlspecialchars($t['email']) ?>"
                                            data-birthplace="<?= htmlspecialchars($t['birth_place']) ?>"
                                            data-birthdate="<?= $t['birth_date'] ?>"
                                            data-certificates="<?= htmlspecialchars($t['certificates']) ?>"
                                            data-salary="<?= $t['salary'] ?>"
                                            data-status="<?= $t['status'] ?>">
                                        <i class="fa-regular fa-pen-to-square"></i>
                                    </button>
                                    <a href="manage_teachers.php?delete=<?= $t['id'] ?>&month=<?= $selected_month ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('هل أنت متأكد من حذف هذا الشيخ؟')"><i class="fa-regular fa-trash-can"></i></a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ===== الجدول الثاني: حالة الرواتب ===== -->
            <div class="table-card">
                <h5 class="section-title"><i class="fa-solid fa-coins me-2"></i> <?php echo __('حالة الرواتب للشهر', 'État des salaires du mois'); ?> <?= $selected_month ?></h5>
                <div class="table-responsive">
                    <table id="salaryTable" class="table table-striped table-hover main-table dt-responsive nowrap" style="width:100%">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th><?php echo __('الاسم (عربي)', 'Nom AR'); ?></th>
                                <th><?php echo __('الاسم (فرنسي)', 'Nom FR'); ?></th>
                                <th><?php echo __('الراتب (MRU)', 'Salaire'); ?></th>
                                <th><?php echo __('حالة الراتب', 'Statut'); ?></th>
                                <th><?php echo __('تاريخ الدفع', 'Date paiement'); ?></th>
                                <th class="text-center"><?php echo __('إجراء', 'Action'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($teachers as $t): 
                                $salaryStatus = $t['salary_status'] ?? 'unpaid';
                            ?>
                            <tr>
                                <td><?= $t['id'] ?></td>
                                <td><?= htmlspecialchars($t['name_ar']) ?></td>
                                <td><?= htmlspecialchars($t['name_fr']) ?></td>
                                <td><?= number_format($t['salary'], 0) ?> MRU</td>
                                <td>
                                    <span class="<?= $salaryStatus == 'paid' ? 'status-paid' : 'status-unpaid' ?>">
                                        <?= $salaryStatus == 'paid' ? '✅ مدفوع' : '❌ غير مدفوع' ?>
                                    </span>
                                </td>
                                <td><?= $t['salary_payment_date'] ? date('d/m/Y', strtotime($t['salary_payment_date'])) : '-' ?></td>
                                <td class="text-center">
                                    <a href="manage_teachers.php?toggle_salary=<?= $t['id'] ?>&month=<?= $selected_month ?>" class="btn btn-sm btn-outline-info" title="تبديل حالة الراتب">
                                        <i class="fa-solid fa-rotate"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- مودال تعديل بيانات الشيخ -->
<!-- ============================================================ -->
<div class="modal fade" id="editTeacherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="" method="POST" class="modal-content">
            <input type="hidden" name="action" value="edit_teacher">
            <input type="hidden" name="teacher_id" id="edit_teacher_id">
            
            <div class="modal-header" style="background: linear-gradient(135deg, #144232, #1a6b52); color: #fff;">
                <h5 class="modal-title fw-bold">
                    <i class="fa-regular fa-pen-to-square me-2" style="color: #10b981;"></i> 
                    <?php echo __('تعديل بيانات الشيخ', 'Modifier l\'enseignant'); ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body">
                <div class="row g-3">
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
                        <label class="form-label fw-semibold small"><?php echo __('الاسم بالعربية', 'Nom AR'); ?> <span class="text-danger">*</span></label>
                        <input type="text" name="name_ar" id="edit_name_ar" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small"><?php echo __('الاسم بالفرنسية', 'Nom FR'); ?> <span class="text-danger">*</span></label>
                        <input type="text" name="name_fr" id="edit_name_fr" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">NNI</label>
                        <input type="text" name="nni" id="edit_nni" class="form-control form-control-sm" placeholder="اختياري">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small"><?php echo __('رقم الهاتف', 'Téléphone'); ?></label>
                        <input type="text" name="phone" id="edit_phone" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small"><?php echo __('البريد الإلكتروني', 'Email'); ?></label>
                        <input type="email" name="email" id="edit_email" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small"><?php echo __('محل الميلاد', 'Lieu naissance'); ?></label>
                        <input type="text" name="birth_place" id="edit_birth_place" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small"><?php echo __('تاريخ الميلاد', 'Date naissance'); ?></label>
                        <input type="date" name="birth_date" id="edit_birth_date" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small"><?php echo __('الشهادات', 'Certificats'); ?></label>
                        <input type="text" name="certificates" id="edit_certificates" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small"><?php echo __('الراتب (MRU)', 'Salaire'); ?></label>
                        <input type="number" name="salary" id="edit_salary" class="form-control form-control-sm" min="0" step="0.01">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small"><?php echo __('الحالة', 'Statut'); ?></label>
                        <select name="status" id="edit_status" class="form-select form-select-sm">
                            <option value="active">نشط</option>
                            <option value="inactive">غير نشط</option>
                        </select>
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
    
    // ===== جدول معلومات الشيوخ =====
    $('#teachersTable').DataTable({
        responsive: true,
        pageLength: 10,
        order: [[0, "desc"]],
        language: isRtl ? {
            search: "🔍 بحث سريع:",
            lengthMenu: "عرض _MENU_ شيوخ في الصفحة",
            info: "عرض من _START_ إلى _END_ من أصل _TOTAL_ شيخ",
            infoEmpty: "لا يوجد شيوخ لعرضهم",
            zeroRecords: "لم يتم العثور على أي نتائج مطابقة",
            paginate: { first: "الأول", previous: "السابق", next: "التالي", last: "الأخير" }
        } : {
            search: "🔍 Recherche:",
            lengthMenu: "Afficher _MENU_ enseignants",
            info: "Affichage de _START_ à _END_ sur _TOTAL_ enseignants",
            infoEmpty: "Aucun enseignant à afficher",
            zeroRecords: "Aucun résultat trouvé",
            paginate: { first: "Premier", previous: "Précédent", next: "Suivant", last: "Dernier" }
        }
    });

    // ===== جدول حالة الرواتب =====
    $('#salaryTable').DataTable({
        responsive: true,
        pageLength: 10,
        order: [[0, "desc"]],
        language: isRtl ? {
            search: "🔍 بحث سريع:",
            lengthMenu: "عرض _MENU_ راتب في الصفحة",
            info: "عرض من _START_ إلى _END_ من أصل _TOTAL_ راتب",
            infoEmpty: "لا يوجد رواتب لعرضهم",
            zeroRecords: "لم يتم العثور على أي نتائج مطابقة",
            paginate: { first: "الأول", previous: "السابق", next: "التالي", last: "الأخير" }
        } : {
            search: "🔍 Recherche:",
            lengthMenu: "Afficher _MENU_ salaires",
            info: "Affichage de _START_ à _END_ sur _TOTAL_ salaires",
            infoEmpty: "Aucun salaire à afficher",
            zeroRecords: "Aucun résultat trouvé",
            paginate: { first: "Premier", previous: "Précédent", next: "Suivant", last: "Dernier" }
        }
    });

    // ===== زر التعديل =====
    $(document).on('click', '.edit-btn', function() {
        var btn = $(this);
        $('#edit_teacher_id').val(btn.data('id'));
        $('#edit_branch_id').val(btn.data('branch-id'));
        $('#edit_name_ar').val(btn.data('namear'));
        $('#edit_name_fr').val(btn.data('namefr'));
        $('#edit_nni').val(btn.data('nni') || '');
        $('#edit_phone').val(btn.data('phone') || '');
        $('#edit_email').val(btn.data('email') || '');
        $('#edit_birth_place').val(btn.data('birthplace') || '');
        $('#edit_birth_date').val(btn.data('birthdate') || '');
        $('#edit_certificates').val(btn.data('certificates') || '');
        $('#edit_salary').val(btn.data('salary'));
        $('#edit_status').val(btn.data('status') || 'active');
        $('#editTeacherModal').modal('show');
    });
});
</script>

<?php require_once 'footer.php'; ?>