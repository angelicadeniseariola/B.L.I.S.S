<?php
require 'config/db.php';
require_once 'includes/payment.php';

$isStaff = !empty($_SESSION['u']);
$isCust  = !$isStaff && !empty($_SESSION['c']);
$isGuest = !$isStaff && !$isCust;
$cid     = $isCust ? (int)$_SESSION['c']['customer_id'] : 0;
$ref     = $isGuest ? '' : trim((string)($_GET['ref'] ?? ''));   
$code    = trim((string)($_GET['t'] ?? ''));                     

const GUEST_NOT_FOUND = 'We could not find an order with those details. Please check and try again.';
const GUEST_TOO_MANY  = 'Too many attempts. Please wait a few minutes and try again.';

function rate_hit(string $bucket, int $max, int $window): bool
{
  $ip   = $_SERVER['REMOTE_ADDR'] ?? '0';
  $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bliss_rl_' . hash('sha256', $bucket . '|' . $ip);
  $fh   = @fopen($file, 'c+');
  if (!$fh) {
    error_log('BLISS rate limiter: cannot open ' . $file);
    return true;
  }
  $now = time();
  flock($fh, LOCK_EX);
  $hits = array_values(array_filter(
    array_map('intval', explode(',', (string)stream_get_contents($fh))),
    fn($t) => $t > $now - $window
  ));
  $ok = count($hits) < $max;
  if ($ok) $hits[] = $now;
  ftruncate($fh, 0);
  rewind($fh);
  fwrite($fh, implode(',', $hits));
  flock($fh, LOCK_UN);
  fclose($fh);
  return $ok;
}

function stepper($status, $ful)
{
  $now  = array_search($status, STATUS);
  $last = count(STATUS) - 1;
  $h = '<ul class="stepper">';
  foreach (STATUS as $i => $s) {
    $done = $i < $now || $now === $last;
    $cls  = $done ? 'done' : ($i === $now ? 'now' : '');
    $h .= '<li class="' . $cls . '"><span class="dot">' . ($done ? '<i class="bi bi-check-lg"></i>' : $i + 1) . '</span><span>' . e(status_label($s, $ful)) . '</span></li>';
  }
  return $h . '</ul>';
}

$order    = null;
$guestErr = '';

if ($isGuest) {
  if ($code !== '') {
    if (!rate_hit('code', 30, 300)) {
      http_response_code(429);
      $guestErr = GUEST_TOO_MANY;
    } else {
      if (preg_match('/^[a-f0-9]{20}$/', $code)) {
        $r = q('SELECT fn_ref_by_code(?::varchar)', [$code])->fetchColumn();
        if ($r) $order = q('SELECT * FROM fn_order_by_ref(?, ?::int)', [$r, null])->fetch() ?: null;
      }
      if (!$order) $guestErr = GUEST_NOT_FOUND;
    }
  } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $gref   = trim((string)($_POST['ref'] ?? ''));
    $digits = preg_replace('/\D/', '', (string)($_POST['p'] ?? ''));
    if (!rate_hit('lookup', 8, 600)) {
      http_response_code(429);
      $guestErr = GUEST_TOO_MANY;
    } else {
      if (preg_match('/^[A-Za-z0-9-]{3,20}$/', $gref) && preg_match('/^\d{4}$/', $digits)) {
        $row = q('SELECT * FROM fn_order_by_ref(?, ?::int)', [$gref, null])->fetch();
        if ($row) {
          $phone = preg_replace('/\D/', '', (string)($row['phone'] ?? ''));
          if (strlen($phone) >= 4 && hash_equals(substr($phone, -4), $digits)) $order = $row;
        }
      }
      if (!$order) $guestErr = GUEST_NOT_FOUND;   
    }
  }
} else {
  /* ---- STAFF / CUSTOMER ---- */
  if ($code !== '' && preg_match('/^[a-f0-9]{20}$/', $code)) {   
    $r = q('SELECT fn_ref_by_code(?::varchar)', [$code])->fetchColumn();
    if ($r) $ref = (string)$r;
  }
  if ($ref !== '') {
    $order = q('SELECT * FROM fn_order_by_ref(?, ?::int)', [$ref, $isCust ? $cid : null])->fetch() ?: null;
  }
}

$myOrders = $events = [];
$reviewed = false;
$tab = ($_GET['tab'] ?? '') === 'done' ? 'done' : 'active';
if ($isCust) {
  if ($order) {
    $events   = q('SELECT * FROM fn_order_notifications(?::int, ?::int)', [$order['id'], $cid])->fetchAll();
    $reviewed = in_array($order['id'], array_column(q('SELECT * FROM fn_customer_reviews(?::int)', [$cid])->fetchAll(), 'order_id'));
  } else {
    $myOrders = q('SELECT * FROM fn_customer_orders(?::int)', [$cid])->fetchAll();
  }
}
$nActive = count(array_filter($myOrders, fn($r) => $r['status'] !== 'Claimed'));
$nDone   = count($myOrders) - $nActive;
$shown   = array_filter($myOrders, fn($r) => ($r['status'] === 'Claimed') === ($tab === 'done'));

$active = [];
$nOpen  = 0;
if ($isStaff) {
  $active = q('SELECT * FROM fn_open_orders(100)')->fetchAll();
  foreach (q('SELECT * FROM fn_orders_by_status()')->fetchAll() as $r) if ($r['status'] !== 'Claimed') $nOpen += $r['orders_count'];
}

$title = $isCust ? 'My Orders Tracking' : 'Track Order';
include 'includes/header.php';
?>

<?php if ($isCust): ?>
  <style>
    .order-card { transition: transform .15s, border-color .15s, box-shadow .15s }
    .order-card:hover { transform: translateY(-2px); border-color: var(--blue) }
    .stepper .dot i { font-size: .95rem }
    .tl { list-style: none; margin: 0; padding: 0 }
    .tl li { position: relative; padding: 0 0 1.1rem 1.6rem }
    .tl li::before { content: ""; position: absolute; left: 4px; top: .35rem; width: 10px; height: 10px; border-radius: 50%; background: #c9d6e0 }
    .tl li::after { content: ""; position: absolute; left: 8px; top: 1.1rem; bottom: -.1rem; width: 2px; background: #e1eaf1 }
    .tl li:last-child::after { display: none }
    .tl li.first::before { background: var(--aqua); box-shadow: 0 0 0 4px rgba(46, 196, 182, .25) }
  </style>

  <?php if ($order): ?>

    <?php
      $ful = $order['fulfillment'] ?? 'pickup';
      $bal = (float)$order['total'] - (float)$order['paid'];
    ?>
    <a class="btn btn-sm btn-light mb-3" href="track.php"><i class="bi bi-arrow-left"></i> All my orders</a>
    <a class="btn btn-sm btn-outline-primary mb-3" href="stub.php?id=<?= (int)$order['id'] ?>"><i class="bi bi-qr-code"></i> View claim stub</a>

    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span class="mono"><?= e($order['ref']) ?></span>
        <?= badge($order['status'], $ful) ?>
      </div>
      <div class="card-body">
        <div class="py-2 mb-3"><?= stepper($order['status'], $ful) ?></div>
        <div class="row g-3">
          <div class="col-sm-4"><div class="detail"><div class="k">Service</div><div class="v"><?= e($order['service']) ?></div><div class="page-sub"><?= (float)$order['qty'] ?> <?= e($order['unit']) ?></div></div></div>
          <div class="col-sm-4"><div class="detail"><div class="k"><?= $ful === 'delivery' ? 'Delivery' : 'Pick-up' ?></div><div class="v"><?= e(status_label($order['status'], $ful)) ?></div><div class="page-sub">Placed <?= e(date('M j, Y', strtotime($order['created_at']))) ?></div></div></div>
          <div class="col-sm-4"><div class="detail"><div class="k">Pay by</div><div class="v"><?= ($order['pay_pref'] ?? 'cash') === 'online' ? 'Online' : 'Cash' ?></div><div class="page-sub">Total <?= money($order['total']) ?></div></div></div>
        </div>
      </div>
    </div>

    <?php $pi = pay_info($order); ?>
    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span>Payment</span>
        <span class="badge text-bg-<?= e($pi['cls']) ?>"><?= e($pi['label']) ?></span>
      </div>
      <div class="card-body">
        <p class="mb-3"><?= e($pi['text']) ?></p>
        <?php if ((float)($order['delivery_fee'] ?? 0) > 0): ?><p class="page-sub">Total includes <?= money($order['delivery_fee']) ?> delivery fee.</p><?php endif ?>
        <?php if ($pi['bal'] > 0 && ($order['pay_pref'] ?? '') === 'online'): ?><a class="btn btn-success mb-3" href="pay.php?id=<?= (int)$order['id'] ?>">Pay now</a><?php endif ?>
        <div class="row g-3">
          <div class="col-4"><div class="detail"><div class="k">Total</div><div class="v"><?= money($order['total']) ?></div></div></div>
          <div class="col-4"><div class="detail"><div class="k">Paid</div><div class="v"><?= money($order['paid']) ?></div></div></div>
          <div class="col-4"><div class="detail"><div class="k">Balance</div><div class="v <?= $pi['bal'] > 0 ? 'text-danger' : 'text-success' ?>"><?= $pi['bal'] > 0 ? money($pi['bal']) : 'Paid' ?></div></div></div>
        </div>
      </div>
    </div>

    <?php if ($order['status'] === 'Claimed' && !$reviewed): ?>
      <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-star"></i> You received this order. How was it?</span>
        <a class="btn btn-sm btn-accent" href="account.php#orders">Rate our service</a>
      </div>
    <?php endif ?>

    <div class="card">
      <div class="card-header">Order updates</div>
      <div class="card-body">
        <ul class="tl">
          <?php foreach ($events as $i => $ev): ?>
            <li<?= $i === 0 ? ' class="first"' : '' ?>>
              <div class="<?= $i === 0 ? 'fw-bold ' : '' ?>small"><?= e($ev['message']) ?></div>
              <div class="page-sub"><?= e(date('M j, Y · g:i A', strtotime($ev['created_at']))) ?></div>
            </li>
          <?php endforeach ?>
          <li<?= !$events ? ' class="first"' : '' ?>>
            <div class="<?= !$events ? 'fw-bold ' : '' ?>small">Order placed. We have your laundry details.</div>
            <div class="page-sub"><?= e(date('M j, Y · g:i A', strtotime($order['created_at']))) ?></div>
          </li>
        </ul>
      </div>
    </div>

  <?php else: ?>
    <div class="mb-3">
      <h1 class="h4 fw-bold mb-0">Track my orders</h1>
      <div class="page-sub">See where your laundry is right now.</div>
    </div>

    <?php if ($ref !== ''): ?>
      <div class="alert alert-warning">We could not find <strong><?= e($ref) ?></strong> in your account.</div>
    <?php endif ?>

    <ul class="nav nav-pills gap-1 mb-3">
      <li class="nav-item"><a class="nav-link<?= $tab === 'active' ? ' active' : '' ?>" href="track.php">In progress <span class="badge text-bg-light ms-1"><?= $nActive ?></span></a></li>
      <li class="nav-item"><a class="nav-link<?= $tab === 'done' ? ' active' : '' ?>" href="track.php?tab=done">Completed <span class="badge text-bg-light ms-1"><?= $nDone ?></span></a></li>
    </ul>
    <style>
      .nav-pills .nav-link { color: var(--ink); font-weight: 600; border-radius: 999px }
      .nav-pills .nav-link.active { background: var(--blue); color: #fff }
    </style>

    <?php foreach ($shown as $r): $ful = $r['fulfillment'] ?? 'pickup'; ?>
      <a class="card order-card d-block text-decoration-none text-reset mb-3" href="track.php?ref=<?= urlencode($r['ref']) ?>">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
            <div>
              <span class="mono"><?= e($r['ref']) ?></span>
              <div class="fw-semibold mt-1"><?= e($r['service']) ?> <span class="text-muted fw-normal">&times; <?= (float)$r['qty'] ?> <?= e($r['unit']) ?></span></div>
              <div class="page-sub"><?= $ful === 'delivery' ? 'Delivery' : 'Pick-up' ?> &middot; Placed <?= e(date('M j, Y', strtotime($r['created_at']))) ?></div>
            </div>
            <?= badge($r['status'], $ful) ?>
          </div>
          <?= stepper($r['status'], $ful) ?>
          <?php $pi = pay_info($r); ?>
          <div class="d-flex justify-content-between align-items-center gap-2 mt-3 pt-3 border-top small">
            <span><i class="bi bi-wallet2 text-primary"></i> <span class="badge text-bg-<?= e($pi['cls']) ?>"><?= e($pi['label']) ?></span>
              <?php if ($pi['bal'] > 0): ?><span class="page-sub ms-1">Balance <?= money($pi['bal']) ?> &middot; <?= e($pi['short']) ?></span><?php endif ?></span>
          </div>
          <div class="d-flex justify-content-between align-items-center gap-2 mt-2 small">
            <span><i class="bi bi-clock-history text-primary"></i>
              <?= e($r['last_msg'] ?: 'Order placed. We have your laundry details.') ?></span>
            <span class="page-sub text-nowrap d-none d-sm-inline"><?= e(date('M j, g:i A', strtotime($r['last_at'] ?: $r['created_at']))) ?></span>
          </div>
        </div>
      </a>
    <?php endforeach;
    if (!$shown): ?>
      <div class="card"><div class="card-body text-center text-muted py-5">
        <?= $tab === 'done' ? 'No completed orders yet.' : 'You have no orders in progress.' ?>
        <div class="mt-3"><a class="btn btn-primary" href="account.php#new"><i class="bi bi-plus-lg"></i> Book an order</a></div>
      </div></div>
    <?php endif ?>
  <?php endif ?>

<?php elseif ($isStaff): ?>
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
          <div class="col-sm-4"><div class="page-sub">Customer</div><div class="fw-semibold"><?= e($order['customer']) ?></div><div class="page-sub"><?= e($order['phone']) ?></div></div>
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

  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span>Ongoing orders (<?= $nOpen ?>)<?php if ($nOpen > count($active)): ?> <span class="page-sub fw-normal">showing latest <?= count($active) ?></span><?php endif ?></span>
      <input class="form-control form-control-sm" style="max-width:260px" data-filter="#trkBody" placeholder="Filter this list..." aria-label="Search ongoing orders">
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

<?php else: /* ---------------- GUEST ---------------- */ ?>
  <div class="mb-3">
    <h1 class="h4 fw-bold mb-0">Track order</h1>
    <div class="page-sub">Scan the QR on your claim stub, or enter your reference number and the last 4 digits of your mobile number.</div>
  </div>

  <?php if ($guestErr): ?>
    <div class="alert alert-warning"><?= e($guestErr) ?></div>
  <?php endif ?>

  <?php if ($order):
    $ful = $order['fulfillment'] ?? 'pickup';
  ?>
    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span class="mono"><?= e($order['ref']) ?></span>
        <?= badge($order['status'], $ful) ?>
      </div>
      <div class="card-body">
        <div class="py-2 mb-3"><?= stepper($order['status'], $ful) ?></div>
        <div class="row g-3">
          <div class="col-sm-6"><div class="page-sub">Service</div><div class="fw-semibold"><?= e($order['service']) ?></div></div>
          <div class="col-sm-6"><div class="page-sub"><?= $ful === 'delivery' ? 'Delivery' : 'Pick-up' ?></div><div class="fw-semibold"><?= e(status_label($order['status'], $ful)) ?></div></div>
        </div>
      </div>
    </div>
    <div class="alert alert-info small">
      Want to see your payment details? <a href="auth.php">Log in</a> to your customer account.
    </div>
  <?php else: ?>
    <div class="card mb-4">
      <div class="card-body">
        <form method="post" action="track.php" class="row g-2 align-items-end" style="max-width:560px" autocomplete="off">
          <?= csrf_field() ?>
          <div class="col-sm-5">
            <label class="form-label" for="gref">Reference number</label>
            <input id="gref" name="ref" class="form-control" maxlength="20" placeholder="BLS-0001" value="<?= e((string)($_POST['ref'] ?? $_GET['ref'] ?? '')) ?>" required>
          </div>
          <div class="col-sm-4">
            <label class="form-label" for="gp">Last 4 digits of phone</label>
            <input id="gp" name="p" class="form-control" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" placeholder="0000" required>
          </div>
          <div class="col-sm-3 d-grid">
            <button class="btn btn-primary"><i class="bi bi-search"></i> Track</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif ?>
<?php endif ?>
<?php include 'includes/footer.php'; ?>