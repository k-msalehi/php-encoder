<?php
/** @var array $license @var string $key @var string $status @var array $projects @var string $endpoint */
$domains = array_values(array_map('strval', (array)($license['domains'] ?? [])));
$projId = (string)($license['project'] ?? '');
$projName = $projects[$projId]['project']['name'] ?? $projId;
$ttl = (int)($license['ttl'] ?? 3600);
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><a href="<?= e(url('licenses')) ?>">Licenses</a> / <?= e((string)($license['id'] ?? '')) ?></p>
    <h1><?= e(($license['customer'] ?? '') !== '' ? $license['customer'] : 'License') ?> <?= status_badge($status) ?></h1>
    <p class="subtitle"><?= e($projName) ?> · <span class="mono"><?= e($projId) ?></span></p>
  </div>
  <div class="page-actions">
    <a class="btn" href="<?= e(url('license', ['id' => $key, 'action' => 'edit'])) ?>"><?= icon('edit', 16) ?> Edit</a>
    <?php if ($status === 'revoked'): ?>
      <form method="post" action="<?= e(url('license', ['id' => $key])) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="restore">
        <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Restore license</button>
      </form>
    <?php else: ?>
      <form method="post" action="<?= e(url('license', ['id' => $key])) ?>" data-confirm="Revoke this license? Installations are refused after their cached license answer expires.">
        <?= csrf_field() ?><input type="hidden" name="action" value="revoke">
        <button type="submit" class="btn btn-warning"><?= icon('alert', 16) ?> Revoke</button>
      </form>
    <?php endif; ?>
    <form method="post" action="<?= e(url('license', ['id' => $key])) ?>" data-confirm="Delete this license permanently? This cannot be undone.">
      <?= csrf_field() ?><input type="hidden" name="action" value="delete">
      <button type="submit" class="btn btn-danger-ghost"><?= icon('trash', 16) ?> Delete</button>
    </form>
  </div>
</div>

<section class="card key-card">
  <div class="card-head"><h2><?= icon('key', 18) ?> License key</h2></div>
  <div class="copy-row">
    <input class="mono license-key" type="text" value="<?= e($key) ?>" readonly aria-label="License key" id="license-key">
    <?= copy_button($key, 'Copy key') ?>
  </div>
  <p class="hint">Send this key to your customer. On first visit to the encoded application they are redirected to the package's <code>pyp/activate.php</code>, enter the key, and the loader stores it for this installation.</p>
</section>

<section class="card" id="domains">
  <div class="card-head">
    <h2><?= icon('shield', 18) ?> Allowed domains</h2>
    <span class="muted"><?= count($domains) ?> allowed <?= count($domains) === 1 ? 'domain' : 'domains' ?></span>
  </div>
  <p class="muted">The encoded files may only run on these hostnames (in addition to the other restrictions below). An empty list means <strong>no domain restriction</strong>.</p>

  <?php if (!$domains): ?>
    <div class="callout callout-warn"><?= icon('alert', 18) ?><div><strong>No domain restriction.</strong> This license works on any domain. Add at least one domain to bind it to your customer's site.</div></div>
  <?php else: ?>
    <ul class="domain-list">
      <?php foreach ($domains as $d): ?>
        <li>
          <span class="domain-name mono"><?= icon('check', 16) ?><?= e($d) ?></span>
          <form method="post" action="<?= e(url('license', ['id' => $key])) ?>#domains" data-confirm="Remove <?= e($d) ?> from the allowed domains?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="domain_remove">
            <input type="hidden" name="domain" value="<?= e($d) ?>">
            <button type="submit" class="btn btn-sm btn-danger-ghost"><?= icon('trash', 14) ?> Remove</button>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <form method="post" action="<?= e(url('license', ['id' => $key])) ?>#domains" class="domain-add">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="domain_add">
    <div class="field">
      <label for="new-domain">Add an allowed domain</label>
      <div class="input-row">
        <input id="new-domain" name="domain" class="mono" required placeholder="example.com or *.example.com" autocomplete="off" spellcheck="false">
        <button type="submit" class="btn btn-primary"><?= icon('plus', 16) ?> Add domain</button>
      </div>
    </div>
  </form>

  <div class="callout callout-info">
    <?= icon('info', 18) ?>
    <div>
      <strong>How matching works:</strong> <code>example.com</code> matches exactly that hostname. <code>*.example.com</code> matches subdomains such as <code>shop.example.com</code> but <em>not</em> the bare <code>example.com</code> — add both lines if you need both. Ports are ignored. Changes apply when the installation's cached license answer expires (cache time: <?= $ttl ?> s<?= $ttl > 0 ? ' ≈ ' . e((string)round($ttl / 60, 1)) . ' min' : '' ?>).
    </div>
  </div>
</section>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>Restrictions &amp; behaviour</h2></div>
    <dl class="details">
      <div><dt>Expiry</dt><dd><?= !empty($license['expires_at']) ? e(format_date((string)$license['expires_at'])) : '<span class="muted">Never expires</span>' ?></dd></div>
      <div><dt>Support until</dt><dd><?= !empty($license['support_until']) ? e(format_date((string)$license['support_until'], false)) : '<span class="muted">—</span>' ?></dd></div>
      <div><dt>Updates until</dt><dd><?= !empty($license['updates_until']) ? e(format_date((string)$license['updates_until'], false)) : '<span class="muted">—</span>' ?></dd></div>
      <div><dt>Cache time (TTL)</dt><dd><?= $ttl ?> seconds — how long an installation runs on its cached answer</dd></div>
      <div><dt>Server IPs</dt><dd><?= !empty($license['ips']) ? '<code>' . e(implode(', ', (array)$license['ips'])) . '</code>' : '<span class="muted">Any IP</span>' ?></dd></div>
      <div><dt>MAC addresses</dt><dd><?= !empty($license['macs']) ? '<code>' . e(implode(', ', (array)$license['macs'])) . '</code>' : '<span class="muted">Any MAC</span>' ?></dd></div>
      <div><dt>Installation paths</dt><dd><?= !empty($license['paths']) ? '<code>' . e(implode(', ', (array)$license['paths'])) . '</code>' : '<span class="muted">Any path</span>' ?></dd></div>
      <div><dt>CLI runs without domain</dt><dd><?= ($license['cli'] ?? true) !== false ? 'Allowed — CLI runs skip the domain check' : 'Not allowed — CLI runs must set <code>PYP_DOMAIN</code>' ?></dd></div>
      <div><dt>Refused message</dt><dd><?= ($license['message'] ?? '') !== '' ? e($license['message']) : '<span class="muted">encoder / loader default</span>' ?></dd></div>
    </dl>
  </section>

  <section class="card">
    <div class="card-head"><h2>License details</h2></div>
    <dl class="details">
      <div><dt>Project</dt><dd><?= e($projName) ?> <span class="mono muted">(<?= e($projId) ?>)</span></dd></div>
      <div><dt>License ID</dt><dd class="mono"><?= e((string)($license['id'] ?? '')) ?></dd></div>
      <div><dt>Customer</dt><dd><?= e(($license['customer'] ?? '') !== '' ? $license['customer'] : '—') ?></dd></div>
      <div><dt>E-mail</dt><dd><?= e(($license['email'] ?? '') !== '' ? $license['email'] : '—') ?></dd></div>
      <div><dt>Type</dt><dd><?= e(($license['type'] ?? '') !== '' ? $license['type'] : '—') ?></dd></div>
      <div><dt>Created</dt><dd><?= e(format_date($license['created_at'] ?? null)) ?></dd></div>
      <div><dt>Updated</dt><dd><?= e(format_date($license['updated_at'] ?? null)) ?></dd></div>
      <div><dt>Internal note</dt><dd><?= ($license['note'] ?? '') !== '' ? nl2br(e($license['note'])) : '<span class="muted">—</span>' ?></dd></div>
    </dl>
    <p class="hint">Revoking takes effect when an installation's cached answer expires (at most the cache time). Deleting is immediate for new checks and cannot be undone.</p>
    <p class="hint">This license is served by the built-in endpoint <code><?= e($endpoint) ?></code>. Builds must be encoded with that URL to use it.</p>
  </section>
</div>
