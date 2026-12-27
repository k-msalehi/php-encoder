<?php
/** @var string $mode @var array $form @var string $formError @var array $projects @var string $key @var string $endpoint */
$isEdit = $mode === 'edit';
$actionUrl = $isEdit ? url('license', ['id' => $key]) : url('license');
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><a href="<?= e(url('licenses')) ?>">Licenses</a> / <?= $isEdit ? 'Edit' : 'New' ?></p>
    <h1><?= $isEdit ? 'Edit license' : 'New license' ?></h1>
    <p class="subtitle"><?= $isEdit ? 'Change validity, allowed domains and restrictions for <span class="mono">' . e($key) . '</span>.' : 'Create a license key for a project, then add the domains where the encoded files may run.' ?></p>
  </div>
  <div class="page-actions">
    <a class="btn" href="<?= e($isEdit ? url('license', ['id' => $key]) : url('licenses')) ?>">Cancel</a>
  </div>
</div>

<?php if ($formError !== ''): ?>
  <div class="alert alert-error"><?= icon('alert', 18) ?><span><?= e($formError) ?></span></div>
<?php endif; ?>
<?php if (!$projects && !$isEdit): ?>
  <div class="alert alert-warning"><?= icon('alert', 18) ?><span><strong>No project yet.</strong> <a href="<?= e(url('projects')) ?>">Create a project</a> before creating a license.</span></div>
<?php endif; ?>

<form method="post" action="<?= e($actionUrl) ?>" class="form" autocomplete="off">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">

  <section class="card">
    <div class="card-head"><h2><?= icon('code', 18) ?> Project &amp; customer</h2></div>
    <div class="form-grid">
      <div class="field">
        <label for="project">Project</label>
        <?php if ($isEdit): ?>
          <?php $projName = $projects[$form['project']]['project']['name'] ?? $form['project']; ?>
          <input id="project" type="text" value="<?= e($projName) ?> (<?= e($form['project']) ?>)" disabled>
          <input type="hidden" name="project" value="<?= e($form['project']) ?>">
          <span class="hint">A license cannot be moved to another project.</span>
        <?php else: ?>
          <select id="project" name="project" required>
            <?php foreach ($projects as $pid => $p): ?>
              <option value="<?= e($pid) ?>"<?= $pid === $form['project'] ? ' selected' : '' ?>><?= e($p['project']['name'] ?? $pid) ?> (<?= e($pid) ?>)</option>
            <?php endforeach; ?>
          </select>
          <span class="hint">The project whose builds accept this key. It must have been encoded with this app's license endpoint URL.</span>
        <?php endif; ?>
      </div>
      <div class="field">
        <label for="type">License type <span class="muted">(optional)</span></label>
        <input id="type" name="type" maxlength="50" value="<?= e($form['type']) ?>" placeholder="regular, extended, trial…">
        <span class="hint">Free text; your application can read it with <code>\Pyp\Loader::license()['type']</code>.</span>
      </div>
      <div class="field">
        <label for="customer">Customer <span class="muted">(optional)</span></label>
        <input id="customer" name="customer" maxlength="200" value="<?= e($form['customer']) ?>" placeholder="Customer or company name">
      </div>
      <div class="field">
        <label for="email">Customer e-mail <span class="muted">(optional)</span></label>
        <input id="email" name="email" type="email" maxlength="200" value="<?= e($form['email']) ?>" placeholder="customer@example.com">
      </div>
    </div>
  </section>

  <section class="card">
    <div class="card-head"><h2><?= icon('shield', 18) ?> Allowed domains</h2></div>
    <div class="field">
      <label for="domains">Domains allowed to run this license</label>
      <textarea id="domains" name="domains" rows="4" class="mono" spellcheck="false" placeholder="example.com&#10;*.example.com"><?= e($form['domains']) ?></textarea>
      <span class="hint">One per line or comma separated. <code>example.com</code> matches exactly; <code>*.example.com</code> matches subdomains (not the bare domain). Empty = no domain restriction. You can also add and remove single domains on the license page.</span>
    </div>
    <div class="callout callout-info">
      <?= icon('info', 18) ?>
      <div>Changes to domains and restrictions reach a running installation when its cached license answer expires — at most after the license's cache time (TTL). Use a short TTL when you need quick changes; use a longer TTL to survive license server outages.</div>
    </div>
  </section>

  <section class="card">
    <div class="card-head"><h2><?= icon('home', 18) ?> Validity &amp; cache</h2></div>
    <div class="form-grid form-grid-3">
      <div class="field">
        <label for="expires_at">Expiry date <span class="muted">(UTC, optional)</span></label>
        <input id="expires_at" name="expires_at" type="date" value="<?= e($form['expires_at']) ?>">
        <span class="hint">Refused after this day. Empty = never expires.</span>
      </div>
      <div class="field">
        <label for="support_until">Support until <span class="muted">(informational)</span></label>
        <input id="support_until" name="support_until" type="date" value="<?= e($form['support_until']) ?>">
        <span class="hint">Readable by your application.</span>
      </div>
      <div class="field">
        <label for="updates_until">Updates until</label>
        <input id="updates_until" name="updates_until" type="date" value="<?= e($form['updates_until']) ?>">
        <span class="hint">Builds created after this day refuse to run with this license.</span>
      </div>
      <div class="field">
        <label for="ttl">Cache time / TTL (seconds)</label>
        <input id="ttl" name="ttl" type="number" min="0" max="604800" step="1" value="<?= e($form['ttl']) ?>" required>
        <span class="hint">How long a valid answer is cached on the customer server (0–604800, default 3600). Changes and revocation apply after this time.</span>
      </div>
    </div>
  </section>

  <section class="card">
    <div class="card-head"><h2><?= icon('lock', 18) ?> Optional restrictions</h2></div>
    <div class="form-grid">
      <div class="field">
        <label for="ips">Server IPs / CIDR ranges</label>
        <textarea id="ips" name="ips" rows="3" class="mono" spellcheck="false" placeholder="203.0.113.5&#10;10.0.0.0/8"><?= e($form['ips']) ?></textarea>
        <span class="hint">One per line or comma separated. Empty = any IP.</span>
      </div>
      <div class="field">
        <label for="macs">MAC addresses</label>
        <textarea id="macs" name="macs" rows="3" class="mono" spellcheck="false" placeholder="aa:bb:cc:dd:ee:ff"><?= e($form['macs']) ?></textarea>
        <span class="hint">Best effort (native extension, <code>net_get_interfaces()</code>, sysfs or <code>exec</code>). Empty = any MAC.</span>
      </div>
      <div class="field field-wide">
        <label for="paths">Installation paths</label>
        <textarea id="paths" name="paths" rows="3" class="mono" spellcheck="false" placeholder="/var/www/vhosts/shop.example.com/httpdocs&#10;/srv/apps/*"><?= e($form['paths']) ?></textarea>
        <span class="hint">One absolute path per line; end with <code>/*</code> to allow everything below it. Empty = any path. The reported path is the folder containing the <code>pyp/</code> loader directory.</span>
      </div>
    </div>
  </section>

  <section class="card">
    <div class="card-head"><h2><?= icon('alert', 18) ?> CLI access &amp; message</h2></div>
    <div class="check-grid">
      <label class="check-card">
        <input type="checkbox" name="cli" value="1"<?= $form['cli'] ? ' checked' : '' ?>>
        <span><strong>Allow CLI runs without a domain</strong><small>Cron jobs, WP-CLI and console commands have no request domain. When checked (recommended for WordPress), those runs skip the domain restriction. Uncheck it to require <code>PYP_DOMAIN</code> for every CLI run.</small></span>
      </label>
    </div>
    <div class="form-grid">
      <div class="field">
        <label for="message">Message shown when refused <span class="muted">(optional)</span></label>
        <input id="message" name="message" maxlength="500" value="<?= e($form['message']) ?>" placeholder="Contact sales@example.com to renew your license.">
        <span class="hint">Overrides the encoder's default text for this license.</span>
      </div>
      <div class="field">
        <label for="note">Internal note <span class="muted">(optional)</span></label>
        <input id="note" name="note" maxlength="2000" value="<?= e($form['note']) ?>" placeholder="Order number, notes for your team…">
      </div>
    </div>
  </section>

  <div class="submit-bar">
    <button type="submit" class="btn btn-primary btn-lg"<?= (!$projects && !$isEdit) ? ' disabled' : '' ?>><?= icon('check', 18) ?> <?= $isEdit ? 'Save license' : 'Create license' ?></button>
    <span class="hint"><?= $isEdit ? 'Changes are signed into the next license answer each installation receives.' : 'After creating, you get the license key and can add or remove allowed domains individually.' ?></span>
  </div>
</form>
