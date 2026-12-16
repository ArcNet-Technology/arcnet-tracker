<?php defined('ARC') or exit; $p = $project; ?>
<div class="pagehead"><h1>Project settings</h1></div>
<?php require __DIR__ . '/errors.php'; ?>
<form class="card narrow" method="post" action="<?= h(url('project_edit', ['key' => $p['pkey']])) ?>">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <label>Key<input value="<?= h($p['pkey']) ?>" disabled></label>
  <label>Name<input name="name" value="<?= h($p['name']) ?>" required maxlength="120"></label>
  <label>Description<textarea name="description" rows="4"><?= h($p['description']) ?></textarea></label>
  <label>Lead<select name="lead_id"><?= sel(user_options(), $p['lead_id'], true, 'No lead') ?></select></label>
  <label>Status<select name="archived"><?= sel(['0' => 'Active', '1' => 'Archived (hidden from menus, search and Home)'], $p['archived']) ?></select></label>
  <button class="btn btn-primary" type="submit">Save</button>
</form>
<form class="card narrow danger" method="post" action="<?= h(url('project_edit', ['key' => $p['pkey']])) ?>">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete">
  <h2>Delete project</h2>
  <p>Deletes the project, all its issues, comments, files and sprints. This cannot be undone. Archiving is usually better.</p>
  <label>Type <strong><?= h($p['pkey']) ?></strong> to confirm<input name="confirm" autocomplete="off"></label>
  <button class="btn btn-danger" type="submit">Delete <?= h($p['pkey']) ?> permanently</button>
</form>
