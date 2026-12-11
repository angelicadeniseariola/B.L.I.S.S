<?php
require 'config/db.php';
$first = (int)q('SELECT COUNT(*) FROM users')->fetchColumn() === 0;   
if (!$first) need('admin');                                           
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $name  = trim($_POST['name'] ?? '');
  $email = strtolower(trim($_POST['email'] ?? ''));
  $pw    = $_POST['password'] ?? '';
  $role  = $first ? 'admin' : (($_POST['role'] ?? '') === 'admin' ? 'admin' : 'staff');
  if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $err = 'Enter a name and a valid email address.';
  } elseif (strlen($pw) < 8) {
    $err = 'Password must be at least 8 characters.';
  } else {
    try {
      q('INSERT INTO users(name,email,password,role) VALUES(?,?,?,?)', [$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role]);
      if ($first) {
        flash('ok', 'Owner account created. You can log in now.');
        header('Location: login.php');
      } else {
        flash('ok', 'Account created for ' . $name . '.');
        header('Location: register.php');
      }
      exit;
    } catch (PDOException $x) {
      error_log('register.php: ' . $x->getMessage());
      $err = $x->getCode() === '23505' ? 'That email is already registered.' : 'Could not create the account. ' . pg_msg($x, '');
    }
  }
}
$users = $first ? [] : q('SELECT id, name, email, role FROM users ORDER BY id')->fetchAll();
$title = $first ? 'Create owner account' : 'Staff accounts';
include 'includes/header.php';
?>
<div class="card auth-box" style="margin-top:1rem">
  <div class="card-body p-4">
    <span class="brand-mark"><i class="bi bi-droplet-fill"></i></span>
    <h1 class="h4 fw-bold mb-1"><?= $first ? 'Create the owner account' : 'Add a staff account' ?></h1>
    <?php if ($first): ?><p class="page-sub">This first account becomes the owner/admin. Later accounts can only be created by the admin.</p><?php endif ?>
    <?php if ($err) echo '<div class="alert alert-danger">' . e($err) . '</div>'; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label class="form-label" for="n">Full name</label><input id="n" name="name" class="form-control mb-3" maxlength="80" required>
      <label class="form-label" for="email">Email</label><input id="email" name="email" type="email" class="form-control mb-3" maxlength="120" autocomplete="off" required>
      <label class="form-label" for="pw">Password (min. 8 characters)</label><input id="pw" name="password" type="password" minlength="8" class="form-control mb-3" autocomplete="new-password" required>
      <?php if (!$first): ?>
        <label class="form-label" for="role">Role</label>
        <select id="role" name="role" class="form-select mb-3">
          <option value="staff">Staff</option>
          <option value="admin">Owner / admin</option>
        </select>
      <?php endif ?>
      <button class="btn btn-primary w-100"><?= $first ? 'Create account' : 'Add account' ?></button>
    </form>
  </div>
</div>

<?php if (!$first): ?>
  <div class="card mt-4">
    <div class="card-header">All accounts</div>
    <div class="table-responsive">
      <table class="table mb-0">
        <thead>
          <tr>
            <th>Name</th>
            <th>Email</th>
            <th>Role</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td class="fw-semibold"><?= e($u['name']) ?></td>
              <td><?= e($u['email']) ?></td>
              <td><span class="badge text-bg-light border"><?= e($u['role'] === 'admin' ? 'owner / admin' : 'staff') ?></span></td>
            </tr>
          <?php endforeach ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif ?>
<?php include 'includes/footer.php'; ?>