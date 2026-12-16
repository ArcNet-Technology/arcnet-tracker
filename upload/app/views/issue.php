<?php defined('ARC') or exit;
$key = issue_key($i); $me = current_user(); $canEdit = can('member');
$action = url('issue', ['key' => $key]);
$quick = function (string $field, array $opts, $value, bool $blank = false, string $blankLabel = '—') use ($action, $canEdit) {
    if (!$canEdit) return '';
    return '<form method="post" action="' . h($action) . '" class="quick">' . csrf_field()
        . '<select name="' . h($field) . '" data-autosubmit aria-label="' . h(FIELD_LABELS[$field] ?? $field) . '">' . sel($opts, $value, $blank, $blankLabel) . '</select>'
        . '<noscript><button class="btn btn-sm">Set</button></noscript></form>';
};
$assignee = user_by_id((int)$i['assignee_id']); $reporter = user_by_id((int)$i['reporter_id']);
$sprint = sprint_by_id((int)$i['sprint_id']);
?>
<div class="crumbs">
  <a href="<?= h(url('projects')) ?>">Projects</a> / <a href="<?= h(url('board', ['key' => $i['pkey']])) ?>"><?= h($i['project_name']) ?></a>
  <?php if ($parent): ?> / <?= type_icon($parent['type']) ?> <?= issue_link($parent) ?><?php endif; ?>
  / <?= type_icon($i['type']) ?> <span class="ikey"><?= h($key) ?></span>
</div>

<?php if ($editing && $canEdit):
  $f = array_merge($i, array_map(fn($v) => is_string($v) ? $v : '', array_intersect_key($_POST, $i)));
  foreach (['assignee_id', 'sprint_id', 'parent_id', 'story_points', 'due_date', 'labels', 'description'] as $k) $f[$k] = $f[$k] ?? '';
  $pid = (int)$i['project_id']; $excludeId = (int)$i['id']; ?>
  <h1>Edit <?= h($key) ?></h1>
  <form class="card form-wide" method="post" action="<?= h($action) ?>">
    <?= csrf_field() ?>
    <?php require __DIR__ . '/errors.php'; ?>
    <?php require __DIR__ . '/issue_fields.php'; ?>
    <div class="actions"><button class="btn btn-primary" type="submit">Save</button> <a class="btn btn-ghost" href="<?= h($action) ?>">Cancel</a></div>
  </form>
<?php else: ?>

<div class="issue-grid">
<div class="issue-main">
  <h1 class="issue-title"><?= h($i['title']) ?></h1>
  <?php require __DIR__ . '/errors.php'; ?>
  <div class="issue-actions">
    <?php if ($canEdit): ?>
      <a class="btn btn-sm" href="<?= h(url('issue', ['key' => $key, 'edit' => '1'])) ?>" id="editBtn" title="Edit (e)">✎ Edit</a>
      <?php if ($i['type'] !== 'Subtask' && $i['type'] !== 'Epic'): ?><a class="btn btn-sm" href="<?= h(url('create', ['parent' => $i['id']])) ?>">+ Sub-task</a><?php endif; ?>
      <?php if ($i['type'] === 'Epic'): ?><a class="btn btn-sm" href="<?= h(url('create', ['parent' => $i['id'], 'type' => 'Story'])) ?>">+ Issue in epic</a><?php endif; ?>
      <a class="btn btn-sm" href="#files" data-focus="#fileInput">📎 Attach</a>
    <?php endif; ?>
    <a class="btn btn-sm" href="#comments" data-focus="#commentBox">💬 Comment</a>
    <button class="btn btn-sm btn-ghost" type="button" data-copy="<?= h($key . ' ' . $i['title']) ?>">Copy key</button>
  </div>

  <section class="block">
    <h3>Description</h3>
    <div class="prose"><?= $i['description'] !== '' && $i['description'] !== null ? fmt_text($i['description']) : '<span class="muted">No description.</span>' ?></div>
  </section>

  <?php if ($children || $i['type'] === 'Epic'): $cd = count(array_filter($children, fn($c) => $c['status'] === 'Done')); ?>
  <section class="block">
    <h3><?= $i['type'] === 'Epic' ? 'Issues in this epic' : 'Sub-tasks' ?> <span class="count"><?= $cd ?>/<?= count($children) ?></span></h3>
    <?php if ($children): ?>
      <div class="bar"><span class="bar-fill w<?= (int)(round(($children ? $cd / count($children) : 0) * 20) * 5) ?>"></span></div>
      <ul class="ilist"><?php foreach ($children as $c): ?>
        <li class="irow"><?= type_icon($c['type']) ?><?= prio_icon($c['priority']) ?><?= issue_link($c, true) ?><span class="grow"></span><?= status_pill($c['status']) ?><?= avatar(user_by_id((int)$c['assignee_id']), 'sm') ?></li>
      <?php endforeach; ?></ul>
    <?php else: ?><p class="empty">Nothing yet.</p><?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="block" id="files">
    <h3>Attachments <span class="count"><?= count($files) ?></span></h3>
    <?php if ($files): ?><ul class="files"><?php foreach ($files as $a): ?>
      <li>
        <a href="<?= h(url('file', ['id' => $a['id']])) ?>" target="_blank" rel="noopener"><?= h($a['filename']) ?></a>
        <span class="muted small"><?= h(fmt_bytes((int)$a['size'])) ?> · <?= h(user_by_id((int)$a['user_id'])['name'] ?? '') ?> · <?= h(ago($a['created_at'])) ?></span>
        <a class="small" href="<?= h(url('file', ['id' => $a['id'], 'dl' => '1'])) ?>">download</a>
        <?php if ($canEdit && ((int)$a['user_id'] === (int)$me['id'] || can('admin'))): ?>
          <form method="post" action="<?= h(url('attach')) ?>" class="inline" data-confirm="Remove <?= h($a['filename']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="issue_id" value="<?= (int)$i['id'] ?>"><input type="hidden" name="attachment_id" value="<?= (int)$a['id'] ?>"><button class="linkbtn small">remove</button></form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?></ul><?php endif; ?>
    <?php if ($canEdit): ?>
      <form method="post" action="<?= h(url('attach')) ?>" enctype="multipart/form-data" class="upload">
        <?= csrf_field() ?><input type="hidden" name="issue_id" value="<?= (int)$i['id'] ?>">
        <input type="file" name="files[]" multiple id="fileInput" data-autosubmit>
        <noscript><button class="btn btn-sm">Upload</button></noscript>
        <span class="muted small">Up to <?= (int)cfg('max_upload_mb') ?> MB each</span>
      </form>
    <?php endif; ?>
  </section>

  <section class="block" id="comments">
    <div class="tabs" data-tabs>
      <button type="button" class="on" data-tab="tab-comments">Comments <span class="count"><?= count($comments) ?></span></button>
      <button type="button" data-tab="tab-history">History</button>
    </div>
    <div id="tab-comments">
      <form method="post" action="<?= h(url('comment')) ?>" class="commentform">
        <?= csrf_field() ?><input type="hidden" name="issue_id" value="<?= (int)$i['id'] ?>">
        <div class="cf-row"><?= avatar($me) ?><textarea name="body" id="commentBox" rows="3" placeholder="Add a comment… (Ctrl+Enter to save)" required maxlength="20000"></textarea></div>
        <div class="actions"><button class="btn btn-primary btn-sm">Save comment</button></div>
      </form>
      <?php foreach (array_reverse($comments) as $c): $cu = user_by_id((int)$c['user_id']); ?>
        <article class="comment" id="c<?= (int)$c['id'] ?>">
          <?= avatar($cu) ?>
          <div class="c-body">
            <div class="c-head"><strong><?= h($cu['name'] ?? 'Former user') ?></strong> <span class="muted small"><?= h(when($c['created_at'])) ?><?= $c['updated_at'] ? ' · edited' : '' ?></span></div>
            <div class="prose" data-view><?= fmt_text($c['body']) ?></div>
            <?php if ((int)$c['user_id'] === (int)$me['id']): ?>
              <form method="post" action="<?= h(url('comment')) ?>" class="c-edit" hidden data-edit>
                <?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="issue_id" value="<?= (int)$i['id'] ?>"><input type="hidden" name="comment_id" value="<?= (int)$c['id'] ?>">
                <textarea name="body" rows="3" required maxlength="20000"><?= h($c['body']) ?></textarea>
                <div class="actions"><button class="btn btn-primary btn-sm">Save</button> <button type="button" class="btn btn-sm btn-ghost" data-edit-cancel>Cancel</button></div>
              </form>
            <?php endif; ?>
            <div class="c-actions">
              <?php if ((int)$c['user_id'] === (int)$me['id']): ?><button type="button" class="linkbtn small" data-edit-toggle>Edit</button><?php endif; ?>
              <?php if ((int)$c['user_id'] === (int)$me['id'] || can('admin')): ?>
                <form method="post" action="<?= h(url('comment')) ?>" class="inline" data-confirm="Delete this comment?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="issue_id" value="<?= (int)$i['id'] ?>"><input type="hidden" name="comment_id" value="<?= (int)$c['id'] ?>"><button class="linkbtn small">Delete</button></form>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <div id="tab-history" hidden>
      <ul class="history">
      <?php foreach ($history as $hrow): $hu = user_by_id((int)$hrow['user_id']); $fl = FIELD_LABELS[$hrow['field']] ?? $hrow['field']; ?>
        <li><?= avatar($hu, 'sm') ?> <strong><?= h($hu['name'] ?? 'Someone') ?></strong>
          <?php if ($hrow['field'] === 'created'): ?> created the issue
          <?php elseif ($hrow['field'] === 'description'): ?> updated the description
          <?php elseif ($hrow['field'] === 'attachment'): ?> <?= $hrow['new_value'] !== null ? 'attached <em>' . h($hrow['new_value']) . '</em>' : 'removed <em>' . h($hrow['old_value']) . '</em>' ?>
          <?php else: ?> changed <strong><?= h($fl) ?></strong>: <span class="old"><?= h($hrow['old_value'] ?? 'None') ?></span> → <span class="new"><?= h($hrow['new_value'] ?? 'None') ?></span>
          <?php endif; ?>
          <span class="muted small"><?= h(when($hrow['created_at'])) ?></span></li>
      <?php endforeach; ?>
      </ul>
    </div>
  </section>
</div>

<aside class="issue-side">
  <div class="card">
    <div class="statusbox">
      <?php if ($canEdit): ?><?= $quick('status', STATUSES, $i['status']) ?><?php else: ?><?= status_pill($i['status']) ?><?php endif; ?>
    </div>
    <dl class="details">
      <dt>Assignee</dt>
      <dd><?php if ($canEdit): ?><?= $quick('assignee_id', user_options(), $i['assignee_id'], true, 'Unassigned') ?>
          <?php if ((int)$i['assignee_id'] !== (int)$me['id']): ?><form method="post" action="<?= h($action) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="assign_me" value="1"><button class="linkbtn small">Assign to me</button></form><?php endif; ?>
        <?php else: ?><?= avatar($assignee, 'sm') ?> <?= h($assignee['name'] ?? 'Unassigned') ?><?php endif; ?></dd>
      <dt>Reporter</dt><dd><?= avatar($reporter, 'sm') ?> <?= h($reporter['name'] ?? '—') ?></dd>
      <dt>Priority</dt><dd><?= $canEdit ? $quick('priority', PRIORITIES, $i['priority']) : prio_icon($i['priority']) . ' ' . h($i['priority']) ?></dd>
      <dt>Type</dt><dd><?= type_icon($i['type']) ?> <?= h(TYPES[$i['type']] ?? $i['type']) ?></dd>
      <?php if ($i['type'] !== 'Epic'): ?>
      <dt>Sprint</dt><dd><?= $canEdit && $i['type'] !== 'Subtask' ? $quick('sprint_id', sprint_options((int)$i['project_id']), $i['sprint_id'], true, 'Backlog') : h($sprint['name'] ?? 'Backlog') ?></dd>
      <?php endif; ?>
      <dt>Parent</dt><dd><?= $parent ? issue_link($parent, true) : '<span class="muted">None</span>' ?></dd>
      <dt>Story points</dt><dd><?= $i['story_points'] === null ? '<span class="muted">—</span>' : (int)$i['story_points'] ?></dd>
      <dt>Due</dt><dd class="<?= $i['due_date'] && $i['status'] !== 'Done' && $i['due_date'] < date('Y-m-d') ? 'late' : '' ?>"><?= $i['due_date'] ? h(nice_date($i['due_date'])) : '<span class="muted">—</span>' ?></dd>
      <dt>Labels</dt><dd><?php if ($i['labels']): foreach (explode(' ', $i['labels']) as $l): ?><a class="tag" href="<?= h(url('issues', ['label' => $l])) ?>"><?= h($l) ?></a> <?php endforeach; else: ?><span class="muted">None</span><?php endif; ?></dd>
    </dl>
    <div class="muted small dates">
      Created <?= h(when($i['created_at'])) ?><br>Updated <?= h(ago($i['updated_at'])) ?>
      <?= $i['resolved_at'] ? '<br>Resolved ' . h(when($i['resolved_at'])) : '' ?>
    </div>
  </div>
  <?php if ($canEdit): ?>
  <details class="card more">
    <summary>More actions</summary>
    <?php if ($i['type'] !== 'Subtask'): ?>
    <form method="post" action="<?= h($action) ?>" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="move_project">
      <label>Move to project<select name="project_id"><?php foreach (projects_list() as $pp): if ((int)$pp['id'] === (int)$i['project_id']) continue; ?><option value="<?= (int)$pp['id'] ?>"><?= h($pp['pkey'] . ' — ' . $pp['name']) ?></option><?php endforeach; ?></select></label>
      <button class="btn btn-sm">Move (gets a new key)</button>
    </form>
    <?php endif; ?>
    <?php if (can('admin') || (int)$i['reporter_id'] === (int)$me['id']): ?>
    <form method="post" action="<?= h($action) ?>" data-confirm="Delete <?= h($key) ?><?= $i['type'] !== 'Subtask' ? ' and its sub-tasks' : '' ?>? This cannot be undone.">
      <?= csrf_field() ?><input type="hidden" name="action" value="delete">
      <button class="btn btn-sm btn-danger">Delete issue</button>
    </form>
    <?php endif; ?>
  </details>
  <?php endif; ?>
</aside>
</div>
<?php endif; ?>
