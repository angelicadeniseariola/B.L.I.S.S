<?php
require 'config/db.php';
need();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = (int)($_POST['id'] ?? 0);
  if (($_POST['a'] ?? '') === 'save') {
    $v = [trim($_POST['name'] ?? ''), trim($_POST['phone'] ?? ''), trim($_POST['address'] ?? '')];
    if ($v[0] === '') {
      $_SESSION['err'] = 'Customer name is required.';
    } else {
      $id ? q('UPDATE customers SET name=?, phone=?, address=? WHERE id=?', [...$v, $id])
        : q('INSERT INTO customers(name,phone,address) VALUES(?,?,?)', $v);
    }
  } elseif (($_POST['a'] ?? '') === 'del') {
    need('admin'); 
    try {
      q('DELETE FROM customers WHERE id=?', [$id]);
    } catch (PDOException $x) {
      $_SESSION['err'] = 'This customer still has orders and cannot be deleted.';
    }
  }
  header('Location: customers.php');
  exit;
}
$rows = q('SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id=c.id) AS order_count FROM customers c ORDER BY c.name')->fetchAll();
$isAdmin = ($_SESSION['u']['role'] ?? '') === 'admin';
$title = 'Customers';
include 'includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0">Customers</h1>
    <div class="page-sub">Directory of regular walk-in and delivery customers.</div>
  </div>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#m"><i class="bi bi-plus-lg"></i> Add customer</button>
</div>

<div class="card mb-3">
  <div class="card-body">
    <div class="input-ic" style="max-width:340px">
      <i class="bi bi-search"></i>
      <input class="form-control form-control-sm" data-filter="#custBody" placeholder="Search ref, name, phone, or address..." aria-label="Search customers">
    </div>
  </div>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th>Ref</th>
          <th>Name</th>
          <th>Phone</th>
          <th>Address</th>
          <th class="text-end">Orders</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody id="custBody">
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><span class="mono"><?= 'CUS-' . str_pad($r['id'], 4, '0', STR_PAD_LEFT) ?></span></td>
            <td class="fw-semibold"><a class="text-decoration-none" href="customer.php?id=<?= (int)$r['id'] ?>"><?= e($r['name']) ?></a></td>
            <td><?= e($r['phone']) ?></td>
            <td class="text-muted"><?= e($r['address']) ?></td>
            <td class="text-end"><?= (int)$r['order_count'] ?></td>
            <td class="text-end text-nowrap">
              <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#m" data-row="<?= e(json_encode($r)) ?>"><i class="bi bi-pencil"></i> Edit</button>
              <?php if ($isAdmin): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Delete this customer?')"><?= csrf_field() ?><input type="hidden" name="a" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger" aria-label="Delete"><i class="bi bi-trash"></i></button></form>
              <?php endif ?>
            </td>
          </tr>
        <?php endforeach;
        if (!$rows) echo '<tr><td colspan="6" class="text-center text-muted py-4">No customers yet. Add your first one.</td></tr>'; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="m" data-label="customer" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h2 class="modal-title h5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="a" value="save"><input type="hidden" name="id" value="0">
        <label class="form-label">Full name</label><input name="name" class="form-control mb-3" required>
        <label class="form-label">Phone</label><input name="phone" class="form-control mb-3">
        <label class="form-label">Address</label><input name="address" class="form-control">
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save customer</button></div>
    </form>
  </div>
</div>
<?php include 'includes/footer.php'; ?>