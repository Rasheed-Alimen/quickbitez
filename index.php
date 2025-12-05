<?php
session_start();

// If user is already logged in, redirect to reservation.php (not back to index.php)
if (!empty($_SESSION['user_id'])) {
    header('Location: reservation.php');
    exit;
}

// If staff is already logged in, redirect to their dashboard (not back to index.php)
if (!empty($_SESSION['staff_id'])) {
    header('Location: staff_dashboard_custom.php');
    exit;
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
/* center page and card */
html,body{height:100%;margin:0;}
body{display:flex;align-items:center;justify-content:center;background:
  radial-gradient(700px circle at 10% 8%, #ffe7f2 0%, transparent 42%),
  radial-gradient(600px circle at 90% 85%, #eaf2ff 0%, transparent 44%),
  linear-gradient(180deg,#f4f7fb,#eef3f9);font-family:Segoe UI, Arial, sans-serif}

/* login container */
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
.input{width:100%;padding:10px 12px;border:1px solid #5a697bff;border-radius:8px;margin:8px 0;box-sizing:border-box}
.btn{width:100%;padding:10px 12px;border-radius:8px;border:0;background:#1e3a5f;color:#fff;font-weight:700;cursor:pointer}
.alt{margin-top:12px;font-size:13px;color:#6b7786}
.link{color:#0b69ff;text-decoration:none}
.error{color:#8b223a;font-size:13px;margin-bottom:8px}
@media (max-width:420px){ .container{padding:18px} .header .logo-img{width:96px;height:96px} }
/* polish: subtle motion and focus effects */
.input{transition:box-shadow .15s ease, border-color .15s ease}
.input:focus{outline:none;border-color:#0b69ff;box-shadow:0 8px 24px rgba(11,105,255,0.12)}
.btn{transition:transform .16s ease, box-shadow .16s ease}
.btn:hover{transform:translateY(-2px);box-shadow:0 12px 30px rgba(16,32,56,0.14)}
.btn:active{transform:translateY(0);box-shadow:0 8px 20px rgba(16,32,56,0.12)}
.link{transition:color .15s ease}
.link:hover{color:#104ab2}
</style>
</head>
<body>
  <div class="container">
    <div class="header">
      <div class="logo-img">
        <img src="assets/logo.png" alt="Logo">
      </div>
      <h1>Kainan na</h1>
      <p class="lead">Sign in to your account</p>
    </div>

    <?php if (!empty($_GET['err'])): ?>
      <div class="error">
        <?php echo htmlspecialchars($_GET['err']); ?>
      </div>
    <?php endif; ?>

    <form method="post" action="login.php" novalidate>
      <div class="form-group">
        <input class="input" type="email" name="email" placeholder="Email" required>
      </div>
      <div class="form-group">
        <input class="input" type="password" name="password" placeholder="Password" required>
      </div>
      <button class="btn" type="submit">Sign in</button>
    </form>

    <!-- NEW: Join as Staff button/link -->
    <div style="margin-top:18px;text-align:center">
      <p style="color:#666;font-size:14px;margin-bottom:12px">Don't have a staff account?</p>
      <a href="staff_registration.php" style="display:inline-block;padding:12px 20px;background:#1e3a5f;color:#fff;text-decoration:none;border-radius:8px;font-weight:700;transition:transform .18s ease, box-shadow .18s ease" onmouseover="this.style.transform='scale(1.04)';this.style.boxShadow='0 12px 30px rgba(30,58,95,0.2)'" onmouseout="this.style.transform='scale(1)';this.style.boxShadow='none'">Join as Staff</a>
    </div>

    <div class="alt">
      Don't have an account? <a class="link" href="register.php">Create one</a>
    </div>
  </div>
</body>
</html>
