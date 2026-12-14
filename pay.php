<?php
require 'config/db.php';
require_once 'includes/payment.php';
require_once 'includes/delivery.php';

if (empty($_SESSION['c'])) { header('Location: auth.php'); exit; }
$cid = (int)$_SESSION['c']['customer_id'];
$id  = (int)($_GET['id'] ?? 0);
$o   = q('SELECT * FROM fn_get_order(?::int)', [$id])->fetch();
if (!$o || (int)$o['customer_id'] !== $cid || ($o['pay_pref'] ?? '') !== 'online') { header('Location: account.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $rn = trim($_POST['reference'] ?? '');
  if (!preg_match('/^[A-Za-z0-9 -]{6,40}$/', $rn) || !preg_match('/\d{6}/', str_replace(' ', '', $rn)) || stripos($rn, 'BLS') === 0) {
    $_SESSION['err'] = 'Enter the reference number from your GCash or QRPh receipt, not your order number.';
  } else {
    try {
      q('CALL sp_submit_pay_reference(?::int, ?::int, ?::varchar)', [$id, $cid, $rn]);
      flash('ok', 'Reference number sent. We will confirm your payment shortly.');
    } catch (PDOException $x) {
      $_SESSION['err'] = pg_msg($x, 'Could not save the reference number.');
    }
  }
  header('Location: pay.php?id=' . $id);
  exit;
}

$pi = pay_info($o);
$title = 'Pay online';
include 'includes/header.php';
?>
<div class="card mx-auto" style="max-width:460px">
  <div class="card-header d-flex justify-content-between"><span class="mono"><?= e($o['ref']) ?></span><span class="badge text-bg-<?= e($pi['cls']) ?>"><?= e($pi['label']) ?></span></div>
  <div class="card-body">
    <div class="page-sub">Amount to pay</div>
    <div class="h2 fw-bold"><?= money($pi['bal']) ?></div>
    <?php if ((float)($o['delivery_fee'] ?? 0) > 0): ?><div class="page-sub">Order total includes <?= money($o['delivery_fee']) ?> delivery fee</div><?php endif ?>
    <p class="mt-2"><?= e($pi['text']) ?></p>

    <?php if ($pi['bal'] > 0): ?>
      <ul class="list-group mb-3">
        <?php $any = false; foreach (PAY_ACCOUNTS as $name => $acct): if ($acct === '') continue; $any = true; ?>
          <li class="list-group-item d-flex justify-content-between"><strong><?= e($name) ?></strong><span><?= e($acct) ?></span></li>
        <?php endforeach;
        if (!$any) echo '<li class="list-group-item">Please call the shop for the payment account.</li>'; ?>
      </ul>
      <form method="post">
        <?= csrf_field() ?>
        <label class="form-label" for="rn">Reference number from your receipt</label>
        <input id="rn" name="reference" class="form-control mb-3" maxlength="40" minlength="6" pattern="[A-Za-z0-9 \-]{6,40}" title="6 to 40 letters or numbers from your receipt" value="<?= e($o['pay_reference'] ?? '') ?>" required>
        <button class="btn btn-primary w-100">I have paid</button>
      </form>
    <?php endif ?>
    <a class="btn btn-light w-100 mt-2" href="account.php#orders">Back to my orders</a>
  </div>
</div>
<?php include 'includes/footer.php'; ?>