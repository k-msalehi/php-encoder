<?php
/** @var array $licenses @var int $total @var array $projects @var string $filter @var string $storeError @var string $endpoint */
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Authorization</p>
    <h1>Licenses &amp; allowed domains</h1>
    <p class="subtitle">Licenses are issued by the built-in PYP license endpoint below. Each license belongs to one project and limits where the encoded files may run.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-primary" href="<?= e(url('license', ['action' => 'new'] + ($filter !== '' ? ['project' => $filter] : []))) ?>"><?= icon('plus', 16) ?> New license</a>
  </div>
</div>

<?php if ($storeError !== ''): ?>
  <div class="alert alert-error"><?= icon('alert', 18) ?><span><?= e($storeError) ?></span></div>
<?php endif; ?>

<section class="card endpoint-card">
  <div class="card-head">
    <h2><?= icon('key', 18) ?> Built-in license endpoint</h2>
    <a class="btn btn-sm" href="<?= e(url('guide')) ?>"><?= icon('book', 15) ?> License server guide</a>
  </div>
  <div class="copy-row">
    <input class="mono" type="text" value="<?= e($endpoint) ?>" readonly aria-label="Built-in license endpoint URL" id="endpoint-url">
    <?= copy_button($endpoint) ?>
  </div>
  <p class="hint">Encode with this URL as the <em>License server URL</em> to use licenses created here. Using a separate full PYP License Server? Paste its URL when encoding instead — manage domains in that server's admin UI (see the guide).</p>
</section>

<section class="card">
  <div class="card-head">
    <h2>Licenses</h2>
    <form method="get" action="<?= e(url('licenses')) ?>" class="inline-form">
      <input type="hidden" name="page" value="licenses">
      <label class="sr-only" for="filter-project">Filter by project</label>
      <select id="filter-project" name="project" data-autosubmit>
        <option value="">All projects (<?= (int)$total ?>)</option>
        <?php foreach ($projects as $pid => $p): ?>
          <option value="<?= e($pid) ?>"<?= $filter === $pid ? ' selected' : '' ?>><?= e($p['project']['name'] ?? $pid) ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button type="submit" class="btn btn-sm">Filter</button></noscript>
    </form>
  </div>
  <?php if (!$licenses): ?>
    <p class="empty">
      <?= $filter !== '' || $total > 0 ? 'No licenses match this filter.' : 'No licenses yet.' ?>
      <?php if ($projects): ?><a href="<?= e(url('license', ['action' => 'new'] + ($filter !== '' ? ['project' => $filter] : []))) ?>">Create a license</a> to get a key and add allowed domains.<?php else: ?><a href="<?= e(url('projects')) ?>">Create a project first</a>.<?php endif; ?>
    </p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>License key</th><th>Project / customer</th><th>Allowed domains</th><th>Expiry</th><th>Cache</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($licenses as $l): $d = $l['data']; $projName = $projects[$d['project'] ?? '']['project']['name'] ?? ($d['project'] ?? ''); ?>
            <tr>
              <td>
                <a class="mono" href="<?= e(url('license', ['id' => $l['key']])) ?>"><?= e(substr($l['key'], 0, 13)) ?>…</a>
                <div class="cell-sub">ends …<?= e(substr($l['key'], -5)) ?></div>
              </td>
              <td>
                <strong><?= e($projName) ?></strong>
                <div class="cell-sub"><?= e(($d['customer'] ?? '') !== '' ? $d['customer'] : '—') ?><?= !empty($d['type']) ? ' · ' . e($d['type']) : '' ?></div>
              </td>
              <td><?= license_domains_chips((array)($d['domains'] ?? []), 3) ?></td>
              <td><?= !empty($d['expires_at']) ? e(format_date((string)$d['expires_at'], false)) : '<span class="muted">Never</span>' ?></td>
              <td><?= (int)($d['ttl'] ?? 3600) ?> s</td>
              <td><?= status_badge($l['status']) ?></td>
              <td><a class="btn btn-sm" href="<?= e(url('license', ['id' => $l['key']])) ?>">Open</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
