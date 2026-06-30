<?php
/**
 * Daily Progress - دفتر المتابعة اليومي
 * محظرة التقوى
 * مع إدارة الطلاب (CRUD)
 */

require_once 'header.php';

// حماية الصفحة
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['super_admin', 'branch_admin'])) {
    echo '<script>window.location.href = "index.php";</script>';
    exit;
}

$error = '';
$success = '';
$user_role = $_SESSION['role'];
$admin_branch_id = $_SESSION['branch_id'] ?? null;
$selected_branch = isset($_GET['branch_id']) ? intval($_GET['branch_id']) : ($admin_branch_id ?? 0);

// ============================================
// معالجة POST Requests
// ============================================

// حفظ المتابعة
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_progress'])) {
    $student_id = intval($_POST['student_id'] ?? 0);
    $record_date = $_POST['record_date'] ?? date('Y-m-d');
    $attendance = $_POST['attendance'] ?? 'present';
    $memorization = $_POST['memorization'] ?? '';
    $revision = $_POST['revision'] ?? '';
    $notes = $_POST['notes'] ?? '';

    if ($student_id > 0) {
        try {
            $check = $pdo->prepare("SELECT id FROM daily_records WHERE student_id = ? AND record_date = ?");
            $check->execute([$student_id, $record_date]);

            if ($check->rowCount() > 0) {
                $stmt = $pdo->prepare("UPDATE daily_records SET attendance = ?, memorization = ?, revision = ?, notes = ? WHERE student_id = ? AND record_date = ?");
                $stmt->execute([$attendance, $memorization, $revision, $notes, $student_id, $record_date]);
                $success = 'Mise a jour effectuee avec succes.';
            } else {
                $stmt = $pdo->prepare("INSERT INTO daily_records (student_id, record_date, attendance, memorization, revision, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([$student_id, $record_date, $attendance, $memorization, $revision, $notes]);
                $success = 'Enregistrement ajoute avec succes.';
            }
        } catch (PDOException $e) {
            $error = 'Erreur: ' . $e->getMessage();
        }
    }

    $redirect = 'daily_progress.php';
    if ($selected_branch > 0) $redirect .= '?branch_id=' . $selected_branch;
    echo '<script>window.location.href = "' . $redirect . '";</script>';
    exit();
}

// تعديل متابعة
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_record'])) {
    $record_id = intval($_POST['record_id'] ?? 0);
    $attendance = $_POST['edit_attendance'] ?? 'present';
    $memorization = $_POST['edit_memorization'] ?? '';
    $revision = $_POST['edit_revision'] ?? '';
    $notes = $_POST['edit_notes'] ?? '';

    if ($record_id > 0) {
        try {
            $stmt = $pdo->prepare("UPDATE daily_records SET attendance = ?, memorization = ?, revision = ?, notes = ? WHERE id = ?");
            $stmt->execute([$attendance, $memorization, $revision, $notes, $record_id]);
            $success = 'Modification effectuee avec succes.';
        } catch (PDOException $e) {
            $error = 'Erreur: ' . $e->getMessage();
        }
    }

    $redirect = 'daily_progress.php';
    if ($selected_branch > 0) $redirect .= '?branch_id=' . $selected_branch;
    echo '<script>window.location.href = "' . $redirect . '";</script>';
    exit();
}

// حذف متابعة
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_record'])) {
    $record_id = intval($_POST['record_id'] ?? 0);

    if ($record_id > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM daily_records WHERE id = ?");
            $stmt->execute([$record_id]);
            $success = 'Suppression effectuee avec succes.';
        } catch (PDOException $e) {
            $error = 'Erreur: ' . $e->getMessage();
        }
    }

    $redirect = 'daily_progress.php';
    if ($selected_branch > 0) $redirect .= '?branch_id=' . $selected_branch;
    echo '<script>window.location.href = "' . $redirect . '";</script>';
    exit();
}

// ============================================
// جلب البيانات
// ============================================

// جلب الفروع
$branches = array();
try {
    if ($user_role === 'super_admin') {
        $branches = $pdo->query("SELECT id, name_ar, name_fr FROM branches ORDER BY name_ar")->fetchAll();
    } else {
        $stmt = $pdo->prepare("SELECT id, name_ar, name_fr FROM branches WHERE id = ?");
        $stmt->execute([$admin_branch_id]);
        $branches = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    $error = 'Erreur de chargement des branches.';
}

// جلب الطلاب حسب الفرع المختار
$students = array();
try {
    if ($selected_branch > 0) {
        $stmt = $pdo->prepare("SELECT id, name_fr, level , created_at FROM students WHERE branch_id = ? ORDER BY name_fr");
        $stmt->execute([$selected_branch]);
        $students = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    $error = 'Erreur de chargement des eleves.';
     $error = $e->getMessage();
}

// جلب سجلات اليوم
$progress_records = array();
try {
    $today = date('Y-m-d');
    if ($selected_branch > 0) {
        $stmt = $pdo->prepare("
            SELECT dr.*, s.name_fr as student_name
            FROM daily_records dr
            JOIN students s ON dr.student_id = s.id
            WHERE s.branch_id = ? AND dr.record_date = ?
            ORDER BY dr.created_at DESC
        ");
        $stmt->execute([$selected_branch, $today]);
        $progress_records = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    $error = 'Erreur de chargement des donnees.';
    $error = $e->getMessage();
}

// جلب جميع السجلات للـ DataTable
$all_records = array();
try {
    if ($selected_branch > 0) {
        $stmt = $pdo->prepare("
            SELECT dr.*, s.name_fr as student_name, s.branch_id
            FROM daily_records dr
            JOIN students s ON dr.student_id = s.id
            WHERE s.branch_id = ?
            ORDER BY dr.record_date DESC, dr.created_at DESC
            LIMIT 100
        ");
        $stmt->execute([$selected_branch]);
        $all_records = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    // ignore
}
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">

<style>
    :root {
        --primary-color: #1a5f3c;
        --primary-light: #2d8a5e;
        --primary-dark: #0d3d26;
        --accent-gold: #c9a84c;
        --accent-gold-light: #e0c878;
    }

    .progress-card {
        background: #fff;
        border-radius: 14px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        border: none;
        overflow: hidden;
        margin-bottom: 1.5rem;
    }

    .progress-header {
        background: linear-gradient(135deg, var(--primary-dark), var(--primary-color));
        color: #fff;
        padding: 1.2rem 1.5rem;
    }

    .progress-header h5 {
        margin: 0;
        font-weight: 700;
    }

    .form-label-custom {
        font-weight: 600;
        color: #334155;
        font-size: 0.9rem;
    }

    .btn-save {
        background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
        color: #fff;
        border: none;
        padding: 0.75rem 2rem;
        border-radius: 10px;
        font-weight: 600;
        transition: all 0.3s;
    }

    .btn-save:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(26, 95, 60, 0.3);
    }

    .btn-action {
        padding: 0.35rem 0.7rem;
        border-radius: 6px;
        font-size: 0.8rem;
        border: none;
        transition: all 0.2s;
        cursor: pointer;
    }

    .btn-edit {
        background: rgba(13, 110, 253, 0.1);
        color: #0d6efd;
    }
    .btn-edit:hover {
        background: #0d6efd;
        color: #fff;
    }

    .btn-delete {
        background: rgba(220, 53, 69, 0.1);
        color: #dc3545;
    }
    .btn-delete:hover {
        background: #dc3545;
        color: #fff;
    }

    .attendance-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 0.4rem 0.8rem;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: 600;
    }

    .attendance-present { background: rgba(25, 135, 84, 0.1); color: #198754; }
    .attendance-absent { background: rgba(220, 53, 69, 0.1); color: #dc3545; }
    .attendance-late { background: rgba(255, 193, 7, 0.1); color: #ffc107; }

    .table-progress th {
        background: var(--primary-color);
        color: #fff;
        font-weight: 600;
        font-size: 0.85rem;
    }

    .student-avatar {
        width: 35px;
        height: 35px;
        background: linear-gradient(135deg, var(--accent-gold), var(--accent-gold-light));
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: var(--primary-dark);
        font-weight: 700;
        font-size: 0.8rem;
        margin-right: 8px;
    }

    .modal-header {
        background: linear-gradient(135deg, var(--primary-dark), var(--primary-color));
        color: #fff;
    }

    .modal-header .btn-close {
        filter: invert(1);
    }
</style>

<div class="container-fluid px-4 py-4">

    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-dark mb-1">
                <i class="fa-solid fa-book-open-reader text-primary me-2"></i>
                Daftr Al-Mutaba'a Al-Yawmiyya
            </h2>
            <p class="text-muted small mb-0">
                Suivi quotidien de la memorisation et de la revision
            </p>
        </div>
        <a href="index.php" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-bold" style="border-radius: 8px;">
            <i class="fa-solid fa-house me-1"></i> Accueil
        </a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger border-0 rounded-3 mb-3">
            <i class="fa-solid fa-circle-exclamation me-2"></i><?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success border-0 rounded-3 mb-3">
            <i class="fa-solid fa-check-circle me-2"></i><?php echo htmlspecialchars($success); ?>
        </div>
    <?php endif; ?>

    <!-- Branch Selector -->
    <?php if ($user_role === 'super_admin'): ?>
    <div class="progress-card p-3 mb-4">
        <form method="GET" action="daily_progress.php">
            <label class="form-label-custom">Branche</label>
            <div class="d-flex gap-2">
                <select name="branch_id" class="form-select" onchange="this.form.submit()">
                    <option value="">Choisir une branche...</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?php echo $b['id']; ?>" <?php echo ($selected_branch == $b['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($b['name_ar']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($selected_branch > 0): ?>

    <!-- Form Section -->
    <div class="progress-card">
        <div class="progress-header">
            <h5><i class="fa-solid fa-pen-to-square me-2"></i>Nouvelle Entree</h5>
        </div>
        <div class="p-4">
            <form method="POST" action="daily_progress.php<?php echo $selected_branch > 0 ? '?branch_id=' . $selected_branch : ''; ?>">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label-custom">Eleve <span class="text-danger">*</span></label>
                        <select name="student_id" class="form-select" required>
                            <option value="">Choisir un eleve...</option>
                            <?php foreach ($students as $s): ?>
                                <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['name_fr']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label-custom">Date</label>
                        <input type="date" name="record_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label-custom">Presence</label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="attendance" value="present" checked>
                                <label class="form-check-label">Present</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="attendance" value="absent">
                                <label class="form-check-label">Absent</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="attendance" value="late">
                                <label class="form-check-label">En retard</label>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label-custom">Memorisation (Hifd)</label>
                        <textarea name="memorization" class="form-control" rows="2" placeholder="Ex: Sourate Al-Baqarah, versets 1-10"></textarea>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label-custom">Revision (Muraja'a)</label>
                        <textarea name="revision" class="form-control" rows="2" placeholder="Ex: Sourate Al-Fatiha, Sourate Al-Ikhlas"></textarea>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label-custom">Notes</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Remarques particulieres..."></textarea>
                    </div>

                    <div class="col-md-12">
                        <button type="submit" name="save_progress" class="btn-save w-100">
                            <i class="fa-solid fa-save me-2"></i>Enregistrer
                        </button>
                    </div>
                </div>

            </form>
        </div>
    </div>

    <!-- Today's Records -->
    <div class="progress-card">
        <div class="progress-header d-flex justify-content-between align-items-center">
            <h5><i class="fa-solid fa-list-check me-2"></i>Entrees d'Aujourd'hui</h5>
            <span class="badge bg-white text-dark"><?php echo count($progress_records); ?> entree(s)</span>
        </div>
        <div class="p-3">
            <?php if (empty($progress_records)): ?>
                <div class="text-center py-5">
                    <i class="fa-solid fa-clipboard-list text-muted fa-3x mb-3"></i>
                    <p class="text-muted">Aucune entree pour aujourd'hui.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover table-progress">
                        <thead>
                            <tr>
                                <th>Eleve</th>
                                <th>Presence</th>
                                <th>Memorisation</th>
                                <th>Revision</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($progress_records as $record): ?>
                                <tr>
                                    <td>
                                        <span class="student-avatar"><?php echo strtoupper(substr($record['student_name'], 0, 1)); ?></span>
                                        <span class="fw-semibold small"><?php echo htmlspecialchars($record['student_name']); ?></span>
                                    </td>
                                    <td>
                                        <?php if ($record['attendance'] == 'present'): ?>
                                            <span class="attendance-badge attendance-present"><i class="fa-solid fa-check"></i> Present</span>
                                        <?php elseif ($record['attendance'] == 'absent'): ?>
                                            <span class="attendance-badge attendance-absent"><i class="fa-solid fa-xmark"></i> Absent</span>
                                        <?php else: ?>
                                            <span class="attendance-badge attendance-late"><i class="fa-solid fa-clock"></i> Retard</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small"><?php echo htmlspecialchars($record['memorization'] ?? '-'); ?></td>
                                    <td class="small"><?php echo htmlspecialchars($record['revision'] ?? '-'); ?></td>
                                    <td class="small"><?php echo htmlspecialchars($record['notes'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- All Records DataTable -->
    <div class="progress-card">
        <div class="progress-header d-flex justify-content-between align-items-center">
            <h5><i class="fa-solid fa-table me-2"></i>Toutes les Entrees</h5>
            <span class="badge bg-white text-dark"><?php echo count($all_records); ?> total</span>
        </div>
        <div class="p-3">
            <div class="table-responsive">
                <table id="recordsTable" class="table table-hover align-middle" style="width:100%">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Date</th>
                            <th>Eleve</th>
                            <th>Presence</th>
                            <th>Memorisation</th>
                            <th>Revision</th>
                            <th>Notes</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($all_records as $record): ?>
                            <tr>
                                <td class="small text-muted">#<?php echo $record['id']; ?></td>
                                <td class="small"><?php echo $record['record_date']; ?></td>
                                <td>
                                    <span class="student-avatar"><?php echo strtoupper(substr($record['student_name'], 0, 1)); ?></span>
                                    <span class="fw-semibold small"><?php echo htmlspecialchars($record['student_name']); ?></span>
                                </td>
                                <td>
                                    <?php if ($record['attendance'] == 'present'): ?>
                                        <span class="attendance-badge attendance-present"><i class="fa-solid fa-check"></i> Present</span>
                                    <?php elseif ($record['attendance'] == 'absent'): ?>
                                        <span class="attendance-badge attendance-absent"><i class="fa-solid fa-xmark"></i> Absent</span>
                                    <?php else: ?>
                                        <span class="attendance-badge attendance-late"><i class="fa-solid fa-clock"></i> Retard</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?php echo htmlspecialchars($record['memorization'] ?? '-'); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['revision'] ?? '-'); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['notes'] ?? '-'); ?></td>
                                <td class="text-center">
                                    <button type="button" class="btn-action btn-edit me-1"
                                        data-bs-toggle="modal" data-bs-target="#editRecordModal"
                                        data-id="<?php echo $record['id']; ?>"
                                        data-attendance="<?php echo $record['attendance']; ?>"
                                        data-memorization="<?php echo htmlspecialchars($record['memorization']); ?>"
                                        data-revision="<?php echo htmlspecialchars($record['revision']); ?>"
                                        data-notes="<?php echo htmlspecialchars($record['notes']); ?>">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Supprimer cette entree?');">
                                        <input type="hidden" name="record_id" value="<?php echo $record['id']; ?>">
                                        <button type="submit" name="delete_record" class="btn-action btn-delete">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php else: ?>
        <div class="alert alert-info">
            <i class="fa-solid fa-info-circle me-2"></i>
            Veuillez selectionner une branche pour commencer.
        </div>
    <?php endif; ?>

</div>

<!-- Edit Record Modal -->
<div class="modal fade" id="editRecordModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa-solid fa-pen me-2"></i>Modifier l'Entree</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="daily_progress.php<?php echo $selected_branch > 0 ? '?branch_id=' . $selected_branch : ''; ?>">
                <div class="modal-body">
                    <input type="hidden" name="record_id" id="editRecordId">

                    <div class="mb-3">
                        <label class="form-label-custom">Presence</label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="edit_attendance" id="edit_present" value="present">
                                <label class="form-check-label" for="edit_present">Present</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="edit_attendance" id="edit_absent" value="absent">
                                <label class="form-check-label" for="edit_absent">Absent</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="edit_attendance" id="edit_late" value="late">
                                <label class="form-check-label" for="edit_late">En retard</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-custom">Memorisation (Hifd)</label>
                        <textarea name="edit_memorization" id="editMemorization" class="form-control" rows="2"></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-custom">Revision (Muraja'a)</label>
                        <textarea name="edit_revision" id="editRevision" class="form-control" rows="2"></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-custom">Notes</label>
                        <textarea name="edit_notes" id="editNotes" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" name="edit_record" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-save me-1"></i>Enregistrer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>

<script>
$(document).ready(function() {
    // Initialize DataTable
    $('#recordsTable').DataTable({
        responsive: true,
        language: {
            url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/fr-FR.json'
        },
        pageLength: 25,
        order: [[1, 'desc']]
    });

    // Edit Record Modal
    $('#editRecordModal').on('show.bs.modal', function(event) {
        var button = $(event.relatedTarget);
        $('#editRecordId').val(button.data('id'));
        $('#editMemorization').val(button.data('memorization'));
        $('#editRevision').val(button.data('revision'));
        $('#editNotes').val(button.data('notes'));

        // Set attendance radio
        var attendance = button.data('attendance');
        if (attendance === 'present') {
            $('#edit_present').prop('checked', true);
        } else if (attendance === 'absent') {
            $('#edit_absent').prop('checked', true);
        } else {
            $('#edit_late').prop('checked', true);
        }
    });
});
</script>

<?php
require_once 'footer.php';
?>