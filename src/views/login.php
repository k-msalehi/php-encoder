<?php /** @var string $error @var string $oldUser */ ?>
<h1>Sign in</h1>
<p class="lead">Enter the administrator account you created for this encoder.</p>
<?php if ($error !== ''): ?><div class="alert alert-error"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="<?= e(url('login')) ?>" class="form" autocomplete="off">
  <?= csrf_field() ?>
  <div class="field">
    <label for="username">Username</label>
    <input id="username" name="username" value="<?= e($oldUser) ?>" required maxlength="60" autocomplete="username" autofocus>
  </div>
  <div class="field">
    <label for="password">Password</label>
    <input id="password" name="password" type="password" required autocomplete="current-password">
  </div>
  <button type="submit" class="btn btn-primary btn-block">Sign in</button>
</form>
<p class="auth-note">Forgot the password? On the server, remove the <code>password_hash</code> entry from <code>data/config.json</code> (or delete that file) and open this page again to run the first-start setup.</p>
