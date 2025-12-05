<?php
session_start();
require_once __DIR__ . '/db.php';

// ensure paid column exists on orders and ozanam_orders (safe if already present)
$mysqli->query("ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `paid` TINYINT(1) NOT NULL DEFAULT 0");
$mysqli->query("ALTER TABLE `ozanam_orders` ADD COLUMN IF NOT EXISTS `paid` TINYINT(1) NOT NULL DEFAULT 0");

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

    if ($action === 'claim' && $id > 0) {
        $stmt = $mysqli->prepare("UPDATE ozanam_orders SET claimed = 1 WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) $result['success'] = true;
            else $result['error'] = $stmt->error ?: 'Could not claim';
            $stmt->close();
        } else {
            $result['error'] = 'Database error';
        }

    } elseif ($action === 'pay' && $id > 0) {
        // mark ozanam_orders as paid
        $stmt = $mysqli->prepare("UPDATE ozanam_orders SET paid = 1 WHERE id = ? LIMIT 1");
        $ok = false;
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute() && $stmt->affected_rows >= 0) $ok = true;
            $stmt->close();
        }
        if ($ok) {
            // also update student_orders if a matching student staging row exists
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
        $stmt = $mysqli->prepare("DELETE FROM ozanam_orders WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) $result['success'] = true;
            else $result['error'] = $stmt->error ?: 'Could not delete';
            $stmt->close();
        } else {
            $result['error'] = 'Database error';
        }

        if ($result['success']) {
            // also delete student staging row if present
            if ($orderUser && $orderMeal && $orderPickup) {
                $delStu = $mysqli->prepare("DELETE FROM student_orders WHERE user_name = ? AND meal = ? AND pickup_time = ? LIMIT 1");
                if ($delStu) {
                    $delStu->bind_param('sss', $orderUser, $orderMeal, $orderPickup);
                    $delStu->execute();
                    $delStu->close();
                }
            }
            // cleanup related files/submissions if any
            $cleanup1 = $mysqli->prepare("DELETE FROM order_files WHERE table_name = 'ozanam_orders' AND order_id = ?");
            if ($cleanup1) { $cleanup1->bind_param('i',$id); $cleanup1->execute(); $cleanup1->close(); }
            $cleanup2 = $mysqli->prepare("DELETE FROM order_submissions WHERE table_name = 'ozanam_orders' AND order_id = ?");
            if ($cleanup2) { $cleanup2->bind_param('i',$id); $cleanup2->execute(); $cleanup2->close(); }
        }

    } else {
        $result['error'] = 'Invalid action';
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

// load orders for Sofia (OZANAM) — from ozanam_orders table ONLY
$displayOrders = [];
$qr = $mysqli->prepare("SELECT id, user_id, user_name, meal, pickup_time, quantity, claimed, paid, created_at FROM ozanam_orders WHERE 1 ORDER BY created_at DESC");
if ($qr) {
    $qr->execute();
    $res = $qr->get_result();
    while ($r = $res->fetch_assoc()) $displayOrders[] = $r;
    $qr->close();
}

// optionally sort or continue rendering
usort($displayOrders, function($a,$b){ return strtotime($b['created_at']) <=> strtotime($a['created_at']); });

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
/* Cleaned CSS keeping original look/feel */
body{font-family:Arial,Helvetica,sans-serif;margin:0;padding:0;overflow:hidden;background:
  radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
  radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%)}
.navbar{position:fixed;top:0;left:0;width:240px;height:100vh;background:linear-gradient(180deg,#f97316 0%, #fb8b24 100%);color:#fff;display:flex;flex-direction:column;align-items:center;padding:18px 10px;box-shadow:4px 0 20px rgba(0,0,0,0.20);z-index:100}
.nav-logo{width:140px;height:140px;border-radius:50%;background-size:cover;background-position:center;margin-bottom:18px;transition:transform .18s ease}
.nav-staff{margin-top:8px;text-align:center;font-weight:700;font-size:13px;color:rgba(255,255,255,0.95);text-transform:uppercase}
.nav-links{display:flex;flex-direction:column;gap:10px;margin:14px 0;width:100%}
.nav-links a{display:block;padding:10px 14px;border-radius:8px;color:#fff;text-decoration:none;font-weight:600;text-align:center}
.nav-links a.active{background:#fff;color:#f97316}
.nav-bottom{margin-top:auto;margin-bottom:18px}
.nav-bottom a{color:#fff;text-decoration:none;font-weight:700}

.page-wrap{margin-left:240px;padding:12px;box-sizing:border-box;height:100vh;display:flex;flex-direction:column;gap:12px;overflow:hidden}
.table-wrap{flex:1 1 auto;min-height:0;overflow:auto}
.table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #eee;table-layout:fixed;font-size:13px}
.table th,.table td{padding:8px;border-bottom:1px solid #f0f0f0;text-align:left;word-wrap:break-word;vertical-align:top}
.table th{background:#fff2f9;color:#4a2a3a}
/* reduced thumbnail size so File column images are smaller */
.file-thumb{width:100px;height:64px;object-fit:cover;border-radius:6px;display:block}
.btn{padding:6px 10px;border-radius:6px;border:1px solid rgba(0,0,0,0.08);cursor:pointer;font-weight:600;background:#fff}
.btn-claim{background:#fff2f9;color:#c14b7a}
.btn-claimed{background:#2ecc71;color:#fff;border:0}
.btn-delete{background:#fff;color:#b00020}
.actions-cell{white-space:nowrap}
.empty{color:#666;padding:14px}
/* polish: nav link, table row, and button effects */
.nav-links a{transition:transform .16s ease, box-shadow .18s ease, background .18s}
.nav-links a:hover{transform:scale(1.05);box-shadow:0 12px 30px rgba(249,115,22,0.16), 0 4px 12px rgba(0,0,0,0.12);background:rgba(255,255,255,0.06);}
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
    <a href="staff_dashboard_sofia.php" class="active">Orders</a>
    <a href="meals_ozanam.php">Meals</a>
    <a href="feedback_sofia.php">Feedback</a>
  </div>
  <div class="nav-bottom"><a href="staff_logout.php">Logout</a></div>
</div>

<div class="page-wrap" role="main">


  <?php if (empty($displayOrders)): ?>
    <div class="empty">No orders yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table" aria-live="polite">
        <colgroup>
          <col style="width:120px">    <!-- Pickup Time -->
          <col style="width:220px">    <!-- Student Name -->
          <col style="width:200px">    <!-- Meal -->
          <col style="width:80px">     <!-- Quantity -->
          <col>                        <!-- File -->
          <col style="width:120px">    <!-- Auth (Paid) -->
          <col style="width:160px">    <!-- Actions -->
        </colgroup>
        <thead>
          <tr><th>Pickup Time</th><th>Student Name</th><th>Meal</th><th>Qty</th><th>File</th><th>Auth</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($displayOrders as $o) { ?>
            <tr data-id="<?php echo (int)$o['id']; ?>">
              <td><?php echo htmlspecialchars(formatPickupTime($o['pickup_time'])); ?></td>
              <td><?php echo htmlspecialchars($o['user_name']); ?></td>
              <td><?php echo htmlspecialchars($o['meal']); ?></td>
             <td style="text-align:center;font-weight:700"><?php echo (int)($o['quantity'] ?? 1); ?></td>
              <td style="vertical-align:top;padding:8px">
                <?php
                  // show latest file for this ozanam order if present
                  $fileHtml = '';
                  $gf = $mysqli->prepare("SELECT filename FROM order_files WHERE table_name = 'ozanam_orders' AND order_id = ? ORDER BY uploaded_at DESC LIMIT 1");
                  if ($gf) {
                      $oid = (int)$o['id'];
                      $gf->bind_param('i', $oid);
                      $gf->execute();
                      $gfr = $gf->get_result();
                      if ($fw = $gfr->fetch_assoc()) {
                          $fn = $fw['filename'];
                          $url = 'uploads/' . rawurlencode($fn);
                          $ext = strtolower(pathinfo($fn, PATHINFO_EXTENSION));
                          $imgExts = ['jpg','jpeg','png','gif','webp','svg'];
                          if (in_array($ext, $imgExts, true)) {
                              $fileHtml = '<a href="'.htmlspecialchars($url).'" target="_blank"><img src="'.htmlspecialchars($url).'" class="file-thumb" alt=""></a>';
                          } else {
                              $fileHtml = '<a href="'.htmlspecialchars($url).'" target="_blank">'.htmlspecialchars($fn).'</a>';
                          }
                      }
                      $gf->close();
                  }
                  echo $fileHtml ?: '<span style="color:#999">—</span>';
                ?>
              </td>
              <td>
                <?php if (!empty($o['paid'])): ?>
                  <button class="btn btn-claimed" disabled>Paid</button>
                <?php else: ?>
                  <button class="btn btn-pay" data-action="pay">Mark Paid</button>
                <?php endif; ?>
              </td>
              <td class="actions-cell">
                <?php if ((int)$o['claimed'] === 1): ?>
                  <button class="btn btn-claimed" disabled>Claimed</button>
                <?php else: ?>
                  <button class="btn btn-claim" data-action="claim">Claim</button>
                <?php endif; ?>
                <button class="btn btn-delete" data-action="delete">Delete</button>
              </td>
            </tr>
          <?php } ?>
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
    if (!id) { alert('Invalid order id'); return; }

    if (action === 'delete' && !confirm('Delete this order?')) return;

    var orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = (action === 'delete') ? 'Deleting...' : 'Saving...';

    postForm(window.location.pathname, { action: action, id: id }).then(function(resp){
      if (resp && resp.success) {
        if (action === 'delete') {
          tr.parentNode.removeChild(tr);
        } else if (action === 'claim') {
          btn.classList.remove('btn-claim');
          btn.classList.add('btn-claimed');
          btn.textContent = 'Claimed';
        } else if (action === 'pay') {
          btn.classList.remove('btn-pay');
          btn.classList.add('btn-claimed');
          btn.textContent = 'Paid';
          btn.disabled = true;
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
