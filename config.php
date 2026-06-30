<?php
/**
 * Configuration - محظرة التقوى
 * دعم متزامن لكل من PDO و MySQLi
 * مع تحسينات لضمان تعريف المتغيرات في كل الملفات
 */

// ✅ بدء تخزين المخرجات (لمنع مشاكل Headers)
if (!ob_get_level()) {
    ob_start();
}

// بدء الجلسة
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// إعدادات قاعدة البيانات
$host = 'localhost';
$dbname = 'mahdhara_db';
$username = 'root';
$password = '';

// ==========================================
// 1. الاتصال باستخدام PDO (للأنظمة القديمة)
// ==========================================
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Connection failed (PDO): " . $e->getMessage());
}

// ==========================================
// 2. الاتصال باستخدام MySQLi (لـ active_students.php وغيره)
// ==========================================
$conn = new mysqli($host, $username, $password, $dbname);

// التحقق من نجاح الاتصال
if ($conn->connect_error) {
    die("Connection failed (MySQLi): " . $conn->connect_error);
}

// تعيين الترميز لدعم العربية
$conn->set_charset("utf8mb4");

// ==========================================
// إعدادات اللغة والترجمة
// ==========================================
if (!isset($_SESSION['lang'])) {
    $_SESSION['lang'] = 'ar';
}

function getDirection() {
    return ($_SESSION['lang'] == 'ar') ? 'rtl' : 'ltr';
}

function __($ar, $fr) {
    return ($_SESSION['lang'] == 'ar') ? $ar : $fr;
}

// أسماء المنصة
define('MAHDHARA_NAME_AR', 'محظرة التقوى');
define('MAHDHARA_NAME_FR', 'Mahdhara At-Taqwa');

// ==========================================
// 3. جعل المتغيرات متاحة في النطاق العام (للملفات التي لا تستدعي config.php مباشرة)
// ==========================================
$GLOBALS['conn'] = $conn;
$GLOBALS['pdo'] = $pdo;
?>