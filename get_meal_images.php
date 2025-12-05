<?php
session_start();
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

// Check authentication
if (empty($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'images' => []]);
    exit;
}

$meal_name = trim($_GET['meal'] ?? '');
if (!$meal_name) {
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

// Fetch images for this meal - NO LIMIT, get ALL images
$images = [];
$sel = $mysqli->prepare("SELECT filename, meal_name FROM meal_images WHERE meal_name = ? ORDER BY uploaded_at DESC");
if ($sel) {
    $sel->bind_param('s', $meal_name);
    $sel->execute();
    $res = $sel->get_result();
    while ($r = $res->fetch_assoc()) {
        $images[] = [
            'filename' => $r['filename'],
            'meal_name' => $r['meal_name']
        ];
    }
    $sel->close();
}

echo json_encode(['success' => true, 'images' => $images, 'meal' => $meal_name]);
?>
