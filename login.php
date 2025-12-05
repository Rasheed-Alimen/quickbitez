<?php
session_start();
require_once __DIR__ . '/db.php';

// ensure admins table exists and create default admin if missing
$mysqli->query("CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// check if mika@admin.com exists, if not create it
$chk = $mysqli->prepare("SELECT id FROM admins WHERE email = ?");
if ($chk) {
    $adminEmail = 'mika@admin.com';
    $chk->bind_param('s', $adminEmail);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows === 0) {
        $hashed = password_hash('mikaadmin', PASSWORD_BCRYPT);
        $ins = $mysqli->prepare("INSERT INTO admins (email, password) VALUES (?, ?)");
        if ($ins) {
            $ins->bind_param('ss', $adminEmail, $hashed);
            $ins->execute();
            $ins->close();
        }
    }
    $chk->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        header('Location: index.php?err=Email and password required');
        exit;
    }

    // Check admin credentials FIRST
    $adminStmt = $mysqli->prepare("SELECT id, password FROM admins WHERE email = ? LIMIT 1");
    if ($adminStmt) {
        $adminStmt->bind_param('s', $email);
        $adminStmt->execute();
        $adminRes = $adminStmt->get_result();
        if ($adminRow = $adminRes->fetch_assoc()) {
            if (password_verify($password, $adminRow['password'])) {
                $_SESSION['admin_id'] = (int)$adminRow['id'];
                $_SESSION['admin_email'] = $email;
                header('Location: admin.php');
                exit;
            }
        }
        $adminStmt->close();
    }

    // Try student/user login first
    $stmt = $mysqli->prepare("SELECT id, name, password FROM users WHERE email = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $password_match = false;
            if (strlen($row['password'] ?? '') > 20) {
                $password_match = password_verify($password, $row['password']);
            } else {
                $password_match = ($password === $row['password']);
            }
            
            if ($password_match) {
                $_SESSION['user_id'] = (int)$row['id'];
                $_SESSION['user_name'] = $row['name'];
                header('Location: reservation.php');
                exit;
            }
        }
        $stmt->close();
    }

    // Try legacy staff_users table (robert, sofia, max)
    $stmt_legacy = $mysqli->prepare("SELECT id, name, password FROM staff_users WHERE email = ? LIMIT 1");
    if ($stmt_legacy) {
        $stmt_legacy->bind_param('s', $email);
        $stmt_legacy->execute();
        $result_legacy = $stmt_legacy->get_result();
        if ($row_legacy = $result_legacy->fetch_assoc()) {
            if ($password === $row_legacy['password']) {
                $_SESSION['staff_id'] = (int)$row_legacy['id'];
                $_SESSION['staff_name'] = $row_legacy['name'];
                // Redirect to appropriate dashboard based on staff name
                $staff_name_lower = strtolower(trim($row_legacy['name']));
                if ($staff_name_lower === 'sofia') {
                    header('Location: staff_dashboard_sofia.php');
                } elseif ($staff_name_lower === 'max') {
                    header('Location: staff_dashboard_max.php');
                } else {
                    header('Location: staff_dashboard.php');
                }
                exit;
            }
        }
        $stmt_legacy->close();
    }

    // Try new staff_profiles table with password hashing
    $stmt2 = $mysqli->prepare("SELECT staff_id, name, password FROM staff_profiles WHERE email = ? LIMIT 1");
    if ($stmt2) {
        $stmt2->bind_param('s', $email);
        $stmt2->execute();
        $result2 = $stmt2->get_result();
        if ($row2 = $result2->fetch_assoc()) {
            if (password_verify($password, $row2['password'])) {
                $_SESSION['staff_id'] = (int)$row2['staff_id'];
                $_SESSION['staff_name'] = $row2['name'];
                header('Location: staff_dashboard_custom.php');
                exit;
            }
        }
        $stmt2->close();
    }

    // No match found — redirect back to login with error (NOT to login.php itself)
    header('Location: index.php?err=Invalid email or password');
    exit;
}

// If GET request, redirect to index.php (not back to login.php)
header('Location: index.php');
exit;
?>
