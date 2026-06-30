<?php
// ===== تفعيل عرض الأخطاء =====
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'header.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['super_admin', 'branch_admin'])) {
    echo '<script>window.location.href = "index.php";</script>';
    exit;
}

$user_role = $_SESSION['role'];
$user_branch_id = $_SESSION['branch_id'] ?? 0;
$current_month = date('Y-m');

// ============================================================
// 1. معالجة إنشاء فاتورة جديدة
// ============================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_invoice'])) {
    $parent_id = intval($_POST['parent_id']);
    $student_ids = isset($_POST['student_ids']) ? $_POST['student_ids'] : [];
    $amount = floatval($_POST['amount']);
    $due_date = $_POST['due_date'];
    $fee_month = $_POST['fee_month'];
    $target_branch_id = ($user_role == 'super_admin') ? intval($_POST['branch_id'] ?? 0) : $user_branch_id;
    
    if (empty($parent_id) || empty($student_ids) || $amount <= 0 || empty($due_date) || empty($fee_month)) {
        $error = "يرجى ملء جميع الحقول واختيار تلميذ واحد على الأقل.";
    } else {
        $inserted = 0;
        foreach ($student_ids as $student_id) {
            $student_id = intval($student_id);
            $check = $conn->prepare("SELECT id FROM payments WHERE student_id = ? AND fee_month = ?");
            $check->bind_param("is", $student_id, $fee_month);
            $check->execute();
            $check->store_result();
            if ($check->num_rows == 0) {
                $stmt = $conn->prepare("INSERT INTO payments (student_id, amount, due_date, fee_month, status) VALUES (?, ?, ?, ?, 'unpaid')");
                $stmt->bind_param("idss", $student_id, $amount, $due_date, $fee_month);
                if ($stmt->execute()) {
                    $inserted++;
                }
                $stmt->close();
            }
            $check->close();
        }
        if ($inserted > 0) {
            $success = "تم إنشاء $inserted فاتورة جديدة بنجاح.";
        } else {
            $error = "لم يتم إنشاء أي فاتورة. تأكد من أن الطلاب ليس لديهم فواتير سابقة لنفس الشهر.";
        }
    }
}

// ============================================================
// 2. معالجة تحديث الفاتورة (AJAX)
// ============================================================
if (isset($_POST['ajax_action']) && $_POST['ajax_action'] == 'update_payment') {
    header('Content-Type: application/json');
    $payment_id = intval($_POST['payment_id']);
    $status = $_POST['status'];
    $amount = floatval($_POST['amount']);
    
    if ($payment_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'بيانات غير صحيحة.']);
        exit;
    }
    
    if ($user_role == 'branch_admin') {
        $verify = $conn->prepare("SELECT p.id FROM payments p JOIN students s ON p.student_id = s.id WHERE p.id = ? AND s.branch_id = ?");
        $verify->bind_param("ii", $payment_id, $user_branch_id);
        $verify->execute();
        $verify->store_result();
        $authorized = $verify->num_rows > 0;
        $verify->close();
    } else {
        $authorized = true;
    }
    
    if (!$authorized) {
        echo json_encode(['success' => false, 'message' => 'غير مصرح لك.']);
        exit;
    }
    
    $update_query = "UPDATE payments SET status = ?, amount = ?";
    $params = [$status, $amount];
    $types = "sd";
    if ($status == 'paid') {
        $update_query .= ", payment_date = CURDATE()";
    } else {
        $update_query .= ", payment_date = NULL";
    }
    $update_query .= " WHERE id = ?";
    $params[] = $payment_id;
    $types .= "i";
    
    $stmt = $conn->prepare($update_query);
    $stmt->bind_param($types, ...$params);
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'تم تحديث الفاتورة.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'خطأ في التحديث.']);
    }
    $stmt->close();
    exit;
}

// ============================================================
// 3. جلب الفواتير للعرض
// ============================================================
$selected_month = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']) ? $_GET['month'] : $current_month;
$status_filter = isset($_GET['status_filter']) ? $_GET['status_filter'] : 'all';

if ($user_role == 'super_admin') {
    $query = "SELECT p.*, s.name_ar, s.name_fr, s.level, u.full_name as parent_name 
              FROM payments p 
              JOIN students s ON p.student_id = s.id 
              LEFT JOIN users u ON s.parent_id = u.id 
              WHERE p.fee_month = ? 
              ORDER BY p.id DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $selected_month);
} else {
    $query = "SELECT p.*, s.name_ar, s.name_fr, s.level, u.full_name as parent_name 
              FROM payments p 
              JOIN students s ON p.student_id = s.id 
              LEFT JOIN users u ON s.parent_id = u.id 
              WHERE s.branch_id = ? AND p.fee_month = ? 
              ORDER BY p.id DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("is", $user_branch_id, $selected_month);
}
$stmt->execute();
$result = $stmt->get_result();
$payments = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ============================================================
// 4. جلب أولياء الأمور والتلاميذ
// ============================================================
$parents = [];
$students_by_parent = [];

if ($user_role == 'super_admin') {
    $parents_res = $conn->query("SELECT id, full_name FROM users WHERE role = 'parent' ORDER BY full_name");
} else {
    $parents_stmt = $conn->prepare("SELECT u.id, u.full_name FROM users u JOIN students s ON u.id = s.parent_id WHERE s.branch_id = ? GROUP BY u.id ORDER BY u.full_name");
    $parents_stmt->bind_param("i", $user_branch_id);
    $parents_stmt->execute();
    $parents_res = $parents_stmt->get_result();
}

while ($row = $parents_res->fetch_assoc()) {
    $parents[] = $row;
    $students_stmt = $conn->prepare("SELECT id, name_ar, name_fr, level FROM students WHERE parent_id = ? AND status = 'active' ORDER BY name_ar");
    $students_stmt->bind_param("i", $row['id']);
    $students_stmt->execute();
    $students_res = $students_stmt->get_result();
    $students_by_parent[$row['id']] = $students_res->fetch_all(MYSQLI_ASSOC);
    $students_stmt->close();
}

// ============================================================
// 5. جلب الفروع (للسوبر أدمن)
// ============================================================
$branches = [];
if ($user_role == 'super_admin') {
    $branches_res = $conn->query("SELECT id, name_ar FROM branches ORDER BY name_ar");
    while ($row = $branches_res->fetch_assoc()) {
        $branches[] = $row;
    }
}
?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    .section-title { font-weight: 700; color: #144232; border-bottom: 2px solid #10b981; padding-bottom: 0.5rem; margin-bottom: 1rem; }
    .table-card { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 1.5rem; margin-bottom: 1.5rem; }
    .filter-bar { background: #f8f9fa; padding: 0.75rem 1rem; border-radius: 12px; margin-bottom: 1.5rem; }
    .month-selector { max-width: 180px; }
    .status-paid { background-color: #d1fae5; color: #059669; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .status-unpaid { background-color: #fee2e2; color: #dc2626; padding: 0.25rem 0.6rem; border-radius: 20px; font-weight: 600; font-size: 0.7rem; }
    .btn-xs { padding: 0.2rem 0.5rem; font-size: 0.7rem; }
    .student-checkbox-group { max-height: 200px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0.5rem; }
    .student-checkbox-group .form-check { padding: 0.25rem 0; border-bottom: 1px solid #f1f5f9; }
    .student-checkbox-group .form-check:last-child { border-bottom: none; }
    .selection-dropdown { max-width: 300px; }
    .selection-info { font-size: 0.75rem; color: #6c757d; margin-right: 1rem; }
</style>

<div class="container-fluid px-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold text-dark">
            <i class="fa-solid fa-file-invoice-dollar text-success me-2"></i>
            إدارة الفواتير
        </h3>
        <a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-house"></i> الرئيسية</a>
    </div>

    <?php if (isset($error)): ?><div class="alert alert-danger"><?= $error ?></div><?php endif; ?>
    <?php if (isset($success)): ?><div class="alert alert-success"><?= $success ?></div><?php endif; ?>

    <!-- نموذج إنشاء فاتورة جديدة -->
    <div class="table-card">
        <h5 class="section-title"><i class="fa-solid fa-plus-circle text-success me-2"></i> إنشاء فاتورة جديدة</h5>
        <form method="POST" class="row g-3 align-items-end" id="invoiceForm">
            <input type="hidden" name="create_invoice" value="1">
            
            <?php if ($user_role == 'super_admin'): ?>
            <div class="col-md-3">
                <label class="form-label small fw-bold">الفرع</label>
                <select name="branch_id" class="form-select form-select-sm" required>
                    <option value="">اختر...</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['name_ar']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            
            <div class="col-md-3">
                <label class="form-label small fw-bold">ولي الأمر</label>
                <select name="parent_id" id="parent_select" class="form-select form-select-sm" required>
                    <option value="">اختر ولي أمر...</option>
                    <?php foreach ($parents as $p): ?>
                        <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="col-md-3">
                <label class="form-label small fw-bold">الشهر</label>
                <input type="month" name="fee_month" class="form-control form-control-sm" value="<?= $current_month ?>" required>
            </div>
            
            <div class="col-md-3">
                <label class="form-label small fw-bold">تاريخ الاستحقاق</label>
                <input type="date" name="due_date" class="form-control form-control-sm" required>
            </div>
            
            <div class="col-12">
                <label class="form-label small fw-bold">المبلغ (MRU) - سيُطبق على جميع الطلاب المختارين</label>
                <input type="number" name="amount" class="form-control form-control-sm" min="1" step="any" placeholder="1000" required>
            </div>
            
            <div class="col-12">
                <label class="form-label small fw-bold">اختيار التلاميذ</label>
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <select id="student_select" class="form-select form-select-sm selection-dropdown" onchange="updateStudentSelection()">
                        <option value="all">✅ جميع التلاميذ</option>
                    </select>
                    <span class="selection-info" id="selection_info">تم اختيار: جميع التلاميذ</span>
                </div>
                <div class="mt-2" id="students_container">
                    <p class="text-muted small">اختر ولي أمر أولاً لعرض التلاميذ.</p>
                </div>
            </div>
            
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-success fw-bold btn-sm"><i class="fa-solid fa-save me-1"></i> حفظ الفواتير</button>
                <button type="reset" class="btn btn-secondary btn-sm">إعادة تعيين</button>
            </div>
        </form>
    </div>

    <!-- أرشيف الفواتير -->
    <div class="table-card">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h5 class="section-title mb-0"><i class="fa-solid fa-archive me-2"></i> أرشيف الفواتير</h5>
            <form action="manage_payments.php" method="GET" class="d-flex gap-2 align-items-center">
                <input type="month" name="month" class="form-control form-control-sm month-selector" value="<?= $selected_month ?>" onchange="this.form.submit()">
                <select name="status_filter" class="form-select form-select-sm" style="max-width:130px;" onchange="this.form.submit()">
                    <option value="all" <?= $status_filter=='all'?'selected':'' ?>>الكل</option>
                    <option value="paid" <?= $status_filter=='paid'?'selected':'' ?>>مدفوع</option>
                    <option value="unpaid" <?= $status_filter=='unpaid'?'selected':'' ?>>غير مدفوع</option>
                </select>
            </form>
        </div>
        
        <div class="table-responsive">
            <table id="paymentsTable" class="table table-striped table-hover dt-responsive nowrap" style="width:100%">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>الطالب</th>
                        <th>المستوى</th>
                        <th>ولي الأمر</th>
                        <th>المبلغ (MRU)</th>
                        <th>الشهر</th>
                        <th>تاريخ الاستحقاق</th>
                        <th>تاريخ الدفع</th>
                        <th>الحالة</th>
                        <th>إجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $p): 
                        if ($status_filter != 'all' && $p['status'] != $status_filter) continue;
                    ?>
                    <tr data-payment-id="<?= $p['id'] ?>">
                        <td><?= $p['id'] ?></td>
                        <td><?= htmlspecialchars($p['name_ar']) ?></td>
                        <td><?= htmlspecialchars($p['level']) ?></td>
                        <td><?= htmlspecialchars($p['parent_name'] ?? '-') ?></td>
                        <td>
                            <input type="number" class="form-control form-control-sm amount-input" style="width:100px;display:inline-block;" value="<?= $p['amount'] ?>" min="0" step="any">
                        </td>
                        <td><?= $p['fee_month'] ?></td>
                        <td><?= $p['due_date'] ?></td>
                        <td><?= $p['payment_date'] ? date('d/m/Y', strtotime($p['payment_date'])) : '-' ?></td>
                        <td>
                            <select class="form-select form-select-sm status-select" style="width:120px;display:inline-block;">
                                <option value="paid" <?= $p['status']=='paid'?'selected':'' ?>>✅ مدفوع</option>
                                <option value="unpaid" <?= $p['status']=='unpaid'?'selected':'' ?>>❌ غير مدفوع</option>
                            </select>
                        </td>
                        <td>
                            <button class="btn btn-xs btn-outline-primary update-btn" data-payment-id="<?= $p['id'] ?>"><i class="fa-solid fa-save"></i> تحديث</button>
                            <a href="print_invoice.php?id=<?= $p['id'] ?>" target="_blank" class="btn btn-xs btn-outline-info"><i class="fa-solid fa-print"></i></a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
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
// ===== بيانات التلاميذ لكل ولي أمر =====
const studentsData = <?= json_encode($students_by_parent) ?>;

// ===== المتغيرات العامة =====
let currentStudents = [];

$(document).ready(function() {
    var isRtl = $('html').attr('dir') === 'rtl';
    
    // ===== DataTables =====
    $('#paymentsTable').DataTable({
        responsive: true,
        pageLength: 10,
        order: [[0, 'desc']],
        language: isRtl ? {
            search: "🔍 بحث سريع:",
            lengthMenu: "عرض _MENU_ فاتورة في الصفحة",
            info: "عرض من _START_ إلى _END_ من أصل _TOTAL_ فاتورة",
            infoEmpty: "لا يوجد فواتير لعرضها",
            zeroRecords: "لم يتم العثور على أي نتائج مطابقة",
            paginate: { first: "الأول", previous: "السابق", next: "التالي", last: "الأخير" }
        } : {
            search: "🔍 Recherche:",
            lengthMenu: "Afficher _MENU_ factures",
            info: "Affichage de _START_ à _END_ sur _TOTAL_ factures",
            infoEmpty: "Aucune facture à afficher",
            zeroRecords: "Aucun résultat trouvé",
            paginate: { first: "Premier", previous: "Précédent", next: "Suivant", last: "Dernier" }
        }
    });

    // ===== تحميل التلاميذ عند اختيار ولي أمر =====
    window.loadStudents = function() {
        var parentId = $('#parent_select').val();
        var container = $('#students_container');
        var dropdown = $('#student_select');
        var info = $('#selection_info');
        
        if (!parentId) {
            container.html('<p class="text-muted small">اختر ولي أمر أولاً لعرض التلاميذ.</p>');
            dropdown.html('<option value="all">✅ جميع التلاميذ</option>');
            info.text('لم يتم اختيار أي طالب');
            currentStudents = [];
            return;
        }
        
        var students = studentsData[parentId] || [];
        currentStudents = students;
        
        if (students.length === 0) {
            container.html('<p class="text-muted small">لا يوجد تلاميذ نشطون لهذا الولي.</p>');
            dropdown.html('<option value="all">✅ جميع التلاميذ</option>');
            info.text('لا يوجد تلاميذ');
        } else {
            // بناء القائمة المنسدلة
            var dropdownHtml = '<option value="all">✅ جميع التلاميذ</option>';
            students.forEach(function(s) {
                dropdownHtml += '<option value="' + s.id + '">' + s.name_ar + ' (' + s.name_fr + ')</option>';
            });
            dropdown.html(dropdownHtml);
            
            // بناء عرض التلاميذ مع checkboxes (للتأكيد البصري)
            var html = '';
            students.forEach(function(s) {
                html += '<div class="form-check">';
                html += '<input class="form-check-input student-checkbox" type="checkbox" name="student_ids[]" value="' + s.id + '" id="student_' + s.id + '" checked>';
                html += '<label class="form-check-label small" for="student_' + s.id + '">' + s.name_ar + ' (' + s.name_fr + ') - ' + s.level + '</label>';
                html += '</div>';
            });
            container.html(html);
            
            // تحديث حالة الاختيار
            info.text('تم اختيار: جميع التلاميذ');
        }
    };

    // ===== تحديث اختيار التلاميذ عند تغيير القائمة المنسدلة =====
    window.updateStudentSelection = function() {
        var selected = $('#student_select').val();
        var checkboxes = document.querySelectorAll('#students_container input[type="checkbox"]');
        var info = $('#selection_info');
        
        if (selected === 'all') {
            // تحديد الكل
            checkboxes.forEach(function(cb) {
                cb.checked = true;
            });
            info.text('تم اختيار: جميع التلاميذ');
        } else {
            // اختيار تلميذ واحد فقط
            checkboxes.forEach(function(cb) {
                cb.checked = (cb.value === selected);
            });
            // العثور على اسم التلميذ المختار
            var student = currentStudents.find(s => s.id == selected);
            if (student) {
                info.text('تم اختيار: ' + student.name_ar);
            } else {
                info.text('تم اختيار: تلميذ محدد');
            }
        }
    };

    // ===== تحديث الفاتورة (AJAX) =====
    $('.update-btn').on('click', function() {
        var $row = $(this).closest('tr');
        var paymentId = $(this).data('payment-id');
        var amount = $row.find('.amount-input').val();
        var status = $row.find('.status-select').val();
        
        if (!amount || parseFloat(amount) <= 0) {
            alert('يرجى إدخال مبلغ صحيح.');
            return;
        }
        
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: {
                ajax_action: 'update_payment',
                payment_id: paymentId,
                amount: amount,
                status: status
            },
            dataType: 'json',
            success: function(response) {
                alert(response.message);
                if (response.success) {
                    location.reload();
                }
            },
            error: function(xhr) {
                alert('خطأ في الاتصال: ' + xhr.status);
            }
        });
    });

    // ===== ربط الأحداث =====
    $('#parent_select').on('change', loadStudents);
    
    // ===== تحميل التلاميذ عند بدء الصفحة (إذا كان هناك ولي أمر محدد) =====
    if ($('#parent_select').val()) {
        loadStudents();
    }
});
</script>

<?php require_once 'footer.php'; ?>