<?php
/** @var array $builds @var string $endpoint */
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Packages</p>
    <h1>Builds</h1>
    <p class="subtitle">Encoded packages ready to download. Old builds are removed automatically after the retention period.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-primary" href="<?= e(url('encode')) ?>"><?= icon('plus', 16) ?> New build</a>
  </div>
</div>

<section class="card">
  <?php if (!$builds): ?>
    <p class="empty">No builds yet. <a href="<?= e(url('encode')) ?>">Encode files</a> to create your first licensed package.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Build</th><th>Project</th><th>Source</th><th>Contents</th><th>Size</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($builds as $b): $s = (array)($b['stats'] ?? []); ?>
            <tr>
              <td>
                <a class="mono" href="<?= e(url('build', ['id' => $b['id']])) ?>"><?= e($b['id']) ?></a>
                <div class="cell-sub"><?= e(format_date($b['created_at'] ?? null)) ?></div>
              </td>
              <td><?= e($b['project_name'] ?? '') ?><div class="cell-sub mono"><?= e($b['project_id'] ?? '') ?></div></td>
              <td><span class="break"><?= e($b['source_label'] ?? '') ?></span><?php if (empty($b['server_url'])): ?><div class="cell-sub"><span class="badge badge-warning">no server URL</span></div><?php endif; ?></td>
              <td>
                <span class="badge badge-encode"><?= (int)($s['php'] ?? 0) ?> PHP</span>
                <?php if ((int)($s['data'] ?? 0) > 0): ?><span class="badge"><?= (int)$s['data'] ?> data</span><?php endif; ?>
                <span class="badge badge-copy"><?= (int)($s['copied'] ?? 0) ?> copied</span>
              </td>
              <td><?= e(format_bytes((int)($b['zip_bytes'] ?? 0))) ?></td>
              <td>
                <div class="row-actions">
                  <a class="btn btn-sm btn-primary" href="<?= e(url('builds', ['download' => $b['id']])) ?>"><?= icon('download', 15) ?> ZIP</a>
                  <a class="btn btn-sm" href="<?= e(url('build', ['id' => $b['id']])) ?>">Details</a>
                  <form method="post" action="<?= e(url('builds')) ?>" data-confirm="Delete build <?= e($b['id']) ?> and its ZIP package?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= e($b['id']) ?>">
                    <button type="submit" class="btn btn-sm btn-danger-ghost" title="Delete build"><?= icon('trash', 15) ?></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
