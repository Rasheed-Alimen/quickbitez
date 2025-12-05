<?php
session_start();
require_once __DIR__ . '/db.php';

// --- NEW: load staff users for dropdown (non-destructive) ---
$staffUsers = [];
$su = $mysqli->query("SELECT staff_id, name, branch FROM staff_profiles ORDER BY branch ASC, name ASC");
if ($su) {
    while ($r = $su->fetch_assoc()) $staffUsers[] = $r;
}

// --- NEW: handle feedback submission for sofia/robert and staff_{id} targets ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['target'])) {
    $target = trim($_POST['target']);
    $isStaffTarget = (stripos($target, 'staff_') === 0);

    if ($target === 'sofia' || $target === 'robert' || $isStaffTarget) {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $rating = isset($_POST['rating']) && $_POST['rating'] !== '' ? (int)$_POST['rating'] : null;
        $user_id = (int)($_SESSION['user_id'] ?? 0);

        // determine staff_id and staff_branch
        $staff_id = 0;
        $staff_branch = null;
        if ($isStaffTarget) {
            $staff_id = (int)substr($target, 6);
            $sp = $mysqli->prepare("SELECT branch, name FROM staff_profiles WHERE staff_id = ? LIMIT 1");
            if ($sp) {
                $sp->bind_param('i', $staff_id);
                $sp->execute();
                $sr = $sp->get_result();
                if ($row = $sr->fetch_assoc()) {
                    $staff_branch = !empty($row['branch']) ? $row['branch'] : ($row['name'] ?? null);
                }
                $sp->close();
            }
        } else {
            if ($target === 'sofia') $staff_branch = 'OZANAM';
            if ($target === 'robert') $staff_branch = 'ANNEX';
        }

        // -------------------------
        // ensure feedbacks table exists (central table used by staff pages)
        // -------------------------
        $mysqli->query("CREATE TABLE IF NOT EXISTS `feedbacks` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT NULL,
            `name` VARCHAR(150) DEFAULT NULL,
            `email` VARCHAR(150) DEFAULT NULL,
            `message` TEXT NOT NULL,
            `rating` INT DEFAULT NULL,
            `target` VARCHAR(64) DEFAULT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX(`target`),
            INDEX(`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // insert into feedbacks
        $fbTarget = $isStaffTarget ? 'staff_' . $staff_id : $target; // e.g. 'staff_5' or 'sofia'/'robert'
        $insFb = $mysqli->prepare("INSERT INTO feedbacks (user_id, name, email, message, rating, target) VALUES (?,?,?,?,?,?)");
        if ($insFb) {
            // ensure rating variable is passed (no expression)
            $rForBind = $rating !== null ? (int)$rating : 0;
            $insFb->bind_param('isssis', $user_id, $name, $email, $message, $rForBind, $fbTarget);
            $insFb->execute();
            $insFb->close();
        } else {
            // fallback escaped insert
            $u = (int)$user_id;
            $nq = $mysqli->real_escape_string($name);
            $eq = $mysqli->real_escape_string($email);
            $mq = $mysqli->real_escape_string($message);
            $rq = $rating !== null ? (int)$rating : 'NULL';
            $tq = $mysqli->real_escape_string($fbTarget);
            $mysqli->query("INSERT INTO feedbacks (user_id, name, email, message, rating, target) VALUES ($u, '$nq', '$eq', '$mq', " . ($rq === 'NULL' ? "NULL" : $rq) . ", '$tq')");
        }

        // -------------------------
        // ensure feedback table exists (legacy table used by feedback_custom.php)
        // -------------------------
        $mysqli->query("CREATE TABLE IF NOT EXISTS `feedback` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `staff_id` INT DEFAULT 0,
            `staff_branch` VARCHAR(150) DEFAULT NULL,
            `user_id` INT NULL,
            `user_name` VARCHAR(150) DEFAULT NULL,
            `message` TEXT NOT NULL,
            `rating` TINYINT(1) DEFAULT NULL,
            `is_read` TINYINT(1) DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX(`staff_id`),
            INDEX(`staff_branch`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // insert into legacy feedback table (for compatibility with feedback_custom.php)
        $stmt = $mysqli->prepare("INSERT INTO feedback (staff_id, staff_branch, user_id, user_name, message, rating) VALUES (?,?,?,?,?,?)");
        if ($stmt) {
            $sb = $staff_branch ?: null;
            $uname = $name ?: ($_SESSION['user_name'] ?? 'Anonymous');
            $rval = $rating !== null ? (int)$rating : 0;
            $sid = $staff_id ?: 0;
            // assign to local variable for bind_param (no expression)
            $rvalFinal = $rval;
            $stmt->bind_param('isissi', $sid, $sb, $user_id, $uname, $message, $rvalFinal);
            $stmt->execute();
            $stmt->close();
        } else {
            // fallback escaped insert
            $sid = (int)$staff_id;
            $sbq = $mysqli->real_escape_string($staff_branch ?? '');
            $unameq = $mysqli->real_escape_string($name ?: ($_SESSION['user_name'] ?? 'Anonymous'));
            $msgq = $mysqli->real_escape_string($message);
            $rvalq = $rating !== null ? (int)$rating : 'NULL';
            $mysqli->query("INSERT INTO feedback (staff_id, staff_branch, user_id, user_name, message, rating) VALUES (
                $sid,
                " . ($sbq !== '' ? "'" . $sbq . "'" : "NULL") . ",
                " . (int)$user_id . ",
                '" . $unameq . "',
                '" . $msgq . "',
                " . ($rvalq === 'NULL' ? "NULL" : (int)$rvalq) . "
            )");
        }

        // redirect back with sent indicator
        if ($isStaffTarget) {
            header('Location: feedback.php?sent=staff_' . $staff_id);
        } else {
            header('Location: feedback.php?sent=' . $target);
        }
        exit;
    }
}

if (empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'Student';

// --- NEW: ensure $meals, $meal_images and $ozanamMeals are always defined to avoid notices/errors ---
if (!isset($meals) || !is_array($meals)) {
	$meals = [];
	$meal_images = [];

	// try to load from DB if table exists
	$res = @$mysqli->query("SELECT name, description, image FROM meals ORDER BY name ASC");
	if ($res && $res->num_rows > 0) {
		while ($r = $res->fetch_assoc()) {
			$meals[$r['name']] = $r['description'];
			$meal_images[$r['name']] = $r['image'] ? 'assets/meals/' . $r['image'] : '';
		}
	} else {
		// fallback defaults
		$meals = [
			'Afritada' => 'Afritada - hearty tomato-based stew',
			'Menudo' => 'Menudo - traditional pork stew with veggies',
			'Adobo' => 'Adobo - savory marinated pork/chicken',
			'Tortang Talong' => 'Tortang Talong - grilled eggplant omelette',
			'Chicken' => 'Chicken - classic fried or roasted chicken',
			'Shawarma Rice' => 'Shawarma Rice - rice topped with shawarma-style chicken'
		];
		$meal_images = [
			'Afritada' => 'assets/meals/afritada.jpg',
			'Menudo' => 'assets/meals/menudo.jpg',
			'Adobo' => 'assets/meals/adobo.jpg',
			'Tortang Talong' => 'assets/meals/tortang-talong.jpg',
			'Chicken' => 'assets/meals/chicken.jpg',
			'Shawarma Rice' => 'assets/meals/shawarma-rice.jpg'
		];
	}
}

// ensure ozanamMeals exists as an array
if (!isset($ozanamMeals) || !is_array($ozanamMeals)) {
	$ozanamMeals = [];
	$ozres = @$mysqli->query("SELECT name, description, image FROM ozanam_meals ORDER BY name ASC LIMIT 4");
	if ($ozres && $ozres->num_rows > 0) {
		while ($r = $ozres->fetch_assoc()) {
			$ozanamMeals[] = [
				'name' => $r['name'],
				'desc' => $r['description'],
				'img'  => ($r['image'] ? ('assets/meals/' . $r['image']) : ''),
				'available' => true
			];
		}
	} else {
		// ensure we have an array for later logic even if there are none in DB
		$ozanamMeals = [];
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

// --- NEW: build a meal name -> item map used later when merging reserved items ---
$mealMap = [];
foreach ($mealItemsMain as $mi) {
    if (!empty($mi['name'])) $mealMap[$mi['name']] = $mi;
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
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>QUICKBITE — Feedback</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<link rel="stylesheet" href="assets/style.css">
<style>
body{font-family:Arial,Helvetica,sans-serif;margin:0;padding:0;background:
  radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
  radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%)}
/* keep sidebar styling consistent with other pages (only relevant parts shown) */
.navbar{position:fixed;top:0;left:0;width:240px;height:100vh;background:#f97316;color:#fff;display:flex;flex-direction:column;align-items:center;padding:18px 10px;box-shadow:4px 0 14px rgba(0,0,0,0.18);z-index:100}
.nav-logo{width:140px;height:140px;border-radius:50%;background-size:cover;margin-bottom:12px}

/* branch label under logo (match reservation.php) */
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
.nav-user{margin-top:6px;text-align:center;font-weight:700;font-size:13px;color:rgba(255,255,255,0.95);text-transform:uppercase}
.nav-links{display:flex;flex-direction:column;gap:12px;width:100%;margin-top:12px;align-items:center}
.nav-links .meals-button, .nav-links .orders-button, .nav-links .feedback-button{display:inline-block;width:88%;text-align:center;padding:12px 10px;border-radius:10px;font-weight:800;color:#fff;text-decoration:none;background:linear-gradient(90deg, rgba(255,255,255,0.06), rgba(255,255,255,0.02));border:1px solid rgba(255,255,255,0.06);box-shadow:0 6px 18px rgba(0,0,0,0.06);cursor:pointer}
.nav-links .meals-button:hover, .nav-links .orders-button:hover, .nav-links .feedback-button:hover{transform:scale(1.06);box-shadow:0 18px 40px rgba(0,0,0,0.12);background:linear-gradient(90deg, rgba(255,255,255,0.18), rgba(255,255,255,0.06));outline:none}
.page-wrap{margin-left:240px;padding:24px;box-sizing:border-box}
.form-card{max-width:820px;margin:60px auto;padding:20px;background:#fff;border-radius:12px;border:1px solid #e6e9ee;box-shadow:0 10px 30px rgba(16,32,56,0.06)}
.form-row{display:flex;flex-direction:column;gap:8px;margin-bottom:12px}
.form-row label{font-weight:700;color:#102030}
.form-row input[type=text], .form-row input[type=email], .form-row textarea, .form-row select{width:100%;padding:10px;border:1px solid #d1d9e6;border-radius:8px;font-size:14px}
.btn-submit{padding:10px 16px;background:#1e3a5f;color:#fff;border-radius:8px;border:0;font-weight:800;cursor:pointer}
.note{font-size:13px;color:#6b7786;margin-top:8px}

/* Star rating styles (small addition) */
.star-rating { display:inline-flex; gap:6px; margin-top:6px; }
.star-rating .star { font-size:28px; color:#cbd5e1; cursor:pointer; user-select:none; transition: transform .08s ease, color .12s ease; }
.star-rating .star:hover { transform: translateY(-4px) scale(1.06); color: #ffd166; }
.star-rating .star.selected, .star-rating .star.active { color:#ffb400; transform: translateY(-2px) scale(1.02); }
</style>
</head>
<body>

<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png');"></div>
  <!-- Feedback label styled like ANNEX in reservation.php -->
  <div class="branch-label">FEEDBACK</div>
  
  <div class="nav-user"><?php echo htmlspecialchars($user_name); ?></div>
  <div class="nav-links">
    <a href="reservation.php" class="meals-button">MEALS</a>
    <a href="orders_students.php" class="meals-button orders-button">ORDERS</a>
    <a href="feedback.php" class="meals-button feedback-button active">FEEDBACK</a>
    <!-- Reviews button added to sidebar -->
    <a href="reviews.php" class="meals-button" id="reviewsNav">REVIEWS</a>
  </div>
  <div style="margin-top:auto;margin-bottom:18px"><a href="logout.php" style="color:#fff;text-decoration:none;font-weight:700">Logout</a></div>
</div>

<div class="page-wrap">
  <?php if (!empty($_GET['sent'])): ?>
    <div style="max-width:820px;margin:20px auto;padding:12px;border-radius:8px;background:#eef6ff;color:#0b3b66;border:1px solid #cfe3ff;font-weight:700;text-align:center">
      <?php
        $s = $_GET['sent'];
        if ($s === 'robert') echo 'Feedback sent to ANNEX (Robert). Thank you!';
        elseif ($s === 'sofia') echo 'Feedback sent to OZANAM (Sofia). Thank you!';
        else echo 'Feedback sent. Thank you!';
      ?>
    </div>
  <?php endif; ?>

  <div class="form-card" role="main" aria-labelledby="fbTitle">
    <h2 id="fbTitle" style="margin:0 0 12px 0;color:#102030">Send Feedback</h2>

    <form id="feedbackForm" method="post">
      <div class="form-row">
        <label for="target">Choose target</label>
        <select id="target" name="target" required>
          <!-- keep the original special options -->
          <option value="robert">ANNEX (feedback to Robert)</option>
          <option value="sofia">OZANAM (feedback to Sofia)</option>

          <!-- append staff users dynamically (value = staff_{id}) -->
          <?php foreach ($staffUsers as $s): ?>
            <option value="staff_<?php echo (int)$s['staff_id']; ?>">
              <?php echo htmlspecialchars((!empty($s['branch']) ? $s['branch'] : 'Staff') . (!empty($s['name']) ? ' — ' . $s['name'] : '')); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row">
        <label for="name">Your name</label>
        <input id="name" name="name" type="text" value="<?php echo htmlspecialchars($user_name); ?>" required>
      </div>

      <div class="form-row">
        <label for="email">Email (optional)</label>
        <input id="email" name="email" type="email" placeholder="you@example.com">
      </div>

      <div class="form-row">
        <label for="message">Message</label>
        <textarea id="message" name="message" rows="6" required></textarea>
      </div>

      <div class="form-row" style="align-items:center;">
        <label for="rating">Rating</label>
        <div id="starRating" class="star-rating" role="radiogroup" aria-label="Rate 1 to 5 stars">
          <span class="star" data-value="1" role="radio" aria-checked="false" aria-label="1 star">☆</span>
          <span class="star" data-value="2" role="radio" aria-checked="false" aria-label="2 stars">☆</span>
          <span class="star" data-value="3" role="radio" aria-checked="false" aria-label="3 stars">☆</span>
          <span class="star" data-value="4" role="radio" aria-checked="false" aria-label="4 stars">☆</span>
          <span class="star" data-value="5" role="radio" aria-checked="false" aria-label="5 stars">☆</span>
        </div>
        <input type="hidden" name="rating" id="ratingInput" value="0">
      </div>

      <div style="display:flex;gap:12px;align-items:center">
        <button type="submit" class="btn-submit">Send Feedback</button>
        <div class="note">Choose Annex to send to feedback_robert.php, or Ozanam to send to feedback_sofia.php.</div>
      </div>
    </form>
  </div>
</div>

<script>
(function(){
  const form = document.getElementById('feedbackForm');
  const targetEl = document.getElementById('target');
  const starContainer = document.getElementById('starRating');
  const ratingInput = document.getElementById('ratingInput');

  // updated: post to feedback.php for staff selections and built-in targets
  function getActionForTarget(val){
    // always post to feedback.php for sofia, robert and any staff_{id}
    if (val === 'sofia' || val === 'robert' || val.indexOf('staff_') === 0) return 'feedback.php';
    // fallback: keep current behavior
    return 'feedback.php';
  }

  // star rating behavior
  if (starContainer && ratingInput) {
    let current = 0;
    const stars = Array.from(starContainer.querySelectorAll('.star'));
    function setVisual(n){
      stars.forEach(s => {
        const v = parseInt(s.getAttribute('data-value'),10);
        s.classList.toggle('active', v <= n);
        s.classList.toggle('selected', v <= n);
        s.setAttribute('aria-checked', v === n ? 'true' : 'false');
      });
    }
    stars.forEach(s => {
      s.addEventListener('mouseenter', function(){ setVisual(parseInt(this.dataset.value,10)); });
      s.addEventListener('mouseleave', function(){ setVisual(current); });
      s.addEventListener('click', function(){
        current = parseInt(this.dataset.value,10);
        ratingInput.value = String(current);
        setVisual(current);
      });
      s.tabIndex = 0;
      s.addEventListener('keydown', function(e){ if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.click(); } });
    });
    setVisual(0);
  }

  // set initial action and wire change
  if (form && targetEl) form.action = getActionForTarget(targetEl.value);
  if (targetEl) targetEl.addEventListener('change', function(){ if (form) form.action = getActionForTarget(this.value); });

  // optional: simple client-side validation and confirmation
  if (form) form.addEventListener('submit', function(e){
    // ensure message is not empty (HTML required attribute covers it, but keep JS fallback)
    const msg = document.getElementById('message').value.trim();
    if (!msg) { e.preventDefault(); alert('Please enter a message.'); return; }
    // proceed with default form POST to selected feedback_* endpoint
  });
})();
</script>

</body>
</html>
