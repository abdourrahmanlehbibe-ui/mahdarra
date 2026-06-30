<?php
require_once 'header.php';

// الصلاحية: فقط المراقب (monitor) أو المعلم (teacher)
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['monitor', 'teacher'])) {
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$branch_id = $_SESSION['branch_id'] ?? 0;
$today = date('Y-m-d');

// جلب رقم هاتف المراقب
$phone = '';
$stmt = $conn->prepare("SELECT phone FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($phone);
$stmt->fetch();
$stmt->close();

// ============================================================
// معالجة حفظ اللائحة
// ============================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_attendance'])) {
    $attendance_date = $_POST['attendance_date'] ?? $today;
    $statuses = $_POST['status'] ?? [];
    $notes = $_POST['notes'] ?? '';

    $conn->begin_transaction();

    try {
        foreach ($statuses as $student_id => $status) {
            if (!in_array($status, ['present', 'absent'])) continue;

            // التحقق من وجود سجل لهذا الطالب في نفس اليوم
            $check = $conn->prepare("SELECT id FROM daily_records WHERE student_id = ? AND attendance_date = ?");
            $check->bind_param("is", $student_id, $attendance_date);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {
                // تحديث السجل الموجود (6 حقول)
                $update = $conn->prepare("UPDATE daily_records SET status = ?, attendant_id = ?, branch_id = ?, notes = ? WHERE student_id = ? AND attendance_date = ?");
                // الأنواع: status(s), attendant_id(i), branch_id(i), notes(s), student_id(i), attendance_date(s) => "siissi"
                $update->bind_param("siissi", $status, $user_id, $branch_id, $notes, $student_id, $attendance_date);
                $update->execute();
                $update->close();
            } else {
                // إدراج سجل جديد (6 حقول)
                $insert = $conn->prepare("INSERT INTO daily_records (student_id, attendant_id, branch_id, attendance_date, status, notes) VALUES (?, ?, ?, ?, ?, ?)");
                // الأنواع: student_id(i), attendant_id(i), branch_id(i), attendance_date(s), status(s), notes(s) => "iiisss"
                $insert->bind_param("iiisss", $student_id, $user_id, $branch_id, $attendance_date, $status, $notes);
                $insert->execute();
                $insert->close();
            }
            $check->close();
        }
        $conn->commit();
        $success = "تم حفظ لائحة الحضور بنجاح بتاريخ $attendance_date.";
    } catch (Exception $e) {
        $conn->rollback();
        $error = "حدث خطأ: " . $e->getMessage();
    }
}

// ============================================================
// جلب الطلاب النشطين في الفرع
// ============================================================
$students = [];
$query = "SELECT s.id, s.name_ar, s.name_fr, s.level, 
                 u.full_name as parent_name, u.phone as parent_phone
          FROM students s
          LEFT JOIN users u ON s.parent_id = u.id
          WHERE s.branch_id = ? AND s.status = 'active'
          ORDER BY s.name_ar ASC";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $branch_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}
$stmt->close();

// جلب الحالة الحالية لهذا اليوم (إن وجدت)
$existing_status = [];
if (!empty($students)) {
    $ids = array_column($students, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("SELECT student_id, status FROM daily_records WHERE attendance_date = ? AND student_id IN ($placeholders)");
    $params = array_merge([$today], $ids);
    $stmt->bind_param("s" . str_repeat("i", count($ids)), ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $existing_status[$row['student_id']] = $row['status'];
    }
    $stmt->close();
}
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
    .attendance-card { background: #fff; border-radius: 14px; border: 1px solid #e2e8f0; padding: 1.5rem; }
    .status-group .btn { min-width: 70px; }
    .status-group .btn.active-present { background-color: #059669; color: #fff; border-color: #059669; }
    .status-group .btn.active-absent { background-color: #dc2626; color: #fff; border-color: #dc2626; }
    .status-group .btn-outline-success.active-present { background-color: #d1fae5; color: #059669; border-color: #059669; }
    .status-group .btn-outline-danger.active-absent { background-color: #fee2e2; color: #dc2626; border-color: #dc2626; }
</style>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold"><i class="fa-solid fa-clipboard-list text-success me-2"></i> إنشاء لائحة حضور</h2>
        <a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-house"></i> الرئيسية</a>
    </div>

    <?php if (isset($error)): ?><div class="alert alert-danger"><?= $error ?></div><?php endif; ?>
    <?php if (isset($success)): ?><div class="alert alert-success"><?= $success ?></div><?php endif; ?>

    <div class="attendance-card">
        <form method="POST" id="attendanceForm">
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label class="form-label small fw-bold">تاريخ اللائحة</label>
                    <input type="date" name="attendance_date" class="form-control form-control-sm" value="<?= $today ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">رقم هاتف المراقب</label>
                    <input type="text" class="form-control form-control-sm" value="<?= htmlspecialchars($phone) ?>" disabled>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">الفرع</label>
                    <input type="text" class="form-control form-control-sm" value="<?= htmlspecialchars($_SESSION['branch_name'] ?? 'فرعي') ?>" disabled>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">عدد الطلاب</label>
                    <input type="text" class="form-control form-control-sm" value="<?= count($students) ?>" disabled>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>الاسم (عربي)</th>
                            <th>الاسم (فرنسي)</th>
                            <th>المستوى</th>
                            <th>ولي الأمر</th>
                            <th>رقم هاتف الولي</th>
                            <th>الحضور</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr><td colspan="7" class="text-center text-muted">لا يوجد طلاب نشطون في هذا الفرع.</td></tr>
                        <?php else: ?>
                            <?php foreach ($students as $index => $s): 
                                $default_status = $existing_status[$s['id']] ?? 'present';
                            ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>
                                    <td><?= htmlspecialchars($s['name_ar']) ?></td>
                                    <td><?= htmlspecialchars($s['name_fr']) ?></td>
                                    <td><?= htmlspecialchars($s['level']) ?></td>
                                    <td><?= htmlspecialchars($s['parent_name'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($s['parent_phone'] ?? '-') ?></td>
                                    <td>
                                        <div class="status-group btn-group btn-group-sm" role="group">
                                            <input type="radio" class="btn-check" name="status[<?= $s['id'] ?>]" id="present_<?= $s['id'] ?>" value="present" <?= $default_status == 'present' ? 'checked' : '' ?>>
                                            <label class="btn btn-outline-success <?= $default_status == 'present' ? 'active-present' : '' ?>" for="present_<?= $s['id'] ?>">
                                                <i class="fa-regular fa-circle-check me-1"></i> حاضر
                                            </label>
                                            <input type="radio" class="btn-check" name="status[<?= $s['id'] ?>]" id="absent_<?= $s['id'] ?>" value="absent" <?= $default_status == 'absent' ? 'checked' : '' ?>>
                                            <label class="btn btn-outline-danger <?= $default_status == 'absent' ? 'active-absent' : '' ?>" for="absent_<?= $s['id'] ?>">
                                                <i class="fa-regular fa-circle-xmark me-1"></i> غائب
                                            </label>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="mt-3 row">
                <div class="col-md-8">
                    <label class="form-label small fw-bold">ملاحظات عامة (اختياري)</label>
                    <input type="text" name="notes" class="form-control form-control-sm" placeholder="أي ملاحظات إضافية...">
                </div>
                <div class="col-md-4 d-flex align-items-end justify-content-end gap-2">
                    <button type="reset" class="btn btn-sm btn-secondary">إعادة تعيين</button>
                    <button type="submit" name="save_attendance" class="btn btn-sm btn-success fw-bold"><i class="fa-solid fa-save me-1"></i> حفظ اللائحة</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.btn-check').forEach(function(radio) {
        radio.addEventListener('change', function() {
            var parent = this.closest('.status-group');
            parent.querySelectorAll('.btn').forEach(function(btn) {
                btn.classList.remove('active-present', 'active-absent');
            });
            var label = parent.querySelector('label[for="' + this.id + '"]');
            if (this.value === 'present') {
                label.classList.add('active-present');
            } else {
                label.classList.add('active-absent');
            }
        });
    });

    document.querySelectorAll('.btn-check:checked').forEach(function(radio) {
        var parent = radio.closest('.status-group');
        parent.querySelectorAll('.btn').forEach(function(btn) {
            btn.classList.remove('active-present', 'active-absent');
        });
        var label = parent.querySelector('label[for="' + radio.id + '"]');
        if (radio.value === 'present') {
            label.classList.add('active-present');
        } else {
            label.classList.add('active-absent');
        }
    });
});
</script>

<?php require_once 'footer.php'; ?>