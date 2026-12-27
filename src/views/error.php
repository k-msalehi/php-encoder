<?php /** @var int $code @var string $message @var string $detail */ ?>
<div class="page-head">
  <div>
    <p class="eyebrow">Error <?= (int)$code ?></p>
    <h1><?= e($message) ?></h1>
  </div>
</div>
<div class="card">
  <?php if ($detail !== ''): ?><p class="muted"><?= e($detail) ?></p><?php endif; ?>
  <p><a class="btn" href="<?= e(url('dashboard')) ?>"><?= icon('arrow', 16) ?> Back to dashboard</a></p>
</div>
