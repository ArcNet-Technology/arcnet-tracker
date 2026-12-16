<?php
defined('ARC') or exit;

const TYPES = ['Epic' => 'Epic', 'Story' => 'Story', 'Task' => 'Task', 'Bug' => 'Bug', 'Subtask' => 'Sub-task'];
const STATUSES = ['To Do' => 'To Do', 'In Progress' => 'In Progress', 'In Review' => 'In Review', 'Done' => 'Done'];
const PRIORITIES = ['Highest' => 'Highest', 'High' => 'High', 'Medium' => 'Medium', 'Low' => 'Low', 'Lowest' => 'Lowest'];
const PRIORITY_RANK = ['Highest' => 1, 'High' => 2, 'Medium' => 3, 'Low' => 4, 'Lowest' => 5];
const FIELD_LABELS = [
    'status' => 'Status', 'assignee_id' => 'Assignee', 'priority' => 'Priority', 'type' => 'Type', 'title' => 'Summary',
    'description' => 'Description', 'sprint_id' => 'Sprint', 'parent_id' => 'Parent', 'story_points' => 'Story points',
    'due_date' => 'Due date', 'labels' => 'Labels', 'project_id' => 'Project', 'created' => 'Created', 'comment' => 'Comment',
    'attachment' => 'Attachment',
];

function project_by_key(string $key): ?array { return db_one('SELECT * FROM projects WHERE pkey = ?', [strtoupper($key)]); }
function project_by_id(int $id): ?array {
    static $c = [];
    return $c[$id] ??= db_one('SELECT * FROM projects WHERE id = ?', [$id]);
}
function projects_list(bool $includeArchived = false): array {
    return db_all('SELECT * FROM projects' . ($includeArchived ? '' : ' WHERE archived = 0') . ' ORDER BY name');
}
function project_options(): array { $o = []; foreach (projects_list() as $p) $o[$p['id']] = $p['pkey'] . ' — ' . $p['name']; return $o; }

function issue_key(array $i): string {
    if (isset($i['pkey'])) return $i['pkey'] . '-' . $i['number'];
    $p = project_by_id((int)$i['project_id']); return ($p['pkey'] ?? '?') . '-' . $i['number'];
}
const ISSUE_SELECT = 'SELECT i.*, p.pkey, p.name AS project_name FROM issues i JOIN projects p ON p.id = i.project_id';

function issue_by_key(string $key): ?array {
    if (!preg_match('/^([A-Za-z][A-Za-z0-9]{1,9})-(\d+)$/', trim($key), $m)) return null;
    return db_one(ISSUE_SELECT . ' WHERE p.pkey = ? AND i.number = ?', [strtoupper($m[1]), (int)$m[2]]);
}
function issue_by_id(?int $id): ?array { return $id ? db_one(ISSUE_SELECT . ' WHERE i.id = ?', [$id]) : null; }

function sprint_by_id(?int $id): ?array {
    if (!$id) return null;
    static $c = []; return $c[$id] ??= db_one('SELECT * FROM sprints WHERE id = ?', [$id]);
}
function sprints_open(int $projectId): array {
    return db_all("SELECT * FROM sprints WHERE project_id = ? AND state <> 'closed' ORDER BY CASE WHEN state = 'active' THEN 0 ELSE 1 END, id", [$projectId]);
}
function sprint_options(int $projectId): array { $o = []; foreach (sprints_open($projectId) as $s) $o[$s['id']] = $s['name'] . ($s['state'] === 'active' ? ' (active)' : ''); return $o; }
function epic_options(int $projectId, int $excludeId = 0): array {
    $o = [];
    foreach (db_all("SELECT id, number, title FROM issues WHERE project_id = ? AND type = 'Epic' AND status <> 'Done' AND id <> ? ORDER BY number", [$projectId, $excludeId]) as $e) {
        $o[$e['id']] = '#' . $e['number'] . ' ' . $e['title'];
    }
    return $o;
}
function parent_options(int $projectId, int $excludeId = 0): array {
    // Epics (for stories/tasks/bugs) and ordinary issues (for sub-tasks)
    $o = [];
    $p = project_by_id($projectId);
    foreach (db_all("SELECT id, number, title, type FROM issues WHERE project_id = ? AND type <> 'Subtask' AND id <> ? AND status <> 'Done' ORDER BY CASE WHEN type = 'Epic' THEN 0 ELSE 1 END, number DESC", [$projectId, $excludeId]) as $e) {
        $o[$e['id']] = ($e['type'] === 'Epic' ? 'Epic: ' : '') . $p['pkey'] . '-' . $e['number'] . ' ' . mb_strimwidth($e['title'], 0, 70, '…');
    }
    return $o;
}

// Validate issue input from a form; returns [$clean, $errors]
function issue_input(array $src, ?array $existing = null): array {
    $e = [];
    $v = fn($k) => isset($src[$k]) && is_string($src[$k]) ? trim($src[$k]) : null;
    $out = [];
    $projectId = $existing ? (int)$existing['project_id'] : (int)$v('project_id');
    if (!$existing) {
        $p = $projectId ? project_by_id($projectId) : null;
        if (!$p || $p['archived']) $e[] = 'Choose a project.';
        $out['project_id'] = $projectId;
    }
    if ($v('title') !== null) {
        $t = preg_replace('/\s+/', ' ', $v('title'));
        if ($t === '' || mb_strlen($t) > 255) $e[] = 'Enter a summary (up to 255 characters).';
        $out['title'] = $t;
    }
    if ($v('description') !== null) { $d = str_replace("\r\n", "\n", $v('description')); if (mb_strlen($d) > 60000) $e[] = 'Description is too long.'; $out['description'] = $d; }
    foreach (['type' => TYPES, 'status' => STATUSES, 'priority' => PRIORITIES] as $k => $allowed) {
        if ($v($k) !== null) { if (!isset($allowed[$v($k)])) $e[] = "Choose a valid $k."; else $out[$k] = $v($k); }
    }
    if ($v('assignee_id') !== null) {
        $a = (int)$v('assignee_id');
        if ($a && !db_val('SELECT id FROM users WHERE id = ? AND active = 1', [$a])) $e[] = 'That assignee is not an active user.';
        $out['assignee_id'] = $a ?: null;
    }
    if ($v('sprint_id') !== null) {
        $s = (int)$v('sprint_id');
        if ($s) { $sp = sprint_by_id($s); if (!$sp || (int)$sp['project_id'] !== $projectId || $sp['state'] === 'closed') $e[] = 'That sprint is not open in this project.'; }
        $out['sprint_id'] = $s ?: null;
    }
    if ($v('parent_id') !== null) {
        $pid = (int)$v('parent_id');
        if ($pid) {
            $par = issue_by_id($pid);
            if (!$par || (int)$par['project_id'] !== $projectId) $e[] = 'The parent must be in the same project.';
            elseif ($existing && (int)$par['id'] === (int)$existing['id']) $e[] = 'An issue cannot be its own parent.';
            elseif ($par['type'] === 'Subtask') $e[] = 'A sub-task cannot be a parent.';
            elseif ($existing && (int)$par['parent_id'] === (int)$existing['id']) $e[] = 'That would make a loop of parents.';
        }
        $out['parent_id'] = $pid ?: null;
    }
    if ($v('story_points') !== null) {
        $sp = $v('story_points');
        if ($sp !== '' && (!ctype_digit($sp) || (int)$sp > 999)) $e[] = 'Story points must be a whole number (0–999).';
        $out['story_points'] = $sp === '' ? null : (int)$sp;
    }
    if ($v('due_date') !== null) { if (!valid_date($v('due_date'))) $e[] = 'Due date must be a date.'; $out['due_date'] = $v('due_date') ?: null; }
    if ($v('labels') !== null) {
        $labels = array_unique(array_filter(array_map(fn($l) => preg_replace('/[^\p{L}\p{N}_.-]/u', '', $l), preg_split('/[\s,]+/', $v('labels')))));
        $out['labels'] = mb_substr(implode(' ', $labels), 0, 255) ?: null;
    }
    // rules
    $type = $out['type'] ?? ($existing['type'] ?? 'Task');
    $parent = array_key_exists('parent_id', $out) ? $out['parent_id'] : ($existing['parent_id'] ?? null);
    if ($type === 'Subtask' && !$parent) $e[] = 'A sub-task needs a parent issue.';
    if ($type === 'Epic' && $parent) { $par = issue_by_id((int)$parent); if ($par) $e[] = 'An epic cannot have a parent.'; }
    if ($type !== 'Subtask' && $parent) {
        $par = issue_by_id((int)$parent);
        if ($par && $par['type'] !== 'Epic') $e[] = 'Only sub-tasks can sit under a story, task or bug. Pick an epic, or make this a sub-task.';
    }
    if ($type === 'Subtask' && $parent) { $par = issue_by_id((int)$parent); if ($par && $par['type'] === 'Epic') $e[] = 'A sub-task must sit under a story, task or bug, not an epic.'; }
    return [$out, $e];
}

function create_issue(array $data, array $user): array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $p = db_one('SELECT * FROM projects WHERE id = ?', [$data['project_id']]);
        $num = (int)$p['next_number'];
        db_q('UPDATE projects SET next_number = ? WHERE id = ? AND next_number = ?', [$num + 1, $p['id'], $num]);
        $max = (int)db_val('SELECT MAX(sort_order) FROM issues WHERE project_id = ?', [$p['id']]);
        $row = array_merge([
            'type' => 'Task', 'status' => 'To Do', 'priority' => 'Medium', 'description' => '',
            'assignee_id' => null, 'parent_id' => null, 'sprint_id' => null, 'story_points' => null, 'due_date' => null, 'labels' => null,
        ], $data, [
            'number' => $num, 'reporter_id' => $user['id'], 'sort_order' => $max + 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($row['type'] === 'Subtask' && $row['parent_id'] && empty($data['sprint_id'])) {
            $par = issue_by_id((int)$row['parent_id']); $row['sprint_id'] = $par['sprint_id'] ?? null;
        }
        if ($row['status'] === 'Done') $row['resolved_at'] = now();
        $id = db_insert('issues', $row);
        log_activity($id, $user['id'], 'created', null, null);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    return issue_by_id($id);
}

function update_issue(array $issue, array $changes, array $user): int {
    $diff = [];
    foreach ($changes as $k => $v) {
        $old = $issue[$k] ?? null;
        if ((string)$old !== (string)$v || ($old === null) !== ($v === null)) $diff[$k] = $v;
    }
    if (!$diff) return 0;
    if (isset($diff['status'])) $diff['resolved_at'] = $diff['status'] === 'Done' ? now() : null;
    $diff['updated_at'] = now();
    db_update('issues', (int)$issue['id'], $diff);
    foreach ($diff as $k => $v) {
        if (in_array($k, ['updated_at', 'resolved_at'], true)) continue;
        log_activity((int)$issue['id'], (int)$user['id'], $k, $k === 'description' ? null : field_display($k, $issue[$k] ?? null), $k === 'description' ? null : field_display($k, $v));
    }
    // sub-tasks follow their parent's sprint
    if (array_key_exists('sprint_id', $diff) && $issue['type'] !== 'Subtask') {
        db_q("UPDATE issues SET sprint_id = ? WHERE parent_id = ? AND type = 'Subtask' AND status <> 'Done'", [$diff['sprint_id'], $issue['id']]);
    }
    return count($diff) - 1;
}

function log_activity(int $issueId, ?int $userId, string $field, $old, $new): void {
    db_insert('activity', ['issue_id' => $issueId, 'user_id' => $userId, 'field' => $field,
        'old_value' => $old === null ? null : mb_substr((string)$old, 0, 500), 'new_value' => $new === null ? null : mb_substr((string)$new, 0, 500), 'created_at' => now()]);
}
function touch_issue(int $id): void { db_q('UPDATE issues SET updated_at = ? WHERE id = ?', [now(), $id]); }

function field_display(string $k, $v): ?string {
    if ($v === null || $v === '') return null;
    switch ($k) {
        case 'assignee_id': $u = user_by_id((int)$v); return $u['name'] ?? 'Unknown';
        case 'sprint_id': $s = sprint_by_id((int)$v); return $s['name'] ?? 'Deleted sprint';
        case 'parent_id': $i = issue_by_id((int)$v); return $i ? issue_key($i) . ' ' . $i['title'] : 'Deleted issue';
        case 'type': return TYPES[$v] ?? $v;
        default: return (string)$v;
    }
}

function delete_issue(array $issue, array $user): void {
    $ids = [(int)$issue['id']];
    foreach (db_all("SELECT id FROM issues WHERE parent_id = ? AND type = 'Subtask'", [$issue['id']]) as $s) $ids[] = (int)$s['id'];
    $in = implode(',', $ids);
    foreach (db_all("SELECT stored_name FROM attachments WHERE issue_id IN ($in)") as $a) @unlink(data_dir() . '/attachments/' . basename($a['stored_name']));
    db_q("DELETE FROM attachments WHERE issue_id IN ($in)");
    db_q("DELETE FROM comments WHERE issue_id IN ($in)");
    db_q("DELETE FROM activity WHERE issue_id IN ($in)");
    db_q('UPDATE issues SET parent_id = NULL WHERE parent_id = ?', [$issue['id']]);
    db_q("DELETE FROM issues WHERE id IN ($in)");
}

function type_icon(string $type): string {
    $map = ['Epic' => 'E', 'Story' => 'S', 'Task' => 'T', 'Bug' => 'B', 'Subtask' => 'st'];
    return '<span class="ti ti-' . h(strtolower($type)) . '" title="' . h(TYPES[$type] ?? $type) . '">' . h($map[$type] ?? '?') . '</span>';
}
function prio_icon(string $p): string {
    $arrows = ['Highest' => '⇈', 'High' => '↑', 'Medium' => '=', 'Low' => '↓', 'Lowest' => '⇊'];
    return '<span class="pi pi-' . h(strtolower($p)) . '" title="Priority: ' . h($p) . '">' . ($arrows[$p] ?? '') . '</span>';
}
function status_pill(string $s): string {
    return '<span class="st st-' . h(strtolower(str_replace(' ', '', $s))) . '">' . h($s) . '</span>';
}
function issue_link(array $i, bool $withTitle = false): string {
    $k = issue_key($i);
    return '<a class="ikey' . ($i['status'] === 'Done' ? ' done' : '') . '" href="' . h(url('issue', ['key' => $k])) . '">' . h($k) . '</a>'
        . ($withTitle ? ' <a class="ititle" href="' . h(url('issue', ['key' => $k])) . '">' . h($i['title']) . '</a>' : '');
}
function sort_issues(array &$rows): void {
    usort($rows, fn($a, $b) => [PRIORITY_RANK[$a['priority']] ?? 9, $a['sort_order']] <=> [PRIORITY_RANK[$b['priority']] ?? 9, $b['sort_order']]);
}
function fmt_bytes(int $b): string { return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : ($b >= 1024 ? round($b / 1024) . ' KB' : $b . ' B'); }
