<?php defined('ARC') or exit; $p = $project; $canMove = can('member'); ?>
<div class="pagehead">
  <div>
    <div class="crumbs"><a href="<?= h(url('projects')) ?>">Projects</a> / <?= h($p['name']) ?></div>
    <h1><?= $view === 'sprint' ? h($active['name']) : 'Board' ?></h1>
    <?php if ($view === 'sprint'): ?>
      <div class="muted small"><?= h(nice_date($active['start_date'])) ?> – <?= h(nice_date($active['end_date'])) ?><?= $active['goal'] ? ' · Goal: ' . h($active['goal']) : '' ?></div>
    <?php else: ?>
      <div class="muted small">All open work<?= $active ? '' : ' (no sprint running — start one from the Backlog)' ?>. Done shows the last 14 days.</div>
    <?php endif; ?>
  </div>
  <div class="head-actions">
    <?php if ($active): ?>
      <div class="seg">
        <a class="<?= $view === 'sprint' ? 'on' : '' ?>" href="<?= h(url('board', ['key' => $p['pkey']])) ?>">Active sprint</a>
        <a class="<?= $view === 'all' ? 'on' : '' ?>" href="<?= h(url('board', ['key' => $p['pkey'], 'view' => 'all'])) ?>">All issues</a>
      </div>
    <?php endif; ?>
    <?php if ($canMove): ?><a class="btn btn-primary" href="<?= h(url('create', ['project' => $p['pkey']] + ($view === 'sprint' ? ['sprint' => $active['id']] : []))) ?>">+ Create</a><?php endif; ?>
  </div>
</div>

<div class="boardbar">
  <input type="search" id="boardFilter" placeholder="Filter this board" aria-label="Filter cards">
  <div class="people" id="peopleFilter">
    <?php foreach ($people as $u): ?><button type="button" class="pf" data-uid="<?= (int)$u['id'] ?>" title="<?= h($u['name']) ?>"><?= avatar($u) ?></button><?php endforeach; ?>
    <button type="button" class="pf" data-uid="0" title="Unassigned"><?= avatar(null) ?></button>
  </div>
  <button type="button" class="btn btn-sm" id="onlyMine" data-me="<?= (int)current_user()['id'] ?>">Only my issues</button>
</div>

<div class="board" data-move-url="<?= h(url('move')) ?>" data-can-move="<?= $canMove ? '1' : '0' ?>">
<?php foreach ($cols as $status => $cards): ?>
  <section class="col" data-status="<?= h($status) ?>">
    <header><span><?= h(STATUSES[$status]) ?></span> <span class="count"><?= count($cards) ?></span></header>
    <div class="cards">
      <?php foreach ($cards as $r): $a = user_by_id((int)$r['assignee_id']); $par = $parents[(int)$r['parent_id']] ?? null; ?>
      <article class="cardi" draggable="<?= $canMove ? 'true' : 'false' ?>" data-id="<?= (int)$r['id'] ?>" data-uid="<?= (int)$r['assignee_id'] ?>"
        data-text="<?= h(strtolower(issue_key($r) . ' ' . $r['title'] . ' ' . $r['labels'] . ' ' . ($par['title'] ?? ''))) ?>">
        <a class="cardlink" href="<?= h(url('issue', ['key' => issue_key($r)])) ?>"><?= h($r['title']) ?></a>
        <?php if ($par): ?><span class="epic-tag <?= $par['type'] === 'Epic' ? '' : 'parent' ?>"><?= h(mb_strimwidth($par['title'], 0, 34, '…')) ?></span><?php endif; ?>
        <?php if ($r['labels']): foreach (explode(' ', $r['labels']) as $l): ?><span class="tag"><?= h($l) ?></span><?php endforeach; endif; ?>
        <footer>
          <?= type_icon($r['type']) ?><span class="ikey<?= $r['status'] === 'Done' ? ' done' : '' ?>"><?= h(issue_key($r)) ?></span>
          <span class="grow"></span>
          <?php if ($r['due_date']): ?><span class="due <?= $r['status'] !== 'Done' && $r['due_date'] < date('Y-m-d') ? 'late' : '' ?>" title="Due"><?= h(date('j M', strtotime($r['due_date']))) ?></span><?php endif; ?>
          <?php if ($r['story_points'] !== null): ?><span class="pts" title="Story points"><?= (int)$r['story_points'] ?></span><?php endif; ?>
          <?= prio_icon($r['priority']) ?><?= avatar($a, 'sm') ?>
        </footer>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>
</div>
<?php if (!$canMove): ?><p class="muted small">You have view access, so cards cannot be moved.</p><?php endif; ?>
