<?php defined('ARC') or exit; ?>
<div class="pagehead"><h1>Projects</h1></div>
<?php require __DIR__ . '/errors.php'; ?>
<div class="<?= can('admin') ? 'grid-2-1' : '' ?>">
<div class="card flush">
<table class="tbl">
  <thead><tr><th>Key</th><th>Name</th><th>Lead</th><th>Open</th><th>Done</th><th></th></tr></thead>
  <tbody>
  <?php if (!$projects): ?><tr><td colspan="6" class="empty">No projects yet.</td></tr><?php endif; ?>
  <?php foreach ($projects as $p): $c = $counts[(int)$p['id']] ?? []; $done = $c['Done'] ?? 0; $openN = array_sum($c) - $done; ?>
    <tr class="<?= $p['archived'] ? 'dim' : '' ?>">
      <td><span class="pk"><?= h($p['pkey']) ?></span></td>
      <td><a href="<?= h(url('board', ['key' => $p['pkey']])) ?>"><strong><?= h($p['name']) ?></strong></a><?= $p['archived'] ? ' <span class="tag">archived</span>' : '' ?>
        <?php if ($p['description']): ?><div class="muted small"><?= h(mb_strimwidth($p['description'], 0, 140, '…')) ?></div><?php endif; ?></td>
      <td><?php $l = user_by_id((int)$p['lead_id']); echo $l ? avatar($l) . ' ' . h($l['name']) : '<span class="muted">—</span>'; ?></td>
      <td><a href="<?= h(url('issues', ['project' => $p['pkey'], 'open' => '1'])) ?>"><?= $openN ?></a></td>
      <td><?= $done ?></td>
      <td class="nowrap"><a class="btn btn-sm" href="<?= h(url('board', ['key' => $p['pkey']])) ?>">Board</a> <a class="btn btn-sm" href="<?= h(url('backlog', ['key' => $p['pkey']])) ?>">Backlog</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php if (can('admin')): ?>
<form class="card" method="post" action="<?= h(url('projects')) ?>">
  <h2>New project</h2>
  <?= csrf_field() ?>
  <div class="row2">
    <label>Key<input name="pkey" value="<?= h($f['pkey']) ?>" required maxlength="10" placeholder="ARC" class="upper"></label>
    <label>Name<input name="name" value="<?= h($f['name']) ?>" required maxlength="120" placeholder="Client portal"></label>
  </div>
  <label>Description<textarea name="description" rows="3"><?= h($f['description']) ?></textarea></label>
  <label>Lead<select name="lead_id"><?= sel(user_options(), $f['lead_id'] ?: current_user()['id'], true, 'No lead') ?></select></label>
  <button class="btn btn-primary" type="submit">Create project</button>
  <p class="muted small">The key starts every issue number (ARC-1, ARC-2…) and cannot be changed later.</p>
</form>
<?php endif; ?>
</div>
