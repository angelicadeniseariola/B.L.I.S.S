<?php
// auth.php  =  login.php + signup.php + logout.php
//   auth.php              -> log in (staff or customer)
//   auth.php?mode=signup  -> customer sign up
//   auth.php?a=logout     -> log out
require 'config/db.php';

if (($_GET['a'] ?? '') === 'logout') {
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $c = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $c['path'], $c['domain'], $c['secure'], $c['httponly']);
  }
  session_destroy();
  header('Location: auth.php');
  exit;
}

// already logged in -> go to the right page
if (!empty($_SESSION['u'])) { header('Location: dashboard.php'); exit; }
if (!empty($_SESSION['c'])) { header('Location: account.php'); exit; }

$mode = ($_GET['mode'] ?? '') === 'signup' ? 'signup' : 'login';
$err  = '';
$su   = in_array($_POST['as'] ?? '', ['customer', 'staff', 'admin'], true) ? $_POST['as'] : 'customer';
$as   = ($_POST['as'] ?? $_GET['as'] ?? '') === 'staff' ? 'staff' : 'customer';   // login as: customer or staff/admin
$f    = ['name' => '', 'phone' => '', 'address' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

  /* ---------------- LOG IN ---------------- */
  if ($mode === 'login') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    // staff / admin first, then customer account
    // only look in the table that matches the chosen login type
    $staff = $as === 'staff'    ? q('SELECT * FROM fn_get_user(?)', [$email])->fetch() : null;
    $cust  = $as === 'customer' ? q('SELECT * FROM fn_get_customer_account(?)', [$email])->fetch() : null;
    $row   = $staff ?: $cust;
    $hash  = $row['password'] ?? password_hash('dummy-password', PASSWORD_DEFAULT);   // same response time even if no user

    if ($row && password_verify($pass, $hash)) {
      if (password_needs_rehash($row['password'], PASSWORD_DEFAULT)) {
        $new = password_hash($pass, PASSWORD_DEFAULT);
        q('CALL sp_update_password(?::varchar, ?::varchar, ?::varchar)', [$staff ? 'staff' : 'customer', $email, $new]);
      }
      session_regenerate_id(true);   // iwas session fixation
      if ($staff) {
        $_SESSION['u'] = ['id' => $staff['id'], 'name' => $staff['name'], 'role' => $staff['role']];
        header('Location: dashboard.php');
      } else {
        $_SESSION['c'] = ['customer_id' => $cust['customer_id'], 'name' => $cust['name']];
        header('Location: account.php');
      }
      exit;
    }
    $err = 'Wrong email or password for a ' . ($as === 'staff' ? 'staff / admin' : 'customer') . ' account.';

  /* ---------------- SIGN UP ---------------- */
  } else {
    foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');
    $pw  = $_POST['password'] ?? '';
    $pw2 = $_POST['password2'] ?? '';
    $su  = in_array($_POST['as'] ?? '', ['customer', 'staff', 'admin'], true) ? $_POST['as'] : 'customer';   // sign up as

    if ($f['name'] === '' || !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
      $err = 'Enter your full name and a valid email address.';
    } elseif ($su === 'customer' && !preg_match('/^[0-9 +()-]{7,20}$/', $f['phone'])) {
      $err = 'Enter a valid mobile number so we can reach you about your laundry.';
    } elseif (strlen($pw) < 8) {
      $err = 'Password must be at least 8 characters.';
    } elseif ($pw !== $pw2) {
      $err = 'Passwords do not match.';
    } elseif ($su === 'customer') {
      try {
        // one procedure saves the customer + the account together (rolls back if one fails)
        q('CALL sp_register_customer_account(?::varchar, ?::varchar, ?::varchar, ?::varchar, ?::varchar, NULL::int)',
          [$f['name'], $f['phone'], $f['address'], $f['email'], password_hash($pw, PASSWORD_DEFAULT)]);
        flash('ok', 'Customer account created. You can log in now.');
        header('Location: auth.php');   // back to the login page (not auto-logged in)
        exit;
      } catch (PDOException $x) {
        $err = pg_msg($x, 'Could not create your account. Please try again.');
      }
    } else {
      // staff / admin: needs the staff access code (the very first account ever is the owner and needs none)
      $first = (int)q('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
      if (!$first && !hash_equals((string)STAFF_CODE, trim($_POST['code'] ?? ''))) {
        $err = 'Wrong staff access code. Ask the owner for it.';
      } else {
        try {
          q('CALL sp_register_user(?::varchar, ?::varchar, ?::varchar, ?::varchar)',
            [$f['name'], $f['email'], password_hash($pw, PASSWORD_DEFAULT), $first ? 'admin' : $su]);
          flash('ok', ($first ? 'Owner / admin' : ucfirst($su)) . ' account created. Log in as Staff / Admin.');
          header('Location: auth.php?as=staff');
          exit;
        } catch (PDOException $x) {
          $err = pg_msg($x, 'Could not create the account.');
        }
      }
    }
  }
}

$title   = $mode === 'signup' ? 'Sign up' : 'Log in';
$heading = $mode === 'signup' ? 'Create your account' : 'Welcome back';
$sub     = $mode === 'signup' ? 'It only takes a minute. Track orders and book pick-up or delivery.'
                              : 'Log in to track your laundry and manage your orders.';
include 'includes/auth_open.php';

if ($err) echo '<div class="alert alert-danger py-2">' . e($err) . '</div>';
foreach (($_SESSION['flash'] ?? []) as $k => $m) echo '<div class="alert alert-' . ($k === 'ok' ? 'success' : 'warning') . ' py-2">' . e($m) . '</div>';
unset($_SESSION['flash']);
?>

<form method="post">
  <?= csrf_field() ?>

  <?php if ($mode === 'login'): ?>
    <div class="form-label">Log in as</div>
    <div class="d-flex gap-2 mb-3">
      <input type="radio" class="btn-check" name="as" id="as-c" value="customer" <?= $as === 'customer' ? 'checked' : '' ?>>
      <label class="btn btn-outline-primary flex-fill" for="as-c"><i class="bi bi-person"></i> Customer</label>
      <input type="radio" class="btn-check" name="as" id="as-s" value="staff" <?= $as === 'staff' ? 'checked' : '' ?>>
      <label class="btn btn-outline-primary flex-fill" for="as-s"><i class="bi bi-shield-lock"></i> Staff / Admin</label>
    </div>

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

  <?php else: ?>
    <div class="form-label">Sign up as</div>
    <div class="d-flex gap-2 mb-3">
      <?php foreach (['customer' => ['bi-person', 'Customer'], 'staff' => ['bi-person-badge', 'Staff'], 'admin' => ['bi-shield-lock', 'Admin']] as $v => [$ic, $lb]): ?>
        <input type="radio" class="btn-check su-radio" name="as" id="su-<?= $v ?>" value="<?= $v ?>" <?= $su === $v ? 'checked' : '' ?>>
        <label class="btn btn-outline-primary flex-fill" for="su-<?= $v ?>"><i class="bi <?= $ic ?>"></i> <?= $lb ?></label>
      <?php endforeach ?>
    </div>

    <label class="form-label" for="n">Full name</label>
    <div class="input-ic mb-3">
      <i class="bi bi-person"></i>
      <input id="n" name="name" class="form-control" maxlength="80" value="<?= e($f['name']) ?>" placeholder="Maria Santos" autocomplete="name" required>
    </div>

    <div class="row g-2 mb-3">
      <div class="col-sm-6 cust-only">
        <label class="form-label" for="ph">Mobile number</label>
        <div class="input-ic"><i class="bi bi-telephone"></i>
          <input id="ph" name="phone" class="form-control" maxlength="20" value="<?= e($f['phone']) ?>" placeholder="0917 000 0000" autocomplete="tel" required>
        </div>
      </div>
      <div class="col-sm-6 email-col">
        <label class="form-label" for="email">Email</label>
        <div class="input-ic"><i class="bi bi-envelope"></i>
          <input id="email" name="email" type="email" class="form-control" maxlength="120" value="<?= e($f['email']) ?>" placeholder="you@example.com" autocomplete="username" required>
        </div>
      </div>
    </div>

    <div class="staff-only mb-3" hidden>
      <label class="form-label" for="code">Staff access code</label>
      <div class="input-ic"><i class="bi bi-key"></i>
        <input id="code" name="code" class="form-control" autocomplete="off" placeholder="Ask the owner for the code">
      </div>
      <div class="form-text">Not needed if this is the very first account (it becomes the owner / admin).</div>
    </div>

    <label class="form-label cust-only" for="ad">Address <span class="text-muted fw-normal">(for delivery)</span></label>
    <div class="input-ic mb-3 cust-only">
      <i class="bi bi-geo-alt"></i>
      <input id="ad" name="address" class="form-control" maxlength="200" value="<?= e($f['address']) ?>" placeholder="Street, Barangay, Sto. Tomas" autocomplete="street-address">
    </div>

    <div class="row g-2 mb-4">
      <?php foreach (['pw' => ['password', 'Password', 'Min. 8 characters'], 'pw2' => ['password2', 'Confirm password', 'Repeat password']] as $id => [$nm, $lb, $ph]): ?>
        <div class="col-sm-6">
          <label class="form-label" for="<?= $id ?>"><?= $lb ?></label>
          <div class="input-group">
            <input id="<?= $id ?>" name="<?= $nm ?>" type="password" minlength="8" class="form-control" placeholder="<?= $ph ?>" autocomplete="new-password" required>
            <button type="button" class="btn btn-outline-secondary pw-toggle" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button>
          </div>
        </div>
      <?php endforeach ?>
    </div>
    <button class="btn btn-auth w-100 fw-bold">Create account</button>
  <?php endif ?>
</form>

<?php if ($mode === 'signup'): ?>
<script>
  (function() {
    function upd() {
      var v = document.querySelector('.su-radio:checked').value, cust = v === 'customer';
      document.querySelectorAll('.cust-only').forEach(function(el) { el.hidden = !cust; });
      document.querySelectorAll('.staff-only').forEach(function(el) { el.hidden = cust; });
      document.getElementById('ph').required = cust;
      document.querySelector('.email-col').className = cust ? 'col-sm-6 email-col' : 'col-12 email-col';
    }
    document.querySelectorAll('.su-radio').forEach(function(r) { r.addEventListener('change', upd); });
    upd();
  })();
</script>
<?php endif ?>

<div class="auth-alt">
  <?php if ($mode === 'login'): ?>
    No account yet? <a href="auth.php?mode=signup">Create one</a>
    <span class="sep">|</span>
    <a href="track.php">Track an order</a>
    <span class="sep">|</span>
    <a href="index.php">Home</a>
  <?php else: ?>
    Already have an account? <a href="auth.php">Log in</a>
  <?php endif ?>
</div>
<?php include 'includes/auth_close.php'; ?>