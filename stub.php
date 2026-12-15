<?php
require 'config/db.php';
$isCust = empty($_SESSION['u']) && !empty($_SESSION['c']);
if (!$isCust) need();
$o = q('SELECT * FROM fn_get_order(?::int)', [(int)($_GET['id'] ?? 0)])->fetch();
if (!$o) {
  http_response_code(404);
  exit('Order not found.');
}
if ($isCust && (int)$o['customer_id'] !== (int)$_SESSION['c']['customer_id']) {   
  http_response_code(404);
  exit('Order not found.');
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
if (defined('PUBLIC_URL') && PUBLIC_URL) {
  $base = rtrim(PUBLIC_URL, '/');
} else {
  $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $name = preg_replace('/:\d+$/', '', $host);
  $port = preg_match('/:(\d+)$/', $host, $pm) ? ':' . $pm[1] : '';
  if (in_array($name, ['localhost', '127.0.0.1', '[::1]', '::1'], true)) {
    $lan = gethostbyname(gethostname());
    if (filter_var($lan, FILTER_VALIDATE_IP) && strpos($lan, '127.') !== 0) $name = $lan;
  }
  $base = $scheme . '://' . $name . $port . $dir;
}

$code = (string)q('SELECT fn_track_code(?::int)', [(int)$o['id']])->fetchColumn();
if (!preg_match('/^[a-f0-9]{20}$/', $code)) {
  http_response_code(500);
  exit('Tracking code is not available. Please run database/13_track_code.sql.');
}
$url = $base . '/track.php?t=' . urlencode($code);
$bal = $o['total'] - $o['paid'];
$ful = $o['fulfillment'] ?? 'pickup';
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Claim stub <?= e($o['ref']) ?> - B.L.I.S.S.</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .stub {
      max-width: 340px;
      margin: 1.5rem auto
    }

    .stub .row-kv {
      display: flex;
      justify-content: space-between;
      gap: 1rem;
      padding: .25rem 0;
      border-bottom: 1px dashed var(--line)
    }

    #qr {
      display: flex;
      justify-content: center
    }

    @media print {
      body {
        background: #fff
      }

      .d-print-none {
        display: none !important
      }

      .stub {
        margin: 0 auto;
        box-shadow: none
      }
    }
  </style>
</head>

<body>
  <div class="stub card">
    <div class="card-body text-center">
      <div class="fw-bold">B.L.I.S.S. &middot; Bubbles Laundry</div>
      <div class="page-sub mb-3">A. Bonifacio cor. JP Laurel St., Poblacion II, Sto. Tomas City, Batangas<br>(043) 726 4678 / 0960 3223 325</div>
      <div class="page-sub">Claim stub</div>
      <div class="h3 fw-bold mb-3"><?= e($o['ref']) ?></div>
      <div id="qr" class="mb-2" aria-label="QR code to track this order"></div>
      <div class="page-sub mb-3">Scan to see where your laundry is. Or open the Track Order page and enter the reference number with the last 4 digits of your mobile number.</div>
      <div class="text-start small">
        <div class="row-kv"><span>Customer</span><strong><?= e($o['customer']) ?></strong></div>
        <div class="row-kv"><span>Service</span><strong><?= e($o['service']) ?></strong></div>
        <div class="row-kv"><span>Quantity</span><strong><?= (float)$o['qty'] ?> <?= e($o['unit']) ?></strong></div>
        <div class="row-kv"><span>Claim type</span><strong><?= $ful === 'delivery' ? 'Delivery' : 'Pick-up' ?></strong></div>
        <div class="row-kv"><span>Date received</span><strong><?= e(date('M j, Y g:i A', strtotime($o['created_at']))) ?></strong></div>
        <?php if ((float)($o['delivery_fee'] ?? 0) > 0): ?><div class="row-kv"><span>Delivery fee</span><strong><?= money($o['delivery_fee']) ?></strong></div><?php endif ?>
        <div class="row-kv"><span>Total</span><strong><?= money($o['total']) ?></strong></div>
        <div class="row-kv"><span>Paid</span><strong><?= money($o['paid']) ?></strong></div>
        <div class="row-kv"><span>Balance</span><strong><?= money($bal) ?></strong></div>
      </div>
      <div class="page-sub mt-3">Please present this stub when claiming your laundry. Open daily, 7:00 AM to 7:00 PM.</div>
    </div>
  </div>
  <div class="text-center mb-2 d-print-none">
    <button class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print stub</button>
    <a class="btn btn-light" href="<?= $isCust ? 'track.php' : 'orders.php' ?>">Back to orders</a>
  </div>
  <div class="text-center small text-muted mb-4 px-3 d-print-none"<?= $isCust ? ' hidden' : '' ?>>
    The QR opens: <a href="<?= e($url) ?>" target="_blank"><?= e($url) ?></a><br>
    For a phone to open it, the phone must be on the same Wi-Fi as this PC.
  </div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
  <script>
    if (window.QRCode) {
      new QRCode(document.getElementById('qr'), {
        text: <?= json_encode($url) ?>,
        width: 160,
        height: 160
      });
    } else {
      document.getElementById('qr').textContent = <?= json_encode($url) ?>;
    }
  </script>
</body>

</html>