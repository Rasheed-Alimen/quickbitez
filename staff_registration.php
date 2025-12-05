<?php
session_start();
require_once __DIR__ . '/db.php';

$message = '';
$error = '';

// Ensure staff_profiles table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `staff_profiles` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_id` INT NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(255) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `meal_card_count` INT NOT NULL DEFAULT 6,
    `branch` VARCHAR(150) NOT NULL DEFAULT 'ANNEX',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ensure pending_staff_requests table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS `pending_staff_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `branch` VARCHAR(150),
    `requested_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $branch = trim($_POST['branch'] ?? '');
    $error = '';
    $success = '';

    if (empty($name) || empty($email) || empty($password)) {
        $error = 'All fields are required.';
    } else if (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email format.';
    } else {
        // Check if email already exists in approved staff
        $chk = $mysqli->prepare("SELECT staff_id FROM staff_profiles WHERE email = ? LIMIT 1");
        if ($chk) {
            $chk->bind_param('s', $email);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) {
                $error = 'Email already registered as approved staff.';
            }
            $chk->close();
        }

        // Check if email already has a pending request
        if (empty($error)) {
            $chk2 = $mysqli->prepare("SELECT id FROM pending_staff_requests WHERE email = ? LIMIT 1");
            if ($chk2) {
                $chk2->bind_param('s', $email);
                $chk2->execute();
                $chk2->store_result();
                if ($chk2->num_rows > 0) {
                    $error = 'Registration request for this email is already pending approval.';
                }
                $chk2->close();
            }
        }

        // Insert into pending_staff_requests (NOT staff_profiles)
        if (empty($error)) {
            $hashed = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $mysqli->prepare("INSERT INTO pending_staff_requests (name, email, password, branch) VALUES (?,?,?,?)");
            if ($stmt) {
                $stmt->bind_param('ssss', $name, $email, $hashed, $branch);
                if ($stmt->execute()) {
                    $success = 'Registration request submitted! Awaiting admin approval.';
                    $name = '';
                    $email = '';
                    $password = '';
                    $branch = '';
                } else {
                    $error = 'Failed to submit registration request.';
                }
                $stmt->close();
            } else {
                $error = 'Database error.';
            }
        }
    }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Staff Registration - QUICKBITE</title>
<link rel="icon" type="image/png" href="assets/favicon.png">
<!-- ADDED: unified professional stylesheet -->
<link rel="stylesheet" href="assets/style.css">
<style>
body{
    font-family: "Segoe UI", Arial, sans-serif;
    background:
      radial-gradient(800px circle at 10% 8%, #ffe7f2 0%, transparent 42%),
      radial-gradient(700px circle at 90% 88%, #eaf2ff 0%, transparent 44%),
      linear-gradient(135deg, #f7f9fc, #eef3f9);
    display: flex;
    align-items: center;
    justify-content: center;
    height: 100vh;
    margin: 0;
}
.container{
    background: #fff;
    padding: 28px;
    border-radius: 12px;
    box-shadow: 0 20px 60px rgba(0,0,0,0.12);
    width: 100%;
    max-width: 420px;
}
h1{
    margin: 0 0 8px 0;
    font-size: 24px;
    color: #102030;
    text-align: center;
}
.subtitle{
    text-align: center;
    color: #6b7786;
    font-size: 13px;
    margin-bottom: 18px;
}
.form-group{
    margin-bottom: 14px;
}
label{
    display: block;
    margin-bottom: 6px;
    font-weight: 700;
    color: #102030;
    font-size: 13px;
}
input[type="text"],
input[type="email"],
input[type="password"],
select{
    width: 100%;
    padding: 10px;
    border: 1px solid #d1d9e6;
    border-radius: 8px;
    font-size: 14px;
    box-sizing: border-box;
    transition: border-color .18s ease;
}
input[type="text"]:focus,
input[type="email"]:focus,
input[type="password"]:focus,
select:focus{
    outline: none;
    border-color: #f97316;
}
.message{
    padding: 10px;
    border-radius: 8px;
    margin-bottom: 14px;
    font-size: 13px;
}
.message.success{
    background: #e6ffef;
    color: #0b5132;
    border: 1px solid #b7e4c7;
}
.message.error{
    background: #ffe6e6;
    color: #b30021;
    border: 1px solid #ffb3b3;
}
.button{
    width: 100%;
    padding: 12px;
    background: #f97316;
    color: #fff;
    border: 0;
    border-radius: 8px;
    font-weight: 700;
    cursor: pointer;
    transition: transform .18s ease, box-shadow .18s ease;
    font-size: 14px;
}
.button:hover{
    transform: translateY(-2px);
    box-shadow: 0 12px 30px rgba(249, 115, 22, 0.2);
}
.login-link{
    text-align: center;
    margin-top: 14px;
    font-size: 13px;
}
.login-link a{
    color: #f97316;
    text-decoration: none;
    font-weight: 700;
}
.login-link a:hover{
    text-decoration: underline;
}
</style>
</head>
<body>

<div class="container">
  <h1>Staff Registration</h1>
  <p class="subtitle">Create your staff account to manage meals</p>

  <?php if (!empty($message)): ?>
    <div class="message success"><?php echo htmlspecialchars($message); ?></div>
  <?php endif; ?>

  <?php if (!empty($error)): ?>
    <div class="message error"><?php echo htmlspecialchars($error); ?></div>
  <?php endif; ?>

  <form method="post">
    <div class="form-group">
      <label for="name">Name</label>
      <input type="text" id="name" name="name" placeholder="Your full name" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
    </div>

    <div class="form-group">
      <label for="email">Email</label>
      <input type="email" id="email" name="email" placeholder="you@tupc.edu.ph" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
      <small style="color:#6b7786;font-size:12px;display:block;margin-top:4px">Must end with @tupc.edu.ph</small>
    </div>

    <div class="form-group">
      <label for="branch">Branch Name</label>
      <input type="text" id="branch" name="branch" placeholder="e.g. Main Annex, Sofia Branch" value="<?php echo htmlspecialchars($_POST['branch'] ?? ''); ?>" required>
    </div>

    <div class="form-group">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" placeholder="At least 6 characters" required>
    </div>

    <div class="form-group">
      <label for="password_confirm">Confirm Password</label>
      <input type="password" id="password_confirm" name="password_confirm" placeholder="Confirm your password" required>
    </div>

    <div class="form-group">
      <label for="meal_card_count">How many meal cards to display?</label>
      <select id="meal_card_count" name="meal_card_count" required>
        <option value="1">1 card</option>
        <option value="2">2 cards</option>
        <option value="3">3 cards</option>
        <option value="4">4 cards</option>
        <option value="5">5 cards</option>
        <option value="6" selected>6 cards</option>
      </select>
    </div>

    <button type="submit" class="button">Create Staff Account</button>
  </form>

  <div class="login-link">
    Already have an account? <a href="index.php">Login here</a>
  </div>
</div>

</body>
</html>
