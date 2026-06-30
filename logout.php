<?php
// بدء الجلسة للوصول إليها وتدميرها
session_start();

// تفريغ كل مصفوفة الجلسة
$_SESSION = array();

// تدمير الجلسة بالكامل من السيرفر
session_destroy();

// إعادة التوجيه الفورية إلى صفحة تسجيل الدخول الحديثة
header("Location: login.php");
exit;
?>