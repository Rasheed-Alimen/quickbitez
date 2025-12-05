<?php
session_start();
require_once __DIR__ . '/db.php';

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
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// fetch orders specifically from ozanam_orders
$orders = [];
$res = $mysqli->query("SELECT id, pickup_time, user_name, meal, COALESCE(claimed,0) AS claimed, created_at FROM ozanam_orders ORDER BY STR_TO_DATE(pickup_time, '%H:%i') ASC, created_at ASC");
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
  margin-bottom: 25px;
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
.table th:nth-child(2){ width:30%; } /* Student Name */
.table th:nth-child(3){ width:40%; } /* Meal */
.table th:nth-child(4){ width:15%; } /* Actions */

/* reduce button padding for compact layout */
.btn { padding:6px 8px; font-size:13px; }
.btn-claim, .btn-claimed, .btn-delete { white-space:nowrap; }

/* optional: hide overly long meal text and provide ellipsis */
.table td { overflow:hidden; text-overflow:ellipsis; }

.logout{background:#ff5fa8;color:#fff;padding:8px 12px;text-decoration:none;border-radius:6px}
.empty{color:#666;padding:14px}

/* action buttons */
.btn {padding:6px 10px;border-radius:6px;border:1px solid rgba(0,0,0,0.08);cursor:pointer;font-weight:600}
.btn-claim {background:#fff2f9;color:#c14b7a;border-color:rgba(193,60,105,0.12)}
.btn-claimed {background:#2ecc71;color:#fff;border-color:rgba(46,204,113,0.12)}
.btn-delete {background:#fff;color:#b00020;border-color:rgba(176,0,32,0.08);margin-left:8px}
.actions-cell {white-space:nowrap}
</style>
</head>
<body>

<!-- LEFT SIDEBAR NAVBAR (minimal: only logout as requested) -->
<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png');"></div>

  <!-- staff name under the logo -->
  <div class="nav-staff">Staff <?php echo htmlspecialchars($staff_name); ?></div>

  <!-- new nav links -->
  <div class="nav-links">
    <a href="staff_dashboard_sofia.php" class="active">Orders</a>
    <a href="staff_dashboard_sofia.php">Meals</a>
  </div>

  <div class="nav-bottom">
    <a href="staff_logout.php">Logout</a>
  </div>
</div>

<!-- wrap the page content so it sits right of the sidebar -->
<div class="page-wrap">

  <?php if (empty($orders)): ?>
    <div class="empty">No orders yet.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table" aria-live="polite">
        <thead>
          <tr><th>Pickup Time</th><th>Student Name</th><th>Meal</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
            <tr data-id="<?php echo (int)$o['id']; ?>">
              <td><?php echo htmlspecialchars(formatPickupTime($o['pickup_time'])); ?></td>
              <td><?php echo htmlspecialchars($o['user_name']); ?></td>
              <td><?php echo htmlspecialchars($o['meal']); ?></td>
              <td class="actions-cell">
                <?php if ((int)$o['claimed'] === 1): ?>
                  <button class="btn btn-claimed" disabled>Claimed</button>
                <?php else: ?>
                  <button class="btn btn-claim" data-action="claim">Claim</button>
                <?php endif; ?>
                <button class="btn btn-delete" data-action="delete">Delete</button>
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
  function jsonPost(data){
    return fetch('staff_actions_sofia.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data),
      credentials: 'same-origin'
    }).then(response => {
      if (!response.ok) {
        return response.text().then(txt => { throw new Error(txt || 'Server error'); });
      }
      return response.text().then(txt => {
        try { return JSON.parse(txt || '{}'); } catch (e) { throw new Error('Invalid JSON response'); }
      });
    });
  }

  document.querySelectorAll('table.table').forEach(table => {
    table.addEventListener('click', function(e){
      const btn = e.target.closest('button[data-action]');
      if (!btn) return;
      const tr = btn.closest('tr');
      const id = parseInt(tr.getAttribute('data-id'), 10);
      const action = btn.getAttribute('data-action');

      if (!id) { alert('Invalid order id'); return; }

      if (action === 'claim') {
        btn.disabled = true;
        const original = btn.textContent;
        btn.textContent = 'Saving...';
        jsonPost({ action: 'claim', id: id }).then(resp => {
          if (resp && resp.success) {
            btn.classList.remove('btn-claim');
            btn.classList.add('btn-claimed');
            btn.textContent = 'Claimed';
            btn.disabled = true;
          } else {
            btn.disabled = false;
            btn.textContent = original;
            alert(resp && resp.error ? resp.error : 'Could not claim.');
          }
        }).catch(err => {
          btn.disabled = false;
          btn.textContent = 'Claim';
          console.error(err);
          alert('Error: ' + (err.message || 'Network/server error'));
        });
      }

      if (action === 'delete') {
        if (!confirm('Delete this order?')) return;
        btn.disabled = true;
        const origText = btn.textContent;
        btn.textContent = 'Deleting...';
        jsonPost({ action: 'delete', id: id }).then(resp => {
          if (resp && resp.success) {
            tr.parentNode.removeChild(tr);
          } else {
            btn.disabled = false;
            btn.textContent = origText;
            alert(resp && resp.error ? resp.error : 'Could not delete.');
          }
        }).catch(err => {
          btn.disabled = false;
          btn.textContent = origText;
          console.error(err);
          alert('Error: ' + (err.message || 'Network/server error'));
        });
      }
    });
  });
})();
</script>
</body>
</html>
