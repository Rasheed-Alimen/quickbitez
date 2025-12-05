<?php
session_start();
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['staff_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$staff_id = (int)$_SESSION['staff_id'];

// Get staff branch/name
$staff_name = 'Custom';
$sp = $mysqli->prepare("SELECT branch, name FROM staff_profiles WHERE staff_id = ? LIMIT 1");
if ($sp) {
    $sp->bind_param('i', $staff_id);
    $sp->execute();
    $sr = $sp->get_result();
    if ($row = $sr->fetch_assoc()) {
        $staff_name = !empty($row['branch']) ? $row['branch'] : ($row['name'] ?? 'Custom');
    }
    $sp->close();
}

if (empty($_FILES['qr_image']) || $_FILES['qr_image']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'error' => 'No file or upload error']);
    exit;
}

$ext = strtolower(pathinfo($_FILES['qr_image']['name'], PATHINFO_EXTENSION));
$allowed = ['jpg','jpeg','png','gif','webp'];
if (!in_array($ext, $allowed)) {
    echo json_encode(['success' => false, 'error' => 'Invalid file type. Allowed: jpg, png, gif, webp']);
    exit;
}

$uploads_dir = __DIR__ . '/uploads';
if (!is_dir($uploads_dir)) {
    if (!mkdir($uploads_dir, 0755, true)) {
        echo json_encode(['success' => false, 'error' => 'Could not create uploads directory']);
        exit;
    }
}

if (!is_writable($uploads_dir)) {
    echo json_encode(['success' => false, 'error' => 'Uploads directory is not writable']);
    exit;
}

$fname = sprintf('staff_qr_%d_%d.%s', $staff_id, time(), $ext);
$dest = $uploads_dir . '/' . $fname;

if (!move_uploaded_file($_FILES['qr_image']['tmp_name'], $dest)) {
    echo json_encode(['success' => false, 'error' => 'Failed to save file to disk']);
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

// Delete old QR code for this staff (keep only latest)
$del = $mysqli->prepare("SELECT filename FROM staff_qr_codes WHERE staff_id = ? LIMIT 1");
if ($del) {
    $del->bind_param('i', $staff_id);
    $del->execute();
    $res = $del->get_result();
    if ($row = $res->fetch_assoc()) {
        $old_file = $uploads_dir . '/' . $row['filename'];
        if (file_exists($old_file)) @unlink($old_file);
    }
    $del->close();
}

// Insert or update
$ins = $mysqli->prepare("INSERT INTO staff_qr_codes (staff_id, filename) VALUES (?,?) ON DUPLICATE KEY UPDATE filename=VALUES(filename), uploaded_at=NOW()");
if ($ins) {
    $ins->bind_param('is', $staff_id, $fname);
    if ($ins->execute()) {
        echo json_encode(['success' => true, 'filename' => $fname, 'staff_name' => $staff_name]);
    } else {
        @unlink($dest);
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $ins->error]);
    }
    $ins->close();
} else {
    @unlink($dest);
    echo json_encode(['success' => false, 'error' => 'Database error']);
}
?>
