<?php
session_start();
require_once __DIR__ . '/db.php';

if (empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}

$staff_id = (int)$_SESSION['staff_id'];
$staff_name = $_SESSION['staff_name'] ?? 'Staff';

// load staff profile (include branch)
$profile = null;
$ps = $mysqli->prepare("SELECT id, name, branch, meal_card_count FROM staff_profiles WHERE staff_id = ? LIMIT 1");
if ($ps) {
    $ps->bind_param('i', $staff_id);
    $ps->execute();
    $pres = $ps->get_result();
    if ($profile = $pres->fetch_assoc()) {
        $profile['branch'] = ($profile['branch'] ?? 'ANNEX');
    }
    $ps->close();
}
$staff_name = $profile['name'] ?? $staff_name;
$staff_branch_label = htmlspecialchars($profile['branch'] ?? 'ANNEX');

// ensure staff_custom_orders table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `staff_custom_orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `staff_id` INT NOT NULL,
  `user_id` INT NULL,
  `user_name` VARCHAR(150) NOT NULL,
  `meal` VARCHAR(255) NOT NULL,
  `pickup_time` VARCHAR(50) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `claimed` TINYINT(1) NOT NULL DEFAULT 0,
  `paid` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (`staff_id`),
  INDEX (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// AJAX actions (claim/delete/pay)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $result = ['success' => false];

    if (empty($_SESSION['staff_id'])) {
        echo json_encode($result); exit;
    }

    if ($action === 'claim' && $id > 0) {
        $stmt = $mysqli->prepare("UPDATE staff_custom_orders SET claimed = 1 WHERE id = ? AND staff_id = ? LIMIT 1");
        if ($stmt) { $stmt->bind_param('ii', $id, $staff_id); if ($stmt->execute()) $result['success'] = true; $stmt->close(); }
    } elseif ($action === 'pay' && $id > 0) {
        $stmt = $mysqli->prepare("UPDATE staff_custom_orders SET paid = 1 WHERE id = ? AND staff_id = ? LIMIT 1");
        if ($stmt) { $stmt->bind_param('ii', $id, $staff_id); if ($stmt->execute()) $result['success'] = true; $stmt->close(); }
    } elseif ($action === 'delete' && $id > 0) {
        // NEW: fetch identifying fields so we can remove the corresponding student_orders forwarding row
        $sel = $mysqli->prepare("SELECT user_name, meal, pickup_time FROM staff_custom_orders WHERE id = ? AND staff_id = ? LIMIT 1");
        $row = null;
        if ($sel) {
            $sel->bind_param('ii', $id, $staff_id);
            $sel->execute();
            $res = $sel->get_result();
            if ($res) $row = $res->fetch_assoc();
            $sel->close();
        }

        // delete the staff order
        $stmt = $mysqli->prepare("DELETE FROM staff_custom_orders WHERE id = ? AND staff_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('ii', $id, $staff_id);
            if ($stmt->execute()) {
                $result['success'] = true;

                // If we have the identifying student info, remove the forwarded student_orders entry
                if ($row && !empty($row['user_name']) && !empty($row['meal']) && isset($row['pickup_time'])) {
                    $del = $mysqli->prepare("DELETE FROM student_orders WHERE user_name = ? AND meal = ? AND pickup_time = ? AND forwarded = 1 LIMIT 1");
                    if ($del) {
                        $del->bind_param('sss', $row['user_name'], $row['meal'], $row['pickup_time']);
                        $del->execute();
                        $del->close();
                        // optional: indicate in response that a staging row was removed
                        $result['removed_student_order'] = true;
                    }
                    // Also remove any order_files attached to the staff order (cleanup)
                    $delFiles = $mysqli->prepare("DELETE FROM order_files WHERE table_name = 'staff_custom_orders' AND order_id = ? LIMIT 10");
                    if ($delFiles) { $delFiles->bind_param('i', $id); $delFiles->execute(); $delFiles->close(); }
                    // And remove submission records for this staff order
                    $delSub = $mysqli->prepare("DELETE FROM order_submissions WHERE table_name = 'staff_custom_orders' AND order_id = ? LIMIT 1");
                    if ($delSub) { $delSub->bind_param('i', $id); $delSub->execute(); $delSub->close(); }
                }
            }
            $stmt->close();
        }
    } else {
        $result['error'] = 'Invalid action';
    }

    echo json_encode($result);
    exit;
}

// ---------- NEW AJAX endpoint: return JSON list of staff orders ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['fetch_orders']) && !empty($_SESSION['staff_id'])) {
    header('Content-Type: application/json; charset=utf-8');
    $sid = (int)$_SESSION['staff_id'];
    $out = [];
    $qr = $mysqli->prepare("SELECT id, user_id, user_name, meal, pickup_time, quantity, claimed, paid, created_at FROM staff_custom_orders WHERE staff_id = ? ORDER BY created_at DESC");
    if ($qr) {
        $qr->bind_param('i', $sid);
        $qr->execute();
        $res = $qr->get_result();
        while ($r = $res->fetch_assoc()) {
            $out[] = [
                'id' => (int)$r['id'],
                'user_id' => (int)$r['user_id'],
                'user_name' => $r['user_name'],
                'meal' => $r['meal'],
                'pickup_time' => $r['pickup_time'],
                'quantity' => (int)$r['quantity'],
                'claimed' => (int)$r['claimed'],
                'paid' => (int)$r['paid'],
                'created_at' => $r['created_at'],
            ];
        }
        $qr->close();
    }
    echo json_encode(['orders' => $out]);
    exit;
}

// load orders for this staff
$displayOrders = [];
$qr = $mysqli->prepare("SELECT id, user_id, user_name, meal, pickup_time, quantity, claimed, paid, created_at FROM staff_custom_orders WHERE staff_id = ? ORDER BY created_at DESC");
if ($qr) {
    $qr->bind_param('i', $staff_id);
    $qr->execute();
    $res = $qr->get_result();
    while ($r = $res->fetch_assoc()) $displayOrders[] = $r;
    $qr->close();
}

function formatPickupTime($t){ if (!is_string($t)) return $t; if (preg_match('/[apm]/i',$t)) return $t; $dt = DateTime::createFromFormat('H:i',$t); if (!$dt) return $t; return ($dt->format('i')==='00')? $dt->format('g a'):$dt->format('g:i a'); }
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>QUICKBITE - <?php echo htmlspecialchars($staff_name); ?> Dashboard</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<style>
body{font-family:Arial,Helvetica,sans-serif;margin:0;padding:0;background:
  radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
  radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%)}

/* NAVBAR (exact copy from staff_dashboard.php) */
.navbar{position:fixed;top:0;left:0;width:240px;height:100vh;background:#f97316;color:#fff;display:flex;flex-direction:column;align-items:center;padding:18px 10px;box-shadow:4px 0 14px rgba(0,0,0,0.18);z-index:100}
.nav-logo{width:140px;height:140px;border-radius:50%;background-size:cover;background-position:center;margin-bottom:12px;transition:transform .18s ease, box-shadow .18s ease}
.nav-logo:hover{transform:scale(1.03);box-shadow:0 12px 30px rgba(0,0,0,0.12)}
.branch-label{margin-top:8px;font-weight:800;font-size:14px;color:rgba(255,255,255,0.95);letter-spacing:0.8px;text-transform:uppercase;text-align:center;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.nav-staff{margin-top:8px;text-align:center;font-weight:700;font-size:13px;color:rgba(255,255,255,0.95);text-transform:uppercase;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.nav-title{font-size:22px;font-weight:700;margin-bottom:auto}
.nav-bottom{margin-top:auto;margin-bottom:25px}
.nav-bottom a{color:#fff;font-size:18px;font-weight:600;text-decoration:none}

/* NAV LINKS (buttons) */
.nav-links{
  display:flex;
  flex-direction:column;
  gap:12px;
  width:100%;
  margin-top:12px;
  align-items:center;
}

.meals-button{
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

.meals-button:hover{
  transform:scale(1.06);
  box-shadow:0 18px 40px rgba(249,115,22,0.18), 0 4px 12px rgba(0,0,0,0.12);
  background:linear-gradient(90deg, rgba(255,255,255,0.18), rgba(255,255,255,0.06));
  outline: none;
}

/* PAGE CONTENT */
.page-wrap{margin-left:240px;padding:12px}
h2{font-size:24px;font-weight:700;margin:0 0 12px 0;color:#102030}
.table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #eee;font-size:13px}
.table th,.table td{padding:8px;border-bottom:1px solid #f0f0f0;text-align:left}
.btn{padding:6px 10px;border-radius:6px;border:0;cursor:pointer;font-weight:700}
.btn-claim{background:#fff2f9;color:#c14b7a}
.btn-claimed{background:#2ecc71;color:#fff}
.btn-pay{background:#fff;color:#0b69ff}
.btn-delete{background:#fff;color:#b00020}

/* small meals grid used on staff dashboard */
.meals-grid{ display:grid; grid-template-columns:repeat(3,320px); gap:24px 36px; justify-content:center; align-items:start; max-width:1100px; margin:10px auto 22px; }
.meal-card{ width:320px; border-radius:12px; background:#fff; border:1px solid #e6e9ee; box-shadow:0 10px 26px rgba(16,32,56,0.06); padding:14px; cursor:pointer; display:flex; flex-direction:column; align-items:center; transition:transform .18s,box-shadow .18s;}
.meal-card:hover{ transform:translateY(-6px); box-shadow:0 18px 40px rgba(16,32,56,0.12); }
.meal-image{ width:100%; height:140px; border-radius:10px; background:#f3f6fa; display:flex; align-items:center; justify-content:center; overflow:hidden; margin-bottom:12px; }
.meal-image img{ width:100%; height:100%; object-fit:cover; display:block; }
.meal-title{ font-size:16px; font-weight:800; color:#102030; margin-bottom:6px; text-align:center; }
.meal-desc{ font-size:13px; color:#6b7786; text-align:center; }
@media (max-width:1000px){ .meals-grid{ grid-template-columns:repeat(2,1fr);} .meal-card{ width:100%; max-width:460px; } }
@media (max-width:640px){ .meals-grid{ grid-template-columns:repeat(1,1fr); gap:16px; } }
/* polish: table row hover and button motion */
.table tbody tr{transition:background .12s ease}
.table tbody tr:hover{background:#fffafc}
.btn{transition:transform .14s ease, box-shadow .14s ease}
.btn:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(0,0,0,0.10)}
.btn:active{transform:translateY(0);box-shadow:0 6px 16px rgba(0,0,0,0.08)}
</style>
</head>
<body>

<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png');"></div>
  <div class="branch-label"><?php echo $staff_branch_label; ?></div>
  <div class="nav-staff">Staff <?php echo htmlspecialchars($staff_name); ?></div>
  
  <!-- NEW: nav-links with MEALS, ORDERS, FEEDBACK buttons -->
  <div class="nav-links">
    <a href="meals_custom.php" class="meals-button">MEALS</a>
    <a href="staff_dashboard_custom.php" class="meals-button">ORDERS</a>
    <a href="feedback_custom.php" class="meals-button">FEEDBACK</a>
  </div>

  <div style="margin-top:auto;padding-bottom:18px"><a href="staff_logout.php" style="color:#fff;text-decoration:none">Logout</a></div>
</div>

<div class="page-wrap">
  <h2><?php echo htmlspecialchars($staff_name); ?> — Orders</h2>
  
  <table class="table" aria-live="polite">
    <thead><tr><th>Pickup</th><th>Student</th><th>Meal</th><th>Qty</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody id="staffOrdersTbody">
      <?php if (empty($displayOrders)): ?>
        <tr><td colspan="6" style="padding:14px;color:#666">No orders yet.</td></tr>
      <?php else: foreach ($displayOrders as $o): ?>
        <tr data-id="<?php echo (int)$o['id']; ?>">
          <td><?php echo htmlspecialchars(formatPickupTime($o['pickup_time'])); ?></td>
          <td><?php echo htmlspecialchars($o['user_name']); ?></td>
          <td><?php echo htmlspecialchars($o['meal']); ?></td>
          <td style="text-align:center;font-weight:700"><?php echo (int)$o['quantity']; ?></td>
          <td><?php if (!empty($o['paid'])) echo '<span style="background:#e6ffef;color:#0b5132;padding:4px 8px;border-radius:4px">Paid</span>'; else echo '<span style="background:#fff6ea;color:#8a3b00;padding:4px 8px;border-radius:4px">Pending</span>'; ?></td>
          <td>
            <?php if (!empty($o['claimed'])): ?>
              <button class="btn btn-claimed" disabled>Claimed</button>
            <?php else: ?>
              <button class="btn btn-claim" data-action="claim">Claim</button>
            <?php endif; ?>
            <?php if (!empty($o['paid'])): ?>
              <button class="btn btn-claimed" disabled>Paid</button>
            <?php else: ?>
              <button class="btn btn-pay" data-action="pay">Pay</button>
            <?php endif; ?>
            <button class="btn btn-delete" data-action="delete">Delete</button>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<script>
(function(){
  function postForm(data) {
    const params = new URLSearchParams();
    for (const k in data) if (Object.prototype.hasOwnProperty.call(data,k)) params.append(k, data[k]);
    return fetch(window.location.pathname, { method: 'POST', body: params, credentials: 'same-origin' })
      .then(res => res.text().then(txt => { try { return JSON.parse(txt || '{}'); } catch(e) { return { success:false, raw:txt }; } }))
      .catch(err => ({ success:false, error: err.message || 'Network error' }));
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

    if (action === 'delete') {
      if (!confirm('Delete this order?')) return;
    }

    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = action === 'delete' ? 'Deleting...' : 'Saving...';

    postForm({ action: action, id: id })
      .then(resp => {
        if (resp && resp.success) {
          if (action === 'delete') {
            tr.parentNode.removeChild(tr);
          } else if (action === 'claim') {
            btn.classList.remove('btn-claim'); btn.classList.add('btn-claimed'); btn.textContent = 'Claimed'; btn.disabled = true;
          } else if (action === 'pay') {
            btn.classList.remove('btn-pay'); btn.classList.add('btn-claimed'); btn.textContent = 'Paid'; btn.disabled = true;
          }
        } else {
          btn.disabled = false;
          btn.textContent = orig;
          alert(resp && (resp.error || resp.raw) ? (resp.error || resp.raw) : 'Operation failed');
        }
      });
  });
})();
</script>

<script>
// ---------- NEW: Poll backend for new/updated staff orders and refresh table ----------
(function(){
  const tbody = document.getElementById('staffOrdersTbody');

  function buildRow(o) {
    const tr = document.createElement('tr');
    tr.setAttribute('data-id', o.id);
    const pickup = escapeHtml(formatPickup(o.pickup_time));
    const student = escapeHtml(o.user_name);
    const meal = escapeHtml(o.meal);
    const qty = Number(o.quantity) || 1;
    const paid = Number(o.paid) ? true : false;
    const claimed = Number(o.claimed) ? true : false;

    tr.innerHTML = ''
      + '<td>' + pickup + '</td>'
      + '<td>' + student + '</td>'
      + '<td>' + meal + '</td>'
      + '<td style="text-align:center;font-weight:700">' + qty + '</td>'
      + '<td>' + (paid ? '<span style="background:#e6ffef;color:#0b5132;padding:4px 8px;border-radius:4px">Paid</span>' : '<span style="background:#fff6ea;color:#8a3b00;padding:4px 8px;border-radius:4px">Pending</span>') + '</td>'
      + '<td>'
        + (claimed ? '<button class="btn btn-claimed" disabled>Claimed</button>' : '<button class="btn btn-claim" data-action="claim">Claim</button>')
        + (paid ? '<button class="btn btn-claimed" disabled>Paid</button>' : '<button class="btn btn-pay" data-action="pay">Pay</button>')
        + '<button class="btn btn-delete" data-action="delete">Delete</button>'
      + '</td>';
    return tr;
  }

  // same pickup formatting as server helper (simple fallback)
  function formatPickup(val) {
    if (!val) return '';
    if (/[ap]m/i.test(val)) return val;
    const parts = val.split(':');
    if (parts.length >= 2) {
      const h = parseInt(parts[0],10);
      const m = parts[1];
      if (isNaN(h)) return val;
      const d = new Date();
      d.setHours(h); d.setMinutes(parseInt(m,10));
      // format like "1:00 pm" or "11:30 am"
      let hour = d.getHours();
      const ampm = hour >= 12 ? 'pm' : 'am';
      hour = hour % 12 || 12;
      return (m === '00') ? (hour + ' ' + ampm) : (hour + ':' + (m.padStart? m.padStart(2,'0') : m) + ' ' + ampm);
    }
    return val;
  }

  function escapeHtml(s){ return String(s || '').replace(/[&<>"']/g, function(m){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]; }); }

  // Replace tbody with fresh rows while preserving existing DOM for buttons (event delegation handles actions)
  function refresh() {
    fetch(window.location.pathname + '?fetch_orders=1', { credentials: 'same-origin' })
      .then(r => r.json())
      .then(json => {
        if (!json || !Array.isArray(json.orders)) return;
        // build fragment
        const frag = document.createDocumentFragment();
        if (json.orders.length === 0) {
          const tr = document.createElement('tr');
          tr.innerHTML = '<td colspan="6" style="padding:14px;color:#666">No orders yet.</td>';
          frag.appendChild(tr);
        } else {
          json.orders.forEach(o => {
            frag.appendChild(buildRow(o));
          });
        }
        // replace
        tbody.innerHTML = '';
        tbody.appendChild(frag);
      })
      .catch(() => {
        // silent failure
      });
  }

  // initial poll
  setTimeout(refresh, 600); // small delay
  // poll every 8 seconds
  setInterval(refresh, 8000);
})();
</script>

</body>
</html>
