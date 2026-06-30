<?php
// ===== تفعيل عرض الأخطاء =====
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'header.php';

// فقط مدير الفرع يمكنه الدخول
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'branch_admin') {
    echo '<script>window.location.href = "index.php";</script>';
    exit;
}

$branch_id = $_SESSION['branch_id'];
$selected_month = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']) 
                  ? $_GET['month'] 
                  : date('Y-m');

$error = '';
$success = '';

// ============================================================
// 1. معالجة إضافة مراقب جديد
// ============================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_monitor'])) {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $nni = trim($_POST['nni']);
    $birth_date = $_POST['birth_date'] ?? null;
    $address = trim($_POST['address']);
    $gender = $_POST['gender'] ?? null;
    $salary = floatval($_POST['salary'] ?? 0);
    $password = $_POST['password'];

    $errors = [];
    if (empty($full_name)) $errors[] = "الاسم الكامل مطلوب.";
    if (empty($email)) $errors[] = "البريد الإلكتروني مطلوب.";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "البريد الإلكتروني غير صحيح.";
    if (strlen($password) < 6) $errors[] = "كلمة المرور يجب أن تكون 6 أحرف على الأقل.";
    if (empty($gender)) $errors[] = "يرجى اختيار الجنس.";
    if ($salary < 0) $errors[] = "الراتب يجب أن يكون موجباً.";

    if (empty($errors)) {
        $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $check->store_result();
        if ($check->num_rows > 0) {
            $errors[] = "البريد الإلكتروني موجود مسبقاً.";
        }
        $check->close();
    }

    if (empty($errors) && !empty($nni)) {
        $check_nni = $conn->prepare("SELECT id FROM users WHERE nni = ?");
        $check_nni->bind_param("s", $nni);
        $check_nni->execute();
        $check_nni->store_result();
        if ($check_nni->num_rows > 0) {
            $errors[] = "رقم NNI '$nni' موجود مسبقاً.";
        }
        $check_nni->close();
    }

    if (empty($errors)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $role = 'monitor';
        $status = 'active';

        $stmt = $conn->prepare("INSERT INTO users (full_name, email, phone, nni, birth_date, address, gender, salary, password, role, status, branch_id) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssssssi", $full_name, $email, $phone, $nni, $birth_date, $address, $gender, $salary, $hashed_password, $role, $status, $branch_id);
        if ($stmt->execute()) {
            $success = "✅ تم إضافة المراقب بنجاح!<br>📧 البريد: $email<br>🔑 كلمة المرور: <strong>$password</strong><br>💰 الراتب: " . number_format($salary, 0) . " MRU";
            echo '<script>window.location.href = "' . $_SERVER['PHP_SELF'] . '?month=' . $selected_month . '";</script>';
            exit;
        } else {
            $error = "❌ خطأ في الإضافة: " . $conn->error;
        }
        $stmt->close();
    } else {
        $error = implode("<br>", $errors);
    }
}

// ============================================================
// 2. معالجة تعديل بيانات المراقب (مع تحديث salary و monitor_salaries)
// ============================================================
if (isset($_POST['action']) && $_POST['action'] == 'edit_monitor') {
    $monitor_id = intval($_POST['monitor_id']);
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $nni = trim($_POST['nni']);
    $birth_date = $_POST['birth_date'] ?? null;
    $address = trim($_POST['address']);
    $gender = $_POST['gender'] ?? null;
    $salary = floatval($_POST['salary'] ?? 0);
    $password = $_POST['password'] ?? '';

    // ===== تصحيح الأخطاء =====
    echo "<!-- DEBUG EDIT: monitor_id=$monitor_id, salary=$salary -->";

    $errors = [];
    if (empty($full_name)) $errors[] = "الاسم الكامل مطلوب.";
    if (empty($email)) $errors[] = "البريد الإلكتروني مطلوب.";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "البريد الإلكتروني غير صحيح.";
    if (empty($gender)) $errors[] = "يرجى اختيار الجنس.";
    if ($salary < 0) $errors[] = "الراتب يجب أن يكون موجباً.";

    if (empty($errors)) {
        // التحقق من عدم وجود بريد مكرر
        $check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $check->bind_param("si", $email, $monitor_id);
        $check->execute();
        $check->store_result();
        if ($check->num_rows > 0) {
            $errors[] = "البريد الإلكتروني موجود مسبقاً لدى مستخدم آخر.";
        }
        $check->close();
    }

    if (empty($errors) && !empty($nni)) {
        $check_nni = $conn->prepare("SELECT id FROM users WHERE nni = ? AND id != ?");
        $check_nni->bind_param("si", $nni, $monitor_id);
        $check_nni->execute();
        $check_nni->store_result();
        if ($check_nni->num_rows > 0) {
            $errors[] = "رقم NNI '$nni' موجود مسبقاً لدى مستخدم آخر.";
        }
        $check_nni->close();
    }

    if (empty($errors)) {
        // ===== استعلام UPDATE بسيط وواضح =====
        $update_query = "UPDATE users SET 
                         full_name = ?, 
                         email = ?, 
                         phone = ?, 
                         nni = ?, 
                         birth_date = ?, 
                         address = ?, 
                         gender = ?, 
                         salary = ?";
        $params = [$full_name, $email, $phone, $nni, $birth_date, $address, $gender, $salary];
        $types = "sssssssd"; // 7 strings + 1 double

        if (!empty($password) && strlen($password) >= 6) {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $update_query .= ", password = ?";
            $params[] = $hashed_password;
            $types .= "s";
        }

        $update_query .= " WHERE id = ?";
        $params[] = $monitor_id;
        $types .= "i";

        $stmt = $conn->prepare($update_query);
        if (!$stmt) {
            $error = "خطأ في تحضير الاستعلام: " . $conn->error;
            echo "<!-- ERROR: " . $error . " -->";
        } else {
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) {
                $success = "تم تحديث بيانات المراقب بنجاح.";
                echo "<!-- SUCCESS: تم تحديث " . $stmt->affected_rows . " صف -->";
                
                // ===== تحديث سجل الراتب للشهر الحالي (إن وجد) =====
                $check_salary = $conn->prepare("SELECT id FROM monitor_salaries WHERE monitor_id = ? AND salary_month = ?");
                $check_salary->bind_param("is", $monitor_id, $selected_month);
                $check_salary->execute();
                $check_salary->store_result();
                if ($check_salary->num_rows > 0) {
                    // تحديث المبلغ في السجل الحالي
                    $update_salary = $conn->prepare("UPDATE monitor_salaries SET amount = ? WHERE monitor_id = ? AND salary_month = ?");
                    $update_salary->bind_param("dis", $salary, $monitor_id, $selected_month);
                    $update_salary->execute();
                    $update_salary->close();
                }
                $check_salary->close();
                
                echo '<script>window.location.href = "' . $_SERVER['PHP_SELF'] . '?month=' . $selected_month . '";</script>';
                exit;
            } else {
                $error = "خطأ في التحديث: " . $stmt->error;
                echo "<!-- ERROR: " . $error . " -->";
            }
            $stmt->close();
        }
    } else {
        $error = implode("<br>", $errors);
        echo "<!-- ERRORS: " . $error . " -->";
    }
}

// ============================================================
// 3. معالجة حذف مراقب
// ============================================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $monitor_id = intval($_GET['delete']);
    $check = $conn->prepare("SELECT id FROM users WHERE id = ? AND branch_id = ? AND role = 'monitor'");
    $check->bind_param("ii", $monitor_id, $branch_id);
    $check->execute();
    $check->store_result();
    if ($check->num_rows > 0) {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $monitor_id);
        if ($stmt->execute()) {
            $success = "تم حذف المراقب بنجاح.";
            echo '<script>window.location.href = "' . $_SERVER['PHP_SELF'] . '?month=' . $selected_month . '";</script>';
            exit;
        } else {
            $error = "خطأ في الحذف: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error = "غير مصرح لك بحذف هذا المراقب.";
    }
    $check->close();
}

// ============================================================
// 4. معالجة تغيير حالة راتب المراقب
// ============================================================
if (isset($_GET['toggle_salary']) && is_numeric($_GET['toggle_salary'])) {
    $monitor_id = intval($_GET['toggle_salary']);
    $salary_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');

    $stmt = $conn->prepare("SELECT id, status FROM monitor_salaries WHERE monitor_id = ? AND salary_month = ?");
    $stmt->bind_param("is", $monitor_id, $salary_month);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $new_status = ($row['status'] == 'paid') ? 'unpaid' : 'paid';
        $payment_date = ($new_status == 'paid') ? date('Y-m-d') : null;
        $update = $conn->prepare("UPDATE monitor_salaries SET status = ?, payment_date = ? WHERE id = ?");
        $update->bind_param("ssi", $new_status, $payment_date, $row['id']);
        if ($update->execute()) {
            $success = "تم تحديث حالة الراتب للشهر $salary_month.";
        } else {
            $error = "خطأ في التحديث: " . $update->error;
        }
        $update->close();
    } else {
        // لا يوجد سجل راتب، نقوم بإنشائه مع الراتب من users
        $salaryQuery = $conn->prepare("SELECT salary FROM users WHERE id = ?");
        $salaryQuery->bind_param("i", $monitor_id);
        $salaryQuery->execute();
        $salaryResult = $salaryQuery->get_result();
        $salaryRow = $salaryResult->fetch_assoc();
        $salaryAmount = $salaryRow['salary'] ?? 0;
        $salaryQuery->close();

        $insert = $conn->prepare("INSERT INTO monitor_salaries (monitor_id, salary_month, amount, status) VALUES (?, ?, ?, 'unpaid')");
        $insert->bind_param("isd", $monitor_id, $salary_month, $salaryAmount);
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
// 5. توليد رواتب الشهر لجميع المراقبين النشطين
// ============================================================
if (isset($_GET['generate_salaries']) && $_GET['generate_salaries'] == '1') {
    $salary_month = $selected_month;

    $stmt = $conn->prepare("SELECT id, salary FROM users WHERE branch_id = ? AND role = 'monitor' AND status = 'active'");
    $stmt->bind_param("i", $branch_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $inserted = 0;
    $skipped = 0;

    while ($monitor = $result->fetch_assoc()) {
        $check = $conn->prepare("SELECT id FROM monitor_salaries WHERE monitor_id = ? AND salary_month = ?");
        $check->bind_param("is", $monitor['id'], $salary_month);
        $check->execute();
        $check->store_result();
        
        if ($check->num_rows == 0) {
            $insert = $conn->prepare("INSERT INTO monitor_salaries (monitor_id, salary_month, amount, status) VALUES (?, ?, ?, 'unpaid')");
            $insert->bind_param("isd", $monitor['id'], $salary_month, $monitor['salary']);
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
        $success = "تم توليد $inserted راتب جديد للمراقبين للشهر $salary_month.";
    } else {
        $success = "لا توجد رواتب جديدة للتوليد.";
    }
    echo '<script>window.location.href = "' . $_SERVER['PHP_SELF'] . '?month=' . $salary_month . '";</script>';
    exit;
}

// ============================================================
// 6. جلب قائمة المراقبين مع رواتبهم للشهر المحدد
// ============================================================
$monitors = [];
$stmt = $conn->prepare("
    SELECT u.id, u.full_name, u.email, u.phone, u.nni, u.birth_date, u.address, u.gender, u.salary, u.created_at,
           ms.status as salary_status, ms.payment_date as salary_payment_date, ms.amount as salary_amount
    FROM users u
    LEFT JOIN monitor_salaries ms ON u.id = ms.monitor_id AND ms.salary_month = ?
    WHERE u.branch_id = ? AND u.role = 'monitor'
    ORDER BY u.id DESC
");
$stmt->bind_param("si", $selected_month, $branch_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $monitors[] = $row;
}
$stmt->close();

// إحصائيات الشهر
$total = count($monitors);
$paid_count = 0;
$unpaid_count = 0;
foreach ($monitors as $m) {
    if (($m['salary_status'] ?? 'unpaid') == 'paid') {
        $paid_count++;
    } else {
        $unpaid_count++;
    }
}
?>

<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المراقبين</title>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css">
    <style>
        .filter-bar { background: #f8f9fa; padding: 0.75rem 1rem; border-radius: 12px; margin-bottom: 1.5rem; }
        .month-selector { max-width: 180px; }
        .badge { font-size: 0.75rem; padding: 0.35rem 0.7rem; }
        .table-card { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 1.5rem; margin-bottom: 1.5rem; }
        .form-card { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 1.5rem; }
    </style>
</head>
<body>

<div class="container-fluid px-4">
    <!-- ===== العنوان ===== -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold text-dark">
            <i class="fa-solid fa-user-shield text-success me-2"></i>
            إدارة المراقبين
        </h3>
        <a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-house"></i> الرئيسية</a>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?= $success ?></div>
    <?php endif; ?>

    <!-- ===== شريط الفلترة ===== -->
    <div class="filter-bar d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="badge bg-light text-dark border me-2"><i class="fa-regular fa-calendar me-1"></i> <?= $selected_month ?></span>
            <span class="badge bg-light text-dark border me-2"><i class="fa-solid fa-users me-1"></i> <?= $total ?></span>
            <span class="badge bg-success text-white me-2">✅ مدفوع: <?= $paid_count ?></span>
            <span class="badge bg-danger text-white">❌ غير مدفوع: <?= $unpaid_count ?></span>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <form action="manage_monitors.php" method="GET" class="d-flex gap-2 align-items-center">
                <label class="form-label fw-bold mb-0 small">الشهر:</label>
                <input type="month" name="month" class="form-control form-control-sm month-selector" value="<?= $selected_month ?>" onchange="this.form.submit()">
            </form>
            <a href="manage_monitors.php?generate_salaries=1&month=<?= $selected_month ?>" class="btn btn-sm btn-success fw-bold" onclick="return confirm('سيتم إنشاء رواتب لجميع المراقبين النشطين للشهر <?= $selected_month ?>. هل تريد المتابعة؟')">
                <i class="fa-solid fa-gears me-1"></i> توليد الرواتب
            </a>
        </div>
    </div>

    <!-- ===== نموذج إضافة مراقب + جداول ===== -->
    <div class="row g-4">
        <!-- نموذج الإضافة -->
        <div class="col-lg-4">
            <div class="form-card">
                <h5 class="fw-bold mb-3"><i class="fa-solid fa-user-plus text-success me-2"></i> إضافة مراقب جديد</h5>
                <form method="POST">
                    <div class="mb-2">
                        <label class="form-label small fw-bold">الاسم الكامل <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">البريد الإلكتروني <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold">رقم الهاتف</label>
                            <input type="text" name="phone" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">NNI</label>
                            <input type="text" name="nni" class="form-control form-control-sm" placeholder="اختياري">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-bold">تاريخ الميلاد</label>
                            <input type="date" name="birth_date" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">الجنس <span class="text-danger">*</span></label>
                            <select name="gender" class="form-select form-select-sm" required>
                                <option value="">اختر...</option>
                                <option value="male">ذكر</option>
                                <option value="female">أنثى</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">العنوان</label>
                        <input type="text" name="address" class="form-control form-control-sm">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">الراتب الشهري (MRU) <span class="text-danger">*</span></label>
                        <input type="number" name="salary" class="form-control form-control-sm" min="0" step="0.01" value="0" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">كلمة المرور <span class="text-danger">*</span></label>
                        <input type="password" name="password" class="form-control form-control-sm" placeholder="6 أحرف على الأقل" required>
                    </div>
                    <button type="submit" name="add_monitor" class="btn btn-success w-100 fw-bold btn-sm"><i class="fa-solid fa-plus me-1"></i> إضافة المراقب</button>
                </form>
            </div>
        </div>

        <!-- الجداول -->
        <div class="col-lg-8">
            <!-- جدول معلومات المراقبين -->
            <div class="table-card">
                <h5 class="fw-bold mb-3"><i class="fa-solid fa-address-card me-2"></i> معلومات المراقبين الشخصية</h5>
                <div class="table-responsive">
                    <table id="monitorsTable" class="table table-striped table-hover dt-responsive nowrap" style="width:100%">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>الاسم</th>
                                <th>البريد</th>
                                <th>الهاتف</th>
                                <th>NNI</th>
                                <th>الميلاد</th>
                                <th>العنوان</th>
                                <th>الجنس</th>
                                <th>الراتب</th>
                                <th>تاريخ الإضافة</th>
                                <th class="text-center">إجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($monitors as $m): ?>
                            <tr>
                                <td><?= $m['id'] ?></td>
                                <td><?= htmlspecialchars($m['full_name']) ?></td>
                                <td><?= htmlspecialchars($m['email']) ?></td>
                                <td><?= htmlspecialchars($m['phone'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($m['nni'] ?? '-') ?></td>
                                <td><?= $m['birth_date'] ?? '-' ?></td>
                                <td><?= htmlspecialchars($m['address'] ?? '-') ?></td>
                                <td><?= $m['gender'] == 'male' ? 'ذكر' : 'أنثى' ?></td>
                                <td><?= number_format($m['salary'] ?? 0, 0) ?> MRU</td>
                                <td><?= date('Y-m-d', strtotime($m['created_at'])) ?></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded edit-btn" 
                                            data-id="<?= $m['id'] ?>"
                                            data-fullname="<?= htmlspecialchars($m['full_name']) ?>"
                                            data-email="<?= htmlspecialchars($m['email']) ?>"
                                            data-phone="<?= htmlspecialchars($m['phone']) ?>"
                                            data-nni="<?= htmlspecialchars($m['nni']) ?>"
                                            data-birth="<?= $m['birth_date'] ?>"
                                            data-address="<?= htmlspecialchars($m['address']) ?>"
                                            data-gender="<?= $m['gender'] ?>"
                                            data-salary="<?= $m['salary'] ?? 0 ?>">
                                        <i class="fa-regular fa-pen-to-square"></i>
                                    </button>
                                    <a href="manage_monitors.php?delete=<?= $m['id'] ?>&month=<?= $selected_month ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('هل أنت متأكد من حذف هذا المراقب؟')"><i class="fa-regular fa-trash-can"></i></a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- جدول حالة الرواتب -->
            <div class="table-card">
                <h5 class="fw-bold mb-3"><i class="fa-solid fa-coins me-2"></i> حالة رواتب المراقبين للشهر <?= $selected_month ?></h5>
                <div class="table-responsive">
                    <table id="salaryTable" class="table table-striped table-hover dt-responsive nowrap" style="width:100%">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>الاسم</th>
                                <th>الراتب المستحق (MRU)</th>
                                <th>حالة الراتب</th>
                                <th>تاريخ الدفع</th>
                                <th class="text-center">إجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($monitors as $m): 
                                $salaryStatus = $m['salary_status'] ?? 'unpaid';
                                $salaryAmount = $m['salary_amount'] ?? $m['salary'] ?? 0;
                            ?>
                            <tr>
                                <td><?= $m['id'] ?></td>
                                <td><?= htmlspecialchars($m['full_name']) ?></td>
                                <td><?= number_format($salaryAmount, 0) ?> MRU</td>
                                <td>
                                    <span class="badge <?= $salaryStatus == 'paid' ? 'bg-success' : 'bg-danger' ?>">
                                        <?= $salaryStatus == 'paid' ? '✅ مدفوع' : '❌ غير مدفوع' ?>
                                    </span>
                                </td>
                                <td><?= $m['salary_payment_date'] ? date('d/m/Y', strtotime($m['salary_payment_date'])) : '-' ?></td>
                                <td class="text-center">
                                    <a href="manage_monitors.php?toggle_salary=<?= $m['id'] ?>&month=<?= $selected_month ?>" class="btn btn-sm btn-outline-info" title="تبديل حالة الراتب">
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

<!-- ===== مودال تعديل بيانات المراقب ===== -->
<div class="modal fade" id="editMonitorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="" method="POST" class="modal-content">
            <input type="hidden" name="action" value="edit_monitor">
            <input type="hidden" name="monitor_id" id="edit_monitor_id">
            
            <div class="modal-header" style="background: linear-gradient(135deg, #144232, #1a6b52); color: #fff;">
                <h5 class="modal-title fw-bold">
                    <i class="fa-regular fa-pen-to-square me-2" style="color: #10b981;"></i> 
                    تعديل بيانات المراقب
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label fw-semibold small">الاسم الكامل <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" id="edit_full_name" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">البريد الإلكتروني <span class="text-danger">*</span></label>
                        <input type="email" name="email" id="edit_email" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">رقم الهاتف</label>
                        <input type="text" name="phone" id="edit_phone" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">NNI</label>
                        <input type="text" name="nni" id="edit_nni" class="form-control form-control-sm" placeholder="اختياري">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">تاريخ الميلاد</label>
                        <input type="date" name="birth_date" id="edit_birth_date" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">الجنس <span class="text-danger">*</span></label>
                        <select name="gender" id="edit_gender" class="form-select form-select-sm" required>
                            <option value="male">ذكر</option>
                            <option value="female">أنثى</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">العنوان</label>
                        <input type="text" name="address" id="edit_address" class="form-control form-control-sm">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">الراتب الشهري (MRU) <span class="text-danger">*</span></label>
                        <input type="number" name="salary" id="edit_salary" class="form-control form-control-sm" min="0" step="0.01" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">كلمة المرور الجديدة <span class="text-muted">(اختياري)</span></label>
                        <input type="password" name="password" id="edit_password" class="form-control form-control-sm" placeholder="6 أحرف على الأقل">
                    </div>
                </div>
            </div>
            
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">إلغاء</button>
                <button type="submit" class="btn btn-success btn-sm px-4" style="background-color: #144232; border-color: #144232;">
                    <i class="fa-solid fa-save me-1"></i> حفظ التغييرات
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ===== السكربتات ===== -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
$(document).ready(function() {
    var isRtl = $('html').attr('dir') === 'rtl';
    
    $('#monitorsTable').DataTable({
        responsive: true,
        pageLength: 10,
        order: [[0, "desc"]],
        language: isRtl ? {
            search: "🔍 بحث سريع:",
            lengthMenu: "عرض _MENU_ مراقبين في الصفحة",
            info: "عرض من _START_ إلى _END_ من أصل _TOTAL_ مراقب",
            infoEmpty: "لا يوجد مراقبين لعرضهم",
            zeroRecords: "لم يتم العثور على أي نتائج مطابقة",
            paginate: { first: "الأول", previous: "السابق", next: "التالي", last: "الأخير" }
        } : {
            search: "🔍 Recherche:",
            lengthMenu: "Afficher _MENU_ moniteurs",
            info: "Affichage de _START_ à _END_ sur _TOTAL_ moniteurs",
            infoEmpty: "Aucun moniteur à afficher",
            zeroRecords: "Aucun résultat trouvé",
            paginate: { first: "Premier", previous: "Précédent", next: "Suivant", last: "Dernier" }
        }
    });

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

    $(document).on('click', '.edit-btn', function() {
        var btn = $(this);
        $('#edit_monitor_id').val(btn.data('id'));
        $('#edit_full_name').val(btn.data('fullname'));
        $('#edit_email').val(btn.data('email'));
        $('#edit_phone').val(btn.data('phone') || '');
        $('#edit_nni').val(btn.data('nni') || '');
        $('#edit_birth_date').val(btn.data('birth') || '');
        $('#edit_address').val(btn.data('address') || '');
        $('#edit_gender').val(btn.data('gender') || 'male');
        $('#edit_salary').val(btn.data('salary') || 0);
        $('#edit_password').val('');
        $('#editMonitorModal').modal('show');
    });
});
</script>

<?php require_once 'footer.php'; ?>