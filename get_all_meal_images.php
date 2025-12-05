<?php
session_start();
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'images' => []]);
    exit;
}

// Ensure meal_images table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `meal_images` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `meal_name` VARCHAR(255) NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `uploaded_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`meal_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure staff_qr_codes table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `staff_qr_codes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_id` INT NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `uploaded_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `staff_id` (`staff_id`),
    INDEX(`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$images = [];

// Fetch ALL images from meal_images (ANNEX/OZANAM QR codes)
$sel = $mysqli->query("SELECT filename, meal_name FROM meal_images ORDER BY uploaded_at DESC");
if ($sel) {
    while ($r = $sel->fetch_assoc()) {
        $images[] = [
            'filename' => $r['filename'],
            'meal_name' => $r['meal_name'],
            'type' => 'meal'
        ];
    }
}

// Fetch ALL images from staff_qr_codes (custom meals QR codes)
$staffSel = $mysqli->query("SELECT sqc.filename, sp.branch, sp.name 
                            FROM staff_qr_codes sqc 
                            LEFT JOIN staff_profiles sp ON sqc.staff_id = sp.staff_id 
                            ORDER BY sqc.uploaded_at DESC");
if ($staffSel) {
    while ($r = $staffSel->fetch_assoc()) {
        $staffName = !empty($r['branch']) ? $r['branch'] : ($r['name'] ?? 'Custom Staff');
        $images[] = [
            'filename' => $r['filename'],
            'meal_name' => $staffName,
            'type' => 'staff'
        ];
    }
}

echo json_encode(['success' => true, 'images' => $images]);
?>
