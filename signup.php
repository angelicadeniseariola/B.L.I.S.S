<?php
require 'config/db.php';

if (!empty($_SESSION['u'])) { header('Location: dashboard.php'); exit; }
if (!empty($_SESSION['c'])) { header('Location: account.php'); exit; }

$err = '';
$f = ['name' => '', 'phone' => '', 'address' => '', 'email' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');
  $pw  = $_POST['password'] ?? '';
  $pw2 = $_POST['password2'] ?? '';

  if ($f['name'] === '' || !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
    $err = 'Enter your full name and a valid email address.';
  } elseif ($f['phone'] === '' || !preg_match('/^[0-9 +()-]{7,20}$/', $f['phone'])) {
    $err = 'Enter a valid mobile number so we can reach you about your laundry.';
  } elseif (strlen($pw) < 8) {
    $err = 'Password must be at least 8 characters.';
  } elseif ($pw !== $pw2) {
    $err = 'Passwords do not match.';
  } else {
    try {
      $pdo->beginTransaction();
      $cid = q('INSERT INTO customers(name,phone,address) VALUES(?,?,?) RETURNING id', [$f['name'], $f['phone'], $f['address']])->fetchColumn();
      $aid = q('INSERT INTO customer_accounts(customer_id,email,password) VALUES(?,?,?) RETURNING id', [$cid, strtolower($f['email']), password_hash($pw, PASSWORD_DEFAULT)])->fetchColumn();
      $pdo->commit();

      session_regenerate_id(true);
      $_SESSION['c'] = ['id' => $aid, 'customer_id' => $cid, 'name' => $f['name']];
      flash('ok', 'Welcome to Bubbles Laundry, ' . explode(' ', $f['name'])[0] . '! Your account is ready.');
      header('Location: account.php');
      exit;
    } catch (PDOException $x) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $err = $x->getCode() === '23505' ? 'That email is already registered. Try logging in instead.' : 'Could not create your account. Please try again.';
    }
  }
}

$title   = 'Sign up';
$heading = 'Create your account';
$sub     = 'It only takes a minute. Track orders and book pick-up or delivery.';
include 'includes/auth_open.php';
?>
<?php if ($err) echo '<div class="alert alert-danger py-2">' . e($err) . '</div>'; ?>

<form method="post">
  <?= csrf_field() ?>
  <label class="form-label" for="n">Full name</label>
  <div class="input-ic mb-3">
    <i class="bi bi-person"></i>
    <input id="n" name="name" class="form-control" maxlength="80" value="<?= e($f['name']) ?>" placeholder="Maria Santos" autocomplete="name" required>
  </div>

  <div class="row g-2 mb-3">
    <div class="col-sm-6">
      <label class="form-label" for="ph">Mobile number</label>
      <div class="input-ic">
        <i class="bi bi-telephone"></i>
        <input id="ph" name="phone" class="form-control" maxlength="20" value="<?= e($f['phone']) ?>" placeholder="0917 000 0000" autocomplete="tel" required>
      </div>
    </div>
    <div class="col-sm-6">
      <label class="form-label" for="email">Email</label>
      <div class="input-ic">
        <i class="bi bi-envelope"></i>
        <input id="email" name="email" type="email" class="form-control" maxlength="120" value="<?= e($f['email']) ?>" placeholder="you@example.com" autocomplete="username" required>
      </div>
    </div>
  </div>

  <label class="form-label" for="ad">Address <span class="text-muted fw-normal">(for delivery)</span></label>
  <div class="input-ic mb-3">
    <i class="bi bi-geo-alt"></i>
    <input id="ad" name="address" class="form-control" maxlength="200" value="<?= e($f['address']) ?>" placeholder="Street, Barangay, Sto. Tomas" autocomplete="street-address">
  </div>

  <div class="row g-2 mb-4">
    <div class="col-sm-6">
      <label class="form-label" for="pw">Password</label>
      <div class="input-group">
        <input id="pw" name="password" type="password" minlength="8" class="form-control" placeholder="Min. 8 characters" autocomplete="new-password" required>
        <button type="button" class="btn btn-outline-secondary pw-toggle" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button>
      </div>
    </div>
    <div class="col-sm-6">
      <label class="form-label" for="pw2">Confirm password</label>
      <div class="input-group">
        <input id="pw2" name="password2" type="password" minlength="8" class="form-control" placeholder="Repeat password" autocomplete="new-password" required>
        <button type="button" class="btn btn-outline-secondary pw-toggle" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button>
      </div>
    </div>
  </div>

  <button class="btn btn-auth w-100 fw-bold">Create account</button>
</form>

<div class="auth-alt">Already have an account? <a href="login.php">Log in</a> <span class="sep">|</span> <a href="index.php">Home</a></div>
<?php include 'includes/auth_close.php'; ?>