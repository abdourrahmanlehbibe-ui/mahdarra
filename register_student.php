<?php
ob_start();
require_once 'header.php';

// التحقق من تسجيل دخول ولي الأمر
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'parent') {
    header('Location: login.php?redirect=register_student.php');
    exit;
}

$parent_id = intval($_SESSION['user_id']);

// جلب بيانات ولي الأمر
$parent_stmt = $conn->prepare("SELECT full_name, phone, email FROM users WHERE id = ? AND role = 'parent'");
$parent_stmt->bind_param("i", $parent_id);
$parent_stmt->execute();
$parent_data = $parent_stmt->get_result()->fetch_assoc();

if (!$parent_data) {
    header('Location: login.php');
    exit;
}

// التحقق من وجود عمود notes
$check_notes = $conn->query("SHOW COLUMNS FROM students LIKE 'notes'");
if ($check_notes->num_rows === 0) {
    $conn->query("ALTER TABLE students ADD COLUMN notes TEXT NULL AFTER status");
}

// جلب الفروع مع عدد الطلاب الحاليين و بيانات المدير
$branches_query = "SELECT b.*, 
    (SELECT COUNT(*) FROM students s WHERE s.branch_id = b.id AND s.status = 'active') as current_students,
    u.phone as manager_phone, u.full_name as manager_name
    FROM branches b 
    LEFT JOIN users u ON u.branch_id = b.id AND u.role = 'branch_admin' AND u.status = 'active'";
$branches_result = $conn->query($branches_query);

// جلب بيانات الفروع للـ JS
$branches_js = [];
$branches_result2 = $conn->query($branches_query);
while ($b = $branches_result2->fetch_assoc()) {
    $branches_js[$b['id']] = [
        'name_ar' => $b['name_ar'],
        'manager_phone' => $b['manager_phone'] ?? '',
        'manager_name' => $b['manager_name'] ?? ''
    ];
}

$success_message = '';
$error_message = '';

// المستويات مع الأسعار
$levels = [
    'alphabet' => ['label' => 'Alphabet (الأبجدية)', 'fee' => 1000],
    'dix_1' => ['label' => 'Dix 1 (العشر الأول)', 'fee' => 1500],
    'dix_2' => ['label' => 'Dix 2 (العشر الثاني)', 'fee' => 1500],
    'dix_3' => ['label' => 'Dix 3 (العشر الثالث)', 'fee' => 2000],
    'dix_4' => ['label' => 'Dix 4 (العشر الرابع)', 'fee' => 2000],
    'dix_5' => ['label' => 'Dix 5 (العشر الخامس)', 'fee' => 2500],
    'dix_6' => ['label' => 'Dix 6 (العشر السادس)', 'fee' => 2500],
    'silka' => ['label' => 'Silka (السلكة)', 'fee' => 3000],
    'rasm' => ['label' => 'Rasm (الرسم)', 'fee' => 3000],
    'fiqh_lang' => ['label' => 'Fiqh Lang (فقه اللغة)', 'fee' => 3500]
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $branch_id = intval($_POST['branch_id'] ?? 0);
    $name_ar = trim($_POST['name_ar'] ?? '');
    $name_fr = trim($_POST['name_fr'] ?? '');
    $birth_date = $_POST['birth_date'] ?? '';
    $level = trim($_POST['level'] ?? '');
    $fee_amount = floatval($_POST['fee_amount'] ?? 0);
    $nni = trim($_POST['nni'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    // التحقق من السعة
    $branch_check = $conn->prepare("SELECT capacity, 
        (SELECT COUNT(*) FROM students WHERE branch_id = ? AND status = 'active') as current 
        FROM branches WHERE id = ?");
    $branch_check->bind_param("ii", $branch_id, $branch_id);
    $branch_check->execute();
    $branch_data = $branch_check->get_result()->fetch_assoc();

    if ($branch_data && $branch_data['current'] >= $branch_data['capacity'] && $branch_data['capacity'] > 0) {
        $error_message = 'Ce branch est complet. Veuillez choisir un autre branch.';
    } elseif (empty($name_ar) || empty($branch_id) || empty($level)) {
        $error_message = 'Veuillez remplir tous les champs obligatoires.';
    } else {
        // إنشاء الطالب مباشرة باستخدام parent_id من الجلسة
        $student_stmt = $conn->prepare("INSERT INTO students (parent_id, branch_id, name_ar, name_fr, birth_date, level, fee_amount, NNI, notes, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
        $student_stmt->bind_param("iissssdss", $parent_id, $branch_id, $name_ar, $name_fr, $birth_date, $level, $fee_amount, $nni, $notes);

        if ($student_stmt->execute()) {
            $student_id = $student_stmt->insert_id;

            $manager_stmt = $conn->prepare("SELECT phone, full_name FROM users WHERE branch_id = ? AND role = 'branch_admin' AND status = 'active' LIMIT 1");
            $manager_stmt->bind_param("i", $branch_id);
            $manager_stmt->execute();
            $manager = $manager_stmt->get_result()->fetch_assoc();

            $branch_name_stmt = $conn->prepare("SELECT name_ar FROM branches WHERE id = ?");
            $branch_name_stmt->bind_param("i", $branch_id);
            $branch_name_stmt->execute();
            $branch_name = $branch_name_stmt->get_result()->fetch_assoc()['name_ar'] ?? '';

            $success_message = [
                'student_id' => $student_id,
                'student_name' => $name_ar,
                'branch_name' => $branch_name,
                'manager_phone' => $manager['phone'] ?? '',
                'manager_name' => $manager['full_name'] ?? ''
            ];
        } else {
            $error_message = 'Erreur lors de l\'enregistrement: ' . $student_stmt->error;
        }
    }
}
?>

<div class="container py-3">
    <div class="row justify-content-center">
        <div class="col-lg-8 col-md-10">

            <!-- زر الرجوع إلى الرئيسية -->
            <div class="mb-2">
                <a href="index.php" class="btn btn-outline-secondary btn-sm">
                    <i class="fa-solid fa-arrow-left me-1"></i>Retour à l\'accueil
                </a>
            </div>

            <!-- بطاقة معلومات ولي الأمر -->
            <div class="card border-primary shadow-sm mb-3">
                <div class="card-body p-2">
                    <div class="d-flex align-items-center">
                        <div class="bg-primary bg-opacity-10 rounded-circle p-2 me-2">
                            <i class="fa-solid fa-user-shield text-primary"></i>
                        </div>
                        <div>
                            <p class="small text-muted mb-0">Connecté en tant que parent</p>
                            <p class="small fw-bold mb-0"><?php echo htmlspecialchars($parent_data['full_name']); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-success text-white py-2">
                    <h5 class="mb-0"><i class="fa-solid fa-user-plus me-2"></i>Inscription d\'un élève</h5>
                </div>
                <div class="card-body p-3">

                    <?php if (!empty($success_message)): ?>
                    <!-- رسالة النجاح الجميلة -->
                    <div class="text-center py-3">
                        <div class="success-checkmark mb-3">
                            <i class="fa-solid fa-circle-check fa-4x text-success"></i>
                        </div>
                        <h4 class="fw-bold text-success mb-2">Inscription réussie !</h4>
                        <p class="text-muted mb-4">Votre demande a été enregistrée avec succès</p>

                        <!-- بطاقة الخطوات -->
                        <div class="card border-0 shadow-sm mb-4" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                            <div class="card-body text-white p-3">
                                <h6 class="fw-bold mb-3"><i class="fa-solid fa-list-check me-2"></i>Prochaines étapes</h6>
                                <div class="row g-2">
                                    <div class="col-4">
                                        <div class="bg-white bg-opacity-25 rounded p-2">
                                            <i class="fa-solid fa-check-circle fa-2x mb-1"></i>
                                            <p class="small mb-0 fw-bold">Enregistrée</p>
                                            <p class="small mb-0 opacity-75">Demande envoyée</p>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-white bg-opacity-25 rounded p-2">
                                            <i class="fa-solid fa-phone fa-2x mb-1"></i>
                                            <p class="small mb-0 fw-bold">Contact</p>
                                            <p class="small mb-0 opacity-75">Appeler l\'admin</p>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="bg-white bg-opacity-25 rounded p-2">
                                            <i class="fa-solid fa-id-card fa-2x mb-1"></i>
                                            <p class="small mb-0 fw-bold">Complète</p>
                                            <p class="small mb-0 opacity-75">Inscription finale</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- تنبيه مهم -->
                        <div class="alert alert-warning border-0 shadow-sm mb-4">
                            <div class="d-flex align-items-center">
                                <i class="fa-solid fa-triangle-exclamation fa-2x text-warning me-3"></i>
                                <div class="text-start">
                                    <h6 class="fw-bold mb-1">Important !</h6>
                                    <p class="small mb-0">Votre inscription est <strong>enregistrée</strong> mais pas encore complète. Vous devez contacter l\'administration du branch pour finaliser votre inscription.</p>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($success_message['manager_phone'])): ?>
                        <!-- بطاقة الاتصال -->
                        <div class="card border-success shadow-sm mb-4">
                            <div class="card-header bg-success text-white py-2">
                                <h6 class="mb-0"><i class="fa-solid fa-building me-2"></i><?php echo htmlspecialchars($success_message['branch_name']); ?></h6>
                            </div>
                            <div class="card-body p-3">
                                <div class="row g-3 mb-3">
                                    <div class="col-6">
                                        <div class="d-flex align-items-center">
                                            <div class="bg-primary bg-opacity-10 rounded-circle p-2 me-2">
                                                <i class="fa-solid fa-user text-primary"></i>
                                            </div>
                                            <div class="text-start">
                                                <p class="small text-muted mb-0">Responsable</p>
                                                <p class="small fw-bold mb-0"><?php echo htmlspecialchars($success_message['manager_name']); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="d-flex align-items-center">
                                            <div class="bg-success bg-opacity-10 rounded-circle p-2 me-2">
                                                <i class="fa-brands fa-whatsapp text-success"></i>
                                            </div>
                                            <div class="text-start">
                                                <p class="small text-muted mb-0">WhatsApp</p>
                                                <p class="small fw-bold mb-0"><?php echo htmlspecialchars($success_message['manager_phone']); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-bold text-start d-block">Votre message:</label>
                                    <textarea id="whatsappMessage" class="form-control form-control-sm" rows="3">Bonjour, je viens de m\'inscrire sur Mahdhara (<?php echo htmlspecialchars($success_message['student_name']); ?>) et je souhaite finaliser mon inscription dans le branch <?php echo htmlspecialchars($success_message['branch_name']); ?>. Merci de me contacter.</textarea>
                                </div>

                                <a href="#" id="whatsappLink" target="_blank" class="btn btn-success w-100" onclick="updateWhatsAppLink()">
                                    <i class="fa-brands fa-whatsapp me-2"></i>Contacter sur WhatsApp
                                </a>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="alert alert-warning py-2 small">
                            <i class="fa-solid fa-triangle-exclamation me-1"></i>
                            Aucun responsable disponible pour ce branch. Veuillez contacter l\'administration générale.
                        </div>
                        <?php endif; ?>

                        <div class="d-flex justify-content-center gap-2">
                            <a href="index.php" class="btn btn-primary">
                                <i class="fa-solid fa-home me-1"></i>Retour à l\'accueil
                            </a>
                            <a href="register_student.php" class="btn btn-outline-success">
                                <i class="fa-solid fa-plus me-1"></i>Nouvelle inscription
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger py-2"><?php echo $error_message; ?></div>
                    <?php endif; ?>

                    <?php if (empty($success_message)): ?>
                    <form method="POST" action="" id="registerForm">

                        <!-- اختيار الفرع -->
                        <div class="mb-2">
                            <label class="form-label fw-bold small mb-1">Choisir le branch <span class="text-danger">*</span></label>
                            <div class="row g-2">
                                <?php while ($branch = $branches_result->fetch_assoc()):
                                    $capacity = intval($branch['capacity'] ?? 0);
                                    $current = intval($branch['current_students'] ?? 0);
                                    $remaining = max(0, $capacity - $current);
                                    $percentage = $capacity > 0 ? min(100, round(($current / $capacity) * 100)) : 0;
                                    $is_full = ($capacity > 0 && $remaining <= 0);
                                    $color = $percentage >= 90 ? 'bg-danger' : ($percentage >= 70 ? 'bg-warning' : 'bg-success');
                                ?>
                                <div class="col-md-6">
                                    <div class="branch-card border rounded p-2 cursor-pointer <?php echo $is_full ? 'branch-full opacity-50' : ''; ?>"
                                         data-branch-id="<?php echo $branch['id']; ?>"
                                         data-full="<?php echo $is_full ? '1' : '0'; ?>"
                                         onclick="handleBranchClick(<?php echo $branch['id']; ?>, <?php echo $is_full ? 'true' : 'false'; ?>)">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="fw-bold small"><?php echo htmlspecialchars($branch['name_ar']); ?></span>
                                            <?php if ($is_full): ?>
                                                <span class="badge bg-danger small">Complet</span>
                                            <?php else: ?>
                                                <span class="badge bg-success small"><?php echo $remaining; ?> places</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="progress" style="height: 4px;">
                                            <div class="progress-bar <?php echo $color; ?>" style="width: <?php echo $percentage; ?>%"></div>
                                        </div>
                                        <div class="d-flex justify-content-between mt-1">
                                            <small class="text-muted" style="font-size: 0.7rem;"><?php echo $current; ?>/<?php echo $capacity; ?></small>
                                            <small class="text-muted" style="font-size: 0.7rem;"><?php echo $percentage; ?>%</small>
                                        </div>
                                    </div>
                                </div>
                                <?php endwhile; ?>
                            </div>
                            <input type="hidden" name="branch_id" id="branch_id" required>
                            <div id="branchError" class="text-danger small mt-1 d-none">Veuillez sélectionner un branch.</div>
                        </div>

                        <!-- بيانات الطالب -->
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Nom en arabe <span class="text-danger">*</span></label>
                                <input type="text" name="name_ar" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Nom en français</label>
                                <input type="text" name="name_fr" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Numéro National d\'Identité</label>
                                <input type="text" name="nni" class="form-control form-control-sm" placeholder="NNI">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Date de naissance</label>
                                <input type="date" name="birth_date" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Niveau <span class="text-danger">*</span></label>
                                <select name="level" id="levelSelect" class="form-select form-select-sm" required onchange="updateFee()">
                                    <option value="" disabled selected>Choisir le niveau...</option>
                                    <?php foreach ($levels as $key => $data): ?>
                                    <option value="<?php echo $key; ?>" data-fee="<?php echo $data['fee']; ?>"><?php echo $data['label']; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Montant des frais <span class="text-muted">(auto)</span></label>
                                <div class="input-group input-group-sm">
                                    <input type="number" name="fee_amount" id="feeAmount" class="form-control" step="0.01" value="0" readonly style="background-color: #e9ecef;">
                                    <span class="input-group-text">MRU</span>
                                </div>
                                <small class="text-muted" style="font-size: 0.7rem;">Le montant est défini automatiquement selon le niveau</small>
                            </div>
                        </div>

                        <!-- ملاحظات -->
                        <div class="mb-2 mt-2">
                            <label class="form-label small mb-1">Notes / Remarques</label>
                            <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Laissez des remarques..."></textarea>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-success btn-sm">
                                <i class="fa-solid fa-paper-plane me-1"></i>S\'inscrire
                            </button>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal للفرع الممتلئ -->
<div class="modal fade" id="fullBranchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title"><i class="fa-solid fa-circle-exclamation me-2"></i>Branch complet</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Le branch <strong id="modalBranchName"></strong> est actuellement complet.</p>
                <p class="small text-muted mb-3">Vous pouvez laisser un message au responsable du branch pour être informé dès qu\'une place se libère.</p>

                <div class="mb-2">
                    <label class="form-label fw-bold small">Votre message:</label>
                    <textarea id="fullBranchMessage" class="form-control form-control-sm" rows="4">Bonjour, je suis intéressé par l\'inscription dans votre branch. Veuillez me contacter dès qu\'une place est disponible. Merci.</textarea>
                </div>

                <div class="alert alert-info py-2 small mb-0">
                    <i class="fa-solid fa-info-circle me-1"></i>
                    Responsable: <strong id="modalManagerName"></strong><br>
                    <i class="fa-solid fa-phone me-1"></i>
                    <span id="modalManagerPhone"></span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Fermer</button>
                <a href="#" id="modalWhatsAppLink" target="_blank" class="btn btn-success btn-sm" onclick="updateModalWhatsApp()">
                    <i class="fa-brands fa-whatsapp me-1"></i>Envoyer sur WhatsApp
                </a>
            </div>
        </div>
    </div>
</div>

<style>
.branch-card {
    transition: all 0.2s;
    cursor: pointer;
    background: #fff;
}
.branch-card:hover:not(.branch-full) {
    border-color: #198754 !important;
    box-shadow: 0 0 0 2px rgba(25, 135, 84, 0.2);
}
.branch-card.selected {
    border-color: #198754 !important;
    background-color: #f0fff4;
    box-shadow: 0 0 0 2px rgba(25, 135, 84, 0.3);
}
.branch-full {
    cursor: pointer;
    background-color: #f8f9fa;
    border-color: #dc3545 !important;
}
.branch-full:hover {
    background-color: #fff5f5;
    box-shadow: 0 0 0 2px rgba(220, 53, 69, 0.2);
}
.success-checkmark {
    animation: bounceIn 0.6s ease;
}
@keyframes bounceIn {
    0% { transform: scale(0); }
    50% { transform: scale(1.2); }
    100% { transform: scale(1); }
}
</style>

<script>
// بيانات الفروع من PHP
var branchesData = <?php echo json_encode($branches_js); ?>;
var currentBranchId = null;

// تحديث المبلغ تلقائياً
function updateFee() {
    var select = document.getElementById('levelSelect');
    var option = select.options[select.selectedIndex];
    var fee = option.getAttribute('data-fee');
    if (fee) {
        document.getElementById('feeAmount').value = fee;
    }
}

function handleBranchClick(branchId, isFull) {
    if (isFull) {
        currentBranchId = branchId;
        var branch = branchesData[branchId];
        document.getElementById('modalBranchName').textContent = branch.name_ar;
        document.getElementById('modalManagerName').textContent = branch.manager_name || 'Non disponible';
        document.getElementById('modalManagerPhone').textContent = branch.manager_phone || 'Non disponible';

        var modal = new bootstrap.Modal(document.getElementById('fullBranchModal'));
        modal.show();
    } else {
        selectBranch(branchId);
    }
    return false;
}

function selectBranch(branchId) {
    document.getElementById('branch_id').value = branchId;
    document.querySelectorAll('.branch-card').forEach(card => {
        card.classList.remove('selected');
    });
    event.currentTarget.classList.add('selected');
    document.getElementById('branchError').classList.add('d-none');
    return false;
}

function updateModalWhatsApp() {
    if (!currentBranchId) return;
    var branch = branchesData[currentBranchId];
    var phone = branch.manager_phone ? branch.manager_phone.replace(/[^0-9]/g, '') : '';
    var message = document.getElementById('fullBranchMessage').value;
    if (phone) {
        document.getElementById('modalWhatsAppLink').href = 'https://wa.me/' + phone + '?text=' + encodeURIComponent(message);
    } else {
        alert('Numéro WhatsApp non disponible pour ce branch.');
        event.preventDefault();
    }
}

function updateWhatsAppLink() {
    var phone = '<?php echo preg_replace("/[^0-9]/", "", $success_message['manager_phone'] ?? ""); ?>';
    var message = document.getElementById('whatsappMessage').value;
    document.getElementById('whatsappLink').href = 'https://wa.me/' + phone + '?text=' + encodeURIComponent(message);
}

document.getElementById('registerForm').addEventListener('submit', function(e) {
    if (!document.getElementById('branch_id').value) {
        e.preventDefault();
        document.getElementById('branchError').classList.remove('d-none');
        return false;
    }
});
</script>

<?php
require_once 'footer.php';
ob_end_flush();
?>