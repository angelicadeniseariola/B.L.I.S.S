<?php
require 'config/db.php';
require_once 'includes/delivery.php';

if (isset($_GET['ref'])) { header('Location: track.php?ref=' . urlencode((string)$_GET['ref'])); exit; }

if (!empty($_SESSION['u'])) { header('Location: dashboard.php'); exit; }
if (!empty($_SESSION['c'])) { header('Location: account.php'); exit; }

$SHOP_ADDRESS = 'A. Bonifacio cor. JP Laurel St., Poblacion II, Sto. Tomas City, Batangas';
$SHOP_HOURS   = 'Open daily, 7:00 AM to 7:00 PM';
$PHONES       = [['(043) 726 4678', '+63437264678'], ['0960 3223 325', '+639603223325']];
$MAP_EMBED    = 'https://maps.google.com/maps?q=14.1089206,121.1421415&z=18&output=embed';
$MAP_OPEN     = 'https://www.google.com/maps/place/Bubbles+Laundry+Services/@14.1089206,121.1421415,19z/data=!3m1!4b1!4m6!3m5!1s0x33bd6553163235e7:0xef839bec386e3871!8m2!3d14.1089206!4d121.1421415!16s%2Fg%2F11l5l8pcps';
$MAP_DIRS     = 'https://www.google.com/maps/dir/?api=1&destination=14.1089206,121.1421415';

$INFO = [
  'Wash & Fold'          => ['bi-droplet-half', 'Everyday clothes washed with care and neatly folded.'],
  'Wash, Dry & Fold'     => ['bi-stars', 'The full service: washed, machine-dried and folded, ready to wear.'],
  'Wash Only'            => ['bi-droplet', 'Washing only, up to 7 kg per load.'],
  'Handwash'             => ['bi-hand-index', 'Hand-washed piece by piece for delicate items.'],
  'Dry Only'             => ['bi-wind', 'Already washed? We will dry it for you.'],
  'Wash by Kilo'         => ['bi-bag-check', 'Pay only for the weight of your laundry.'],
  'Comforter / Bedsheet' => ['bi-moon-stars', 'Bulky bedding cleaned and fluffed.'],
  'Pressing'             => ['bi-patch-check', 'Crisp, wrinkle-free shirts, pants and uniforms.'],
  'Dry Cleaning'         => ['bi-gem', 'Gentle cleaning for suits, barong, gowns and delicate wear.'],
];
$TINT = [['#e3f1fb', '#1b6ca8'], ['#dcf7f3', '#0b8a7d'], ['#ffeadb', '#c2570c'], ['#ece6fb', '#6b4fc4']];

$services = q('SELECT * FROM fn_list_services()')->fetchAll();
usort($services, fn($a, $b) => [$a['category'] !== 'Laundry', $a['category'], $a['id']] <=> [$b['category'] !== 'Laundry', $b['category'], $b['id']]);
$groups = [];
foreach ($services as $s) $groups[$s['category'] ?: 'Laundry'][] = $s;
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#0b2e49">
  <meta name="description" content="Wash, dry, fold, press and dry cleaning in Sto. Tomas City, Batangas. See our services and prices, book a pick-up or delivery, and track your laundry online.">
  <title>Bubbles Laundry Services - Sto. Tomas City, Batangas</title>
  <link rel="icon" type="image/png" href="assets/image/logo.png">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <link href="assets/css/landing.css" rel="stylesheet">
</head>

<body data-bs-spy="scroll" data-bs-target="#publicNav" data-bs-root-margin="-30% 0px -60% 0px" data-bs-smooth-scroll="true" tabindex="0">

  <?php $navBase = ''; include 'includes/public_nav.php'; ?>

  <!-- HOME -->
  <header id="home" class="container pt-4">
    <div class="hero land-hero">
      <div class="row align-items-center g-4">
        <div class="col-lg-7">
          <span class="pill mb-3"><i class="bi bi-geo-alt-fill"></i> Poblacion II, Sto. Tomas City, Batangas</span>
          <h1>Fresh clothes,<br>zero hassle.</h1>
          <p class="lead mt-3 mb-4">Wash, dry, fold, press and dry cleaning, done with care. Drop it off, or let us pick it up and deliver it back to your door.</p>
          <div class="d-flex flex-wrap gap-2 mb-4">
            <a class="btn btn-accent btn-lg" href="#book"><i class="bi bi-calendar2-check"></i> Book a pick-up</a>
            <a class="btn btn-glass btn-lg" href="#pricing">View prices</a>
          </div>
          <form class="hero-track" action="track.php" method="get">
            <label class="small fw-semibold mb-1 d-block" for="heroRef"><i class="bi bi-search"></i> Already have a claim stub? Track your laundry</label>
            <div class="input-group">
              <input id="heroRef" name="ref" class="form-control" placeholder="Reference no. (example: BLS-0001)" maxlength="20" required>
              <button class="btn btn-accent">Check status</button>
            </div>
          </form>
        </div>
        <div class="col-lg-5">
          <img class="hero-img" alt="Washing machine with laundry and soap bubbles" src="assets/image/hero.png?v=2">
        </div>
      </div>
    </div>

    <div class="row g-4 mt-2 pt-3">
      <?php foreach ([
        ['bi-truck', '#e3f1fb', '#1b6ca8', 'Free pick-up and delivery', 'Within Poblacion, for 2 loads or more.'],
        ['bi-clock', '#dcf7f3', '#0b8a7d', 'Open every day', '7:00 AM to 7:00 PM, including weekends.'],
        ['bi-geo-alt', '#ffeadb', '#c2570c', 'Track it online', 'See if your laundry is washing, drying or ready.'],
        ['bi-receipt', '#ece6fb', '#6b4fc4', 'Clear prices', 'Priced per load, per kilo or per piece. No surprises.'],
      ] as [$ic, $bg, $fg, $h, $p]): ?>
        <div class="col-sm-6 col-lg-3">
          <div class="feat">
            <div class="sico" style="background:<?= $bg ?>;color:<?= $fg ?>"><i class="bi <?= $ic ?>"></i></div>
            <div>
              <h3><?= e($h) ?></h3>
              <p><?= e($p) ?></p>
            </div>
          </div>
        </div>
      <?php endforeach ?>
    </div>
  </header>

  <!-- SERVICES -->
  <section id="services" class="land-section">
    <div class="container">
      <div class="section-head center">
        <span class="eyebrow">What we do</span>
        <h2 class="land-h">Our services</h2>
        <p class="land-sub">From everyday loads to bulky bedding and special pieces, every order is handled with the right care.</p>
      </div>
      <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4 justify-content-center">
        <?php foreach ($services as $i => $s):
          [$ic, $desc] = $INFO[$s['name']] ?? [($s['category'] === 'Dry Cleaning' ? 'bi-gem' : 'bi-basket'), 'Ask our staff about this service.'];
          [$bg, $fg] = $TINT[$i % count($TINT)];
        ?>
          <div class="col">
            <div class="card svc-card">
              <div class="card-body">
                <div class="sico" style="background:<?= $bg ?>;color:<?= $fg ?>"><i class="bi <?= e($ic) ?>"></i></div>
                <h3><?= e($s['name']) ?></h3>
                <p><?= e($desc) ?></p>
                <span class="svc-tag">per <?= e($s['unit']) ?></span>
              </div>
            </div>
          </div>
        <?php endforeach ?>
      </div>
    </div>
  </section>

  <!-- PRICING -->
  <section id="pricing" class="land-section land-alt">
    <div class="container">
      <div class="section-head">
        <span class="eyebrow">Pricing</span>
        <h2 class="land-h">Clear prices before you drop off</h2>
        <p class="land-sub">All prices are in Philippine peso and listed per load, per kilo or per piece.</p>
      </div>
      <div class="row g-4">
        <div class="col-lg-8">
          <div class="card">
            <div class="table-responsive">
              <table class="table price-table mb-0">
                <tbody>
                  <?php foreach ($groups as $cat => $rows): ?>
                    <tr class="grp"><td colspan="2"><?= e($cat) ?></td></tr>
                    <?php foreach ($rows as $s): ?>
                      <tr>
                        <td><?= e($s['name']) ?></td>
                        <td class="amt"><?= e(money($s['price'])) ?> <small>/ <?= e($s['unit']) ?></small></td>
                      </tr>
                    <?php endforeach ?>
                  <?php endforeach ?>
                  <?php if (!$services): ?>
                    <tr><td colspan="2" class="text-center text-muted py-4">Prices will be posted soon.</td></tr>
                  <?php endif ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <div class="col-lg-4">
          <div class="card h-100">
            <div class="card-body">
              <div class="fw-bold mb-3">Good to know</div>
              <div class="info-row"><i class="bi bi-truck"></i><span>Delivery fee: <?php foreach (DELIVERY_AREAS as $a) echo '<br>' . e($a['label']) . ': ' . money($a['fee']); ?><br>Free in Poblacion for <?= FREE_MIN_LOADS ?> loads or more.<br>Same day delivery: add <?= money(SAME_DAY_FEE) ?>. Conditions may apply.</span></div>
              <div class="info-row"><i class="bi bi-basket"></i><span>1 load = maximum of 7 kg. Dry cleaning takes 2-3 days.</span></div>
              <div class="info-row"><i class="bi bi-credit-card"></i><span>At the shop we accept cash, GCash, QRPh, credit and debit cards.</span></div>
              <div class="info-row"><i class="bi bi-cash-coin"></i><span>Cash: pay our rider on delivery. Online: pay right after ordering.</span></div>
              <div class="info-row"><i class="bi bi-info-circle"></i><span>Final price depends on your laundry's weight or count. We confirm it when we receive it.</span></div>
              <div class="info-row"><i class="bi bi-chat-dots"></i><span>Have a special item such as a rug or a gown? Call us and we will quote it.</span></div>
              <a class="btn btn-primary w-100 mt-2" href="#book">Book now</a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- BOOK -->
  <section id="book" class="land-section">
    <div class="container">
      <div class="section-head center">
        <span class="eyebrow">How it works</span>
        <h2 class="land-h">Book in a few taps</h2>
        <p class="land-sub">Create a free account once, then place pick-up or delivery orders any time.</p>
      </div>
      <div class="row g-4 mb-4">
        <?php foreach ([
          ['Create an account', 'Sign up with your name, mobile number and address. It only takes a minute.'],
          ['Choose your service', 'Pick a service, enter how many loads, kilos or pieces, and choose pick-up or delivery.'],
          ['We take care of it', 'Bring your laundry to the shop, or wait for our rider if you chose delivery.'],
          ['Track and collect', 'Follow your order with its reference number, then claim it when it is ready.'],
        ] as $n => [$h, $p]): ?>
          <div class="col-sm-6 col-lg-3">
            <div class="card h-100">
              <div class="card-body">
                <div class="step-n mb-3"><?= $n + 1 ?></div>
                <h3 class="h6 fw-bold"><?= e($h) ?></h3>
                <p class="page-sub mb-0"><?= e($p) ?></p>
              </div>
            </div>
          </div>
        <?php endforeach ?>
      </div>

      <div class="cta-band">
        <div class="row align-items-center g-3">
          <div class="col-lg-7">
            <h3 class="h4 fw-bold mb-1">Ready for fresh laundry?</h3>
            <p class="mb-0 opacity-75">Prefer to talk to someone? Call <?php foreach ($PHONES as $i => [$label, $tel]): ?><?= $i ? ' or ' : '' ?><a class="text-white fw-semibold" href="tel:<?= e($tel) ?>"><?= e($label) ?></a><?php endforeach ?>.</p>
          </div>
          <div class="col-lg-5 d-flex flex-wrap gap-2 justify-content-lg-end">
            <a class="btn btn-accent btn-lg" href="auth.php?mode=signup">Create an account</a>
            <a class="btn btn-glass btn-lg" href="auth.php">Log in</a>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- LOCATION -->
  <section id="location" class="land-section land-alt">
    <div class="container">
      <div class="section-head">
        <span class="eyebrow">Find us</span>
        <h2 class="land-h">Visit our shop</h2>
        <p class="land-sub">Walk in any day of the week, or let us come to you within Poblacion.</p>
      </div>
      <div class="row g-4">
        <div class="col-lg-7">
          <div class="card map-card h-100">
            <iframe src="<?= e($MAP_EMBED) ?>" title="Map showing the location of Bubbles Laundry Services" loading="lazy" allowfullscreen referrerpolicy="no-referrer-when-downgrade"></iframe>
          </div>
        </div>
        <div class="col-lg-5">
          <div class="card h-100">
            <div class="card-body">
              <div class="fw-bold fs-5 mb-3">Bubbles Laundry Services</div>
              <div class="info-row"><i class="bi bi-geo-alt"></i><span><?= e($SHOP_ADDRESS) ?></span></div>
              <div class="info-row"><i class="bi bi-clock"></i><span><?= e($SHOP_HOURS) ?></span></div>
              <div class="info-row"><i class="bi bi-telephone"></i><span><?php foreach ($PHONES as $i => [$label, $tel]): ?><?= $i ? ' / ' : '' ?><a href="tel:<?= e($tel) ?>"><?= e($label) ?></a><?php endforeach ?></span></div>
              <div class="info-row"><i class="bi bi-truck"></i><span>Free pick-up and delivery within Poblacion (min. 2 loads).</span></div>
              <div class="d-flex flex-wrap gap-2 mt-3">
                <a class="btn btn-primary" href="<?= e($MAP_DIRS) ?>" target="_blank" rel="noopener"><i class="bi bi-signpost-2"></i> Get directions</a>
                <a class="btn btn-outline-primary" href="<?= e($MAP_OPEN) ?>" target="_blank" rel="noopener">Open in Google Maps</a>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <footer class="land-foot">
    <div class="container d-flex flex-wrap justify-content-between gap-2">
      <span class="fw-semibold text-white">Bubbles Laundry Services</span>
      <span><?= e($SHOP_ADDRESS) ?></span>
      <span><a href="track.php">Track an order</a> &middot; <a href="auth.php">Log in</a></span>
    </div>
  </footer>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.querySelectorAll('#publicNav .nav-link').forEach(function(a) {
      a.addEventListener('click', function() {
        var c = document.getElementById('nav');
        if (c.classList.contains('show')) bootstrap.Collapse.getOrCreateInstance(c).hide();
      });
    });
  </script>
</body>

</html>