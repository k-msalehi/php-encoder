<?php
/** @var array $projects @var string $projectId @var array $projectDefaults @var array $form @var array|null $source @var string $sourceError @var array|null $tree @var array $phpExtPreview @var array|null $browse @var array $roots @var string $allowedLicenseUrl @var string $uploadLimit */
$sourceType = $source['type'] ?? '';
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Build a protected package</p>
    <h1>Encode</h1>
    <p class="subtitle">Choose PHP files or folders, encode them with ProtectYourePHP, and download a ready-to-install ZIP. PHP files are encrypted; everything else you select is copied unchanged.</p>
  </div>
  <?php if ($source !== null): ?>
    <div class="page-actions">
      <a class="btn" href="<?= e(url('encode', ['project' => $projectId])) ?>">Change source</a>
    </div>
  <?php endif; ?>
</div>

<?php if (!$projects): ?>
  <div class="alert alert-warning">
    <?= icon('alert', 18) ?>
    <span><strong>No project yet.</strong> Every encoded file is tied to a project (encryption secret + signing keys). <a href="<?= e(url('projects')) ?>">Create a project first</a>.</span>
  </div>
<?php endif; ?>

<?php if ($source === null): ?>
  <?php if ($sourceError !== ''): ?>
    <div class="alert alert-error"><?= icon('alert', 18) ?><span><?= e($sourceError) ?></span></div>
  <?php endif; ?>

  <div class="grid-2">
    <section class="card">
      <div class="card-head"><h2><?= icon('folder', 18) ?> Server folder</h2></div>
      <form method="get" action="<?= e(url('encode')) ?>" class="form">
        <input type="hidden" name="page" value="encode">
        <?php if ($projectId !== ''): ?><input type="hidden" name="project" value="<?= e($projectId) ?>"><?php endif; ?>
        <div class="field">
          <label for="source-path">Folder path on this server</label>
          <div class="input-row">
            <input id="source-path" name="source_path" class="mono" required placeholder="/var/www/html/site/wp-content/plugins/my-plugin" value="<?= e((string)($browse['path'] ?? '')) ?>" autocomplete="off" spellcheck="false">
            <button type="submit" class="btn btn-primary">Load folder</button>
          </div>
          <span class="hint">Allowed source folders: <?php foreach ($roots as $i => $r): ?><?= $i ? ', ' : '' ?><code><?= e($r) ?></code><?php endforeach; ?>. Change them with the <code>ENCODER_SOURCE_ROOTS</code> environment variable.</span>
        </div>
      </form>
      <p class="muted small">Use the folder browser below to click through to a plugin or application directory. Files are read from the server in place; nothing is written into the source folder.</p>
    </section>

    <section class="card">
      <div class="card-head"><h2><?= icon('download', 18) ?> Upload a ZIP</h2></div>
      <form method="post" action="<?= e(url('encode', ['action' => 'upload'])) ?>" class="form" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload">
        <div class="field">
          <label for="zip-upload">ZIP archive of a PHP application or WordPress plugin</label>
          <input id="zip-upload" name="zip" type="file" accept=".zip,application/zip" required>
          <span class="hint">Uploaded with a random ID into the protected data directory and extracted safely. PHP upload limit: <?= e((string)$uploadLimit) ?>. Archives with one top-level folder keep their structure; archives with files at the root are packaged under the ZIP name.</span>
        </div>
        <button type="submit" class="btn btn-primary"><?= icon('download', 16) ?> Upload &amp; extract</button>
      </form>
    </section>
  </div>

  <?php if ($browse !== null): ?>
    <section class="card">
      <div class="card-head">
        <h2><?= icon('folder', 18) ?> Browse folders</h2>
        <a class="btn btn-sm btn-primary" href="<?= e(url('encode', array_filter(['source_path' => $browse['path'], 'project' => $projectId]))) ?>">Use this folder</a>
      </div>
      <nav class="breadcrumb" aria-label="Folder path">
        <?php foreach ($browse['crumbs'] as $i => $c): ?>
          <?php if ($i > 0): ?><span class="crumb-sep">/</span><?php endif; ?>
          <a href="<?= e(url('encode', array_filter(['browse' => $c['path'], 'project' => $projectId]))) ?>"><?= e($c['name']) ?></a>
        <?php endforeach; ?>
      </nav>
      <?php if (!$browse['dirs']): ?>
        <p class="empty">No subfolders here. You can use this folder.</p>
      <?php else: ?>
        <div class="dir-grid">
          <?php foreach ($browse['dirs'] as $d): ?>
            <a class="dir-tile" href="<?= e(url('encode', array_filter(['browse' => $d['path'], 'project' => $projectId]))) ?>">
              <?= icon('folder', 18) ?><span><?= e($d['name']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>

<?php else: ?>
  <section class="card source-card">
    <div class="source-summary">
      <span class="badge badge-info"><?= $sourceType === 'upload' ? 'Uploaded ZIP' : 'Server folder' ?></span>
      <div class="source-main">
        <strong><?= e($source['label']) ?></strong>
        <span class="mono muted break"><?= e($sourceType === 'upload' ? ($source['original'] ?? $source['label']) . ' · upload ' . $source['value'] : $source['root']) ?></span>
      </div>
      <div class="source-meta">
        <?= (int)$tree['files'] ?> files · <?= (int)$tree['dirs'] ?> folders · <?= e(format_bytes((int)$tree['size'])) ?>
      </div>
    </div>
  </section>

  <form method="post" action="<?= e(url('encode')) ?>" id="encode-form" class="encode-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="encode">
    <input type="hidden" name="source_type" value="<?= e($sourceType) ?>">
    <input type="hidden" name="<?= e($source['param']) ?>" value="<?= e($source['value']) ?>">

    <section class="card">
      <div class="card-head">
        <h2><?= icon('file', 18) ?> Files to encode</h2>
        <?php if (!$tree['truncated']): ?>
          <div class="btn-group">
            <button type="button" class="btn btn-sm" data-tree="all">Select all</button>
            <button type="button" class="btn btn-sm" data-tree="php">PHP files only</button>
            <button type="button" class="btn btn-sm" data-tree="none">None</button>
          </div>
        <?php endif; ?>
      </div>
      <?php if ($tree['truncated']): ?>
        <div class="alert alert-info">
          <?= icon('info', 18) ?>
          <?php if (!empty($tree['capped'])): ?>
            <span>This folder has more than <?= (int)(getenv('ENCODER_MAX_FILES') ?: 20000) ?> files, which exceeds the file limit for one source. Choose a smaller folder (for example the plugin directory) or upload a ZIP of the part you need.</span>
          <?php else: ?>
            <span>This source has more than <?= (int)$tree['limit'] ?> entries, so the file tree is not shown. <strong>All <?= (int)$tree['files'] ?> files</strong> will be included. Use <em>Excluded patterns</em> under Advanced settings to leave files out.</span>
          <?php endif; ?>
        </div>
        <input type="hidden" name="select_all" value="1">
      <?php else: ?>
        <div class="tree-toolbar">
          <span class="hint">Checked files and folders are included in the package. Folder checkboxes toggle everything inside; uncheck items you do not want to ship.</span>
        </div>
        <div class="tree-wrap" id="file-tree">
          <?= render_tree_nodes($tree['children'], $phpExtPreview) ?>
        </div>
        <p class="hint">Badge <span class="badge badge-encode">encrypt</span> = PHP extension (encrypted by default); <span class="badge badge-copy">copy</span> = copied unchanged (use Data extensions below to encrypt templates or other data files).</p>
      <?php endif; ?>
    </section>

    <section class="card">
      <div class="card-head"><h2><?= icon('key', 18) ?> Project &amp; license server</h2></div>
      <div class="form-grid">
        <div class="field">
          <label for="project_id">Project</label>
          <select id="project_id" name="project_id" required data-project-defaults="<?= e(json_encode($projectDefaults, JSON_UNESCAPED_SLASHES)) ?>">
            <?php if (!$projects): ?><option value="">No projects — create one first</option><?php endif; ?>
            <?php foreach ($projects as $pid => $p): ?>
              <option value="<?= e($pid) ?>"<?= $pid === $form['project_id'] ? ' selected' : '' ?>><?= e($p['project']['name'] ?? $pid) ?> (<?= e($pid) ?>)</option>
            <?php endforeach; ?>
          </select>
          <span class="hint">Switches the default license URL and product name when changed.</span>
        </div>
        <div class="field">
          <label for="product">Product name</label>
          <input id="product" name="product" maxlength="100" value="<?= e($form['product']) ?>" placeholder="Shown on the activation page">
        </div>
        <div class="field field-wide">
          <label for="license_url">License server URL</label>
          <input id="license_url" name="license_url" type="url" class="mono" value="<?= e($form['license_url']) ?>" placeholder="https://licenses.example.com/api/v1/license">
          <span class="hint">Builds request a key share from this URL and verify the Ed25519-signed answer. Leave it as the built-in endpoint <code><?= e($allowedLicenseUrl) ?></code> to use the licenses managed here, or paste your own PYP license server URL (for example <code>https://licenses.example.com/api/v1/license</code>). Domain restrictions are set per license on the <a href="<?= e(url('licenses')) ?>">Licenses</a> page (or in your external license server). Clearing this URL disables dynamic licensing.</span>
        </div>
        <div class="field field-wide">
          <label for="license_key">Baked license key <span class="muted">(optional)</span></label>
          <input id="license_key" name="license_key" class="mono" value="<?= e($form['license_key']) ?>" placeholder="PYP-XXXXX-XXXXX-XXXXX-XXXXX-XXXXX" autocomplete="off" spellcheck="false">
          <span class="hint">Per-customer build: the key is stored in the encoded files, so the customer does not need to activate. Domain/IP/expiry restrictions still apply.</span>
        </div>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2><?= icon('shield', 18) ?> Protection options</h2></div>
      <div class="check-grid">
        <label class="check-card">
          <input type="checkbox" name="obfuscate" value="1"<?= $form['obfuscate'] ? ' checked' : '' ?>>
          <span><strong>Obfuscate local variables</strong><small>Remove comments, collapse whitespace and rename local variables inside functions and methods. Public API names stay intact.</small></span>
        </label>
        <label class="check-card">
          <input type="checkbox" name="keep_docblocks" value="1"<?= $form['keep_docblocks'] ? ' checked' : '' ?>>
          <span><strong>Keep docblocks</strong><small>Keep <code>/** … */</code> annotations (Doctrine, Symfony, PHPUnit). Leave off for more obfuscation.</small></span>
        </label>
        <label class="check-card">
          <input type="checkbox" name="allow_change" value="1"<?= $form['allow_change'] ? ' checked' : '' ?>>
          <span><strong>Allow replacing active license</strong><small>Let the activation page replace a working license. Requires the activation token (<code>PYP_ACTIVATION_TOKEN</code>, min. 12 chars).</small></span>
        </label>
        <label class="check-card">
          <input type="checkbox" name="require_ext" value="1"<?= $form['require_ext'] ? ' checked' : '' ?>>
          <span><strong>Require native PYP extension</strong><small>Encrypted source is compiled directly in C by the optional <code>pyp</code> extension. The build refuses to run without it.</small></span>
        </label>
        <label class="check-card">
          <input type="checkbox" name="binary" value="1"<?= $form['binary'] ? ' checked' : '' ?>>
          <span><strong>Binary container format</strong><small>Smaller than the default base64 text format. With the native extension, binary works on pyp 0.2+, text needs 0.3+.</small></span>
        </label>
      </div>

      <h3 class="sub-head">External key <span class="muted">(optional, strongest key layer)</span></h3>
      <div class="form-grid form-grid-3">
        <div class="field">
          <label for="external_type">Type</label>
          <select id="external_type" name="external_type">
            <option value=""<?= $form['external_type'] === '' ? ' selected' : '' ?>>None</option>
            <option value="env"<?= $form['external_type'] === 'env' ? ' selected' : '' ?>>Environment variable (env:NAME)</option>
            <option value="file"<?= $form['external_type'] === 'file' ? ' selected' : '' ?>>File on target server (file:PATH)</option>
          </select>
        </div>
        <div class="field">
          <label for="external_ref">Variable name or file path</label>
          <input id="external_ref" name="external_ref" class="mono" value="<?= e($form['external_ref']) ?>" placeholder="APP_PYP_KEY or /etc/app/pyp.key">
        </div>
        <div class="field">
          <label for="external_value">Key value</label>
          <input id="external_value" name="external_value" class="mono" value="<?= e($form['external_value']) ?>" placeholder="Leave empty to generate" autocomplete="off">
        </div>
      </div>
      <p class="hint">The external key is never stored in the encoded files. Part of every file key is derived from it, so a build without the matching key on the target server cannot be decrypted. Leave the value empty and the encoder generates a random one and shows it once after building.</p>
    </section>

    <details class="card details-card">
      <summary><h2><?= icon('code', 18) ?> Advanced settings</h2><span class="muted">extensions, exclusions, messages, ZIP folder…</span></summary>
      <div class="details-body">
        <div class="form-grid form-grid-3">
          <div class="field">
            <label for="php_ext">PHP extensions to encrypt</label>
            <input id="php_ext" name="php_ext" class="mono" value="<?= e($form['php_ext']) ?>" placeholder="php,phtml,inc">
            <span class="hint">Comma separated, without dots.</span>
          </div>
          <div class="field">
            <label for="data_ext">Data extensions to encrypt</label>
            <input id="data_ext" name="data_ext" class="mono" value="<?= e($form['data_ext']) ?>" placeholder="xml,tpl,twig">
            <span class="hint">Read them in code with <code>\Pyp\Loader::read()</code> or via <code>pyp://</code>.</span>
          </div>
          <div class="field">
            <label for="zip_folder">ZIP top-level folder</label>
            <input id="zip_folder" name="zip_folder" class="mono" value="<?= e($form['zip_folder']) ?>" placeholder="my-plugin">
            <span class="hint">Leave empty to put files at the ZIP root. WordPress plugin packages normally need their slug folder.</span>
          </div>
          <div class="field">
            <label for="loader_dir">Loader directory</label>
            <input id="loader_dir" name="loader_dir" class="mono" value="<?= e($form['loader_dir']) ?>" placeholder="pyp">
            <span class="hint">Relative folder inside the package for the loader and activation page.</span>
          </div>
          <div class="field">
            <label for="grace">Grace period (seconds)</label>
            <input id="grace" name="grace" type="number" min="0" step="1" value="<?= e($form['grace']) ?>">
            <span class="hint">Keep running this long past the cache time if the license server is unreachable. Default 259200 (72 h).</span>
          </div>
          <div class="field">
            <label for="activation_url">Activation URL <span class="muted">(optional)</span></label>
            <input id="activation_url" name="activation_url" class="mono" value="<?= e($form['activation_url']) ?>" placeholder="Derived from DOCUMENT_ROOT">
            <span class="hint">Set only if <code>pyp/activate.php</code> cannot be derived from the document root.</span>
          </div>
        </div>

        <div class="form-grid">
          <div class="field">
            <label for="exclude">Excluded patterns</label>
            <textarea id="exclude" name="exclude" rows="4" class="mono" spellcheck="false" placeholder="tests/*&#10;*.md&#10;vendor/*"><?= e($form['exclude']) ?></textarea>
            <span class="hint">One <code>fnmatch</code> pattern per line, matched against the relative path (for example <code>tests/*</code> or <code>*.md</code>).</span>
          </div>
          <div class="field">
            <label for="banner">Banner / copyright notice <span class="muted">(optional)</span></label>
            <textarea id="banner" name="banner" rows="4" placeholder="Copyright (c) Example Ltd."><?= e($form['banner']) ?></textarea>
            <span class="hint">Added as a comment at the top of every protected PHP file.</span>
          </div>
        </div>

        <h3 class="sub-head">Custom messages</h3>
        <p class="hint">Shown when a protected file refuses to run. Leave empty for the built-in texts, or override per license on the license server.</p>
        <div class="form-grid form-grid-3">
          <?php
          $msgLabels = [
              'missing' => 'Missing license', 'expired' => 'Expired', 'unauthorized' => 'Not authorized',
              'unreachable' => 'Server unreachable', 'invalid' => 'Invalid key', 'key' => 'External key missing', 'corrupt' => 'Corrupt file',
          ];
          foreach ($msgLabels as $t => $label): ?>
            <div class="field">
              <label for="msg-<?= e($t) ?>"><?= e($label) ?></label>
              <input id="msg-<?= e($t) ?>" name="messages[<?= e($t) ?>]" maxlength="500" value="<?= e((string)($form['messages'][$t] ?? '')) ?>">
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </details>

    <div class="submit-bar">
      <button type="submit" class="btn btn-primary btn-lg"<?= !$projects ? ' disabled' : '' ?>><?= icon('lock', 18) ?> Encode &amp; build ZIP</button>
      <span class="hint">The ZIP is created in the protected data directory and offered for download on the next page. Your source files are not modified.</span>
    </div>
  </form>
<?php endif; ?>
