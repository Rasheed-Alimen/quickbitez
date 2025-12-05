<?php
session_start();
require_once __DIR__ . '/db.php';
// show logged-in staff name
$staff_name = $_SESSION['staff_name'] ?? 'Staff';

if (empty($_SESSION['staff_id'])) {
    header('Location: index.php');
    exit;
}

$uploadDir = __DIR__ . '/assets/meals';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);


// helper: handle upload, return basename or null
function handleUploadFile($field, $dir) {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
    $f = $_FILES[$field];
    $safe = preg_replace('/[^a-z0-9._-]/i','_',basename($f['name']));
    $target = $dir . '/' . time() . '_' . $safe;
    if (move_uploaded_file($f['tmp_name'], $target)) {
        return basename($target);
    }
    return null;
}

// helper: safe delete image file
function removeImageFile($filename) {
    if (!$filename) return;
    $p = __DIR__ . '/assets/meals/' . $filename;
    if (is_file($p)) @unlink($p);
}

// handle POST actions (supports ajax=1 for JSON responses)
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = isset($_POST['ajax']) && $_POST['ajax'] == '1';
    $action = $_POST['action'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    // server-side: compute current first-6 editable IDs (ORDER BY name ASC)
    $editable_ids = [];
    $tmp = $mysqli->query("SELECT id FROM meals ORDER BY name ASC LIMIT 6");
    if ($tmp) {
        while ($r = $tmp->fetch_assoc()) $editable_ids[] = (int)$r['id'];
    }

    // Block update/delete if id not among first six
    if (($action === 'update' || $action === 'delete') && $id > 0 && !in_array($id, $editable_ids, true)) {
        $err = 'You may only edit the six meals on page 1.';
        if ($isAjax) { echo json_encode(['success'=>false,'error'=>$err]); exit; }
        header('Location: meals.php?err=' . urlencode($err));
        exit;
    }

    if ($action === 'create') {
        if ($name === '' || $description === '') $err = 'Name and description required.';
        else {
            $imgName = handleUploadFile('image', $uploadDir);
            $stmt = $mysqli->prepare("INSERT INTO meals (name, description, image) VALUES (?, ?, ?)");
            $stmt->bind_param('sss', $name, $description, $imgName);
            if (!$stmt->execute()) $err = 'Could not create meal: ' . $stmt->error;
            else {
                $newId = $stmt->insert_id;
                $stmt->close();
                if ($isAjax) {
                    echo json_encode(['success'=>true,'id'=>$newId,'name'=>$name,'description'=>$description,'image'=>$imgName ? 'assets/meals/'.$imgName : null]);
                    exit;
                }
            }
            $stmt->close();
        }
    } elseif ($action === 'update' && $id > 0) {
        if ($name === '' || $description === '') $err = 'Name and description required.';
        else {
            // get current image
            $curImg = null;
            $r = $mysqli->query("SELECT image FROM meals WHERE id = ".(int)$id." LIMIT 1");
            if ($r && $row = $r->fetch_assoc()) $curImg = $row['image'];

            $imgName = handleUploadFile('image', $uploadDir);
            if ($imgName) {
                $stmt = $mysqli->prepare("UPDATE meals SET name=?, description=?, image=? WHERE id=?");
                $stmt->bind_param('sssi', $name, $description, $imgName, $id);
            } else {
                $stmt = $mysqli->prepare("UPDATE meals SET name=?, description=? WHERE id=?");
                $stmt->bind_param('ssi', $name, $description, $id);
            }
            if (!$stmt->execute()) {
                $err = 'Could not update meal: ' . $stmt->error;
            } else {
                // if new image uploaded, remove old file
                if ($imgName && $curImg && $curImg !== $imgName) removeImageFile($curImg);
                $stmt->close();
                if ($isAjax) {
                    echo json_encode(['success'=>true,'id'=>$id,'name'=>$name,'description'=>$description,'image'=>$imgName ? 'assets/meals/'.$imgName : ($curImg ? 'assets/meals/'.$curImg : null)]);
                    exit;
                }
            }
            $stmt->close();
        }
    } elseif ($action === 'delete' && $id > 0) {
        // fetch image to remove file
        $r = $mysqli->query("SELECT image FROM meals WHERE id = ".(int)$id." LIMIT 1");
        $imgToRemove = null;
        if ($r && $row = $r->fetch_assoc()) $imgToRemove = $row['image'];

        $stmt = $mysqli->prepare("DELETE FROM meals WHERE id=?");
        $stmt->bind_param('i', $id);
        if (!$stmt->execute()) $err = 'Could not delete meal.';
        else {
            if ($imgToRemove) removeImageFile($imgToRemove);
            $stmt->close();
            if ($isAjax) {
                echo json_encode(['success'=>true,'id'=>$id]);
                exit;
            }
        }
        $stmt->close();
    }

    if ($isAjax) {
        if ($err) echo json_encode(['success'=>false,'error'=>$err]);
        else echo json_encode(['success'=>true]);
        exit;
    }

    // non-AJAX fallback: refresh page (existing behavior)
    header('Location: meals.php');
    exit;
}

// fetch meals (limit to six if you prefer; here we show all but UI will present six)
$meals = [];
$res = $mysqli->query("SELECT id, name, description, image FROM meals ORDER BY name ASC");
if ($res) while ($r = $res->fetch_assoc()) $meals[] = $r;

// If DB empty, seed with six defaults (no images) so admin can edit them
if (count($meals) === 0) {
    $defaults = [
        ['name'=>'Afritada','description'=>'Afritada - hearty tomato-based stew'],
        ['name'=>'Menudo','description'=>'Menudo - traditional pork stew with veggies'],
        ['name'=>'Adobo','description'=>'Adobo - savory marinated pork/chicken'],
        ['name'=>'Tortang Talong','description'=>'Tortang Talong - grilled eggplant omelette'],
        ['name'=>'Chicken','description'=>'Chicken - classic fried or roasted chicken'],
        ['name'=>'Shawarma Rice','description'=>'Shawarma Rice - rice topped with shawarma-style chicken']
    ];
    foreach ($defaults as $d) {
        $stmt = $mysqli->prepare("INSERT INTO meals (name, description) VALUES (?, ?)");
        $stmt->bind_param('ss', $d['name'], $d['description']);
        $stmt->execute();
        $stmt->close();
    }
    // reload
    $meals = [];
    $res = $mysqli->query("SELECT id, name, description, image FROM meals ORDER BY name ASC");
    if ($res) while ($r = $res->fetch_assoc()) $meals[] = $r;
}

// AFTER ensuring $meals exists, compute editable ids for rendering
$editable_ids = [];
$tmp = $mysqli->query("SELECT id FROM meals ORDER BY name ASC LIMIT 6");
if ($tmp) { while ($r = $tmp->fetch_assoc()) $editable_ids[] = (int)$r['id']; }

// --- NEW: remove any meals that are NOT in the first-six editable IDs ---
if (!empty($editable_ids)) {
    $keepCsv = implode(',', array_map('intval', $editable_ids));
    // fetch rows to delete (so we can remove their image files)
    $toDelete = $mysqli->query("SELECT id, image FROM meals WHERE id NOT IN ($keepCsv)");
    if ($toDelete) {
        while ($row = $toDelete->fetch_assoc()) {
            if (!empty($row['image'])) {
                $p = __DIR__ . '/assets/meals/' . $row['image'];
                if (is_file($p)) @unlink($p);
            }
        }
        // delete the rows
        $mysqli->query("DELETE FROM meals WHERE id NOT IN ($keepCsv)");
    }
    // requery meals to only include the kept six
    $meals = [];
    $res = $mysqli->query("SELECT id, name, description, image FROM meals WHERE id IN ($keepCsv) ORDER BY name ASC");
    if ($res) while ($r = $res->fetch_assoc()) $meals[] = $r;
} else {
    // if no editable ids (unlikely), keep current $meals as-is
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>QUICKBITE ADMIN</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<link rel="stylesheet" href="assets/style.css">
<style>
/* sidebar copied from reservation.php */
body{font-family:Arial,Helvetica,sans-serif;margin:0;padding:0;background:
  radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
  radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%)}
.navbar{position:fixed;top:0;left:0;width:240px;height:100vh;background:linear-gradient(180deg,#f97316 0%, #fb8b24 100%);color:#fff;display:flex;flex-direction:column;align-items:center;padding:18px 10px;box-shadow:4px 0 20px rgba(0,0,0,0.20)}
.nav-logo{width:140px;height:140px;border-radius:50%;background-size:cover;margin-bottom:18px;transition: transform .18s ease, box-shadow .18s ease;}
.nav-logo:hover{ transform: scale(1.03); box-shadow: 0 12px 30px rgba(0,0,0,0.12);}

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

/* nav links + hover/glow */
.nav-links{display:flex;flex-direction:column;gap:10px;width:100%;margin-bottom:18px}
.nav-links a{display:block;padding:10px 12px;border-radius:8px;color:#fff;text-decoration:none;text-align:center;font-weight:600;transition: transform .16s ease, box-shadow .18s ease, background .18s}
.nav-links a:hover{
  transform: scale(1.06);
  box-shadow: 0 12px 30px rgba(249,115,22,0.18), 0 4px 12px rgba(0,0,0,0.12);
  background: rgba(255,255,255,0.06);
  color:#fff;
}
.nav-links a.active{ background:#fff;color:#f97316; transform:none; box-shadow:none }

.nav-bottom{margin-top:auto;margin-bottom:18px}
.nav-bottom a{color:#fff;text-decoration:none;font-weight:600}

/* page wrapper */
.page-wrap{margin-left:240px;padding:24px;box-sizing:border-box}

/* grid layout matching reservation design */
.meals-grid {
  display:grid;
  grid-template-columns:repeat(3, 320px);
  gap:24px 36px;
  justify-content:center;
  align-items:start;
  margin-top:10px;
}

/* card */
.card {
  background:#fff;padding:14px;border-radius:12px;border:1px solid #e6e9ee;box-shadow:0 10px 26px rgba(16,32,56,0.06);
  display:flex;flex-direction:column;align-items:center;min-height:260px;position:relative;
}
.meal-image{width:100%;height:180px;border-radius:10px;background:#f3f6fa;border:1px dashed rgba(150,160,180,0.08);display:flex;align-items:center;justify-content:center;overflow:hidden;margin-bottom:12px}
.meal-image img{width:100%;height:100%;object-fit:cover;display:block}
.meal-title{font-size:18px;font-weight:800;color:#102030;margin-bottom:6px}
.meal-desc{font-size:13px;color:#6b7786;text-align:center;padding:0 6px}

/* overlay edit button */
.card-actions{position:absolute;top:10px;right:12px;display:flex;gap:8px}
.btn {padding:8px 12px;border-radius:8px;background:#1e3a5f;color:#fff;border:none;cursor:pointer;font-weight:700}
.btn-edit{background:#0b69ff}
.btn-delete{background:#b00020}

/* modal */
.modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,0.45);display:none;align-items:center;justify-content:center;z-index:2000}
.modal{background:#fff;border-radius:12px;padding:20px;width:420px;max-width:92%}
.form-row{display:flex;flex-direction:column;gap:8px;margin-bottom:8px}
.form-row input[type=text], .form-row textarea{width:100%;padding:8px;border:1px solid #ccc;border-radius:6px}
.preview{width:100%;height:160px;border-radius:8px;object-fit:cover;border:1px solid #ddd}

/* upload panel: unobtrusive, doesn't change meal-card layout */
#uploadPanel {
  position: fixed;
  right: 18px;
  bottom: 18px;
  width: 220px;
  background: #ffffff;
  border-radius: 10px;
  box-shadow: 0 10px 30px rgba(16,32,56,0.12);
  padding: 10px;
  z-index: 350; /* above most UI but not intrusive */
  display: flex;
  gap: 8px;
  align-items: center;
  pointer-events: auto;
  font-family: "Segoe UI", Arial, sans-serif;
}
#uploadPanel img.preview { width:46px; height:46px; object-fit:cover; border-radius:6px; border:1px solid rgba(0,0,0,0.06); }
#uploadPanel .controls { flex:1; display:flex; flex-direction:column; gap:6px; }
#uploadPanel .controls .label { font-size:12px; color:#102030; font-weight:700; }
#uploadPanel .controls .hint { font-size:11px; color:#6b7280; }
#uploadPanel input[type="file"] { display:none; }
#uploadPanel button { background:#1e3a5f; color:#fff; border:0; padding:6px 8px; border-radius:6px; cursor:pointer; font-weight:700; font-size:12px; }
#uploadPanel .status { font-size:11px; color:#6b7280; }
</style>
</head>
<body>

<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png');"></div>

  <!-- staff name under the logo -->
   <div class="nav-staff">Staff <?php echo htmlspecialchars($staff_name); ?></div>


  <div class="nav-links">
    <a href="staff_dashboard.php">Orders</a>
    <a href="meals.php" class="active">Meals</a>
    <a href="feedback_robert.php">Feedback</a>
  </div>
  <div class="nav-bottom">
    <a href="staff_logout.php">Logout</a>
  </div>
</div>

<div class="page-wrap">
  <h2>ANNEX - Meals Management</h2>

  <div class="meals-grid" id="mealsGrid" role="list">
    <?php foreach ($meals as $m): ?>
      <div class="card" data-id="<?php echo (int)$m['id']; ?>" role="listitem">
        <div class="card-actions">
          <?php if (in_array((int)$m['id'], $editable_ids, true)): ?>
            <button class="btn btn-edit" data-action="edit">Edit</button>
          <?php else: ?>
            <button class="btn" disabled title="Only the six page‑1 meals are editable">Locked</button>
          <?php endif; ?>
        </div>

        <div class="meal-image">
          <?php if (!empty($m['image']) && is_file(__DIR__.'/assets/meals/'.$m['image'])): ?>
            <img src="assets/meals/<?php echo htmlspecialchars($m['image']); ?>" alt="<?php echo htmlspecialchars($m['name']); ?>">
          <?php else: ?>
            Image
          <?php endif; ?>
        </div>

        <div class="meal-title"><?php echo htmlspecialchars($m['name']); ?></div>
        <div class="meal-desc"><?php echo htmlspecialchars($m['description']); ?></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- Edit/Create Modal -->
<div class="modal-backdrop" id="modalBackdrop">
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <h3 id="modalTitle">Edit Meal</h3>
    <div id="modalError" style="color:#b00020;display:none;margin-bottom:8px"></div>

    <form id="mealForm" enctype="multipart/form-data">
      <input type="hidden" name="ajax" value="1">
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="0">
      <div class="form-row">
        <label>Name</label>
        <input type="text" name="name" required>
      </div>
      <div class="form-row">
        <label>Description</label>
        <textarea name="description" rows="3" required></textarea>
      </div>
      <div class="form-row">
        <label>Image (optional)</label>
        <input type="file" name="image" accept="image/*">
        <img id="imgPreview" class="preview" style="display:none" alt="Preview">
      </div>
      <div style="text-align:right;margin-top:8px">
        <button type="button" id="cancelBtn" class="btn" style="background:#eee;color:#333;margin-right:8px">Cancel</button>
        <button type="submit" id="saveBtn" class="btn">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- upload panel: compact fixed box bottom-right -->
<div id="uploadPanel" aria-hidden="false">
  <img class="preview" id="uploadPreview" alt="">
  <div class="controls">
    <div class="label">Upload GCash QR</div>
    <div class="hint">Add a QR code for payment</div>
    <div style="display:flex;gap:6px;align-items:center">
      <label for="uploadFile" style="margin:0">
        <button type="button" id="chooseBtn">Choose</button>
      </label>
      <button type="button" id="sendBtn">Upload</button>
    </div>
    <div class="status" id="uploadStatus"></div>
  </div>
  <input type="file" id="uploadFile" accept="image/*">
</div>

<script>
// client-side: open modal, populate fields, submit via fetch, update DOM
(function(){
  const modal = document.getElementById('modalBackdrop');
  const mealForm = document.getElementById('mealForm');
  const modalTitle = document.getElementById('modalTitle');
  const modalError = document.getElementById('modalError');
  const imgPreview = document.getElementById('imgPreview');
  const cancelBtn = document.getElementById('cancelBtn');
  const saveBtn = document.getElementById('saveBtn');
  const mealsGrid = document.getElementById('mealsGrid');

  function openModal(mode, data) {
    modal.style.display = 'flex';
    modalError.style.display = 'none';
    mealForm.action.value = 'update'; // only edit allowed in UI
    mealForm.id.value = data && data.id ? data.id : 0;
    mealForm.name.value = data && data.name ? data.name : '';
    mealForm.description.value = data && data.description ? data.description : '';
    if (data && data.image) {
      imgPreview.src = data.image;
      imgPreview.style.display = 'block';
    } else {
      imgPreview.style.display = 'none';
      imgPreview.src = '';
    }
    modalTitle.textContent = 'Edit Meal';
  }

  function closeModal() {
    modal.style.display = 'none';
    mealForm.reset();
    imgPreview.style.display = 'none';
    modalError.style.display = 'none';
  }

  // click handlers for edit (delete removed)
  mealsGrid.addEventListener('click', function(e){
    const btn = e.target.closest('button[data-action]');
    if (!btn) return;
    const card = btn.closest('.card');
    const id = card.getAttribute('data-id');
    const action = btn.getAttribute('data-action');

    if (action === 'edit') {
      const name = card.querySelector('.meal-title').textContent.trim();
      const desc = card.querySelector('.meal-desc').textContent.trim();
      const imgEl = card.querySelector('.meal-image img');
      const img = imgEl ? imgEl.getAttribute('src') : null;
      openModal('update', { id: id, name: name, description: desc, image: img });
    }
  });

  // image preview
  mealForm.image.addEventListener('change', function(e){
    const f = this.files[0];
    if (!f) { imgPreview.style.display='none'; return; }
    const url = URL.createObjectURL(f);
    imgPreview.src = url;
    imgPreview.style.display = 'block';
  });

  cancelBtn.addEventListener('click', function(){ closeModal(); });

  mealForm.addEventListener('submit', function(e){
    e.preventDefault();
    modalError.style.display = 'none';
    saveBtn.disabled = true;
    saveBtn.textContent = 'Saving...';
    const fd = new FormData(mealForm);
    fd.set('ajax', '1');

    fetch('meals.php', { method: 'POST', body: fd })
      .then(r => r.json())
      .then(json => {
        saveBtn.disabled = false;
        saveBtn.textContent = 'Save';
        if (!json || !json.success) {
          modalError.textContent = json && json.error ? json.error : 'Save failed';
          modalError.style.display = 'block';
          return;
        }
        // update or create card in DOM
        const id = json.id || fd.get('id');
        const name = json.name || fd.get('name');
        const description = json.description || fd.get('description');
        const image = json.image || null;

        // find existing card
        let card = mealsGrid.querySelector('.card[data-id="'+id+'"]');
        if (card) {
          // update
          const imgWrap = card.querySelector('.meal-image');
          if (image) {
            // replace image element
            imgWrap.innerHTML = '<img src="'+image+'">';
          }
          card.querySelector('.meal-title').textContent = name;
          card.querySelector('.meal-desc').textContent = description;
        } else {
          // create new card element (prepend)
          const div = document.createElement('div');
          div.className = 'card';
          div.setAttribute('data-id', id);
          div.innerHTML = '<div class="card-actions">' +
            '<button class="btn btn-edit" data-action="edit">Edit</button>' +
            '</div>' +
            '<div class="meal-image">'+(image?'<img src="'+image+'':'Image')+'</div>' +
            '<div class="meal-title">'+escapeHtml(name)+'</div>' +
            '<div class="meal-desc">'+escapeHtml(description)+'</div>';
          mealsGrid.appendChild(div);
        }
        closeModal();
      })
      .catch(err => {
        saveBtn.disabled = false;
        saveBtn.textContent = 'Save';
        modalError.textContent = 'Network error';
        modalError.style.display = 'block';
      });
  });

  // helper
  function escapeHtml(s){ return (s+'').replace(/[&<>"']/g, function(m){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]; }); }
})();

// upload panel script - for GCash QR codes
(function(){
  var fileInput = document.getElementById('uploadFile');
  var chooseBtn = document.getElementById('chooseBtn');
  var sendBtn = document.getElementById('sendBtn');
  var preview = document.getElementById('uploadPreview');
  var status = document.getElementById('uploadStatus');
  var selectedFile = null;
  var branchName = '<?php echo isset($_SESSION['branch']) ? htmlspecialchars($_SESSION['branch']) : 'ANNEX'; ?>';

  // On page load, restore QR code preview from localStorage
  function restorePreview() {
    var savedImg = localStorage.getItem('gcashQRImage');
    var savedBranch = localStorage.getItem('gcashQRBranch');
    if (savedImg && savedBranch) {
      preview.src = savedImg;
      status.textContent = savedBranch;
    }
  }

  restorePreview();

  chooseBtn.addEventListener('click', function(){ fileInput.click(); });
  fileInput.addEventListener('change', function(){
    var f = fileInput.files && fileInput.files[0];
    if (!f) { selectedFile = null; preview.src=''; status.textContent=''; localStorage.removeItem('gcashQRImage'); localStorage.removeItem('gcashQRBranch'); return; }
    selectedFile = f;
    var url = URL.createObjectURL(f);
    preview.src = url;
    status.textContent = f.name;
  });

  sendBtn.addEventListener('click', function(){
    if (!selectedFile) { alert('Select a QR code image first'); return; }
    sendBtn.disabled = true;
    status.textContent = 'Uploading...';
    
    var fd = new FormData();
    fd.append('meal_image', selectedFile);
    fd.append('meal_name', branchName);

    fetch('upload_meal_image.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r){ return r.text(); })
      .then(function(txt){
        try {
          var json = JSON.parse(txt || '{}');
          if (json && json.success) {
            status.textContent = 'Uploaded ✓';
            if (json.filename) {
              localStorage.setItem('gcashQRImage', 'uploads/' + json.filename);
              localStorage.setItem('gcashQRBranch', branchName);
            }
            selectedFile = null;
            fileInput.value = '';
          } else {
            status.textContent = 'Upload failed';
            alert((json && json.error) ? json.error : 'Upload failed');
            preview.src = '';
            localStorage.removeItem('gcashQRImage');
            localStorage.removeItem('gcashQRBranch');
          }
        } catch(e) {
          status.textContent = 'Upload error';
          alert('Upload failed (server error).');
          preview.src = '';
          localStorage.removeItem('gcashQRImage');
          localStorage.removeItem('gcashQRBranch');
        }
      })
      .catch(function(){ status.textContent = 'Network error'; alert('Network error uploading QR code.'); preview.src = ''; localStorage.removeItem('gcashQRImage'); localStorage.removeItem('gcashQRBranch'); })
      .finally(function(){ sendBtn.disabled = false; });
  });
})();
</script>

</body>
</html>
