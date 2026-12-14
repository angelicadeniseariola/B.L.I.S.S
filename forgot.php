<?php
require 'config/db.php';

if (!empty($_SESSION['u'])) { header('Location: dashboard.php'); exit; }
if (!empty($_SESSION['c'])) { header('Location: account.php'); exit; }

// Base URL ng reset link. Sa production, i-define ang PUBLIC_URL sa config/db.local.php
// (hal. 'https://bliss.example.com') para hindi umasa sa Host header.
function reset_base_url(): string
{
  if (defined('PUBLIC_URL') && PUBLIC_URL) return rtrim(PUBLIC_URL, '/');
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
  return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

$as      = ($_POST['as'] ?? $_GET['as'] ?? '') === 'staff' ? 'staff' : 'customer';
$err     = '';
$sent    = false;
$devLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email'] ?? '');
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $err = 'Enter a valid email address.';
  } else {
    try {
      $token = bin2hex(random_bytes(32));
      $name  = q('CALL sp_create_password_reset(?::varchar, ?::varchar, ?::varchar, NULL::varchar)',
                 [$as, $email, hash('sha256', $token)])->fetchColumn();
      if ($name) {
        $link = reset_base_url() . '/reset.php?token=' . $token;
        $body = "Hello " . preg_replace('/[\r\n]+/', ' ', (string)$name) . ",\r\n\r\n"
              . "We received a request to reset your B.L.I.S.S. password.\r\n"
              . "Open this link within 30 minutes to choose a new password:\r\n\r\n$link\r\n\r\n"
              . "If you did not ask for this, you can ignore this email.\r\n\r\nBubbles Laundry Services";
        $from = defined('MAIL_FROM') ? MAIL_FROM : 'no-reply@bliss.local';
        $ok   = @mail($email, 'Reset your B.L.I.S.S. password', $body, "From: $from\r\nContent-Type: text/plain; charset=UTF-8");
        // Walang mail server ang XAMPP: ang link ay nasa Apache error.log
        if (!$ok) {
          error_log('BLISS reset link for ' . $email . ': ' . $link);
        }
        // Para sa demo / localhost lang
        if (defined('RESET_SHOW_LINK') && RESET_SHOW_LINK) {
          $devLink = $link;
        }
      }
      // Pareho ang sagot kahit walang account, para hindi ma-guess ang mga email
      $sent = true;
    } catch (PDOException $x) {
      $err = pg_msg($x, 'Could not process your request. Please try again.');
    }
  }
}

$title   = 'Forgot password';
$heading = 'Forgot your password?';
$sub     = 'Enter your email and we will send you a link to choose a new one.';
include 'includes/auth_open.php';

if ($err) echo '<div class="alert alert-danger py-2">' . e($err) . '</div>';
if ($sent) {
  echo '<div class="alert alert-success py-2">If that email has an account, a reset link is on its way. The link works for 30 minutes.</div>';
  if ($devLink) echo '<div class="alert alert-warning py-2 small">Demo mode: <a href="' . e($devLink) . '">open the reset link</a></div>';
}
?>

<form method="post">
  <?= csrf_field() ?>
  <div class="form-label">Account type</div>
  <div class="d-flex gap-2 mb-3">
    <input type="radio" class="btn-check" name="as" id="as-c" value="customer" <?= $as === 'customer' ? 'checked' : '' ?>>
    <label class="btn btn-outline-primary flex-fill" for="as-c"><i class="bi bi-person"></i> Customer</label>
    <input type="radio" class="btn-check" name="as" id="as-s" value="staff" <?= $as === 'staff' ? 'checked' : '' ?>>
    <label class="btn btn-outline-primary flex-fill" for="as-s"><i class="bi bi-shield-lock"></i> Staff / Admin</label>
  </div>

  <label class="form-label" for="email">Email</label>
  <div class="input-ic mb-4">
    <i class="bi bi-envelope"></i>
    <input id="email" name="email" type="email" class="form-control" maxlength="120" placeholder="you@example.com" value="<?= e($_POST['email'] ?? '') ?>" autocomplete="username" required autofocus>
  </div>
  <button class="btn btn-auth w-100 fw-bold">Send reset link</button>
</form>

<div class="auth-alt">
  <a href="auth.php<?= $as === 'staff' ? '?as=staff' : '' ?>">Back to log in</a>
  <span class="sep">|</span>
  <a href="index.php">Home</a>
</div>
<?php include 'includes/auth_close.php'; ?>