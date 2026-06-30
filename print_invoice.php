<?php
require_once 'header.php';

// التحقق من وجود payment_id
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die('معرف الفاتورة غير صحيح.');
}

$payment_id = intval($_GET['id']);

// جلب بيانات الفاتورة مع الطالب والولي
try {
    $query = "SELECT p.id AS payment_id, p.fee_month, p.amount, p.due_date, p.payment_date, p.status,
                     s.id AS student_id, s.name_ar, s.name_fr, s.level,
                     u.full_name AS parent_name, u.phone AS parent_phone
              FROM payments p
              JOIN students s ON p.student_id = s.id
              LEFT JOIN users u ON s.parent_id = u.id
              WHERE p.id = ?";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$payment_id]);
    $invoice = $stmt->fetch();

    if (!$invoice) {
        die('الفاتورة غير موجودة.');
    }
} catch (PDOException $e) {
    die('خطأ في جلب البيانات.');
}
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>فاتورة الدفع</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, sans-serif;
            background: #f8f9fa;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
        }
        .invoice-box {
            max-width: 700px;
            width: 100%;
            background: #ffffff;
            padding: 30px 35px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            border-top: 6px solid #144232;
        }
        .invoice-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #e9ecef;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        .invoice-header h2 {
            color: #144232;
            font-size: 24px;
            font-weight: 700;
        }
        .invoice-header .invoice-id {
            background: #f1f3f5;
            padding: 5px 15px;
            border-radius: 30px;
            font-size: 14px;
            font-weight: 600;
            color: #495057;
        }
        .invoice-body .row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px dashed #e9ecef;
        }
        .invoice-body .row:last-child {
            border-bottom: none;
        }
        .invoice-body .label {
            font-weight: 600;
            color: #495057;
            width: 40%;
        }
        .invoice-body .value {
            color: #212529;
            width: 60%;
            text-align: left;
            font-weight: 500;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 16px;
            border-radius: 30px;
            font-weight: 700;
            font-size: 14px;
        }
        .status-paid { background: #d1fae5; color: #059669; }
        .status-unpaid { background: #fee2e2; color: #dc2626; }
        .invoice-footer {
            margin-top: 25px;
            text-align: center;
            color: #6c757d;
            font-size: 13px;
            border-top: 1px solid #e9ecef;
            padding-top: 20px;
        }
        .print-btn {
            background: #144232;
            color: #fff;
            border: none;
            padding: 12px 30px;
            border-radius: 40px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 20px;
            transition: background 0.2s;
        }
        .print-btn:hover { background: #0d2f24; }
        @media print {
            .no-print { display: none !important; }
            .invoice-box { box-shadow: none; border: 1px solid #ccc; }
            body { background: #fff; padding: 10px; }
        }
    </style>
</head>
<body>
    <div class="invoice-box" id="invoiceContent">
        <div class="invoice-header">
            <h2>محظرة التقوى</h2>
            <span class="invoice-id">#<?= str_pad($invoice['payment_id'], 4, '0', STR_PAD_LEFT) ?></span>
        </div>

        <div class="invoice-body">
            <div class="row"><span class="label">الطالب (عربي)</span><span class="value"><?= htmlspecialchars($invoice['name_ar']) ?></span></div>
            <div class="row"><span class="label">الطالب (فرنسي)</span><span class="value"><?= htmlspecialchars($invoice['name_fr']) ?></span></div>
            <div class="row"><span class="label">المستوى</span><span class="value"><?= htmlspecialchars($invoice['level']) ?></span></div>
            <div class="row"><span class="label">ولي الأمر</span><span class="value"><?= htmlspecialchars($invoice['parent_name'] ?? 'غير محدد') ?></span></div>
            <div class="row"><span class="label">رقم الهاتف</span><span class="value"><?= htmlspecialchars($invoice['parent_phone'] ?? '-') ?></span></div>
            <div class="row"><span class="label">الشهر المدفوع</span><span class="value"><?= htmlspecialchars($invoice['fee_month']) ?></span></div>
            <div class="row"><span class="label">المبلغ (MRU)</span><span class="value"><?= number_format($invoice['amount'], 0) ?> أوقية</span></div>
            <div class="row"><span class="label">تاريخ الاستحقاق</span><span class="value"><?= $invoice['due_date'] ?></span></div>
            <div class="row"><span class="label">تاريخ الدفع</span><span class="value"><?= $invoice['payment_date'] ? date('d/m/Y', strtotime($invoice['payment_date'])) : 'لم يتم الدفع بعد' ?></span></div>
            <div class="row"><span class="label">الحالة</span><span class="value">
                <span class="status-badge <?= $invoice['status'] == 'paid' ? 'status-paid' : 'status-unpaid' ?>">
                    <?= $invoice['status'] == 'paid' ? '✅ مدفوع' : '❌ غير مدفوع' ?>
                </span>
            </span></div>
        </div>

        <div class="invoice-footer">
            <p>تم إنشاء هذه الفاتورة آلياً - محظرة التقوى</p>
            <button class="print-btn no-print" onclick="window.print()">🖨️ طباعة الفاتورة</button>
            <br><br>
            <a href="manage_payments.php" class="no-print" style="color: #144232; text-decoration: none; font-weight: 600;">← العودة إلى القائمة</a>
        </div>
    </div>

    <script>
        // طباعة تلقائية عند تحميل الصفحة (اختياري)
        // window.onload = function() { window.print(); }
    </script>
</body>
</html>