<?php
session_start();
require_once __DIR__ . '/db.php';

if (empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}

$staff_name = $_SESSION['staff_name'] ?? 'Staff';

// ensure claimed column exists (safe on modern MySQL)
$mysqli->query("ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `claimed` TINYINT(1) NOT NULL DEFAULT 0");
// ensure paid column exists on orders and ozanam_orders (safe if already present)
$mysqli->query("ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `paid` TINYINT(1) NOT NULL DEFAULT 0");
$mysqli->query("ALTER TABLE `ozanam_orders` ADD COLUMN IF NOT EXISTS `paid` TINYINT(1) NOT NULL DEFAULT 0");

// fetch orders sorted by pickup_time (ascending) including id, quantity and claimed
$orders = [];
$res = $mysqli->query("SELECT id, pickup_time, user_name, meal, COALESCE(claimed,0) AS claimed, COALESCE(paid,0) AS paid, COALESCE(quantity,1) AS quantity, created_at FROM orders ORDER BY STR_TO_DATE(pickup_time, '%H:%i') ASC, created_at ASC");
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

// --- NEW: handle AJAX actions (claim/delete/pay) for orders ---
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
    } else {
        $result['error'] = 'Invalid action';
    }

    echo json_encode($result);
    exit;
}

// load orders for this dashboard (ANNEX) — ONLY from `orders` table, exclude OZANAM entries
$displayOrders = [];
$qr = $mysqli->prepare("SELECT id, user_id, user_name, meal, pickup_time, quantity, claimed, paid, created_at FROM orders WHERE (source IS NULL OR source <> 'ozanam') ORDER BY created_at DESC");
if ($qr) {
    $qr->execute();
    $res = $qr->get_result();
    while ($r = $res->fetch_assoc()) $displayOrders[] = $r;
    $qr->close();
}

// build displayOrders by grouping staff orders to avoid duplicated rows inflating quantity
$displayOrders = [];

// ANNEX orders aggregated by student+meal+pickup (sum quantities)
$qr = $mysqli->query("
    SELECT 
      MIN(id) AS id,
      user_id,
      user_name,
      meal,
      pickup_time,
      SUM(COALESCE(quantity,1)) AS quantity,
      MAX(COALESCE(claimed,0)) AS claimed,
      MAX(COALESCE(paid,0)) AS paid,
      MAX(created_at) AS created_at
    FROM orders
    GROUP BY user_name, meal, pickup_time
    ORDER BY STR_TO_DATE(pickup_time, '%H:%i') ASC, MAX(created_at) ASC
");
if ($qr) {
    while ($r = $qr->fetch_assoc()) {
        $displayOrders[] = [
            'id' => (int)$r['id'],
            'user_id' => (int)($r['user_id'] ?? 0),
            'user_name' => $r['user_name'],
            'meal' => $r['meal'],
            'pickup_time' => $r['pickup_time'],
            'quantity' => (int)$r['quantity'],
            'created_at' => $r['created_at'],
            'claimed' => (int)$r['claimed'],
            'paid' => (int)$r['paid'],
            'table' => 'orders'
        ];
    }
    $qr->close();
}

// sort by created_at descending (if desired)
usort($displayOrders, function($a,$b){ return strtotime($b['created_at']) <=> strtotime($a['created_at']); });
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
  padding:8px;                  /* smaller padding */
  border-bottom:1px solid #f0f0f0;
  text-align:left;
  word-wrap:break-word;
}
.table th{ background:#fff2f9;color:#4a2a3a }

 /* prefered column widths (adjust as needed) */
.table th:nth-child(1){ width:15%; } /* Pickup Time */
.table th:nth-child(2){ width:25%; } /* Student Name */
/* make Meal narrower so File shifts left */
.table th:nth-child(3){ width:18%; } /* Meal */
.table th:nth-child(4){ width:80px }   /* Quantity */
.table th:nth-child(5){ width:30%; } /* File */
.table th:nth-child(6){ width:12%; } /* Auth/Actions (combined) */

/* tighten padding so Meal and File appear closer */
.table td { padding:2px 6px; }
.table td:nth-child(3) { padding-right:2px; }
.table td:nth-child(4) { padding-left:2px; }

/* smaller file thumbnail so it sits nearer to the meal column */
.file-thumb {
  width: 88px;
  height: 64px;
  object-fit: cover;
  border-radius: 6px;
  display: block;
}

.logout{background:#ff5fa8;color:#fff;padding:8px 12px;text-decoration:none;border-radius:6px}
.empty{color:#666;padding:14px}

/* action buttons */
.btn {padding:6px 10px;border-radius:6px;border:1px solid rgba(0,0,0,0.08);cursor:pointer;font-weight:600}
.btn-claim {background:#fff2f9;color:#c14b7a;border-color:rgba(193,60,105,0.12)}
.btn-claimed {background:#2ecc71;color:#fff;border-color:rgba(46,204,113,0.12)}
.btn-delete {background:#fff;color:#b00020;border-color:rgba(176,0,32,0.08);margin-left:8px}
.actions-cell {white-space:nowrap}
/* polish: subtle table and button effects */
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
    <a href="staff_dashboard.php" class="active">Orders</a>
    <a href="meals.php">Meals</a>
    <a href="feedback_robert.php">Feedback</a>
  </div>

  <div class="nav-bottom">
    <a href="staff_logout.php">Logout</a>
  </div>
</div>

<!-- wrap the page content so it sits right of the sidebar -->
<div class="page-wrap">

  <?php if (empty($displayOrders)): ?>
    <div class="empty">No orders yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table" aria-live="polite">
        <!-- keep first columns fixed so File/Auth/Actions behave predictably -->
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
            <tr data-id="<?php echo (int)$o['id']; ?>" data-table="<?php echo htmlspecialchars($o['table']); ?>">
              <td><?php echo htmlspecialchars(formatPickupTime($o['pickup_time'])); ?></td>
              <td><?php echo htmlspecialchars($o['user_name']); ?></td>
              <td><?php echo htmlspecialchars($o['meal']); ?></td>
              <td style="text-align:center;font-weight:700"><?php echo (int)($o['quantity'] ?? 1); ?></td>
              <td style="vertical-align:top;padding:8px">
                <?php
                  // render latest uploaded file for this order using order_files table
                  $fileHtml = '';
                  $gf = $mysqli->prepare("SELECT filename FROM order_files WHERE table_name = 'orders' AND order_id = ? ORDER BY uploaded_at DESC LIMIT 1");
                  if ($gf) {
                      $oid = (int)$o['id'];
                      $gf->bind_param('i', $oid);
                      $gf->execute();
                      $gfr = $gf->get_result();
                      if ($fw = $gfr->fetch_assoc()) {
                          $fn = $fw['filename'];
                          if ($fn) {
                              $url = 'uploads/' . rawurlencode($fn);
                              $ext = strtolower(pathinfo($fn, PATHINFO_EXTENSION));
                              if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
                                  $fileHtml = '<a href="'.htmlspecialchars($url).'" target="_blank"><img src="'.htmlspecialchars($url).'" class="file-thumb" alt=""></a>';
                              } else {
                                  $fileHtml = '<a href="'.htmlspecialchars($url).'" target="_blank">'.htmlspecialchars($fn).'</a>';
                              }
                          }
                      }
                      $gf->close();
                  }
                  if ($fileHtml) echo $fileHtml;
                ?>
              </td>

              <!-- Auth column: show paid state and button to mark paid -->
              <td style="vertical-align:top;padding:8px">
                <?php if (!empty($o['paid'])): ?>
                  <button class="btn btn-claimed" disabled>Paid</button>
                <?php else: ?>
                  <button class="btn btn-pay" data-action="pay">Mark Paid</button>
                <?php endif; ?>
              </td>

              <!-- Actions column (claim/delete) -->
              <td class="actions-cell" style="vertical-align:top;padding:8px">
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

    if (!id) { alert('Invalid order id'); return; }

    if (action === 'pay') {
      const orig = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Saving...';
      postForm(window.location.pathname, { action: 'pay', id: id })
        .then(resp => {
          if (resp && resp.success) {
            btn.classList.remove('btn-pay');
            btn.classList.add('btn-claimed');
            btn.textContent = 'Paid';
            btn.disabled = true;
            // Update student view status via DOM if needed (optional)
          } else {
            btn.disabled = false;
            btn.textContent = orig;
            alert(resp && (resp.error || resp.raw) ? (resp.error || resp.raw) : 'Could not mark paid.');
          }
        });
      return;
    }

    if (action === 'claim') {
      const orig = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Saving...';
      postForm(window.location.pathname, { action: 'claim', id: id })
        .then(resp => {
          if (resp && resp.success) {
            btn.classList.remove('btn-claim');
            btn.classList.add('btn-claimed');
            btn.textContent = 'Claimed';
            btn.disabled = true;
          } else {
            btn.disabled = false;
            btn.textContent = orig;
            alert(resp && (resp.error || resp.raw) ? (resp.error || resp.raw) : 'Could not claim.');
          }
        });
      return;
    }

    if (action === 'delete') {
      if (!confirm('Delete this order?')) return;
      const origText = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Deleting...';
      postForm(window.location.pathname, { action: 'delete', id: id })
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

<!-- optional cleanup of stray text nodes if needed -->
<script>
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.actions-cell').forEach(function(td){
    Array.from(td.childNodes).forEach(function(node){
      if (node.nodeType === Node.TEXT_NODE && /^\s*\++\s*$/.test(node.nodeValue)) {
        node.parentNode.removeChild(node);
      }
    });
  });
});
</script>

</body>
</html>
