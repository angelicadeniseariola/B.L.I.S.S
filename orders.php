<?php
require 'config/db.php';
need();
$isAdmin = ($_SESSION['u']['role'] ?? '') === 'admin';
$METHODS = ['Cash', 'GCash', 'QRPh', 'Credit Card', 'Debit Card', 'Maya', 'Bank Transfer', 'Other'];

$hasFul = (bool)q("SELECT 1 FROM information_schema.columns WHERE table_name='orders' AND column_name='fulfillment'")->fetchColumn();

$f      = $_GET['status'] ?? '';
if ($f !== '' && !in_array($f, STATUS, true)) $f = '';
$unpaid = !empty($_GET['unpaid']);
$back   = 'orders.php' . ($f !== '' ? '?status=' . urlencode($f) : ($unpaid ? '?unpaid=1' : ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = (int)($_POST['id'] ?? 0);
  $a  = $_POST['a'] ?? '';
  $go = $back;

  if ($a === 'save') {
    $name   = trim($_POST['customer'] ?? '');
    $phone  = trim($_POST['phone'] ?? '');
    $svc    = (int)($_POST['service_id'] ?? 0);
    $qty    = max(0.1, (float)($_POST['qty'] ?? 1));
    $extra  = max(0, (float)($_POST['extra_charge'] ?? 0));
    $status = in_array($_POST['status'] ?? '', STATUS, true) ? $_POST['status'] : STATUS[0];
    $ful    = ($_POST['fulfillment'] ?? '') === 'delivery' ? 'delivery' : 'pickup';
    $payNow = max(0, round((float)($_POST['pay_now'] ?? 0), 2));
    $method = in_array($_POST['method'] ?? '', $METHODS, true) ? $_POST['method'] : 'Cash';

    if ($name === '' || !$svc) {
      $_SESSION['err'] = 'Enter the customer name and choose a service.';
    } else {
      try {
        $pdo->beginTransaction();
        $cid = q('SELECT id FROM customers WHERE lower(name)=lower(?) AND ' . nb('customers') . ' ORDER BY id LIMIT 1', [$name])->fetchColumn();
        if (!$cid) {
          $cid = q('CALL sp_create_customer(?::varchar, ?::varchar, NULL::varchar, NULL::int)', [$name, $phone])->fetchColumn();
        } elseif ($phone !== '') {
          $c = q('SELECT * FROM fn_get_customer(?::int)', [$cid])->fetch();
          if ((string)$c['phone'] === '') q('CALL sp_update_customer(?::int, ?::varchar, ?::varchar, ?::varchar)', [$cid, $c['name'], $phone, $c['address']]);
        }
        if ($id) {
          $old = q('SELECT status, extra_note FROM fn_get_order(?::int)', [$id])->fetch();
          q('CALL sp_update_order(?::int, ?::int, ?::numeric, ?::numeric, ?::varchar, ?::varchar, ?::int)', [$id, $svc, $qty, $extra, $old['extra_note'] ?? null, $ful, $cid]);
          $oid = $id;
          if ($old && $old['status'] !== $status) q('CALL sp_update_order_status(?::int, ?::varchar)', [$oid, $status]);
        } else {
          $oid = q('CALL sp_create_order(?::int, ?::int, ?::numeric, NULL::int, ?::varchar, ?::numeric)', [$cid, $svc, $qty, $ful, $extra])->fetchColumn();
          if ($status !== STATUS[0]) q('CALL sp_update_order_status(?::int, ?::varchar)', [$oid, $status]);
          $go = 'orders.php?new=' . $oid;
        }
        if ($payNow > 0) {
          $o   = q('SELECT total, paid FROM orders WHERE id=?', [$oid])->fetch();
          $bal = (float)$o['total'] - (float)$o['paid'];
          $amt = min($payNow, $bal);
          if ($amt > 0) {
            q('CALL sp_record_payment(?::int, ?::numeric, ?::varchar, ?::int, ?::varchar)', [$oid, $amt, $method, (int)$_SESSION['u']['id'], $amt < $bal - 0.005 ? 'deposit' : 'payment']);
          }
        }
        $pdo->commit();
        if ($id) flash('ok', 'Order updated.');
      } catch (PDOException $x) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['err'] = 'Could not save the order: ' . pg_msg($x, 'database error.');
        $go = $back;
      }
    }
  } elseif ($a === 'status') {
    if (in_array($_POST['status'] ?? '', STATUS, true)) {
      try {
        q('CALL sp_update_order_status(?::int, ?::varchar)', [$id, $_POST['status']]);
      } catch (PDOException $x) {
        $_SESSION['err'] = pg_msg($x, 'Could not update the status.');
      }
    }
  } elseif ($a === 'pay') {
    $amt    = round((float)($_POST['amount'] ?? 0), 2);
    $method = in_array($_POST['method'] ?? '', $METHODS, true) ? $_POST['method'] : 'Cash';
    $o = q('SELECT total, paid FROM orders WHERE id=?', [$id])->fetch();
    if (!$o) {
      $_SESSION['err'] = 'Order not found.';
    } elseif ($amt <= 0) {
      $_SESSION['err'] = 'Enter an amount greater than zero.';
    } else {
      $bal = (float)$o['total'] - (float)$o['paid'];
      try {
        q('CALL sp_record_payment(?::int, ?::numeric, ?::varchar, ?::int, ?::varchar)', [$id, $amt, $method, (int)$_SESSION['u']['id'], $amt < $bal - 0.005 ? 'deposit' : 'payment']);
        flash('ok', 'Payment of ' . money($amt) . ' recorded.');
      } catch (PDOException $x) {
        $_SESSION['err'] = pg_msg($x, 'Could not record the payment.');
      }
    }
  } elseif ($a === 'del') {
    need('admin');
    try {
      q('CALL sp_delete_order(?::int)', [$id]);
    } catch (PDOException $x) {
      $_SESSION['err'] = pg_msg($x, 'Could not delete this order.');
    }
  }
  header('Location: ' . $go);
  exit;
}

$where = [nb('o')];
$par   = [];
if ($f !== '') {
  $where[] = 'o.status=?';
  $par[] = $f;
}
if ($unpaid) $where[] = 'o.total - o.paid > 0';
$rows = q('SELECT o.*, c.name customer, c.phone, s.name service, s.unit FROM orders o JOIN customers c ON c.id=o.customer_id JOIN services s ON s.id=o.service_id '
  . ($where ? 'WHERE ' . implode(' AND ', $where) . ' ' : '') . 'ORDER BY o.id DESC LIMIT 300', $par)->fetchAll();
$customers = q('SELECT name FROM customers WHERE ' . nb('customers') . ' ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
$services  = q('SELECT id, name FROM services ORDER BY name')->fetchAll();
$newOrder  = !empty($_GET['new']) ? q('SELECT id, ref FROM orders WHERE id=?', [(int)$_GET['new']])->fetch() : null;
$title = 'Orders';
include 'includes/header.php';
?>
<style>
  @media (min-width: 992px) {
    .card .table-responsive {
      overflow: visible
    }
  }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0">Laundry orders</h1>
    <div class="page-sub">Add an order, take payment, and move it to the next step.</div>
  </div>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#m"><i class="bi bi-plus-lg"></i> New order</button>
</div>

<?php if ($newOrder): ?>
  <div class="alert alert-success d-flex flex-wrap align-items-center justify-content-between gap-2">
    <span>Order <strong><?= e($newOrder['ref']) ?></strong> saved.</span>
    <a class="btn btn-sm btn-success" href="stub.php?id=<?= (int)$newOrder['id'] ?>" target="_blank"><i class="bi bi-printer"></i> Print claim stub</a>
  </div>
<?php endif ?>

<div class="card mb-3">
  <div class="card-body d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <div class="input-ic flex-grow-1" style="max-width:340px">
      <i class="bi bi-search"></i>
      <input class="form-control form-control-sm" data-filter="#ordBody" placeholder="Search by ref, customer, or service..." aria-label="Search orders">
    </div>
    <div class="d-flex flex-wrap gap-1">
      <a class="chip<?= $f === '' && !$unpaid ? ' on' : '' ?>" href="orders.php">All</a>
      <?php foreach (STATUS as $st): ?>
        <a class="chip<?= $f === $st ? ' on' : '' ?>" href="orders.php?status=<?= urlencode($st) ?>"><?= e($st) ?></a>
      <?php endforeach ?>
      <a class="chip<?= $unpaid ? ' on' : '' ?>" href="orders.php?unpaid=1">Unpaid</a>
    </div>
  </div>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th>Ref</th>
          <th>Customer</th>
          <th>Service</th>
          <th class="text-end">Total</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody id="ordBody">
        <?php foreach ($rows as $r):
          $ful  = $r['fulfillment'] ?? 'pickup';
          $bal  = (float)$r['total'] - (float)$r['paid'];
          $idx  = array_search($r['status'], STATUS);
          $next = ($idx !== false && isset(STATUS[$idx + 1])) ? STATUS[$idx + 1] : null;
        ?>
          <tr>
            <td><a class="text-decoration-none" href="track.php?ref=<?= urlencode($r['ref']) ?>" target="_blank"><span class="mono"><?= e($r['ref']) ?></span></a>
              <?php if ($ful === 'delivery'): ?><i class="bi bi-truck text-muted ms-1" title="Delivery"></i><?php endif ?></td>
            <td class="fw-semibold"><?= e($r['customer']) ?></td>
            <td><?= e($r['service']) ?> <span class="text-muted">&times; <?= (float)$r['qty'] ?> <?= e($r['unit']) ?></span></td>
            <td class="text-end"><?= money($r['total']) ?>
              <?php if ($bal > 0.005 && $r['paid'] > 0): ?><div class="page-sub">balance <?= money($bal) ?></div><?php endif ?></td>
            <td><?= badge($r['status'], $ful) ?></td>
            <td class="text-end text-nowrap">
              <?php if ($bal > 0.005): ?>
                <button class="btn btn-sm btn-success me-1" data-bs-toggle="modal" data-bs-target="#pay"
                  data-id="<?= (int)$r['id'] ?>" data-ref="<?= e($r['ref']) ?>" data-customer="<?= e($r['customer']) ?>" data-balance="<?= e(number_format($bal, 2, '.', '')) ?>">
                  <i class="bi bi-cash-coin"></i> Pay <?= money($bal) ?></button>
              <?php else: ?>
                <span class="badge text-bg-light border text-success me-1"><i class="bi bi-check2"></i> Paid</span>
              <?php endif ?>
              <?php if ($next): ?>
                <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="a" value="status"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="status" value="<?= e($next) ?>">
                  <button class="btn btn-sm btn-primary me-1" title="Move to the next step"><?= e(status_label($next, $ful)) ?> <i class="bi bi-arrow-right"></i></button>
                </form>
              <?php endif ?>
              <div class="dropdown d-inline">
                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" aria-label="More actions" aria-expanded="false"><i class="bi bi-three-dots-vertical"></i></button>
                <ul class="dropdown-menu dropdown-menu-end">
                  <li><button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#m" data-row="<?= e(json_encode($r)) ?>"><i class="bi bi-pencil me-2"></i>Edit order</button></li>
                  <li><a class="dropdown-item" href="stub.php?id=<?= (int)$r['id'] ?>" target="_blank"><i class="bi bi-qr-code me-2"></i>Claim stub</a></li>
                  <li><a class="dropdown-item" href="track.php?ref=<?= urlencode($r['ref']) ?>" target="_blank"><i class="bi bi-clock-history me-2"></i>Track page</a></li>
                  <?php if ($isAdmin): ?>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                      <form method="post" onsubmit="return confirm('Delete this order?')"><?= csrf_field() ?><input type="hidden" name="a" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                        <button class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Delete</button>
                      </form>
                    </li>
                  <?php endif ?>
                </ul>
              </div>
            </td>
          </tr>
        <?php endforeach;
        if (!$rows) echo '<tr><td colspan="6" class="text-center text-muted py-4">No orders here yet.</td></tr>'; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- New / edit order -->
<div class="modal fade" id="m" data-label="order" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content" autocomplete="off">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h2 class="modal-title h5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="a" value="save"><input type="hidden" name="id" value="0">
        <div class="row g-2 mb-3">
          <div class="col-sm-7">
            <label class="form-label" for="cname">Customer name</label>
            <input id="cname" name="customer" list="custList" class="form-control" maxlength="80" placeholder="Type a name" required>
            <datalist id="custList"><?php foreach ($customers as $cn) echo '<option value="' . e($cn) . '">'; ?></datalist>
          </div>
          <div class="col-sm-5">
            <label class="form-label" for="cphone">Phone <span class="text-muted fw-normal">(optional)</span></label>
            <input id="cphone" name="phone" class="form-control" maxlength="30">
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-sm-8">
            <label class="form-label">Service</label>
            <select name="service_id" class="form-select" required><?php foreach ($services as $s) echo '<option value="' . (int)$s['id'] . '">' . e($s['name']) . '</option>'; ?></select>
          </div>
          <div class="col-sm-4">
            <label class="form-label">Quantity</label>
            <input name="qty" type="number" step="0.1" min="0.1" value="1" class="form-control" required>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <?php if ($hasFul): ?>
            <div class="col-sm-6">
              <label class="form-label">Pick-up or delivery</label>
              <select name="fulfillment" class="form-select">
                <option value="pickup">Customer picks up</option>
                <option value="delivery">We deliver</option>
              </select>
            </div>
          <?php endif ?>
          <div class="col-sm-<?= $hasFul ? '6' : '12' ?>">
            <label class="form-label">Status</label>
            <select name="status" class="form-select"><?php foreach (STATUS as $s) echo '<option>' . e($s) . '</option>'; ?></select>
          </div>
        </div>
        <div class="row g-2">
          <div class="col-sm-4">
            <label class="form-label">Extra charge</label>
            <input name="extra_charge" type="number" step="0.01" min="0" value="0" class="form-control">
          </div>
          <div class="col-sm-4">
            <label class="form-label">Pay now <span class="text-muted fw-normal">(optional)</span></label>
            <input name="pay_now" type="number" step="0.01" min="0" value="0" class="form-control">
          </div>
          <div class="col-sm-4">
            <label class="form-label">Method</label>
            <select name="method" class="form-select"><?php foreach ($METHODS as $mm) echo '<option>' . e($mm) . '</option>'; ?></select>
          </div>
        </div>
        <div class="form-text mt-2">The price is calculated automatically. A new name is saved as a new customer.</div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save order</button></div>
    </form>
  </div>
</div>

<!-- Pay -->
<div class="modal fade" id="pay" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h2 class="modal-title h5">Take payment</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="a" value="pay"><input type="hidden" name="id" value="0">
        <div class="page-sub mb-2" id="payWho"></div>
        <label class="form-label" for="payAmt">Amount (&#8369;)</label>
        <input id="payAmt" name="amount" type="number" step="0.01" min="0.01" class="form-control form-control-lg mb-3" required>
        <label class="form-label">Method</label>
        <select name="method" class="form-select"><?php foreach ($METHODS as $mm) echo '<option>' . e($mm) . '</option>'; ?></select>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Save payment</button></div>
    </form>
  </div>
</div>

<script>
  window.addEventListener('load', function() {
    var pay = document.getElementById('pay');
    pay.addEventListener('show.bs.modal', function(ev) {
      var b = ev.relatedTarget,
        f = pay.querySelector('form');
      f.elements['id'].value = b.dataset.id;
      f.elements['amount'].value = b.dataset.balance;
      f.elements['amount'].max = b.dataset.balance;
      document.getElementById('payWho').textContent = b.dataset.ref + ' · ' + b.dataset.customer + ' · balance ₱' + b.dataset.balance;
    });
    pay.addEventListener('shown.bs.modal', function() {
      var a = document.getElementById('payAmt');
      a.focus();
      a.select();
    });
    if (location.search.indexOf('add=1') > -1) bootstrap.Modal.getOrCreateInstance(document.getElementById('m')).show();
  });
</script>
<?php include 'includes/footer.php'; ?>