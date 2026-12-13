<?php
// track.php = order tracking (public). Staff / admin also see a list of all ongoing orders.
require 'config/db.php';

$isStaff = !empty($_SESSION['u']);
$ref     = trim((string)($_GET['ref'] ?? ''));

$order = null;
if ($ref !== '') {
  $order = q('SELECT o.*, c.name customer, c.phone, s.name service, s.unit
                FROM orders o
                JOIN customers c ON c.id = o.customer_id
                JOIN services s ON s.id = o.service_id
               WHERE upper(o.ref) = upper(?)', [$ref])->fetch();
}

// staff / admin: all orders that are not yet claimed
$active = [];
if ($isStaff) {
  $active = q("SELECT o.ref, o.status, o.fulfillment, o.created_at, c.name customer, s.name service
                 FROM orders o
                 JOIN customers c ON c.id = o.customer_id
                 JOIN services s ON s.id = o.service_id
                WHERE o.status <> 'Claimed' AND " . nb('o') . '
                ORDER BY o.id DESC LIMIT 300')->fetchAll();
}

$title = 'Track Order';
include 'includes/header.php';
?>
<div class="mb-3">
  <h1 class="h4 fw-bold mb-0">Track order</h1>
  <div class="page-sub">Enter the reference number on your claim stub.</div>
</div>

<div class="card mb-4">
  <div class="card-body">
    <form method="get" action="track.php" class="d-flex gap-2" style="max-width:460px">
      <input name="ref" class="form-control" value="<?= e($ref) ?>" placeholder="Reference number" aria-label="Reference number" required>
      <button class="btn btn-primary text-nowrap"><i class="bi bi-search"></i> Track</button>
    </form>
  </div>
</div>

<?php if ($ref !== '' && !$order): ?>
  <div class="alert alert-warning">No order found for <strong><?= e($ref) ?></strong>. Please check the reference number.</div>
<?php endif ?>

<?php if ($order):
  $ful = $order['fulfillment'] ?? 'pickup';
  $now = array_search($order['status'], STATUS);
  $bal = (float)$order['total'] - (float)$order['paid'];
?>
  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span class="mono"><?= e($order['ref']) ?></span>
      <?= badge($order['status'], $ful) ?>
    </div>
    <div class="card-body">
      <div class="row g-3 mb-3">
        <?php if ($isStaff): ?>
          <div class="col-sm-4"><div class="page-sub">Customer</div><div class="fw-semibold"><?= e($order['customer']) ?></div><div class="page-sub"><?= e($order['phone']) ?></div></div>
        <?php endif ?>
        <div class="col-sm-4"><div class="page-sub">Service</div><div class="fw-semibold"><?= e($order['service']) ?></div><div class="page-sub"><?= (float)$order['qty'] ?> <?= e($order['unit']) ?> &middot; <?= $ful === 'delivery' ? 'Delivery' : 'Pick-up' ?></div></div>
        <div class="col-sm-4"><div class="page-sub">Balance</div><div class="fw-semibold"><?= $bal > 0.005 ? money($bal) : 'Paid' ?></div><div class="page-sub">Total <?= money($order['total']) ?></div></div>
      </div>

      <ul class="list-group">
        <?php foreach (STATUS as $i => $s): ?>
          <li class="list-group-item d-flex align-items-center gap-2<?= $i === $now ? ' fw-bold' : '' ?><?= $i > $now ? ' text-muted' : '' ?>">
            <i class="bi <?= $i < $now ? 'bi-check-circle-fill text-success' : ($i === $now ? 'bi-record-circle-fill text-primary' : 'bi-circle') ?>"></i>
            <?= e(status_label($s, $ful)) ?>
            <?php if ($i === $now): ?><span class="page-sub ms-auto">Current</span><?php endif ?>
          </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
<?php endif ?>

<?php if ($isStaff): ?>
  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span>Ongoing orders (<?= count($active) ?>)</span>
      <input class="form-control form-control-sm" style="max-width:260px" data-filter="#trkBody" placeholder="Search ref, customer, status..." aria-label="Search ongoing orders">
    </div>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead><tr><th>Ref</th><th>Customer</th><th>Service</th><th>Status</th><th></th></tr></thead>
        <tbody id="trkBody">
          <?php foreach ($active as $r): ?>
            <tr>
              <td><span class="mono"><?= e($r['ref']) ?></span><div class="page-sub"><?= e(date('M j, g:i A', strtotime($r['created_at']))) ?></div></td>
              <td><?= e($r['customer']) ?></td>
              <td><?= e($r['service']) ?></td>
              <td><?= badge($r['status'], $r['fulfillment'] ?? 'pickup') ?></td>
              <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="track.php?ref=<?= urlencode($r['ref']) ?>">Track</a></td>
            </tr>
          <?php endforeach;
          if (!$active) echo '<tr><td colspan="5" class="text-center text-muted py-4">No ongoing orders.</td></tr>'; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif ?>
<?php include 'includes/footer.php'; ?>