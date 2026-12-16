<?php defined('ARC') or exit; ?>
<div class="auth">
  <div class="auth-brand"><span class="logo big">A</span><h1><?= h(cfg('app_name')) ?></h1><p>ArcNet Technology team only</p></div>
  <form class="card" method="post" action="<?= h(url('login')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <?php if ($err): ?><div class="flash flash-err" role="alert"><?= h($err) ?></div><?php endif; ?>
    <label>Work email<input type="email" name="email" value="<?= h($email) ?>" required autofocus autocomplete="username"></label>
    <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn btn-primary wide" type="submit">Sign in</button>
    <p class="muted small">Forgotten your password? Ask an ArcNet Tracker admin to set a new one.</p>
  </form>
</div>
