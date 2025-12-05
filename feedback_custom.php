<?php
session_start();
require_once __DIR__ . '/db.php';

if (empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}

$staff_id = (int)$_SESSION['staff_id'];
$staff_name = $_SESSION['staff_name'] ?? '';
$staff_branch = $_SESSION['branch'] ?? '';

// ensure feedback table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `feedback` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_id` INT NULL,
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

// handle AJAX actions: mark_read / delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax']) && $_POST['ajax'] === '1') {
    $action = $_POST['action'] ?? '';
    $fid = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    header('Content-Type: application/json; charset=utf-8');

    if ($action === 'mark_read' && $fid > 0) {
        $val = isset($_POST['read']) && $_POST['read'] == '1' ? 1 : 0;
        $stmt = $mysqli->prepare("UPDATE feedback SET is_read = ? WHERE id = ? AND (staff_id = ? OR staff_branch = ?)");
        if ($stmt) {
            $stmt->bind_param('iiis', $val, $fid, $staff_id, $staff_branch);
            if ($stmt->execute()) { echo json_encode(['success'=>true]); $stmt->close(); exit; }
            $stmt->close();
        }
        echo json_encode(['success'=>false,'error'=>'Could not update.']); exit;
    }

    if ($action === 'delete' && $fid > 0) {
        $stmt = $mysqli->prepare("DELETE FROM feedback WHERE id = ? AND (staff_id = ? OR staff_branch = ?)");
        if ($stmt) {
            $stmt->bind_param('iis', $fid, $staff_id, $staff_branch);
            if ($stmt->execute()) { echo json_encode(['success'=>true]); $stmt->close(); exit; }
            $stmt->close();
        }
        echo json_encode(['success'=>false,'error'=>'Could not delete.']); exit;
    }

    echo json_encode(['success'=>false,'error'=>'Unknown action']);
    exit;
}

// fetch feedbacks for this staff (by id or branch)
$feedbacks = [];
$sel = $mysqli->prepare("SELECT id, user_id, user_name, message, rating, is_read, created_at FROM feedback WHERE (staff_id = ? OR (staff_branch IS NOT NULL AND staff_branch = ?)) ORDER BY created_at DESC");
if ($sel) {
    $sel->bind_param('is', $staff_id, $staff_branch);
    $sel->execute();
    $res = $sel->get_result();
    while ($r = $res->fetch_assoc()) $feedbacks[] = $r;
    $sel->close();
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Feedback — <?php echo htmlspecialchars($staff_branch ?: $staff_name ?: 'Staff'); ?></title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<link rel="stylesheet" href="assets/style.css">
<style>
/* reuse site styles, table similar to feedback_robert.php */
body{font-family:Arial,Helvetica,sans-serif;margin:0;padding:0;background:
  radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
  radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%)}
.navbar{position:fixed;top:0;left:0;width:240px;height:100vh;background:linear-gradient(180deg,#f97316 0%, #fb8b24 100%);color:#fff;display:flex;flex-direction:column;align-items:center;padding:18px 10px;box-shadow:4px 0 20px rgba(0,0,0,0.20)}
.nav-logo{width:140px;height:140px;border-radius:50%;background-size:cover;margin-bottom:12px}
.nav-staff{margin-top:8px;text-align:center;font-weight:700;font-size:13px;color:rgba(255,255,255,0.95);text-transform:uppercase;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:160px}
.page-wrap{margin-left:240px;padding:24px}

/* table */
.feedback-table{width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 8px 30px rgba(16,32,56,0.06)}
.feedback-table thead th{background:#f7fafc;color:#334155;padding:12px 15px;text-align:left}
.feedback-table tbody td{padding:12px 15px;border-top:1px solid #eef2f6;vertical-align:top}
.badge{display:inline-block;padding:6px 10px;border-radius:8px;font-weight:700;color:#fff}
.badge-unread{background:#2563eb}
.badge-read{background:#94a3b8;color:#102030}
.btn{padding:8px 10px;border-radius:8px;border:0;cursor:pointer;font-weight:700}
.btn-danger{background:#b00020;color:#fff}
.btn-muted{background:#f1f5f9;color:#102030}
.small{font-size:13px;color:#6b7280}
.actions{display:flex;gap:8px;align-items:center}

/* NEW: large unified sidebar buttons like the screenshot */
.nav-links { display:flex; flex-direction:column; gap:12px; margin-top:16px; width:100%; align-items:center; }
.nav-links .side-btn{
  width:88%;
  height:56px;
  border-radius:12px;
  border:0;
  background: linear-gradient(180deg, #ffb869 0%, #fb8b24 100%);
  color:#fff;
  font-weight:800;
  font-size:16px;
  letter-spacing:0.6px;
  text-transform:uppercase;
  display:inline-flex;
  align-items:center;
  justify-content:center;
  box-shadow:0 12px 30px rgba(249,115,22,0.18), inset 0 -6px 18px rgba(255,255,255,0.06);
  cursor:pointer;
  transition: transform .14s ease, box-shadow .14s ease;
}
.nav-links .side-btn:hover{ transform: translateY(-4px) scale(1.02); box-shadow:0 20px 46px rgba(249,115,22,0.22); }
.nav-links .side-btn:active{ transform: translateY(-1px); box-shadow:0 10px 22px rgba(249,115,22,0.16); }

/* polish: row hover and button motion */
.feedback-table tbody tr{transition:background .12s ease}
.feedback-table tbody tr:hover{background:#fbfdff}
.btn{transition:transform .14s ease, box-shadow .14s ease}
.btn:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(0,0,0,0.10)}
.btn:active{transform:translateY(0);box-shadow:0 6px 16px rgba(0,0,0,0.08)}
</style>
</head>
<body>

<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png')"></div>
  <div class="nav-staff"><?php echo htmlspecialchars($staff_branch ?: $staff_name); ?></div>

  <!-- UPDATED: only the three large sidebar buttons, design copied from screenshot -->
  <div class="nav-links">
    <button class="side-btn" type="button" onclick="window.location.href='meals_custom.php'">MEALS</button>
    <button class="side-btn" type="button" onclick="window.location.href='orders_students.php'">ORDERS</button>
    <button class="side-btn" type="button" onclick="window.location.href='feedback_custom.php'">FEEDBACK</button>
  </div>

  <div style="margin-top:auto;margin-bottom:18px"><a href="staff_logout.php" style="color:#fff;text-decoration:none;font-weight:600">Logout</a></div>
</div>

<div class="page-wrap">
  <h2 style="margin:0 0 12px 0">Feedback — <?php echo htmlspecialchars($staff_branch ?: $staff_name ?: 'Staff'); ?></h2>

  <table class="feedback-table" aria-describedby="feedbackList">
    <thead>
      <tr>
        <th style="width:220px">Date</th>
        <th>From</th>
        <th>Message</th>
        <th style="width:110px">Rating</th>
        <th style="width:160px">Status / Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($feedbacks)): ?>
        <tr><td colspan="5" class="small" style="text-align:center;padding:24px">No feedback yet.</td></tr>
      <?php else: foreach ($feedbacks as $f): ?>
        <tr data-id="<?php echo (int)$f['id']; ?>">
          <td>
            <div style="font-weight:700"><?php echo htmlspecialchars(date('M j, Y H:i', strtotime($f['created_at']))); ?></div>
            <div class="small">#<?php echo (int)$f['id']; ?></div>
          </td>
          <td>
            <div style="font-weight:800"><?php echo htmlspecialchars($f['user_name'] ?: 'Anonymous'); ?></div>
            <div class="small">User ID: <?php echo htmlspecialchars($f['user_id'] ?? ''); ?></div>
          </td>
          <td><div style="white-space:pre-wrap"><?php echo htmlspecialchars($f['message']); ?></div></td>
          <td>
            <?php if ($f['rating'] !== null && $f['rating'] !== ''): ?>
              <div style="font-weight:800"><?php echo (int)$f['rating']; ?>/5</div>
            <?php else: ?>
              <div class="small">No rating</div>
            <?php endif; ?>
          </td>
          <td>
            <div class="actions">
              <?php if ($f['is_read']): ?>
                <span class="badge badge-read">Read</span>
                <button class="btn btn-muted mark-read" data-read="0">Mark unread</button>
              <?php else: ?>
                <span class="badge badge-unread">New</span>
                <button class="btn btn-muted mark-read" data-read="1">Mark read</button>
              <?php endif; ?>
              <button class="btn btn-danger delete-feedback">Delete</button>
            </div>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<script>
// AJAX actions for mark read / delete
(function(){
  function ajaxPost(data, cb){
    fetch('feedback_custom.php', {
      method: 'POST',
      headers: {'Accept':'application/json'},
      body: new URLSearchParams(data)
    }).then(r => r.json()).then(cb).catch(()=>cb({success:false}));
  }

  document.querySelectorAll('.mark-read').forEach(function(btn){
    btn.addEventListener('click', function(){
      var tr = this.closest('tr');
      var id = tr.getAttribute('data-id');
      var read = this.getAttribute('data-read');
      this.disabled = true;
      ajaxPost({ajax:1, action:'mark_read', id:id, read:read}, (res)=>{
        this.disabled = false;
        if (res && res.success) {
          // update UI
          setTimeout(()=>location.reload(), 200); // simple refresh to reflect state
        } else alert('Could not update');
      });
    });
  });

  document.querySelectorAll('.delete-feedback').forEach(function(btn){
    btn.addEventListener('click', function(){
      if (!confirm('Delete this feedback?')) return;
      var tr = this.closest('tr');
      var id = tr.getAttribute('data-id');
      this.disabled = true;
      ajaxPost({ajax:1, action:'delete', id:id}, (res)=>{
        this.disabled = false;
        if (res && res.success) {
          tr.parentNode.removeChild(tr);
        } else alert('Could not delete');
      });
    });
  });
})();
</script>

</body>
</html>
