<?php
require_once 'header.php';

// التحقق من الصلاحية
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['super_admin', 'branch_admin', 'teacher', 'monitor'])) {
    header("Location: index.php");
    exit;
}

// جلب parameters من الرابط
$date = isset($_GET['date']) ? $_GET['date'] : null;
$branch_id = isset($_GET['branch']) ? intval($_GET['branch']) : 0;

// التحقق من صحة التاريخ والفرع
if (!$date || !$branch_id) {
    die("بيانات غير صحيحة.");
}

// ============================================================
// جلب معلومات اللائحة الرئيسية
// ============================================================
$record_info = [];
$stmt = $conn->prepare("
    SELECT ar.id, ar.attendance_date, ar.attendant_id, 
           u.full_name as attendant_name, u.phone as attendant_phone,
           b.name_ar as branch_name
    FROM daily_records ar
    LEFT JOIN users u ON ar.attendant_id = u.id
    LEFT JOIN branches b ON ar.branch_id = b.id
    WHERE ar.attendance_date = ? AND ar.branch_id = ?
    GROUP BY ar.attendance_date, ar.branch_id
");
$stmt->bind_param("si", $date, $branch_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $record_info = $row;
} else {
    die("لا توجد لائحة بهذا التاريخ والفرع.");
}
$stmt->close();

// ============================================================
// جلب تفاصيل الطلاب في هذه اللائحة
// ============================================================
$students = [];
$stmt = $conn->prepare("
    SELECT s.id, s.name_ar, s.name_fr, s.level,
           u.full_name as parent_name, u.phone as parent_phone,
           dr.status
    FROM daily_records dr
    JOIN students s ON dr.student_id = s.id
    LEFT JOIN users u ON s.parent_id = u.id
    WHERE dr.attendance_date = ? AND dr.branch_id = ?
    ORDER BY s.name_ar ASC
");
$stmt->bind_param("si", $date, $branch_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}
$stmt->close();

// حساب إحصائيات الحضور
$total = count($students);
$present = 0;
$absent = 0;
foreach ($students as $s) {
    if ($s['status'] == 'present') $present++;
    else $absent++;
}
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fa-solid fa-file-lines text-success me-2"></i> تفاصيل لائحة الحضور</h2>
        <div>
            <a href="attendance_archive.php" class="btn btn-sm btn-outline-secondary me-2"><i class="fa-solid fa-arrow-right"></i> العودة للأرشيف</a>
            <a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-house"></i></a>
        </div>
    </div>

    <div class="card p-3 shadow-sm mb-4">
        <div class="row g-3">
            <div class="col-md-3">
                <span class="text-muted small">التاريخ</span>
                <div class="fw-bold"><?= htmlspecialchars($record_info['attendance_date']) ?></div>
            </div>
            <div class="col-md-3">
                <span class="text-muted small">الفرع</span>
                <div class="fw-bold"><?= htmlspecialchars($record_info['branch_name'] ?? 'غير محدد') ?></div>
            </div>
            <div class="col-md-3">
                <span class="text-muted small">المراقب</span>
                <div class="fw-bold"><?= htmlspecialchars($record_info['attendant_name'] ?? 'غير معروف') ?></div>
            </div>
            <div class="col-md-3">
                <span class="text-muted small">رقم هاتف المراقب</span>
                <div class="fw-bold"><?= htmlspecialchars($record_info['attendant_phone'] ?? '-') ?></div>
            </div>
        </div>
        <hr>
        <div class="d-flex gap-4">
            <span><span class="badge bg-success">✅ حاضر: <?= $present ?></span></span>
            <span><span class="badge bg-danger">❌ غائب: <?= $absent ?></span></span>
            <span><span class="badge bg-secondary">👨‍🎓 المجموع: <?= $total ?></span></span>
        </div>
    </div>

    <div class="card p-3 shadow-sm">
        <h5 class="fw-bold mb-3"><i class="fa-solid fa-users me-2"></i> قائمة الطلاب</h5>
        <?php if (empty($students)): ?>
            <p class="text-muted">لا يوجد طلاب في هذه اللائحة.</p>
        <?php else: ?>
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
                            <th>الحالة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $index => $s): ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td><?= htmlspecialchars($s['name_ar']) ?></td>
                                <td><?= htmlspecialchars($s['name_fr']) ?></td>
                                <td><?= htmlspecialchars($s['level']) ?></td>
                                <td><?= htmlspecialchars($s['parent_name'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($s['parent_phone'] ?? '-') ?></td>
                                <td>
                                    <?php if ($s['status'] == 'present'): ?>
                                        <span class="badge bg-success"><i class="fa-regular fa-circle-check me-1"></i> حاضر</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger"><i class="fa-regular fa-circle-xmark me-1"></i> غائب</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'footer.php'; ?>