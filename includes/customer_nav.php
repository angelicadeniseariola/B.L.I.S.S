<?php
$cid     = (int)($_SESSION['c']['customer_id'] ?? 0);
$current = basename($_SERVER['SCRIPT_NAME']);

$notifs = q('SELECT * FROM fn_customer_notifications(?::int)', [$cid])->fetchAll();
$unread = (int)q('SELECT fn_unread_count(?::int)', [$cid])->fetchColumn();

$cLinks = [
  ['account.php',         'bi-speedometer2', 'Dashboard',   $current === 'account.php'],
  ['account.php#orders',  'bi-basket',       'My Orders',   false],
  ['track.php',           'bi-search',       'Track Order', $current === 'track.php'],
];
?>
<style>
  .bell-btn { position: relative; color: #cfe3f1; border: 0; background: transparent; font-size: 1.25rem; padding: .35rem .6rem; border-radius: 999px }
  .bell-btn:hover, .bell-btn.show { color: #fff; background: rgba(255, 255, 255, .12) }
  .bell-badge { position: absolute; top: 0; right: 0; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px; background: var(--orange); color: #1f1200; font-size: .68rem; font-weight: 700; line-height: 18px; text-align: center }
  .notif-menu { width: min(360px, 92vw); padding: 0; border-radius: 14px; overflow: hidden; border: 1px solid var(--line); box-shadow: var(--shadow) }
  .notif-menu .head { padding: .75rem 1rem; font-weight: 700; border-bottom: 1px solid var(--line); background: #fff }
  .notif-list { max-height: 360px; overflow-y: auto }
  .notif { display: block; white-space: normal; padding: .7rem 1rem; border-bottom: 1px solid #eef3f7; color: var(--ink); text-decoration: none; font-size: .82rem }
  .notif:hover { background: #f3f9fd; color: var(--ink) }
  .notif.unread { background: #eef8f7; border-left: 3px solid var(--aqua); font-weight: 600 }
  .notif time { display: block; color: var(--muted); font-size: .72rem; font-weight: 400; margin-top: .15rem }
  @media (max-width: 575.98px) {
    .bell-wrap { position: static }
    .bell-wrap .notif-menu { position: absolute !important; top: 100% !important; left: .5rem !important; right: .5rem !important; bottom: auto !important; transform: none !important; width: auto !important; margin-top: .35rem !important }
    .notif-list { max-height: 60vh }
  }
</style>

<nav class="navbar navbar-expand-md navbar-dark bliss-nav sticky-top py-0">
  <div class="container">
    <a class="navbar-brand brand" href="account.php">
      <img src="assets/image/logo.png" height="40" alt="Bubbles Laundry Services logo" style="border-radius:8px">
      <span class="brand-text">B.L.I.S.S.<small>Bubbles Laundry</small></span>
    </a>

    <div class="d-flex align-items-center gap-1 ms-auto ms-md-0 order-md-last">
      <div class="dropdown bell-wrap">
        <button id="bellBtn" class="bell-btn" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications<?= $unread ? ' (' . $unread . ' unread)' : '' ?>">
          <i class="bi bi-bell<?= $unread ? '-fill' : '' ?>"></i>
          <?php if ($unread): ?><span id="bellBadge" class="bell-badge"><?= $unread > 9 ? '9+' : $unread ?></span><?php endif ?>
        </button>
        <div class="dropdown-menu dropdown-menu-end notif-menu">
          <div class="head">Notifications</div>
          <div class="notif-list">
            <?php foreach ($notifs as $n): ?>
              <a class="notif<?= $n['is_read'] ? '' : ' unread' ?>" href="<?= $n['ref'] ? 'track.php?ref=' . e(urlencode($n['ref'])) : 'account.php' ?>">
                <?= e($n['message']) ?>
                <time datetime="<?= e($n['created_at']) ?>"><?= e(date('M j, g:i A', strtotime($n['created_at']))) ?></time>
              </a>
            <?php endforeach;
            if (!$notifs) echo '<div class="text-center text-muted small py-4">No notifications yet. We will tell you here when your laundry moves to the next step.</div>'; ?>
          </div>
        </div>
      </div>
      <button class="navbar-toggler d-md-none" type="button" data-bs-toggle="collapse" data-bs-target="#nav"
        aria-controls="nav" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
    </div>

    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav mx-auto">
        <?php foreach ($cLinks as [$href, $ic, $label, $on]): ?>
          <li class="nav-item"><a class="nav-link<?= $on ? ' active' : '' ?>" href="<?= e($href) ?>"><i class="bi <?= $ic ?>"></i> <?= e($label) ?></a></li>
        <?php endforeach ?>
      </ul>
      <div class="d-flex align-items-center gap-2 pb-2 pb-md-0">
        <span class="small text-white-50 d-none d-lg-inline"><i class="bi bi-person-circle"></i> <?= e($_SESSION['c']['name']) ?></span>
        <a class="btn btn-accent btn-sm" href="auth.php?a=logout"><i class="bi bi-box-arrow-right"></i> Log out</a>
      </div>
    </div>
  </div>
</nav>

<script>
  (function() {
    var btn = document.getElementById('bellBtn');
    if (!btn) return;
    btn.addEventListener('shown.bs.dropdown', function() {
      var badge = document.getElementById('bellBadge');
      if (!badge) return;
      var fd = new FormData();
      fd.append('csrf', <?= json_encode($_SESSION['csrf']) ?>);
      fd.append('a', 'read');
      fetch('notify.php', {method: 'POST', body: fd, credentials: 'same-origin'})
        .then(function(r) { if (r.ok) { badge.remove(); btn.querySelector('i').className = 'bi bi-bell'; } });
    });
  })();
</script>