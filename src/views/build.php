<?php
/** @var array $meta @var string $endpoint */
$s = (array)$meta['stats'];
$o = (array)$meta['options'];
$wp = (array)($meta['wp_headers'] ?? []);
$ext = $meta['external'] ?? null;
$hasServer = !empty($meta['server_url']);
$licenseUrlForBuild = (string)($meta['server_url'] ?? '');
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><a href="<?= e(url('builds')) ?>">Builds</a> / <?= e($meta['id']) ?></p>
    <h1>Build complete</h1>
    <p class="subtitle"><?= e($meta['project_name'] ?? '') ?> · from <span class="mono"><?= e($meta['source_label'] ?? '') ?></span> · <?= e(format_date($meta['created_at'] ?? null)) ?></p>
  </div>
  <div class="page-actions">
    <a class="btn" href="<?= e(url('encode', ['project' => $meta['project_id'] ?? ''])) ?>"><?= icon('lock', 16) ?> Encode again</a>
    <a class="btn btn-primary" href="<?= e(url('builds', ['download' => $meta['id']])) ?>"><?= icon('download', 16) ?> Download ZIP (<?= e(format_bytes((int)($meta['zip_bytes'] ?? 0))) ?>)</a>
  </div>
</div>

<?php if (!$hasServer): ?>
  <div class="alert alert-warning">
    <?= icon('alert', 18) ?>
    <span><strong>This build has no license server URL.</strong> It only uses the embedded key layer, so the encoded files do not require authorization from a license endpoint. Encode again with a license server URL to enforce licenses and domains.</span>
  </div>
<?php endif; ?>

<div class="stats">
  <div class="stat">
    <span class="stat-label">PHP files encrypted</span>
    <span class="stat-value"><?= (int)($s['php'] ?? 0) ?></span>
    <span class="stat-sub"><?= (int)($s['data'] ?? 0) ?> data file(s) encrypted</span>
  </div>
  <div class="stat">
    <span class="stat-label">Files copied unchanged</span>
    <span class="stat-value"><?= (int)($s['copied'] ?? 0) ?></span>
    <span class="stat-sub"><?= (int)($s['skipped'] ?? 0) ?> skipped · <?= (int)($meta['files_in_package'] ?? 0) ?> in package</span>
  </div>
  <div class="stat">
    <span class="stat-label">Selected source files</span>
    <span class="stat-value"><?= (int)($meta['selected'] ?? 0) ?></span>
    <span class="stat-sub">ZIP: <span class="mono"><?= e($meta['zip_name'] ?? 'package.zip') ?></span></span>
  </div>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>Package &amp; licensing</h2></div>
    <dl class="details">
      <div><dt>Download</dt><dd><a href="<?= e(url('builds', ['download' => $meta['id']])) ?>"><?= e($meta['zip_name'] ?? 'package.zip') ?></a> (<?= e(format_bytes((int)($meta['zip_bytes'] ?? 0))) ?>)</dd></div>
      <div><dt>ZIP top-level folder</dt><dd><?= ($meta['zip_folder'] ?? '') !== '' ? '<code>' . e($meta['zip_folder']) . '/</code>' : '<span class="muted">none — files are at the ZIP root</span>' ?></dd></div>
      <div><dt>Project</dt><dd><?= e($meta['project_name'] ?? '') ?> <span class="mono muted">(<?= e($meta['project_id'] ?? '') ?>)</span></dd></div>
      <div><dt>Product name</dt><dd><?= e($meta['product'] ?? '') ?></dd></div>
      <div><dt>License server URL</dt><dd class="break"><?= $hasServer ? '<code>' . e($licenseUrlForBuild) . '</code>' : '<span class="muted">none</span>' ?></dd></div>
      <div><dt>Baked license key</dt><dd><?= !empty($meta['license_baked']) ? 'Yes' : '<span class="muted">No — customer activates with a key</span>' ?></dd></div>
      <div><dt>Loader directory</dt><dd><code><?= e($o['loader_dir'] ?? 'pyp') ?>/</code> (inside the package)</dd></div>
      <div><dt>Cache grace</dt><dd><?= (int)($o['grace'] ?? 0) ?> seconds past cache time when the license server is unreachable</dd></div>
    </dl>
  </section>

  <section class="card">
    <div class="card-head"><h2>Encoding options</h2></div>
    <dl class="details">
      <div><dt>PHP extensions</dt><dd><?= e(implode(', ', (array)($o['php_ext'] ?? []))) ?></dd></div>
      <div><dt>Data extensions</dt><dd><?= ($o['data_ext'] ?? []) ? e(implode(', ', (array)$o['data_ext'])) : '<span class="muted">none</span>' ?></dd></div>
      <div><dt>Excluded patterns</dt><dd><?= ($o['exclude'] ?? []) ? '<code>' . e(implode(', ', (array)$o['exclude'])) . '</code>' : '<span class="muted">none</span>' ?></dd></div>
      <div><dt>Variable obfuscation</dt><dd><?= !empty($o['obfuscate']) ? 'On' : 'Off' ?></dd></div>
      <div><dt>Keep docblocks</dt><dd><?= !empty($o['keep_docblocks']) ? 'Yes' : 'No' ?></dd></div>
      <div><dt>Container format</dt><dd><?= !empty($o['binary']) ? 'Binary' : 'Text (armored)' ?></dd></div>
      <div><dt>Allow license change</dt><dd><?= !empty($o['allow_change']) ? 'Yes (requires activation token)' : 'No' ?></dd></div>
      <div><dt>Native extension required</dt><dd><?= !empty($o['require_ext']) ? 'Yes' : 'No' ?></dd></div>
      <div><dt>Custom messages</dt><dd><?= ($o['messages'] ?? []) ? e(implode(', ', (array)$o['messages'])) : '<span class="muted">built-in texts</span>' ?></dd></div>
      <div><dt>Banner / activation URL</dt><dd><?= !empty($o['banner']) ? 'Banner set' : 'No banner' ?><?= !empty($o['activation_url']) ? ' · ' . e($o['activation_url']) : '' ?></dd></div>
    </dl>
  </section>
</div>

<?php if (is_array($ext)): ?>
  <section class="card card-highlight">
    <div class="card-head"><h2>External key (required on the customer server)</h2></div>
    <p>This build also needs an external key that is <strong>not</strong> stored in the encoded files. Create it on the target server before using the build:</p>
    <dl class="details">
      <div><dt>Type</dt><dd><code><?= e($ext['type']) ?></code></dd></div>
      <div><dt><?= $ext['type'] === 'env' ? 'Environment variable' : 'File path' ?></dt><dd><code><?= e($ext['ref']) ?></code></dd></div>
    </dl>
    <label class="field-label" for="ext-key">Key value<?= !empty($ext['generated']) ? ' (generated — copy it now and keep it safe)' : '' ?></label>
    <div class="copy-row">
      <input id="ext-key" class="mono" type="text" value="<?= e($ext['secret']) ?>" readonly>
      <?= copy_button((string)$ext['secret'], 'Copy key') ?>
    </div>
    <p class="hint">
      <?php if ($ext['type'] === 'env'): ?>Set <code><?= e($ext['ref']) ?>=<?= e($ext['secret']) ?></code> in the web server / PHP-FPM environment (or via <code>putenv()</code> before the first encoded file is loaded).<?php else: ?>Write exactly <code><?= e($ext['secret']) ?></code> (trailing newline is fine) to <code><?= e($ext['ref']) ?></code>, readable by PHP and outside the web root.<?php endif; ?>
      Without it the encoded files refuse to run with a missing external key error.
    </p>
  </section>
<?php endif; ?>

<?php if ($wp): ?>
  <div class="alert alert-success">
    <?= icon('check', 18) ?>
    <span><strong>WordPress header preserved</strong> in <?= e(implode(', ', $wp)) ?>. WordPress can still detect the plugin/theme and read its name, version and requirements from the first 8 KB of the file.</span>
  </div>
<?php endif; ?>

<?php if (!empty($meta['warnings'])): ?>
  <section class="card">
    <div class="card-head"><h2>Encoder warnings <span class="badge badge-warning"><?= count($meta['warnings']) ?></span></h2></div>
    <ul class="warn-list">
      <?php foreach ($meta['warnings'] as $w): ?>
        <li><?= icon('alert', 15) ?><span><?= e($w) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <p class="hint">Warnings usually concern <code>__DIR__</code>/<code>__FILE__</code> in constant expressions, skipped secret files or <code>__halt_compiler()</code> data. Review them before shipping.</p>
  </section>
<?php endif; ?>

<section class="card">
  <div class="card-head"><h2>Next steps</h2></div>
  <ol class="steps">
    <li><span class="step-n">1</span><div><strong>Create a license for this project</strong><p>Allowed domains decide which hostnames may run the build. <a href="<?= e(url('license', ['action' => 'new', 'project' => $meta['project_id'] ?? ''])) ?>">New license →</a></p></div></li>
    <li><span class="step-n">2</span><div><strong>Install the package</strong><p>WordPress plugin: <em>Plugins → Add New → Upload Plugin</em> and choose the ZIP (or extract it into <code>wp-content/plugins/</code>). Other PHP apps: extract the ZIP into the target directory, keeping the <code><?= e($o['loader_dir'] ?? 'pyp') ?>/</code> folder inside it.</p></div></li>
    <li><span class="step-n">3</span><div><strong>Activate the license</strong><p>Open the site; unlicensed browser requests are redirected to the package's <code><?= e($o['loader_dir'] ?? 'pyp') ?>/activate.php</code>, where the customer enters the license key once. API/XHR requests get a <code>403</code> JSON response with an <code>activation_url</code>.</p></div></li>
    <li><span class="step-n">4</span><div><strong>Make sure the customer server can reach the license URL</strong><p><?= $hasServer ? 'The build requests <code>' . e($licenseUrlForBuild) . '</code> and verifies the Ed25519 signature with the project public key.' : 'Encode again with <code>' . e($endpoint) . '</code> to turn on dynamic licensing.' ?></p></div></li>
  </ol>
</section>
