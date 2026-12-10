<?php
require 'config/db.php';
need();
$isAdmin = ($_SESSION['u']['role'] ?? '') === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $a  = $_POST['a'] ?? '';
  $id = (int)($_POST['id'] ?? 0);
  try {
    if ($a === 'save') {
      $name = trim($_POST['name'] ?? '');
      $unit = trim($_POST['unit'] ?? '') ?: 'pc';
      $re   = max(0, (float)($_POST['reorder_level'] ?? 0));
      if ($name === '') {
        $_SESSION['err'] = 'Item name is required.';
      } elseif ($id) {
        q('UPDATE inventory SET name=?, unit=?, reorder_level=?, updated_at=CURRENT_TIMESTAMP WHERE id=?', [$name, $unit, $re, $id]);
      } else {
        $new = q('INSERT INTO inventory(name,unit,stock,reorder_level) VALUES(?,?,0,?) RETURNING id', [$name, $unit, $re])->fetchColumn();
        $st = max(0, (float)($_POST['stock'] ?? 0));
        if ($st > 0) q("CALL sp_adjust_stock(?::int, ?::numeric, 'restock'::varchar, ?::int)", [$new, $st, (int)$_SESSION['u']['id']]);
      }
    } elseif ($a === 'adjust') {
      $qty    = abs((float)($_POST['qty'] ?? 0));
      $reason = $_POST['reason'] ?? 'used';
      if ($qty <= 0 || !in_array($reason, ['restock', 'used', 'adjustment'], true)) {
        $_SESSION['err'] = 'Enter a quantity greater than zero.';
      } else {
        $change = $reason === 'restock' ? $qty : -$qty; // used/adjustment = bawas
        q('CALL sp_adjust_stock(?::int, ?::numeric, ?::varchar, ?::int)', [$id, $change, $reason, (int)$_SESSION['u']['id']]);
        flash('ok', 'Stock updated.');
      }
    } elseif ($a === 'del') {
      need('admin');
      q('DELETE FROM inventory WHERE id=?', [$id]);
    }
  } catch (PDOException $x) {
    $_SESSION['err'] = $x->getCode() === '23505' ? 'An item with that name already exists.'
      : ($x->getCode() === '23514' ? 'Not enough stock for that deduction.' : 'Could not save: ' . $x->getMessage());
  }
  header('Location: inventory.php');
  exit;
}

$rows = q('SELECT * FROM inventory ORDER BY name')->fetchAll();
$moves = q('SELECT m.*, i.name, i.unit, u.name staff FROM stock_movements m JOIN inventory i ON i.id=m.item_id LEFT JOIN users u ON u.id=m.created_by ORDER BY m.created_at DESC, m.id DESC LIMIT 10')->fetchAll();
$title = 'Inventory';
include 'includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0">Inventory</h1>
    <div class="page-sub">Detergent, softener and other supplies. Items at or below the reorder level are flagged.</div>
  </div>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#m"><i class="bi bi-plus-lg"></i> Add item</button>
</div>

<div class="card mb-4">
  <div class="table-responsive">
    <table class="table table-hover">
      <thead>
        <tr>
          <th>Item</th>
          <th class="text-end">Stock</th>
          <th class="text-end">Reorder level</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): $low = (float)$r['stock'] <= (float)$r['reorder_level']; ?>
          <tr>
            <td class="fw-semibold"><?= e($r['name']) ?></td>
            <td class="text-end"><?= (float)$r['stock'] ?> <?= e($r['unit']) ?></td>
            <td class="text-end"><?= (float)$r['reorder_level'] ?></td>
            <td><?= $low ? '<span class="badge text-bg-danger">Low stock</span>' : '<span class="badge text-bg-success">OK</span>' ?></td>
            <td class="text-end text-nowrap">
              <button class="btn btn-sm btn-outline-success me-1" data-bs-toggle="modal" data-bs-target="#adj" data-item="<?= (int)$r['id'] ?>" data-name="<?= e($r['name']) ?>"><i class="bi bi-arrow-down-up"></i> Stock</button>
              <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#m" data-row="<?= e(json_encode($r)) ?>"><i class="bi bi-pencil"></i> Edit</button>
              <?php if ($isAdmin): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Delete this item and its history?')"><?= csrf_field() ?><input type="hidden" name="a" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger" aria-label="Delete"><i class="bi bi-trash"></i></button></form>
              <?php endif ?>
            </td>
          </tr>
        <?php endforeach;
        if (!$rows) echo '<tr><td colspan="5" class="text-center text-muted py-4">No items yet.</td></tr>'; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-header">Recent stock movements</div>
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>When</th>
          <th>Item</th>
          <th>Reason</th>
          <th>By</th>
          <th class="text-end">Change</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($moves as $m): ?>
          <tr>
            <td><?= e(date('M j, g:i A', strtotime($m['created_at']))) ?></td>
            <td><?= e($m['name']) ?></td>
            <td><?= e(ucfirst($m['reason'])) ?></td>
            <td><?= e($m['staff'] ?? '-') ?></td>
            <td class="text-end fw-semibold <?= $m['qty_change'] > 0 ? 'text-success' : 'text-danger' ?>"><?= ($m['qty_change'] > 0 ? '+' : '') . (float)$m['qty_change'] . ' ' . e($m['unit']) ?></td>
          </tr>
        <?php endforeach;
        if (!$moves) echo '<tr><td colspan="5" class="text-center text-muted py-4">No movements yet.</td></tr>'; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="m" data-label="item" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h2 class="modal-title h5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="a" value="save"><input type="hidden" name="id" value="0">
        <label class="form-label">Item name</label><input name="name" class="form-control mb-3" maxlength="80" required>
        <div class="row g-2">
          <div class="col-4"><label class="form-label">Unit</label><input name="unit" class="form-control" value="pc" maxlength="15" required></div>
          <div class="col-4"><label class="form-label">Reorder level</label><input name="reorder_level" type="number" step="0.01" min="0" value="0" class="form-control"></div>
          <div class="col-4"><label class="form-label">Starting stock</label><input name="stock" type="number" step="0.01" min="0" value="0" class="form-control"></div>
        </div>
        <div class="form-text">Starting stock only applies to new items. Use the Stock button to restock or use items later.</div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save item</button></div>
    </form>
  </div>
</div>

<div class="modal fade" id="adj" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h2 class="modal-title h5">Update stock: <span id="adjName"></span></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="a" value="adjust"><input type="hidden" name="id" id="adjId" value="0">
        <label class="form-label">What happened?</label>
        <select name="reason" class="form-select mb-3">
          <option value="restock">Restock (add)</option>
          <option value="used">Used (deduct)</option>
          <option value="adjustment">Adjustment / damaged (deduct)</option>
        </select>
        <label class="form-label">Quantity</label><input name="qty" type="number" step="0.01" min="0.01" class="form-control" required>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Update stock</button></div>
    </form>
  </div>
</div>
<script>
  document.getElementById('adj').addEventListener('show.bs.modal', function(ev) {
    var b = ev.relatedTarget;
    document.getElementById('adjId').value = b.dataset.item;
    document.getElementById('adjName').textContent = b.dataset.name;
    this.querySelector('form').qty.value = '';
  });
</script>
<?php include 'includes/footer.php'; ?>