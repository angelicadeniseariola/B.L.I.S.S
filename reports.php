<?php
require 'config/db.php';
need('admin');

$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = date('Y-m-d');

$sets = [
  'daily' => ['Daily sales (last 30 days)', q('SELECT * FROM v_daily_sales ORDER BY sale_date DESC LIMIT 30')->fetchAll(),
    ['sale_date' => 'Date', 'payments' => 'Payments', 'collected' => 'Collected'], ['collected']],
  'weekly' => ['Weekly sales (last 12 weeks)', q('SELECT * FROM v_weekly_sales ORDER BY week_start DESC LIMIT 12')->fetchAll(),
    ['week_start' => 'Week starting', 'payments' => 'Payments', 'collected' => 'Collected'], ['collected']],
  'monthly' => ['Monthly sales (last 12 months)', q('SELECT * FROM v_monthly_sales ORDER BY month_start DESC LIMIT 12')->fetchAll(),
    ['month_start' => 'Month starting', 'payments' => 'Payments', 'collected' => 'Collected'], ['collected']],
  'methods' => ["Income by payment method ($from to $to)", q('SELECT method, COUNT(*) n, SUM(amount) total FROM payments p JOIN orders o ON o.id=p.order_id WHERE ' . nb('o') . ' AND paid_at::date BETWEEN ? AND ? GROUP BY method ORDER BY total DESC', [$from, $to])->fetchAll(),
    ['method' => 'Method', 'n' => 'Payments', 'total' => 'Total'], ['total']],
  'byservice' => ["Sales by service ($from to $to)", q('SELECT * FROM fn_sales_by_service(?::date, ?::date)', [$from, $to])->fetchAll(),
    ['service_name' => 'Service', 'orders_count' => 'Orders', 'total_qty' => 'Quantity', 'total_billed' => 'Total billed'], ['total_billed']],
  'unpaid' => ['Unpaid orders', q('SELECT ref, customer, phone, status, total, paid, balance FROM v_unpaid_orders ORDER BY created_at')->fetchAll(),
    ['ref' => 'Ref', 'customer' => 'Customer', 'phone' => 'Phone', 'status' => 'Status', 'total' => 'Total', 'paid' => 'Paid', 'balance' => 'Balance'], ['total', 'paid', 'balance']],
  'unclaimed' => ['Unclaimed laundry (Ready for Pickup)', q('SELECT ref, customer, phone, balance, days_waiting FROM v_unclaimed_orders ORDER BY days_waiting DESC')->fetchAll(),
    ['ref' => 'Ref', 'customer' => 'Customer', 'phone' => 'Phone', 'balance' => 'Balance', 'days_waiting' => 'Days waiting'], ['balance']],
  'lowstock' => ['Low stock', q('SELECT name, unit, stock, reorder_level FROM v_low_stock ORDER BY name')->fetchAll(),
    ['name' => 'Item', 'unit' => 'Unit', 'stock' => 'Stock', 'reorder_level' => 'Reorder level'], []],
];

// CSV export
$csv = $_GET['csv'] ?? '';
if ($csv !== '' && isset($sets[$csv])) {
  [$t, $rows, $cols] = $sets[$csv];
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="bliss_' . $csv . '_' . date('Ymd') . '.csv"');
  $out = fopen('php://output', 'w');
  fwrite($out, "\xEF\xBB\xBF");
  fputcsv($out, array_values($cols));
  foreach ($rows as $r) {
    $line = [];
    foreach (array_keys($cols) as $k) {
      $v = (string)($r[$k] ?? '');
      if ($v !== '' && strpos('=+-@', $v[0]) !== false && !is_numeric($v)) $v = "'" . $v; // iwas CSV formula injection
      $line[] = $v;
    }
    fputcsv($out, $line);
  }
  exit;
}

$title = 'Reports';
include 'includes/header.php';
?>
<?php
$collected = array_sum(array_column($sets['methods'][1], 'total'));
$unpaidSum = array_sum(array_column($sets['unpaid'][1], 'balance'));
$range     = date('M j', strtotime($from)) . ' - ' . date('M j, Y', strtotime($to));

// tab => [icon, label, report keys inside the tab]
$tabs = [
  'sales'     => ['bi-graph-up', 'Sales', ['daily', 'weekly', 'monthly']],
  'methods'   => ['bi-wallet2', 'Income', ['methods', 'byservice']],
  'unpaid'    => ['bi-receipt', 'Unpaid', ['unpaid']],
  'unclaimed' => ['bi-hourglass-split', 'Unclaimed', ['unclaimed']],
  'lowstock'  => ['bi-box-seam', 'Low stock', ['lowstock']],
];
$cards = [
  ['methods',   'Collected (' . $range . ')', money($collected)],
  ['unpaid',    'Unpaid balance',             money($unpaidSum)],
  ['unclaimed', 'Unclaimed orders',           count($sets['unclaimed'][1])],
  ['lowstock',  'Low stock items',            count($sets['lowstock'][1])],
];
$dateFormats = ['sale_date' => 'M j, Y', 'week_start' => 'M j, Y', 'month_start' => 'F Y'];
?>
<style>
  .nav-pills .nav-link { color: var(--ink); font-weight: 600; border-radius: 999px; }
  .nav-pills .nav-link.active { background: var(--blue); color: #fff; }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0">Reports</h1>
    <div class="page-sub">Generated <?= e(date('M j, Y g:i A')) ?></div>
  </div>
  <button class="btn btn-primary d-print-none" onclick="window.print()"><i class="bi bi-printer"></i> Print this tab</button>
</div>

<div class="row g-3 mb-4">
  <?php foreach ($cards as [$target, $label, $val]): ?>
    <div class="col-6 col-lg-3">
      <a class="card h-100 text-decoration-none text-reset" href="#<?= $target ?>">
        <div class="card-body">
          <div class="page-sub"><?= e($label) ?></div>
          <div class="fs-4 fw-bold"><?= e($val) ?></div>
        </div>
      </a>
    </div>
  <?php endforeach ?>
</div>

<ul class="nav nav-pills gap-1 mb-3 d-print-none" role="tablist">
  <?php foreach ($tabs as $id => [$icon, $label]): ?>
    <li class="nav-item"><button class="nav-link<?= $id === 'sales' ? ' active' : '' ?>" data-bs-toggle="pill" data-bs-target="#<?= $id ?>" type="button" role="tab"><i class="bi <?= $icon ?>"></i> <?= e($label) ?></button></li>
  <?php endforeach ?>
</ul>

<div class="tab-content">
  <?php foreach ($tabs as $id => [$icon, $label, $keys]): ?>
    <div class="tab-pane<?= $id === 'sales' ? ' show active' : '' ?>" id="<?= $id ?>" role="tabpanel">

      <?php if ($id === 'methods'): ?>
        <form class="row g-2 align-items-end mb-3 d-print-none" method="get" action="reports.php#methods">
          <div class="col-sm-4 col-md-3"><label class="form-label" for="f">From</label><input id="f" type="date" name="from" value="<?= e($from) ?>" class="form-control"></div>
          <div class="col-sm-4 col-md-3"><label class="form-label" for="t">To</label><input id="t" type="date" name="to" value="<?= e($to) ?>" class="form-control"></div>
          <div class="col-sm-4 col-md-2 d-grid"><button class="btn btn-outline-primary">Apply</button></div>
        </form>
      <?php endif ?>

      <?php if ($id === 'sales'): ?>
        <div class="btn-group mb-3 d-print-none">
          <?php foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'] as $k => $lb): ?>
            <input type="radio" class="btn-check period" name="period" id="p-<?= $k ?>" value="<?= $k ?>" <?= $k === 'daily' ? 'checked' : '' ?>>
            <label class="btn btn-outline-primary" for="p-<?= $k ?>"><?= $lb ?></label>
          <?php endforeach ?>
        </div>
      <?php endif ?>

      <?php foreach ($keys as $key): [$t, $rows, $cols, $moneyCols] = $sets[$key]; ?>
        <div class="card mb-4" data-report="<?= $key ?>"<?= in_array($key, ['weekly', 'monthly'], true) ? ' hidden' : '' ?>>
          <div class="card-header d-flex justify-content-between align-items-center">
            <span><?= e($t) ?></span>
            <a class="btn btn-sm btn-outline-secondary d-print-none" href="reports.php?csv=<?= e($key) ?>&from=<?= e($from) ?>&to=<?= e($to) ?>"><i class="bi bi-filetype-csv"></i> CSV</a>
          </div>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr><?php foreach ($cols as $k => $lb) echo '<th' . (in_array($k, $moneyCols, true) ? ' class="text-end"' : '') . '>' . e($lb) . '</th>'; ?></tr>
              </thead>
              <tbody>
                <?php foreach ($rows as $r): ?>
                  <tr>
                    <?php foreach (array_keys($cols) as $k):
                      $isM = in_array($k, $moneyCols, true);
                      $v = isset($dateFormats[$k]) ? date($dateFormats[$k], strtotime($r[$k])) : $r[$k]; ?>
                      <td<?= $isM ? ' class="text-end fw-semibold"' : '' ?>><?= $isM ? money($v) : e($v) ?></td>
                    <?php endforeach ?>
                  </tr>
                <?php endforeach;
                if (!$rows) echo '<tr><td colspan="' . count($cols) . '" class="text-center text-muted py-4">Nothing to show.</td></tr>'; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endforeach ?>
    </div>
  <?php endforeach ?>
</div>

<script>
  // Daily / Weekly / Monthly switch
  document.querySelectorAll('.period').forEach(function(radio) {
    radio.addEventListener('change', function() {
      document.querySelectorAll('#sales [data-report]').forEach(function(c) { c.hidden = c.dataset.report !== radio.value; });
    });
  });

  // reports.php#unpaid etc. opens that tab
  document.addEventListener('DOMContentLoaded', function() {
    function open() {
      var h = location.hash.replace('#', '');
      var b = h && document.querySelector('[data-bs-toggle="pill"][data-bs-target="#' + h + '"]');
      if (b) bootstrap.Tab.getOrCreateInstance(b).show();
    }
    window.addEventListener('hashchange', open);
    open();
    document.querySelectorAll('[data-bs-toggle="pill"]').forEach(function(t) {
      t.addEventListener('shown.bs.tab', function() { history.replaceState(null, '', t.dataset.bsTarget); });
    });
  });
</script>
<?php include 'includes/footer.php'; ?>