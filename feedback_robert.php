<?php
session_start();
require_once __DIR__ . '/db.php';

// ensure claimed column exists (safe on modern MySQL)
$mysqli->query("ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `claimed` TINYINT(1) NOT NULL DEFAULT 0");
// ensure paid column exists on orders and ozanam_orders (safe if already present)
$mysqli->query("ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `paid` TINYINT(1) NOT NULL DEFAULT 0");
$mysqli->query("ALTER TABLE `ozanam_orders` ADD COLUMN IF NOT EXISTS `paid` TINYINT(1) NOT NULL DEFAULT 0");

// fetch orders sorted by pickup_time (ascending) including id and claimed
$orders = [];
$res = $mysqli->query("SELECT id, pickup_time, user_name, meal, COALESCE(claimed,0) AS claimed, COALESCE(paid,0) AS paid, created_at FROM orders ORDER BY STR_TO_DATE(pickup_time, '%H:%i') ASC, created_at ASC");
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

// --- NEW: ensure feedbacks table exists and has rating & target columns ---
$mysqli->query("CREATE TABLE IF NOT EXISTS `feedbacks` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(255) DEFAULT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `target` VARCHAR(20) NOT NULL DEFAULT 'robert',
  `rating` TINYINT(1) NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(`is_read`),
  INDEX(`target`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ensure target column has correct type and rating column exists
@$mysqli->query("ALTER TABLE `feedbacks` MODIFY COLUMN `target` VARCHAR(20) NOT NULL DEFAULT 'robert'");
@$mysqli->query("ALTER TABLE `feedbacks` ADD COLUMN IF NOT EXISTS `rating` TINYINT(1) NULL");

// load only ANNEX feedbacks (target = 'robert') — include rating
$feedbacks = [];
$fres = $mysqli->query("SELECT id, name, email, message, is_read, rating, created_at FROM feedbacks WHERE target = 'robert' ORDER BY created_at DESC");
if ($fres) { while ($r = $fres->fetch_assoc()) $feedbacks[] = $r; }

// --- NEW: handle AJAX actions (claim/delete/pay) for orders + feedback actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $result = ['success' => false];

    // require logged-in staff
    if (empty($_SESSION['staff_id'])) {
        $result['error'] = 'Permission denied';
        echo json_encode($result);
        exit;
    }

    // fetch order details for possible student_orders sync (only for orders table)
    $orderMeal = $orderUser = $orderPickup = null;
    if ($id > 0) {
        $fetch = $mysqli->prepare("SELECT user_name, meal, pickup_time FROM orders WHERE id = ? LIMIT 1");
        if ($fetch) {
            $fetch->bind_param('i', $id);
            $fetch->execute();
            $fr = $fetch->get_result();
            if ($row = $fr->fetch_assoc()) {
                $orderUser = $row['user_name'];
                $orderMeal = $row['meal'];
                $orderPickup = $row['pickup_time'];
            }
            $fetch->close();
        }
        // if not found in orders, try ozanam_orders (in case JS targeted an ozanam row)
        if (!$orderMeal) {
            $fetch2 = $mysqli->prepare("SELECT user_name, meal, pickup_time FROM ozanam_orders WHERE id = ? LIMIT 1");
            if ($fetch2) {
                $fetch2->bind_param('i', $id);
                $fetch2->execute();
                $fr2 = $fetch2->get_result();
                if ($row2 = $fr2->fetch_assoc()) {
                    $orderUser = $row2['user_name'];
                    $orderMeal = $row2['meal'];
                    $orderPickup = $row2['pickup_time'];
                }
                $fetch2->close();
            }
        }
    }

    if ($action === 'claim' && $id > 0) {
        $stmt = $mysqli->prepare("UPDATE orders SET claimed = 1 WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) $result['success'] = true;
            else $result['error'] = $stmt->error ?: 'Could not claim';
            $stmt->close();
        } else {
            $result['error'] = 'Database error';
        }

    } elseif ($action === 'pay' && $id > 0) {
        // mark order as paid (try orders first; if not present, try ozanam_orders)
        $stmt = $mysqli->prepare("UPDATE orders SET paid = 1 WHERE id = ? LIMIT 1");
        $ok = false;
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute() && $stmt->affected_rows >= 0) $ok = true;
            $stmt->close();
        }
        if (!$ok) {
            $stmt2 = $mysqli->prepare("UPDATE ozanam_orders SET paid = 1 WHERE id = ? LIMIT 1");
            if ($stmt2) {
                $stmt2->bind_param('i', $id);
                if ($stmt2->execute() && $stmt2->affected_rows >= 0) $ok = true;
                $stmt2->close();
            }
        }

        if ($ok) {
            // also update student_orders if a matching student staging row exists (same user_name, meal, pickup_time)
            if ($orderUser && $orderMeal && $orderPickup) {
                $upStu = $mysqli->prepare("UPDATE student_orders SET paid = 1 WHERE user_name = ? AND meal = ? AND pickup_time = ? LIMIT 1");
                if ($upStu) {
                    $upStu->bind_param('sss', $orderUser, $orderMeal, $orderPickup);
                    $upStu->execute();
                    $upStu->close();
                }
            }
            $result['success'] = true;
        } else {
            $result['error'] = 'Could not mark paid';
        }

    } elseif ($action === 'delete' && $id > 0) {
        // delete staff order (try orders); capture affected to proceed
        $stmt = $mysqli->prepare("DELETE FROM orders WHERE id = ? LIMIT 1");
        $deleted = false;
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) $deleted = true;
            }
            $stmt->close();
        }
        // also try ozanam_orders in case it was there
        if (!$deleted) {
            $stmt2 = $mysqli->prepare("DELETE FROM ozanam_orders WHERE id = ? LIMIT 1");
            if ($stmt2) {
                $stmt2->bind_param('i', $id);
                if ($stmt2->execute()) {
                    if ($stmt2->affected_rows > 0) $deleted = true;
                }
                $stmt2->close();
            }
        }

        if ($deleted) {
            // also delete any matching student_orders row (same user_name, meal, pickup_time)
            if ($orderUser && $orderMeal && $orderPickup) {
                $delStu = $mysqli->prepare("DELETE FROM student_orders WHERE user_name = ? AND meal = ? AND pickup_time = ? LIMIT 1");
                if ($delStu) {
                    $delStu->bind_param('sss', $orderUser, $orderMeal, $orderPickup);
                    $delStu->execute();
                    $delStu->close();
                }
            }

            // remove any order_files and submissions pointing to this staff order as well (optional)
            // attempt safe cleanup in order_files & order_submissions where table_name is orders/ozanam_orders and order_id = $id
            $cleanup1 = $mysqli->prepare("DELETE FROM order_files WHERE (table_name = 'orders' OR table_name = 'ozanam_orders') AND order_id = ?");
            if ($cleanup1) { $cleanup1->bind_param('i',$id); $cleanup1->execute(); $cleanup1->close(); }
            $cleanup2 = $mysqli->prepare("DELETE FROM order_submissions WHERE (table_name = 'orders' OR table_name = 'ozanam_orders') AND order_id = ?");
            if ($cleanup2) { $cleanup2->bind_param('i',$id); $cleanup2->execute(); $cleanup2->close(); }

            $result['success'] = true;
        } else {
            $result['error'] = 'Could not delete';
        }
    }
    // --- NEW: feedback actions ---
    elseif ($action === 'mark_feedback_read' && $id > 0) {
        // only mark as read for ANNEX feedbacks
        $stmt = $mysqli->prepare("UPDATE feedbacks SET is_read = 1 WHERE id = ? AND target = 'robert' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) $result['success'] = true;
            else $result['error'] = $stmt->error ?: 'Could not mark as read';
            $stmt->close();
        } else {
            $result['error'] = 'Database error';
        }
    } elseif ($action === 'delete_feedback' && $id > 0) {
        // only delete ANNEX feedbacks
        $stmt = $mysqli->prepare("DELETE FROM feedbacks WHERE id = ? AND target = 'robert' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) $result['success'] = true;
            else $result['error'] = $stmt->error ?: 'Could not delete feedback';
            $stmt->close();
        } else {
            $result['error'] = 'Database error';
        }
    } else {
        $result['error'] = 'Invalid action';
    }

    echo json_encode($result);
    exit;
}

// Accept public feedback form POSTs (from feedback.php) BEFORE staff-only checks.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action']) && isset($_POST['name']) && isset($_POST['message'])) {
    // only accept when the form explicitly targeted ANNEX (value 'robert')
    $target = trim($_POST['target'] ?? '');
    if ($target === 'robert') {
        $fb_name  = trim($_POST['name']);
        $fb_email = trim($_POST['email'] ?? '');
        $fb_msg   = trim($_POST['message']);
        // ensure rating is an integer (default 0)
        $fb_rating = isset($_POST['rating']) ? (int)$_POST['rating'] : 0;

        if ($fb_name !== '' && $fb_msg !== '') {
            // ensure feedbacks table has rating column (safe)
            @$mysqli->query("ALTER TABLE `feedbacks` ADD COLUMN IF NOT EXISTS `rating` TINYINT(1) NULL");
            // insert with explicit types: name(s), email(s), message(s), target(s), rating(i)
            $ins = $mysqli->prepare("INSERT INTO feedbacks (name, email, message, target, rating) VALUES (?,?,?,?,?)");
            if ($ins) {
                $t = 'robert';
                // correct type string,string,string,string,int => 'ssssi'
                $ins->bind_param('ssssi', $fb_name, $fb_email, $fb_msg, $t, $fb_rating);
                $ins->execute();
                $ins->close();
            }
        }
        // redirect to feedback page and indicate target (ANNEX)
        header('Location: feedback.php?sent=robert');
        exit;
    } else {
        // not intended for ANNEX — ignore/save nothing, report ignored
        header('Location: feedback.php?sent=ignored');
        exit;
    }
}

if (empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}

$staff_name = $_SESSION['staff_name'] ?? 'Staff';
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>QUICKBITE ADMIN</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<style>
body{
  font-family:Arial,Helvetica,sans-serif;
  margin:0;
  padding:0;
  overflow:hidden; /* prevent page scroll */
  background:
    radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
    radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
    linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%);
}

/* LEFT SIDEBAR NAV (copied from reservation.php) */
.navbar {
  position: fixed;
  top: 0;
  left: 0;
  width: 240px;
  height: 100vh;
  background: linear-gradient(180deg,#f97316 0%, #fb8b24 100%);
  color: white;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 18px 10px;
  box-shadow: 4px 0 20px rgba(0,0,0,0.20);
  z-index: 100;
}
/* Top Logo (circle) */
.nav-logo {
  width: 140px;
  height: 140px;
  border-radius: 50%;
  background-size: cover;
  background-position: center;
  margin-bottom: 25px;
  transition: transform .18s ease, box-shadow .18s ease;
}
.nav-logo:hover{ transform: scale(1.03); box-shadow: 0 12px 30px rgba(0,0,0,0.12); }
/* Bottom logout area */
.nav-bottom {
  margin-top: auto;
  margin-bottom: 55px;
}
/* use the same logout link styling as meals.php */
.nav-bottom a {
  color: #fff;
  text-decoration: none;
  font-weight: 600;
}

/* add nav links styles */
.nav-links { display:flex;flex-direction:column;gap:10px;margin-bottom:18px;width:100%; }
.nav-links a{ display:block;padding:10px 14px;border-radius:8px;color:#fff;text-decoration:none;font-weight:600;text-align:center; transition: transform .16s ease, box-shadow .18s ease, background .18s; }
/* hover: grow and glow */
.nav-links a:hover{
  transform: scale(1.06);
  box-shadow: 0 12px 30px rgba(249,115,22,0.18), 0 4px 12px rgba(0,0,0,0.12);
  background: rgba(255,255,255,0.06);
  color: #fff;
}
/* active state */
.nav-links a.active{ background:#fff;color:#f97316; transform: none; box-shadow: none; }
/* staff label under logo */
.nav-staff{
  margin-top:8px;
  text-align:center;
  font-weight:700;
  font-size:13px;
  letter-spacing:0.6px;
  color:rgba(255,255,255,0.95);
  text-transform:uppercase;
  max-width:160px;
  overflow:hidden;
  text-overflow:ellipsis;
  white-space:nowrap;
}

/* shift page content to the right and make it fill viewport without scrolling */
.page-wrap {
  margin-left: 240px;           /* space for sidebar */
  padding: 12px;               /* reduced padding */
  box-sizing: border-box;
  height: 100vh;               /* occupy full viewport height */
  display: flex;
  flex-direction: column;
  gap: 12px;
  overflow: hidden;            /* keep page from scrolling */
}

/* table wrapper: will scroll internally if rows overflow */
.table-wrap {
  flex: 1 1 auto;
  min-height: 0;               /* allow flex child to shrink properly */
  overflow: auto;              /* internal scroll only if needed */
  -webkit-overflow-scrolling: touch;
}

/* compact table so it fits nicely */
.table{
  width:100%;
  border-collapse:collapse;
  background:#fff;
  border:1px solid #eee;
  table-layout:fixed;           /* fixed layout keeps columns within container */
  font-size:13px;
}
.table th, .table td{
  padding:6px 8px;                  /* smaller padding */
  border-bottom:1px solid #f0f0f0;
  text-align:left;
  word-wrap:break-word;
}
.table th{ background:#fff2f9;color:#4a2a3a }

 /* prefered column widths (adjusted for 6 columns so they sum to 100%) */
.table th:nth-child(1){ width:15%; } /* From */
.table th:nth-child(2){ width:18%; } /* Email */
.table th:nth-child(3){ width:38%; } /* Message */
.table th:nth-child(4){ width:10%; } /* Rating */
.table th:nth-child(5){ width:12%; } /* Received */
.table th:nth-child(6){ width:7%; }  /* Actions */

/* prevent horizontal overflow: truncate overflowing text with ellipsis */
.table th, .table td {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* message cell: allow slightly more visible content via smaller font if needed */
.table td:nth-child(3) { font-size:13px; }

/* smaller action/button sizing */
.btn { padding:5px 8px; font-size:13px; }

/* rating star style */
.rating-stars { font-size:16px; color:#ffb400; }

/* smaller file thumbnail (if used elsewhere) */
.file-thumb { width:72px; height:52px; }

.logout{background:#ff5fa8;color:#fff;padding:8px 12px;text-decoration:none;border-radius:6px}
.empty{color:#666;padding:14px}

/* action buttons */
.btn {padding:6px 10px;border-radius:6px;border:1px solid rgba(0,0,0,0.08);cursor:pointer;font-weight:600}
.btn-claim {background:#fff2f9;color:#c14b7a;border-color:rgba(193,60,105,0.12)}
.btn-claimed {background:#2ecc71;color:#fff;border-color:rgba(46,204,113,0.12)}
.btn-delete {background:#fff;color:#b00020;border-color:rgba(176,0,32,0.08);margin-left:8px}
.actions-cell {white-space:nowrap}
/* polish: row hover and button motion */
.table tbody tr{transition:background .12s ease}
.table tbody tr:hover{background:#fffafc}
.btn{transition:transform .14s ease, box-shadow .14s ease}
.btn:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(0,0,0,0.10)}
.btn:active{transform:translateY(0);box-shadow:0 6px 16px rgba(0,0,0,0.08)}
</style>
</head>
<body>

<!-- LEFT SIDEBAR NAVBAR (copied from reservation.php) -->
<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png');"></div>

  <!-- staff name under the logo -->
  <div class="nav-staff">Staff <?php echo htmlspecialchars($staff_name); ?></div>

  <!-- new nav links -->
  <div class="nav-links">
    <a href="staff_dashboard.php">Orders</a>
    <a href="meals.php">Meals</a>
    <a href="feedback_robert.php" class="active">Feedback</a>
  </div>

  <div class="nav-bottom">
    <a href="staff_logout.php">Logout</a>
  </div>
</div>

<!-- wrap the page content so it sits right of the sidebar -->
<div class="page-wrap">

  <?php if (empty($feedbacks)): ?>
    <div class="empty">No feedback yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table" aria-live="polite">
        <thead>
          <tr><th>From</th><th>Email</th><th>Message</th><th>Rating</th><th>Received</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($feedbacks as $f): ?>
            <tr data-id="<?php echo (int)$f['id']; ?>">
              <td><?php echo htmlspecialchars($f['name']); ?></td>
              <td><?php echo htmlspecialchars($f['email']); ?></td>

              <!-- Message column: single-line truncated -->
              <td><?php echo htmlspecialchars($f['message']); ?></td>

              <!-- Rating column: show stars or "No rating" -->
              <td class="rating-stars" aria-label="Rating">
                <?php
                  $r = isset($f['rating']) ? (int)$f['rating'] : 0;
                  if ($r >= 1 && $r <= 5) {
                    echo str_repeat('★', $r) . str_repeat('☆', 5 - $r);
                  } else {
                    echo '<span style="color:#999">No</span>';
                  }
                ?>
              </td>

              <!-- Received column -->
              <td>
                <?php echo htmlspecialchars($f['created_at']); ?>
                <?php if (!empty($f['is_read'])): ?>
                  <div style="color:#0b8043;font-weight:700">Read</div>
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

</div> <!-- /.page-wrap -->

<script>
(function(){
  // helper: POST form-encoded and return parsed JSON
  function postForm(url, data) {
    const params = new URLSearchParams();
    for (const k in data) if (Object.prototype.hasOwnProperty.call(data,k)) params.append(k, data[k]);
    return fetch(url, {
      method: 'POST',
      body: params,
      credentials: 'same-origin'
    }).then(res => res.text().then(txt => {
      try { return JSON.parse(txt || '{}'); }
      catch (e) { return { success: false, raw: txt }; }
    })).catch(err => ({ success: false, error: err.message || 'Network error' }));
  }

  const table = document.querySelector('table.table');
  if (!table) return;

  table.addEventListener('click', function(e){
    const btn = e.target.closest('button[data-action]');
    if (!btn) return;
    const tr = btn.closest('tr');
    if (!tr) return;

    const id = parseInt(tr.getAttribute('data-id'), 10) || 0;
    const action = btn.getAttribute('data-action');

    if (!id) { alert('Invalid id'); return; }

    // delete feedback
    if (action === 'delete_feedback') {
      if (!confirm('Delete this feedback?')) return;
      const origText = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Deleting...';
      postForm(window.location.pathname, { action: action, id: id })
        .then(resp => {
          if (resp && resp.success) {
            tr.parentNode.removeChild(tr);
          } else {
            btn.disabled = false;
            btn.textContent = origText;
            alert(resp && (resp.error || resp.raw) ? (resp.error || resp.raw) : 'Could not delete.');
          }
        });
      return;
    }
  });
})();
</script>

</body>
</html>
