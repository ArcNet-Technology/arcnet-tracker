<?php defined('ARC') or exit; ?>
<h1>Your profile</h1>
<form class="card narrow" method="post" action="<?= h(url('profile')) ?>">
  <?= csrf_field() ?>
  <?php require __DIR__ . '/errors.php'; ?>
  <label>Name<input name="name" value="<?= h($me['name']) ?>" required maxlength="120"></label>
  <label>Email<input value="<?= h($me['email']) ?>" disabled><small class="muted">An admin can change your email.</small></label>
  <p class="muted">Role: <strong><?= h(ROLES[$me['role']] ?? $me['role']) ?></strong></p>
  <h2>Change password</h2>
  <label>Current password<input type="password" name="current_password" autocomplete="current-password"></label>
  <div class="row2">
    <label>New password<input type="password" name="new_password" minlength="10" autocomplete="new-password"></label>
    <label>New password again<input type="password" name="new_password2" minlength="10" autocomplete="new-password"></label>
  </div>
  <button class="btn btn-primary" type="submit">Save</button>
</form>
