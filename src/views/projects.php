<?php
/** @var array $projects @var array $licenseCounts @var string $endpoint */
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Encryption identities</p>
    <h1>Projects</h1>
    <p class="subtitle">A project is one product. It holds a 32-byte encryption secret and an Ed25519 signing key pair used by both the encoder and your license server.</p>
  </div>
</div>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>New project</h2></div>
    <form method="post" action="<?= e(url('projects')) ?>" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="field">
        <label for="project-name">Project / product name</label>
        <input id="project-name" name="name" required maxlength="100" placeholder="My Plugin" autocomplete="off">
        <span class="hint">Shown on the activation page unless you set a different product name when encoding.</span>
      </div>
      <button type="submit" class="btn btn-primary"><?= icon('plus', 16) ?> Create project</button>
    </form>
  </section>

  <section class="card">
    <div class="card-head"><h2>Import <code>pyp.project.json</code></h2></div>
    <form method="post" action="<?= e(url('projects')) ?>" class="form" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="import">
      <div class="field">
        <label for="project-file">Project file</label>
        <input id="project-file" name="project_file" type="file" accept=".json,application/json">
        <span class="hint">Download it from the PYP License Server (project page) or from another encoder. Use this when builds and license server were set up elsewhere.</span>
      </div>
      <div class="field">
        <label for="project-json">…or paste JSON</label>
        <textarea id="project-json" name="project_json" rows="4" class="mono" spellcheck="false" placeholder='{"project":"prj_…","name":"…","secret":"…","sign_public":"…","sign_secret":"…"}'></textarea>
      </div>
      <button type="submit" class="btn"><?= icon('download', 16) ?> Import project</button>
    </form>
  </section>
</div>

<section class="card">
  <div class="card-head">
    <h2>Your projects</h2>
    <span class="muted"><?= count($projects) ?> total</span>
  </div>
  <?php if (!$projects): ?>
    <p class="empty">No projects yet. Create one above — every build and license needs a project.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Project</th><th>License server URL</th><th>Licenses</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($projects as $id => $p): $proj = $p['project']; $meta = $p['meta']; ?>
            <tr>
              <td>
                <strong><?= e($proj['name'] ?? $id) ?></strong>
                <div class="cell-sub mono"><?= e($id) ?></div>
              </td>
              <td>
                <span class="cell-sub break"><?= e(($meta['license_url'] ?? '') ?: $endpoint) ?></span>
                <?php if (empty($meta['license_url'])): ?><span class="badge badge-info">built-in</span><?php endif; ?>
              </td>
              <td>
                <a href="<?= e(url('licenses', ['project' => $id])) ?>"><?= (int)($licenseCounts[$id] ?? 0) ?> license(s)</a>
              </td>
              <td>
                <div class="row-actions">
                  <a class="btn btn-sm" href="<?= e(url('encode', ['project' => $id])) ?>"><?= icon('lock', 15) ?> Encode</a>
                  <a class="btn btn-sm" href="<?= e(url('projects', ['download' => $id])) ?>" title="Contains secrets — keep private"><?= icon('download', 15) ?> JSON</a>
                  <form method="post" action="<?= e(url('projects')) ?>" data-confirm="Delete project <?= e($proj['name'] ?? $id) ?>? This cannot be undone. Licenses for the project must be deleted first.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= e($id) ?>">
                    <button type="submit" class="btn btn-sm btn-danger-ghost" title="Delete project"><?= icon('trash', 15) ?></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <div class="callout callout-warn">
    <?= icon('shield', 18) ?>
    <div><strong>Keep project files private.</strong> Anyone with <code>pyp.project.json</code> can create licenses and decrypt your builds. Never upload it to a customer server or into the folder you encode — the encoder skips and warns about it automatically.</div>
  </div>
</section>
