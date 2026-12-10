<?php
require 'config/db.php';
$ref = strtoupper(trim($_GET['ref'] ?? ''));
$o = null;
if ($ref !== '' && preg_match('/^[A-Z0-9-]{1,20}$/', $ref)) {
  $o = q('SELECT o.*, c.name customer, s.name service, s.unit FROM orders o JOIN customers c ON c.id=o.customer_id JOIN services s ON s.id=o.service_id WHERE o.ref=?', [$ref])->fetch();
}
$svc = q('SELECT name, unit, price FROM services ORDER BY category, name')->fetchAll();

$MSG = [
  'pickup' => [
    'Received'         => 'We have received your laundry.',
    'Washing'          => 'Your laundry is being washed.',
    'Drying'           => 'Your laundry is being dried.',
    'Folding/Pressing' => 'Your laundry is being folded and pressed.',
    'Ready for Pickup' => 'Your laundry is ready! You can pick it up anytime from 7:00 AM to 7:00 PM.',
    'Claimed'          => 'This order has been claimed. Thank you for choosing Bubbles!',
  ],
  'delivery' => [
    'Received'         => 'We have received your laundry.',
    'Washing'          => 'Your laundry is being washed.',
    'Drying'           => 'Your laundry is being dried.',
    'Folding/Pressing' => 'Your laundry is being folded and pressed.',
    'Ready for Pickup' => 'Your laundry is clean and out for delivery. Please be ready to receive it.',
    'Claimed'          => 'Your laundry has been delivered. Thank you for choosing Bubbles!',
  ],
];
$title = 'Track Laundry';
include 'includes/header.php';
?>
<div class="hero rounded-4 p-4 mb-4">
  <h1 class="h3 fw-bold">Track your laundry</h1>
  <p class="mb-3 small">Enter the reference number on your claim stub (example: BLS-0001) or scan its QR code to see where your laundry is.</p>
  <form class="row g-2" method="get">
    <div class="col-sm-8 col-lg-6"><input name="ref" value="<?= e($ref) ?>" class="form-control form-control-lg" placeholder="BLS-0001" maxlength="20" aria-label="Reference number" required></div>
    <div class="col-sm-4 col-lg-3 d-grid"><button class="btn btn-accent btn-lg">Check status</button></div>
  </form>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <?php if ($ref && !$o): ?>
      <div class="alert alert-warning mb-0">No order found for that reference number. Please check your claim stub and try again.</div>
    <?php elseif ($o):
      $ful  = $o['fulfillment'] ?? 'pickup';
      $idx = array_search($o['status'], STATUS);
      if ($idx === false) $idx = 0;
      $last = count(STATUS) - 1;
      $pct  = round(($idx + 1) / count(STATUS) * 100);
      $bal  = $o['total'] - $o['paid'];
      $det  = [['Service', $o['service']], ['Quantity', (float)$o['qty'] . ' ' . $o['unit']], ['Total', money($o['total'])], ['Paid', money($o['paid'])]];
    ?>
      <div class="card">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
              <div class="page-sub">Reference number</div>
              <div class="h4 fw-bold mb-0"><?= e($o['ref']) ?></div>
              <div><?= e(mask_name($o['customer'])) ?></div>
            </div>
            <?= badge($o['status'], $ful) ?>
          </div>
          <div class="alert alert-info fs-6 fw-semibold"><?= e($MSG[$ful][$o['status']] ?? '') ?></div>
          <div class="progress mb-4" role="progressbar" aria-label="Order progress" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar" style="width:<?= $pct ?>%"></div>
          </div>
          <ol class="stepper mb-4">
            <?php foreach (STATUS as $i => $s): $cls = ($i < $idx || $idx === $last) ? 'done' : ($i === $idx ? 'now' : ''); ?>
              <li class="<?= $cls ?>"><span class="dot"><?= $cls === 'done' ? '&#10003;' : $i + 1 ?></span><span><?= e(status_label($s, $ful)) ?></span></li>
            <?php endforeach ?>
          </ol>
          <div class="row g-2 mb-2">
            <?php foreach ($det as [$k, $v]): ?>
              <div class="col-6 col-md-3">
                <div class="detail">
                  <div class="k"><?= e($k) ?></div>
                  <div class="v"><?= e($v) ?></div>
                </div>
              </div>
            <?php endforeach ?>
          </div>
          <div class="alert <?= $bal > 0.005 ? 'alert-warning' : 'alert-success' ?> mb-0 py-2 mt-2"><?= $bal > 0.005 ? 'Balance to pay: <strong class="ms-1">' . money($bal) . '</strong>' : 'Fully paid. Thank you!' ?></div>
        </div>
      </div>
    <?php else: ?>
      <div class="card">
        <div class="card-body text-center py-5">
          <img class="mb-3 img-fluid" style="max-height:130px;border-radius:14px" alt="Illustration of a washing machine" src="assets/image/hero.png">
          <p class="page-sub mb-0">Your order details will show up here.</p>
        </div>
      </div>
    <?php endif ?>
  </div>

  <div class="col-lg-4">
    <div class="card mb-4">
      <div class="card-header">Our services and prices</div>
      <div class="table-responsive">
        <table class="table mb-0">
          <tbody>
            <?php foreach ($svc as $s): ?>
              <tr>
                <td><?= e($s['name']) ?></td>
                <td class="text-end fw-semibold text-nowrap"><?= money($s['price']) ?> / <?= e($s['unit']) ?></td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card">
      <div class="card-body small">
        <div class="fw-semibold mb-2">Need help?</div>
        <div class="info-row"><i class="bi bi-clock"></i><span>Open daily, 7:00 AM to 7:00 PM</span></div>
        <div class="info-row"><i class="bi bi-telephone"></i><span>(043) 726 4678 / 0960 3223 325</span></div>
        <div class="info-row mb-0"><i class="bi bi-truck"></i><span>Free pick-up and delivery within Poblacion (min. 2 loads)</span></div>
      </div>
    </div>
  </div>
</div>
<?php include 'includes/footer.php'; ?>
