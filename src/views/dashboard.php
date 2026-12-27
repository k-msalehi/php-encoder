<?php
/** @var int $projectCount @var int $licenseCount @var array $licenseCounts @var int $buildCount @var array $recentBuilds @var array $checks @var string $endpoint */
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Overview</p>
    <h1>Dashboard</h1>
    <p class="subtitle">Encode PHP files and WordPress plugins into licensed builds backed by your own license endpoint.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-primary" href="<?= e(url('encode')) ?>"><?= icon('lock', 16) ?> Encode files</a>
  </div>
</div>

<div class="stats">
  <a class="stat card-link" href="<?= e(url('projects')) ?>">
    <span class="stat-label">Projects</span>
    <span class="stat-value"><?= (int)$projectCount ?></span>
    <span class="stat-sub">Signing keys &amp; project secrets</span>
  </a>
  <a class="stat card-link" href="<?= e(url('licenses')) ?>">
    <span class="stat-label">Licenses</span>
    <span class="stat-value"><?= (int)$licenseCount ?></span>
    <span class="stat-sub"><?= (int)$licenseCounts['active'] ?> active · <?= (int)$licenseCounts['expired'] ?> expired · <?= (int)$licenseCounts['revoked'] ?> revoked</span>
  </a>
  <a class="stat card-link" href="<?= e(url('builds')) ?>">
    <span class="stat-label">Builds</span>
    <span class="stat-value"><?= (int)$buildCount ?></span>
    <span class="stat-sub">Packages ready to download</span>
  </a>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head">
      <h2>How it works</h2>
    </div>
    <ol class="steps">
      <li>
        <span class="step-n">1</span>
        <div>
          <strong>Create or import a project</strong>
          <p>A project owns the encryption secret and Ed25519 signing keys. <a href="<?= e(url('projects')) ?>">Projects →</a></p>
        </div>
      </li>
      <li>
        <span class="step-n">2</span>
        <div>
          <strong>Encode with a license server URL</strong>
          <p>Every PHP file gets its own key. Part of each key is only issued by your license endpoint after a signed license check. <a href="<?= e(url('encode')) ?>">Encode →</a></p>
        </div>
      </li>
      <li>
        <span class="step-n">3</span>
        <div>
          <strong>Create a license and allow domains</strong>
          <p>Restrict the license to domains such as <code>example.com</code> or <code>*.example.com</code>, plus optional expiry, IP, MAC and path limits. <a href="<?= e(url('licenses')) ?>">Licenses →</a></p>
        </div>
      </li>
      <li>
        <span class="step-n">4</span>
        <div>
          <strong>Install and activate</strong>
          <p>Unlicensed visitors are redirected to <code>pyp/activate.php</code> inside the package, enter their key once, and continue.</p>
        </div>
      </li>
    </ol>
  </section>

  <section class="card">
    <div class="card-head">
      <h2>Built-in license endpoint</h2>
      <a class="btn btn-sm" href="<?= e(url('guide')) ?>"><?= icon('book', 15) ?> Setup guide</a>
    </div>
    <p class="muted">Builds encoded with this URL request their key share here. It answers the signed PYP license protocol directly from this app.</p>
    <div class="copy-row">
      <input class="mono" type="text" value="<?= e($endpoint) ?>" readonly aria-label="Built-in license endpoint URL" id="endpoint-url">
      <?= copy_button($endpoint) ?>
    </div>
    <p class="hint">Customer servers must be able to reach this URL over HTTPS. Set the public base URL in <a href="<?= e(url('settings')) ?>">Settings</a> if it is detected incorrectly (reverse proxy, subfolder).</p>
    <div class="callout callout-info">
      <?= icon('info', 18) ?>
      <div>
        <strong>WordPress ready.</strong> Plugin and theme headers are kept at the top of encoded PHP files, so WordPress still lists and activates the plugin. Non-PHP files (assets, readme, translations) are copied unchanged.
      </div>
    </div>
  </section>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head">
      <h2>Recent builds</h2>
      <?php if ($recentBuilds): ?><a class="btn btn-sm" href="<?= e(url('builds')) ?>">All builds</a><?php endif; ?>
    </div>
    <?php if (!$recentBuilds): ?>
      <p class="empty">No builds yet. <a href="<?= e(url('encode')) ?>">Encode your first files</a> to get a licensed ZIP package.</p>
    <?php else: ?>
      <div class="list">
        <?php foreach ($recentBuilds as $b): ?>
          <div class="list-row">
            <div class="list-main">
              <a class="list-title mono" href="<?= e(url('build', ['id' => $b['id']])) ?>"><?= e($b['id']) ?></a>
              <span class="list-sub"><?= e($b['project_name'] ?? '') ?> · <?= e($b['source_label'] ?? '') ?> · <?= e(format_date($b['created_at'] ?? null)) ?></span>
            </div>
            <div class="list-actions">
              <span class="badge"><?= (int)($b['stats']['php'] ?? 0) ?> PHP</span>
              <a class="btn btn-sm" href="<?= e(url('builds', ['download' => $b['id']])) ?>"><?= icon('download', 15) ?> ZIP</a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head">
      <h2>System checks</h2>
    </div>
    <ul class="check-list">
      <?php foreach ($checks as [$label, $ok, $note]): ?>
        <li class="<?= $ok ? 'ok' : 'bad' ?>">
          <span class="check-ico"><?= icon($ok ? 'check' : 'alert', 16) ?></span>
          <span class="check-main"><strong><?= e($label) ?></strong><small><?= e($note) ?></small></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
