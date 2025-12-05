<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/db.php';

if (empty($_SESSION['staff_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not authorized']);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    echo json_encode(['success' => false, 'error' => 'Invalid request payload']);
    exit;
}

$action = $input['action'] ?? '';
$id = isset($input['id']) ? (int)$input['id'] : 0;

if ($id <= 0 || !in_array($action, ['claim','delete'], true)) {
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

// ensure 'claimed' column exists in a compatible way
$checkSql = "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'claimed'";
if ($res = $mysqli->query($checkSql)) {
    $row = $res->fetch_assoc();
    if (isset($row['cnt']) && (int)$row['cnt'] === 0) {
        $alter = "ALTER TABLE `orders` ADD COLUMN `claimed` TINYINT(1) NOT NULL DEFAULT 0";
        $mysqli->query($alter);
        // ignore errors here; subsequent operations will fail gracefully if needed
    }
    $res->free();
}

// perform action
if ($action === 'claim') {
    $stmt = $mysqli->prepare("UPDATE `orders` SET `claimed` = 1 WHERE `id` = ? LIMIT 1");
    if (! $stmt) {
        echo json_encode(['success' => false, 'error' => 'DB prepare failed']);
        exit;
    }
    $stmt->bind_param('i', $id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'DB execute failed']);
    }
    $stmt->close();
    exit;
}

if ($action === 'delete') {
    $stmt = $mysqli->prepare("DELETE FROM `orders` WHERE `id` = ? LIMIT 1");
    if (! $stmt) {
        echo json_encode(['success' => false, 'error' => 'DB prepare failed']);
        exit;
    }
    $stmt->bind_param('i', $id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'DB execute failed']);
    }
    $stmt->close();
    exit;
}

// fallback
echo json_encode(['success' => false, 'error' => 'Unknown action']);
exit;
