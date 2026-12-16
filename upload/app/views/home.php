<?php defined('ARC') or exit;
function home_row(array $r): string {
    $a = user_by_id((int)$r['assignee_id']);
    return '<li class="irow">' . type_icon($r['type']) . prio_icon($r['priority']) . issue_link($r, true)
        . '<span class="grow"></span>' . status_pill($r['status']) . avatar($a, 'sm') . '</li>';
}
?>
<div class="pagehead"><h1>Hello, <?= h(explode(' ', $me['name'])[0]) ?></h1>
  <?php if (can('member')): ?><a class="btn btn-primary" href="<?= h(url('create')) ?>">+ Create issue</a><?php endif; ?></div>

<?php if (!projects_list()): ?>
  <div class="card"><h2>No projects yet</h2><p><?= can('admin') ? 'Create the first project to start tracking work.' : 'Ask an admin to create a project.' ?></p>
  <?php if (can('admin')): ?><a class="btn btn-primary" href="<?= h(url('projects')) ?>">Create a project</a><?php endif; ?></div>
<?php endif; ?>

<div class="grid-2">
  <section class="card">
    <h2>Assigned to me <span class="count"><?= count($mine) ?></span></h2>
    <?php if (!$mine): ?><p class="empty">Nothing open is assigned to you.</p><?php else: ?>
    <ul class="ilist"><?php foreach (array_slice($mine, 0, 15) as $r) echo home_row($r); ?></ul>
    <?php if (count($mine) > 15): ?><a href="<?= h(url('issues', ['assignee' => 'me', 'open' => '1'])) ?>">See all <?= count($mine) ?></a><?php endif; ?>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Active sprints</h2>
    <?php if (!$sprints): ?><p class="empty">No sprint is running.</p><?php endif; ?>
    <?php foreach ($sprints as $s): $pg = $prog[(int)$s['id']] ?? []; $tot = array_sum($pg); $done = $pg['Done'] ?? 0; $pct = $tot ? round($done / $tot * 100) : 0;
      $left = $s['end_date'] ? (int)floor((strtotime($s['end_date']) - strtotime(date('Y-m-d'))) / 86400) : null; ?>
      <div class="sprintline">
        <div><a href="<?= h(url('board', ['key' => $s['pkey']])) ?>"><strong><?= h($s['name']) ?></strong></a> <span class="muted small"><?= h($s['project_name']) ?></span>
          <span class="muted small"> · <?= $left === null ? '' : ($left < 0 ? '<span class="late">' . abs($left) . ' days over</span>' : $left . ' days left') ?></span></div>
        <div class="bar" title="<?= $done ?> of <?= $tot ?> done"><span class="bar-fill w<?= (int)(round($pct / 5) * 5) ?>"></span></div>
        <div class="muted small"><?= $done ?>/<?= $tot ?> done (<?= $pct ?>%)</div>
      </div>
    <?php endforeach; ?>
  </section>

  <?php if ($overdue): ?>
  <section class="card">
    <h2>Overdue <span class="count late"><?= count($overdue) ?></span></h2>
    <ul class="ilist"><?php foreach ($overdue as $r): ?>
      <li class="irow"><?= type_icon($r['type']) ?><?= issue_link($r, true) ?><span class="grow"></span><span class="late small"><?= h(nice_date($r['due_date'])) ?></span><?= avatar(user_by_id((int)$r['assignee_id']), 'sm') ?></li>
    <?php endforeach; ?></ul>
  </section>
  <?php endif; ?>

  <section class="card">
    <h2>Recently updated</h2>
    <?php if (!$recent): ?><p class="empty">No issues yet.</p><?php endif; ?>
    <ul class="ilist"><?php foreach ($recent as $r): ?>
      <li class="irow"><?= type_icon($r['type']) ?><?= issue_link($r, true) ?><span class="grow"></span><span class="muted small"><?= h(ago($r['updated_at'])) ?></span><?= avatar(user_by_id((int)$r['assignee_id']), 'sm') ?></li>
    <?php endforeach; ?></ul>
  </section>

  <?php if ($reported): ?>
  <section class="card">
    <h2>Reported by me, still open</h2>
    <ul class="ilist"><?php foreach ($reported as $r) echo home_row($r); ?></ul>
  </section>
  <?php endif; ?>
</div>
