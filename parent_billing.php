<?php
/**
 * Parent Billing - كشف الحساب المالي
 * محظرة التقوى
 * مع فلترة حسب الشهر
 */

require_once 'header.php';

// حماية الصفحة: يسمح فقط لولي الأمر بالدخول
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'parent') {
    echo '<script>window.location.href = "login.php";</script>';
    exit;
}

$error = '';
$parent_id = $_SESSION['user_id'];

// ===== تحديد الشهر المطلوب (من GET أو الشهر الحالي) =====
$selected_month = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']) 
                  ? $_GET['month'] 
                  : date('Y-m');

// ============================================================
// جلب الفواتير حسب الشهر المحدد
// ============================================================
try {
    $query = "SELECT p.*, s.name_ar as student_ar, s.name_fr as student_fr,
                     b.name_ar as branch_ar, b.name_fr as branch_fr
              FROM payments p
              JOIN students s ON p.student_id = s.id
              JOIN branches b ON s.branch_id = b.id
              WHERE s.parent_id = ? AND p.fee_month = ?
              ORDER BY p.due_date DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("is", $parent_id, $selected_month);
    $stmt->execute();
    $result = $stmt->get_result();
    $bills = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // حساب الإجماليات للشهر المحدد
    $total_paid = 0;
    $total_unpaid = 0;
    foreach ($bills as $bill) {
        if ($bill['status'] == 'paid') {
            $total_paid += $bill['amount'];
        } else {
            $total_unpaid += $bill['amount'];
        }
    }
} catch (Exception $e) {
    $error = 'Erreur lors du chargement des donnees financieres.';
    $bills = array();
    $total_paid = 0;
    $total_unpaid = 0;
}

// ============================================================
// جلب إجمالي المدفوعات لمدير الفرع (للمقارنة أو العرض)
// ============================================================
// ملاحظة: هذا الجزء يعتمد على هيكل قاعدة البيانات.
// إذا كان هناك جدول خاص بمدير الفرع، يمكن إضافة استعلام هنا.
// حالياً سنكتفي بعرض بيانات ولي الأمر فقط.
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    :root {
        --primary-color: #1a5f3c;
        --primary-light: #2d8a5e;
        --primary-dark: #0d3d26;
        --accent-gold: #c9a84c;
        --accent-gold-light: #e0c878;
    }

    .billing-card {
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        overflow: hidden;
    }

    .billing-header {
        background: linear-gradient(135deg, var(--primary-dark), var(--primary-color));
        color: #fff;
        padding: 1.2rem 1.5rem;
    }

    .stat-box {
        border-radius: 12px;
        padding: 1.2rem;
        background: #fff;
        border: 1px solid #e2e8f0;
        transition: all 0.3s ease;
    }

    .stat-box:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    }

    .stat-icon {
        width: 50px;
        height: 50px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.3rem;
    }

    .stat-icon.paid {
        background: rgba(25, 135, 84, 0.1);
        color: #198754;
    }

    .stat-icon.unpaid {
        background: rgba(220, 53, 69, 0.1);
        color: #dc2626;
    }

    .stat-icon.total {
        background: rgba(201, 168, 76, 0.15);
        color: var(--accent-gold);
    }

    .status-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 0.4rem 0.9rem;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: 600;
    }

    .status-paid {
        background: #d1fae5;
        color: #059669;
    }

    .status-unpaid {
        background: #fee2e2;
        color: #dc2626;
    }

    .table-billing th {
        background: var(--primary-color);
        color: #fff;
        font-weight: 600;
        font-size: 0.85rem;
        padding: 0.9rem 1rem;
    }

    .table-billing td {
        vertical-align: middle;
        padding: 0.9rem 1rem;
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

    .amount-text {
        font-weight: 700;
        font-size: 1.1rem;
    }

    .empty-state {
        text-align: center;
        padding: 3rem 1rem;
    }

    .empty-state i {
        font-size: 4rem;
        color: #e2e8f0;
        margin-bottom: 1rem;
    }

    .month-selector {
        max-width: 200px;
    }

    .filter-bar {
        background: #f8f9fa;
        padding: 0.75rem 1rem;
        border-radius: 12px;
        margin-bottom: 1.5rem;
    }
</style>

<div class="container-fluid px-4 py-4">

    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-dark mb-1">
                <i class="fa-solid fa-wallet text-success me-2"></i>
                Releve Financier & Frais
            </h2>
            <p class="text-muted small mb-0">
                Suivez les frais mensuels et les paiements de vos enfants.
            </p>
        </div>
        <a href="index.php" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-bold" style="border-radius: 8px;">
            <i class="fa-solid fa-house me-1"></i> Accueil
        </a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger border-0 rounded-3 mb-4">
            <i class="fa-solid fa-circle-exclamation me-2"></i><?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <!-- ===== شريط الفلترة ===== -->
    <div class="filter-bar d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="badge bg-light text-dark border">
                <i class="fa-regular fa-calendar me-1"></i> <?php echo __('الشهر المحدد:', 'Mois sélectionné:'); ?> <?= $selected_month ?>
            </span>
            <span class="badge bg-light text-dark border ms-2">
                <i class="fa-solid fa-file-invoice me-1"></i> <?php echo __('عدد الفواتير:', 'Nombre de factures:'); ?> <?= count($bills) ?>
            </span>
        </div>
        <form action="parent_billing.php" method="GET" class="d-flex gap-2 align-items-center">
            <label class="form-label fw-bold mb-0 small"><?php echo __('الشهر:', 'Mois:'); ?></label>
            <input type="month" name="month" class="form-control form-control-sm month-selector" value="<?= $selected_month ?>" onchange="this.form.submit()">
        </form>
    </div>

    <!-- Stats Cards (للشهر المحدد) -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-4">
            <div class="stat-box d-flex align-items-center gap-3">
                <div class="stat-icon paid">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <div>
                    <div class="text-muted small">Total Paye (<?= $selected_month ?>)</div>
                    <h4 class="fw-bold text-dark mb-0 amount-text"><?php echo number_format($total_paid, 0); ?> <span class="small text-muted" style="font-size: 12px;">MRU</span></h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="stat-box d-flex align-items-center gap-3" style="border-inline-start: 4px solid #dc2626 !important;">
                <div class="stat-icon unpaid">
                    <i class="fa-solid fa-circle-exclamation"></i>
                </div>
                <div>
                    <div class="text-muted small">Restant a payer (<?= $selected_month ?>)</div>
                    <h4 class="fw-bold text-danger mb-0 amount-text"><?php echo number_format($total_unpaid, 0); ?> <span class="small text-muted" style="font-size: 12px;">MRU</span></h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="stat-box d-flex align-items-center gap-3">
                <div class="stat-icon total">
                    <i class="fa-solid fa-calculator"></i>
                </div>
                <div>
                    <div class="text-muted small">Total General (<?= $selected_month ?>)</div>
                    <h4 class="fw-bold text-dark mb-0 amount-text"><?php echo number_format($total_paid + $total_unpaid, 0); ?> <span class="small text-muted" style="font-size: 12px;">MRU</span></h4>
                </div>
            </div>
        </div>
    </div>

    <!-- Bills Table -->
    <div class="card billing-card">
        <div class="billing-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold"><i class="fa-solid fa-receipt me-2"></i>Liste des Factures - <?= $selected_month ?></h5>
            <span class="badge bg-white text-dark"><?php echo count($bills); ?> facture(s)</span>
        </div>
        <div class="p-3">
            <?php if (empty($bills)): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-receipt"></i>
                    <h6 class="fw-bold text-secondary">Aucune facture enregistree pour ce mois.</h6>
                    <p class="text-muted small">Les factures apparaitront ici une fois generees par l'administration.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover table-billing mb-0">
                        <thead>
                            <tr>
                                <th>Eleve</th>
                                <th>Branche</th>
                                <th>Mois</th>
                                <th>Montant</th>
                                <th class="text-center">Statut</th>
                                <th>Date de Paiement</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bills as $bill): ?>
                                <tr>
                                    <td>
                                        <span class="student-avatar"><?php echo strtoupper(substr($bill['student_ar'], 0, 1)); ?></span>
                                        <span class="fw-semibold small"><?php echo htmlspecialchars($bill['student_ar']); ?></span>
                                    </td>
                                    <td>
                                        <span class="badge bg-success bg-opacity-10 text-success small">
                                            <i class="fa-solid fa-mosque me-1"></i><?php echo htmlspecialchars($bill['branch_ar']); ?>
                                        </span>
                                    </td>
                                    <td class="small text-secondary fw-semibold">
                                        <i class="fa-solid fa-calendar-minus me-1"></i> <?php echo htmlspecialchars($bill['fee_month']); ?>
                                    </td>
                                    <td class="fw-bold text-dark">
                                        <?php echo number_format($bill['amount'], 0); ?> MRU
                                    </td>
                                    <td class="text-center">
                                        <?php if ($bill['status'] == 'paid'): ?>
                                            <span class="status-badge status-paid">
                                                <i class="fa-solid fa-check"></i> Paye
                                            </span>
                                        <?php else: ?>
                                            <span class="status-badge status-unpaid">
                                                <i class="fa-solid fa-clock"></i> Non paye
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <?php if ($bill['status'] == 'paid'): ?>
                                            <span class="text-success fw-semibold">
                                                <i class="fa-solid fa-check-circle me-1"></i> <?php echo $bill['payment_date'] ?? 'N/A'; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-danger fw-semibold">
                                                <i class="fa-solid fa-hourglass-half me-1"></i> En attente
                                            </span>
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

    <!-- ===== بيانات مدير الفرع المالية (اختياري) ===== -->
    <?php
    // هذا الجزء يعرض بيانات مالية إضافية لمدير الفرع (إذا كان المستخدم مدير فرع)
    // ولكن بما أن الصفحة مخصصة لولي الأمر، نتركها فارغة أو نعرض رسالة.
    ?>
    <div class="mt-4 text-muted small">
        <i class="fa-solid fa-info-circle me-1"></i>
        <?php echo __('يتم عرض الفواتير الخاصة بأبنائك فقط حسب الشهر المحدد.', 'Seules les factures de vos enfants sont affichées selon le mois sélectionné.'); ?>
    </div>

</div>

<?php require_once 'footer.php'; ?>