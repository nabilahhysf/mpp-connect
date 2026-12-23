
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    http_response_code(403);
    exit('Access denied.');
}

$receiptId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$receiptId || $receiptId < 1) {
    http_response_code(400);
    exit('Invalid receipt ID.');
}

/* FIND RECEIPT */
$stmt = $pdo->prepare("
    SELECT receipt_id, receipt_file
    FROM payment_receipts
    WHERE receipt_id = ?
    LIMIT 1
");

$stmt->execute([$receiptId]);
$receipt = $stmt->fetch();

if (!$receipt) {
    http_response_code(404);
    exit('Receipt not found.');
}

/* CHECK FILE PATH */
$uploadDirectory = realpath(
    __DIR__ . '/../uploads/payment-receipts'
);

if (!$uploadDirectory) {
    http_response_code(404);
    exit('Receipt folder not found.');
}

$filename = basename($receipt['receipt_file']);
$filePath = realpath($uploadDirectory . DIRECTORY_SEPARATOR . $filename);

if (
    !$filePath ||
    !str_starts_with(
        $filePath,
        $uploadDirectory . DIRECTORY_SEPARATOR
    ) ||
    !is_file($filePath)
) {
    http_response_code(404);
    exit('Receipt file not found.');
}

/* VALIDATE FILE TYPE */
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($filePath);

$allowedTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'application/pdf' => 'pdf'
];

if (!isset($allowedTypes[$mime])) {
    http_response_code(415);
    exit('Unsupported receipt file.');
}

/* DISPLAY RECEIPT */
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: inline; filename="payment-receipt.' . $allowedTypes[$mime] . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, no-cache, must-revalidate');

readfile($filePath);
exit;
