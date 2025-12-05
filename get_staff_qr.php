<?php
session_start();
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'images' => []]);
    exit;
}

$staff_id = (int)($_GET['staff_id'] ?? 0);
if ($staff_id <= 0) {
    echo json_encode(['success' => false, 'images' => []]);
    exit;
}

// Ensure table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `staff_qr_codes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_id` INT NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `uploaded_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `staff_id` (`staff_id`),
    INDEX(`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Fetch this staff's QR code
$images = [];
$sel = $mysqli->prepare("SELECT filename FROM staff_qr_codes WHERE staff_id = ? LIMIT 1");
if ($sel) {
    $sel->bind_param('i', $staff_id);
    $sel->execute();
    $res = $sel->get_result();
    if ($row = $res->fetch_assoc()) {
        $images[] = ['filename' => $row['filename'], 'staff_id' => $staff_id];
    }
    $sel->close();
}

echo json_encode(['success' => true, 'images' => $images]);
?>
