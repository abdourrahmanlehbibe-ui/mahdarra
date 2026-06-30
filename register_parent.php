<?php
// 1. تضمين ملف الرأس والاتصال بقاعدة البيانات
require_once 'header.php';

// متغيرات لتخزين رسائل الخطأ أو النجاح
$error = '';
$success = '';

// 2. معالجة البيانات عند إرسال النموذج (POST)
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($full_name) || empty($email) || empty($phone) || empty($password)) {
        $error = __('يرجى ملء جميع الحقول المطلوبة.', 'Veuillez remplir tous les champs obligatoires.');
    } elseif ($password !== $confirm_password) {
        $error = __('كلمتا المرور غير متطابقتين.', 'Les mots de passe ne correspondent pas.');
    } else {
        try {
            $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();
            if ($check->num_rows > 0) {
                $error = __('هذا البريد الإلكتروني مستخدم بالفعل.', 'Cet e-mail est déjà utilisé.');
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (full_name, email, phone, password, role, branch_id) VALUES (?, ?, ?, ?, 'parent', NULL)");
                $stmt->bind_param("ssss", $full_name, $email, $phone, $hashed_password);
                if ($stmt->execute()) {
                    $success = __('تم إنشاء الحساب بنجاح! يمكنك الآن تسجيل الدخول.', 'Compte créé avec succès! Vous pouvez maintenant vous connecter.');
                } else {
                    $error = __('حدث خطأ أثناء التسجيل، يرجى المحاولة لاحقاً.', 'Une erreur est survenue lors de l\'inscription.');
                }
                $stmt->close();
            }
            $check->close();
        } catch (Exception $e) {
            $error = __('حدث خطأ أثناء التسجيل، يرجى المحاولة لاحقاً.', 'Une erreur est survenue lors de l\'inscription.');
        }
    }
}
?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card shadow-sm border-0 my-4">
            <div class="card-body p-4">
                <h3 class="card-title text-center mb-4 font-weight-bold">
                    <?php echo __('إنشاء حساب ولي أمر جديد', 'Créer un compte parent'); ?>
                </h3>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger text-center"><?php echo $error; ?></div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success text-center">
                        <?php echo $success; ?>
                        <div class="mt-2">
                            <a href="login.php" class="btn btn-sm btn-primary"><?php echo __('تسجيل الدخول', 'Se connecter'); ?></a>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (empty($success)): ?>
                <form action="register_parent.php" method="POST">
                    <div class="mb-3">
                        <label class="form-label"><?php echo __('الاسم الكامل', 'Nom complet'); ?> <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" class="form-control" value="<?php echo isset($full_name) ? htmlspecialchars($full_name) : ''; ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?php echo __('البريد الإلكتروني', 'Adresse e-mail'); ?> <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?php echo __('رقم الهاتف', 'Numéro de téléphone'); ?> <span class="text-danger">*</span></label>
                        <input type="tel" name="phone" class="form-control" value="<?php echo isset($phone) ? htmlspecialchars($phone) : ''; ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?php echo __('كلمة المرور', 'Mot de passe'); ?> <span class="text-danger">*</span></label>
                        <input type="password" name="password" class="form-control" required>
                    </div>

                    <div class="mb-4">
                        <label class="form-label"><?php echo __('تأكيد كلمة المرور', 'Confirmer le mot de passe'); ?> <span class="text-danger">*</span></label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-success p-2 font-weight-bold">
                            <?php echo __('تسجيل الحساب', 'S\'inscrire'); ?>
                        </button>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once 'footer.php'; ?>