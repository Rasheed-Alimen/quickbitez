<?php
session_start();
require_once __DIR__ . '/db.php';

if (empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}

$staff_id = (int)$_SESSION['staff_id'];
$staff_name = $_SESSION['staff_name'] ?? 'Staff';

// load staff profile (branch, meal_card_count)
$profile = null;
$ps = $mysqli->prepare("SELECT id, name, branch, meal_card_count FROM staff_profiles WHERE staff_id = ? LIMIT 1");
if ($ps) {
    $ps->bind_param('i', $staff_id);
    $ps->execute();
    $pres = $ps->get_result();
    $profile = $pres->fetch_assoc() ?: null;
    $ps->close();
}
$staff_branch_label = htmlspecialchars($profile['branch'] ?? 'ANNEX');
$meal_card_count = max(1, min(6, (int)($profile['meal_card_count'] ?? 6)));

// ensure staff_custom_meals exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `staff_custom_meals` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `staff_id` INT NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT NOT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (`staff_id`, `name`),
  INDEX (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// handle POST actions: save (add/edit) and delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['action']) && $_POST['action'] === 'delete' && !empty($_POST['id'])) {
        $did = (int)$_POST['id'];
        $d = $mysqli->prepare("DELETE FROM staff_custom_meals WHERE id = ? AND staff_id = ? LIMIT 1");
        if ($d) { $d->bind_param('ii', $did, $staff_id); $d->execute(); $d->close(); }
        header('Location: meals_custom.php'); exit;
    }

    if (!empty($_POST['action']) && $_POST['action'] === 'save') {
        $mid = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $mname = trim($_POST['name'] ?? '');
        $mdesc = trim($_POST['description'] ?? '');

        // handle optional image upload
        $uploadedFilename = null;
        if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $uploads_dir = __DIR__ . '/assets/meals';
            if (!is_dir($uploads_dir)) mkdir($uploads_dir, 0755, true);
            $orig = $_FILES['image']['name'];
            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            $safeBase = preg_replace('/[^a-z0-9-_]/i', '_', pathinfo($orig, PATHINFO_FILENAME));
            $uploadedFilename = sprintf('%s_staff_%d_%s.%s', date('YmdHis'), $staff_id, $safeBase, $ext);
            $dest = $uploads_dir . '/' . $uploadedFilename;
            if (!move_uploaded_file($_FILES['image']['tmp_name'], $dest)) {
                $uploadedFilename = null;
            }
        }

        if ($mid > 0) {
            if ($uploadedFilename) {
                $up = $mysqli->prepare("UPDATE staff_custom_meals SET name = ?, description = ?, image = ? WHERE id = ? AND staff_id = ? LIMIT 1");
                if ($up) { $up->bind_param('sssii', $mname, $mdesc, $uploadedFilename, $mid, $staff_id); $up->execute(); $up->close(); }
            } else {
                $up = $mysqli->prepare("UPDATE staff_custom_meals SET name = ?, description = ? WHERE id = ? AND staff_id = ? LIMIT 1");
                if ($up) { $up->bind_param('ssii', $mname, $mdesc, $mid, $staff_id); $up->execute(); $up->close(); }
            }
        } else {
            if ($uploadedFilename) {
                $ins = $mysqli->prepare("INSERT INTO staff_custom_meals (staff_id, name, description, image) VALUES (?,?,?,?)");
                if ($ins) { $ins->bind_param('isss', $staff_id, $mname, $mdesc, $uploadedFilename); $ins->execute(); $ins->close(); }
            } else {
                $ins = $mysqli->prepare("INSERT INTO staff_custom_meals (staff_id, name, description) VALUES (?,?,?)");
                if ($ins) { $ins->bind_param('iss', $staff_id, $mname, $mdesc); $ins->execute(); $ins->close(); }
            }
        }
        header('Location: meals_custom.php'); exit;
    }
}

// load this staff's meals limited by meal_card_count
$meals = [];
$qr = $mysqli->prepare("SELECT id, name, description, image FROM staff_custom_meals WHERE staff_id = ? ORDER BY created_at DESC LIMIT ?");
if ($qr) {
    $qr->bind_param('ii', $staff_id, $meal_card_count);
    $qr->execute();
    $res = $qr->get_result();
    while ($r = $res->fetch_assoc()) $meals[] = $r;
    $qr->close();
}

// fill placeholders to reach meal_card_count
for ($i = count($meals); $i < $meal_card_count; $i++) {
    $meals[] = ['id' => null, 'name' => 'Add New Meal', 'description' => 'Click to add a new meal', 'image' => ''];
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>My Meals — <?php echo htmlspecialchars($staff_name); ?></title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<style>
/* keep navbar identical to staff_dashboard_custom.php */
body{font-family:Arial,Helvetica,sans-serif;margin:0;padding:0;background:
  radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
  radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%)}
.navbar{position:fixed;top:0;left:0;width:240px;height:100vh;background:linear-gradient(180deg,#f97316 0%, #fb8b24 100%);color:#fff;display:flex;flex-direction:column;align-items:center;padding:18px 10px;box-shadow:4px 0 20px rgba(0,0,0,0.20);z-index:100}
.nav-logo{width:140px;height:140px;border-radius:50%;background-size:cover;background-position:center;margin-bottom:12px}
.branch-label{margin-top:8px;font-weight:800;font-size:14px;color:rgba(255,255,255,0.95);letter-spacing:0.8px;text-transform:uppercase;text-align:center;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.nav-staff{margin-top:8px;text-align:center;font-weight:700;font-size:13px;color:rgba(255,255,255,0.95);text-transform:uppercase;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.nav-links{display:flex;flex-direction:column;gap:12px;width:100%;margin-top:12px;align-items:center}
.meals-button{display:inline-block;width:88%;text-align:center;padding:12px 10px;border-radius:10px;font-weight:800;color:#fff;text-decoration:none;background:linear-gradient(90deg, rgba(255,255,255,0.08), rgba(255,255,255,0.03));border:1px solid rgba(255,255,255,0.06);box-shadow:0 6px 18px rgba(0,0,0,0.06)}
.meals-button:hover{transform:scale(1.04);}

/* content & grid (same look as reservation.php) */
.page-wrap{margin-left:240px;padding:60px 20px;box-sizing:border-box}
h2{font-size:24px;margin:0 0 18px 0;color:#102030}
.meals-grid{display:grid;grid-template-columns:repeat(3,320px);gap:24px 36px;justify-content:center;align-items:start;max-width:1100px;margin:0 auto}
.meal-card{width:320px;border-radius:12px;background:#fff;border:1px solid #e6e9ee;box-shadow:0 10px 26px rgba(16,32,56,0.06);padding:14px;cursor:pointer;display:flex;flex-direction:column;align-items:center;transition:transform .18s,box-shadow .18s}
.meal-card:hover{transform:translateY(-8px);box-shadow:0 20px 50px rgba(16,32,56,0.14)}
.meal-image{width:100%;height:180px;border-radius:10px;background:#f3f6fa;display:flex;align-items:center;justify-content:center;overflow:hidden;margin-bottom:12px}
.meal-image img{width:100%;height:100%;object-fit:cover}
.meal-title{font-size:18px;font-weight:800;color:#102030;margin-bottom:6px}
.meal-desc{font-size:13px;color:#6b7786;text-align:center;padding:0 6px}
.controls{display:flex;gap:8px;margin-top:8px}
.btn{padding:8px 10px;border-radius:8px;border:0;font-weight:800;cursor:pointer}
.btn-edit{background:#1e3a5f;color:#fff}
.btn-delete{background:#fff;color:#b00020;border:1px solid rgba(0,0,0,0.06)}
@media (max-width:1000px){ .meals-grid{grid-template-columns:repeat(2,1fr);} .meal-card{width:100%;max-width:460px} }
@media (max-width:640px){ .meals-grid{grid-template-columns:repeat(1,1fr);gap:16px} }

/* use the same modal/backdrop styling as reservation.php */
.modal-backdrop{
  position:fixed; inset:0;
  background:rgba(0,0,0,0.45);
  display:none; align-items:center; justify-content:center;
  z-index:120;
}
.modal{
  background:white;
  border-radius:12px;
  padding:22px;
  width:420px;
  max-width:92%;
  box-shadow:0 18px 45px rgba(0,0,0,0.25);
}
.modal h3{ margin:0 0 8px 0; color:#102030; }
.modal label{display:block;font-weight:700;margin-bottom:6px}
.modal input[type="text"], .modal textarea { width:100%; padding:8px; border-radius:8px; border:1px solid #d1d9e6; box-sizing:border-box }
.modal .actions{ display:flex; justify-content:flex-end; gap:8px; margin-top:12px }
.modal .btn-cancel{ padding:8px 12px; border-radius:8px; border:0; background:#eee; color:#333 }
.modal .btn-save{ padding:8px 12px; border-radius:8px; border:0; background:#1e3a5f; color:#fff }

/* keep previous modal-preview small tweak */
#modalPreview img{ max-width:100%; border-radius:8px; border:1px solid #e6e9ee; display:block; margin-top:8px; }

/* upload panel for custom meals page */
#uploadPanel_c{position:fixed;right:18px;bottom:18px;width:220px;background:#fff;border-radius:10px;box-shadow:0 10px 30px rgba(16,32,56,0.12);padding:10px;z-index:350;display:flex;gap:8px;align-items:center;font-family:"Segoe UI",Arial,sans-serif}
#uploadPanel_c img.preview{width:46px;height:46px;object-fit:cover;border-radius:6px;border:1px solid rgba(0,0,0,0.06)}
#uploadPanel_c .controls{flex:1;display:flex;flex-direction:column;gap:6px}
#uploadPanel_c input[type="file"]{display:none}
#uploadPanel_c button{background:#1e3a5f;color:#fff;border:0;padding:6px 8px;border-radius:6px;cursor:pointer;font-weight:700;font-size:12px}
#uploadPanel_c .label{font-size:12px;color:#102030;font-weight:700}
#uploadPanel_c .hint{font-size:11px;color:#6b7280}
#uploadPanel_c .status{font-size:11px;color:#6b7280}
</style>
</head>
<body>

<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png');"></div>
  <div class="branch-label"><?php echo $staff_branch_label; ?></div>
  <div class="nav-staff">Staff <?php echo htmlspecialchars($staff_name); ?></div>
  <div class="nav-links">
    <a href="meals_custom.php" class="meals-button">MEALS</a>
    <a href="staff_dashboard_custom.php" class="meals-button">ORDERS</a>
    <a href="feedback_custom.php" class="meals-button">FEEDBACK</a>
  </div>
  <div style="margin-top:auto;margin-bottom:18px"><a href="staff_logout.php" style="color:#fff;text-decoration:none;font-weight:700">Logout</a></div>
</div>

<div class="page-wrap">
  <h2>My Meals (<?php echo $meal_card_count;?> cards)</h2>

  <div class="meals-grid" id="mealsGrid">
    <?php foreach ($meals as $m): ?>
      <div class="meal-card" data-id="<?php echo htmlspecialchars($m['id'] ?? '0'); ?>">
        <div class="meal-image">
          <?php if (!empty($m['image']) && file_exists(__DIR__ . '/assets/meals/' . ltrim($m['image'], '/'))): ?>
            <img src="<?php echo 'assets/meals/' . htmlspecialchars($m['image']); ?>" alt="">
          <?php else: ?>
            <span style="color:#9aa4b2">Image</span>
          <?php endif; ?>
        </div>
        <div class="meal-title"><?php echo htmlspecialchars($m['name'] ?: 'Add New Meal'); ?></div>
        <div class="meal-desc"><?php echo htmlspecialchars($m['description'] ?: 'Click to add or edit'); ?></div>

        <!-- CHANGED: always show EDIT button (remove Add), keep Delete only for existing meals -->
        <div class="controls">
          <button class="btn btn-edit" data-id="<?php echo (int)($m['id'] ?? 0); ?>">Edit</button>
          <?php if (!empty($m['id'])): ?>
            <form method="post" style="display:inline" onsubmit="return confirm('Delete this meal?');">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
              <button type="submit" class="btn btn-delete">Delete</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- REPLACED: modal uses same modal/backdrop design/layout as meals.php -->
  <div class="modal-backdrop" id="modalBackdrop" aria-hidden="true">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
      <h3 id="modalTitle">Edit Meal</h3>

      <form id="mealModalForm" method="post" enctype="multipart/form-data">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" id="modalId" value="0">

        <div style="margin-bottom:10px">
          <label for="modalName">Name</label>
          <input id="modalName" name="name" type="text" required>
        </div>

        <div style="margin-bottom:10px">
          <label for="modalDesc">Description</label>
          <textarea id="modalDesc" name="description" rows="4"></textarea>
        </div>

        <div style="margin-bottom:10px">
          <label for="modalImage">Image (optional)</label>
          <input id="modalImage" name="image" type="file" accept="image/*">
          <div id="modalPreview"></div>
        </div>

        <div class="actions">
          <button type="button" id="modalCancel" class="btn-cancel">Cancel</button>
          <button type="submit" class="btn-save">Save</button>
        </div>
      </form>
    </div>
  </div>

  <!-- upload panel: compact fixed box bottom-right -->
  <div id="uploadPanel_c" aria-hidden="false">
    <img class="preview" id="uploadPreview_c" alt="">
    <div class="controls">
      <div class="label">Upload GCash QR</div>
      <div class="hint">Your QR code only</div>
      <div style="display:flex;gap:6px;align-items:center">
        <label for="uploadFile_c" style="margin:0">
          <button type="button" id="chooseBtn_c">Choose</button>
        </label>
        <button type="button" id="sendBtn_c">Upload</button>
      </div>
      <div class="status" id="uploadStatus_c"></div>
    </div>
    <input type="file" id="uploadFile_c" accept="image/*">
  </div>
</div>

<script>
/* Modal behavior and image preview — matches meals.php popup UX */
(function(){
  const backdrop = document.getElementById('modalBackdrop');
  const form = document.getElementById('mealModalForm');
  const modalId = document.getElementById('modalId');
  const modalName = document.getElementById('modalName');
  const modalDesc = document.getElementById('modalDesc');
  const modalImage = document.getElementById('modalImage');
  const modalPreview = document.getElementById('modalPreview');
  const cancelBtn = document.getElementById('modalCancel');

  function openModal(id){
    // reset
    modalImage.value = '';
    modalPreview.innerHTML = '';
    modalId.value = id || 0;
    if (id && id !== '0') {
      const card = document.querySelector('.meal-card[data-id="'+id+'"]');
      if (card) {
        modalName.value = card.querySelector('.meal-title').textContent.trim();
        modalDesc.value = card.querySelector('.meal-desc').textContent.trim();
        const img = card.querySelector('.meal-image img');
        if (img) modalPreview.innerHTML = '<img src="'+img.src+'" style="max-width:100%;border-radius:8px;border:1px solid #e6e9ee">';
      }
      document.getElementById('modalTitle').textContent = 'Edit Meal';
    } else {
      modalId.value = 0;
      modalName.value = '';
      modalDesc.value = '';
      document.getElementById('modalTitle').textContent = 'Add New Meal';
    }
    backdrop.style.display = 'flex';
    backdrop.setAttribute('aria-hidden','false');
  }

  function closeModal(){
    backdrop.style.display = 'none';
    backdrop.setAttribute('aria-hidden','true');
  }

  // open modal on Edit button or card click
  document.addEventListener('click', function(e){
    const btn = e.target.closest('.btn-edit');
    if (btn) {
      const id = btn.getAttribute('data-id') || '0';
      openModal(id !== '0' ? id : 0);
      return;
    }
    // card click also opens modal
    const card = e.target.closest('.meal-card');
    if (card) {
      const id = card.getAttribute('data-id') || '0';
      openModal(id !== '0' ? id : 0);
    }
  });

  // cancel or backdrop click
  cancelBtn.addEventListener('click', closeModal);
  backdrop.addEventListener('click', function(ev){ if (ev.target === backdrop) closeModal(); });

  // preview image
  modalImage.addEventListener('change', function(){
    const f = this.files && this.files[0];
    modalPreview.innerHTML = '';
    if (!f) return;
    const reader = new FileReader();
    reader.onload = function(ev){ modalPreview.innerHTML = '<img src="'+ev.target.result+'" style="max-width:100%;border-radius:8px;border:1px solid #e6e9ee">'; };
    reader.readAsDataURL(f);
  });

  // ESC to close
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && backdrop.style.display === 'flex') closeModal();
  });
})();

/* Upload panel behavior — for custom meals image upload */
(function(){
  var fileInput = document.getElementById('uploadFile_c');
  var chooseBtn = document.getElementById('chooseBtn_c');
  var sendBtn = document.getElementById('sendBtn_c');
  var preview = document.getElementById('uploadPreview_c');
  var status = document.getElementById('uploadStatus_c');
  var selectedFile = null;
  var staffId = '<?php echo isset($_SESSION['staff_id']) ? (int)$_SESSION['staff_id'] : 0; ?>';
  var staffName = '<?php echo isset($_SESSION['branch']) ? htmlspecialchars($_SESSION['branch']) : 'Your QR'; ?>';

  // On page load, restore QR code preview from localStorage
  function restorePreview() {
    var savedImg = localStorage.getItem('gcashQRImage_c_' + staffId);
    var savedStaff = localStorage.getItem('gcashQRStaffName_c_' + staffId);
    if (savedImg && savedStaff) {
      preview.src = savedImg;
      status.textContent = savedStaff;
    }
  }

  restorePreview();

  chooseBtn.addEventListener('click', function(){ fileInput.click(); });
  fileInput.addEventListener('change', function(){
    var f = fileInput.files && fileInput.files[0];
    if (!f) { selectedFile = null; preview.src=''; status.textContent=''; localStorage.removeItem('gcashQRImage_c_' + staffId); localStorage.removeItem('gcashQRStaffName_c_' + staffId); return; }
    selectedFile = f;
    preview.src = URL.createObjectURL(f);
    status.textContent = f.name;
  });

  sendBtn.addEventListener('click', function(){
    if (!selectedFile) { alert('Select a QR code image first'); return; }
    sendBtn.disabled = true;
    status.textContent = 'Uploading...';
    
    var fd = new FormData();
    fd.append('qr_image', selectedFile);

    fetch('upload_staff_qr.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(r => r.json())
      .then(json => {
        sendBtn.disabled = false;
        if (json && json.success) {
          status.textContent = 'Uploaded ✓ - ' + (json.staff_name || 'Your QR');
          if (json.filename) {
            localStorage.setItem('gcashQRImage_c_' + staffId, 'uploads/' + json.filename);
            localStorage.setItem('gcashQRStaffName_c_' + staffId, json.staff_name || 'Your QR');
          }
          selectedFile = null;
          fileInput.value = '';
        } else {
          status.textContent = 'Upload failed';
          alert((json && json.error) ? json.error : 'Upload failed');
          preview.src = '';
          localStorage.removeItem('gcashQRImage_c_' + staffId);
          localStorage.removeItem('gcashQRStaffName_c_' + staffId);
        }
      })
      .catch(() => { 
        status.textContent = 'Network error'; 
        alert('Network error uploading QR code.'); 
        preview.src = ''; 
        localStorage.removeItem('gcashQRImage_c_' + staffId);
        localStorage.removeItem('gcashQRStaffName_c_' + staffId);
      })
      .finally(() => { sendBtn.disabled = false; });
  });
})();
</script>

</body>
</html>
