<?php

const DELIVERY_AREAS = [
  'poblacion' => ['label' => 'Poblacion',                    'fee' => 30],
  'sto_tomas' => ['label' => 'Other barangays in Sto. Tomas', 'fee' => 50],
  'outside'   => ['label' => 'Outside Sto. Tomas',          'fee' => 100],
];
const SAME_DAY_FEE   = 50; 
const FREE_MIN_LOADS = 2;   
const KG_PER_LOAD    = 7;   

function delivery_loads(float $qty, string $unit): float
{
  if ($unit === 'load') return $qty;
  if ($unit === 'kg')   return $qty / KG_PER_LOAD;
  return 0.0;
}

const PAY_ACCOUNTS = ['GCash' => '', 'QRPh' => ''];

function delivery_fee(string $area, float $qty, string $unit, bool $sameDay = false): float
{
  $rush = $sameDay ? SAME_DAY_FEE : 0;
  if (!isset(DELIVERY_AREAS[$area])) return (float)$rush;
  if ($area === 'poblacion' && delivery_loads($qty, $unit) >= FREE_MIN_LOADS) return (float)$rush;
  return (float)(DELIVERY_AREAS[$area]['fee'] + $rush);
}

function status_block(array $o, string $new): ?string
{
  if ((float)$o['total'] - (float)$o['paid'] <= 0.005) return null;
  if (($o['pay_pref'] ?? '') === 'online' && $o['status'] === 'Received' && $new !== 'Received')
    return 'This is an online-payment order. Verify and record the payment before moving it forward.';
  if (($o['fulfillment'] ?? '') === 'delivery' && $new === 'Claimed')
    return 'Record the payment collected by the rider before marking this order as Delivered.';
  return null;
}