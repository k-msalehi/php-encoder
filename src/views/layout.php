<?php
/** @var string $title @var string $active @var string $content @var array $flashes @var string|null $admin */
$flashIcon = ['success' => 'check', 'error' => 'alert', 'warning' => 'alert', 'info' => 'info'];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> · PYP Encoder</title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<script src="<?= e(asset('app.js')) ?>" defer></script>
</head>
<body class="<?= $admin !== null ? 'app' : 'auth-body' ?>">
<?php if ($admin !== null): ?>
<a class="skip-link" href="#main">Skip to content</a>
<div class="shell">
  <aside class="sidebar">
    <a class="brand" href="<?= e(url('dashboard')) ?>">
      <span class="brand-mark"><?= icon('lock', 20) ?></span>
      <span class="brand-text"><strong>PYP Encoder</strong><small>ProtectYourePHP UI</small></span>
    </a>
    <nav class="nav" aria-label="Main navigation">
      <?php foreach (nav_items() as $key => [$label, $ico]): ?>
        <a class="nav-link<?= $active === $key ? ' is-active' : '' ?>" href="<?= e(url($key)) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
          <?= icon($ico, 18) ?><span><?= e($label) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <div class="who"><span class="who-label">Signed in as</span><span class="who-name"><?= e($admin) ?></span></div>
      <form method="post" action="<?= e(url('logout')) ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-ghost btn-sm btn-block"><?= icon('logout', 16) ?> Sign out</button>
      </form>
    </div>
  </aside>
  <div class="main-area">
    <main class="main" id="main" tabindex="-1">
      <?php foreach ($flashes as $f): $ft = in_array($f['type'], ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info'; ?>
        <div class="flash flash-<?= e($ft) ?>" role="<?= $ft === 'error' || $ft === 'warning' ? 'alert' : 'status' ?>">
          <?= icon($flashIcon[$ft], 18) ?><div><?= e($f['message']) ?></div>
        </div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<?php else: ?>
<main class="auth-wrap">
  <div class="auth-card">
    <div class="auth-brand">
      <span class="brand-mark"><?= icon('lock', 22) ?></span>
      <div><strong>PYP Encoder</strong><small>ProtectYourePHP web UI</small></div>
    </div>
    <?php foreach ($flashes as $f): $ft = in_array($f['type'], ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info'; ?>
      <div class="flash flash-<?= e($ft) ?>" role="<?= $ft === 'error' || $ft === 'warning' ? 'alert' : 'status' ?>">
        <?= icon($flashIcon[$ft], 18) ?><div><?= e($f['message']) ?></div>
      </div>
    <?php endforeach; ?>
    <?= $content ?>
  </div>
  <p class="auth-foot">ProtectYourePHP encoder · self-hosted admin</p>
</main>
<?php endif; ?>
</body>
</html>
