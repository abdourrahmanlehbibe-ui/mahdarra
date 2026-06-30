<?php
/**
 * لوحة تحكم المدير العام (Super Admin Dashboard)
 * CRUD كامل للفروع والمدراء مع DataTables و Modals
 */
ob_start();

require_once 'header.php';

// حماية الصفحة
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'super_admin') {
    header("Location: index.php");
    exit;
}

// نظام رسائل Flash
function setFlash($type, $message) {
    $_SESSION['flash'] = array('type' => $type, 'message' => $message);
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ============================================
// معالجة POST Requests
// ============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // ════════════════════════════════════════
    // أ. إدارة الفروع (Branches)
    // ════════════════════════════════════════

    // إضافة فرع جديد
    if (isset($_POST['add_branch'])) {
        $name_ar = trim($_POST['name_ar'] ?? '');
        $name_fr = trim($_POST['name_fr'] ?? '');
        $capacity = intval($_POST['capacity'] ?? 0);

        if (empty($name_ar) || empty($name_fr) || $capacity <= 0) {
            setFlash('danger', 'Veuillez remplir tous les champs avec une capacité valide.');
        } else {
            try {
                $check = $pdo->prepare("SELECT id FROM branches WHERE name_ar = ? OR name_fr = ?");
                $check->execute([$name_ar, $name_fr]);

                if ($check->rowCount() > 0) {
                    setFlash('danger', 'Cette branche existe déjà.');
                } else {
                    $stmt = $pdo->prepare("INSERT INTO branches (name_ar, name_fr, capacity) VALUES (?, ?, ?)");
                    $stmt->execute([$name_ar, $name_fr, $capacity]);
                    setFlash('success', 'La nouvelle branche a été créée avec succès.');
                }
            } catch (PDOException $e) {
                setFlash('danger', 'Erreur: ' . $e->getMessage());
            }
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // تعديل فرع
    if (isset($_POST['edit_branch'])) {
        $branch_id = intval($_POST['branch_id'] ?? 0);
        $name_ar = trim($_POST['edit_name_ar'] ?? '');
        $name_fr = trim($_POST['edit_name_fr'] ?? '');
        $capacity = intval($_POST['edit_capacity'] ?? 0);

        if ($branch_id > 0 && !empty($name_ar) && !empty($name_fr) && $capacity > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE branches SET name_ar = ?, name_fr = ?, capacity = ? WHERE id = ?");
                $stmt->execute([$name_ar, $name_fr, $capacity, $branch_id]);
                setFlash('success', 'La branche a été modifiée avec succès.');
            } catch (PDOException $e) {
                setFlash('danger', 'Erreur: ' . $e->getMessage());
            }
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // حذف فرع
    if (isset($_POST['delete_branch'])) {
        $branch_id = intval($_POST['branch_id'] ?? 0);

        if ($branch_id > 0) {
            try {
                $pdo->prepare("DELETE FROM users WHERE branch_id = ? AND role = 'branch_admin'")->execute([$branch_id]);
                $pdo->prepare("DELETE FROM teachers WHERE branch_id = ?")->execute([$branch_id]);
                $stmt = $pdo->prepare("DELETE FROM branches WHERE id = ?");
                $stmt->execute([$branch_id]);
                setFlash('success', 'La branche a été supprimée avec succès.');
            } catch (PDOException $e) {
                setFlash('danger', 'Erreur: ' . $e->getMessage());
            }
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // ════════════════════════════════════════
    // ب. إدارة المدراء (Branch Managers)
    // ════════════════════════════════════════

    // إنشاء مدير فرع
    if (isset($_POST['add_manager'])) {
        $full_name = trim($_POST['full_name'] ?? '');
        $email = str_replace(' ', '', trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');
        $nni = trim($_POST['nni'] ?? '');
        $birth_date = $_POST['birth_date'] ?? null;
        $address = trim($_POST['address'] ?? '');
        $gender = $_POST['gender'] ?? 'male';
        $salary = floatval($_POST['salary'] ?? 0);
        $password = $_POST['password'] ?? '';
        $branch_id = intval($_POST['branch_id'] ?? 0);

        if (empty($full_name) || empty($email) || empty($password) || empty($branch_id)) {
            setFlash('danger', 'Veuillez remplir les champs obligatoires (nom, email, mot de passe, branche).');
        } elseif (strlen($password) < 6) {
            setFlash('danger', 'Le mot de passe doit contenir au moins 6 caractères.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            setFlash('danger', 'Adresse email invalide.');
        } else {
            try {
                $check_email = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $check_email->execute([$email]);
                if ($check_email->rowCount() > 0) {
                    setFlash('danger', 'Cet email est déjà utilisé.');
                } else {
                    if (!empty($nni)) {
                        $check_nni = $pdo->prepare("SELECT id FROM users WHERE nni = ?");
                        $check_nni->execute([$nni]);
                        if ($check_nni->rowCount() > 0) {
                            setFlash('danger', 'Ce NNI est déjà utilisé.');
                            header("Location: " . $_SERVER['PHP_SELF']);
                            exit();
                        }
                    }
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("INSERT INTO users (full_name, email, phone, nni, birth_date, address, gender, salary, password, role, branch_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'branch_admin', ?, NOW())");
                    $stmt->execute([$full_name, $email, $phone, $nni, $birth_date, $address, $gender, $salary, $hashed_password, $branch_id]);
                    setFlash('success', 'Le gestionnaire a été créé avec succès.');
                }
            } catch (PDOException $e) {
                setFlash('danger', 'Erreur: ' . $e->getMessage());
            }
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // تعديل مدير
    if (isset($_POST['edit_manager'])) {
        $manager_id = intval($_POST['manager_id'] ?? 0);
        $full_name = trim($_POST['edit_full_name'] ?? '');
        $email = str_replace(' ', '', trim($_POST['edit_email'] ?? ''));
        $phone = trim($_POST['edit_phone'] ?? '');
        $nni = trim($_POST['edit_nni'] ?? '');
        $birth_date = $_POST['edit_birth_date'] ?? null;
        $address = trim($_POST['edit_address'] ?? '');
        $gender = $_POST['edit_gender'] ?? 'male';
        $salary = floatval($_POST['edit_salary'] ?? 0);
        $status = $_POST['edit_status'] ?? 'active';
        $branch_id = intval($_POST['edit_branch_id'] ?? 0);
        $new_password = $_POST['edit_password'] ?? '';

        if ($manager_id > 0 && !empty($full_name) && !empty($email) && $branch_id > 0) {
            try {
                $fields = "full_name = ?, email = ?, phone = ?, nni = ?, birth_date = ?, address = ?, gender = ?, salary = ?, status = ?, branch_id = ?";
                $params = [$full_name, $email, $phone, $nni, $birth_date, $address, $gender, $salary, $status, $branch_id];

                if (!empty($new_password) && strlen($new_password) >= 6) {
                    $fields .= ", password = ?";
                    $params[] = password_hash($new_password, PASSWORD_DEFAULT);
                }
                $params[] = $manager_id;
                $stmt = $pdo->prepare("UPDATE users SET $fields WHERE id = ?");
                $stmt->execute($params);
                setFlash('success', 'Le gestionnaire a été modifié avec succès.');
            } catch (PDOException $e) {
                setFlash('danger', 'Erreur: ' . $e->getMessage());
            }
        } else {
            setFlash('danger', 'Données invalides.');
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }

    // حذف مدير
    if (isset($_POST['delete_manager'])) {
        $manager_id = intval($_POST['manager_id'] ?? 0);

        if ($manager_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'branch_admin'");
                $stmt->execute([$manager_id]);
                setFlash('success', 'Le gestionnaire a été supprimé avec succès.');
            } catch (PDOException $e) {
                setFlash('danger', 'Erreur: ' . $e->getMessage());
            }
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
}

// ============================================
// جلب البيانات
// ============================================

// جلب الفروع مع السعة والإحصائيات
$branches = [];
try {
    $branches_stmt = $pdo->query("
        SELECT b.*, 
               (SELECT COUNT(*) FROM students WHERE branch_id = b.id AND status = 'active') as total_students,
               (SELECT COUNT(*) FROM users WHERE branch_id = b.id AND role = 'branch_admin') as total_managers,
               (SELECT COUNT(*) FROM teachers WHERE branch_id = b.id AND status = 'active') as total_teachers
        FROM branches b ORDER BY b.id DESC
    ");
    $branches = $branches_stmt->fetchAll();
} catch (PDOException $e) {
    setFlash('danger', 'Erreur de chargement des branches.');
}

// جلب المدراء (كل البيانات الكاملة)
$managers = [];
try {
    $managers_stmt = $pdo->query("
        SELECT u.*, b.name_ar as branch_name_ar, b.name_fr as branch_name_fr
        FROM users u 
        LEFT JOIN branches b ON u.branch_id = b.id 
        WHERE u.role = 'branch_admin' 
        ORDER BY u.id DESC
    ");
    $managers = $managers_stmt->fetchAll();
} catch (PDOException $e) {
    setFlash('danger', 'Erreur de chargement des gestionnaires.');
}

// قائمة الفروع للـ Select
$branches_list = [];
try {
    $branches_list = $pdo->query("SELECT id, name_ar, name_fr, capacity FROM branches ORDER BY name_ar")->fetchAll();
} catch (PDOException $e) {
    // ignore
}

$flash = getFlash();
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">

<style>
    :root {
        --primary-color: #1a5f3c;
        --primary-light: #2d8a5e;
        --primary-dark: #0d3d26;
        --accent-gold: #c9a84c;
        --accent-gold-light: #e0c878;
    }

    .card-custom {
        border: none;
        border-radius: 14px;
        box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        background: #fff;
        overflow: hidden;
    }

    .card-header-custom {
        background: linear-gradient(135deg, var(--primary-dark), var(--primary-color));
        color: #fff;
        padding: 1.2rem 1.5rem;
        border: none;
    }

    .card-header-custom h5 {
        margin: 0;
        font-weight: 700;
        font-size: 1.1rem;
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

    .dataTables_wrapper .dataTables_paginate .paginate_button.current {
        background: var(--primary-color) !important;
        color: #fff !important;
        border: none !important;
        border-radius: 6px;
    }

    .dataTables_wrapper .dataTables_paginate .paginate_button:hover {
        background: var(--primary-light) !important;
        color: #fff !important;
        border: none !important;
    }

    .modal-header {
        background: linear-gradient(135deg, var(--primary-dark), var(--primary-color));
        color: #fff;
        border: none;
    }

    .modal-header .btn-close {
        filter: invert(1);
    }

    .stats-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 0.3rem 0.8rem;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 600;
    }

    .stats-badge.students {
        background: rgba(13, 110, 253, 0.1);
        color: #0d6efd;
    }

    .stats-badge.managers {
        background: rgba(201, 168, 76, 0.15);
        color: var(--accent-gold);
    }

    .stats-badge.teachers {
        background: rgba(25, 135, 84, 0.1);
        color: #198754;
    }

    .capacity-bar {
        height: 6px;
        border-radius: 3px;
        background: #e9ecef;
        overflow: hidden;
        margin-top: 4px;
    }

    .capacity-bar-fill {
        height: 100%;
        border-radius: 3px;
        transition: width 0.3s ease;
    }

    .capacity-bar-fill.low { background: #198754; }
    .capacity-bar-fill.medium { background: #ffc107; }
    .capacity-bar-fill.high { background: #dc3545; }

    .branch-name {
        font-weight: 600;
        color: var(--primary-dark);
    }

    .branch-name-fr {
        font-size: 0.75rem;
        color: #6c757d;
    }

    .manager-avatar {
        width: 32px;
        height: 32px;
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

    .table > :not(caption) > * > * {
        padding: 0.5rem 0.75rem;
        vertical-align: middle;
        font-size: 0.85rem;
    }

    .form-section {
        background: #fff;
        border-radius: 14px;
        padding: 1.5rem;
        box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        margin-bottom: 1.5rem;
    }

    .form-section h6 {
        color: var(--primary-dark);
        font-weight: 700;
        margin-bottom: 1rem;
        padding-bottom: 0.5rem;
        border-bottom: 2px solid var(--accent-gold);
        display: inline-block;
    }

    .nav-tabs-custom {
        border-bottom: 2px solid #e9ecef;
        margin-bottom: 1.5rem;
    }

    .nav-tabs-custom .nav-link {
        border: none;
        color: #6c757d;
        font-weight: 600;
        padding: 0.75rem 1.5rem;
        border-bottom: 3px solid transparent;
        transition: all 0.2s;
    }

    .nav-tabs-custom .nav-link:hover {
        color: var(--primary-color);
        border-bottom-color: var(--primary-light);
    }

    .nav-tabs-custom .nav-link.active {
        color: var(--primary-color);
        border-bottom-color: var(--primary-color);
        background: none;
    }

    .status-badge {
        padding: 0.25rem 0.6rem;
        border-radius: 20px;
        font-size: 0.7rem;
        font-weight: 600;
    }

    .status-active {
        background: rgba(25, 135, 84, 0.1);
        color: #198754;
    }

    .status-inactive {
        background: rgba(108, 117, 125, 0.1);
        color: #6c757d;
    }

    .table-responsive {
        overflow-x: auto;
    }

    .dataTables_wrapper .dataTables_filter input {
        border-radius: 8px;
        border: 1px solid #ced4da;
        padding: 0.25rem 0.75rem;
    }
</style>

<div class="container-fluid px-4 py-4">

    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-dark mb-1">
                <i class="fa-solid fa-screwdriver-wrench text-danger me-2"></i>
                Administration Supérieure
            </h2>
            <p class="text-muted small mb-0">
                Gestion complète des branches et gestionnaires
            </p>
        </div>
        <a href="index.php" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-bold" style="border-radius: 8px;">
            <i class="fa-solid fa-house me-1"></i> Accueil
        </a>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?php echo $flash['type']; ?> border-0 small rounded-3 mb-4 alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($flash['message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Navigation Tabs -->
    <ul class="nav nav-tabs nav-tabs-custom" id="adminTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="branches-tab" data-bs-toggle="tab" data-bs-target="#branches-panel" type="button">
                <i class="fa-solid fa-mosque me-2"></i>Branches
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="managers-tab" data-bs-toggle="tab" data-bs-target="#managers-panel" type="button">
                <i class="fa-solid fa-user-shield me-2"></i>Gestionnaires
            </button>
        </li>
    </ul>

    <div class="tab-content" id="adminTabContent">

        <!-- ════════════════════════════════════════ -->
        <!-- تبويب الفروع -->
        <!-- ════════════════════════════════════════ -->
        <div class="tab-pane fade show active" id="branches-panel" role="tabpanel">
            <div class="row g-4">

                <!-- Form: Add Branch -->
                <div class="col-lg-4">
                    <div class="form-section">
                        <h6><i class="fa-solid fa-plus-circle me-2 text-primary"></i>Ajouter une Branche</h6>
                        <form action="super_dashboard.php" method="POST" novalidate>
                            <div class="mb-2">
                                <label class="form-label small fw-bold text-secondary">Nom (AR) <span class="text-danger">*</span></label>
                                <input type="text" name="name_ar" class="form-control form-control-sm" required placeholder="مثال: فرع نواكشوط">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-bold text-secondary">Nom (FR) <span class="text-danger">*</span></label>
                                <input type="text" name="name_fr" class="form-control form-control-sm" required placeholder="Ex: Branche de Nouakchott">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-secondary">Capacité max. <span class="text-danger">*</span></label>
                                <input type="number" name="capacity" class="form-control form-control-sm" required min="1" placeholder="Ex: 50">
                                <div class="form-text small">Nombre maximum d'élèves</div>
                            </div>
                            <button type="submit" name="add_branch" class="btn btn-primary w-100 fw-bold btn-sm">
                                <i class="fa-solid fa-folder-plus me-1"></i> Créer la branche
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Table: Branches -->
                <div class="col-lg-8">
                    <div class="card-custom">
                        <div class="card-header-custom d-flex justify-content-between align-items-center">
                            <h5><i class="fa-solid fa-mosque me-2"></i>Liste des Branches</h5>
                            <span class="badge bg-white text-dark"><?php echo count($branches); ?> branche(s)</span>
                        </div>
                        <div class="p-3">
                            <div class="table-responsive">
                                <table id="branchesTable" class="table table-hover align-middle" style="width:100%">
                                    <thead class="table-light">
                                        <tr>
                                            <th>ID</th>
                                            <th>Nom</th>
                                            <th class="text-center">Capacité</th>
                                            <th class="text-center">Stats</th>
                                            <th class="text-center">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($branches as $branch):
                                            $capacityPercent = $branch['capacity'] > 0 ? round(($branch['total_students'] / $branch['capacity']) * 100, 1) : 0;
                                            $barClass = $capacityPercent < 50 ? 'low' : ($capacityPercent < 80 ? 'medium' : 'high');
                                        ?>
                                            <tr>
                                                <td class="small text-muted">#<?php echo $branch['id']; ?></td>
                                                <td>
                                                    <div class="branch-name"><?php echo htmlspecialchars($branch['name_ar']); ?></div>
                                                    <div class="branch-name-fr"><?php echo htmlspecialchars($branch['name_fr']); ?></div>
                                                </td>
                                                <td class="text-center">
                                                    <span class="stats-badge capacity">
                                                        <i class="fa-solid fa-users"></i>
                                                        <?php echo intval($branch['total_students']); ?> / <?php echo intval($branch['capacity']); ?>
                                                    </span>
                                                    <div class="capacity-bar">
                                                        <div class="capacity-bar-fill <?php echo $barClass; ?>" style="width: <?php echo min($capacityPercent, 100); ?>%"></div>
                                                    </div>
                                                    <small class="text-muted"><?php echo $capacityPercent; ?>%</small>
                                                </td>
                                                <td class="text-center">
                                                    <span class="stats-badge students me-1" title="Élèves">
                                                        <i class="fa-solid fa-user-graduate"></i> <?php echo intval($branch['total_students']); ?>
                                                    </span>
                                                    <span class="stats-badge managers me-1" title="Gestionnaires">
                                                        <i class="fa-solid fa-user-tie"></i> <?php echo intval($branch['total_managers']); ?>
                                                    </span>
                                                    <span class="stats-badge teachers" title="Cheikhs">
                                                        <i class="fa-solid fa-book-quran"></i> <?php echo intval($branch['total_teachers']); ?>
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <button type="button" class="btn-action btn-edit me-1" 
                                                        data-bs-toggle="modal" data-bs-target="#editBranchModal"
                                                        data-id="<?php echo $branch['id']; ?>"
                                                        data-name-ar="<?php echo htmlspecialchars($branch['name_ar']); ?>"
                                                        data-name-fr="<?php echo htmlspecialchars($branch['name_fr']); ?>"
                                                        data-capacity="<?php echo intval($branch['capacity']); ?>">
                                                        <i class="fa-solid fa-pen"></i>
                                                    </button>
                                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Supprimer cette branche? Tous les gestionnaires et cheikhs associés seront supprimés.');">
                                                        <input type="hidden" name="branch_id" value="<?php echo $branch['id']; ?>">
                                                        <button type="submit" name="delete_branch" class="btn-action btn-delete">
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
                </div>

            </div>
        </div>

        <!-- ════════════════════════════════════════ -->
        <!-- تبويب المدراء -->
        <!-- ════════════════════════════════════════ -->
        <div class="tab-pane fade" id="managers-panel" role="tabpanel">
            <div class="row g-4">

                <!-- Form: Add Manager -->
                <div class="col-lg-4">
                    <div class="form-section">
                        <h6><i class="fa-solid fa-user-plus me-2 text-danger"></i>Assigner un Manager</h6>
                        <form action="super_dashboard.php" method="POST" novalidate>
                            <div class="mb-2">
                                <label class="form-label small fw-bold text-secondary">Nom Complet <span class="text-danger">*</span></label>
                                <input type="text" name="full_name" class="form-control form-control-sm" required placeholder="Cheikh Ahmed">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-bold text-secondary">Email <span class="text-danger">*</span></label>
                                <input type="email" name="email" class="form-control form-control-sm" required placeholder="email@domain.com">
                            </div>
                            <div class="row mb-2">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-secondary">Téléphone</label>
                                    <input type="text" name="phone" class="form-control form-control-sm" placeholder="+222...">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-secondary">NNI</label>
                                    <input type="text" name="nni" class="form-control form-control-sm" placeholder="1234567890" maxlength="20">
                                </div>
                            </div>
                            <div class="row mb-2">
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-secondary">Date de naissance</label>
                                    <input type="date" name="birth_date" class="form-control form-control-sm">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small fw-bold text-secondary">Genre</label>
                                    <select name="gender" class="form-select form-select-sm">
                                        <option value="male">Homme</option>
                                        <option value="female">Femme</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-bold text-secondary">Adresse</label>
                                <textarea name="address" class="form-control form-control-sm" rows="1" placeholder="Adresse..."></textarea>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-bold text-secondary">Salaire (MRU)</label>
                                <input type="number" name="salary" class="form-control form-control-sm" step="0.01" value="0.00">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-bold text-secondary">Mot de passe <span class="text-danger">*</span></label>
                                <input type="password" name="password" class="form-control form-control-sm" required placeholder="Min. 6 caractères" minlength="6">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-secondary">Branche <span class="text-danger">*</span></label>
                                <select name="branch_id" class="form-select form-select-sm" required>
                                    <option value="">Choisir...</option>
                                    <?php foreach ($branches_list as $b): ?>
                                        <option value="<?php echo intval($b['id']); ?>"><?php echo htmlspecialchars($b['name_ar']); ?> (<?php echo $b['capacity']; ?> places)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" name="add_manager" class="btn btn-danger w-100 fw-bold btn-sm">
                                <i class="fa-solid fa-user-check me-1"></i> Créer et assigner
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Table: Managers -->
                <div class="col-lg-8">
                    <div class="card-custom">
                        <div class="card-header-custom d-flex justify-content-between align-items-center">
                            <h5><i class="fa-solid fa-user-shield me-2"></i>Liste des Gestionnaires</h5>
                            <span class="badge bg-white text-dark"><?php echo count($managers); ?> gestionnaire(s)</span>
                        </div>
                        <div class="p-3">
                            <div class="table-responsive">
                                <table id="managersTable" class="table table-hover align-middle" style="width:100%">
                                    <thead class="table-light">
                                        <tr>
                                            <th>ID</th>
                                            <th>Nom complet</th>
                                            <th>Email</th>
                                            <th>Téléphone</th>
                                            <th>NNI</th>
                                            <th>Né le</th>
                                            <th>Adresse</th>
                                            <th>Genre</th>
                                            <th>Salaire</th>
                                            <th>Statut</th>
                                            <th>Branche</th>
                                            <th class="text-center">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($managers as $manager): ?>
                                            <tr>
                                                <td class="small text-muted">#<?php echo $manager['id']; ?></td>
                                                <td>
                                                    <span class="manager-avatar"><?php echo strtoupper(mb_substr($manager['full_name'], 0, 1)); ?></span>
                                                    <?php echo htmlspecialchars($manager['full_name']); ?>
                                                </td>
                                                <td class="small"><?php echo htmlspecialchars($manager['email']); ?></td>
                                                <td class="small"><?php echo htmlspecialchars($manager['phone'] ?? '-'); ?></td>
                                                <td class="small"><?php echo htmlspecialchars($manager['nni'] ?? '-'); ?></td>
                                                <td class="small"><?php echo $manager['birth_date'] ? date('d/m/Y', strtotime($manager['birth_date'])) : '-'; ?></td>
                                                <td class="small"><?php echo htmlspecialchars($manager['address'] ?? '-'); ?></td>
                                                <td class="small"><?php echo $manager['gender'] === 'female' ? 'Femme' : 'Homme'; ?></td>
                                                <td class="small text-end"><?php echo number_format($manager['salary'], 2, ',', ' '); ?> MRU</td>
                                                <td>
                                                    <span class="status-badge <?php echo $manager['status'] === 'active' ? 'status-active' : 'status-inactive'; ?>">
                                                        <?php echo $manager['status'] === 'active' ? 'Actif' : 'Inactif'; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-success bg-opacity-10 text-success">
                                                        <i class="fa-solid fa-mosque me-1"></i>
                                                        <?php echo htmlspecialchars($manager['branch_name_ar'] ?? 'N/A'); ?>
                                                    </span>
                                                </td>
                                                <td class="text-center">
                                                    <button type="button" class="btn-action btn-edit me-1"
                                                        data-bs-toggle="modal" data-bs-target="#editManagerModal"
                                                        data-id="<?php echo $manager['id']; ?>"
                                                        data-fullname="<?php echo htmlspecialchars($manager['full_name']); ?>"
                                                        data-email="<?php echo htmlspecialchars($manager['email']); ?>"
                                                        data-phone="<?php echo htmlspecialchars($manager['phone'] ?? ''); ?>"
                                                        data-nni="<?php echo htmlspecialchars($manager['nni'] ?? ''); ?>"
                                                        data-birth-date="<?php echo $manager['birth_date'] ?? ''; ?>"
                                                        data-address="<?php echo htmlspecialchars($manager['address'] ?? ''); ?>"
                                                        data-gender="<?php echo $manager['gender']; ?>"
                                                        data-salary="<?php echo $manager['salary']; ?>"
                                                        data-status="<?php echo $manager['status']; ?>"
                                                        data-branch="<?php echo $manager['branch_id']; ?>">
                                                        <i class="fa-solid fa-pen"></i>
                                                    </button>
                                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Supprimer ce gestionnaire?');">
                                                        <input type="hidden" name="manager_id" value="<?php echo $manager['id']; ?>">
                                                        <button type="submit" name="delete_manager" class="btn-action btn-delete">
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
                </div>

            </div>
        </div>
    </div>

    <!-- ════════════════════════════════════════ -->
    <!-- MODALS -->
    <!-- ════════════════════════════════════════ -->

    <!-- Modal: Edit Branch -->
    <div class="modal fade" id="editBranchModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fa-solid fa-pen me-2"></i>Modifier la Branche</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="super_dashboard.php" method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="branch_id" id="editBranchId">
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Nom (AR)</label>
                            <input type="text" name="edit_name_ar" id="editBranchNameAr" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Nom (FR)</label>
                            <input type="text" name="edit_name_fr" id="editBranchNameFr" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Capacité maximale</label>
                            <input type="number" name="edit_capacity" id="editBranchCapacity" class="form-control" required min="1">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" name="edit_branch" class="btn btn-primary btn-sm">
                            <i class="fa-solid fa-save me-1"></i>Enregistrer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Edit Manager (données complètes) -->
    <div class="modal fade" id="editManagerModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fa-solid fa-pen me-2"></i>Modifier le Gestionnaire</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="super_dashboard.php" method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="manager_id" id="editManagerId">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Nom Complet</label>
                                <input type="text" name="edit_full_name" id="editManagerFullName" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Email</label>
                                <input type="email" name="edit_email" id="editManagerEmail" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Téléphone</label>
                                <input type="text" name="edit_phone" id="editManagerPhone" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">NNI</label>
                                <input type="text" name="edit_nni" id="editManagerNni" class="form-control" maxlength="20">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Date de naissance</label>
                                <input type="date" name="edit_birth_date" id="editManagerBirthDate" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Genre</label>
                                <select name="edit_gender" id="editManagerGender" class="form-select">
                                    <option value="male">Homme</option>
                                    <option value="female">Femme</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-bold small">Adresse</label>
                                <textarea name="edit_address" id="editManagerAddress" class="form-control" rows="2"></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Salaire (MRU)</label>
                                <input type="number" name="edit_salary" id="editManagerSalary" class="form-control" step="0.01">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Statut</label>
                                <select name="edit_status" id="editManagerStatus" class="form-select">
                                    <option value="active">Actif</option>
                                    <option value="inactive">Inactif</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Branche</label>
                                <select name="edit_branch_id" id="editManagerBranch" class="form-select" required>
                                    <?php foreach ($branches_list as $b): ?>
                                        <option value="<?php echo intval($b['id']); ?>"><?php echo htmlspecialchars($b['name_ar']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small">Nouveau mot de passe <small class="text-muted">(laisser vide pour ne pas changer)</small></label>
                                <input type="password" name="edit_password" class="form-control" placeholder="Min. 6 caractères" minlength="6">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" name="edit_manager" class="btn btn-primary btn-sm">
                            <i class="fa-solid fa-save me-1"></i>Enregistrer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>

<script>
$(document).ready(function() {
    // Initialize DataTables
    $('#branchesTable').DataTable({
        responsive: true,
        language: { url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/fr-FR.json' },
        pageLength: 10,
        order: [[0, 'desc']]
    });

    $('#managersTable').DataTable({
        responsive: true,
        language: { url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/fr-FR.json' },
        pageLength: 10,
        order: [[0, 'desc']],
        columnDefs: [
            { responsivePriority: 1, targets: [0, 1, 10] }, // ID, Nom, Branche prioritaires
            { responsivePriority: 2, targets: [2, 3, 4, 5] }
        ]
    });

    // Edit Branch Modal
    $('#editBranchModal').on('show.bs.modal', function(event) {
        var button = $(event.relatedTarget);
        $('#editBranchId').val(button.data('id'));
        $('#editBranchNameAr').val(button.data('name-ar'));
        $('#editBranchNameFr').val(button.data('name-fr'));
        $('#editBranchCapacity').val(button.data('capacity'));
    });

    // Edit Manager Modal - remplissage complet
    $('#editManagerModal').on('show.bs.modal', function(event) {
        var button = $(event.relatedTarget);
        $('#editManagerId').val(button.data('id'));
        $('#editManagerFullName').val(button.data('fullname'));
        $('#editManagerEmail').val(button.data('email'));
        $('#editManagerPhone').val(button.data('phone'));
        $('#editManagerNni').val(button.data('nni'));
        $('#editManagerBirthDate').val(button.data('birth-date'));
        $('#editManagerAddress').val(button.data('address'));
        $('#editManagerGender').val(button.data('gender'));
        $('#editManagerSalary').val(button.data('salary'));
        $('#editManagerStatus').val(button.data('status'));
        $('#editManagerBranch').val(button.data('branch'));
    });
});
</script>

<?php
require_once 'footer.php';
?>