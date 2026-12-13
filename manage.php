<?php
require 'config/db.php';
need();
$isAdmin = ($_SESSION['u']['role'] ?? '') === 'admin';
$uid     = (int)$_SESSION['u']['id'];

/* ================================================================ POST */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $sec = $_POST['sec'] ?? 'customers';
  $a   = $_POST['a'] ?? '';
  $id  = (int)($_POST['id'] ?? 0);
  $p   = fn($k) => trim($_POST[$k] ?? '');

  try {
    /* ---------- CUSTOMERS ---------- */
    if ($sec === 'customers') {
      if ($a === 'save') {
        $id ? q('CALL sp_update_customer(?::int, ?::varchar, ?::varchar, ?::varchar)', [$id, $p('name'), $p('phone'), $p('address')])
            : q('CALL sp_create_customer(?::varchar, ?::varchar, ?::varchar, NULL::int)', [$p('name'), $p('phone'), $p('address')]);
        flash('ok', 'Customer saved.');
      } elseif ($a === 'del') {
        need('admin');
        q('CALL sp_delete_customer(?::int)', [$id]);
        flash('ok', 'Customer deleted.');
      }

    /* ---------- SERVICES (admin only) ---------- */
    } elseif ($sec === 'services') {
      need('admin');
      if ($a === 'save') {
        $unit  = in_array($p('unit'), ['load', 'pc', 'kg'], true) ? $p('unit') : 'load';
        $price = max(0, (float)($_POST['price'] ?? 0));
        $id ? q('CALL sp_update_service(?::int, ?::varchar, ?::varchar, ?::numeric, ?::varchar)', [$id, $p('name'), $p('category'), $price, $unit])
            : q('CALL sp_create_service(?::varchar, ?::varchar, ?::numeric, ?::varchar, NULL::int)', [$p('name'), $p('category'), $price, $unit]);
        flash('ok', 'Service saved.');
      } elseif ($a === 'del') {
        q('CALL sp_delete_service(?::int)', [$id]);
        flash('ok', 'Service deleted.');
      }

    /* ---------- INVENTORY ---------- */
    } elseif ($sec === 'inventory') {
      if ($a === 'save') {
        $unit = $p('unit') ?: 'pc';
        $re   = max(0, (float)($_POST['reorder_level'] ?? 0));
        $id ? q('CALL sp_update_inventory_item(?::int, ?::varchar, ?::varchar, ?::numeric)', [$id, $p('name'), $unit, $re])
            : q('CALL sp_create_inventory_item(?::varchar, ?::varchar, ?::numeric, ?::numeric, NULL::int)', [$p('name'), $unit, max(0, (float)($_POST['stock'] ?? 0)), $re]);
        flash('ok', 'Item saved.');
      } elseif ($a === 'adjust') {
        $qty    = abs((float)($_POST['qty'] ?? 0));
        $reason = $_POST['reason'] ?? 'used';
        if ($qty <= 0 || !in_array($reason, ['restock', 'used', 'adjustment'], true)) {
          $_SESSION['err'] = 'Enter a quantity greater than zero.';
        } else {
          $change = $reason === 'restock' ? $qty : -$qty;   // used / adjustment = bawas
          q('CALL sp_adjust_stock(?::int, ?::numeric, ?::varchar, ?::int)', [$id, $change, $reason, $uid]);
          flash('ok', 'Stock updated.');
        }
      } elseif ($a === 'del') {
        need('admin');
        q('CALL sp_delete_inventory_item(?::int)', [$id]);
        flash('ok', 'Item deleted.');
      }
    }
  } catch (PDOException $x) {
    $_SESSION['err'] = pg_msg($x, 'Could not save.');   // text ng RAISE EXCEPTION galing sa procedure
  }
  header('Location: manage.php#' . ($sec === 'services' || $sec === 'inventory' ? $sec : 'customers'));
  exit;
}

/* ================================================================ GET */
$s     = trim($_GET['s'] ?? '');
$pg    = max(1, (int)($_GET['p'] ?? 1));
$lim   = 25;
$custs = q('SELECT * FROM fn_list_customers(?::text, ?::int, ?::int)', [$s, $lim + 1, ($pg - 1) * $lim])->fetchAll();
$more  = count($custs) > $lim;
$custs = array_slice($custs, 0, $lim);

$svcs  = $isAdmin ? q('SELECT * FROM fn_list_services()')->fetchAll() : [];

$items = q('SELECT * FROM fn_list_inventory()')->fetchAll();
$moves = q('SELECT m.*, i.name, i.unit, u.name staff FROM stock_movements m
              JOIN inventory i ON i.id = m.item_id LEFT JOIN users u ON u.id = m.created_by
             ORDER BY m.created_at DESC, m.id DESC LIMIT 10')->fetchAll();

$title = 'Manage';
include 'includes/header.php';
?>
<style>
  .nav-pills .nav-link { color: var(--ink); font-weight: 600; border-radius: 999px; }
  .nav-pills .nav-link.active { background: var(--blue); color: #fff; }
</style>

<div class="mb-3">
  <h1 class="h4 fw-bold mb-0">Manage</h1>
  <div class="page-sub">Customers, services and inventory in one place.</div>
</div>

<ul class="nav nav-pills gap-1 mb-4" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#customers" type="button" role="tab"><i class="bi bi-people"></i> Customers</button></li>
  <?php if ($isAdmin): ?>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#services" type="button" role="tab"><i class="bi bi-tags"></i> Services &amp; prices</button></li>
  <?php endif ?>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#inventory" type="button" role="tab"><i class="bi bi-box-seam"></i> Inventory</button></li>
</ul>

<div class="tab-content">

  <!-- ============================================================ CUSTOMERS -->
  <div class="tab-pane fade show active" id="customers" role="tabpanel">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div class="page-sub">Directory of regular walk-in and delivery customers.</div>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#mc"><i class="bi bi-plus-lg"></i> Add customer</button>
    </div>

    <form class="card mb-3" method="get" action="manage.php#customers">
      <div class="card-body">
        <div class="input-ic" style="max-width:340px">
          <i class="bi bi-search"></i>
          <input class="form-control form-control-sm" name="s" value="<?= e($s) ?>" placeholder="Search name or phone... (Enter)" aria-label="Search customers">
        </div>
      </div>
    </form>

    <div class="card">
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr><th>Ref</th><th>Name</th><th>Phone</th><th>Address</th><th class="text-end">Orders</th><th class="text-end">Actions</th></tr>
          </thead>
          <tbody>
            <?php foreach ($custs as $r): ?>
              <tr>
                <td><span class="mono"><?= 'CUS-' . str_pad($r['id'], 4, '0', STR_PAD_LEFT) ?></span></td>
                <td class="fw-semibold"><?= e($r['name']) ?></td>
                <td><?= e($r['phone']) ?></td>
                <td class="text-muted"><?= e($r['address']) ?></td>
                <td class="text-end"><?= (int)$r['order_count'] ?></td>
                <td class="text-end text-nowrap">
                  <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#mc" data-row="<?= e(json_encode($r)) ?>"><i class="bi bi-pencil"></i> Edit</button>
                  <?php if ($isAdmin): ?>
                    <form method="post" class="d-inline" onsubmit="return confirm('Delete this customer?')">
                      <?= csrf_field() ?><input type="hidden" name="sec" value="customers"><input type="hidden" name="a" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button class="btn btn-sm btn-outline-danger" aria-label="Delete"><i class="bi bi-trash"></i></button>
                    </form>
                  <?php endif ?>
                </td>
              </tr>
            <?php endforeach;
            if (!$custs) echo '<tr><td colspan="6" class="text-center text-muted py-4">No customers found.</td></tr>'; ?>
          </tbody>
        </table>
      </div>
      <?php if ($pg > 1 || $more): $qs = 's=' . urlencode($s) . '&p='; ?>
        <div class="card-body d-flex justify-content-between align-items-center">
          <a class="btn btn-sm btn-outline-secondary <?= $pg > 1 ? '' : 'disabled' ?>" href="manage.php?<?= $qs . ($pg - 1) ?>#customers">&laquo; Prev</a>
          <span class="page-sub">Page <?= $pg ?></span>
          <a class="btn btn-sm btn-outline-secondary <?= $more ? '' : 'disabled' ?>" href="manage.php?<?= $qs . ($pg + 1) ?>#customers">Next &raquo;</a>
        </div>
      <?php endif ?>
    </div>
  </div>

  <!-- ============================================================ SERVICES -->
  <?php if ($isAdmin): ?>
    <div class="tab-pane fade" id="services" role="tabpanel">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div class="page-sub">Configure service rates per load, piece, or kilogram.</div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ms"><i class="bi bi-plus-lg"></i> Add service</button>
      </div>

      <div class="card">
        <div class="table-responsive">
          <table class="table table-hover mb-0">
            <thead><tr><th>Service</th><th>Category</th><th class="text-end">Rate</th><th>Unit</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
              <?php foreach ($svcs as $r): ?>
                <tr>
                  <td class="fw-semibold"><?= e($r['name']) ?></td>
                  <td class="text-muted"><?= e($r['category']) ?></td>
                  <td class="text-end fw-bold"><?= money($r['price']) ?></td>
                  <td class="text-muted">per <?= e($r['unit']) ?></td>
                  <td class="text-end text-nowrap">
                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#ms" data-row="<?= e(json_encode($r)) ?>"><i class="bi bi-pencil"></i> Edit</button>
                    <form method="post" class="d-inline" onsubmit="return confirm('Delete this service?')">
                      <?= csrf_field() ?><input type="hidden" name="sec" value="services"><input type="hidden" name="a" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button class="btn btn-sm btn-outline-danger" aria-label="Delete"><i class="bi bi-trash"></i></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach;
              if (!$svcs) echo '<tr><td colspan="5" class="text-center text-muted py-4">No services yet.</td></tr>'; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  <?php endif ?>

  <!-- ============================================================ INVENTORY -->
  <div class="tab-pane fade" id="inventory" role="tabpanel">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div class="page-sub">Detergent, softener and other supplies. Items at or below the reorder level are flagged.</div>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#mi"><i class="bi bi-plus-lg"></i> Add item</button>
    </div>

    <div class="card mb-4">
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead><tr><th>Item</th><th class="text-end">Stock</th><th class="text-end">Reorder level</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
          <tbody>
            <?php foreach ($items as $r): $low = (float)$r['stock'] <= (float)$r['reorder_level']; ?>
              <tr>
                <td class="fw-semibold"><?= e($r['name']) ?></td>
                <td class="text-end"><?= (float)$r['stock'] ?> <?= e($r['unit']) ?></td>
                <td class="text-end"><?= (float)$r['reorder_level'] ?></td>
                <td><?= $low ? '<span class="badge text-bg-danger">Low stock</span>' : '<span class="badge text-bg-success">OK</span>' ?></td>
                <td class="text-end text-nowrap">
                  <button class="btn btn-sm btn-outline-success me-1" data-bs-toggle="modal" data-bs-target="#adj" data-item="<?= (int)$r['id'] ?>" data-name="<?= e($r['name']) ?>"><i class="bi bi-arrow-down-up"></i> Stock</button>
                  <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#mi" data-row="<?= e(json_encode($r)) ?>"><i class="bi bi-pencil"></i> Edit</button>
                  <?php if ($isAdmin): ?>
                    <form method="post" class="d-inline" onsubmit="return confirm('Delete this item and its history?')">
                      <?= csrf_field() ?><input type="hidden" name="sec" value="inventory"><input type="hidden" name="a" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button class="btn btn-sm btn-outline-danger" aria-label="Delete"><i class="bi bi-trash"></i></button>
                    </form>
                  <?php endif ?>
                </td>
              </tr>
            <?php endforeach;
            if (!$items) echo '<tr><td colspan="5" class="text-center text-muted py-4">No items yet.</td></tr>'; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card">
      <div class="card-header">Recent stock movements</div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead><tr><th>When</th><th>Item</th><th>Reason</th><th>By</th><th class="text-end">Change</th></tr></thead>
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
  </div>
</div>

<!-- ================================================================ MODALS -->

<!-- customer -->
<div class="modal fade" id="mc" data-label="customer" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h2 class="modal-title h5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <input type="hidden" name="sec" value="customers"><input type="hidden" name="a" value="save"><input type="hidden" name="id" value="0">
        <label class="form-label">Full name</label><input name="name" class="form-control mb-3" required>
        <label class="form-label">Phone</label><input name="phone" class="form-control mb-3">
        <label class="form-label">Address</label><input name="address" class="form-control">
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save customer</button></div>
    </form>
  </div>
</div>

<!-- service -->
<?php if ($isAdmin): ?>
  <div class="modal fade" id="ms" data-label="service" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" class="modal-content">
        <?= csrf_field() ?>
        <div class="modal-header"><h2 class="modal-title h5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
          <input type="hidden" name="sec" value="services"><input type="hidden" name="a" value="save"><input type="hidden" name="id" value="0">
          <label class="form-label">Service name</label><input name="name" class="form-control mb-3" required>
          <label class="form-label">Category</label><input name="category" class="form-control mb-3" value="Laundry" list="cats">
          <datalist id="cats"><option value="Laundry"><option value="Dry Cleaning"></datalist>
          <div class="row g-2">
            <div class="col-6"><label class="form-label">Rate (&#8369;)</label><input name="price" type="number" step="0.01" min="0" class="form-control" required></div>
            <div class="col-6"><label class="form-label">Priced per</label>
              <select name="unit" class="form-select"><option value="load">Load</option><option value="pc">Piece</option><option value="kg">Kilogram</option></select>
            </div>
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save service</button></div>
      </form>
    </div>
  </div>
<?php endif ?>

<!-- inventory item -->
<div class="modal fade" id="mi" data-label="item" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h2 class="modal-title h5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <input type="hidden" name="sec" value="inventory"><input type="hidden" name="a" value="save"><input type="hidden" name="id" value="0">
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

<!-- stock in / out -->
<div class="modal fade" id="adj" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header"><h2 class="modal-title h5">Update stock: <span id="adjName"></span></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <input type="hidden" name="sec" value="inventory"><input type="hidden" name="a" value="adjust"><input type="hidden" name="id" id="adjId" value="0">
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
  // stock modal
  document.getElementById('adj').addEventListener('show.bs.modal', function(ev) {
    var b = ev.relatedTarget;
    document.getElementById('adjId').value = b.dataset.item;
    document.getElementById('adjName').textContent = b.dataset.name;
    this.querySelector('form').qty.value = '';
  });

  document.addEventListener('DOMContentLoaded', function() {
    var h = location.hash.replace('#', '');
    var btn = h && document.querySelector('[data-bs-target="#' + h + '"][data-bs-toggle="pill"]');
    if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
    document.querySelectorAll('[data-bs-toggle="pill"]').forEach(function(t) {
      t.addEventListener('shown.bs.tab', function() {
        history.replaceState(null, '', t.dataset.bsTarget);
      });
    });
  });
</script>
<script>
  // nav links like manage.php#inventory switch the tab
  window.addEventListener('hashchange', function() {
    var h = location.hash.replace('#', '');
    var b = h && document.querySelector('[data-bs-target="#' + h + '"][data-bs-toggle="pill"]');
    if (b) bootstrap.Tab.getOrCreateInstance(b).show();
  });
</script>
<?php include 'includes/footer.php'; ?>