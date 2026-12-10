<?php
require 'config/db.php';
need('admin'); 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = (int)($_POST['id'] ?? 0);
  if (($_POST['a'] ?? '') === 'save') {
    $unit = in_array($_POST['unit'] ?? '', ['load', 'pc', 'kg'], true) ? $_POST['unit'] : 'load';
    $v = [trim($_POST['name'] ?? ''), $unit, max(0, (float)($_POST['price'] ?? 0))];
    if ($v[0] === '') {
      $_SESSION['err'] = 'Service name is required.';
    } else {
      $id ? q('UPDATE services SET name=?, unit=?, price=? WHERE id=?', [...$v, $id])
        : q('INSERT INTO services(name,unit,price) VALUES(?,?,?)', $v);
    }
  } elseif (($_POST['a'] ?? '') === 'del') {
    try {
      q('DELETE FROM services WHERE id=?', [$id]);
    } catch (PDOException $x) {
      $_SESSION['err'] = 'This service is used by existing orders and cannot be deleted.';
    }
  }
  header('Location: services.php');
  exit;
}
$rows = q('SELECT * FROM services ORDER BY id')->fetchAll();
$title = 'Services';
include 'includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0">Laundry services &amp; pricing</h1>
    <div class="page-sub">Configure service rates per load, piece, or kilogram.</div>
  </div>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#m"><i class="bi bi-plus-lg"></i> Add service</button>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th>Service</th>
          <th class="text-end">Rate</th>
          <th>Unit</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="fw-semibold"><?= e($r['name']) ?></td>
            <td class="text-end fw-bold"><?= money($r['price']) ?></td>
            <td class="text-muted">per <?= e($r['unit']) ?></td>
            <td class="text-end text-nowrap">
              <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#m" data-row="<?= e(json_encode($r)) ?>"><i class="bi bi-pencil"></i> Edit</button>
              <form method="post" class="d-inline" onsubmit="return confirm('Delete this service?')"><?= csrf_field() ?><input type="hidden" name="a" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger" aria-label="Delete"><i class="bi bi-trash"></i></button></form>
            </td>
          </tr>
        <?php endforeach;
        if (!$rows) echo '<tr><td colspan="4" class="text-center text-muted py-4">No services yet.</td></tr>'; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="m" data-label="service" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h2 class="modal-title h5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="a" value="save"><input type="hidden" name="id" value="0">
        <label class="form-label">Service name</label><input name="name" class="form-control mb-3" required>
        <div class="row g-2">
          <div class="col-6"><label class="form-label">Rate (&#8369;)</label><input name="price" type="number" step="0.01" min="0" class="form-control" required></div>
          <div class="col-6"><label class="form-label">Priced per</label>
            <select name="unit" class="form-select">
              <option value="load">Load</option>
              <option value="pc">Piece</option>
              <option value="kg">Kilogram</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save service</button></div>
    </form>
  </div>
</div>
<?php include 'includes/footer.php'; ?>