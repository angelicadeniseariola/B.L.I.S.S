<?php
require 'config/db.php';

if (empty($_SESSION['c'])) {
  header('Location: ' . (!empty($_SESSION['u']) ? 'dashboard.php' : 'login.php'));
  exit;
}
$cid   = (int)$_SESSION['c']['customer_id'];
$first = explode(' ', $_SESSION['c']['name'])[0];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['a'] ?? '') === 'order') {
  $sid = (int)($_POST['service_id'] ?? 0);
  $qty = (float)($_POST['qty'] ?? 0);
  $ful = ($_POST['fulfillment'] ?? '') === 'delivery' ? 'delivery' : 'pickup';
  $ok  = q('SELECT 1 FROM services WHERE id=?', [$sid])->fetchColumn();
  if (!$ok || $qty <= 0 || $qty > 100) {
    $_SESSION['err'] = 'Choose a service and enter a valid quantity.';
  } else {
    try {
      $oid = q("INSERT INTO orders(ref,customer_id,service_id,qty,status,fulfillment) VALUES('TMP',?,?,?,'Received',?) RETURNING id", [$cid, $sid, $qty, $ful])->fetchColumn();
      $ref = q('SELECT ref FROM orders WHERE id=?', [$oid])->fetchColumn();
      flash('ok', 'Order placed! Your reference number is ' . $ref . '. Please bring your laundry to the shop' . ($ful === 'delivery' ? ' or wait for our rider.' : '.'));
    } catch (PDOException $x) {
      $_SESSION['err'] = 'Could not place the order. Please try again.';
    }
  }
  header('Location: account.php');
  exit;
}

$orders = q('SELECT o.id, o.ref, o.status, o.total, o.paid, o.qty, o.fulfillment, o.created_at, s.name service, s.unit
               FROM orders o JOIN services s ON s.id=o.service_id
              WHERE o.customer_id=? ORDER BY o.id DESC', [$cid])->fetchAll();
$services = q('SELECT id, name, unit, price FROM services ORDER BY category, name')->fetchAll();

$active = $ready = 0; $due = $spent = 0.0; $byStatus = array_fill_keys(STATUS, 0);
foreach ($orders as $o) {
  $byStatus[$o['status']] = ($byStatus[$o['status']] ?? 0) + 1;
  if ($o['status'] !== 'Claimed') $active++;
  if ($o['status'] === 'Ready for Pickup') $ready++;
  $due   += $o['total'] - $o['paid'];
  $spent += $o['paid'];
}
$readyOrders = array_filter($orders, fn($o) => $o['status'] === 'Ready for Pickup');

$mrows = q("SELECT to_char(created_at,'YYYY-MM') ym, COUNT(*) n, COALESCE(SUM(total),0) amt
              FROM orders WHERE customer_id=? AND created_at >= date_trunc('month', CURRENT_DATE) - INTERVAL '5 months'
             GROUP BY 1", [$cid])->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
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
  <link rel="icon" type="image/svg+xml" href="assets/image/logo.svg">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>.sbadge{color:#fff}.chart-box{position:relative;height:240px}</style>
</head>

<body>
  <nav class="navbar navbar-dark bliss-nav sticky-top py-0">
    <div class="container">
      <a class="navbar-brand brand" href="account.php">
        <img src="assets/image/logo.svg" width="36" height="36" alt="B.L.I.S.S. logo" style="border-radius:11px">
        <span class="brand-text">B.L.I.S.S.<small>Bubbles Laundry</small></span>
      </a>
      <div class="d-flex align-items-center gap-2">
        <a class="btn btn-glass btn-sm" href="track.php"><i class="bi bi-search"></i> Track order</a>
        <span class="small text-white-50 d-none d-md-inline"><i class="bi bi-person-circle"></i> <?= e($_SESSION['c']['name']) ?></span>
        <a class="btn btn-accent btn-sm" href="logout.php"><i class="bi bi-box-arrow-right"></i> Log out</a>
      </div>
    </div>
  </nav>

  <main class="container py-4">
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
      <div class="col-md-5"><img class="hero-img img-fluid" alt="Washing machine with laundry and soap bubbles" src="assets/image/hero.png"></div>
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
      <div class="col-lg-8">
        <div class="card">
          <div class="card-header">My orders</div>
          <div class="table-responsive">
            <table class="table table-hover">
              <thead><tr><th>Reference</th><th>Service</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Balance</th><th></th></tr></thead>
              <tbody>
                <?php foreach ($orders as $o): $bal = $o['total'] - $o['paid']; ?>
                  <tr>
                    <td><span class="mono"><?= e($o['ref']) ?></span><div class="page-sub"><?= e(date('M j, Y', strtotime($o['created_at']))) ?></div></td>
                    <td><?= e($o['service']) ?><div class="page-sub"><?= (float)$o['qty'] ?> <?= e($o['unit']) ?> &middot; <?= $o['fulfillment'] === 'delivery' ? 'Delivery' : 'Pick-up' ?></div></td>
                    <td><?= badge($o['status'], $o['fulfillment']) ?></td>
                    <td class="text-end"><?= money($o['total']) ?></td>
                    <td class="text-end fw-semibold <?= $bal > 0.005 ? 'text-danger' : 'text-success' ?>"><?= $bal > 0.005 ? money($bal) : 'Paid' ?></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="track.php?ref=<?= urlencode($o['ref']) ?>">Track</a></td>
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

              <label class="form-label" for="qty">Quantity <span id="unitHint" class="text-muted fw-normal"></span></label>
              <input id="qty" name="qty" type="number" min="0.5" max="100" step="0.5" value="1" class="form-control mb-3" required>

              <div class="form-label">How will you get it back?</div>
              <div class="d-flex gap-2 mb-3">
                <input type="radio" class="btn-check" name="fulfillment" id="fp" value="pickup" checked>
                <label class="btn btn-outline-primary flex-fill" for="fp"><i class="bi bi-bag"></i> Pick-up</label>
                <input type="radio" class="btn-check" name="fulfillment" id="fd" value="delivery">
                <label class="btn btn-outline-primary flex-fill" for="fd"><i class="bi bi-truck"></i> Delivery</label>
              </div>

              <div class="detail mb-3"><div class="k">Estimated total</div><div class="v fs-5" id="est">&#8369;0.00</div></div>
              <button class="btn btn-primary w-100">Place order</button>
              <div class="page-sub mt-2">Free pick-up and delivery within Poblacion (min. 2 loads). Final total is confirmed by the shop.</div>
            </form>
          </div>
        </div>
      </div>
    </div>
  </main>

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
    // Estimated total
    (function() {
      var svc = document.getElementById('svc'), qty = document.getElementById('qty');
      function upd() {
        var o = svc.options[svc.selectedIndex];
        var t = (parseFloat(o.dataset.price) || 0) * (parseFloat(qty.value) || 0);
        document.getElementById('est').textContent = '\u20B1' + t.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('unitHint').textContent = o.dataset.unit ? '(' + o.dataset.unit + ')' : '';
      }
      svc.addEventListener('change', upd); qty.addEventListener('input', upd); upd();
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