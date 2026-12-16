<?php defined('ARC') or exit; $pid = (int)$f['project_id']; $excludeId = 0; ?>
<div class="pagehead"><h1>Create issue</h1></div>
<form class="card form-wide" method="post" action="<?= h(url('create')) ?>">
  <?= csrf_field() ?>
  <?php require __DIR__ . '/errors.php'; ?>
  <label>Project
    <select name="project_id" data-reload-project="<?= h(url('create')) ?>"><?php foreach (projects_list() as $pp): ?><option value="<?= (int)$pp['id'] ?>" data-key="<?= h($pp['pkey']) ?>"<?= (int)$pp['id'] === $pid ? ' selected' : '' ?>><?= h($pp['pkey'] . ' — ' . $pp['name']) ?></option><?php endforeach; ?></select>
  </label>
  <?php require __DIR__ . '/issue_fields.php'; ?>
  <div class="actions">
    <button class="btn btn-primary" type="submit">Create</button>
    <label class="check"><input type="checkbox" name="another" value="1"> Create another</label>
    <a class="btn btn-ghost" href="<?= h(url('backlog', ['key' => project_by_id($pid)['pkey']])) ?>">Cancel</a>
  </div>
</form>
