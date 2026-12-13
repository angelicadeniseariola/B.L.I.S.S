<?php
// Navbar for visitors who are not logged in.
// $navBase is '' on index.php (same-page anchors) and 'index.php' on other pages.
$navBase  = $navBase ?? '';
$navItems = ['home' => 'Home', 'services' => 'Services', 'pricing' => 'Pricing', 'book' => 'Book', 'location' => 'Location'];
?>
<nav class="navbar navbar-expand-md navbar-dark bliss-nav sticky-top py-0">
  <div class="container">
    <a class="navbar-brand brand" href="<?= e($navBase) ?>#home">
      <img src="assets/image/logo.png" height="40" alt="Bubbles Laundry Services logo" style="border-radius:8px">
      <span class="brand-text">B.L.I.S.S.<small>Bubbles Laundry</small></span>
    </a>

    <button class="navbar-toggler ms-auto" type="button" data-bs-toggle="collapse" data-bs-target="#nav"
      aria-controls="nav" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>

    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav mx-auto" id="publicNav">
        <?php foreach ($navItems as $id => $label): ?>
          <li class="nav-item"><a class="nav-link" href="<?= e($navBase) ?>#<?= e($id) ?>"><?= e($label) ?></a></li>
        <?php endforeach ?>
      </ul>

      <div class="d-flex align-items-center gap-2 pb-2 pb-md-0">
        <a class="btn btn-glass btn-sm" href="track.php"><i class="bi bi-search"></i> Track order</a>
        <a class="btn btn-glass btn-sm" href="auth.php">Log in</a>
        <a class="btn btn-accent btn-sm" href="auth.php?mode=signup">Sign up</a>
      </div>
    </div>
  </div>
</nav>