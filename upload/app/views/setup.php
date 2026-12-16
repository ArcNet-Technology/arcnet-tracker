<?php defined('ARC') or exit; ?>
<div class="auth wide-auth">
  <div class="auth-brand"><span class="logo big">A</span><h1>Set up <?= h(cfg('app_name')) ?></h1><p>This page only works once, while there are no accounts. Create the first admin.</p></div>
  <form class="card" method="post" action="<?= h(url('setup')) ?>">
    <?= csrf_field() ?>
    <?php require __DIR__ . '/errors.php'; ?>
    <h2>Your admin account</h2>
    <label>Full name<input name="name" value="<?= h($f['name']) ?>" required maxlength="120"></label>
    <label>Work email<input type="email" name="email" value="<?= h($f['email']) ?>" required autocomplete="username">
      <?php if (cfg('allowed_email_domains')): ?><small class="muted">Allowed: <?= h(implode(', ', array_map(fn($d) => "@$d", cfg('allowed_email_domains')))) ?></small><?php endif; ?></label>
    <div class="row2">
      <label>Password (10+ characters)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
      <label>Password again<input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>
    </div>
    <h2>First project <small class="muted">(optional)</small></h2>
    <div class="row2">
      <label>Key<input name="pkey" value="<?= h($f['pkey']) ?>" maxlength="10" class="upper"><small class="muted">Issues will be numbered <?= h($f['pkey'] ?: 'ARC') ?>-1, -2…</small></label>
      <label>Name<input name="pname" value="<?= h($f['pname']) ?>" maxlength="120"></label>
    </div>
    <button class="btn btn-primary wide" type="submit">Create admin and start</button>
  </form>
</div>
