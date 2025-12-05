<?php
session_start();
require_once __DIR__ . '/db.php';

// require either user or staff to be logged in
if (empty($_SESSION['user_id']) && empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}

$isStaff = !empty($_SESSION['staff_id']);
$staff_id = $isStaff ? (int)$_SESSION['staff_id'] : 0;
$staff_name = $isStaff ? ($_SESSION['staff_name'] ?? 'Staff') : '';
$user_id = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$user_name = $_SESSION['user_name'] ?? '';

// load branch label for staff (optional)
$branchLabel = '';
if ($isStaff) {
    $ps = $mysqli->prepare("SELECT branch FROM staff_profiles WHERE staff_id = ? LIMIT 1");
    if ($ps) {
        $ps->bind_param('i', $staff_id);
        $ps->execute();
        $res = $ps->get_result();
        if ($r = $res->fetch_assoc()) $branchLabel = $r['branch'] ?? '';
        $ps->close();
    }
}

// ensure tables exist
$mysqli->query("CREATE TABLE IF NOT EXISTS `feedbacks` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150),
    email VARCHAR(150),
    message TEXT,
    rating INT,
    target VARCHAR(64),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$mysqli->query("CREATE TABLE IF NOT EXISTS `reviews` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    staff_id INT,
    branch VARCHAR(150),
    user_name VARCHAR(150),
    rating INT,
    comment TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// fetch all unique branches (ANNEX, OZANAM, and custom staff branches)
$allBranches = [];
$br = $mysqli->query("SELECT DISTINCT branch FROM staff_profiles WHERE branch IS NOT NULL AND branch != '' ORDER BY branch ASC");
if ($br) {
    while ($r = $br->fetch_assoc()) {
        if (!empty($r['branch'])) $allBranches[] = $r['branch'];
    }
}
// ensure ANNEX and OZANAM are in the list (even if no staff profile exists)
if (!in_array('ANNEX', $allBranches)) $allBranches[] = 'ANNEX';
if (!in_array('OZANAM', $allBranches)) $allBranches[] = 'OZANAM';
sort($allBranches);

// handle AJAX filter request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax']) && $_POST['ajax'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    
    $filterBranch = trim($_POST['branch'] ?? '');
    $feedback = [];
    
    // fetch from feedbacks table and map target to branch name
    $res = $mysqli->query("SELECT id, name, email, message, rating, target, created_at FROM feedbacks ORDER BY created_at DESC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            // map target to branch name (sofia->OZANAM, robert->ANNEX, staff_N->branch from profile)
            $displayBranch = $row['target'];
            if ($row['target'] === 'sofia') {
                $displayBranch = 'OZANAM';
            } elseif ($row['target'] === 'robert') {
                $displayBranch = 'ANNEX';
            } elseif (stripos($row['target'], 'staff_') === 0) {
                $sid = (int)substr($row['target'], 6);
                $sp = $mysqli->prepare("SELECT branch FROM staff_profiles WHERE staff_id = ? LIMIT 1");
                if ($sp) {
                    $sp->bind_param('i', $sid);
                    $sp->execute();
                    $sr = $sp->get_result();
                    if ($sr_row = $sr->fetch_assoc()) {
                        $displayBranch = $sr_row['branch'] ?: $displayBranch;
                    }
                    $sp->close();
                }
            }
            
            // filter by branch if specified (compare exact match now)
            if ($filterBranch !== '' && $filterBranch !== 'all' && $displayBranch !== $filterBranch) {
                continue;
            }
            
            $feedback[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'email' => $row['email'],
                'message' => $row['message'],
                'rating' => $row['rating'],
                'branch' => $displayBranch,
                'created_at' => $row['created_at'],
                'type' => 'feedback'
            ];
        }
    }
    
    // fetch from reviews table
    $res = $mysqli->query("SELECT id, branch, user_name, rating, comment, created_at FROM reviews ORDER BY created_at DESC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            // filter by branch if specified (exact match)
            if ($filterBranch !== '' && $filterBranch !== 'all' && $row['branch'] !== $filterBranch) {
                continue;
            }
            
            $feedback[] = [
                'id' => $row['id'],
                'name' => $row['user_name'],
                'email' => '',
                'message' => $row['comment'],
                'rating' => $row['rating'],
                'branch' => $row['branch'],
                'created_at' => $row['created_at'],
                'type' => 'review'
            ];
        }
    }
    
    // sort by date descending
    usort($feedback, function($a, $b) { return strtotime($b['created_at']) <=> strtotime($a['created_at']); });
    
    echo json_encode(['success' => true, 'reviews' => $feedback]);
    exit;
}

// initial load: fetch all feedback and reviews
$feedback = [];

// from feedbacks table
$res = $mysqli->query("SELECT id, name, email, message, rating, target, created_at FROM feedbacks ORDER BY created_at DESC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $displayBranch = $row['target'];
        if ($row['target'] === 'sofia') $displayBranch = 'OZANAM';
        elseif ($row['target'] === 'robert') $displayBranch = 'ANNEX';
        elseif (stripos($row['target'], 'staff_') === 0) {
            $sid = (int)substr($row['target'], 6);
            $sp = $mysqli->prepare("SELECT branch FROM staff_profiles WHERE staff_id = ? LIMIT 1");
            if ($sp) {
                $sp->bind_param('i', $sid);
                $sp->execute();
                $sr = $sp->get_result();
                if ($sr_row = $sr->fetch_assoc()) $displayBranch = $sr_row['branch'] ?? $displayBranch;
                $sp->close();
            }
        }
        
        $feedback[] = [
            'id' => $row['id'],
            'name' => $row['name'],
            'email' => $row['email'],
            'message' => $row['message'],
            'rating' => $row['rating'],
            'branch' => $displayBranch,
            'created_at' => $row['created_at'],
            'type' => 'feedback'
        ];
    }
}

// from reviews table
$res = $mysqli->query("SELECT id, branch, user_name, rating, comment, created_at FROM reviews ORDER BY created_at DESC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $feedback[] = [
            'id' => $row['id'],
            'name' => $row['user_name'],
            'email' => '',
            'message' => $row['comment'],
            'rating' => $row['rating'],
            'branch' => $row['branch'],
            'created_at' => $row['created_at'],
            'type' => 'review'
        ];
    }
}

// sort by date descending
usort($feedback, function($a, $b) { return strtotime($b['created_at']) <=> strtotime($a['created_at']); });
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Reviews - QUICKBITE</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<link rel="stylesheet" href="assets/style.css">
<style>
/* NAVBAR copied from reservation.php (buttons, sizes, font) */
body{font-family:Arial,Helvetica,sans-serif;margin:0;padding:0;background:
  radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
  radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%)}
.navbar{position:fixed;top:0;left:0;width:240px;height:100vh;background:linear-gradient(180deg,#f97316 0%, #fb8b24 100%);color:#fff;display:flex;flex-direction:column;align-items:center;padding:18px 10px;box-shadow:4px 0 20px rgba(0,0,0,0.20);z-index:100}
.nav-logo{width:140px;height:140px;border-radius:50%;background-size:cover;margin-bottom:18px;transition: transform .18s ease, box-shadow .18s ease;}
.nav-logo:hover{ transform: scale(1.03); box-shadow: 0 12px 30px rgba(0,0,0,0.12);}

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

.nav-links{display:flex;flex-direction:column;gap:12px;width:100%;margin-top:12px;align-items:center}
.meals-button{
  display:inline-block;width:88%;text-align:center;padding:12px 10px;border-radius:10px;font-weight:800;color:#fff;text-decoration:none;
  background:linear-gradient(90deg, rgba(255,255,255,0.08), rgba(255,255,255,0.03));
  border:1px solid rgba(255,255,255,0.06);
  transition: transform .18s ease, box-shadow .18s ease, background .18s;
  will-change:transform,box-shadow; box-shadow:0 6px 18px rgba(0,0,0,0.06);
}
.meals-button:hover{ transform:scale(1.06); box-shadow:0 18px 40px rgba(249,115,22,0.18); }

.nav-bottom{margin-top:auto;margin-bottom:18px}
.nav-bottom a{color:#fff;text-decoration:none;font-weight:700}

/* page content */
.page-wrap{margin-left:240px;padding:18px;box-sizing:border-box;max-width:980px}
.card{background:#fff;padding:14px;border-radius:10px;margin-bottom:12px;border:1px solid #eef2f7;box-shadow:0 8px 24px rgba(16,32,56,0.04)}
.card .meta{font-size:13px;color:#6b7280;margin-bottom:8px}
.card .msg{font-size:15px;color:#102030;white-space:pre-wrap}
.empty{color:#6b7280;padding:18px;border-radius:8px;background:#fff;border:1px solid #f0f4f8}
</style>
</head>
<body>

<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png');"></div>

  <?php if ($branchLabel): ?>
    <div class="branch-label"><?php echo htmlspecialchars($branchLabel); ?></div>
  <?php endif; ?>

  <div class="nav-user"><?php echo $isStaff ? 'Staff '.htmlspecialchars($staff_name) : htmlspecialchars($user_name); ?></div>

  <div class="nav-links">
    <a href="reservation.php" class="meals-button">MEALS</a>
    <a href="orders_students.php" class="meals-button">ORDERS</a>
    <a href="feedback.php" class="meals-button">FEEDBACK</a>
    <a href="reviews.php" class="meals-button" style="outline:2px solid rgba(255,255,255,0.06)">REVIEWS</a>
  </div>

  <div class="nav-bottom"><a href="<?php echo $isStaff ? 'staff_logout.php' : 'logout.php'; ?>">Logout</a></div>
</div>

<div class="page-wrap">
  <h2 style="margin-top:0">Reviews</h2>

  <!-- Filter section -->
  <div style="margin-bottom:18px;display:flex;gap:12px;align-items:center">
    <label for="branchFilter" style="font-weight:700;color:#102030">Filter by Branch:</label>
    <select id="branchFilter" style="padding:10px;border:1px solid #d1d9e6;border-radius:8px;font-size:14px">
      <option value="all">All Branches</option>
      <?php foreach ($allBranches as $b): ?>
        <option value="<?php echo htmlspecialchars($b); ?>"><?php echo htmlspecialchars($b); ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <!-- Reviews list -->
  <div id="reviewsList">
    <?php if (empty($feedback)): ?>
      <div class="empty">No reviews found.</div>
    <?php else: ?>
      <?php foreach ($feedback as $f): ?>
        <div class="card" role="article">
          <div class="meta">
            For: <strong><?php echo htmlspecialchars($f['branch']); ?></strong>
            &nbsp;•&nbsp;
            From: <strong><?php echo htmlspecialchars($f['name'] ?? 'Anonymous'); ?></strong>
            <?php if (!empty($f['email'])): ?> &nbsp;•&nbsp; <a href="mailto:<?php echo htmlspecialchars($f['email']); ?>" style="color:#6b7280;text-decoration:none"><?php echo htmlspecialchars($f['email']); ?></a><?php endif; ?>
            &nbsp;•&nbsp;
            <span style="color:#9aa4b2"><?php echo htmlspecialchars(date('M j, Y H:i', strtotime($f['created_at']))); ?></span>
            <?php if (isset($f['rating']) && $f['rating']): ?> &nbsp;•&nbsp; <strong style="color:#ffb400"><?php echo (int)$f['rating']; ?>/5</strong><?php endif; ?>
          </div>
          <div class="msg"><?php echo nl2br(htmlspecialchars($f['message'])); ?></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<script>
(function(){
  const filterSelect = document.getElementById('branchFilter');
  const reviewsList = document.getElementById('reviewsList');
  
  if (filterSelect) {
    filterSelect.addEventListener('change', function(){
      const branch = this.value;
      
      fetch('reviews.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'ajax=1&branch=' + encodeURIComponent(branch)
      })
      .then(r => r.json())
      .then(json => {
        if (json && json.success && json.reviews) {
          if (json.reviews.length === 0) {
            reviewsList.innerHTML = '<div class="empty">No reviews for this branch.</div>';
          } else {
            reviewsList.innerHTML = json.reviews.map(f => {
              const rating = parseInt(f.rating, 10) || 0;
              const ratingHTML = rating ? ' &nbsp;•&nbsp; <strong style="color:#ffb400">' + rating + '/5</strong>' : '';
              const emailHTML = f.email ? ' &nbsp;•&nbsp; <a href="mailto:' + encodeURIComponent(f.email) + '" style="color:#6b7280;text-decoration:none">' + (f.email).replace(/</g,'&lt;').replace(/>/g,'&gt;') + '</a>' : '';
              return `<div class="card" role="article">
                <div class="meta">
                  For: <strong>${(f.branch || 'Unknown').replace(/</g,'&lt;').replace(/>/g,'&gt;')}</strong>
                  &nbsp;•&nbsp;
                  From: <strong>${(f.name || 'Anonymous').replace(/</g,'&lt;').replace(/>/g,'&gt;')}</strong>
                  ${emailHTML}
                  &nbsp;•&nbsp;
                  <span style="color:#9aa4b2">${new Date(f.created_at).toLocaleDateString('en-US', {year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit'})}</span>
                  ${ratingHTML}
                </div>
                <div class="msg">${(f.message || '').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/\n/g,'<br>')}</div>
              </div>`;
            }).join('');
          }
        }
      })
      .catch(() => { reviewsList.innerHTML = '<div class="empty">Error loading reviews.</div>'; });
    });
  }
})();
</script>

</body>
</html>
