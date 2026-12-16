<?php defined('ARC') or exit; ?>
<div class="pagehead"><h1>Users</h1><span class="muted"><?= count(array_filter($users, fn($u) => $u['active'])) ?> active</span></div>
<?php require __DIR__ . '/errors.php'; ?>
<div class="grid-2-1">
<div class="card flush">
<table class="tbl">
  <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Open issues</th><th>Last sign-in</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <?php if ($edit === (int)$u['id']): ?>
    <tr class="editrow"><td colspan="6">
      <form method="post" action="<?= h(url('users')) ?>" class="inline-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
        <label>Name<input name="name" value="<?= h($u['name']) ?>" required maxlength="120"></label>
        <label>Email<input type="email" name="email" value="<?= h($u['email']) ?>" required></label>
        <label>Role<select name="role"><?= sel(ROLES, $u['role']) ?></select></label>
        <label>Status<select name="active"><?= sel(['1' => 'Active', '0' => 'Deactivated'], $u['active']) ?></select></label>
        <label>New password <small class="muted">(blank = keep)</small><input type="password" name="password" minlength="10" autocomplete="new-password"></label>
        <div class="actions"><button class="btn btn-primary" type="submit">Save</button> <a class="btn" href="<?= h(url('users')) ?>">Cancel</a></div>
      </form>
    </td></tr>
    <?php else: ?>
    <tr class="<?= $u['active'] ? '' : 'dim' ?>">
      <td><?= avatar($u) ?> <?= h($u['name']) ?><?= (int)$u['id'] === (int)current_user()['id'] ? ' <span class="tag">you</span>' : '' ?></td>
      <td><?= h($u['email']) ?></td>
      <td><?= h(ucfirst($u['role'])) ?><?= $u['active'] ? '' : ' · <em>deactivated</em>' ?></td>
      <td><a href="<?= h(url('issues', ['assignee' => $u['id'], 'open' => '1'])) ?>"><?= (int)($open[(int)$u['id']] ?? 0) ?></a></td>
      <td class="muted"><?= $u['last_login'] ? h(ago($u['last_login'])) : 'never' ?></td>
      <td><a class="btn btn-sm" href="<?= h(url('users', ['edit' => $u['id']])) ?>">Edit</a></td>
    </tr>
    <?php endif; ?>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<form class="card" method="post" action="<?= h(url('users')) ?>">
  <h2>Add a person</h2>
  <?= csrf_field() ?><input type="hidden" name="action" value="create">
  <label>Full name<input name="name" required maxlength="120"></label>
  <label>Work email<input type="email" name="email" required>
    <?php if (cfg('allowed_email_domains')): ?><small class="muted">Only <?= h(implode(', ', array_map(fn($d) => "@$d", cfg('allowed_email_domains')))) ?></small><?php endif; ?></label>
  <label>Role<select name="role"><?= sel(ROLES, 'member') ?></select></label>
  <label>Temporary password (10+ characters)<input type="text" name="password" required minlength="10" autocomplete="off" id="tempPw"></label>
  <button class="btn btn-sm" type="button" data-genpw="#tempPw">Generate one</button>
  <button class="btn btn-primary" type="submit">Create account</button>
  <p class="muted small">Send them the address of this site, their email and the temporary password. They can change it under Profile.</p>
</form>
</div>
