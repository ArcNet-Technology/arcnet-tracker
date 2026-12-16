<?php defined('ARC') or exit;
$p = $project; $canEdit = can('member');
$sprintOpts = []; foreach ($sprints as $s) $sprintOpts[$s['id']] = $s['name'];
$planned = array_filter($sprints, fn($s) => $s['state'] === 'planned');
$hasActive = (bool)array_filter($sprints, fn($s) => $s['state'] === 'active');

$row = function (array $r) use ($p, $sprintOpts, $canEdit, $epicNames) {
    $a = user_by_id((int)$r['assignee_id']);
    ob_start(); ?>
    <li class="brow" data-uid="<?= (int)$r['assignee_id'] ?>">
      <?= type_icon($r['type']) ?><?= prio_icon($r['priority']) ?>
      <?= issue_link($r) ?>
      <a class="ititle" href="<?= h(url('issue', ['key' => issue_key($r)])) ?>"><?= h($r['title']) ?></a>
      <?php if ($r['parent_id'] && isset($epicNames[(int)$r['parent_id']])): ?><span class="epic-tag"><?= h(mb_strimwidth($epicNames[(int)$r['parent_id']], 0, 28, '…')) ?></span><?php endif; ?>
      <span class="grow"></span>
      <?= status_pill($r['status']) ?>
      <span class="pts" title="Story points"><?= $r['story_points'] === null ? '–' : (int)$r['story_points'] ?></span>
      <?= avatar($a, 'sm') ?>
      <?php if ($canEdit): ?>
      <form method="post" action="<?= h(url('sprint')) ?>" class="mini">
        <?= csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="issue_id" value="<?= (int)$r['id'] ?>">
        <select name="sprint_id" data-autosubmit aria-label="Move <?= h(issue_key($r)) ?> to"><?= sel($sprintOpts, $r['sprint_id'], true, 'Backlog') ?></select>
        <noscript><button class="btn btn-sm">Move</button></noscript>
      </form>
      <?php endif; ?>
    </li>
    <?php return ob_get_clean();
};
$pts = fn(array $rows) => array_sum(array_map(fn($r) => (int)$r['story_points'], $rows));
?>
<div class="pagehead">
  <div><div class="crumbs"><a href="<?= h(url('projects')) ?>">Projects</a> / <?= h($p['name']) ?></div><h1>Backlog</h1></div>
  <div class="head-actions">
    <?php if ($canEdit): ?>
      <form method="post" action="<?= h(url('sprint')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="create"><input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>"><button class="btn">Create sprint</button></form>
      <a class="btn btn-primary" href="<?= h(url('create', ['project' => $p['pkey']])) ?>">+ Create issue</a>
    <?php endif; ?>
  </div>
</div>

<div class="grid-main-side">
<div>
<?php foreach ($sprints as $s): $rows = $bySprint[(int)$s['id']]; $done = count(array_filter($rows, fn($r) => $r['status'] === 'Done')); ?>
  <section class="card sprint <?= $s['state'] === 'active' ? 'is-active' : '' ?>">
    <header class="sprinthead">
      <div>
        <h2><?= h($s['name']) ?> <?= $s['state'] === 'active' ? '<span class="tag tag-active">Active</span>' : '' ?></h2>
        <div class="muted small">
          <?= $s['start_date'] ? h(nice_date($s['start_date'])) . ' – ' . h(nice_date($s['end_date'])) . ' · ' : '' ?>
          <?= count($rows) ?> issues · <?= $pts($rows) ?> points<?= $s['state'] === 'active' ? " · $done done" : '' ?>
          <?= $s['goal'] ? '<br>Goal: ' . h($s['goal']) : '' ?>
        </div>
      </div>
      <?php if ($canEdit): ?>
      <div class="head-actions">
        <?php if ($s['state'] === 'planned'): ?>
          <form method="post" action="<?= h(url('sprint')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="start"><input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="sprint_id" value="<?= (int)$s['id'] ?>">
            <button class="btn btn-primary btn-sm" <?= $hasActive ? 'disabled title="Complete the active sprint first"' : '' ?>>Start sprint</button></form>
        <?php else: ?>
          <details class="menu"><summary class="btn btn-sm btn-primary">Complete sprint</summary>
            <div class="menu-pop right pad">
              <form method="post" action="<?= h(url('sprint')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="sprint_id" value="<?= (int)$s['id'] ?>">
                <p><strong><?= $done ?></strong> done, <strong><?= count($rows) - $done ?></strong> not done.</p>
                <label>Move unfinished issues to<select name="move_to"><option value="">Backlog</option><?php foreach ($planned as $pl): ?><option value="<?= (int)$pl['id'] ?>"><?= h($pl['name']) ?></option><?php endforeach; ?></select></label>
                <button class="btn btn-primary btn-sm">Complete</button>
              </form>
            </div></details>
        <?php endif; ?>
        <a class="btn btn-sm" href="<?= h(url('backlog', ['key' => $p['pkey'], 'edit' => $s['id']])) ?>">Edit</a>
        <?php if ($s['state'] === 'planned'): ?>
          <form method="post" action="<?= h(url('sprint')) ?>" data-confirm="Delete <?= h($s['name']) ?>? Its issues go back to the backlog."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="sprint_id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-ghost" title="Delete sprint">✕</button></form>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </header>
    <?php if ($canEdit && $editSprint === (int)$s['id']): ?>
      <form method="post" action="<?= h(url('sprint')) ?>" class="inline-form sprint-edit">
        <?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="sprint_id" value="<?= (int)$s['id'] ?>">
        <label>Name<input name="name" value="<?= h($s['name']) ?>" required maxlength="120"></label>
        <label>Start<input type="date" name="start_date" value="<?= h($s['start_date']) ?>"></label>
        <label>End<input type="date" name="end_date" value="<?= h($s['end_date']) ?>"></label>
        <label class="grow">Goal<input name="goal" value="<?= h($s['goal']) ?>" maxlength="500"></label>
        <div class="actions"><button class="btn btn-primary">Save</button> <a class="btn" href="<?= h(url('backlog', ['key' => $p['pkey']])) ?>">Cancel</a></div>
      </form>
    <?php endif; ?>
    <ul class="blist"><?php if (!$rows): ?><li class="empty">Plan this sprint: use the “Backlog” menu on an issue below to move it here.</li><?php endif; foreach ($rows as $r) echo $row($r); ?></ul>
  </section>
<?php endforeach; ?>

  <section class="card sprint">
    <header class="sprinthead"><div><h2>Backlog</h2><div class="muted small"><?= count($backlog) ?> issues · <?= $pts($backlog) ?> points</div></div>
      <?php if ($canEdit): ?><a class="btn btn-sm" href="<?= h(url('create', ['project' => $p['pkey']])) ?>">+ Create issue</a><?php endif; ?></header>
    <ul class="blist"><?php if (!$backlog): ?><li class="empty">The backlog is empty.</li><?php endif; foreach ($backlog as $r) echo $row($r); ?></ul>
  </section>

  <?php if ($closed): ?>
  <details class="card"><summary><strong>Completed sprints</strong></summary>
    <ul class="ilist"><?php foreach ($closed as $c): ?>
      <li class="irow"><a href="<?= h(url('issues', ['project' => $p['pkey']])) ?>"><?= h($c['name']) ?></a><span class="grow"></span><span class="muted small">completed <?= h(when($c['completed_at'], 'j M Y')) ?></span></li>
    <?php endforeach; ?></ul>
  </details>
  <?php endif; ?>
</div>

<aside class="card">
  <h2>Epics</h2>
  <?php if (!$epics): ?><p class="empty">No epics. Epics group stories that deliver one bigger outcome.</p><?php endif; ?>
  <?php foreach ($epics as $e): $g = $eprog[(int)$e['id']] ?? []; $t = array_sum($g); $d = $g['Done'] ?? 0; $pct = $t ? round($d / $t * 100) : 0; ?>
    <div class="epicline <?= $e['status'] === 'Done' ? 'dim' : '' ?>">
      <a href="<?= h(url('issue', ['key' => $p['pkey'] . '-' . $e['number']])) ?>"><span class="ti ti-epic">E</span> <?= h($e['title']) ?></a>
      <div class="bar"><span class="bar-fill w<?= (int)(round($pct / 5) * 5) ?>"></span></div>
      <div class="muted small"><?= $d ?>/<?= $t ?> done<?= $e['due_date'] ? ' · due ' . h(nice_date($e['due_date'])) : '' ?></div>
    </div>
  <?php endforeach; ?>
  <?php if ($canEdit): ?><a class="btn btn-sm" href="<?= h(url('create', ['project' => $p['pkey'], 'type' => 'Epic'])) ?>">+ Epic</a><?php endif; ?>
</aside>
</div>
