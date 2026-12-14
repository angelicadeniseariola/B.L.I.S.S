<?php
require 'config/db.php';
need();
$isAdmin = ($_SESSION['u']['role'] ?? '') === 'admin';

$count    = q('SELECT * FROM fn_orders_by_status()')->fetchAll(PDO::FETCH_KEY_PAIR);
$due      = (float)q('SELECT fn_unpaid_total()')->fetchColumn();
$recent   = q('SELECT * FROM fn_search_orders(NULL, NULL, FALSE, 5, 0)')->fetchAll();
$lowStock = array_slice(q('SELECT * FROM fn_list_inventory(TRUE)')->fetchAll(), 0, 5);
$flagged  = array_slice(array_filter(q('SELECT * FROM fn_unclaimed_orders()')->fetchAll(), fn($r) => $r['flagged']), 0, 5);

$rv       = q('SELECT * FROM fn_review_summary()')->fetch();
$latestRv = q('SELECT * FROM fn_latest_reviews(4)')->fetchAll();

$open  = array_sum($count) - (int)($count['Claimed'] ?? 0);
$ready = (int)($count['Ready for Pickup'] ?? 0);

$sales = $methods = null;
if ($isAdmin) {
  $sales   = q('SELECT * FROM fn_sales_summary()')->fetch();
  $methods = q('SELECT * FROM fn_sales_by_method(?::date, ?::date)', [date('Y-m-01'), date('Y-m-d')])->fetchAll();
}

$stats = [
  ['bi-basket',   '#e3f1fb', '#1b6ca8', 'Open orders',      $open,         'orders.php'],
  ['bi-box-seam', '#dcf7f3', '#0b8a7d', 'Ready / out for delivery', $ready, 'orders.php?status=' . urlencode('Ready for Pickup')],
  ['bi-receipt',  '#ffeadb', '#c2570c', 'Unpaid balance',   money($due),   'orders.php?unpaid=1'],
];
$title = 'Dashboard';
include 'includes/header.php';
?>
<div class="hero row align-items-center g-3 mb-4 mx-0 p-4">
  <div class="col-md-6">
    <div class="small opacity-75"><?= date('l, F j, Y') ?></div>
    <h1 class="h3 fw-bold mt-1">Hello, <?= e(explode(' ', $_SESSION['u']['name'])[0]) ?></h1>
    <p class="mb-3 small">You currently have <strong><?= $open ?></strong> active order<?= $open === 1 ? '' : 's' ?> and <strong><?= $ready ?></strong> ready for pickup or delivery.</p>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-accent" href="orders.php?add=1"><i class="bi bi-plus-lg"></i> New order</a>
      <a class="btn btn-glass" href="orders.php">All orders</a>
      <a class="btn btn-glass" href="track.php">Track order</a>
    </div>
  </div>
  <div class="col-md-6"><img class="hero-img img-fluid" alt="Washing machine with laundry and soap bubbles" src="assets/image/hero.png?v=2"></div>
</div>

<div class="row g-3 mb-4">
  <?php foreach ($stats as [$ic, $bg, $fg, $label, $val, $href]): ?>
    <div class="col-12 col-sm-4">
      <a href="<?= e($href) ?>" class="text-decoration-none text-reset">
        <div class="card h-100">
          <div class="card-body d-flex align-items-center gap-3">
            <div class="sico" style="background:<?= $bg ?>;color:<?= $fg ?>"><i class="bi <?= $ic ?>"></i></div>
            <div>
              <div class="page-sub"><?= e($label) ?></div>
              <div class="fs-4 fw-bold"><?= e($val) ?></div>
            </div>
          </div>
        </div>
      </a>
    </div>
  <?php endforeach ?>
</div>

<?php if ($isAdmin): ?>
  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span>Sales summary</span>
      <a class="small fw-normal" href="reports.php">Full reports, print &amp; CSV <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="card-body">
      <div class="row g-3">
        <?php foreach ([['Today', $sales['today']], ['This week', $sales['week']], ['This month', $sales['month']]] as [$k, $v]): ?>
          <div class="col-4">
            <div class="detail">
              <div class="k"><?= e($k) ?></div>
              <div class="v fs-5"><?= money($v) ?></div>
            </div>
          </div>
        <?php endforeach ?>
      </div>
      <?php if ($methods): ?>
        <div class="page-sub mt-3 mb-1">This month by payment method</div>
        <div class="d-flex flex-wrap gap-2">
          <?php foreach ($methods as $m): ?>
            <span class="badge text-bg-light border fw-semibold"><?= e($m['method']) ?> &middot; <?= money($m['total']) ?></span>
          <?php endforeach ?>
        </div>
      <?php endif ?>
    </div>
  </div>
<?php endif ?>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between"><span>Order pipeline</span><span class="page-sub fw-normal">Click a stage to see its orders</span></div>
      <div class="card-body">
        <div class="row g-2">
          <?php foreach (STATUS as $i => $s): ?>
            <div class="col-6 col-sm-4 col-md-2">
              <a class="tile" href="orders.php?status=<?= urlencode($s) ?>">
                <div class="n"><?= (int)($count[$s] ?? 0) ?></div>
                <div class="l text-truncate"><?= e($s) ?></div>
                <span class="sdot" style="background:<?= SCOLOR[$i] ?>"></span>
              </a>
            </div>
          <?php endforeach ?>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header d-flex justify-content-between"><span>Recent orders</span><a class="small" href="orders.php">View all</a></div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead>
            <tr>
              <th>Reference</th>
              <th>Customer</th>
              <th>Status</th>
              <th class="text-end">Balance</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recent as $r): ?>
              <tr>
                <td><a href="track.php?ref=<?= urlencode($r['ref']) ?>" class="text-decoration-none"><span class="mono"><?= e($r['ref']) ?></span></a></td>
                <td><?= e($r['customer']) ?></td>
                <td><?= badge($r['status']) ?></td>
                <td class="text-end fw-semibold"><?= money($r['total'] - $r['paid']) ?></td>
              </tr>
            <?php endforeach;
            if (!$recent) echo '<tr><td colspan="4" class="text-center text-muted py-4">No orders yet.</td></tr>'; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card">
      <div class="card-body">
        <div class="fw-semibold mb-3">Needs attention</div>
        <?php foreach ($flagged as $r): ?>
          <div class="info-row"><i class="bi bi-hourglass-split text-warning"></i>
            <span><a href="track.php?ref=<?= urlencode($r['ref']) ?>"><?= e($r['ref']) ?></a> (<?= e($r['customer']) ?>) unclaimed for <?= (int)$r['days_waiting'] ?> days</span>
          </div>
        <?php endforeach ?>
        <?php foreach ($lowStock as $r): ?>
          <div class="info-row"><i class="bi bi-exclamation-triangle text-danger"></i>
            <span><a href="manage.php#inventory"><?= e($r['name']) ?></a>: only <?= (float)$r['stock'] ?> <?= e($r['unit']) ?> left</span>
          </div>
        <?php endforeach ?>
        <?php if (!$flagged && !$lowStock): ?>
          <div class="info-row mb-0"><i class="bi bi-check-circle text-success"></i><span>All clear: no unclaimed laundry or low stock.</span></div>
        <?php endif ?>
      </div>
    </div>

    <div class="card mt-4">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div class="fw-semibold">Customer reviews</div>
          <?php if ($rv['n']): ?>
            <div class="text-end">
              <span class="fw-bold fs-5"><?= e($rv['avg_rating']) ?></span> <?= stars($rv['avg_rating']) ?>
              <div class="page-sub"><?= (int)$rv['n'] ?> review<?= (int)$rv['n'] === 1 ? '' : 's' ?></div>
            </div>
          <?php endif ?>
        </div>
        <?php foreach ($latestRv as $r): ?>
          <div class="mb-3 pb-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center gap-2">
              <span class="fw-semibold small"><?= e(mask_name($r['customer'])) ?></span><?= stars($r['rating']) ?>
            </div>
            <div class="page-sub"><a href="track.php?ref=<?= urlencode($r['ref']) ?>"><?= e($r['ref']) ?></a> &middot; <?= e(date('M j, Y', strtotime($r['created_at']))) ?></div>
            <?php if ($r['comment']): ?><div class="small mt-1">&ldquo;<?= e($r['comment']) ?>&rdquo;</div><?php endif ?>
          </div>
        <?php endforeach;
        if (!$latestRv) echo '<div class="text-muted small">No reviews yet. Customers can rate an order once it is claimed or delivered.</div>'; ?>
      </div>
    </div>
  </div>
</div>
<?php include 'includes/footer.php'; ?>