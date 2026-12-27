<?php
/** @var string $endpoint @var string $baseUrl @var array $roots @var int $retentionDays @var string $dataDir */
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Configuration</p>
    <h1>Settings</h1>
    <p class="subtitle">Public URL, administrator password and runtime information.</p>
  </div>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2><?= icon('home', 18) ?> Public base URL</h2></div>
    <form method="post" action="<?= e(url('settings')) ?>" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_base_url">
      <div class="field">
        <label for="base_url">Base URL of this encoder</label>
        <input id="base_url" name="base_url" type="url" class="mono" value="<?= e((string)(settings()['base_url'] ?? '')) ?>" placeholder="Auto-detected: <?= e($baseUrl) ?>">
        <span class="hint">Used to build the built-in license endpoint URL. Leave empty for automatic detection (current: <code><?= e($baseUrl) ?></code>). Set it explicitly when this app runs behind a reverse proxy or under a path that is rewritten.</span>
      </div>
      <button type="submit" class="btn btn-primary">Save base URL</button>
    </form>
    <div class="field spaced">
      <label for="settings-endpoint">Built-in license endpoint</label>
      <div class="copy-row">
        <input id="settings-endpoint" class="mono" type="text" value="<?= e($endpoint) ?>" readonly>
        <?= copy_button($endpoint) ?>
      </div>
      <span class="hint">Set <code>ENCODER_BASE_URL</code> in the environment to override this from outside the UI (it takes precedence over the automatic value).</span>
    </div>
  </section>

  <section class="card">
    <div class="card-head"><h2><?= icon('lock', 18) ?> Change password</h2></div>
    <form method="post" action="<?= e(url('settings')) ?>" class="form" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <div class="field">
        <label for="current_password">Current password</label>
        <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
      </div>
      <div class="field">
        <label for="new_password">New password</label>
        <input id="new_password" name="new_password" type="password" required minlength="10" autocomplete="new-password">
        <span class="hint">At least 10 characters.</span>
      </div>
      <div class="field">
        <label for="new_password_confirm">Repeat new password</label>
        <input id="new_password_confirm" name="new_password_confirm" type="password" required minlength="10" autocomplete="new-password">
      </div>
      <button type="submit" class="btn">Change password</button>
    </form>
  </section>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2><?= icon('folder', 18) ?> Source folders &amp; storage</h2></div>
    <dl class="details">
      <div><dt>Allowed source roots</dt><dd><?php foreach ($roots as $r): ?><div><code><?= e($r) ?></code></div><?php endforeach; ?><span class="hint">Configure with <code>ENCODER_SOURCE_ROOTS</code> (colon separated).</span></dd></div>
      <div><dt>Data directory</dt><dd><code><?= e($dataDir) ?></code><span class="hint">Outside the public document root. Set <code>ENCODER_DATA_DIR</code> to move it.</span></dd></div>
      <div><dt>Build &amp; upload retention</dt><dd><?= (int)$retentionDays > 0 ? (int)$retentionDays . ' days' : 'Keep forever' ?><span class="hint"><code>ENCODER_RETENTION_DAYS</code> (0 = keep forever).</span></dd></div>
      <div><dt>Max files per source</dt><dd><?= (int)(getenv('ENCODER_MAX_FILES') ?: 20000) ?><span class="hint"><code>ENCODER_MAX_FILES</code></span></dd></div>
    </dl>
  </section>

  <section class="card">
    <div class="card-head"><h2><?= icon('info', 18) ?> About</h2></div>
    <dl class="details">
      <div><dt>Encoder UI version</dt><dd><?= e(APP_VERSION) ?></dd></div>
      <div><dt>ProtectYourePHP encoder</dt><dd><?= e(Pyp\Loader::VERSION) ?> (vendored, MIT)</dd></div>
      <div><dt>PHP</dt><dd><?= e(PHP_VERSION) ?> · sodium <?= extension_loaded('sodium') ? 'yes' : 'no' ?> · tokenizer <?= extension_loaded('tokenizer') ? 'yes' : 'no' ?> · zip <?= class_exists('ZipArchive') ? 'yes' : 'no' ?></dd></div>
      <div><dt>Session idle timeout</dt><dd><?= (int)(getenv('ENCODER_SESSION_IDLE') ?: 43200) ?> seconds</dd></div>
    </dl>
    <p class="hint">The built-in license store is <code>data/licenses.json</code>, readable only by the web server user (mode 0600). It contains project signing secrets — back it up with <code>data/config.json</code> and the <code>data/projects/</code> folder.</p>
  </section>
</div>
