<?php
session_start();
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');

// Check authentication
if (empty($_SESSION['staff_id']) && empty($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Permission denied: not logged in']);
    exit;
}

$meal_name = trim($_POST['meal_name'] ?? '');
if (!$meal_name) {
    echo json_encode(['success' => false, 'error' => 'Meal name is required']);
    exit;
}

// Validate file
if (empty($_FILES['meal_image'])) {
    echo json_encode(['success' => false, 'error' => 'No file uploaded']);
    exit;
}

if ($_FILES['meal_image']['error'] !== UPLOAD_ERR_OK) {
    $errorMsg = 'Upload error: ' . $_FILES['meal_image']['error'];
    echo json_encode(['success' => false, 'error' => $errorMsg]);
    exit;
}

// Validate file type
$ext = strtolower(pathinfo($_FILES['meal_image']['name'], PATHINFO_EXTENSION));
$allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
if (!in_array($ext, $allowedExts)) {
    echo json_encode(['success' => false, 'error' => 'Invalid file type. Allowed: ' . implode(', ', $allowedExts)]);
    exit;
}

// Create uploads directory if it doesn't exist
$uploads_dir = __DIR__ . '/uploads';
if (!is_dir($uploads_dir)) {
    if (!mkdir($uploads_dir, 0755, true)) {
        echo json_encode(['success' => false, 'error' => 'Could not create uploads directory']);
        exit;
    }
}

// Check if directory is writable
if (!is_writable($uploads_dir)) {
    echo json_encode(['success' => false, 'error' => 'Uploads directory is not writable']);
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

// DELETE previous image for this meal (keep only latest)
$delPrev = $mysqli->prepare("SELECT filename FROM meal_images WHERE meal_name = ? LIMIT 1");
if ($delPrev) {
    $delPrev->bind_param('s', $meal_name);
    $delPrev->execute();
    $prevRes = $delPrev->get_result();
    if ($prevRow = $prevRes->fetch_assoc()) {
        $prevFile = $prevRow['filename'];
        if ($prevFile && file_exists($uploads_dir . '/' . $prevFile)) {
            @unlink($uploads_dir . '/' . $prevFile);
        }
    }
    $delPrev->close();
}

// Delete all previous records for this meal
$mysqli->query("DELETE FROM meal_images WHERE meal_name = '" . $mysqli->real_escape_string($meal_name) . "'");

// Generate safe filename
$fname = sprintf('meal_%d_%s_%s.%s', 
    time(), 
    substr(md5(uniqid()), 0, 8), 
    preg_replace('/[^a-zA-Z0-9_-]/', '_', $meal_name),
    $ext
);

$dest = $uploads_dir . '/' . $fname;

// Move uploaded file
if (!move_uploaded_file($_FILES['meal_image']['tmp_name'], $dest)) {
    echo json_encode(['success' => false, 'error' => 'Failed to save file to disk']);
    exit;
}

// Save new image metadata
$ins = $mysqli->prepare("INSERT INTO meal_images (meal_name, filename) VALUES (?, ?)");
if (!$ins) {
    @unlink($dest);
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $mysqli->error]);
    exit;
}

$ins->bind_param('ss', $meal_name, $fname);
if (!$ins->execute()) {
    @unlink($dest);
    echo json_encode(['success' => false, 'error' => 'Failed to save to database: ' . $ins->error]);
    $ins->close();
    exit;
}

$ins->close();

echo json_encode(['success' => true, 'filename' => $fname, 'message' => 'Photo uploaded successfully']);
?>
