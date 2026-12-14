<?php
require 'config/db.php';
require_once 'includes/payment.php';
require_once 'includes/delivery.php';

if (empty($_SESSION['c'])) {
  header('Location: ' . (!empty($_SESSION['u']) ? 'dashboard.php' : 'auth.php'));
  exit;
}
$cid   = (int)$_SESSION['c']['customer_id'];
$first = explode(' ', $_SESSION['c']['name'])[0];

// ---- rate a received order ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['a'] ?? '') === 'review') {
  $oid = (int)($_POST['order_id'] ?? 0);
  $rt  = (int)($_POST['rating'] ?? 0);
  $cm  = mb_substr(trim($_POST['comment'] ?? ''), 0, 500);
  try {
    q('CALL sp_submit_review(?::int, ?::int, ?::int, ?::varchar)', [$oid, $cid, $rt, $cm]);   // checks: your order, already received, not yet reviewed
    flash('ok', 'Thank you for your review!');
  } catch (PDOException $x) {
    $_SESSION['err'] = pg_msg($x, 'Could not save your review. Please try again.');
  }
  header('Location: account.php#orders');
  exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['a'] ?? '') === 'order') {
  $sid = (int)($_POST['service_id'] ?? 0);
  $qty = (float)($_POST['qty'] ?? 0);
  $ful = ($_POST['fulfillment'] ?? '') === 'delivery' ? 'delivery' : 'pickup';
  $pp  = ($_POST['pay_pref'] ?? '') === 'online' ? 'online' : 'cash';
  $unit = array_column(q('SELECT * FROM fn_list_services()')->fetchAll(), 'unit', 'id')[$sid] ?? false;
  $area = (string)($_POST['area'] ?? '');
  $go   = 'account.php';
  if ($unit === false || $qty <= 0 || $qty > 100) {
    $_SESSION['err'] = 'Choose a service and enter a valid quantity.';
  } elseif ($ful === 'delivery' && !isset(DELIVERY_AREAS[$area])) {
    $_SESSION['err'] = 'Choose your delivery area.';
  } else {
    try {
      $same = $ful === 'delivery' && !empty($_POST['same_day']);
      $fee = $ful === 'delivery' ? delivery_fee($area, $qty, $unit, $same) : 0.0;   
      $oid = q('CALL sp_create_order(?::int, ?::int, ?::numeric, NULL::int, ?::varchar, ?::numeric)', [$cid, $sid, $qty, $ful, $fee])->fetchColumn();
      if ($ful === 'delivery') {
        try {
          q('CALL sp_set_delivery(?::int, ?::int, ?::varchar, ?::numeric, ?::int::boolean)', [$oid, $cid, $area, $fee, (int)$same]);
        } catch (PDOException $x) {
          error_log('BLISS delivery: ' . $x->getMessage());
        }
      }
      try {   
        q('CALL sp_set_payment_pref(?::int, ?::int, ?::varchar)', [$oid, $cid, $pp]);
      } catch (PDOException $x) {
        error_log('BLISS pay_pref: ' . $x->getMessage());   
      }
      $ord = q('SELECT * FROM fn_get_order(?::int)', [$oid])->fetch();
      if (($ord['pay_pref'] ?? '') === 'online') $go = 'pay.php?id=' . (int)$oid;
      flash('ok', 'Order placed! Your reference number is ' . $ord['ref'] . '. Please bring your laundry to the shop' . ($ful === 'delivery' ? ' or wait for our rider.' : '.') . ' ' . pay_info($ord)['text']);
    } catch (PDOException $x) {
      $_SESSION['err'] = 'Could not place the order. Please try again.';
    }
  }
  header('Location: ' . $go);
  exit;
}

$orders = q('SELECT * FROM fn_customer_orders(?::int)', [$cid])->fetchAll();
$services = q('SELECT * FROM fn_list_services()')->fetchAll();
$reviews  = q('SELECT * FROM fn_customer_reviews(?::int)', [$cid])->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);   

$active = $ready = 0; $due = $spent = 0.0; $byStatus = array_fill_keys(STATUS, 0);
foreach ($orders as $o) {
  $byStatus[$o['status']] = ($byStatus[$o['status']] ?? 0) + 1;
  if ($o['status'] !== 'Claimed') $active++;
  if ($o['status'] === 'Ready for Pickup') $ready++;
  $due   += $o['total'] - $o['paid'];
  $spent += $o['paid'];
}
$readyOrders = array_filter($orders, fn($o) => $o['status'] === 'Ready for Pickup');

$mrows = q('SELECT * FROM fn_customer_monthly(?::int)', [$cid])->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$labels = $cnt = $amt = [];
for ($i = 5; $i >= 0; $i--) {
  $t = strtotime("first day of -$i month");
  $k = date('Y-m', $t);
  $labels[] = date('M', $t);
  $cnt[]    = (int)($mrows[$k]['n'] ?? 0);
  $amt[]    = (float)($mrows[$k]['amt'] ?? 0);
}

$flash = $_SESSION['flash'] ?? []; unset($_SESSION['flash']);
$err = $_SESSION['err'] ?? ''; unset($_SESSION['err']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#0b2e49">
  <title>My Account - B.L.I.S.S.</title>
  <link rel="icon" type="image/png" href="assets/image/logo.png">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .sbadge{color:#fff}
    .chart-box{position:relative;height:240px}
    .rate{position:relative;display:inline-flex;flex-direction:row-reverse;gap:.2rem;font-size:2rem}
    .rate input{position:absolute;left:0;bottom:0;width:1px;height:1px;opacity:0}
    .rate label{cursor:pointer;color:#c9d6e0;line-height:1;transition:color .15s}
    .rate label:hover,.rate label:hover~label,.rate input:checked~label{color:#f5a623}
    .rate input:focus-visible+label{outline:3px solid rgba(46,196,182,.6);outline-offset:2px;border-radius:6px}
  </style>
</head>

<body class="d-flex flex-column min-vh-100">
  <?php include 'includes/customer_nav.php'; ?>

  <main class="container py-4 flex-grow-1">
    <?php if ($err): ?><div class="alert alert-danger alert-dismissible fade show"><?= e($err) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div><?php endif ?>
    <?php foreach ($flash as $k => $m): ?><div class="alert alert-<?= $k === 'ok' ? 'success' : 'warning' ?> alert-dismissible fade show"><?= e($m) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div><?php endforeach ?>

    <!-- hero -->
    <div class="hero row align-items-center g-3 mb-4 mx-0 p-4">
      <div class="col-md-7">
        <div class="small opacity-75"><?= date('l, F j, Y') ?></div>
        <h1 class="h3 fw-bold mt-1">Hello, <?= e($first) ?></h1>
        <?php if ($readyOrders): ?>
          <p class="mb-3 small"><i class="bi bi-bell-fill"></i> Good news! <strong><?= e(implode(', ', array_column($readyOrders, 'ref'))) ?></strong> <?= count($readyOrders) === 1 ? 'is' : 'are' ?> ready. Pick-up hours: 7:00 AM to 7:00 PM.</p>
        <?php else: ?>
          <p class="mb-3 small">You have <strong><?= $active ?></strong> active order<?= $active === 1 ? '' : 's' ?>. We'll let you know here once your laundry is ready.</p>
        <?php endif ?>
        <a class="btn btn-accent" href="#new"><i class="bi bi-plus-lg"></i> New order</a>
      </div>
      <div class="col-md-5"><img class="hero-img img-fluid" alt="Washing machine with laundry and soap bubbles" src="assets/image/hero.png?v=2"></div>
    </div>

    <!-- stats -->
    <div class="row g-3 mb-4">
      <?php foreach ([
        ['bi-basket', '#e3f1fb', '#1b6ca8', 'Active orders', $active],
        ['bi-box-seam', '#dcf7f3', '#0b8a7d', 'Ready for pick-up / delivery', $ready],
        ['bi-receipt', '#ffeadb', '#c2570c', 'Balance to pay', money($due)],
        ['bi-wallet2', '#ece6fb', '#6b4fc4', 'Total paid so far', money($spent)],
      ] as [$ic, $bg, $fg, $label, $val]): ?>
        <div class="col-6 col-lg-3">
          <div class="card h-100"><div class="card-body d-flex align-items-center gap-3">
            <div class="sico" style="background:<?= $bg ?>;color:<?= $fg ?>"><i class="bi <?= $ic ?>"></i></div>
            <div><div class="page-sub"><?= e($label) ?></div><div class="fs-5 fw-bold"><?= e($val) ?></div></div>
          </div></div>
        </div>
      <?php endforeach ?>
    </div>

    <!-- graphs -->
    <div class="row g-4 mb-4">
      <div class="col-lg-7">
        <div class="card h-100">
          <div class="card-header">My laundry activity <span class="page-sub fw-normal">(last 6 months)</span></div>
          <div class="card-body"><div class="chart-box"><canvas id="chMonth" aria-label="Orders and amount per month"></canvas></div></div>
        </div>
      </div>
      <div class="col-lg-5">
        <div class="card h-100">
          <div class="card-header">Orders by status</div>
          <div class="card-body">
            <?php if ($orders): ?><div class="chart-box"><canvas id="chStatus" aria-label="Orders by status"></canvas></div>
            <?php else: ?><div class="text-center text-muted py-5">No orders yet. Your chart will show up here.</div><?php endif ?>
          </div>
        </div>
      </div>
    </div>

    <div class="row g-4">
      <!-- orders -->
      <div class="col-lg-8" id="orders">
        <div class="card">
          <div class="card-header">My orders</div>
          <div class="table-responsive">
            <table class="table table-hover">
              <thead><tr><th>Reference</th><th>Service</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Balance</th><th></th></tr></thead>
              <tbody>
                <?php foreach ($orders as $o): $bal = $o['total'] - $o['paid']; $pi = pay_info($o); ?>
                  <tr>
                    <td><span class="mono"><?= e($o['ref']) ?></span><div class="page-sub"><?= e(date('M j, Y', strtotime($o['created_at']))) ?></div></td>
                    <td><?= e($o['service']) ?><div class="page-sub"><?= (float)$o['qty'] ?> <?= e($o['unit']) ?> &middot; <?= $o['fulfillment'] === 'delivery' ? 'Delivery' : 'Pick-up' ?></div></td>
                    <td><?= badge($o['status'], $o['fulfillment']) ?></td>
                    <td class="text-end"><?= money($o['total']) ?></td>
                    <td class="text-end">
                      <div class="fw-semibold <?= $bal > 0.005 ? 'text-danger' : 'text-success' ?>"><?= $bal > 0.005 ? money($bal) : 'Paid' ?></div>
                      <?php if ($bal > 0.005): ?><div class="page-sub"><?= e($pi['short']) ?></div><?php endif ?>
                    </td>
                    <td class="text-end text-nowrap">
                      <?php if ($o['status'] === 'Claimed'): $rv = $reviews[$o['id']] ?? null; ?>
                        <?php if ($rv): ?>
                          <span class="me-1" title="<?= e($rv['comment'] ?: 'Your review') ?>"><?= stars($rv['rating']) ?></span>
                        <?php else: ?>
                          <button type="button" class="btn btn-sm btn-accent me-1" data-bs-toggle="modal" data-bs-target="#rate"
                            data-id="<?= (int)$o['id'] ?>" data-ref="<?= e($o['ref']) ?>" data-service="<?= e($o['service']) ?>"><i class="bi bi-star"></i> Rate</button>
                        <?php endif ?>
                      <?php endif ?>
                      <?php if ($bal > 0.005 && ($o['pay_pref'] ?? '') === 'online'): ?>
                        <a class="btn btn-sm btn-success me-1" href="pay.php?id=<?= (int)$o['id'] ?>">Pay now</a>
                      <?php endif ?>
                      <a class="btn btn-sm btn-outline-primary" href="track.php?ref=<?= urlencode($o['ref']) ?>">Track</a>
                    </td>
                  </tr>
                <?php endforeach;
                if (!$orders) echo '<tr><td colspan="6" class="text-center text-muted py-4">No orders yet. Book your first one on the right.</td></tr>'; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- new order -->
      <div class="col-lg-4" id="new">
        <div class="card">
          <div class="card-header">Book a new order</div>
          <div class="card-body">
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="a" value="order">
              <label class="form-label" for="svc">Service</label>
              <select id="svc" name="service_id" class="form-select mb-3" required>
                <option value="" data-price="0" data-unit="">Choose a service...</option>
                <?php foreach ($services as $s): ?>
                  <option value="<?= (int)$s['id'] ?>" data-price="<?= (float)$s['price'] ?>" data-unit="<?= e($s['unit']) ?>"><?= e($s['name']) ?> (<?= money($s['price']) ?> / <?= e($s['unit']) ?>)</option>
                <?php endforeach ?>
              </select>

              <label class="form-label" for="qty">Quantity <span id="unitHint" class="text-muted fw-normal"></span> <span class="text-muted fw-normal small">1 load = max 7 kg</span></label>
              <input id="qty" name="qty" type="number" min="0.5" max="100" step="0.5" value="1" class="form-control mb-3" required>

              <div class="form-label">How will you get it back?</div>
              <div class="d-flex gap-2 mb-3">
                <input type="radio" class="btn-check" name="fulfillment" id="fp" value="pickup" checked>
                <label class="btn btn-outline-primary flex-fill" for="fp"><i class="bi bi-bag"></i> Pick-up</label>
                <input type="radio" class="btn-check" name="fulfillment" id="fd" value="delivery">
                <label class="btn btn-outline-primary flex-fill" for="fd"><i class="bi bi-truck"></i> Delivery</label>
              </div>

              <div class="mb-3" id="areaBox" hidden>
                <label class="form-label" for="area">Delivery area</label>
                <select id="area" name="area" class="form-select">
                  <option value="">Choose your area...</option>
                  <?php foreach (DELIVERY_AREAS as $k => $a): ?>
                    <option value="<?= e($k) ?>" data-fee="<?= (float)$a['fee'] ?>"><?= e($a['label']) ?> (<?= money($a['fee']) ?>)</option>
                  <?php endforeach ?>
                </select>
                <div class="page-sub mt-1">Free within Poblacion for <?= FREE_MIN_LOADS ?> loads or more.</div>
                <div class="form-check mt-2">
                  <input class="form-check-input" type="checkbox" name="same_day" value="1" id="sameDay">
                  <label class="form-check-label" for="sameDay">Same day delivery (+<?= money(SAME_DAY_FEE) ?>)</label>
                </div>
              </div>

              <div class="form-label">How will you pay?</div>
              <div class="d-flex gap-2 mb-2">
                <input type="radio" class="btn-check" name="pay_pref" id="pc" value="cash" checked>
                <label class="btn btn-outline-primary flex-fill" for="pc"><i class="bi bi-cash-coin"></i> Cash</label>
                <input type="radio" class="btn-check" name="pay_pref" id="po" value="online">
                <label class="btn btn-outline-primary flex-fill" for="po"><i class="bi bi-phone"></i> Online</label>
              </div>
              <div class="page-sub mb-3" id="payHint" aria-live="polite"></div>

              <div class="detail mb-3"><div class="k">Estimated total</div><div class="v fs-5" id="est">&#8369;0.00</div></div>
              <button class="btn btn-primary w-100">Place order</button>
              <div class="page-sub mt-2">Final total is confirmed by the shop.</div>
            </form>
          </div>
        </div>
      </div>
    </div>
  </main>

  <!-- Rate an order -->
  <div class="modal fade" id="rate" tabindex="-1" aria-labelledby="rateTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" class="modal-content">
        <?= csrf_field() ?>
        <input type="hidden" name="a" value="review"><input type="hidden" name="order_id" value="0">
        <div class="modal-header">
          <h2 class="modal-title h5" id="rateTitle">Rate our service</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="page-sub mb-3" id="rateWho"></div>
          <div class="form-label">How was your laundry?</div>
          <div class="rate mb-3" role="radiogroup" aria-label="Rating">
            <?php for ($i = 5; $i >= 1; $i--): ?>
              <input type="radio" name="rating" id="rt<?= $i ?>" value="<?= $i ?>" required>
              <label for="rt<?= $i ?>" title="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>"><i class="bi bi-star-fill"></i><span class="visually-hidden"><?= $i ?> star<?= $i > 1 ? 's' : '' ?></span></label>
            <?php endfor ?>
          </div>
          <label class="form-label" for="rcm">Comment <span class="text-muted fw-normal">(optional)</span></label>
          <textarea id="rcm" name="comment" class="form-control" rows="3" maxlength="500" placeholder="Tell us about the cleanliness, speed or service..."></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Submit review</button></div>
      </form>
    </div>
  </div>

  <footer class="site-foot container">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <span class="fw-semibold text-body">Bubbles Laundry Services</span>
      <span>A. Bonifacio cor. JP Laurel St., Poblacion II, Sto. Tomas City, Batangas</span>
      <span>(043) 726 4678 / 0960 3223 325</span>
    </div>
  </footer>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <script>

    (function() {
      var m = document.getElementById('rate');
      m.addEventListener('show.bs.modal', function(ev) {
        var b = ev.relatedTarget;
        m.querySelector('form').reset();
        m.querySelector('[name=order_id]').value = b.dataset.id;
        document.getElementById('rateWho').textContent = b.dataset.ref + ' \u00B7 ' + b.dataset.service;
      });
    })();

    (function() {
      function hint() {
        var online = document.getElementById('po').checked, del = document.getElementById('fd').checked;
        document.getElementById('payHint').textContent = online
          ? 'Pay right after placing your order through GCash or QRPh.'
          : (del ? 'Pay in cash to our rider when your laundry is delivered.' : 'Pay in cash when you pick up your laundry.');
      }
      ['pc', 'po', 'fp', 'fd'].forEach(function(id) { document.getElementById(id).addEventListener('change', hint); });
      hint();
    })();

    // Estimated total
    (function() {
      var svc = document.getElementById('svc'), qty = document.getElementById('qty');
      function upd() {
        var o = svc.options[svc.selectedIndex];
        var n = parseFloat(qty.value) || 0;
        var t = (parseFloat(o.dataset.price) || 0) * n;
        var del = document.getElementById('fd').checked, area = document.getElementById('area');
        document.getElementById('areaBox').hidden = !del;
        area.required = del;
        if (del && area.value && !(area.value === 'poblacion' && o.dataset.unit === 'load' && n >= <?= FREE_MIN_LOADS ?>)) {
          t += parseFloat(area.options[area.selectedIndex].dataset.fee) || 0;
        }
        if (del && document.getElementById('sameDay').checked) t += <?= SAME_DAY_FEE ?>;
        document.getElementById('est').textContent = '\u20B1' + t.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('unitHint').textContent = o.dataset.unit ? '(' + o.dataset.unit + ')' : '';
      }
      svc.addEventListener('change', upd); qty.addEventListener('input', upd);
      ['area', 'fp', 'fd', 'sameDay'].forEach(function(id) { document.getElementById(id).addEventListener('change', upd); });
      upd();
    })();

    // Charts
    if (window.Chart) {
      Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";
      Chart.defaults.color = '#5d7a90';

      new Chart(document.getElementById('chMonth'), {
        data: {
          labels: <?= json_encode($labels) ?>,
          datasets: [
            {type: 'bar', label: 'Amount (\u20B1)', data: <?= json_encode($amt) ?>, backgroundColor: 'rgba(46,196,182,.55)', borderRadius: 8, yAxisID: 'y'},
            {type: 'line', label: 'Orders', data: <?= json_encode($cnt) ?>, borderColor: '#1b6ca8', backgroundColor: '#1b6ca8', tension: .3, yAxisID: 'y1'}
          ]
        },
        options: {
          maintainAspectRatio: false,
          scales: {
            y: {beginAtZero: true, grid: {color: '#eef3f7'}},
            y1: {beginAtZero: true, position: 'right', grid: {drawOnChartArea: false}, ticks: {precision: 0}}
          },
          plugins: {legend: {position: 'bottom'}}
        }
      });

      var st = document.getElementById('chStatus');
      if (st) new Chart(st, {
        type: 'doughnut',
        data: {
          labels: <?= json_encode(array_keys($byStatus)) ?>,
          datasets: [{data: <?= json_encode(array_values($byStatus)) ?>, backgroundColor: <?= json_encode(SCOLOR) ?>, borderWidth: 2}]
        },
        options: {maintainAspectRatio: false, cutout: '62%', plugins: {legend: {position: 'bottom'}}}
      });
    }
  </script>
</body>

</html>