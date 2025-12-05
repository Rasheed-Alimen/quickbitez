<?php
session_start();
require_once __DIR__ . '/db.php';

// ensure feedbacks table exists and has target & rating columns
$mysqli->query("CREATE TABLE IF NOT EXISTS `feedbacks` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(255) DEFAULT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `target` VARCHAR(20) NOT NULL DEFAULT 'sofia',
  `rating` TINYINT(1) NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(`is_read`),
  INDEX(`target`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ensure target column has correct type and rating column exists
@$mysqli->query("ALTER TABLE `feedbacks` MODIFY COLUMN `target` VARCHAR(20) NOT NULL DEFAULT 'sofia'");
@$mysqli->query("ALTER TABLE `feedbacks` ADD COLUMN IF NOT EXISTS `rating` TINYINT(1) NULL");

// load only OZANAM feedbacks (target = 'sofia') — include rating
$feedbacks = [];
$fres = $mysqli->query("SELECT id, name, email, message, is_read, rating, created_at FROM feedbacks WHERE target = 'sofia' ORDER BY created_at DESC");
if ($fres) { while ($r = $fres->fetch_assoc()) $feedbacks[] = $r; }

// ----------------- safe feature-detect file_id -----------------
$has_file_id = false;
$col = $mysqli->query("SHOW COLUMNS FROM `order_submissions` LIKE 'file_id'");
if ($col && $col->num_rows) $has_file_id = true;

// --- NEW: handle AJAX actions (claim/delete/pay) and return JSON ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $result = ['success' => false];

    // require logged-in Sofia for these actions
    if (empty($_SESSION['staff_id']) || strtolower(trim($_SESSION['staff_name'] ?? '')) !== 'sofia') {
        $result['error'] = 'Permission denied';
        echo json_encode($result);
        exit;
    }

    // load order info from ozanam_orders to support syncing student_orders when paying/deleting
    $orderUser = $orderMeal = $orderPickup = null;
    if ($id > 0) {
        $fetch = $mysqli->prepare("SELECT user_name, meal, pickup_time FROM ozanam_orders WHERE id = ? LIMIT 1");
        if ($fetch) {
            $fetch->bind_param('i', $id);
            $fetch->execute();
            $fr = $fetch->get_result();
            if ($rw = $fr->fetch_assoc()) {
                $orderUser = $rw['user_name'];
                $orderMeal = $rw['meal'];
                $orderPickup = $rw['pickup_time'];
            }
            $fetch->close();
        }
    }

    // add feedback-specific actions
    if ($action === 'mark_feedback_read' && $id > 0) {
        // only mark as read if feedback target is 'sofia'
        $stmt = $mysqli->prepare("UPDATE feedbacks SET is_read = 1 WHERE id = ? AND target = 'sofia' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) $result['success'] = true;
            else $result['error'] = $stmt->error ?: 'Could not mark as read';
            $stmt->close();
        } else {
            $result['error'] = 'Database error';
        }
    } elseif ($action === 'delete_feedback' && $id > 0) {
        // only delete feedback rows targeted to 'sofia'
        $stmt = $mysqli->prepare("DELETE FROM feedbacks WHERE id = ? AND target = 'sofia' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) $result['success'] = true;
            else $result['error'] = $stmt->error ?: 'Could not delete feedback';
            $stmt->close();
        } else {
            $result['error'] = 'Database error';
        }
    } elseif (!isset($result['success'])) {
        // if no branch matched above and result not already set by existing handlers
        $result['error'] = $result['error'] ?? 'Invalid action';
    }

    echo json_encode($result);
    exit;
}

if (empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}

$staff_name = $_SESSION['staff_name'] ?? 'Staff';

// allow only Sofia here; redirect others to their dashboards
if (strtolower(trim($staff_name)) !== 'sofia') {
    if (strtolower(trim($staff_name)) === 'max') {
        header('Location: staff_dashboard_max.php');
    } else {
        header('Location: staff_dashboard.php');
    }
    exit;
}

// ensure ozanam_orders exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `ozanam_orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `user_name` VARCHAR(150) NOT NULL,
  `meal` VARCHAR(255) NOT NULL,
  `pickup_time` VARCHAR(50) NOT NULL,
  `claimed` TINYINT(1) NOT NULL DEFAULT 0,
  `paid` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// fetch orders specifically from ozanam_orders
$orders = [];
$res = $mysqli->query("SELECT id, pickup_time, user_name, meal, COALESCE(claimed,0) AS claimed, COALESCE(paid,0) AS paid, created_at FROM ozanam_orders ORDER BY STR_TO_DATE(pickup_time, '%H:%i') ASC, created_at ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) $orders[] = $row;
}

// helper: format "HH:MM" to friendly 12-hour label (e.g. "13:30" -> "1:30 pm", "11:00" -> "11 am")
function formatPickupTime($t) {
    if (!is_string($t)) return $t;
    // accept "H:i" like "13:30"; if already non-military (contains letters) return as-is
    if (preg_match('/[apm]/i', $t)) return $t;
    $dt = DateTime::createFromFormat('H:i', $t);
    if (! $dt) return $t;
    return ($dt->format('i') === '00') ? $dt->format('g a') : $dt->format('g:i a');
}

// ----------------- safe feature-detect file_id -----------------
$has_file_id = false;
$col = $mysqli->query("SHOW COLUMNS FROM `order_submissions` LIKE 'file_id'");
if ($col && $col->num_rows) $has_file_id = true;
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>QUICKBITE ADMIN - Sofia</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<style>
/* Cleaned CSS keeping original look/feel (adjusted for 6 columns) */
body{font-family:Arial,Helvetica,sans-serif;margin:0;padding:0;overflow:hidden;background:
  radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
  radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%)}
.navbar{position:fixed;top:0;left:0;width:240px;height:100vh;background:linear-gradient(180deg,#f97316 0%, #fb8b24 100%);color:#fff;display:flex;flex-direction:column;align-items:center;padding:18px 10px;box-shadow:4px 0 20px rgba(0,0,0,0.20);z-index:100}
.nav-logo{width:140px;height:140px;border-radius:50%;background-size:cover;background-position:center;margin-bottom:18px;transition:transform .18s ease}
.nav-staff{margin-top:8px;text-align:center;font-weight:700;font-size:13px;color:rgba(255,255,255,0.95);text-transform:uppercase}
.nav-links{display:flex;flex-direction:column;gap:10px;margin:14px 0;width:100%}

/* nav button styles (unchanged) */
.nav-links .meals-button,
.nav-links .orders-button,
.nav-links .feedback-button{display:inline-block;width:88%;text-align:center;padding:12px 10px;border-radius:10px;font-weight:800;color:#fff;text-decoration:none;background:linear-gradient(90deg, rgba(255,255,255,0.08), rgba(255,255,255,0.03));border:1px solid rgba(255,255,255,0.06);transition: transform .18s ease, box-shadow .18s ease, background .18s;box-shadow:0 6px 18px rgba(0,0,0,0.06);will-change: transform, box-shadow}
.nav-links .meals-button:hover,.nav-links .orders-button:hover,.nav-links .feedback-button:hover{transform:scale(1.06);box-shadow:0 18px 40px rgba(249,115,22,0.18), 0 4px 12px rgba(0,0,0,0.12);background:linear-gradient(90deg, rgba(255,255,255,0.18), rgba(255,255,255,0.06));outline:none}
.nav-links a{display:block;padding:10px 14px;border-radius:8px;color:#fff;text-decoration:none;font-weight:600;text-align:center}
.nav-links a.active{background:#fff;color:#f97316}
.nav-bottom{margin-top:auto;margin-bottom:18px}
.nav-bottom a{color:#fff;text-decoration:none;font-weight:700}

/* page and table container */
.page-wrap{margin-left:240px;padding:12px;box-sizing:border-box;height:100vh;display:flex;flex-direction:column;gap:12px;overflow:hidden}
.table-wrap{flex:1 1 auto;min-height:0;overflow:auto}

/* TABLE: fixed layout + controlled column widths to avoid horizontal scrolling */
.table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #eee;table-layout:fixed;font-size:13px}
.table th,.table td{padding:8px;border-bottom:1px solid #f0f0f0;text-align:left;vertical-align:top}

/* Explicit column width percentages for 6 columns */
.table th:nth-child(1){ width:14%; } /* From */
.table th:nth-child(2){ width:16%; } /* Email */
.table th:nth-child(3){ width:40%; } /* Message */
.table th:nth-child(4){ width:8%;  } /* Rating */
.table th:nth-child(5){ width:14%; } /* Received */
.table th:nth-child(6){ width:8%;  } /* Actions */

/* truncate non-message cells with ellipsis */
.table th, .table td { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

/* Message column: allow wrapping and limit visible lines */
.table td.msg-cell {
  white-space: normal;
  word-break: break-word;
  max-height: 6.6em; /* ~3 lines */
  overflow: hidden;
}

/* rating cell style */
.table td.rating-cell { text-align:center; font-size:16px; color:#ffb400; }

/* slightly tighter paddings to help fit on smaller screens */
.table td { padding:6px 8px; font-size:13px; }

/* reduced thumbnail size if any */
.file-thumb{width:88px;height:56px;object-fit:cover;border-radius:6px;display:block}

/* action/button sizing */
.btn{padding:6px 8px;border-radius:6px;border:1px solid rgba(0,0,0,0.08);cursor:pointer;font-weight:600;background:#fff}
.btn-delete{background:#fff;color:#b00020}
.actions-cell{white-space:nowrap}
.empty{color:#666;padding:14px}

/* responsive tweaks */
@media (max-width:900px){
  .table th, .table td { padding:6px 6px; font-size:12px; }
  .table th:nth-child(3){ width:48%; }
  .table th:nth-child(5){ width:14%; }
  .table th:nth-child(6){ width:8%; }
}
/* polish: row hover and button motion */
.table tbody tr{transition:background .12s ease}
.table tbody tr:hover{background:#fffafc}
.btn{transition:transform .14s ease, box-shadow .14s ease}
.btn:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(0,0,0,0.10)}
.btn:active{transform:translateY(0);box-shadow:0 6px 16px rgba(0,0,0,0.08)}
</style>
</head>
<body>

<div class="navbar" role="navigation" aria-label="Sidebar">
  <div class="nav-logo" style="background-image:url('assets/logo.png');"></div>
  <div class="nav-staff">Staff <?php echo htmlspecialchars($staff_name); ?></div>
  <div class="nav-links">
    <a href="staff_dashboard_sofia.php" class="orders-button">Orders</a>
    <a href="meals_ozanam.php" class="meals-button">Meals</a>
    <a href="feedback_sofia.php" class="feedback-button active">FEEDBACK</a>
  </div>
  <div class="nav-bottom"><a href="staff_logout.php">Logout</a></div>
</div>

<div class="page-wrap" role="main">

  <?php if (empty($feedbacks)): ?>
    <div class="empty">No feedback yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table" aria-live="polite">
        <thead>
          <tr>
            <th>From</th>
            <th>Email</th>
            <th>Message</th>
            <th>Rating</th>
            <th>Received</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($feedbacks as $f): ?>
            <tr data-id="<?php echo (int)$f['id']; ?>">
              <td><?php echo htmlspecialchars($f['name']); ?></td>
              <td><?php echo htmlspecialchars($f['email']); ?></td>

              <!-- Message column: allow wrapping but limit lines -->
              <td class="msg-cell"><?php echo nl2br(htmlspecialchars($f['message'])); ?></td>

              <!-- Rating column: moved out of message cell -->
              <td class="rating-cell" aria-label="Rating">
                <?php
                  $r = isset($f['rating']) ? (int)$f['rating'] : 0;
                  if ($r >= 1 && $r <= 5) {
                    echo str_repeat('★', $r) . str_repeat('☆', 5 - $r);
                  } else {
                    echo '<span style="color:#999">No rating</span>';
                  }
                ?>
              </td>

              <td>
                <?php echo htmlspecialchars($f['created_at']); ?>
                <?php if (!empty($f['is_read'])): ?>
                  <div style="color:#0b8043;font-weight:700">Read</div>
                <?php else: ?>
          
                <?php endif; ?>
              </td>

              <td class="actions-cell">
                <button class="btn btn-delete" data-action="delete_feedback">Delete</button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

</div>

<script>
(function(){
  function postForm(url, data){
    var p = new URLSearchParams();
    for (var k in data) if (Object.prototype.hasOwnProperty.call(data,k)) p.append(k, data[k]);
    return fetch(url, { method:'POST', body: p, credentials:'same-origin', headers:{'Accept':'application/json'} })
      .then(function(res){ return res.text().then(function(txt){ try { return JSON.parse(txt||'{}'); } catch(e){ return { success:false, raw:txt }; } }); })
      .catch(function(err){ return { success:false, error: err && err.message ? err.message : 'Network error' }; });
  }

  var table = document.querySelector('table.table');
  if (!table) return;

  table.addEventListener('click', function(e){
    var btn = e.target.closest('button[data-action]');
    if (!btn) return;
    var tr = btn.closest('tr');
    if (!tr) return;
    var id = parseInt(tr.getAttribute('data-id'),10) || 0;
    var action = btn.getAttribute('data-action');
    if (!id) { alert('Invalid id'); return; }

    // confirmation for delete feedback
    if (action === 'delete_feedback' && !confirm('Delete this feedback?')) return;

    var orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Deleting...';

    postForm(window.location.pathname, { action: action, id: id }).then(function(resp){
      if (resp && resp.success) {
        if (action === 'delete_feedback') {
          tr.parentNode.removeChild(tr);
        }
      } else {
        btn.disabled = false;
        btn.textContent = orig;
        var msg = (resp && (resp.error || resp.raw)) ? (resp.error || resp.raw) : 'Operation failed';
        alert(msg);
      }
    });
  });
})();
</script>

</body>
</html>
