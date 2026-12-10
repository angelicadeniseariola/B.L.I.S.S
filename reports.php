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
  'methods' => ["Income by payment method ($from to $to)", q('SELECT method, COUNT(*) n, SUM(amount) total FROM payments WHERE paid_at::date BETWEEN ? AND ? GROUP BY method ORDER BY total DESC', [$from, $to])->fetchAll(),
    ['method' => 'Method', 'n' => 'Payments', 'total' => 'Total'], ['total']],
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
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0">Reports</h1>
    <div class="page-sub">Sales, income by method, unpaid, unclaimed and low stock. Generated <?= e(date('M j, Y g:i A')) ?>.</div>
  </div>
  <button class="btn btn-primary d-print-none" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
</div>

<div class="card mb-4 d-print-none">
  <div class="card-body">
    <form class="row g-2 align-items-end" method="get">
      <div class="col-sm-4 col-md-3"><label class="form-label" for="f">Income by method: from</label><input id="f" type="date" name="from" value="<?= e($from) ?>" class="form-control"></div>
      <div class="col-sm-4 col-md-3"><label class="form-label" for="t">to</label><input id="t" type="date" name="to" value="<?= e($to) ?>" class="form-control"></div>
      <div class="col-sm-4 col-md-2 d-grid"><button class="btn btn-outline-primary">Apply</button></div>
    </form>
  </div>
</div>

<?php foreach ($sets as $key => [$t, $rows, $cols, $money]): ?>
  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span><?= e($t) ?></span>
      <a class="btn btn-sm btn-outline-secondary d-print-none" href="reports.php?csv=<?= e($key) ?>&from=<?= e($from) ?>&to=<?= e($to) ?>"><i class="bi bi-filetype-csv"></i> CSV</a>
    </div>
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr><?php foreach ($cols as $k => $label) echo '<th' . (in_array($k, $money, true) ? ' class="text-end"' : '') . '>' . e($label) . '</th>'; ?></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <?php foreach (array_keys($cols) as $k): $isM = in_array($k, $money, true); ?>
                <td<?= $isM ? ' class="text-end fw-semibold"' : '' ?>><?= $isM ? money($r[$k]) : e($r[$k]) ?></td>
              <?php endforeach ?>
            </tr>
          <?php endforeach;
          if (!$rows) echo '<tr><td colspan="' . count($cols) . '" class="text-center text-muted py-4">Nothing to show.</td></tr>'; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endforeach ?>
<?php include 'includes/footer.php'; ?>