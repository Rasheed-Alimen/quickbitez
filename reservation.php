<?php
session_start();
require_once __DIR__ . '/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'Student';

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

// NEW: create pickup_slots table to track per-day reserved counts and limits
$mysqli->query("CREATE TABLE IF NOT EXISTS `pickup_slots` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `slot_date` DATE NOT NULL,
    `pickup_time` VARCHAR(50) NOT NULL,
    `reserved_count` INT NOT NULL DEFAULT 0,
    `slot_limit` INT NOT NULL DEFAULT 10,
    UNIQUE KEY(slot_date, pickup_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// NOTE: Creating TRIGGERs requires additional DB privileges which may not be available
// in your hosting environment (you saw "TRIGGER command denied"). Instead of relying on
// database triggers, update pickup_slots from the application when you DELETE an order.
// The trigger creation lines have been removed to avoid the permission error.
//
// Example application-level snippet to run when deleting an order (use in your PHP delete handlers):
//   // fetch order quantity and created_at/pickup_time first
//   $q = $mysqli->prepare("SELECT quantity, created_at, pickup_time FROM orders WHERE id = ? LIMIT 1");
//   $q->bind_param('i', $orderId); $q->execute(); $r = $q->get_result()->fetch_assoc();
//   $qty = (int)($r['quantity'] ?? 1);
//   $slot_date = date('Y-m-d', strtotime($r['created_at']));
//   $pickup_time = $r['pickup_time'];
//   // decrement reserved_count safely
//   $u = $mysqli->prepare("UPDATE pickup_slots SET reserved_count = GREATEST(reserved_count - ?,0) WHERE slot_date = ? AND pickup_time = ?");
//   $u->bind_param('iss', $qty, $slot_date, $pickup_time); $u->execute();
//
// If you want, I can apply this exact update in your staff_dashboard.php / staff_dashboard_sofia.php / staff_dashboard_custom.php delete handlers so reservations remain consistent without triggers.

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
    $qty = (int)($_POST['qty'] ?? 1);                    // <-- accept quantity
    // accept page from POST (AJAX) or GET (legacy)
    $page = $_POST['page'] ?? $_GET['page'] ?? '';
    $errors = [];

    // validate qty
    if ($qty < 1 || $qty > 5) $errors[] = 'Please select a quantity between 1 and 5.';

    // --- NEW: detect staff pages and map to a staff_id ---
    $source = null; // will be 'ozanam' or 'staff_{id}' or null
    if ($page === '2') {
        // ozanam (unchanged)
        $source = 'ozanam';
        // page 2 must match an ozanam_meals entry
        $chk = $mysqli->prepare("SELECT 1 FROM ozanam_meals WHERE name = ? LIMIT 1");
        if ($chk) {
            $chk->bind_param('s', $meal);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows === 0) $errors[] = 'Please select a valid OZANAM meal.';
            $chk->close();
        } else {
            $errors[] = 'Database error (ozanam meals check).';
        }
    } elseif (is_numeric($page) && intval($page) > 2) {
        // staff page: determine which staff this page corresponds to (order by name ASC as pages were built)
        $pnum = intval($page);
        $offset = max(0, $pnum - 3); // page=3 -> offset 0 (first staff)
        $staffRow = null;
        $q = $mysqli->query("SELECT staff_id FROM staff_profiles ORDER BY name ASC LIMIT " . intval($offset) . ",1");
        if ($q && ($sr = $q->fetch_assoc())) {
            $staff_id_for_page = (int)$sr['staff_id'];
            $source = 'staff_' . $staff_id_for_page;

            // validate meal exists in that staff's custom meals
            $chk = $mysqli->prepare("SELECT 1 FROM staff_custom_meals WHERE staff_id = ? AND name = ? LIMIT 1");
            if ($chk) {
                $chk->bind_param('is', $staff_id_for_page, $meal);
                $chk->execute();
                $chk->store_result();
                if ($chk->num_rows === 0) $errors[] = 'Please select a valid meal for this staff page.';
                $chk->close();
            } else {
                $errors[] = 'Database error (staff meals check).';
            }
        } else {
            $errors[] = 'Invalid staff page selected.';
        }
    } else {
        // existing main meals validation (ANNEX / default pages)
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

    // ensure student_orders exists (students' staging area; staff dashboards do not read this)
    $mysqli->query("CREATE TABLE IF NOT EXISTS student_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        user_name VARCHAR(150) NOT NULL,
        meal VARCHAR(255) NOT NULL,
        pickup_time VARCHAR(50) NOT NULL,
        source VARCHAR(50) DEFAULT NULL, /* e.g. 'ozanam' or 'staff_123' */
        quantity INT NOT NULL DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // --------- NEW: enforce per-time limit transactionally (consider qty) ----------
    $slot_limit_default = 10;
    $slot_date = date('Y-m-d');

    $mysqli->begin_transaction();

    try {
        // lock existing row for this date+time
        $sel = $mysqli->prepare("SELECT reserved_count, slot_limit FROM pickup_slots WHERE slot_date = ? AND pickup_time = ? FOR UPDATE");
        if (!$sel) throw new Exception('Database error (slot select prepare).');
        $sel->bind_param('ss', $slot_date, $pickup);
        $sel->execute();
        $sel->store_result();

        $reserved_count = 0;
        $slot_limit = $slot_limit_default;

        if ($sel->num_rows > 0) {
            $sel->bind_result($reserved_count_db, $slot_limit_db);
            $sel->fetch();
            $reserved_count = intval($reserved_count_db);
            $slot_limit = intval($slot_limit_db);
        } else {
            // no row yet — compute current reserved total as SUM(quantity)
            $cnt1 = 0; $cnt2 = 0;
            $q1 = $mysqli->prepare("SELECT IFNULL(SUM(quantity),0) FROM orders WHERE DATE(created_at) = CURDATE() AND pickup_time = ?");
            if ($q1) { $q1->bind_param('s', $pickup); $q1->execute(); $q1->bind_result($cnt1); $q1->fetch(); $q1->close(); }
            $q2 = $mysqli->prepare("SELECT IFNULL(SUM(quantity),0) FROM student_orders WHERE DATE(created_at) = CURDATE() AND pickup_time = ?");
            if ($q2) { $q2->bind_param('s', $pickup); $q2->execute(); $q2->bind_result($cnt2); $q2->fetch(); $q2->close(); }
            $reserved_count = intval($cnt1) + intval($cnt2);
            $slot_limit = $slot_limit_default;
        }
        $sel->close();

        if ($reserved_count + $qty > $slot_limit) {
            $mysqli->rollback();
            echo json_encode(['success' => false, 'errors' => ['Selected pickup time does not have enough remaining slots. Please choose another time or lower quantity.']]);
            exit;
        }

        // increment or insert slot row: add qty to reserved_count
        $up = $mysqli->prepare("INSERT INTO pickup_slots (slot_date, pickup_time, reserved_count, slot_limit) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE reserved_count = reserved_count + ?");
        if (!$up) throw new Exception('Database error (slot upsert prepare).');
        $up->bind_param('ssiii', $slot_date, $pickup, $qty, $slot_limit, $qty);
        if (!$up->execute()) throw new Exception('Database error (slot upsert execute).');
        $up->close();

        // insert into student_orders (student staging) including quantity.
        $stmt = $mysqli->prepare("INSERT INTO student_orders (user_id, user_name, meal, pickup_time, source, quantity) VALUES (?,?,?,?,?,?)");
        $source_param = $source; // could be null, 'ozanam', or 'staff_{id}'
        if ($stmt) $stmt->bind_param('issssi', $user_id, $user_name, $meal, $pickup, $source_param, $qty);

        if (!$stmt) throw new Exception('Database error (insert order stmt).');
        if (!$stmt->execute()) throw new Exception('Could not save reservation.');

        $stmt->close();

        $mysqli->commit();
        echo json_encode(['success' => true, 'message' => 'Reservation saved. Pickup at ' . $times[$pickup] . '.', 'meal'=>$meal, 'pickup'=>$pickup, 'qty'=>$qty]);
        exit;

    } catch (Exception $ex) {
        $mysqli->rollback();
        echo json_encode(['success' => false, 'errors' => [$ex->getMessage() ?: 'Reservation failed.']]);
        exit;
    }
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

// --- NEW: build per-staff pages from staff_profiles + staff_custom_meals ---
// Each registered staff gets their own page showing up to meal_card_count cards.
// These pages are appended after the existing ANNEX/OZANAM pages.
// The pages array structure matches the existing meal item shape.
$staffPages = [];
$staffLabels = ['ANNEX','OZANAM']; // base labels for first two pages

$sp = $mysqli->query("SELECT staff_id, name, branch, meal_card_count FROM staff_profiles ORDER BY name ASC");
if ($sp) {
    while ($prof = $sp->fetch_assoc()) {
        $sid = (int)$prof['staff_id'];
        $limit = max(1, min(6, (int)($prof['meal_card_count'] ?? 6)));
        $smeals = [];
        $stmt = $mysqli->prepare("SELECT name, description, image FROM staff_custom_meals WHERE staff_id = ? ORDER BY created_at DESC LIMIT ?");
        if ($stmt) {
            $stmt->bind_param('ii', $sid, $limit);
            $stmt->execute();
            $sr = $stmt->get_result();
            while ($r = $sr->fetch_assoc()) {
                $smeals[] = [
                    'name' => $r['name'],
                    'desc' => $r['description'],
                    'img'  => ($r['image'] ? ('assets/meals/' . $r['image']) : ''),
                    'available' => true
                ];
            }
            $stmt->close();
        }
        // fill placeholders up to limit
        for ($i = count($smeals); $i < $limit; $i++) {
            $smeals[] = ['name'=>'Coming soon','desc'=>'More items coming soon.','img'=>'','available'=>false];
        }
        // append staff page
        $pages[] = $smeals;
        // add label for JS
        $label = trim($prof['branch'] ?: $prof['name']);
        $staffLabels[] = $label !== '' ? $label : ($prof['name'] ?: ('Staff ' . $sid));
    }
    $sp->close();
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

// NEW: compute remaining slots per time using SUM(quantity) fallback
$time_remaining = [];
foreach ($times as $k => $_label) {
    $remaining = 0;
    $slot_limit = 10; // default

    $p = $mysqli->prepare("SELECT reserved_count, slot_limit FROM pickup_slots WHERE slot_date = CURDATE() AND pickup_time = ? LIMIT 1");
    if ($p) {
        $p->bind_param('s', $k);
        $p->execute();
        $p->store_result();
        if ($p->num_rows > 0) {
            $p->bind_result($reserved_count_db, $slot_limit_db);
            $p->fetch();
            $remaining = max(0, intval($slot_limit_db) - intval($reserved_count_db));
            $slot_limit = intval($slot_limit_db);
        } else {
            // fallback: sum quantities today orders + student_orders
            $cnt_orders = 0; $cnt_students = 0;
            $q1 = $mysqli->prepare("SELECT IFNULL(SUM(quantity),0) FROM orders WHERE DATE(created_at) = CURDATE() AND pickup_time = ?");
            if ($q1) { $q1->bind_param('s',$k); $q1->execute(); $q1->bind_result($cnt_orders); $q1->fetch(); $q1->close(); }
            $q2 = $mysqli->prepare("SELECT IFNULL(SUM(quantity),0) FROM student_orders WHERE DATE(created_at) = CURDATE() AND pickup_time = ?");
            if ($q2) { $q2->bind_param('s',$k); $q2->execute(); $q2->bind_result($cnt_students); $q2->fetch(); $q2->close(); }
            $total = intval($cnt_orders) + intval($cnt_students);
            $remaining = max(0, $slot_limit - $total);
        }
        $p->close();
    } else {
        // in case of DB error default to available slots
        $remaining = $slot_limit;
    }
    $time_remaining[$k] = $remaining;
}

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
  background: #f97316;
  color: white;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 18px 10px;
  box-shadow: 4px 0 14px rgba(0,0,0,0.18);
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

/* visually indicate disabled time buttons */
.time-button[disabled]{
  opacity:0.5;
  cursor:not-allowed;
  pointer-events:none;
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
  /* inherit sizing/shape from .orders-button */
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

/* REVIEWS button: same font/size/effect as MEALS, links to reviews page */
.nav-links .reviews-button{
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
.nav-links .reviews-button:hover{
  transform:scale(1.06);
  box-shadow:0 18px 40px rgba(30,64,120,0.16);
  background: linear-gradient(90deg, rgba(255,255,255,0.18), rgba(255,255,255,0.06));
  outline: none;
}
.nav-links .reviews-button:active{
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

/* ...existing styles continue ... */
.navbar{background:linear-gradient(180deg,#f97316 0%, #fb8b24 100%);box-shadow:4px 0 20px rgba(0,0,0,0.20);backdrop-filter:saturate(1.1)}
.nav-bottom a{transition:opacity .14s ease}
.nav-bottom a:hover{opacity:0.92}
.page .meal-card{transition:transform .18s cubic-bezier(.2,.9,.3,1), box-shadow .18s ease}
.page .meal-card:hover{transform:translateY(-6px);box-shadow:0 18px 40px rgba(16,32,56,0.14)}
.time-button{transition:background .12s ease, transform .12s ease, box-shadow .12s ease}
.time-button:hover{transform:translateY(-1px);box-shadow:0 10px 24px rgba(30,58,95,0.12)}
.time-button:active{transform:translateY(0);box-shadow:0 6px 16px rgba(30,58,95,0.10)}
</style>
</head>
<body>

<!-- LEFT SIDEBAR NAVBAR -->
<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png');"></div>

  <!-- new branch label that changes per page -->
  <div id="branchLabel" class="branch-label">ANNEX</div>

  <!-- show logged in user name under the branch label -->
  <div class="nav-user"><?php echo htmlspecialchars($user_name); ?></div>

  <!-- added nav links with non‑redirecting MEALS button -->
  <div class="nav-links">
    <button class="meals-button" id="mealsButton" type="button" title="Manage Meals" onclick="window.location.href='reservation.php'">MEALS</button>
    <!-- ORDERS button: redirects to orders_students.php -->
    <button class="meals-button orders-button" id="ordersButton" type="button" title="View Orders" onclick="window.location.href='orders_students.php'">ORDERS</button>
    <!-- FEEDBACK button: same font/size/effect as ORDERS, links to feedback page -->
    <button class="meals-button orders-button" id="feedbackButton" type="button" title="Give Feedback" onclick="window.location.href='feedback.php'">FEEDBACK</button>
    <!-- Reviews button: same style/size/design as the Meals button -->
    <button class="meals-button" id="reviewsButton" type="button" title="Reviews" onclick="window.location.href='reviews.php'">REVIEWS</button>
  </div>

  <div class="nav-bottom">
    <a href="logout.php">Logout</a>
  </div>
</div>

<!-- replaced the old messages element with a small check mark indicator -->
<div id="saveCheck" class="save-check" aria-hidden="true">✓</div>

<!-- pages container (only one page visible at a time) -->
<div class="pages" id="pages">
  <?php foreach ($pages as $pindex => $page): ?>
    <div class="page<?php echo $pindex === 0 ? ' active' : ''; ?>" data-page="<?php echo $pindex; ?>">
      <?php foreach ($page as $item): ?>
        <div class="meal-card"
             data-meal="<?php echo htmlspecialchars($item['name']); ?>"
             data-available="<?php
            if (isset($item['available'])) {
                echo $item['available'] ? '1' : '0';
            } else {
                echo (isset($available[$item['name']]) && $item['name'] !== 'Coming soon') ? '1' : '0';
            }
         ?>">
          <div class="meal-image">
            <?php
              // Show the image where available for all pages
              if (!empty($item['img']) && file_exists(__DIR__ . '/' . ltrim($item['img'], '/'))): ?>
                <img src="<?php echo htmlspecialchars($item['img']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
            <?php else: ?>
                Image
            <?php endif; ?>
          </div>
          <div class="meal-title"><?php echo htmlspecialchars($item['name']); ?></div>
          <div class="meal-desc"><?php echo htmlspecialchars($item['desc']); ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</div>

<!-- fixed pager placed outside the pages so it doesn't change layout or cause scrolling -->
<div class="pager-fixed" aria-hidden="false">
  <button id="pagerPrev" class="pc-btn" type="button" aria-label="Previous">&#9664;</button>
  <div class="pc-dots" id="pagerDots" aria-hidden="true">
    <?php
      // render dots equal to number of pages
      $totalPages = count($pages);
      for ($i = 0; $i < $totalPages; $i++) {
          $cls = $i === 0 ? 'dot active' : 'dot';
          echo '<span data-index="' . $i . '" class="' . $cls . '"></span>';
      }
    ?>
  </div>
  <button id="pagerNext" class="pc-btn" type="button" aria-label="Next">&#9654;</button>
</div>

<!-- MODAL -->
<div class="modal-backdrop" id="modalBackdrop">
  <div class="modal">
    <h3 style="margin:0 0 6px 0;color:#1e3a5f;">Reserve: <span id="modalMeal"></span></h3>
    <div style="font-size:13px;color:#444;margin-bottom:6px;">Select pickup time & quantity</div>

    <div class="time-options" id="timeOptions">
      <?php foreach ($times as $k => $label):
          $rem = isset($time_remaining[$k]) ? intval($time_remaining[$k]) : 10;
          $is_full = $rem <= 0;
      ?>
        <button type="button"
                class="time-button"<?php echo $is_full ? ' disabled' : ''; ?>
                data-time="<?php echo htmlspecialchars($k); ?>"
                data-remaining="<?php echo $rem; ?>">
            <?php echo htmlspecialchars($label); ?><?php echo $is_full ? ' (Full)' : ''; ?>
        </button>
      <?php endforeach; ?>
    </div>

    <div style="margin-top:8px;margin-bottom:10px;">
      <label style="font-weight:700;color:#102030;font-size:13px;margin-right:8px">Quantity</label>
      <select id="qtySelect" style="padding:6px;border-radius:6px;border:1px solid #d1d9e6">
        <option value="1">1</option>
        <option value="2">2</option>
        <option value="3">3</option>
        <option value="4">4</option>
        <option value="5">5</option>
      </select>
      <span id="qtyHint" style="margin-left:8px;color:#6b7786;font-size:13px"></span>
    </div>

    <div id="modalError" class="error-msg" style="display:none"></div>

    <div class="actions" style="display:flex;justify-content:flex-end;gap:8px;">
      <button type="button" id="cancelBtn" class="time-button" style="background:#eee;color:#333;">Cancel</button>
      <button type="button" id="confirmBtn" class="time-button" style="background:#1e3a5f;color:#fff;">Confirm</button>
    </div>
  </div>
</div>

<script>
(function(){
  const modal = document.getElementById('modalBackdrop');
  const modalMeal = document.getElementById('modalMeal');
  const timeOptions = document.getElementById('timeOptions');
  const confirmBtn = document.getElementById('confirmBtn');
  const cancelBtn = document.getElementById('cancelBtn');
  const modalError = document.getElementById('modalError');
  const qtySelect = document.getElementById('qtySelect');
  const qtyHint = document.getElementById('qtyHint');

  // new save check element
  const saveCheckEl = document.getElementById('saveCheck');

  let selectedMeal = '';
  let selectedTime = '';
  let selectedQty = 1;

  function showModal(meal){
    selectedMeal = meal;
    selectedTime = '';
    modalMeal.textContent = meal;
    modalError.style.display = 'none';
    Array.from(timeOptions.querySelectorAll('.time-button')).forEach(b => b.classList.remove('selected'));
    modal.style.display = 'flex';
  }
  function hideModal(){ modal.style.display = 'none'; }

  // expose for other scripts
  window.showModal = showModal;
  window.hideModal = hideModal;

  // delegate clicks on meal cards inside the pages container
  const pagesContainer = document.getElementById('pages');
  if (pagesContainer) {
    pagesContainer.addEventListener('click', function(e){
      let card = e.target.closest('.meal-card');
      if (!card) return;
      // prevent reserving placeholder/unavailable items
      if (card.getAttribute('data-available') === '0') {
        alert('This item is not available for reservation.');
        return;
      }
      const meal = card.getAttribute('data-meal');
      showModal(meal);
    });
  }

  function updateQtyHintForSelectedTime(btn) {
    if (!btn) { qtyHint.textContent = ''; return; }
    const rem = parseInt(btn.getAttribute('data-remaining') || '0', 10);
    // limit qtySelect to remaining slots (UI guidance)
    const allowed = Math.min(5, Math.max(1, rem));
    qtySelect.value = String(Math.min(selectedQty, allowed));
    qtyHint.textContent = rem + ' slot' + (rem===1 ? '' : 's') + ' remaining';
  }

  timeOptions.addEventListener('click', function(e){
    const btn = e.target.closest('.time-button');
    if (!btn) return;
    // prevent selecting a full/disabled time
    if (btn.disabled || btn.getAttribute('data-remaining') === '0') {
      modalError.textContent = 'This time slot is full. Please choose another time.';
      modalError.style.display = 'block';
      return;
    }
    Array.from(timeOptions.querySelectorAll('.time-button')).forEach(b => b.classList.remove('selected'));
    btn.classList.add('selected');
    selectedTime = btn.getAttribute('data-time');
    updateQtyHintForSelectedTime(btn);
  });

  qtySelect.addEventListener('change', function(){ selectedQty = parseInt(this.value,10) || 1; });

  cancelBtn.addEventListener('click', hideModal);

  // helper: briefly show the small check at bottom-left
  let _saveCheckTimeout = null;
  function showSaveCheck() {
    if (!saveCheckEl) return;
    saveCheckEl.classList.add('show');
    // clear previous timeout if any
    if (_saveCheckTimeout) clearTimeout(_saveCheckTimeout);
    _saveCheckTimeout = setTimeout(() => {
      saveCheckEl.classList.remove('show');
    }, 2500); // visible for 2.5s
  }

  confirmBtn.addEventListener('click', function(){
    modalError.style.display = 'none';
    if (!selectedMeal) {
      modalError.textContent = 'No meal selected.';
      modalError.style.display = 'block';
      return;
    }
    if (!selectedTime) {
      modalError.textContent = 'Please select a pickup time.';
      modalError.style.display = 'block';
      return;
    }
    selectedQty = parseInt(qtySelect.value,10) || 1;

    confirmBtn.disabled = true;
    confirmBtn.textContent = 'Saving...';

    const fd = new FormData();
    fd.append('ajax', '1');
    fd.append('meal', selectedMeal);
    fd.append('pickup', selectedTime);
    fd.append('qty', String(selectedQty)); // <-- send qty

    // determine active page index (data-page is zero-based) and send one-based page number
    const activePageEl = document.querySelector('.page.active');
    const pageIndex = activePageEl ? Number(activePageEl.getAttribute('data-page')) : 0;
    const pageParam = String(pageIndex + 1); // page=2 for the second page (ozanam)
    fd.append('page', pageParam);

    fetch(window.location.pathname, { method:'POST', body: fd })
      .then(r => r.json())
      .then(json => {
        confirmBtn.disabled = false;
        confirmBtn.textContent = 'Confirm';
        if (json.success) {
          hideModal();
          // show small check instead of large popup
          showSaveCheck();
        } else {
          modalError.innerHTML = json.errors.map(e => {
            const txt = document.createElement('textarea'); txt.textContent = e; return txt.innerHTML;
          }).join('<br>');
          modalError.style.display = 'block';
        }
      })
      .catch(err => {
        confirmBtn.disabled = false;
        confirmBtn.textContent = 'Confirm';
        modalError.textContent = 'Reservation failed. Please try again.';
        modalError.style.display = 'block';
      });
  });

  modal.addEventListener('click', function(e){
    if (e.target === modal) hideModal();
  });

  function escapeHtml(html) {
    const txt = document.createElement('textarea');
    txt.textContent = html;
    return txt.innerHTML;
  }
})();
</script>

<script>
/* preserve existing modal and reservation JS — add page switching below */
/* existing modal code remains as before ...existing code... */

/* page switching (prev/next/dots) and update branch label */
(function(){
  const pages = Array.from(document.querySelectorAll('.page'));
  const prev = document.getElementById('pagerPrev');
  const next = document.getElementById('pagerNext');
  const dots = Array.from(document.querySelectorAll('#pagerDots .dot'));
  const branchLabel = document.getElementById('branchLabel');

  // branch names generated server-side (ANNEX, OZANAM, then staff labels)
  const branchNames = <?php echo json_encode($staffLabels ?? ['ANNEX','OZANAM']); ?>;
  let idx = 0;

  function setPage(n) {
    idx = Math.max(0, Math.min(pages.length - 1, n));
    pages.forEach((p,i)=> p.classList.toggle('active', i === idx));
    dots.forEach((d,i)=> d.classList.toggle('active', i === idx));
    // update branch label text for the current page
    if (branchLabel) branchLabel.textContent = branchNames[idx] || '';
    // keep viewport stable (no scrolling that would move content)
    window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
  }

  if (prev) prev.addEventListener('click', ()=> setPage(idx - 1));
  if (next) next.addEventListener('click', ()=> setPage(idx + 1));
  dots.forEach(d => d.addEventListener('click', (e) => {
    const i = Number(e.currentTarget.getAttribute('data-index'));
    setPage(i);
  }));

  // ensure existing meal-card click delegation still works (modal)
  const pagesContainer = document.getElementById('pages');
  if (pagesContainer) {
    pagesContainer.addEventListener('click', function(e){
      const card = e.target.closest('.meal-card');
      if (!card) return;
      // respect availability (data-available set to '1' or '0')
      if (card.getAttribute('data-available') === '0') {
        alert('This item is not available for reservation.');
        return;
      }
      const meal = card.getAttribute('data-meal');
      if (typeof showModal === 'function') showModal(meal);
    });
  }

  // initialize
  setPage(0);
})();
</script>



</body>
</html>
