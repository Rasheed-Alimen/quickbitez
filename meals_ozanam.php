<?php
session_start();
require_once __DIR__ . '/db.php';

// allow only logged-in Sofia
if (empty($_SESSION['staff_id']) || strtolower(trim($_SESSION['staff_name'] ?? '')) !== 'sofia') {
    header('Location: index.php');
    exit;
}

$uploadDir = __DIR__ . '/assets/meals';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

// ensure ozanam_meals table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `ozanam_meals` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL UNIQUE,
    `description` TEXT NOT NULL,
    `image` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// helpers (simple versions)
function handleUploadFileOz($field, $dir) {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
    $f = $_FILES[$field];
    $safe = preg_replace('/[^a-z0-9._-]/i','_',basename($f['name']));
    $target = $dir . '/' . time() . '_' . $safe;
    if (move_uploaded_file($f['tmp_name'], $target)) return basename($target);
    return null;
}
function removeImageFileOz($filename) {
    if (!$filename) return;
    $p = __DIR__ . '/assets/meals/' . $filename;
    if (is_file($p)) @unlink($p);
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = isset($_POST['ajax']) && $_POST['ajax'] == '1';
    $action = $_POST['action'] ?? '';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');

    // limit total entries to 4
    $countRes = $mysqli->query("SELECT COUNT(*) AS c FROM ozanam_meals");
    $countRow = $countRes ? $countRes->fetch_assoc() : null;
    $totalOz = (int)($countRow['c'] ?? 0);

    if ($action === 'create') {
        if ($totalOz >= 4) $err = 'Maximum of 4 OZANAM meals allowed.';
        elseif ($name === '' || $description === '') $err = 'Name and description required.';
        else {
            $img = handleUploadFileOz('image',$uploadDir);
            $stmt = $mysqli->prepare("INSERT INTO ozanam_meals (name, description, image) VALUES (?,?,?)");
            $stmt->bind_param('sss',$name,$description,$img);
            if (!$stmt->execute()) $err = 'Insert failed: '.$stmt->error;
            else {
                $idNew = $stmt->insert_id;
                $stmt->close();
                if ($isAjax) { echo json_encode(['success'=>true,'id'=>$idNew,'name'=>$name,'description'=>$description,'image'=>$img? 'assets/meals/'.$img:null]); exit; }
            }
            $stmt->close();
        }
    } elseif ($action === 'update' && $id>0) {
        if ($name === '' || $description === '') $err = 'Name and description required.';
        else {
            $curImg = null;
            $r = $mysqli->query("SELECT image FROM ozanam_meals WHERE id=".(int)$id." LIMIT 1");
            if ($r && $rr = $r->fetch_assoc()) $curImg = $rr['image'];
            $img = handleUploadFileOz('image',$uploadDir);
            if ($img) {
                $stmt = $mysqli->prepare("UPDATE ozanam_meals SET name=?, description=?, image=? WHERE id=?");
                $stmt->bind_param('sssi',$name,$description,$img,$id);
            } else {
                $stmt = $mysqli->prepare("UPDATE ozanam_meals SET name=?, description=? WHERE id=?");
                $stmt->bind_param('ssi',$name,$description,$id);
            }
            if (!$stmt->execute()) $err = 'Update failed: '.$stmt->error;
            else {
                if ($img && $curImg && $curImg !== $img) removeImageFileOz($curImg);
                if ($isAjax) { echo json_encode(['success'=>true,'id'=>$id,'name'=>$name,'description'=>$description,'image'=>$img? 'assets/meals/'.$img:($curImg? 'assets/meals/'.$curImg:null)]); exit; }
            }
            $stmt->close();
        }
    } elseif ($action === 'delete' && $id>0) {
        $r = $mysqli->query("SELECT image FROM ozanam_meals WHERE id=".(int)$id." LIMIT 1");
        $img = ($r && $row = $r->fetch_assoc()) ? $row['image'] : null;
        $stmt = $mysqli->prepare("DELETE FROM ozanam_meals WHERE id=?");
        $stmt->bind_param('i',$id);
        if (!$stmt->execute()) $err = 'Delete failed';
        else { if ($img) removeImageFileOz($img); if ($isAjax) { echo json_encode(['success'=>true,'id'=>$id]); exit; } }
        $stmt->close();
    }

    if ($isAjax) { if ($err) echo json_encode(['success'=>false,'error'=>$err]); else echo json_encode(['success'=>true]); exit; }
    header('Location: meals_ozanam.php');
    exit;
}

// fetch ozanam meals (limit 4)
$ozanam = [];
$r = $mysqli->query("SELECT id,name,description,image FROM ozanam_meals ORDER BY name ASC LIMIT 4");
if ($r) while ($row = $r->fetch_assoc()) $ozanam[] = $row;

// --- ensure exactly 4 slots (pad with placeholders) ---
$oz_slots = $ozanam;
while (count($oz_slots) < 4) {
    $oz_slots[] = ['id' => 0, 'name' => 'Coming soon', 'description' => 'More items coming soon.', 'image' => ''];
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>OZANAM Meals — Manage (Sofia)</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<style>
/* replaced navbar & nav-link styles with the exact rules from staff_dashboard_sofia.php */

/* LEFT SIDEBAR NAV (copied from reservation.php / staff_dashboard_sofia.php) */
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

/* also include the Orders/Meals button design (keeps hover/effects consistent across pages) */
.nav-links .meals-button,
.nav-links .orders-button{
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
  box-shadow:0 6px 18px rgba(0,0,0,0.06);
  will-change: transform, box-shadow;
}
.nav-links .meals-button:hover,
.nav-links .orders-button:hover{
  transform:scale(1.06);
  box-shadow:0 18px 40px rgba(249,115,22,0.18), 0 4px 12px rgba(0,0,0,0.12);
  background:linear-gradient(90deg, rgba(255,255,255,0.18), rgba(255,255,255,0.06));
  outline:none;
}

/* very small inline styles to match existing admin look */
body{font-family:Arial,Helvetica,sans-serif;margin:0;padding:0;background:
  radial-gradient(900px circle at 8% 10%, #ffe7f2 0%, transparent 42%),
  radial-gradient(800px circle at 92% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(135deg,#f7f9fc 0%, #eef3f9 70%)}
.page-wrap{margin-left:240px;padding:24px}

/* center meal cards and constrain layout so the four cards sit visually centered */
.meals-grid{
  display:grid;
  grid-template-columns:repeat(2,320px);
  gap:100px;
  justify-content:center;      /* center the grid within the page-wrap */
  align-items:start;
  margin:16px auto 0;          /* center block and give small top gap */
  max-width: 720px;            /* keep a sensible maximum so the grid stays centered */
  box-sizing: border-box;
}

/* minimal meal-card CSS copied/adapted from reservation.php */
.meal-card{
  position:relative;
  width:320px;
  border-radius:12px;
  background:#fff;
  border:1px solid #e6e9ee;
  box-shadow:0 10px 26px rgba(16,32,56,0.06);
  padding:14px;
  display:flex;
  flex-direction:column;
  align-items:center;
}
.meal-image{
  width:100%;
  height:160px;
  border-radius:10px;
  background:#f3f6fa;
  border:1px dashed rgba(150,160,180,0.08);
  display:flex;
  align-items:center;
  justify-content:center;
  overflow:hidden;
  margin-bottom:12px;
  position:relative;
}
.meal-image img{ width:100%; height:100%; object-fit:cover; display:block; pointer-events: none; }
.meal-title{font-size:18px;font-weight:800;color:#102030;margin-bottom:6px}
.meal-desc{font-size:13px;color:#6b7786;text-align:center;padding:0 6px}

/* small edit badge */
.edit-badge{
  position:absolute;
  top:8px;
  right:8px;
  background:#0b69ff;
  color:#fff;
  padding:6px 8px;
  border-radius:8px;
  font-weight:700;
  font-size:12px;
  border:0;
  cursor:pointer;
  z-index: 20;           /* ensure it sits above the image */
  pointer-events: auto;  /* ensure it accepts clicks */
}

/* placeholder: dimmed but still interactive (allow Edit button clicks) */
.meal-card.placeholder{ opacity:0.75; /* removed pointer-events:none so buttons remain clickable */ }

/* responsive */
@media (max-width:1000px){ .meals-grid{ grid-template-columns:repeat(2,1fr); } }
@media (max-width:640px){ .meals-grid{ grid-template-columns:repeat(1,1fr); } }

/* Enhanced edit modal styling (updated to match provided look) */
#ozEditBackdrop{
  display:none;
  position:fixed;
  inset:0;
  background: rgba(6,12,24,0.48);
  align-items:center;
  justify-content:center;
  z-index: 320;
  padding:20px;
  box-sizing:border-box;
}

/* Adjust modal sizing (slimmer) */
.modal{
  width:420px;           /* was 520px — reduce to make modal slimmer on desktop */
  max-width:88%;         /* keep responsive */
  background:#fff;
  border-radius:12px;
  padding:14px;          /* slightly reduced padding */
  box-shadow:0 22px 60px rgba(2,10,30,0.28);
  transform: translateY(-6px);
  transition: transform .18s cubic-bezier(.2,.9,.3,1), opacity .18s ease;
  opacity:1;
  box-sizing:border-box;
  font-family: "Segoe UI", Arial, sans-serif;
}

/* slightly reduce preview height so modal feels slimmer */
.modal .image-preview{
  width:100%;
  height:140px;        /* was 160px */
  border-radius:10px;
  overflow:hidden;
  background:#f3f6fa;
  display:flex;
  align-items:center;
  justify-content:center;
  margin:10px 0;
  border:1px solid #eef2f6;
}

/* tighten action buttons inside modal */
.modal .actions .btn{
  width:100%;
  padding:10px 12px;   /* was 12px 14px */
  border-radius:10px;
  border:0;
  cursor:pointer;
  font-weight:800;
  font-size:14px;      /* was 15px */
}

/* header */
.modal .modal-header{
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:12px;
  margin-bottom:12px;
}
.modal .modal-header h3{
  margin:0;
  font-size:20px;
  color:#102030;
  font-weight:800;
}
.modal .modal-sub{
  font-size:13px;
  color:#6b7786;
  margin-bottom:6px;
}

/* preview */
.modal .image-preview{
  width:100%;
  height:160px;
  border-radius:10px;
  overflow:hidden;
  background:#f3f6fa;
  display:flex;
  align-items:center;
  justify-content:center;
  margin:10px 0;
  border:1px solid #eef2f6;
}
.modal .image-preview img{
  width:100%;
  height:100%;
  object-fit:cover;
  display:block;
}

/* form controls */
.modal form label{ display:block; font-weight:600; margin-bottom:6px; color:#102030; }
.modal form input[type="text"],
.modal form textarea{
  width:100%;
  box-sizing:border-box;
  font-size:15px;
  padding:10px 12px;
  border-radius:10px;
  border:1px solid #e6e9ee;
  background:#fff;
  color:#102030;
}
.modal form textarea{ min-height:96px; resize:vertical; }

/* file input smaller */
.modal form input[type="file"]{ margin-top:6px; }

/* stacked full-width buttons (Cancel above Save) */
.modal .actions {
  display:flex;
  flex-direction:column;
  gap:10px;
  margin-top:12px;
}
.modal .actions .btn{
  width:100%;
  padding:10px 12px;
  border-radius:10px;
  border:0;
  cursor:pointer;
  font-weight:800;
  font-size:15px;
}
.modal .actions .btn-cancel{ background:#f3f4f6;color:#102030; border:1px solid #e6e9ee; }
.modal .actions .btn-save{ background:#153e67;color:#fff; box-shadow:0 10px 30px rgba(21,62,103,0.12); }

/* error message */
.error-msg{ color:#b30021; font-size:13px; margin-top:8px; display:block; }

/* ensure edit-badge remains above modal content if images overlap */
.edit-badge{ z-index:22; }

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
  z-index: 350;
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

/* Orders/Meals button design (copied from staff_dashboard_sofia.php) */
.nav-links .meals-button,
.nav-links .orders-button{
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
  box-shadow:0 6px 18px rgba(0,0,0,0.06);
  will-change: transform, box-shadow;
}
.nav-links .meals-button:hover,
.nav-links .orders-button:hover{
  transform:scale(1.06);
  box-shadow:0 18px 40px rgba(249,115,22,0.18), 0 4px 12px rgba(0,0,0,0.12);
  background:linear-gradient(90deg, rgba(255,255,255,0.18), rgba(255,255,255,0.06));
  outline:none;
}
/* preserve existing active appearance */
.nav-links a.active{ background:#fff;color:#f97316; transform: none; box-shadow: none; }
</style>
</head>
<body>
<div class="navbar">
  <div class="nav-logo" style="background-image:url('assets/logo.png')"></div>
  <div class="nav-staff">Staff <?php echo htmlspecialchars($_SESSION['staff_name']); ?></div>

  <!-- navbar buttons with copied design (visual only) -->
  <div class="nav-links">
    <a href="staff_dashboard_sofia.php" class="orders-button">Orders</a>
    <a href="meals_ozanam.php" class="meals-button active">Meals</a>
    <a href="feedback_sofia.php" class="orders-button">FEEDBACK</a>
  </div>

  <div style="margin-top:auto;margin-bottom:18px"><a href="staff_logout.php" style="color:#fff;text-decoration:none;font-weight:600">Logout</a></div>
</div>

<div class="page-wrap">
  <h2>OZANAM — Meals Management</h2>

  <!-- create form removed — use Edit on cards to create or update slots -->

  <!-- NEW: render exactly 4 meal-cards (only real id>0 entries editable) -->
  <div class="meals-grid">
    <?php foreach ($oz_slots as $m): ?>
      <div class="meal-card <?php echo ((int)$m['id'] === 0) ? 'placeholder' : ''; ?>"
           data-id="<?php echo (int)$m['id']; ?>"
           data-name="<?php echo htmlspecialchars($m['name']); ?>"
           data-desc="<?php echo htmlspecialchars($m['description']); ?>"
           data-img="<?php echo htmlspecialchars($m['image']); ?>">
        <div class="meal-image">
          <?php if (!empty($m['image']) && is_file(__DIR__.'/assets/meals/'.$m['image'])): ?>
            <img src="assets/meals/<?php echo htmlspecialchars($m['image']); ?>" alt="<?php echo htmlspecialchars($m['name']); ?>">
          <?php else: ?>
            Image
          <?php endif; ?>

          <!-- show Edit for all slots; placeholder edits will create a new ozanam_meals entry -->
          <button type="button" class="edit-badge" data-id="<?php echo (int)$m['id']; ?>">Edit</button>
        </div>

        <div class="meal-title"><?php echo htmlspecialchars($m['name']); ?></div>
        <div class="meal-desc"><?php echo htmlspecialchars($m['description']); ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- confirmation table or other UI may follow (unchanged) -->

</div>

<!-- EDIT MODAL: updated markup with preview and stacked buttons -->
<div id="ozEditBackdrop">
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="ozEditTitle">
    <div class="modal-header">
      <h3 id="ozEditTitle">Edit Meal</h3>
    </div>

    <form id="ozEditForm" enctype="multipart/form-data">
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="ajax" value="1">
      <input type="hidden" name="id" value="0">

      <div class="modal-sub">Name</div>
      <label>
        <input type="text" name="name" required>
      </label>

      <div class="modal-sub" style="margin-top:8px">Description</div>
      <label>
        <textarea name="description" rows="3" required></textarea>
      </label>

      <div class="modal-sub" style="margin-top:8px">Image (optional)</div>
      <label>
        <input type="file" name="image" accept="image/*">
      </label>

      <div class="image-preview" id="ozPreviewBox" aria-hidden="true">
        <!-- image element inserted by JS -->
        <span style="color:#8b98a6;font-weight:700">No image</span>
      </div>

      <div id="ozEditError" class="error-msg" style="display:none"></div>

      <div class="actions">
        <button type="button" id="ozCancel" class="btn btn-cancel">Cancel</button>
        <button type="submit" id="ozSave" class="btn btn-save">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- REPLACED SCRIPT: modal open/preview/submit logic (behavior same as meals.php) -->
<script>
(function(){
  const grid = document.querySelector('.meals-grid');
  const backdrop = document.getElementById('ozEditBackdrop');
  const form = document.getElementById('ozEditForm');
  const cancelBtn = document.getElementById('ozCancel');
  const saveBtn = document.getElementById('ozSave');
  const previewBox = document.getElementById('ozPreviewBox');
  const errorEl = document.getElementById('ozEditError');

  if (!grid || !form || !backdrop) return;

  // helper to set preview (accepts data URL or server path) with error fallback
  let previewImg = null;
  function setPreview(src){
    // ensure preview element exists
    if (!previewImg){
      previewImg = document.createElement('img');
      previewImg.alt = 'Preview';
      previewImg.style.width = '100%';
      previewImg.style.height = '100%';
      previewImg.style.objectFit = 'cover';
      previewImg.style.display = 'block';
      // on error, show fallback text and clear img src
      previewImg.onerror = function(){
        previewImg.src = '';
        previewBox.innerHTML = '<span style="color:#8b98a6;font-weight:700">No image</span>';
        previewBox.setAttribute('aria-hidden','true');
      };
    }
    if (src){
      // place image and allow onerror to handle broken src
      previewBox.innerHTML = '';
      previewImg.src = src;
      previewBox.appendChild(previewImg);
      previewBox.setAttribute('aria-hidden','false');
    } else {
      previewBox.innerHTML = '<span style="color:#8b98a6;font-weight:700">No image</span>';
      previewBox.setAttribute('aria-hidden','true');
      if (previewImg) previewImg.src = '';
    }
  }

  function openModalForCard(card){
    const id = card.getAttribute('data-id') || '';
    const name = card.getAttribute('data-name') || (card.querySelector('.meal-title') && card.querySelector('.meal-title').textContent.trim()) || '';
    const desc = card.getAttribute('data-desc') || (card.querySelector('.meal-desc') && card.querySelector('.meal-desc').textContent.trim()) || '';
    const dataImg = card.getAttribute('data-img') || '';
    form.querySelector('[name=action]').value = (parseInt(id,10) === 0) ? 'create' : 'update';
    form.querySelector('[name=id]').value = (parseInt(id,10) === 0) ? '' : id;
    form.querySelector('[name=name]').value = name;
    form.querySelector('[name=description]').value = desc;
    // clear file input
    const fileInput = form.querySelector('[name=image]');
    if (fileInput) fileInput.value = '';
    // normalize dataImg:
    // - if dataImg is a filename like "img.jpg", prefix with assets/meals/
    // - if dataImg already looks like a path (contains '/' or starts with 'data:'), use as-is
    let imgUrl = '';
    if (dataImg) {
      const trimmed = dataImg.trim();
      if (/^data:/i.test(trimmed) || trimmed.indexOf('/') !== -1) {
        imgUrl = trimmed;
      } else {
        imgUrl = 'assets/meals/' + trimmed;
      }
    } else {
      // fallback to <img> inside card
      const imgEl = card.querySelector('.meal-image img');
      if (imgEl) imgUrl = imgEl.getAttribute('src') || '';
    }
    setPreview(imgUrl || '');
    errorEl.style.display = 'none';
    backdrop.style.display = 'flex';
  }

  // close modal helper
  function closeModal(){
    backdrop.style.display = 'none';
    // clear preview display (keeping previewImg element for reuse)
    setPreview('');
    form.querySelector('[name=id]').value = '0';
  }

  // delegate click -> open modal when Edit badge clicked
  grid.addEventListener('click', function(e){
    const badge = e.target.closest('.edit-badge');
    if (!badge) return;
    const id = badge.getAttribute('data-id') || '0';
    // find the corresponding card (fall back to first placeholder if id==0)
    let card = document.querySelector('.meal-card[data-id="'+id+'"]');
    if (!card && id === '0') card = document.querySelector('.meal-card.placeholder');
    if (!card) return;
    openModalForCard(card);
  });

  // cancel
  if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

  // preview update on file select
  const fileInput = form.querySelector('[name=image]');
  if (fileInput){
    fileInput.addEventListener('change', function(){
      const f = fileInput.files && fileInput.files[0];
      if (!f) {
        // if cleared, keep existing preview (do nothing)
        return;
      }
      const reader = new FileReader();
      reader.onload = function(ev){ setPreview(ev.target.result); };
      reader.readAsDataURL(f);
    });
  }

  // submit handler (AJAX)
  form.addEventListener('submit', function(evt){
    evt.preventDefault();
    errorEl.style.display = 'none';
    saveBtn.disabled = true;
    const originalText = saveBtn.textContent;
    saveBtn.textContent = 'Saving...';

    const fd = new FormData(form);
    // ensure ajax flag present
    fd.set('ajax','1');

    fetch(window.location.pathname, { method: 'POST', body: fd })
      .then(r => r.json())
      .then(json => {
        saveBtn.disabled = false;
        saveBtn.textContent = originalText;
        if (!json || !json.success) {
          errorEl.textContent = json && (json.error || (json.errors && json.errors.join(' '))) ? (json.error || (json.errors && json.errors.join(' '))) : 'Save failed';
          errorEl.style.display = 'block';
          return;
        }
        // Update DOM: find card by original form id (fd.get('id') may be '' for create)
        const formId = fd.get('id') || '0';
        const returnedId = json.id ? String(json.id) : formId;
        let card = document.querySelector('.meal-card[data-id="'+formId+'"]');
        if (!card) {
          // fallback: first placeholder card
          card = document.querySelector('.meal-card.placeholder');
        }
        if (!card) {
          // as last resort, create new card at end
          card = document.createElement('div');
          card.className = 'meal-card';
          document.querySelector('.meals-grid').appendChild(card);
        }
        const newName = json.name || fd.get('name');
        const newDesc = json.description || fd.get('description');
        card.setAttribute('data-id', returnedId);
        card.dataset.id = returnedId;
        card.setAttribute('data-name', newName);
        card.setAttribute('data-desc', newDesc);
        // update title/desc
        let titleEl = card.querySelector('.meal-title');
        if (!titleEl) {
          titleEl = document.createElement('div'); titleEl.className='meal-title'; card.appendChild(titleEl);
        }
        titleEl.textContent = newName;
        let descEl = card.querySelector('.meal-desc');
        if (!descEl) {
          descEl = document.createElement('div'); descEl.className='meal-desc'; card.appendChild(descEl);
        }
        descEl.textContent = newDesc;
        // update image area and data-img attribute (use filename when server returned image path)
        const imgBox = card.querySelector('.meal-image');
        if (json.image) {
          // json.image may be 'assets/meals/filename' — update display and store filename in data-img
          imgBox.innerHTML = '<img src="'+json.image.replace(/"/g,'&quot;')+'" alt="'+(newName)+'">';
          const fname = json.image.replace(/^.*[\\/]/,''); // extract filename
          card.setAttribute('data-img', fname);
          // ensure edit badge exists
          let editBtn = imgBox.querySelector('.edit-badge');
          if (!editBtn) {
            editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'edit-badge';
            imgBox.appendChild(editBtn);
          }
          editBtn.textContent = 'Edit';
          editBtn.setAttribute('data-id', returnedId);
        } else {
          // keep existing or default text; ensure data-img cleared
          card.setAttribute('data-img','');
          let editBtn = imgBox.querySelector('.edit-badge');
          if (!editBtn) {
            editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'edit-badge';
            editBtn.textContent = 'Edit';
            imgBox.appendChild(editBtn);
          } else {
            editBtn.setAttribute('data-id', returnedId);
          }
        }
        // remove placeholder class if present
        card.classList.remove('placeholder');
        // close modal
        closeModal();
      })
      .catch(err => {
        saveBtn.disabled = false;
        saveBtn.textContent = originalText;
        errorEl.textContent = 'Network error';
        errorEl.style.display = 'block';
      });
  });

  // close on backdrop click & ESC
  backdrop.addEventListener('click', function(e){
    if (e.target === backdrop) closeModal();
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && backdrop.style.display === 'flex') closeModal();
  });
})();
</script>

<!-- upload panel: compact fixed box bottom-right -->
<div id="uploadPanel" aria-hidden="false">
  <img class="preview" id="uploadPreview_oz" alt="">
  <div class="controls">
    <div class="label">Upload GCash QR</div>
    <div class="hint">Add a QR code for payment</div>
    <div style="display:flex;gap:6px;align-items:center">
      <label for="uploadFile_oz" style="margin:0">
        <button type="button" id="chooseBtn_oz">Choose</button>
      </label>
      <button type="button" id="sendBtn_oz">Upload</button>
    </div>
    <div class="status" id="uploadStatus_oz"></div>
  </div>
  <input type="file" id="uploadFile_oz" accept="image/*">
</div>

<script>
(function(){
  var fileInput = document.getElementById('uploadFile_oz');
  var chooseBtn = document.getElementById('chooseBtn_oz');
  var sendBtn = document.getElementById('sendBtn_oz');
  var preview = document.getElementById('uploadPreview_oz');
  var status = document.getElementById('uploadStatus_oz');
  var selectedFile = null;
  var branchName = '<?php echo isset($_SESSION['branch']) ? htmlspecialchars($_SESSION['branch']) : 'OZANAM'; ?>';

  // On page load, restore QR code preview from localStorage
  function restorePreview() {
    var savedImg = localStorage.getItem('gcashQRImage_oz');
    var savedBranch = localStorage.getItem('gcashQRBranch_oz');
    if (savedImg && savedBranch) {
      preview.src = savedImg;
      status.textContent = savedBranch;
    }
  }

  restorePreview();

  chooseBtn.addEventListener('click', function(){ fileInput.click(); });
  fileInput.addEventListener('change', function(){
    var f = fileInput.files && fileInput.files[0];
    if (!f) { selectedFile = null; preview.src=''; status.textContent=''; localStorage.removeItem('gcashQRImage_oz'); localStorage.removeItem('gcashQRBranch_oz'); return; }
    selectedFile = f;
    preview.src = URL.createObjectURL(f);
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
      .then(r => r.text())
      .then(txt => {
        try { var json = JSON.parse(txt || '{}'); if (json && json.success) { status.textContent = 'Uploaded ✓'; if (json.filename) { localStorage.setItem('gcashQRImage_oz', 'uploads/' + json.filename); localStorage.setItem('gcashQRBranch_oz', branchName); } selectedFile = null; fileInput.value = ''; } else { status.textContent='Upload failed'; alert(json.error || 'Upload failed'); preview.src = ''; localStorage.removeItem('gcashQRImage_oz'); localStorage.removeItem('gcashQRBranch_oz'); } }
        catch(e){ status.textContent='Upload error'; alert('Upload failed (server error).'); preview.src = ''; localStorage.removeItem('gcashQRImage_oz'); localStorage.removeItem('gcashQRBranch_oz'); }
      })
      .catch(()=>{ status.textContent='Network error'; alert('Network error uploading QR code.'); preview.src = ''; localStorage.removeItem('gcashQRImage_oz'); localStorage.removeItem('gcashQRBranch_oz'); })
      .finally(()=>{ sendBtn.disabled = false; });
  });
})();
</script>

</body>
</html>
