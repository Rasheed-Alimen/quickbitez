<?php
session_start();
require_once __DIR__ . '/db.php';

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    if ($name === '') $errors[] = "Name is required.";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email required.";
    if (strlen($password) < 6) $errors[] = "Password must be 6+ characters.";
    if ($password !== $confirm) $errors[] = "Passwords do not match.";

    if (!$errors) {
        // check exists
        $stmt = $mysqli->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) {
            $errors[] = "Email already registered.";
        } else {
            $stmt->close();
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $mysqli->prepare("INSERT INTO users (name,email,password) VALUES (?,?,?)");
            $ins->bind_param('sss', $name, $email, $hash);
            if ($ins->execute()) {
                header('Location: index.php?msg=registered');
                exit;
            } else {
                $errors[] = "Could not create account.";
            }
        }
    }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>QUICKBITE</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<link rel="stylesheet" href="assets/style.css">
<style>
/* center page and card (matching index.php design) */
html,body{height:100%;margin:0;}
body{display:flex;align-items:center;justify-content:center;background:
  radial-gradient(700px circle at 10% 8%, #ffe7f2 0%, transparent 42%),
  radial-gradient(600px circle at 90% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(180deg,#f4f7fb,#eef3f9);font-family:Segoe UI, Arial, sans-serif}

/* register container */
.container{
  width:360px;
  max-width:94%;
  background:#fff;
  padding:28px;
  border-radius:12px;
  box-shadow:0 12px 36px rgba(16,32,56,0.08);
  text-align:center;
}

/* centered logo */
.header{display:flex;flex-direction:column;align-items:center;gap:12px;margin-bottom:12px}
.header .logo-img{
  width:120px;height:120px;border-radius:16px;overflow:hidden;background:#fff;
  display:inline-block;box-shadow:0 8px 20px rgba(16,32,56,0.06);
}
.header .logo-img img{width:100%;height:100%;object-fit:cover;display:block}

/* headline below logo */
.header h1{margin:0;font-size:20px;color:#102030;letter-spacing:0.6px}
.header .lead{margin:0;font-size:13px;color:#6b7786}

/* form elements */
.input{width:100%;padding:10px 12px;border:1px solid #5a697bff;border-radius:8px;margin:8px 0;box-sizing:border-box;transition:box-shadow .15s ease, border-color .15s ease}
.input:focus{outline:none;border-color:#0b69ff;box-shadow:0 8px 24px rgba(11,105,255,0.12)}
.btn{width:100%;padding:10px 12px;border-radius:8px;border:0;background:#1e3a5f;color:#fff;font-weight:700;cursor:pointer;transition:transform .16s ease, box-shadow .16s ease}
.btn:hover{transform:translateY(-2px);box-shadow:0 12px 30px rgba(16,32,56,0.14)}
.btn:active{transform:translateY(0);box-shadow:0 8px 20px rgba(16,32,56,0.12)}
.alt{margin-top:12px;font-size:13px;color:#6b7786}
.link{color:#0b69ff;text-decoration:none}
.error{color:#8b223a;font-size:13px;margin-bottom:8px}
@media (max-width:420px){ .container{padding:18px} .header .logo-img{width:96px;height:96px} }
</style>
</head>
<body>

<div class="container">
  <div class="header">
    <div class="logo-img">
      <img src="assets/logo.png" alt="Logo">
    </div>
    <h1>Kainan na</h1>
    <p class="lead">Create your account</p>
  </div>

  <?php if ($errors): ?>
    <div style="color:#8b223a;font-size:13px;margin-bottom:8px;">
      <?php foreach ($errors as $e) echo htmlspecialchars($e) . "<br>"; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="register.php" enctype="multipart/form-data" novalidate>
    <div class="form-group">
      <input class="input" type="text" name="name" placeholder="Full name" value="<?php echo htmlspecialchars($name ?? ''); ?>" required>
    </div>
    <div class="form-group">
      <input class="input" type="email" name="email" placeholder="Email" value="<?php echo htmlspecialchars($email ?? ''); ?>" required>
    </div>
    <div class="form-group">
      <input class="input" type="password" name="password" placeholder="Password" required>
    </div>
    <div class="form-group">
      <input class="input" type="password" name="confirm" placeholder="Confirm password" required>
    </div>
    <button class="btn" type="submit">Create account</button>
  </form>

  <div class="alt">
    Already have an account? <a class="link" href="index.php">Sign in</a>
  </div>
</div>

</body>
</html>
