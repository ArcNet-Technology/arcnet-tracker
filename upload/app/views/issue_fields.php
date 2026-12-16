<?php defined('ARC') or exit;
// expects $f (values), $pid (project id), $excludeId
?>
<label>Summary<input name="title" value="<?= h($f['title']) ?>" required maxlength="255" autofocus></label>
<div class="row3">
  <label>Type<select name="type" id="typeSel"><?= sel(TYPES, $f['type']) ?></select></label>
  <label>Priority<select name="priority"><?= sel(PRIORITIES, $f['priority']) ?></select></label>
  <label>Status<select name="status"><?= sel(STATUSES, $f['status']) ?></select></label>
</div>
<label>Description
  <textarea name="description" rows="9" placeholder="What needs doing, why, and how we will know it is done."><?= h($f['description']) ?></textarea>
  <small class="muted">**bold**, `code`, ```code block```, lines starting “- ” become a list, links and keys like <?= h(project_by_id($pid)['pkey'] ?? 'ARC') ?>-12 are linked.</small>
</label>
<div class="row3">
  <label>Assignee<select name="assignee_id"><?= sel(user_options(), $f['assignee_id'], true, 'Unassigned') ?></select></label>
  <label>Sprint<select name="sprint_id"><?= sel(sprint_options($pid), $f['sprint_id'], true, 'Backlog') ?></select></label>
  <label>Parent <small class="muted">(epic, or the issue a sub-task belongs to)</small><select name="parent_id"><?= sel(parent_options($pid, $excludeId), $f['parent_id'], true, 'None') ?></select></label>
</div>
<div class="row3">
  <label>Story points<input name="story_points" value="<?= h($f['story_points']) ?>" inputmode="numeric" pattern="\d{0,3}"></label>
  <label>Due date<input type="date" name="due_date" value="<?= h($f['due_date']) ?>"></label>
  <label>Labels <small class="muted">(space or comma separated)</small><input name="labels" value="<?= h($f['labels']) ?>" placeholder="frontend client-x"></label>
</div>
