<?php
session_start();
require_once __DIR__ . '/db.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

$admin_email = $_SESSION['admin_email'] ?? 'Admin';

// ensure pending_staff_requests table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `pending_staff_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `branch` VARCHAR(150),
    `requested_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ensure staff_profiles table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `staff_profiles` (
    `staff_id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150),
    `email` VARCHAR(150) UNIQUE,
    `password` VARCHAR(255),
    `branch` VARCHAR(150),
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// handle approve/reject actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $request_id = (int)($_POST['request_id'] ?? 0);

    if ($action === 'approve' && $request_id > 0) {
        // fetch pending request
        $stmt = $mysqli->prepare("SELECT name, email, password, branch FROM pending_staff_requests WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $request_id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($req = $res->fetch_assoc()) {
                // insert into staff_profiles
                $ins = $mysqli->prepare("INSERT INTO staff_profiles (name, email, password, branch) VALUES (?,?,?,?)");
                if ($ins) {
                    $ins->bind_param('ssss', $req['name'], $req['email'], $req['password'], $req['branch']);
                    if ($ins->execute()) {
                        // delete from pending
                        $del = $mysqli->prepare("DELETE FROM pending_staff_requests WHERE id = ?");
                        if ($del) {
                            $del->bind_param('i', $request_id);
                            $del->execute();
                            $del->close();
                        }
                    }
                    $ins->close();
                }
            }
            $stmt->close();
        }
    } elseif ($action === 'reject' && $request_id > 0) {
        $del = $mysqli->prepare("DELETE FROM pending_staff_requests WHERE id = ?");
        if ($del) {
            $del->bind_param('i', $request_id);
            $del->execute();
            $del->close();
        }
    }
}

// fetch all pending requests
$pending = [];
$res = $mysqli->query("SELECT id, name, email, branch, requested_at FROM pending_staff_requests ORDER BY requested_at DESC");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $pending[] = $r;
    }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Admin Dashboard</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<style>
body{font-family:Arial,Helvetica,sans-serif;margin:0;padding:24px;background:
  radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
  radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%)}
.container{max-width:1000px;margin:0 auto}
.header{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px}
h1{margin:0;color:#102030}
.logout{background:#1e3a5f;color:#fff;padding:8px 12px;border-radius:6px;text-decoration:none;font-weight:700;font-size:13px}
.logout:hover{background:#152847}

.table{width:100%;border-collapse:collapse;background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 8px 30px rgba(16,32,56,0.06)}
.table thead{background:#f7fafc;color:#334155}
.table th{padding:12px 15px;text-align:left;font-weight:700}
.table td{padding:12px 15px;border-top:1px solid #e6e9ee}
.actions{display:flex;gap:8px}
.btn{padding:6px 10px;border:0;border-radius:6px;cursor:pointer;font-weight:700;font-size:12px}
.btn-approve{background:#10b981;color:#fff}
.btn-approve:hover{background:#059669}
.btn-reject{background:#ef4444;color:#fff}
.btn-reject:hover{background:#dc2626}

.empty{text-align:center;color:#6b7280;padding:24px;background:#fff;border-radius:8px}
/* polish: row hover and button motion */
.table tbody tr{transition:background .12s ease}
.table tbody tr:hover{background:#f9fbff}
.btn{transition:transform .14s ease, box-shadow .14s ease}
.btn:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(0,0,0,0.08)}
.btn:active{transform:translateY(0);box-shadow:0 6px 16px rgba(0,0,0,0.06)}
</style>
</head>
<body>

<div class="container">
  <div class="header">
    <h1>Admin Dashboard</h1>
    <a href="admin_logout.php" class="logout">Logout</a>
  </div>

  <p style="color:#6b7280">Logged in as: <strong><?php echo htmlspecialchars($admin_email); ?></strong></p>

  <h2 style="color:#102030">Pending Staff Registration Requests</h2>

  <?php if (empty($pending)): ?>
    <div class="empty">No pending requests.</div>
  <?php else: ?>
    <table class="table">
      <thead>
        <tr>
          <th>Name</th>
          <th>Email</th>
          <th>Branch</th>
          <th>Requested At</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pending as $p): ?>
          <tr>
            <td><?php echo htmlspecialchars($p['name']); ?></td>
            <td><?php echo htmlspecialchars($p['email']); ?></td>
            <td><?php echo htmlspecialchars($p['branch'] ?? 'N/A'); ?></td>
            <td><?php echo htmlspecialchars(date('M j, Y H:i', strtotime($p['requested_at']))); ?></td>
            <td>
              <div class="actions">
                <form method="post" style="display:inline">
                  <input type="hidden" name="action" value="approve">
                  <input type="hidden" name="request_id" value="<?php echo (int)$p['id']; ?>">
                  <button type="submit" class="btn btn-approve">Approve</button>
                </form>
                <form method="post" style="display:inline">
                  <input type="hidden" name="action" value="reject">
                  <input type="hidden" name="request_id" value="<?php echo (int)$p['id']; ?>">
                  <button type="submit" class="btn btn-reject">Reject</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

</body>
</html>
