<?php defined('ARC') or exit;
$q = array_filter($f, fn($v) => $v !== '');
$projOpts = []; foreach (projects_list() as $pp) $projOpts[$pp['pkey']] = $pp['pkey'] . ' — ' . $pp['name'];
$userOpts = ['me' => 'Me', 'none' => 'Unassigned'] + user_options();
?>
<div class="pagehead">
  <div><h1>Issues</h1><div class="muted small"><?= $total ?> found</div></div>
  <div class="head-actions"><a class="btn" href="<?= h(url('issues', $q + ['export' => 'csv'])) ?>">Export CSV</a></div>
</div>
<form class="filters card" method="get" action="index.php">
  <input type="hidden" name="p" value="issues">
  <input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Text in summary or description" class="grow">
  <select name="project" aria-label="Project"><?= sel($projOpts, $f['project'], true, 'All projects') ?></select>
  <select name="type" aria-label="Type"><?= sel(TYPES, $f['type'], true, 'Any type') ?></select>
  <select name="status" aria-label="Status"><?= sel(STATUSES, $f['status'], true, 'Any status') ?></select>
  <select name="priority" aria-label="Priority"><?= sel(PRIORITIES, $f['priority'], true, 'Any priority') ?></select>
  <select name="assignee" aria-label="Assignee"><?= sel($userOpts, $f['assignee'], true, 'Anyone') ?></select>
  <input name="label" value="<?= h($f['label']) ?>" placeholder="Label" size="10">
  <label class="check"><input type="checkbox" name="open" value="1" <?= $f['open'] === '1' ? 'checked' : '' ?>> Open only</label>
  <select name="sort" aria-label="Sort"><?= sel(['updated' => 'Recently updated', 'created' => 'Newest', 'priority' => 'Priority', 'due' => 'Due date', 'key' => 'Key'], $f['sort']) ?></select>
  <button class="btn btn-primary">Search</button>
  <a class="btn btn-ghost" href="<?= h(url('issues')) ?>">Clear</a>
</form>

<div class="card flush">
<table class="tbl">
  <thead><tr><th></th><th>Key</th><th>Summary</th><th>Status</th><th>Assignee</th><th>Sprint</th><th>Due</th><th>Updated</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="8" class="empty">No issues match.</td></tr><?php endif; ?>
  <?php foreach ($rows as $r): $a = user_by_id((int)$r['assignee_id']); $s = sprint_by_id((int)$r['sprint_id']); ?>
    <tr>
      <td class="nowrap"><?= type_icon($r['type']) ?><?= prio_icon($r['priority']) ?></td>
      <td class="nowrap"><?= issue_link($r) ?></td>
      <td><a class="ititle" href="<?= h(url('issue', ['key' => issue_key($r)])) ?>"><?= h($r['title']) ?></a>
        <?php if ($r['labels']): foreach (explode(' ', $r['labels']) as $l): ?> <a class="tag" href="<?= h(url('issues', ['label' => $l])) ?>"><?= h($l) ?></a><?php endforeach; endif; ?></td>
      <td><?= status_pill($r['status']) ?></td>
      <td class="nowrap"><?= avatar($a, 'sm') ?> <?= h($a['name'] ?? '') ?></td>
      <td class="small"><?= h($s['name'] ?? '') ?></td>
      <td class="nowrap small <?= $r['due_date'] && $r['status'] !== 'Done' && $r['due_date'] < date('Y-m-d') ? 'late' : '' ?>"><?= h(nice_date($r['due_date'])) ?></td>
      <td class="nowrap small muted"><?= h(ago($r['updated_at'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php if ($pages > 1): ?>
<nav class="pager">
  <?php if ($page > 1): ?><a class="btn btn-sm" href="<?= h(url('issues', $q + ['page' => $page - 1])) ?>">← Previous</a><?php endif; ?>
  <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?><a class="btn btn-sm" href="<?= h(url('issues', $q + ['page' => $page + 1])) ?>">Next →</a><?php endif; ?>
</nav>
<?php endif; ?>
