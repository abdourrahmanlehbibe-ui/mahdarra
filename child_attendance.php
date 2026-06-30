<?php
require_once 'header.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'parent') {
    header("Location: index.php");
    exit;
}
$parent_id = $_SESSION['user_id'];

// جلب أبناء هذا الولي
$children = [];
$stmt = $conn->prepare("SELECT id, name_ar, name_fr, level FROM students WHERE parent_id = ? AND status = 'active'");
$stmt->bind_param("i", $parent_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $children[] = $row;
}
$stmt->close();
?>
        <a href="index.php" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-bold" style="border-radius: 8px;">
            <i class="fa-solid fa-house me-1"></i> <?php echo __('الرئيسية', 'Accueil'); ?>
        </a>

<div class="container my-4">
    <h2><i class="fa-solid fa-calendar-check text-warning me-2"></i> سجل حضور أبنائي</h2>

    <?php if (empty($children)): ?>
        <div class="alert alert-info">ليس لديك أبناء مسجلون في المحظرة.</div>
    <?php else: ?>
        <?php foreach ($children as $child): ?>
            <div class="card mb-3 shadow-sm">
                <div class="card-header bg-light fw-bold">
                    <?= htmlspecialchars($child['name_ar']) ?> (<?= htmlspecialchars($child['name_fr']) ?>) - المستوى: <?= htmlspecialchars($child['level']) ?>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped">
                            <thead>
                                <tr>
                                    <th>التاريخ</th>
                                    <th>الحالة</th>
                                    <th>المراقب</th>
                                    <th>رقم هاتف المراقب</th>
                                    <th>ملاحظات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stmt2 = $conn->prepare("
                                    SELECT dr.attendance_date, dr.status, u.full_name as attendant_name, u.phone, dr.notes
                                    FROM daily_records dr
                                    LEFT JOIN users u ON dr.attendant_id = u.id
                                    WHERE dr.student_id = ?
                                    ORDER BY dr.attendance_date DESC
                                ");
                                $stmt2->bind_param("i", $child['id']);
                                $stmt2->execute();
                                $result2 = $stmt2->get_result();

                                if ($result2->num_rows == 0) {
                                    echo '<tr><td colspan="5" class="text-muted">لا توجد سجلات حضور بعد.</td></tr>';
                                } else {
                                    while ($row2 = $result2->fetch_assoc()) {
                                        $status = $row2['status'] == 'present' ? '✅ حاضر' : '❌ غائب';
                                        echo '<tr>
                                                <td>' . $row2['attendance_date'] . '</td>
                                                <td>' . $status . '</td>
                                                <td>' . htmlspecialchars($row2['attendant_name'] ?? 'غير معروف') . '</td>
                                                <td>' . htmlspecialchars($row2['phone'] ?? '-') . '</td>
                                                <td>' . htmlspecialchars($row2['notes'] ?? '') . '</td>
                                              </tr>';
                                    }
                                }
                                $stmt2->close();
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require_once 'footer.php'; ?>