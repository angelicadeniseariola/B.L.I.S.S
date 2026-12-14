<?php
defined('PAY_ACCOUNTS') || define('PAY_ACCOUNTS', ['GCash' => '', 'QRPh' => '']);

function pay_info(array $o): array
{
  $paid = (float)($o['paid'] ?? 0);
  $bal  = max(0, (float)($o['total'] ?? 0) - $paid);
  $del  = ($o['fulfillment'] ?? 'pickup') === 'delivery';
  $make = fn($label, $cls, $text, $short, $b) => ['label' => $label, 'cls' => $cls, 'text' => $text, 'short' => $short, 'bal' => $b];

  if ($bal <= 0.005) return $make('Paid', 'success', 'Fully paid. Thank you!', 'Paid', 0.0);

  if (($o['pay_pref'] ?? 'cash') === 'online') {
    if (!empty($o['pay_reference'])) {
      return $make('For verification', 'info', 'We received your reference number. We will confirm your payment shortly.', 'Verifying payment', $bal);
    }
    return $make('Unpaid · Online', 'danger', 'Please pay ' . money($bal) . ' online now. We start on your laundry once the payment is confirmed.', 'Pay online now', $bal);
  }
  $head = $paid > 0.005 ? 'Downpayment of ' . money($paid) . ' received. ' : '';
  $when = $del ? 'to our rider when your laundry is delivered' : 'when you pick up your laundry';
  return $make($paid > 0.005 ? 'Partially paid' : 'Unpaid · Cash', 'warning',
    $head . 'Please pay ' . money($bal) . ' in cash ' . $when . '.', $del ? 'Cash to rider' : 'Pay cash on pick-up', $bal);
}