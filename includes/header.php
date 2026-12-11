<?php
$current = basename($_SERVER['SCRIPT_NAME']);
$user    = $_SESSION['u'] ?? null;
$isAdmin = ($user['role'] ?? '') === 'admin';
$cust    = $_SESSION['c'] ?? null;   // logged-in customer
$guest   = !$user && !$cust;         // not logged in: show the public navbar

$links = [];
if ($user) {
  $links = [
    'dashboard.php' => 'Dashboard',
    'orders.php'    => 'Orders',
    'customers.php' => 'Customers',
    'inventory.php' => 'Inventory',
  ];
}
$links['track.php'] = 'Track Order';
$adminLinks = $isAdmin ? ['reports.php' => 'Reports', 'services.php' => 'Services &amp; prices', 'register.php' => 'Accounts'] : [];
$adminActive = isset($adminLinks[$current]);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#0b2e49">
  <title><?= e(($title ?? 'Home') . ' - B.L.I.S.S.') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <style>
    .sbadge {
      color: #fff
    }

    .bliss-nav .dropdown-toggle {
      color: #cfe3f1
    }

    @media print {

      .bliss-nav,
      .site-foot {
        display: none !important
      }
    }
  </style>
</head>

<body>

  <?php if ($guest) {
    $navBase = 'index.php';
    include __DIR__ . '/public_nav.php';
  } else { ?>
  <nav class="navbar navbar-expand-md navbar-dark bliss-nav sticky-top py-0">
    <div class="container">
      <a class="navbar-brand brand" href="<?= $user ? 'dashboard.php' : 'account.php' ?>">
        <span class="brand-mark"><i class="bi bi-droplet-half"></i></span>
        <span class="brand-text">B.L.I.S.S.<small>Bubbles Laundry</small></span>
      </a>

      <button class="navbar-toggler ms-auto" type="button" data-bs-toggle="collapse" data-bs-target="#nav"
        aria-controls="nav" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>

      <div class="collapse navbar-collapse" id="nav">
        <ul class="navbar-nav mx-auto">
          <?php foreach ($links as $href => $label): ?>
            <li class="nav-item">
              <a class="nav-link<?= $current === $href ? ' active' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
            </li>
          <?php endforeach ?>
          <?php if ($adminLinks): ?>
            <li class="nav-item dropdown">
              <a class="nav-link dropdown-toggle<?= $adminActive ? ' active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Admin</a>
              <ul class="dropdown-menu">
                <?php foreach ($adminLinks as $href => $label): ?>
                  <li><a class="dropdown-item<?= $current === $href ? ' active' : '' ?>" href="<?= e($href) ?>"><?= $label ?></a></li>
                <?php endforeach ?>
              </ul>
            </li>
          <?php endif ?>
        </ul>

        <div class="d-flex align-items-center gap-2 pb-2 pb-md-0">
          <?php if ($user): ?>
            <span class="small text-white-50 d-none d-lg-inline"><i class="bi bi-person-circle"></i> <?= e($user['name']) ?></span>
            <a class="btn btn-accent btn-sm" href="logout.php"><i class="bi bi-box-arrow-right"></i> Log out</a>
          <?php else: ?>
            <span class="small text-white-50 d-none d-lg-inline"><i class="bi bi-person-circle"></i> <?= e($cust['name']) ?></span>
            <a class="btn btn-glass btn-sm" href="account.php">My account</a>
            <a class="btn btn-accent btn-sm" href="logout.php"><i class="bi bi-box-arrow-right"></i> Log out</a>
          <?php endif ?>
        </div>
      </div>
    </div>
  </nav>
  <?php } ?>

  <main class="container py-4">
    <?php if (!empty($_SESSION['err'])): ?>
      <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?= e($_SESSION['err']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php unset($_SESSION['err']);
    endif ?>
    <?php foreach (($_SESSION['flash'] ?? []) as $k => $m): ?>
      <div class="alert alert-<?= $k === 'ok' ? 'success' : 'warning' ?> alert-dismissible fade show" role="alert">
        <?= e($m) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php endforeach;
    unset($_SESSION['flash']); ?>
