<?php
require_once 'header.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['super_admin', 'branch_admin', 'teacher', 'monitor'])) {
    header("Location: index.php");
    exit;
}

$user_role = $_SESSION['role'];
$branch_id = $_SESSION['branch_id'] ?? 0;

// جلب اللوائح حسب الصلاحية
$records = [];
if ($user_role == 'super_admin') {
    $query = "SELECT ar.id, ar.attendance_date, ar.branch_id, ar.attendant_id,
                     b.name_ar as branch_name, u.full_name as attendant_name, u.phone as attendant_phone,
                     (SELECT COUNT(*) FROM daily_records WHERE attendance_date = ar.attendance_date AND branch_id = ar.branch_id) as total_students
              FROM daily_records ar
              LEFT JOIN branches b ON ar.branch_id = b.id
              LEFT JOIN users u ON ar.attendant_id = u.id
              GROUP BY ar.attendance_date, ar.branch_id
              ORDER BY ar.attendance_date DESC";
    $result = $conn->query($query);
} else {
    $query = "SELECT ar.id, ar.attendance_date, ar.branch_id, ar.attendant_id,
                     b.name_ar as branch_name, u.full_name as attendant_name, u.phone as attendant_phone,
                     (SELECT COUNT(*) FROM daily_records WHERE attendance_date = ar.attendance_date AND branch_id = ar.branch_id) as total_students
              FROM daily_records ar
              LEFT JOIN branches b ON ar.branch_id = b.id
              LEFT JOIN users u ON ar.attendant_id = u.id
              WHERE ar.branch_id = ?
              GROUP BY ar.attendance_date
              ORDER BY ar.attendance_date DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $branch_id);
    $stmt->execute();
    $result = $stmt->get_result();
}
while ($row = $result->fetch_assoc()) {
    $records[] = $row;
}
?>
<a href="index.php" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-bold" style="border-radius: 8px;">
    <i class="fa-solid fa-house me-1"></i> <?php echo __('الرئيسية', 'Accueil'); ?>
</a>

<div class="container my-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fa-solid fa-archive text-success me-2"></i> أرشيف لوائح الحضور</h2>
        <a href="create_attendance.php" class="btn btn-sm btn-success"><i class="fa-solid fa-plus me-1"></i> لائحة جديدة</a>
    </div>

    <?php if (empty($records)): ?>
        <div class="alert alert-info">لا توجد لوائح حضور مسجلة بعد.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th>التاريخ</th>
                        <th>الفرع</th>
                        <th>المراقب</th>
                        <th>رقم الهاتف</th>
                        <th>عدد الطلاب</th>
                        <th>الإجراء</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $r): ?>
                        <tr>
                            <td><?= $r['attendance_date'] ?></td>
                            <td><?= htmlspecialchars($r['branch_name'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($r['attendant_name'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($r['attendant_phone'] ?? '-') ?></td>
                            <td><?= $r['total_students'] ?></td>
                            <td>
                                <a href="attendance_view.php?date=<?= $r['attendance_date'] ?>&branch=<?= $r['branch_id'] ?>" class="btn btn-sm btn-outline-primary">عرض التفاصيل</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'footer.php'; ?>