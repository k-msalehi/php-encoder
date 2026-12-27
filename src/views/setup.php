<?php /** @var string $error @var string $oldUser */ ?>
<h1>Create the administrator</h1>
<p class="lead">This is the first start of the encoder. The admin account protects your project secrets, the built-in license endpoint and the ability to read folders on this server.</p>
<?php if ($error !== ''): ?><div class="alert alert-error"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="<?= e(url('setup')) ?>" class="form" autocomplete="off">
  <?= csrf_field() ?>
  <div class="field">
    <label for="username">Username</label>
    <input id="username" name="username" value="<?= e($oldUser) ?>" required maxlength="60" pattern="[A-Za-z0-9._@-]{2,60}" autocomplete="username">
  </div>
  <div class="field">
    <label for="password">Password</label>
    <input id="password" name="password" type="password" required minlength="10" autocomplete="new-password">
    <span class="hint">At least 10 characters. Stored as a password hash in <code>data/config.json</code>.</span>
  </div>
  <div class="field">
    <label for="password_confirm">Repeat password</label>
    <input id="password_confirm" name="password_confirm" type="password" required minlength="10" autocomplete="new-password">
  </div>
  <button type="submit" class="btn btn-primary btn-block">Create admin account</button>
</form>
<p class="auth-note">Protect this page with HTTPS. On a public server, complete this step immediately after deployment, or set <code>ENCODER_ADMIN_USER</code> and <code>ENCODER_ADMIN_PASSWORD</code> before the first start.</p>
