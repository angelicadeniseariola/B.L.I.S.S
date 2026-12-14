<?php
require 'config/db.php';

if (!empty($_SESSION['u'])) { header('Location: dashboard.php'); exit; }
if (!empty($_SESSION['c'])) { header('Location: account.php'); exit; }

$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$hash  = preg_match('/^[a-f0-9]{64}$/', $token) ? hash('sha256', $token) : '';
$valid = $hash !== '' && (bool)q('SELECT fn_password_reset_valid(?::varchar)', [$hash])->fetchColumn();
$err   = '';

if ($valid && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $pw  = $_POST['password'] ?? '';
  $pw2 = $_POST['password2'] ?? '';
  if (strlen($pw) < 8) {
    $err = 'Password must be at least 8 characters.';
  } elseif ($pw !== $pw2) {
    $err = 'Passwords do not match.';
  } else {
    try {
      q('CALL sp_reset_password(?::varchar, ?::varchar)', [$hash, password_hash($pw, PASSWORD_DEFAULT)]);
      flash('ok', 'Your password was changed. You can log in now.');
      header('Location: auth.php');
      exit;
    } catch (PDOException $x) {
      $err   = pg_msg($x, 'Could not reset your password. Please request a new link.');
      $valid = (bool)q('SELECT fn_password_reset_valid(?::varchar)', [$hash])->fetchColumn();
    }
  }
}

$title   = 'Reset password';
$heading = 'Choose a new password';
$sub     = 'Use at least 8 characters.';
include 'includes/auth_open.php';

if ($err) echo '<div class="alert alert-danger py-2">' . e($err) . '</div>';

if (!$valid): ?>
  <div class="alert alert-warning">This reset link is invalid or has expired.</div>
  <a class="btn btn-auth w-100 fw-bold" href="forgot.php">Request a new link</a>
<?php else: ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <div class="row g-2 mb-4">
      <?php foreach (['pw' => ['password', 'New password', 'Min. 8 characters'], 'pw2' => ['password2', 'Confirm password', 'Repeat password']] as $id => [$nm, $lb, $ph]): ?>
        <div class="col-12">
          <label class="form-label" for="<?= $id ?>"><?= $lb ?></label>
          <div class="input-group">
            <input id="<?= $id ?>" name="<?= $nm ?>" type="password" minlength="8" class="form-control" placeholder="<?= $ph ?>" autocomplete="new-password" required>
            <button type="button" class="btn btn-outline-secondary pw-toggle" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button>
          </div>
        </div>
      <?php endforeach ?>
    </div>
    <button class="btn btn-auth w-100 fw-bold">Change password</button>
  </form>
  <script>
    (function() {
      var p1 = document.getElementById('pw'), p2 = document.getElementById('pw2');
      function match() { p2.setCustomValidity(p2.value && p1.value !== p2.value ? 'Passwords do not match.' : ''); }
      p1.addEventListener('input', match); p2.addEventListener('input', match);
    })();
  </script>
<?php endif ?>

<div class="auth-alt"><a href="auth.php">Back to log in</a></div>
<?php include 'includes/auth_close.php'; ?>