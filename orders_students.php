<?php
session_start();
require_once __DIR__ . '/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'Student';

// ensure order_files and order_submissions exist
$mysqli->query("CREATE TABLE IF NOT EXISTS `order_files` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `table_name` VARCHAR(64) NOT NULL,
    `order_id` INT NOT NULL,
    `user_id` INT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `uploaded_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`order_id`),
    INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$mysqli->query("CREATE TABLE IF NOT EXISTS `order_submissions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `table_name` VARCHAR(64) NOT NULL,
    `order_id` INT NOT NULL,
    `user_id` INT NULL,
    `sent` TINYINT(1) NOT NULL DEFAULT 0,
    `sent_at` DATETIME NULL,
    `notes` TEXT,
    INDEX(`order_id`),
    INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// --- NEW: cleanup orphaned order_files and order_submissions ---
// If an order referenced by order_files/order_submissions no longer exists in its table,
// remove the DB entry (and uploaded file for order_files).
$allowedTables = ['orders','ozanam_orders','student_orders'];
$uploads_dir = __DIR__ . '/uploads';

$selFiles = $mysqli->prepare("SELECT id, table_name, order_id, filename FROM order_files");
if ($selFiles) {
    $selFiles->execute();
    $resFiles = $selFiles->get_result();
    while ($row = $resFiles->fetch_assoc()) {
        $tbl = $row['table_name'];
        $oid = (int)$row['order_id'];
        $fid = (int)$row['id'];
        $fname = $row['filename'];

        if (!in_array($tbl, $allowedTables, true)) {
            // unknown table -> remove record and file for safety
            if ($fname && file_exists($uploads_dir . '/' . $fname)) @unlink($uploads_dir . '/' . $fname);
            $del = $mysqli->prepare("DELETE FROM order_files WHERE id = ?");
            if ($del) { $del->bind_param('i', $fid); $del->execute(); $del->close(); }
            continue;
        }

        // check existence of the referenced order row
        $chkSql = sprintf("SELECT 1 FROM `%s` WHERE id = ? LIMIT 1", $tbl);
        $chk = $mysqli->prepare($chkSql);
        if ($chk) {
            $chk->bind_param('i', $oid);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows === 0) {
                // referenced order doesn't exist -> remove file row and file on disk
                if ($fname && file_exists($uploads_dir . '/' . $fname)) @unlink($uploads_dir . '/' . $fname);
                $del = $mysqli->prepare("DELETE FROM order_files WHERE id = ?");
                if ($del) { $del->bind_param('i', $fid); $del->execute(); $del->close(); }
            }
            $chk->close();
        }
    }
    $selFiles->close();
}

$selSubs = $mysqli->prepare("SELECT id, table_name, order_id FROM order_submissions");
if ($selSubs) {
    $selSubs->execute();
    $resSubs = $selSubs->get_result();
    while ($row = $resSubs->fetch_assoc()) {
        $tbl = $row['table_name'];
        $oid = (int)$row['order_id'];
        $sid = (int)$row['id'];

        if (!in_array($tbl, $allowedTables, true)) {
            $del = $mysqli->prepare("DELETE FROM order_submissions WHERE id = ?");
            if ($del) { $del->bind_param('i', $sid); $del->execute(); $del->close(); }
            continue;
        }

        $chkSql = sprintf("SELECT 1 FROM `%s` WHERE id = ? LIMIT 1", $tbl);
        $chk = $mysqli->prepare($chkSql);
        if ($chk) {
            $chk->bind_param('i', $oid);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows === 0) {
                // referenced order doesn't exist -> remove submission record
                $del = $mysqli->prepare("DELETE FROM order_submissions WHERE id = ?");
                if ($del) { $del->bind_param('i', $sid); $del->execute(); $del->close(); }
            }
            $chk->close();
        }
    }
    $selSubs->close();
}

// handle uploads and sends (must come before other POST-handling)
$upload_msg = '';
$send_msg = '';
$confirm_msg = '';

// --- handle reservation confirmation posted from reservation.php ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    // ensure student_orders staging table exists (safe)
    $mysqli->query("CREATE TABLE IF NOT EXISTS student_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        user_name VARCHAR(150) NOT NULL,
        meal VARCHAR(255) NOT NULL,
        pickup_time VARCHAR(50) NOT NULL,
        source VARCHAR(50) DEFAULT NULL,
        paid TINYINT(1) NOT NULL DEFAULT 0,
        forwarded TINYINT(1) NOT NULL DEFAULT 0,
        forwarded_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $meal = trim($_POST['meal'] ?? '');
    $pickup = trim($_POST['pickup'] ?? '');
    $source = $_POST['source'] ?? null;
    $page = $_POST['page'] ?? null;

    // infer source if not explicitly provided
    if (empty($source)) $source = ($page === '2') ? 'ozanam' : 'annex';

    $isAjax = isset($_POST['ajax']) && $_POST['ajax'] == '1';

    if ($meal === '' || $pickup === '') {
        $confirm_msg = 'Invalid reservation data.';
        if ($isAjax) {
            echo json_encode(['success' => false, 'errors' => ['Invalid reservation data.']]);
            exit;
        }
    } else {
        // avoid duplicate un-forwarded student reservation
        $chk = $mysqli->prepare("SELECT id FROM student_orders WHERE user_name = ? AND meal = ? AND pickup_time = ? AND forwarded = 0 LIMIT 1");
        if ($chk) {
            $chk->bind_param('sss', $user_name, $meal, $pickup);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) {
                $confirm_msg = 'You already have this reservation pending.';
                if ($isAjax) {
                    echo json_encode(['success' => false, 'errors' => ['You already have this reservation pending.']]);
                    $chk->close();
                    exit;
                }
            } else {
                $ins = $mysqli->prepare("INSERT INTO student_orders (user_id, user_name, meal, pickup_time, source) VALUES (?,?,?,?,?)");
                if ($ins) {
                    $ins->bind_param('issss', $user_id, $user_name, $meal, $pickup, $source);
                    if ($ins->execute()) {
                        $confirm_msg = 'Reservation saved (pending staff).';
                        if ($isAjax) {
                            echo json_encode(['success' => true, 'message' => 'Reservation saved (pending staff).']);
                            $ins->close();
                            $chk->close();
                            exit;
                        }
                    } else {
                        $confirm_msg = 'Failed to save reservation.';
                        if ($isAjax) {
                            echo json_encode(['success' => false, 'errors' => ['Failed to save reservation.']]);
                            $ins->close();
                            $chk->close();
                            exit;
                        }
                    }
                    $ins->close();
                } else {
                    $confirm_msg = 'Database error saving reservation.';
                    if ($isAjax) {
                        echo json_encode(['success' => false, 'errors' => ['Database error saving reservation.']]);
                        $chk->close();
                        exit;
                    }
                }
            }
            $chk->close();
        } else {
            $confirm_msg = 'Database error checking duplicates.';
            if ($isAjax) {
                echo json_encode(['success' => false, 'errors' => ['Database error checking duplicates.']]);
                exit;
            }
        }
    }
    // non-AJAX: continue rendering page and show $confirm_msg in UI
}

// handle uploads and sends (continued)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload'])) {
    $order_id = (int)($_POST['order_id'] ?? 0);
    $table = $_POST['src_table'] ?? 'orders';
    // verify ownership
    $chk = $mysqli->prepare("SELECT id FROM {$table} WHERE id = ? AND (user_id = ? OR user_name = ?) LIMIT 1");
    if ($chk) {
        $chk->bind_param('iis', $order_id, $user_id, $user_name);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows === 0) {
            $upload_msg = 'Order not found or permission denied.';
        } else {
            if (!empty($_FILES['order_file']) && $_FILES['order_file']['error'] === UPLOAD_ERR_OK) {
                $orig = $_FILES['order_file']['name'];
                $ext = pathinfo($orig, PATHINFO_EXTENSION);
                $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo($orig, PATHINFO_FILENAME));
                $fname = sprintf('%s_order_%d_%d_%s.%s', date('YmdHis'), $order_id, $user_id, $safeName, $ext);
                $uploads_dir = __DIR__ . '/uploads';
                if (!is_dir($uploads_dir)) mkdir($uploads_dir, 0755, true);
                $dest = $uploads_dir . '/' . $fname;
                if (move_uploaded_file($_FILES['order_file']['tmp_name'], $dest)) {
                    $ins = $mysqli->prepare("INSERT INTO order_files (table_name, order_id, user_id, filename) VALUES (?,?,?,?)");
                    if ($ins) {
                        $ins->bind_param('siss', $table, $order_id, $user_id, $fname);
                        if ($ins->execute()) {
                            $upload_msg = 'File uploaded.';
                        } else {
                            $upload_msg = 'Failed to record upload.';
                        }
                        $ins->close();
                    } else {
                        $upload_msg = 'Database error saving file record.';
                    }
                } else {
                    $upload_msg = 'Failed to move uploaded file.';
                }
            } else {
                $upload_msg = 'No file uploaded.';
            }
        }
        $chk->close();
    } else {
        $upload_msg = 'Database verification error.';
    }
}

// --- handle "send to staff" action (AJAX-aware) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send'])) {
    $isAjax = isset($_POST['ajax']) && $_POST['ajax'] == '1';
    $order_id = (int)($_POST['order_id'] ?? 0);
    $table = $_POST['src_table'] ?? 'orders';
    $response = ['success' => false, 'message' => ''];

    // verify ownership (works for orders, ozanam_orders, student_orders)
    $chk = $mysqli->prepare("SELECT id FROM {$table} WHERE id = ? AND (user_id = ? OR user_name = ?) LIMIT 1");
    if (!$chk) {
        $response['message'] = 'Database verification error.';
    } else {
        $chk->bind_param('iis', $order_id, $user_id, $user_name);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows === 0) {
            $response['message'] = 'Order not found or permission denied.';
            $chk->close();
        } else {
            $chk->close();

            // If the student is sending a student_orders staging row -> create a real staff order
            if ($table === 'student_orders') {
                // load staging row details including quantity and source
                $g = $mysqli->prepare("SELECT user_id, user_name, meal, pickup_time, source, quantity FROM student_orders WHERE id = ? LIMIT 1");
                $st = null;
                if ($g) {
                    $g->bind_param('i', $order_id);
                    $g->execute();
                    $gr = $g->get_result();
                    $st = $gr->fetch_assoc() ?: null;
                    $g->close();
                }

                if (!$st) {
                    $response['message'] = 'Staging order not found.';
                } else {
                    $mealName = $st['meal'];
                    $pickupTime = $st['pickup_time'];
                    $studentName = $st['user_name'];
                    $studentUserId = $st['user_id'];
                    $qty = (int)($st['quantity'] ?? 1);
                    $explicitSource = trim((string)($st['source'] ?? ''));

                    // Decide destination by explicit source first
                    $targetTable = null;
                    $targetStaffId = 0;

                    if ($explicitSource !== '') {
                        if (strpos($explicitSource, 'staff_') === 0) {
                            $targetStaffId = (int)substr($explicitSource, 6);
                            if ($targetStaffId > 0) $targetTable = 'staff_custom_orders';
                        } elseif (strcasecmp($explicitSource, 'ozanam') === 0) {
                            $targetTable = 'ozanam_orders';
                        } elseif (strcasecmp($explicitSource, 'annex') === 0) {
                            $targetTable = 'orders';
                        }
                    }

                    // Fallback: decide by meal membership if no explicit source
                    if (!$targetTable) {
                        // check OZANAM membership
                        $chkO = $mysqli->prepare("SELECT 1 FROM ozanam_meals WHERE name = ? LIMIT 1");
                        if ($chkO) {
                            $chkO->bind_param('s', $mealName);
                            $chkO->execute();
                            $chkO->store_result();
                            if ($chkO->num_rows > 0) $targetTable = 'ozanam_orders';
                            $chkO->close();
                        }
                    }

                    if (!$targetTable) {
                        // check if any staff owns this meal
                        $chkS = $mysqli->prepare("SELECT staff_id FROM staff_custom_meals WHERE name = ? LIMIT 1");
                        if ($chkS) {
                            $chkS->bind_param('s', $mealName);
                            $chkS->execute();
                            $resS = $chkS->get_result();
                            if ($rowS = $resS->fetch_assoc()) {
                                $targetStaffId = (int)$rowS['staff_id'];
                                $targetTable = 'staff_custom_orders';
                            }
                            $chkS->close();
                        }
                    }

                    if (!$targetTable) $targetTable = 'orders'; // final fallback

                    $createdId = 0;

                    // Insert / merge into chosen destination (preserve previous behavior for duplicates)
                    if ($targetTable === 'staff_custom_orders' && $targetStaffId) {
                        $dup = $mysqli->prepare("SELECT id FROM staff_custom_orders WHERE staff_id = ? AND user_name = ? AND meal = ? AND pickup_time = ? LIMIT 1");
                        if ($dup) {
                            $dup->bind_param('isss', $targetStaffId, $studentName, $mealName, $pickupTime);
                            $dup->execute();
                            $dr = $dup->get_result();
                            if ($drow = $dr->fetch_assoc()) $createdId = (int)$drow['id'];
                            $dup->close();
                        }

                        if ($createdId) {
                            $inc = $mysqli->prepare("UPDATE staff_custom_orders SET quantity = quantity + ? WHERE id = ? LIMIT 1");
                            if ($inc) { $inc->bind_param('ii', $qty, $createdId); $inc->execute(); $inc->close(); }
                        } else {
                            $ins = $mysqli->prepare("INSERT INTO staff_custom_orders (staff_id, user_id, user_name, meal, pickup_time, quantity) VALUES (?,?,?,?,?,?)");
                            if ($ins) { $ins->bind_param('iisssi', $targetStaffId, $studentUserId, $studentName, $mealName, $pickupTime, $qty); if ($ins->execute()) $createdId = (int)$ins->insert_id; $ins->close(); }
                        }
                    } elseif ($targetTable === 'ozanam_orders') {
                        $dup = $mysqli->prepare("SELECT id FROM ozanam_orders WHERE user_name = ? AND meal = ? AND pickup_time = ? LIMIT 1");
                        if ($dup) {
                            $dup->bind_param('sss', $studentName, $mealName, $pickupTime);
                            $dup->execute();
                            $dr = $dup->get_result();
                            if ($drow = $dr->fetch_assoc()) $createdId = (int)$drow['id'];
                            $dup->close();
                        }

                        if ($createdId) {
                            $inc = $mysqli->prepare("UPDATE ozanam_orders SET quantity = quantity + ? WHERE id = ? LIMIT 1");
                            if ($inc) { $inc->bind_param('ii', $qty, $createdId); $inc->execute(); $inc->close(); }
                        } else {
                            $ins = $mysqli->prepare("INSERT INTO ozanam_orders (user_id, user_name, meal, pickup_time, quantity) VALUES (?,?,?,?,?)");
                            if ($ins) { $ins->bind_param('isssi', $studentUserId, $studentName, $mealName, $pickupTime, $qty); if ($ins->execute()) $createdId = (int)$ins->insert_id; $ins->close(); }
                        }
                    } else { // orders table
                        $dup = $mysqli->prepare("SELECT id FROM orders WHERE user_name = ? AND meal = ? AND pickup_time = ? LIMIT 1");
                        if ($dup) {
                            $dup->bind_param('sss', $studentName, $mealName, $pickupTime);
                            $dup->execute();
                            $dr = $dup->get_result();
                            if ($drow = $dr->fetch_assoc()) $createdId = (int)$drow['id'];
                            $dup->close();
                        }

                        if ($createdId) {
                            $inc = $mysqli->prepare("UPDATE orders SET quantity = quantity + ? WHERE id = ? LIMIT 1");
                            if ($inc) { $inc->bind_param('ii', $qty, $createdId); $inc->execute(); $inc->close(); }
                        } else {
                            $ins = $mysqli->prepare("INSERT INTO orders (user_id, user_name, meal, pickup_time, source, quantity) VALUES (?,?,?,?,?,?)");
                            $srcVal = ($explicitSource !== '') ? $explicitSource : null;
                            if ($ins) { $ins->bind_param('issssi', $studentUserId, $studentName, $mealName, $pickupTime, $srcVal, $qty); if ($ins->execute()) $createdId = (int)$ins->insert_id; $ins->close(); }
                        }
                    }

                    if ($createdId) {
                        // copy latest file from student_orders -> attach to new order record if exists
                        $gf = $mysqli->prepare("SELECT id, filename, user_id FROM order_files WHERE table_name = 'student_orders' AND order_id = ? ORDER BY uploaded_at DESC LIMIT 1");
                        if ($gf) {
                            $gf->bind_param('i', $order_id);
                            $gf->execute();
                            $gfr = $gf->get_result();
                            if ($fileRow = $gfr->fetch_assoc()) {
                                $attachTable = ($targetTable === 'staff_custom_orders') ? 'staff_custom_orders' : (($targetTable === 'ozanam_orders') ? 'ozanam_orders' : 'orders');
                                $copy = $mysqli->prepare("INSERT INTO order_files (table_name, order_id, user_id, filename) VALUES (?,?,?,?)");
                                if ($copy) {
                                    $copy->bind_param('siss', $attachTable, $createdId, $fileRow['user_id'], $fileRow['filename']);
                                    $copy->execute();
                                    $copy->close();
                                }
                            }
                            $gf->close();
                        }

                        // mark student staging row forwarded
                        $up = $mysqli->prepare("UPDATE student_orders SET forwarded = 1, forwarded_at = NOW() WHERE id = ? LIMIT 1");
                        if ($up) { $up->bind_param('i', $order_id); $up->execute(); $up->close(); }

                        // create order_submissions record for the new order
                        $attachTable = ($targetTable === 'staff_custom_orders') ? 'staff_custom_orders' : (($targetTable === 'ozanam_orders') ? 'ozanam_orders' : 'orders');
                        $sub = $mysqli->prepare("INSERT INTO order_submissions (table_name, order_id, user_id, sent, sent_at) VALUES (?,?,?,1,NOW()) ON DUPLICATE KEY UPDATE sent=1, sent_at=NOW()");
                        if ($sub) { 
                            $sub->bind_param('sii', $attachTable, $createdId, $user_id); 
                            $sub->execute(); 
                            $sub->close(); 
                        }

                        $response['success'] = true;
                    }
                }

            } else {
                // Existing behavior for sending an already-staff order (orders or ozanam_orders)
                $up = $mysqli->prepare("INSERT INTO order_submissions (table_name, order_id, user_id, sent, sent_at) VALUES (?,?,?,1,NOW()) ON DUPLICATE KEY UPDATE sent=1, sent_at=NOW()");
                if ($up) {
                    $up->bind_param('sii', $table, $order_id, $user_id);
                    if ($up->execute()) { $response['success'] = true; $response['message'] = 'Order sent to staff.'; }
                    else $response['message'] = 'Failed to record send action.';
                    $up->close();
                } else {
                    $response['message'] = 'Database error on send.';
                }
            }
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($response);
        exit;
    } else {
        // preserve previous behavior for non-AJAX form submissions
        $send_msg = $response['message'] ?? '';
    }
}

// attempt to load meals from DB; if none, use default list
$meals = [];
$meal_images = [];
$rows = $mysqli->query("SELECT name, description, image FROM meals ORDER BY name ASC");
if ($rows && $rows->num_rows > 0) {
    while ($r = $rows->fetch_assoc()) {
        $meals[$r['name']] = $r['description'];
        $meal_images[$r['name']] = $r['image'] ? ('assets/meals/' . $r['image']) : null;
    }
} else {
    $meals = [
        'Afritada' => 'Afritada - hearty tomato-based stew',
        'Menudo' => 'Menudo - traditional pork stew with veggies',
        'Adobo' => 'Adobo - savory marinated pork/chicken',
        'Tortang Talong' => 'Tortang Talong - grilled eggplant omelette',
        'Chicken' => 'Chicken - classic fried or roasted chicken',
        'Shawarma Rice' => 'Shawarma Rice - rice topped with shawarma-style chicken'
    ];

    // map each meal to an image file under assets/meals (place your images there)
    $meal_images = [
        'Afritada' => 'assets/meals/afritada.jpg',
        'Menudo' => 'assets/meals/menudo.jpg',
        'Adobo' => 'assets/meals/adobo.jpg',
        'Tortang Talong' => 'assets/meals/tortang-talong.jpg',
        'Chicken' => 'assets/meals/chicken.jpg',
        'Shawarma Rice' => 'assets/meals/shawarma-rice.jpg'
    ];
}

// Replace the old $times definition with the new set of pickup times
$times = [
    '11:00' => '11:00 am',
    '11:30' => '11:30 am',
    '12:00' => '12:00 pm',
    '12:30' => '12:30 pm',
    '13:00' => '1:00 pm',
    '13:30' => '1:30 pm',
    '14:00' => '2:00 pm'
];

// NEW: load ozanam_meals (page 2 items) — create table if missing
$mysqli->query("CREATE TABLE IF NOT EXISTS `ozanam_meals` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL UNIQUE,
    `description` TEXT NOT NULL,
    `image` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$ozanamMeals = [];
$ozres = $mysqli->query("SELECT name, description, image FROM ozanam_meals ORDER BY name ASC LIMIT 4");
if ($ozres) {
    while ($r = $ozres->fetch_assoc()) {
        // mark OZANAM items available for reservation when they exist in ozanam_meals
        $ozanamMeals[] = [
            'name' => $r['name'],
            'desc' => $r['description'],
            'img'  => ($r['image'] ? ('assets/meals/' . $r['image']) : ''),
            'available' => true
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json; charset=utf-8');

    // decode HTML entities (data-meal may be HTML-escaped in the attribute)
    $meal = html_entity_decode(trim($_POST['meal'] ?? ''), ENT_QUOTES);
    $pickup = trim($_POST['pickup'] ?? '');
    // accept page from POST (AJAX) or GET (legacy)
    $page = $_POST['page'] ?? $_GET['page'] ?? '';
    $errors = [];

    // --- NEW: determine if this meal belongs to OZANAM (use DB, not only page index) ---
    $isOzanamMeal = false;
    $chkO = $mysqli->prepare("SELECT 1 FROM ozanam_meals WHERE name = ? LIMIT 1");
    if ($chkO) {
        $chkO->bind_param('s', $meal);
        $chkO->execute();
        $chkO->store_result();
        $isOzanamMeal = ($chkO->num_rows > 0);
        $chkO->close();
    }

    // validate meal depending on DB membership
    if ($isOzanamMeal) {
        // meal belongs to OZANAM
        // no further validation here (exists in ozanam_meals)
    } else {
        // existing main meals validation
        $chk = $mysqli->prepare("SELECT 1 FROM meals WHERE name = ? LIMIT 1");
        if ($chk) {
            $chk->bind_param('s', $meal);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows === 0) $errors[] = 'Please select a valid meal.';
            $chk->close();
        } else {
            $errors[] = 'Database error (meals check).';
        }
    }

    if ($pickup === '' || !array_key_exists($pickup, $times)) {
        $errors[] = 'Please select a valid pickup time.';
    }

    if ($errors) {
        echo json_encode(['success' => false, 'errors' => $errors]);
        exit;
    }

    // ensure legacy orders and ozanam_orders exist (ozanam_orders used for ozanam meals)
    $mysqli->query("CREATE TABLE IF NOT EXISTS orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        user_name VARCHAR(150) NOT NULL,
        meal VARCHAR(255) NOT NULL,
        pickup_time VARCHAR(50) NOT NULL,
        source VARCHAR(50),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $mysqli->query("CREATE TABLE IF NOT EXISTS ozanam_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        user_name VARCHAR(150) NOT NULL,
        meal VARCHAR(255) NOT NULL,
        pickup_time VARCHAR(50) NOT NULL,
        claimed TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // insert into the appropriate table based on DB membership
    if ($isOzanamMeal) {
        // OZANAM: insert into ozanam_orders so Sofia sees it
        $stmt = $mysqli->prepare("INSERT INTO ozanam_orders (user_id, user_name, meal, pickup_time) VALUES (?,?,?,?)");
        if ($stmt) $stmt->bind_param('isss', $user_id, $user_name, $meal, $pickup);
    } else {
        // ANNEX or other: insert into orders
        $stmt = $mysqli->prepare("INSERT INTO orders (user_id, user_name, meal, pickup_time, source) VALUES (?,?,?,?,?)");
        // keep source for compatibility; do not force 'ozanam' here
        $source = null;
        if ($stmt) $stmt->bind_param('issss', $user_id, $user_name, $meal, $pickup, $source);
    }

    if (!$stmt) {
        echo json_encode(['success' => false, 'errors' => ['Database error.']]);
        exit;
    }

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Reservation saved. Pickup at ' . $times[$pickup] . '.', 'meal'=>$meal, 'pickup'=>$pickup]);
    } else {
        echo json_encode(['success' => false, 'errors' => ['Could not save reservation.']]);
    }
    $stmt->close();
    exit;
}

// -----------------------------------------
// build pages with distinct meal items
// -----------------------------------------
// New logic: page 1 uses main meals first 6, page 2 uses ozanam_meals
$mealItemsMain = [];
foreach ($meals as $name => $desc) {
    $mealItemsMain[] = ['name'=>$name,'desc'=>$desc,'img'=>$meal_images[$name] ?? ''];
}

// page 1: first 6 from main
$pages = [];
$pages[0] = array_slice($mealItemsMain, 0, 6);

// page 2: use ozanamMeals (limit to 4)
$pages[1] = array_slice($ozanamMeals, 0, 4);

// fill placeholders if needed
// now only for 2 pages: ANNEX (6) and OZANAM (4)
$desired = [6,4];
for ($p = 0; $p < 2; $p++) {
    $need = $desired[$p] - count($pages[$p]);
    for ($k = 0; $k < $need; $k++) {
        $pages[$p][] = ['name' => 'Coming soon', 'desc' => 'More items coming soon.', 'img' => ''];
    }
}

// ensure meals table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `meals` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE,
    description TEXT NOT NULL,
    image VARCHAR(255) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// build an availability map from the meals table (used when rendering cards)
$available = [];
$res = $mysqli->query("SELECT name FROM meals");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $available[$r['name']] = true;
    }
}

// NEW: reserved items collected as before
$reserved = [];
$r2 = $mysqli->query("SELECT DISTINCT meal FROM orders WHERE DATE(created_at) = CURDATE()");
if ($r2) {
    while ($rw = $r2->fetch_assoc()) $reserved[$rw['meal']] = true;
}

// remove reserved items from page 1 (ozanam) only (index 1)
if (isset($pages[1])) {
    $pages[1] = array_values(array_filter($pages[1], function($it) use ($reserved) {
        return !isset($reserved[$it['name']]);
    }));
}

// ensure reserved items appear on page 0 (index 0) — unchanged logic
if (!isset($pages[0])) $pages[0] = [];
$page0_names = array_column($pages[0], 'name');

// add reserved items but stop when page 1 reaches its desired size
foreach ($reserved as $mname => $_) {
    if ($mname === '' || $mname === 'Coming soon') continue;
    if (!in_array($mname, $page0_names, true) && isset($mealMap[$mname])) {
        array_unshift($pages[0], $mealMap[$mname]);
        $page0_names[] = $mname;
        // stop adding when page 1 has reached the configured slot count
        if (count($pages[0]) >= $desired[0]) break;
    }
}

// ensure page 1 never exceeds the desired number of items (trim extras if any)
if (count($pages[0]) > $desired[0]) {
    $pages[0] = array_slice($pages[0], 0, $desired[0]);
}

// MIGRATION: move any rows mistakenly stored in `orders` with source='ozanam'
// into `ozanam_orders` so Sofia's dashboard only shows ozanam_orders.
// This is safe to run multiple times.
$needMove = $mysqli->prepare("SELECT COUNT(1) AS c FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'orders'");
if ($needMove) {
    $needMove->execute();
    $cr = $needMove->get_result();
    $hasOrdersTable = ($cr && ($r = $cr->fetch_assoc()) ? true : true);
    $needMove->close();
}

// ensure ozanam_orders exists (columns may vary across versions)
$mysqli->query("CREATE TABLE IF NOT EXISTS `ozanam_orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `user_name` VARCHAR(150) NOT NULL,
    `meal` VARCHAR(255) NOT NULL,
    `pickup_time` VARCHAR(50) NOT NULL,
    `claimed` TINYINT(1) NOT NULL DEFAULT 0,
    `quantity` INT NOT NULL DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Move rows where orders.source = 'ozanam' into ozanam_orders
$sel = $mysqli->prepare("SELECT id, user_id, user_name, meal, pickup_time, created_at
                         FROM orders WHERE source = 'ozanam'");
if ($sel) {
    $sel->execute();
    $res = $sel->get_result();
    if ($res && $res->num_rows > 0) {
        $mysqli->begin_transaction();
        try {
            $ins = $mysqli->prepare("INSERT INTO ozanam_orders (user_id, user_name, meal, pickup_time, quantity, created_at) VALUES (?,?,?,?,?,?)");
            $updFiles = $mysqli->prepare("UPDATE order_files SET table_name = 'ozanam_orders', order_id = ? WHERE table_name = 'orders' AND order_id = ?");
            $updSubs  = $mysqli->prepare("UPDATE order_submissions SET table_name = 'ozanam_orders', order_id = ? WHERE table_name = 'orders' AND order_id = ?");
            $delOrder = $mysqli->prepare("DELETE FROM orders WHERE id = ? LIMIT 1");

            while ($row = $res->fetch_assoc()) {
                $oldId = (int)$row['id'];
                $uid = isset($row['user_id']) ? (int)$row['user_id'] : null;
                $uname = $row['user_name'];
                $meal = $row['meal'];
                $pickup = $row['pickup_time'];
                $created = $row['created_at'] ?? date('Y-m-d H:i:s');

                // determine quantity if orders table has it
                $qty = 1;
                $hasQtyRes = $mysqli->query("SHOW COLUMNS FROM `orders` LIKE 'quantity'");
                if ($hasQtyRes && $hasQtyRes->num_rows > 0) {
                    $qget = $mysqli->prepare("SELECT quantity FROM orders WHERE id = ? LIMIT 1");
                    if ($qget) { $qget->bind_param('i',$oldId); $qget->execute(); $qres = $qget->get_result(); if ($qr = $qres->fetch_assoc()) $qty = (int)($qr['quantity'] ?? 1); $qget->close(); }
                }

                if ($ins) {
                    $ins->bind_param('isssis', $uid, $uname, $meal, $pickup, $qty, $created);
                    $ins->execute();
                    $newId = (int)$ins->insert_id;

                    // reassign files/submissions to new table/order id
                    if ($updFiles) { $updFiles->bind_param('ii', $newId, $oldId); $updFiles->execute(); }
                    if ($updSubs)  { $updSubs->bind_param('ii', $newId, $oldId); $updSubs->execute(); }

                    // delete the old orders row
                    if ($delOrder) { $delOrder->bind_param('i',$oldId); $delOrder->execute(); }
                }
            }

            if ($ins) $ins->close();
            if ($updFiles) $updFiles->close();
            if ($updSubs) $updSubs->close();
            if ($delOrder) $delOrder->close();

            $mysqli->commit();
        } catch (Exception $e) {
            $mysqli->rollback();
            // silent fail — keep existing data as-is
        }
    }
    $sel->close();
}

// keep Kirby and page footer
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>QUICKBITE</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<link rel="stylesheet" href="assets/style.css">

<style>
html,body{
    height:100%;
    margin:0;
    font-family: "Segoe UI", Arial, sans-serif;
}

body{
  display:flex;
  flex-direction:column;
  background:
    radial-gradient(1000px circle at 12% 10%, #ffe7f2 0%, transparent 40%),
    radial-gradient(800px circle at 88% 80%, #eaf2ff 0%, transparent 42%),
    linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%);
}

/* ------------------------- */
/*     LEFT SIDEBAR NAV      */
/* ------------------------- */
.navbar {
  position: fixed;
  top: 0;
  left: 0;
  width: 240px;
  height: 100vh;
  background: linear-gradient(180deg,#f97316 0%, #fb8b24 100%);
  color: #fff;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 18px 10px;
  box-shadow: 4px 0 20px rgba(0,0,0,0.20);
  z-index: 100;
}

/* Top Logo */
.nav-logo {
  width: 140px;
  height: 140px;
  border-radius: 50%;
  background-size: cover;
  background-position: center;
  margin-bottom: 12px; /* slightly reduced to fit name */
  transition: transform .18s ease, box-shadow .18s ease;
}
.nav-logo:hover{ transform: scale(1.03); box-shadow: 0 12px 30px rgba(0,0,0,0.12); }

/* branch label under logo */
.branch-label{
  margin-top:8px;
  font-weight:800;
  font-size:14px;
  color:rgba(255,255,255,0.95);
  letter-spacing:0.8px;
  text-transform:uppercase;
  text-align:center;
  max-width:160px;
  overflow:hidden;
  text-overflow:ellipsis;
  white-space:nowrap;
}

/* logged-in user name under the logo */
.nav-user{
  margin-top:6px;
  text-align:center;
  font-weight:700;
  font-size:13px;
  color:rgba(255,255,255,0.95);
  text-transform:uppercase;
  max-width:160px;
  overflow:hidden;
  text-overflow:ellipsis;
  white-space:nowrap;
}

/* Middle Title */
.nav-title {
  font-size: 22px;
  font-weight: 700;
  margin-bottom: auto;
}

/* Bottom logout */
.nav-bottom {
  margin-top: auto;
  margin-bottom: 25px;
}

.nav-bottom a {
  color: white;
  font-size: 18px;
  font-weight: 600;
  text-decoration: none;
}

/* Content shifted to right */
.meals, #messages {
  margin-left: 240px !important;
}

/* GRID */
.meals {
  display:grid;
  grid-template-columns:repeat(3, 320px);
  gap:24px 36px;
  justify-content:center;
  align-items:start;
  margin:60px auto;
  padding-top:20px;
  max-width:1100px;
}

/* replace the .meals single-grid rules with per-page containers */
/* keep left offset for content (same as before) */
.pages {
  margin-left: 240px;
  max-width: 1100px;
  margin: 60px auto;
  padding-top: 20px;
  box-sizing: border-box;
}

/* each page is a grid identical to prior .meals layout */
.page {
  display: none;
  grid-template-columns: repeat(3, 320px);
  gap: 24px 36px;
  justify-content: center;
  align-items: start;
  box-sizing: border-box;
  width: 100%;
}

/* active page becomes visible (grid) */
.page.active {
  display: grid;
}

/* responsiveness follows original rules */
@media (max-width: 1000px) {
  .page { grid-template-columns: repeat(2, 1fr); }
  .page .meal-card{ width:100%; max-width:460px; }
}
@media (max-width: 640px) {
  .page { grid-template-columns: repeat(1, 1fr); gap:16px; }
}

/* Fixed pager positioned at bottom-center of content area (respects left sidebar) */
.pager-fixed{
  position:fixed;
  left:240px; /* matches content left offset */
  width:calc(100% - 240px);
  bottom:20px;
  display:flex;
  justify-content:center;
  align-items:center;
  gap:12px;
  pointer-events:auto;
  z-index:60;
}

/* small circular arrow buttons (non-functional / disabled) */
.pager-fixed .pc-btn{
  width:36px;
  height:36px;
  border-radius:8px;
  border:0;
  background:#1e3a5f;
  color:#fff;
  font-weight:700;
  display:inline-flex;
  align-items:center;
  justify-content:center;
  cursor:default;
  box-shadow:0 8px 20px rgba(16,32,56,0.12);
  opacity:0.95;
}

/* three dot indicator */
.pager-fixed .pc-dots{
  display:flex;
  gap:6px;
  align-items:center;
}
.pager-fixed .pc-dots span{
  width:8px;
  height:8px;
  border-radius:50%;
  background:#cbd5e1;
  display:inline-block;
}
.pager-fixed .pc-dots span.active{ background:#1e3a5f; }

/* Responsive: on narrow screens align pager to full width (no left offset) */
@media (max-width:720px){
  .pager-fixed{ left:0; width:100%; padding:0 12px; box-sizing:border-box; }
}

/* card */
.meal-card{
  width:320px;
  border-radius:12px;
  background:#fff;
  border:1px solid #e6e9ee;
  box-shadow:0 10px 26px rgba(16,32,56,0.06);
  padding:14px;
  cursor:pointer;
  display:flex;
  flex-direction:column;
  align-items:center;
  transition:transform .18s cubic-bezier(.2,.9,.3,1), box-shadow .18s ease;
}

/* larger image area */
.meal-image{
  width:100%;
  height:180px;
  border-radius:10px;
  background:#f3f6fa;
  border:1px dashed rgba(150,160,180,0.08);
  display:flex;
  align-items:center;
  justify-content:center;
  overflow:hidden;
  margin-bottom:12px;
}
.meal-image img{ width:100%; height:100%; object-fit:cover; display:block }

/* compact text */
.meal-title{font-size:18px;font-weight:800;color:#102030;margin-bottom:6px}
.meal-desc{font-size:13px;color:#6b7786;text-align:center;padding:0 6px}

/* make layout fit without page scroll on typical viewports */
@media (max-height:720px) {
  .meals { gap:18px 24px; }
  .meal-image{ height:150px }
}

/* Modal */
.modal-backdrop{
  position:fixed; inset:0;
  background:rgba(0,0,0,0.45);
  display:none; align-items:center; justify-content:center;
  z-index:50;
}

.modal{
  background:white;
  border-radius:12px;
  padding:22px;
  width:360px;
  max-width:92%;
  box-shadow:0 18px 45px rgba(0,0,0,0.25);
}

.time-options{
  display:flex; flex-wrap:wrap;
  gap:8px; margin:10px 0;
}

.time-button{
  padding:8px 12px;
  border-radius:6px;
  border:1px solid #b8c2cf;
  background:#fff;
  color:#1e3a5f;
  cursor:pointer;
  font-weight:600;
}

.time-button.selected{
  background:#1e3a5f;
  color:#fff;
}

.error-msg{
  font-size:13px;
  color:#b30021;
  margin-bottom:10px;
}

/* save-check indicator — fixed at bottom-left */
.save-check{
  position: fixed;
  left: 230px;              /* slightly right of the 210px sidebar */
  bottom: 24px;            /* slightly above bottom */
  width:44px;
  height:44px;
  border-radius:50%;
  background:#1bbf73;
  color:#fff;
  display:flex;
  align-items:center;
  justify-content:center;
  font-weight:800;
  font-size:20px;
  box-shadow:0 10px 30px rgba(16,32,56,0.15);
  pointer-events:none;
  opacity:0;
  transform: scale(.88);
  transition:opacity .18s ease, transform .18s ease;
  z-index:220;
}
.save-check.show{
  opacity:1;
  transform: scale(1);
}

/* messages overlay — centered above everything (unused) */
#messages{
  position: fixed;
  left: 50%;
  top: 50%;
  transform: translate(-50%, -50%);
  width: auto;
  display: block;
  pointer-events: none;
  opacity: 0;
  transition: opacity .22s ease, transform .18s ease;
  z-index: 200; /* above navbar and all other UI */
}
#messages .small-msg{
  pointer-events: auto;
  display: inline-block;
  font-size:13px;
  color:#0e5b27;
  background:#ddf7e7;
  padding:10px;
  border-radius:8px;
  margin:0;
  box-shadow: 0 10px 30px rgba(16,32,56,0.12);
}

/* slightly nudge nav-user down so it's below branch-label */
.nav-user{
  margin-top:6px;
  text-align:center;
  font-weight:700;
  font-size:13px;
  color:rgba(255,255,255,0.95);
  text-transform:uppercase;
  max-width:160px;
  overflow:hidden;
  text-overflow:ellipsis;
  white-space:nowrap;
}

/* NAV LINKS (MEALS button) */
.nav-links{
  display:flex;
  flex-direction:column;
  gap:12px;
  width:100%;
  margin-top:12px;
  align-items:center;
}

/* restore MEALS button design */
.nav-links .meals-button{
  display:inline-block;
  width:88%;
  text-align:center;
  padding:12px 10px;
  border-radius:10px;
  font-weight:800;
  color:#fff;
  text-decoration:none;
  background:linear-gradient(90deg, rgba(255,255,255,0.08), rgba(255,255,255,0.03));
  border:1px solid rgba(255,255,255,0.06);
  transition: transform .18s ease, box-shadow .18s ease, background .18s;
  will-change:transform,box-shadow;
  box-shadow:0 6px 18px rgba(0,0,0,0.06);
}
/* glow + grow on hover */
.nav-links .meals-button:hover{
  transform:scale(1.06);
  box-shadow:0 18px 40px rgba(249,115,22,0.18), 0 4px 12px rgba(0,0,0,0.12);
  background:linear-gradient(90deg, rgba(255,255,255,0.18), rgba(255,255,255,0.06));
  outline: none;
}

/* ORDERS button: visually matches MEALS but with a cooler accent */
.nav-links .orders-button{
  /* inherit sizing/shape from .meals-button */
  display:inline-block;
  width:88%;
  text-align:center;
  padding:12px 10px;
  border-radius:10px;
  font-weight:800;
  color:#fff;
  text-decoration:none;
  background: linear-gradient(90deg, rgba(255,255,255,0.06), rgba(255,255,255,0.02));
  border:1px solid rgba(255,255,255,0.06);
  box-shadow:0 6px 18px rgba(0,0,0,0.06);
  transition: transform .18s ease, box-shadow .18s ease, background .18s;
  will-change:transform,box-shadow;
  /* subtle visual difference: slight bluish tint on hover (accent) */
}
.nav-links .orders-button:hover{
  transform:scale(1.06);
  box-shadow:0 18px 40px rgba(30,64,120,0.16);
  background: linear-gradient(90deg, rgba(255,255,255,0.18), rgba(255,255,255,0.06));
  outline: none;
}
.nav-links .orders-button:active{
  transform: translateY(-2px) scale(.995);
}

/* FEEDBACK button: same font/size/effect as ORDERS, links to feedback page */
.nav-links .feedback-button{
  /* inherit sizing/shape from .meals-button */
  display:inline-block;
  width:88%;
  text-align:center;
  padding:12px 10px;
  border-radius:10px;
  font-weight:800;
  color:#fff;
  text-decoration:none;
  background: linear-gradient(90deg, rgba(255,255,255,0.06), rgba(255,255,255,0.02));
  border:1px solid rgba(255,255,255,0.06);
  box-shadow:0 6px 18px rgba(0,0,0,0.06);
  transition: transform .18s ease, box-shadow .18s ease, background .18s;
  will-change:transform,box-shadow;
}
.nav-links .feedback-button:hover{
  transform:scale(1.06);
  box-shadow:0 18px 40px rgba(30,64,120,0.16);
  background: linear-gradient(90deg, rgba(255,255,255,0.18), rgba(255,255,255,0.06));
  outline: none;
}
.nav-links .feedback-button:active{
  transform: translateY(-2px) scale(.995);
}


/* ---- restore meal-card hover effects ---- */
.meal-card{
  /* ...existing properties ... */
  transition:transform .18s cubic-bezier(.2,.9,.3,1), box-shadow .18s ease;
}
.meal-card:hover{
  transform: translateY(-8px);
  box-shadow: 0 20px 50px rgba(16,32,56,0.14);
}
.meal-card:active{
  transform: translateY(-3px) scale(.995);
}

/* keep / reinforce image zoom on hover */
.meal-card:hover .meal-image img{
  transform: scale(1.06) translateY(-3px);
  filter: brightness(1.04) saturate(1.04);
}

/* ---- pager arrow effects ---- */
.pager-fixed .pc-btn{
  transition: transform .14s ease, box-shadow .14s ease, opacity .12s;
  will-change: transform, box-shadow;
}
.pager-fixed .pc-btn:hover{
  transform: translateY(-3px) scale(1.06);
  box-shadow: 0 16px 36px rgba(30,58,95,0.18);
  cursor: pointer;
  opacity: 1;
}
.pager-fixed .pc-btn:active{
  transform: translateY(-1px) scale(0.98);
  box-shadow: 0 10px 24px rgba(30,58,95,0.16);
}

/* ---- move reservation messages to bottom-center above pager ---- */
/* replace previous #messages rule with this fixed bottom overlay */
#messages{
  position: fixed;
  left: 240px;                      /* align with content area (respect sidebar) */
  width: calc(100% - 240px);
  bottom: 110px;                    /* place above pager (pager is bottom:20px) */
  display: flex;
  justify-content: center;
  pointer-events: none;
  z-index: 95;                       /* above pager (60) and floating gif (90) */
  padding: 0 12px;
  box-sizing: border-box;
}
#messages .small-msg{
  pointer-events: auto;
  margin: 0;
  box-shadow: 0 10px 30px rgba(16,32,56,0.12);
}

/* responsive adjustment for narrow screens */
@media (max-width:720px){
  #messages{ left:0; width:100%; padding: 0 12px; }
}

/* GCash QR Codes Gallery Panel (right side) - UPDATED: carousel style */
#qrCodesPanel {
  position: fixed;
  right: 12px;
  top: 60px;
  width: 280px;
  max-height: calc(100vh - 80px);
  background: #fff;
  border-radius: 8px;
  box-shadow: 0 8px 24px rgba(16,32,56,0.12);
  padding: 12px;
  z-index: 340;
  display: flex;
  flex-direction: column;
  gap: 10px;
  font-family: "Segoe UI", Arial, sans-serif;
  border: 1px solid #e6e9ee;
}
#qrCodesPanel .title { font-size: 13px; color: #102030; font-weight: 700; padding: 0 4px; }
#qrCodesPanel .carousel { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 0; }
#qrCodesPanel .qr-image { width: 100%; height: 240px; border-radius: 6px; overflow: hidden; border: 1px solid #e6e9ee; display: flex; align-items: center; justify-content: center; background: #f9fafb; }
#qrCodesPanel .qr-image img { width: 100%; height: 100%; object-fit: cover; display: block; }
#qrCodesPanel .qr-name { font-size: 12px; color: #102030; font-weight: 700; text-align: center; margin-top: 8px; }
#qrCodesPanel .empty { font-size: 11px; color: #6b7280; text-align: center; padding: 12px 4px; }
#qrCodesPanel .slider-controls { display: flex; gap: 8px; align-items: center; justify-content: center; margin-top: 8px; }
#qrCodesPanel .slider-btn { background: #1e3a5f; color: #fff; border: 0; padding: 6px 10px; border-radius: 6px; cursor: pointer; font-weight: 700; font-size: 12px; }
#qrCodesPanel .slider-btn:disabled { opacity: 0.5; cursor: not-allowed; }

/* GCash QR Codes Gallery Panel (right side) - REPLACED: new carousel script */
#qrCodesPanel {
  position: fixed;
  right: 12px;
  top: 60px;
  width: 280px;
  max-height: calc(100vh - 80px);
  background: #fff;
  border-radius: 8px;
  box-shadow: 0 8px 24px rgba(16,32,56,0.12);
  padding: 12px;
  z-index: 340;
  display: flex;
  flex-direction: column;
  gap: 10px;
  font-family: "Segoe UI", Arial, sans-serif;
  border: 1px solid #e6e9ee;
}
#qrCodesPanel .title { font-size: 13px; color: #102030; font-weight: 700; padding: 0 4px; }
#qrCodesPanel .carousel { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 0; }
#qrCodesPanel .qr-image { width: 100%; height: 240px; border-radius: 6px; overflow: hidden; border: 1px solid #e6e9ee; display: flex; align-items: center; justify-content: center; background: #f9fafb; }
#qrCodesPanel .qr-image img { width: 100%; height: 100%; object-fit: cover; display: block; }
#qrCodesPanel .qr-name { font-size: 12px; color: #102030; font-weight: 700; text-align: center; margin-top: 8px; }
#qrCodesPanel .empty { font-size: 11px; color: #6b7280; text-align: center; padding: 12px 4px; }
#qrCodesPanel .slider-controls { display: flex; gap: 8px; align-items: center; justify-content: center; margin-top: 8px; }
#qrCodesPanel .slider-btn { background: #1e3a5f; color: #fff; border: 0; padding: 6px 10px; border-radius: 6px; cursor: pointer; font-weight: 700; font-size: 12px; }
#qrCodesPanel .slider-btn:disabled { opacity: 0.5; cursor: not-allowed; }

#qrCodesPanel {
  position: fixed;
  right: 12px;
  top: 60px;
  width: 280px;
  max-height: calc(100vh - 80px);
  background: #fff;
  border-radius: 8px;
  box-shadow: 0 8px 24px rgba(16,32,56,0.12);
  padding: 12px;
  z-index: 340;
  display: flex;
  flex-direction: column;
  gap: 10px;
  font-family: "Segoe UI", Arial, sans-serif;
  border: 1px solid #e6e9ee;
}
#qrCodesPanel .title { font-size: 13px; color: #102030; font-weight: 700; padding: 0 4px; }
#qrCodesPanel .carousel { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 0; }
#qrCodesPanel .qr-image { width: 100%; height: 240px; border-radius: 6px; overflow: hidden; border: 1px solid #e6e9ee; display: flex; align-items: center; justify-content: center; background: #f9fafb; }
#qrCodesPanel .qr-image img { width: 100%; height: 100%; object-fit: cover; display: block; }
#qrCodesPanel .qr-name { font-size: 12px; color: #102030; font-weight: 700; text-align: center; margin-top: 8px; }
#qrCodesPanel .empty { font-size: 11px; color: #6b7280; text-align: center; padding: 12px 4px; }
#qrCodesPanel .slider-controls { display: flex; gap: 8px; align-items: center; justify-content: center; margin-top: 8px; }
#qrCodesPanel .slider-btn { background: #1e3a5f; color: #fff; border: 0; padding: 6px 10px; border-radius: 6px; cursor: pointer; font-weight: 700; font-size: 12px; }
#qrCodesPanel .slider-btn:disabled { opacity: 0.5; cursor: not-allowed; }

/* GCash QR Codes Gallery Panel (right side) - REPLACED: new carousel script */
#qrCodesPanel {
  position: fixed;
  right: 12px;
  top: 60px;
  width: 280px;
  max-height: calc(100vh - 80px);
  background: #fff;
  border-radius: 8px;
  box-shadow: 0 8px 24px rgba(16,32,56,0.12);
  padding: 12px;
  z-index: 340;
  display: flex;
  flex-direction: column;
  gap: 10px;
  font-family: "Segoe UI", Arial, sans-serif;
  border: 1px solid #e6e9ee;
}
#qrCodesPanel .title { font-size: 13px; color: #102030; font-weight: 700; padding: 0 4px; }
#qrCodesPanel .carousel { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 0; }
#qrCodesPanel .qr-image { width: 100%; height: 240px; border-radius: 6px; overflow: hidden; border: 1px solid #e6e9ee; display: flex; align-items: center; justify-content: center; background: #f9fafb; }
#qrCodesPanel .qr-image img { width: 100%; height: 100%; object-fit: cover; display: block; }
#qrCodesPanel .qr-name { font-size: 12px; color: #102030; font-weight: 700; text-align: center; margin-top: 8px; }
#qrCodesPanel .empty { font-size: 11px; color: #6b7280; text-align: center; padding: 12px 4px; }
#qrCodesPanel .slider-controls { display: flex; gap: 8px; align-items: center; justify-content: center; margin-top: 8px; }
#qrCodesPanel .slider-btn { background: #1e3a5f; color: #fff; border: 0; padding: 6px 10px; border-radius: 6px; cursor: pointer; font-weight: 700; font-size: 12px; }
#qrCodesPanel .slider-btn:disabled { opacity: 0.5; cursor: not-allowed; }

#qrCodesPanel {
  position: fixed;
  right: 12px;
  top: 60px;
  width: 280px;
  max-height: calc(100vh - 80px);
  background: #fff;
  border-radius: 8px;
  box-shadow: 0 8px 24px rgba(16,32,56,0.12);
  padding: 12px;
  z-index: 340;
  display: flex;
  flex-direction: column;
  gap: 10px;
  font-family: "Segoe UI", Arial, sans-serif;
  border: 1px solid #e6e9ee;
}
#qrCodesPanel .title { font-size: 13px; color: #102030; font-weight: 700; padding: 0 4px; }
#qrCodesPanel .carousel { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 0; }
#qrCodesPanel .qr-image { width: 100%; height: 240px; border-radius: 6px; overflow: hidden; border: 1px solid #e6e9ee; display: flex; align-items: center; justify-content: center; background: #f9fafb; }
#qrCodesPanel .qr-image img { width: 100%; height: 100%; object-fit: cover; display: block; }
#qrCodesPanel .qr-name { font-size: 12px; color: #102030; font-weight: 700; text-align: center; margin-top: 8px; }
#qrCodesPanel .empty { font-size: 11px; color: #6b7280; text-align: center; padding: 12px 4px; }
#qrCodesPanel .slider-controls { display: flex; gap: 8px; align-items: center; justify-content: center; margin-top: 8px; }
#qrCodesPanel .slider-btn { background: #1e3a5f; color: #fff; border: 0; padding: 6px 10px; border-radius: 6px; cursor: pointer; font-weight: 700; font-size: 12px; }
#qrCodesPanel .slider-btn:disabled { opacity: 0.5; cursor: not-allowed; }

/* GCash QR Codes Gallery Panel (right side) - REPLACED: new carousel script */
#qrCodesPanel {
  position: fixed;
  right: 12px;
  top: 60px;
  width: 280px;
  max-height: calc(100vh - 80px);
  background: #fff;
  border-radius: 8px;
  box-shadow: 0 8px 24px rgba(16,32,56,0.12);
  padding: 12px;
  z-index: 340;
  display: flex;
  flex-direction: column;
  gap: 10px;
  font-family: "Segoe UI", Arial, sans-serif;
  border: 1px solid #e6e9ee;
}
#qrCodesPanel .title { font-size: 13px; color: #102030; font-weight: 700; padding: 0 4px; }
#qrCodesPanel .carousel { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 0; }
#qrCodesPanel .qr-image { width: 100%; height: 240px; border-radius: 6px; overflow: hidden; border: 1px solid #e6e9ee; display: flex; align-items: center; justify-content: center; background: #f9fafb; }
#qrCodesPanel .qr-image img { width: 100%; height: 100%; object-fit: cover; display: block; }
#qrCodesPanel .qr-name { font-size: 12px; color: #102030; font-weight: 700; text-align: center; margin-top: 8px; }
#qrCodesPanel .empty { font-size: 11px; color: #6b7280; text-align: center; padding: 12px 4px; }
#qrCodesPanel .slider-controls { display: flex; gap: 8px; align-items: center; justify-content: center; margin-top: 8px; }
#qrCodesPanel .slider-btn { background: #1e3a5f; color: #fff; border: 0; padding: 6px 10px; border-radius: 6px; cursor: pointer; font-weight: 700; font-size: 12px; }
#qrCodesPanel .slider-btn:disabled { opacity: 0.5; cursor: not-allowed; }

#qrCodesPanel {
  position: fixed;
  right: 12px;
  top: 60px;
  width: 280px;
  max-height: calc(100vh - 80px);
  background: #fff;
  border-radius: 8px;
  box-shadow: 0 8px 24px rgba(16,32,56,0.12);
  padding: 12px;
  z-index: 340;
  display: flex;
  flex-direction: column;
  gap: 10px;
  font-family: "Segoe UI", Arial, sans-serif;
  border: 1px solid #e6e9ee;
}
#qrCodesPanel .title { font-size: 13px; color: #102030; font-weight: 700; padding: 0 4px; }
#qrCodesPanel .carousel { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 0; }
#qrCodesPanel .qr-image { width: 100%; height: 240px; border-radius: 6px; overflow: hidden; border: 1px solid #e6e9ee; display: flex; align-items: center; justify-content: center; background: #f9fafb; }
#qrCodesPanel .qr-image img { width: 100%; height: 100%; object-fit: cover; display: block; }
#qrCodesPanel .qr-name { font-size: 12px; color: #102030; font-weight: 700; text-align: center; margin-top: 8px; }
#qrCodesPanel .empty { font-size: 11px; color: #6b7280; text-align: center; padding: 12px 4px; }
#qrCodesPanel .slider-controls { display: flex; gap: 8px; align-items: center; justify-content: center; margin-top: 8px; }
#qrCodesPanel .slider-btn { background: #1e3a5f; color: #fff; border: 0; padding: 6px 10px; border-radius: 6px; cursor: pointer; font-weight: 700; font-size: 12px; }
#qrCodesPanel .slider-btn:disabled { opacity: 0.5; cursor: not-allowed; }

/* GCash QR Codes Gallery Panel (right side) - REPLACED: new carousel script */
#qrCodesPanel {
  position: fixed;
  right: 12px;
  top: 60px;
  width: 280px;
  max-height: calc(100vh - 80px);
  background: #fff;
  border-radius: 8px;
  box-shadow: 0 8px 24px rgba(16,32,56,0.12);
  padding: 12px;
  z-index: 340;
  display: flex;
  flex-direction: column;
  gap: 10px;
  font-family: "Segoe UI", Arial, sans-serif;
  border: 1px solid #e6e9ee;
}
#qrCodesPanel .title { font-size: 13px; color: #102030; font-weight: 700; padding: 0 4px; }
#qrCodesPanel .carousel { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 0; }
#qrCodesPanel .qr-image { width: 100%; height: 240px; border-radius: 6px; overflow: hidden; border: 1px solid #e6e9ee; display: flex; align-items: center; justify-content: center; background: #f9fafb; }
#qrCodesPanel .qr-image img { width: 100%; height: 100%; object-fit: cover; display: block; }
#qrCodesPanel .qr-name { font-size: 12px; color: #102030; font-weight: 700; text-align: center; margin-top: 8px; }
#qrCodesPanel .empty { font-size: 11px; color: #6b7280; text-align: center; padding: 12px 4px; }
#qrCodesPanel .slider-controls { display: flex; gap: 8px; align-items: center; justify-content: center; margin-top: 8px; }
#qrCodesPanel .slider-btn { background: #1e3a5f; color: #fff; border: 0; padding: 6px 10px; border-radius: 6px; cursor: pointer; font-weight: 700; font-size: 12px; }
#qrCodesPanel .slider-btn:disabled { opacity: 0.5; cursor: not-allowed; }

/* NEW: carousel styles for QR code gallery */
#qrGalleryContainer {
  position: relative;
  width: 100%;
  overflow: hidden;
  border-radius: 6px;
}

.qr-image {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  height: 240px;
  border-radius: 6px;
  overflow: hidden;
  position: relative;
}

.qr-image img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.slider-controls {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: center;
  margin-top: 8px;
}

.slider-btn {
  background: #1e3a5f;
  color: #fff;
  border: 0;
  padding: 6px 10px;
  border-radius: 6px;
  cursor: pointer;
  font-weight: 700;
  font-size: 12px;
}

.slider-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

/* Hide empty state by default, shown via JS when no images are present */
.empty {
  display: none;
  font-size: 11px;
  color: #6b7280;
  text-align: center;
  padding: 12px 4px;
}
</style>
<head>

<!-- LEFT SIDEBAR NAVBAR -->
<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png');"></div>

  <!-- new branch label that changes per page -->
  <div id="branchLabel" class="branch-label">ANNEX</div>

  <!-- show logged in user name under the branch label -->
  <div class="nav-user"><?php echo htmlspecialchars($user_name); ?></div>

  <!-- added nav links with non‑redirecting MEALS button -->
  <div class="nav-links">
    <a href="reservation.php" class="meals-button">MEALS</a>
    <a href="orders_students.php" class="meals-button orders-button">ORDERS</a>
    <a href="feedback.php" class="meals-button feedback-button">FEEDBACK</a>
    <!-- Reviews button matching Meals button styling -->
    <a href="reviews.php" class="meals-button" id="reviewsLink">REVIEWS</a>
  </div>
  

  <div class="nav-bottom">
    <a href="logout.php">Logout</a>
  </div>
</div>

<!-- replaced the old messages element with a small check mark indicator -->
<div id="saveCheck" class="save-check" aria-hidden="true">✓</div>

<?php if (!empty($upload_msg) || !empty($send_msg) || !empty($confirm_msg)): ?>
  <div style="margin-left:240px;max-width:1100px;margin:18px auto;padding:10px 14px;border-radius:8px;background:#f1fdf6;color:#064e2a;box-shadow:0 8px 20px rgba(16,32,56,0.04);">
    <?php
      if (!empty($upload_msg)) echo '<div>' . htmlspecialchars($upload_msg) . '</div>';
      if (!empty($send_msg)) echo '<div>' . htmlspecialchars($send_msg) . '</div>';
      if (!empty($confirm_msg)) echo '<div>' . htmlspecialchars($confirm_msg) . '</div>';
    ?>
  </div>
<?php endif; ?>

<?php
// collect student-created orders from student_orders for this user (most recent first)
$orders = [];

$stmt = $mysqli->prepare("SELECT id, meal, pickup_time, created_at, source, paid, forwarded, forwarded_at, quantity FROM student_orders WHERE user_id = ? OR user_name = ? ORDER BY created_at DESC");
if ($stmt) {
    $stmt->bind_param('is', $user_id, $user_name);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        // do NOT expand into per-unit rows; keep one row per student_orders with its quantity
        $orders[] = [
            'id'            => $r['id'],
            'meal'          => $r['meal'],
            'pickup'        => $r['pickup_time'],
            'src_table'     => 'student_orders',
            'created_at'    => $r['created_at'],
            'paid'          => (int)$r['paid'],
            'forwarded'     => (int)$r['forwarded'],
            'forwarded_at'  => $r['forwarded_at'],
            'source'        => $r['source'],
            'quantity'      => (int)($r['quantity'] ?? 1)
        ];
    }
    $stmt->close();
}

// optional: sort combined array by created_at descending (already ordered)
usort($orders, function($a, $b){
    return strtotime($b['created_at']) <=> strtotime($a['created_at']);
});
?>

<div class="pages" id="pages" style="max-width:1100px;margin:60px auto;padding-top:20px;">
  <h2 style="font-size:24px;font-weight:700;margin:0 0 12px 0;color:#102030">My Orders</h2>

  <table style="width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 8px 30px rgba(16,32,56,0.06);">
    <thead>
      <tr style="background:#f7fafc;color:#334155">
        <th style="padding:12px 15px;text-align:left">Meal (Source)</th>
        <th style="padding:12px 15px;text-align:left">Pickup</th>
        <th style="padding:12px 15px;text-align:left">Qty</th>
        <th style="padding:12px 15px;text-align:left">Status</th>
        <th style="padding:12px 15px;text-align:left">Submitted File</th>
        <th style="padding:12px 15px;text-align:left">Action</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($orders)): ?>
        <tr><td colspan="6" style="text-align:center;color:#6b7280;padding:18px">You have no orders yet.</td></tr>
      <?php else: ?>
        <?php foreach ($orders as $o): ?>
        <?php
            // locals
            $orderId  = (int)($o['id'] ?? 0);
            $orderSrc = $o['src_table'] ?? 'orders';
            $meal     = $o['meal'] ?? '';
            $pickup   = $o['pickup'] ?? '';

            // determine source label to avoid undefined variable later
            $sourceLabel = 'ANNEX';
            if (isset($o['src_table'])) {
                if ($o['src_table'] === 'ozanam_orders') {
                    $sourceLabel = 'OZANAM';
                } elseif ($o['src_table'] === 'orders') {
                    // safe read of orders.source (may be NULL)
                    $srcVal = null;
                    $gsrc = $mysqli->prepare("SELECT source FROM orders WHERE id = ? LIMIT 1");
                    if ($gsrc) {
                        $gsrc->bind_param('i', $orderId);
                        $gsrc->execute();
                        $grs = $gsrc->get_result();
                        if ($rgs = $grs->fetch_assoc()) $srcVal = $rgs['source'];
                        $gsrc->close();
                    }
                    if ($srcVal === 'ozanam') {
                        $sourceLabel = 'OZANAM';
                    } elseif (is_string($srcVal) && strpos($srcVal, 'staff_') === 0) {
                        $sid = (int)substr($srcVal, 6);
                        $sp = $mysqli->prepare("SELECT branch, name FROM staff_profiles WHERE staff_id = ? LIMIT 1");
                        if ($sp) {
                            $sp->bind_param('i', $sid);
                            $sp->execute();
                            $sr = $sp->get_result();
                            if ($row = $sr->fetch_assoc()) {
                                $sourceLabel = !empty($row['branch']) ? $row['branch'] : ('Staff ' . ($row['name'] ?? $sid));
                            } else {
                                $sourceLabel = 'STAFF';
                            }
                            $sp->close();
                        }
                    }
                } elseif ($o['src_table'] === 'student_orders') {
                    // student staging rows include a 'source' column when created via reservation.php
                    if (!empty($o['source'])) {
                        if ($o['source'] === 'ozanam') {
                            $sourceLabel = 'OZANAM';
                        } elseif (is_string($o['source']) && strpos($o['source'], 'staff_') === 0) {
                            $sid = (int)substr($o['source'], 6);
                            $sp = $mysqli->prepare("SELECT branch, name FROM staff_profiles WHERE staff_id = ? LIMIT 1");
                            if ($sp) {
                                $sp->bind_param('i', $sid);
                                $sp->execute();
                                $sr = $sp->get_result();
                                if ($row = $sr->fetch_assoc()) {
                                    $sourceLabel = !empty($row['branch']) ? $row['branch'] : ('Staff ' . ($row['name'] ?? $sid));
                                } else {
                                    $sourceLabel = 'STAFF';
                                }
                                $sp->close();
                            }
                        }
                    }
                }
            }

            // latest uploaded file for this order (initial render)
            $fileName = '';
            $g = $mysqli->prepare("SELECT filename FROM order_files WHERE table_name = ? AND order_id = ? ORDER BY uploaded_at DESC LIMIT 1");
            if ($g) {
                $g->bind_param('si', $orderSrc, $orderId);
                $g->execute();
                $gr = $g->get_result();
                if ($rw = $gr->fetch_assoc()) $fileName = $rw['filename'];
                $g->close();
            }

            // submission (sent) status (initial render)
            $sent = 0; $sent_at = null;
            $s = $mysqli->prepare("SELECT sent, sent_at FROM order_submissions WHERE table_name = ? AND order_id = ? ORDER BY sent_at DESC LIMIT 1");
            if ($s) {
                $s->bind_param('si', $orderSrc, $orderId);
                $s->execute();
                $sr = $s->get_result();
                if ($rr = $sr->fetch_assoc()) { $sent = (int)$rr['sent']; $sent_at = $rr['sent_at']; }
                $s->close();
            }
            // If this row is a student staging row, consider the forwarded flag as "sent"
            if ($orderSrc === 'student_orders' && !empty($o['forwarded'])) {
                $sent = 1;
                // prefer forwarded_at for the sent timestamp when available
                if (!empty($o['forwarded_at'])) $sent_at = $o['forwarded_at'];
            }
        ?>
        <tr data-src="<?php echo htmlspecialchars($orderSrc); ?>" data-id="<?php echo $orderId; ?>" style="background:#fff;border-bottom:1px solid #e6e9ee">
          <td style="padding:12px 15px">
            <div style="font-weight:700;color:#102030"><?php echo htmlspecialchars($meal); ?></div>
            <div style="font-size:12px;color:#6b7280;margin-top:6px"><?php echo $sourceLabel; ?></div>
          </td>
          <td style="padding:12px 15px"><?php echo htmlspecialchars($pickup); ?></td>
          <td style="padding:12px 15px;text-align:center;font-weight:700"><?php echo (int)($o['quantity'] ?? 1); ?></td>
          <td style="padding:12px 15px">
            <?php if (!empty($o['paid'])): ?>
              <span style="display:inline-block;padding:6px 10px;border-radius:8px;background:#e6ffef;color:#0b5132;font-weight:700;font-size:13px">Paid</span>
            <?php else: ?>
              <span style="display:inline-block;padding:6px 10px;border-radius:8px;background:#fff6ea;color:#8a3b00;font-weight:700;font-size:13px">Pending</span>
            <?php endif; ?>
          </td>
          <td style="padding:12px 15px">
            <?php
              if ($fileName) {
                  $fileUrl = 'uploads/' . rawurlencode($fileName);
                  $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                  $imgExts = ['jpg','jpeg','png','gif','webp','svg'];
                  if (in_array($ext, $imgExts, true)) {
                      // show image thumbnail (linked to full file)
                      echo '<a href="' . htmlspecialchars($fileUrl) . '" target="_blank" style="display:inline-block;line-height:0">';
                      echo '<img src="' . htmlspecialchars($fileUrl) . '" alt="" style="width:120px;height:80px;object-fit:cover;border-radius:6px;border:1px solid rgba(0,0,0,0.04)">';
                      echo '</a>';
                  } else {
                      // non-image: show a small "Open file" button (no filename text)
                      echo '<a href="' . htmlspecialchars($fileUrl) . '" target="_blank" style="display:inline-block;padding:6px 10px;border-radius:8px;background:#f1f5f9;color:#102030;text-decoration:none;font-weight:700">Open file</a>';
                  }
              } else {
                  echo '<span style="color:#9aa4b2">No file</span>';
              }
            ?>
          </td>
          <td style="padding:12px 15px">
            <div style="display:flex;gap:8px;align-items:center">
                <form class="upload-form" method="post" enctype="multipart/form-data" style="margin:0;display:flex;gap:8px;align-items:center">
                    <input type="hidden" name="upload" value="1">
                    <input type="hidden" name="order_id" value="<?php echo $orderId; ?>">
                    <input type="hidden" name="src_table" value="<?php echo htmlspecialchars($orderSrc); ?>">
                    <input type="file" name="order_file" accept="application/pdf,image/*" style="font-size:12px">
                    <button type="submit" style="padding:8px 10px;border-radius:6px;background:#1e3a5f;color:#fff;border:0;font-weight:700;cursor:pointer">Upload</button>
                </form>

                <form method="post" style="margin:0;">
                    <input type="hidden" name="send" value="1">
                    <input type="hidden" name="order_id" value="<?php echo $orderId; ?>">
                    <input type="hidden" name="src_table" value="<?php echo htmlspecialchars($orderSrc); ?>">
                    <button type="submit" style="padding:8px 10px;border-radius:6px;background:<?php echo $sent ? '#0b8043' : '#2563eb'; ?>;color:#fff;border:0;font-weight:700;cursor:pointer">
                        <?php echo $sent ? 'Sent' : 'Send to staff'; ?>
                    </button>
                </form>
            </div>

            <?php if ($sent && $sent_at): ?>
                <div style="font-size:12px;color:#0b5132;margin-top:8px">Sent: <?php echo htmlspecialchars($sent_at); ?></div>
            <?php endif; ?>
          </td>
        </tr>
    <?php endforeach; ?>
<?php endif; ?>
    </tbody>
  </table>
</div>

<!-- GCash QR Codes Gallery Panel (right side) -->
<div id="qrCodesPanel">
  <div class="title">GCash QR Codes</div>
  <div class="carousel" id="qrGalleryContainer">
    <div class="qr-image" id="qrImageDisplay">
      <div class="empty">Loading QR codes...</div>
    </div>
  </div>
  <div class="slider-controls" id="sliderControls" style="display:none;">
    <button class="slider-btn" id="prevSlide" disabled>❮</button>
    <button class="slider-btn" id="nextSlide" disabled>❯</button>
  </div>
</div>

<script>
(function(){
  var imageDisplay = document.getElementById('qrImageDisplay');
  var prevBtn = document.getElementById('prevSlide');
  var nextBtn = document.getElementById('nextSlide');
  var sliderControls = document.getElementById('sliderControls');
  var currentSlide = 0;
  var images = [];

  function loadAllQRCodes() {
    fetch('get_all_meal_images.php', { credentials: 'same-origin' })
      .then(r => r.json())
      .then(json => {
        if (json && json.images && json.images.length > 0) {
          images = json.images;
          currentSlide = 0;
          displaySlide(0);
          
          if (images.length > 1) {
            sliderControls.style.display = 'flex';
            nextBtn.disabled = false;
          } else {
            sliderControls.style.display = 'none';
          }
          prevBtn.disabled = true;
        } else {
          imageDisplay.innerHTML = '<div class="empty">No QR codes uploaded yet</div>';
          sliderControls.style.display = 'none';
          images = [];
        }
      })
      .catch(() => { 
        imageDisplay.innerHTML = '<div class="empty">Could not load QR codes</div>'; 
        sliderControls.style.display = 'none';
        images = [];
      });
  }

  function displaySlide(index) {
    if (index < 0 || index >= images.length) return;
    currentSlide = index;
    
    imageDisplay.innerHTML = '';
    var wrapper = document.createElement('div');
    wrapper.style.width = '100%';
    wrapper.style.height = '100%';
    wrapper.style.display = 'flex';
    wrapper.style.flexDirection = 'column';
    wrapper.style.alignItems = 'center';
    wrapper.style.justifyContent = 'flex-start';
    
    var img = document.createElement('img');
    img.src = 'uploads/' + encodeURIComponent(images[index].filename);
    img.alt = images[index].meal_name + ' QR Code';
    img.style.width = '100%';
    img.style.height = '200px';
    img.style.objectFit = 'cover';
    img.style.display = 'block';
    wrapper.appendChild(img);
    
    var label = document.createElement('div');
    label.style.width = '100%';
    label.style.fontSize = '12px';
    label.style.color = '#102030';
    label.style.fontWeight = '700';
    label.style.textAlign = 'center';
    label.style.padding = '8px 4px';
    label.style.boxSizing = 'border-box';
    label.style.background = '#f9fafb';
    label.style.borderTop = '1px solid #e6e9ee';
    label.textContent = images[index].meal_name;
    wrapper.appendChild(label);
    
    imageDisplay.appendChild(wrapper);
    
    prevBtn.disabled = (index === 0);
    nextBtn.disabled = (index === images.length - 1);
  }

  prevBtn.addEventListener('click', function() {
    if (currentSlide > 0) {
      displaySlide(currentSlide - 1);
    }
  });

  nextBtn.addEventListener('click', function() {
    if (currentSlide < images.length - 1) {
      displaySlide(currentSlide + 1);
    }
  });

  // Load on page load
  loadAllQRCodes();
  
  // Reload every 10 seconds to show newly uploaded QR codes
  setInterval(loadAllQRCodes, 10000);
})();
</script>

