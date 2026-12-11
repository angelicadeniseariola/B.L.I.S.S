<?php
require 'config/db.php';

// Kung naka-login na, diretso sa tamang page
if (!empty($_SESSION['u'])) { header('Location: dashboard.php'); exit; }
if (!empty($_SESSION['c'])) { header('Location: account.php'); exit; }

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email'] ?? '');
  $pass  = $_POST['password'] ?? '';

  // 1) staff/admin muna, 2) kung wala, customer account
  $staff = q('SELECT * FROM users WHERE lower(email)=lower(?)', [$email])->fetch();
  $cust  = $staff ? null : q('SELECT a.*, c.name FROM customer_accounts a JOIN customers c ON c.id=a.customer_id WHERE lower(a.email)=lower(?)', [$email])->fetch();
  $row   = $staff ?: $cust;

  // Dummy hash kapag walang user para pareho ang oras ng response
  $hash = $row['password'] ?? password_hash('dummy-password', PASSWORD_DEFAULT);

  if (password_verify($pass, $hash) && $row) {
    if (password_needs_rehash($row['password'], PASSWORD_DEFAULT)) {
      $new = password_hash($pass, PASSWORD_DEFAULT);
      $staff ? q('UPDATE users SET password=? WHERE id=?', [$new, $row['id']])
             : q('UPDATE customer_accounts SET password=? WHERE id=?', [$new, $row['id']]);
    }
    session_regenerate_id(true); // iwas session fixation
    if ($staff) {
      $_SESSION['u'] = ['id' => $staff['id'], 'name' => $staff['name'], 'role' => $staff['role']];
      header('Location: dashboard.php');
    } else {
      $_SESSION['c'] = ['id' => $cust['id'], 'customer_id' => $cust['customer_id'], 'name' => $cust['name']];
      header('Location: account.php');
    }
    exit;
  }
  $err = 'Wrong email or password.';
}

$title   = 'Log in';
$heading = 'Welcome back';
$sub     = 'Log in to track your laundry and manage your orders.';
include 'includes/auth_open.php';
?>
<?php if ($err) echo '<div class="alert alert-danger py-2">' . e($err) . '</div>'; ?>
<?php foreach (($_SESSION['flash'] ?? []) as $k => $m) echo '<div class="alert alert-' . ($k === 'ok' ? 'success' : 'warning') . ' py-2">' . e($m) . '</div>';
unset($_SESSION['flash']); ?>

<form method="post">
  <?= csrf_field() ?>
  <label class="form-label" for="email">Email</label>
  <div class="input-ic mb-3">
    <i class="bi bi-person"></i>
    <input id="email" name="email" type="email" class="form-control" placeholder="Enter your email" value="<?= e($_POST['email'] ?? '') ?>" autocomplete="username" required autofocus>
  </div>

  <label class="form-label" for="pw">Password</label>
  <div class="input-group mb-4">
    <input id="pw" name="password" type="password" class="form-control" placeholder="Enter your password" autocomplete="current-password" required>
    <button type="button" class="btn btn-outline-secondary pw-toggle" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button>
  </div>

  <button class="btn btn-auth w-100 fw-bold">Log in</button>
</form>

<div class="auth-alt">
  No account yet? <a href="signup.php">Create one</a>
  <span class="sep">|</span>
  <a href="track.php">Track an order</a>
  <span class="sep">|</span>
  <a href="index.php">Home</a>
</div>
<?php include 'includes/auth_close.php'; ?>