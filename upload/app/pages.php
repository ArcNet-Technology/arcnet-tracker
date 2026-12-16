<?php
defined('ARC') or exit;

// ======================================================= setup / auth
function page_setup(): void {
    if (db_val('SELECT COUNT(*) FROM users')) redirect(url('login'));
    $err = [];
    $f = ['name' => '', 'email' => '', 'pkey' => 'ARC', 'pname' => 'ArcNet Internal'];
    if (is_post()) {
        csrf_check();
        foreach ($f as $k => $_) $f[$k] = post($k);
        $f['pkey'] = strtoupper($f['pkey']);
        $pw = (string)($_POST['password'] ?? '');
        $err = validate_new_user($f['name'], $f['email'], $pw);
        if ($pw !== (string)($_POST['password2'] ?? '')) $err[] = 'The two passwords do not match.';
        if ($f['pkey'] !== '' || $f['pname'] !== '') $err = array_merge($err, validate_project($f['pkey'], $f['pname']));
        if (!$err) {
            $id = db_insert('users', ['email' => $f['email'], 'name' => $f['name'], 'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
                'role' => 'admin', 'active' => 1, 'created_at' => now(), 'last_login' => now()]);
            if ($f['pkey'] !== '') db_insert('projects', ['pkey' => $f['pkey'], 'name' => $f['pname'], 'description' => '', 'lead_id' => $id, 'next_number' => 1, 'archived' => 0, 'created_at' => now()]);
            session_regenerate_id(true);
            $_SESSION = ['uid' => $id, 'seen' => time()];
            flash('Welcome. Your admin account is ready. Add your team under Users.');
            redirect(url());
        }
    }
    render_bare('setup', compact('err', 'f'));
}

function page_login(): void {
    if (current_user()) redirect(url());
    $err = ''; $email = '';
    $next = get('next');
    if (is_post()) {
        csrf_check();
        $email = post('email'); $next = post('next');
        if (login_locked()) $err = 'Too many wrong attempts. Wait ' . LOGIN_LOCK_MINUTES . ' minutes and try again.';
        elseif (attempt_login($email, (string)($_POST['password'] ?? ''))) {
            redirect(preg_match('#^/[^/\\\\]#', $next) ? $next : url());
        } else $err = 'Email or password is not right.';
    }
    render_bare('login', compact('err', 'email', 'next'));
}

function page_logout(): void {
    if (is_post()) { csrf_check(); $_SESSION = []; session_regenerate_id(true); session_destroy(); }
    redirect(url('login'));
}

function page_profile(): void {
    $me = require_login(); $err = [];
    if (is_post()) {
        csrf_check();
        $name = post('name');
        if ($name === '' || mb_strlen($name) > 120) $err[] = 'Enter your name.';
        $new = (string)($_POST['new_password'] ?? '');
        if ($new !== '') {
            if (!password_verify((string)($_POST['current_password'] ?? ''), $me['password_hash'])) $err[] = 'Your current password is not right.';
            if (strlen($new) < 10) $err[] = 'New password must be at least 10 characters.';
            if ($new !== (string)($_POST['new_password2'] ?? '')) $err[] = 'The new passwords do not match.';
        }
        if (!$err) {
            $row = ['name' => $name];
            if ($new !== '') $row['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
            db_update('users', (int)$me['id'], $row);
            if ($new !== '') session_regenerate_id(true);
            flash('Profile saved.'); redirect(url('profile'));
        }
    }
    render('profile', ['title' => 'Your profile', 'me' => $me, 'err' => $err]);
}

// ======================================================= users (admin)
function page_users(): void {
    $me = require_role('admin'); $err = [];
    if (is_post()) {
        csrf_check();
        $act = post('action');
        if ($act === 'create') {
            $name = post('name'); $email = post('email'); $role = post('role'); $pw = (string)($_POST['password'] ?? '');
            $err = validate_new_user($name, $email, $pw);
            if (!isset(ROLES[$role])) $err[] = 'Choose a role.';
            if (!$err) {
                db_insert('users', ['email' => $email, 'name' => $name, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'role' => $role, 'active' => 1, 'created_at' => now()]);
                flash("Account created for $name. Give them the temporary password; they can change it under Profile.");
                redirect(url('users'));
            }
        } elseif ($act === 'update') {
            $u = db_one('SELECT * FROM users WHERE id = ?', [(int)post('id')]);
            if (!$u) not_found('User');
            $role = post('role'); $active = post('active') === '1' ? 1 : 0;
            $name = post('name'); $email = post('email');
            $err = validate_new_user($name, $email, null, (int)$u['id']);
            if (!isset(ROLES[$role])) $err[] = 'Choose a role.';
            $admins = (int)db_val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND id <> ?", [$u['id']]);
            if ($u['role'] === 'admin' && ($role !== 'admin' || !$active) && $admins === 0) $err[] = 'Keep at least one active admin.';
            if (!$err) {
                $row = ['name' => $name, 'email' => $email, 'role' => $role, 'active' => $active];
                $pw = (string)($_POST['password'] ?? '');
                if ($pw !== '') {
                    if (strlen($pw) < 10) { $err[] = 'Passwords must be at least 10 characters.'; }
                    else $row['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
                }
                if (!$err) {
                    db_update('users', (int)$u['id'], $row);
                    if (!$active) db_q("UPDATE issues SET assignee_id = NULL WHERE assignee_id = ? AND status <> 'Done'", [$u['id']]);
                    flash('Saved ' . $name . '.' . (!$active ? ' Their open issues are now unassigned.' : ''));
                    redirect(url('users'));
                }
            }
        }
    }
    $users = db_all('SELECT * FROM users ORDER BY active DESC, name');
    $open = [];
    foreach (db_all("SELECT assignee_id, COUNT(*) AS n FROM issues WHERE status <> 'Done' AND assignee_id IS NOT NULL GROUP BY assignee_id") as $r) $open[(int)$r['assignee_id']] = (int)$r['n'];
    render('users', ['title' => 'Users', 'users' => $users, 'err' => $err, 'open' => $open, 'edit' => (int)get('edit')]);
}

// ======================================================= projects
function validate_project(string $key, string $name, ?int $ignoreId = null): array {
    $e = [];
    if ($key !== null && !preg_match('/^[A-Z][A-Z0-9]{1,9}$/', $key)) $e[] = 'Project key: 2–10 capital letters or digits, starting with a letter (e.g. ARC).';
    elseif (db_val('SELECT id FROM projects WHERE pkey = ? AND id <> ?', [$key, $ignoreId ?? 0])) $e[] = "Key $key is already used.";
    if ($name === '' || mb_strlen($name) > 120) $e[] = 'Enter a project name.';
    return $e;
}

function page_projects(): void {
    require_login(); $err = []; $f = ['pkey' => '', 'name' => '', 'description' => '', 'lead_id' => ''];
    if (is_post()) {
        require_role('admin'); csrf_check();
        foreach ($f as $k => $_) $f[$k] = post($k);
        $f['pkey'] = strtoupper($f['pkey']);
        $err = validate_project($f['pkey'], $f['name']);
        if (!$err) {
            db_insert('projects', ['pkey' => $f['pkey'], 'name' => $f['name'], 'description' => $f['description'], 'lead_id' => (int)$f['lead_id'] ?: null,
                'next_number' => 1, 'archived' => 0, 'created_at' => now()]);
            flash("Project {$f['pkey']} created.");
            redirect(url('board', ['key' => $f['pkey']]));
        }
    }
    $counts = [];
    foreach (db_all('SELECT project_id, status, COUNT(*) AS n FROM issues GROUP BY project_id, status') as $r) $counts[(int)$r['project_id']][$r['status']] = (int)$r['n'];
    render('projects', ['title' => 'Projects', 'projects' => projects_list(true), 'counts' => $counts, 'err' => $err, 'f' => $f]);
}

function page_project_edit(): void {
    require_role('admin');
    $p = project_by_key(get('key')); if (!$p) not_found('Project');
    $err = [];
    if (is_post()) {
        csrf_check();
        $act = post('action');
        if ($act === 'delete') {
            if (post('confirm') !== $p['pkey']) $err[] = 'Type the project key exactly to delete it.';
            else {
                foreach (db_all('SELECT a.stored_name FROM attachments a JOIN issues i ON i.id = a.issue_id WHERE i.project_id = ?', [$p['id']]) as $a) @unlink(data_dir() . '/attachments/' . basename($a['stored_name']));
                foreach (['attachments', 'comments', 'activity'] as $t) db_q("DELETE FROM $t WHERE issue_id IN (SELECT id FROM issues WHERE project_id = ?)", [$p['id']]);
                db_q('DELETE FROM issues WHERE project_id = ?', [$p['id']]);
                db_q('DELETE FROM sprints WHERE project_id = ?', [$p['id']]);
                db_q('DELETE FROM projects WHERE id = ?', [$p['id']]);
                flash("Project {$p['pkey']} and all its issues were deleted.");
                redirect(url('projects'));
            }
        } else {
            $name = post('name');
            $err = validate_project($p['pkey'], $name, (int)$p['id']);
            if (!$err) {
                db_update('projects', (int)$p['id'], ['name' => $name, 'description' => post('description'), 'lead_id' => (int)post('lead_id') ?: null, 'archived' => post('archived') === '1' ? 1 : 0]);
                flash('Project saved.'); redirect(url('project_edit', ['key' => $p['pkey']]));
            }
        }
    }
    render('project_edit', ['title' => $p['name'] . ' settings', 'project' => $p, 'err' => $err, 'tab' => 'settings']);
}

// ======================================================= home
function page_home(): void {
    $me = require_login();
    $mine = db_all(ISSUE_SELECT . " WHERE i.assignee_id = ? AND i.status <> 'Done' AND p.archived = 0", [$me['id']]);
    sort_issues($mine);
    $recent = db_all(ISSUE_SELECT . ' WHERE p.archived = 0 ORDER BY i.updated_at DESC, i.id DESC LIMIT 12');
    $reported = db_all(ISSUE_SELECT . " WHERE i.reporter_id = ? AND i.status <> 'Done' AND p.archived = 0 ORDER BY i.created_at DESC LIMIT 8", [$me['id']]);
    $sprints = db_all("SELECT s.*, p.pkey, p.name AS project_name FROM sprints s JOIN projects p ON p.id = s.project_id WHERE s.state = 'active' AND p.archived = 0 ORDER BY s.end_date");
    $prog = [];
    foreach (db_all("SELECT sprint_id, status, COUNT(*) AS n FROM issues WHERE sprint_id IS NOT NULL AND type <> 'Subtask' GROUP BY sprint_id, status") as $r) $prog[(int)$r['sprint_id']][$r['status']] = (int)$r['n'];
    $overdue = db_all(ISSUE_SELECT . " WHERE i.status <> 'Done' AND i.due_date IS NOT NULL AND i.due_date < ? AND p.archived = 0 ORDER BY i.due_date LIMIT 10", [date('Y-m-d')]);
    render('home', ['title' => 'Home', 'me' => $me, 'mine' => $mine, 'recent' => $recent, 'reported' => $reported, 'sprints' => $sprints, 'prog' => $prog, 'overdue' => $overdue]);
}

// ======================================================= board
function page_board(): void {
    require_login();
    $p = project_by_key(get('key')); if (!$p) not_found('Project');
    $active = db_one("SELECT * FROM sprints WHERE project_id = ? AND state = 'active'", [$p['id']]);
    $view = get('view') === 'all' || !$active ? 'all' : 'sprint';
    if ($view === 'sprint') {
        $rows = db_all(ISSUE_SELECT . " WHERE i.project_id = ? AND i.sprint_id = ? AND i.type <> 'Epic'", [$p['id'], $active['id']]);
    } else {
        $cut = gmdate('Y-m-d H:i:s', time() - 14 * 86400);
        $rows = db_all(ISSUE_SELECT . " LEFT JOIN sprints s ON s.id = i.sprint_id
            WHERE i.project_id = ? AND i.type <> 'Epic' AND (s.id IS NULL OR s.state <> 'closed') AND (i.status <> 'Done' OR i.resolved_at >= ?)", [$p['id'], $cut]);
    }
    sort_issues($rows);
    $cols = array_fill_keys(array_keys(STATUSES), []);
    foreach ($rows as $r) $cols[$r['status']][] = $r;
    $parents = [];
    foreach (db_all('SELECT id, number, title, type FROM issues WHERE project_id = ? AND id IN (SELECT parent_id FROM issues WHERE project_id = ? AND parent_id IS NOT NULL)', [$p['id'], $p['id']]) as $e) $parents[(int)$e['id']] = $e;
    $people = [];
    foreach ($rows as $r) if ($r['assignee_id'] && ($u = user_by_id((int)$r['assignee_id']))) $people[$u['id']] = $u;
    render('board', ['title' => $p['name'] . ' board', 'project' => $p, 'tab' => 'board', 'cols' => $cols, 'active' => $active, 'view' => $view, 'parents' => $parents, 'people' => $people]);
}

function page_move(): void {
    $me = require_role('member');
    if (!is_post()) json_out(['ok' => false, 'error' => 'POST only'], 405);
    csrf_check();
    $i = issue_by_id((int)post('id'));
    if (!$i) json_out(['ok' => false, 'error' => 'Issue not found.'], 404);
    $status = post('status');
    if (!isset(STATUSES[$status])) json_out(['ok' => false, 'error' => 'Unknown status.'], 400);
    update_issue($i, ['status' => $status], $me);
    json_out(['ok' => true, 'key' => issue_key($i), 'status' => $status]);
}

// ======================================================= backlog + sprints
function page_backlog(): void {
    require_login();
    $p = project_by_key(get('key')); if (!$p) not_found('Project');
    $sprints = sprints_open((int)$p['id']);
    $bySprint = []; foreach ($sprints as $s) $bySprint[(int)$s['id']] = [];
    $backlog = [];
    $rows = db_all(ISSUE_SELECT . " WHERE i.project_id = ? AND i.type NOT IN ('Epic','Subtask') AND (i.sprint_id IS NULL OR i.sprint_id IN (SELECT id FROM sprints WHERE state <> 'closed'))", [$p['id']]);
    sort_issues($rows);
    foreach ($rows as $r) {
        if ($r['sprint_id'] && isset($bySprint[(int)$r['sprint_id']])) $bySprint[(int)$r['sprint_id']][] = $r;
        elseif (!$r['sprint_id'] && $r['status'] !== 'Done') $backlog[] = $r;
    }
    $epics = db_all("SELECT * FROM issues WHERE project_id = ? AND type = 'Epic' ORDER BY CASE WHEN status = 'Done' THEN 1 ELSE 0 END, number", [$p['id']]);
    $eprog = [];
    foreach (db_all("SELECT parent_id, status, COUNT(*) AS n FROM issues WHERE project_id = ? AND parent_id IS NOT NULL GROUP BY parent_id, status", [$p['id']]) as $r) $eprog[(int)$r['parent_id']][$r['status']] = (int)$r['n'];
    $epicNames = []; foreach ($epics as $e) $epicNames[(int)$e['id']] = $e['title'];
    $closed = db_all("SELECT * FROM sprints WHERE project_id = ? AND state = 'closed' ORDER BY completed_at DESC LIMIT 10", [$p['id']]);
    render('backlog', ['title' => $p['name'] . ' backlog', 'project' => $p, 'tab' => 'backlog', 'sprints' => $sprints, 'bySprint' => $bySprint,
        'backlog' => $backlog, 'epics' => $epics, 'eprog' => $eprog, 'epicNames' => $epicNames, 'closed' => $closed, 'editSprint' => (int)get('edit')]);
}

function page_sprint_action(): void {
    $me = require_role('member');
    if (!is_post()) redirect(url());
    csrf_check();
    $p = project_by_id((int)post('project_id')); if (!$p) not_found('Project');
    $back = url('backlog', ['key' => $p['pkey']]);
    $act = post('action');
    $s = null;
    if ($act !== 'create' && $act !== 'assign') {
        $s = sprint_by_id((int)post('sprint_id'));
        if (!$s || (int)$s['project_id'] !== (int)$p['id']) not_found('Sprint');
    }
    switch ($act) {
        case 'create':
            $n = (int)db_val('SELECT COUNT(*) FROM sprints WHERE project_id = ?', [$p['id']]) + 1;
            db_insert('sprints', ['project_id' => $p['id'], 'name' => $p['pkey'] . ' Sprint ' . $n, 'goal' => '', 'state' => 'planned', 'created_at' => now()]);
            flash("Sprint {$p['pkey']} Sprint $n created. Move issues into it, then press Start.");
            break;
        case 'edit':
            $name = post('name'); $start = post('start_date'); $end = post('end_date');
            if ($name === '' || mb_strlen($name) > 120 || !valid_date($start) || !valid_date($end) || ($start && $end && $end < $start)) { flash('Check the sprint name and dates (end after start).', 'err'); redirect(url('backlog', ['key' => $p['pkey'], 'edit' => $s['id']])); }
            db_update('sprints', (int)$s['id'], ['name' => $name, 'goal' => post('goal'), 'start_date' => $start ?: null, 'end_date' => $end ?: null]);
            flash('Sprint saved.');
            break;
        case 'start':
            if ($s['state'] !== 'planned') { flash('Only a planned sprint can be started.', 'err'); break; }
            if (db_val("SELECT id FROM sprints WHERE project_id = ? AND state = 'active'", [$p['id']])) { flash('Complete the active sprint first. One sprint runs at a time per project.', 'err'); break; }
            $start = $s['start_date'] ?: date('Y-m-d');
            $end = $s['end_date'] ?: date('Y-m-d', strtotime($start . ' +14 days'));
            db_update('sprints', (int)$s['id'], ['state' => 'active', 'start_date' => $start, 'end_date' => $end]);
            flash("{$s['name']} started. It ends " . nice_date($end) . '.');
            redirect(url('board', ['key' => $p['pkey']]));
        case 'complete':
            if ($s['state'] !== 'active') { flash('Only the active sprint can be completed.', 'err'); break; }
            $to = (int)post('move_to');
            if ($to) { $t = sprint_by_id($to); if (!$t || (int)$t['project_id'] !== (int)$p['id'] || $t['state'] !== 'planned') $to = 0; }
            $open = db_all("SELECT * FROM issues WHERE sprint_id = ? AND status <> 'Done'", [$s['id']]);
            foreach ($open as $i) update_issue($i, ['sprint_id' => $to ?: null], $me);
            $done = (int)db_val("SELECT COUNT(*) FROM issues WHERE sprint_id = ? AND status = 'Done' AND type <> 'Subtask'", [$s['id']]);
            db_update('sprints', (int)$s['id'], ['state' => 'closed', 'completed_at' => now()]);
            flash("{$s['name']} completed: $done done, " . count($open) . ' moved to ' . ($to ? sprint_by_id($to)['name'] : 'the backlog') . '.');
            break;
        case 'delete':
            if ($s['state'] !== 'planned') { flash('Only a planned sprint can be deleted.', 'err'); break; }
            foreach (db_all('SELECT * FROM issues WHERE sprint_id = ?', [$s['id']]) as $i) update_issue($i, ['sprint_id' => null], $me);
            db_q('DELETE FROM sprints WHERE id = ?', [$s['id']]);
            flash("{$s['name']} deleted. Its issues are back in the backlog.");
            break;
        case 'assign':
            $i = issue_by_id((int)post('issue_id'));
            if (!$i || (int)$i['project_id'] !== (int)$p['id']) not_found('Issue');
            [$clean, $err] = issue_input(['sprint_id' => post('sprint_id')], $i);
            if ($err) { flash(implode(' ', $err), 'err'); break; }
            update_issue($i, $clean, $me);
            break;
        default: not_found();
    }
    redirect($back);
}

// ======================================================= issue search / list
function page_issues(): void {
    require_login();
    $me = current_user();
    $f = ['q' => get('q'), 'project' => get('project'), 'type' => get('type'), 'status' => get('status'), 'priority' => get('priority'),
          'assignee' => get('assignee'), 'label' => get('label'), 'sort' => get('sort', 'updated'), 'open' => get('open')];
    // Jump straight to an issue key
    if ($f['q'] !== '' && preg_match('/^[A-Za-z][A-Za-z0-9]{1,9}-\d+$/', $f['q']) && ($i = issue_by_key($f['q']))) redirect(url('issue', ['key' => issue_key($i)]));
    $w = ['p.archived = 0']; $a = [];
    if ($f['q'] !== '') { $w[] = '(i.title LIKE ? OR i.description LIKE ?)'; $a[] = '%' . $f['q'] . '%'; $a[] = '%' . $f['q'] . '%'; }
    if ($f['project'] !== '') { $w[] = 'p.pkey = ?'; $a[] = strtoupper($f['project']); }
    if (isset(TYPES[$f['type']])) { $w[] = 'i.type = ?'; $a[] = $f['type']; }
    if (isset(STATUSES[$f['status']])) { $w[] = 'i.status = ?'; $a[] = $f['status']; }
    if ($f['open'] === '1') $w[] = "i.status <> 'Done'";
    if (isset(PRIORITIES[$f['priority']])) { $w[] = 'i.priority = ?'; $a[] = $f['priority']; }
    if ($f['assignee'] === 'me') { $w[] = 'i.assignee_id = ?'; $a[] = $me['id']; }
    elseif ($f['assignee'] === 'none') $w[] = 'i.assignee_id IS NULL';
    elseif (ctype_digit($f['assignee'])) { $w[] = 'i.assignee_id = ?'; $a[] = (int)$f['assignee']; }
    if ($f['label'] !== '') { $w[] = "(' ' || i.labels || ' ') LIKE ?"; $a[] = '% ' . $f['label'] . ' %'; }
    $sorts = ['updated' => 'i.updated_at DESC', 'created' => 'i.created_at DESC', 'key' => 'p.pkey, i.number DESC', 'due' => 'CASE WHEN i.due_date IS NULL THEN 1 ELSE 0 END, i.due_date',
              'priority' => "CASE i.priority WHEN 'Highest' THEN 1 WHEN 'High' THEN 2 WHEN 'Medium' THEN 3 WHEN 'Low' THEN 4 ELSE 5 END, i.updated_at DESC"];
    $order = $sorts[$f['sort']] ?? $sorts['updated'];
    $where = ' WHERE ' . implode(' AND ', $w);
    if (db_driver() === 'mysql') $where = str_replace("(' ' || i.labels || ' ')", "CONCAT(' ', i.labels, ' ')", $where);

    if (get('export') === 'csv') {
        $rows = db_all(ISSUE_SELECT . $where . " ORDER BY $order LIMIT 5000", $a);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="arcnet-issues-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Key', 'Type', 'Summary', 'Status', 'Priority', 'Assignee', 'Reporter', 'Sprint', 'Parent', 'Story points', 'Due', 'Labels', 'Created', 'Updated', 'Resolved']);
        foreach ($rows as $r) {
            $par = $r['parent_id'] ? issue_by_id((int)$r['parent_id']) : null;
            fputcsv($out, array_map('csv_cell', [issue_key($r), TYPES[$r['type']] ?? $r['type'], $r['title'], $r['status'], $r['priority'],
                user_by_id((int)$r['assignee_id'])['name'] ?? '', user_by_id((int)$r['reporter_id'])['name'] ?? '', sprint_by_id((int)$r['sprint_id'])['name'] ?? '',
                $par ? issue_key($par) : '', $r['story_points'], $r['due_date'], $r['labels'], when($r['created_at'], 'Y-m-d H:i'), when($r['updated_at'], 'Y-m-d H:i'), when($r['resolved_at'], 'Y-m-d H:i')]));
        }
        exit;
    }
    $total = (int)db_val('SELECT COUNT(*) FROM issues i JOIN projects p ON p.id = i.project_id' . $where, $a);
    $per = 50; $page = max(1, (int)get('page', '1')); $pages = max(1, (int)ceil($total / $per)); $page = min($page, $pages);
    $rows = db_all(ISSUE_SELECT . $where . " ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), $a);
    $proj = $f['project'] !== '' ? project_by_key($f['project']) : null;
    render('issues', ['title' => 'Issues', 'f' => $f, 'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages,
        'project' => $proj, 'tab' => $proj ? 'issues' : null]);
}

// ======================================================= create
function page_create(): void {
    $me = require_role('member');
    $projects = projects_list();
    if (!$projects) { flash('Create a project first.', 'err'); redirect(url('projects')); }
    $err = [];
    $f = ['project_id' => '', 'type' => get('type', 'Task'), 'title' => '', 'description' => '', 'priority' => 'Medium', 'assignee_id' => '',
          'parent_id' => get('parent'), 'sprint_id' => '', 'story_points' => '', 'due_date' => '', 'labels' => '', 'status' => 'To Do'];
    $pk = get('project');
    $f['project_id'] = $pk !== '' && ($pp = project_by_key($pk)) ? $pp['id'] : $projects[0]['id'];
    if ($f['parent_id'] && ($par = issue_by_id((int)$f['parent_id']))) {
        $f['project_id'] = $par['project_id'];
        if ($par['type'] !== 'Epic') { $f['type'] = 'Subtask'; $f['sprint_id'] = $par['sprint_id']; }
    }
    if (get('sprint') !== '') $f['sprint_id'] = get('sprint');
    if (is_post()) {
        csrf_check();
        foreach ($f as $k => $_) $f[$k] = post($k);
        [$clean, $err] = issue_input($_POST);
        if (!$err) {
            $i = create_issue($clean, $me);
            flash(issue_key($i) . ' created.');
            redirect(post('another') === '1' ? url('create', ['project' => $i['pkey'], 'type' => $i['type'] === 'Subtask' ? 'Task' : $i['type']]) : url('issue', ['key' => issue_key($i)]));
        }
    }
    $proj = project_by_id((int)$f['project_id']);
    render('create', ['title' => 'Create issue', 'f' => $f, 'err' => $err, 'project' => $proj, 'tab' => null]);
}

// ======================================================= issue view / edit
function page_issue(): void {
    $me = require_login();
    $i = issue_by_key(get('key')); if (!$i) not_found('Issue');
    $err = [];
    if (is_post()) {
        require_role('member'); csrf_check();
        $act = post('action');
        if ($act === 'delete') {
            if (!can('admin') && (int)$i['reporter_id'] !== (int)$me['id']) forbidden();
            delete_issue($i, $me);
            flash(issue_key($i) . ' deleted.');
            redirect(url('backlog', ['key' => $i['pkey']]));
        }
        if ($act === 'move_project') {
            $to = project_by_id((int)post('project_id'));
            if (!$to || $to['archived'] || (int)$to['id'] === (int)$i['project_id'] || $i['type'] === 'Subtask') { flash('Choose another open project (sub-tasks move with their parent).', 'err'); redirect(url('issue', ['key' => issue_key($i)])); }
            $oldKey = issue_key($i);
            $ids = array_merge([(int)$i['id']], array_map('intval', array_column(db_all("SELECT id FROM issues WHERE parent_id = ? AND type = 'Subtask'", [$i['id']]), 'id')));
            foreach ($ids as $id) {
                $num = (int)db_val('SELECT next_number FROM projects WHERE id = ?', [$to['id']]);
                db_q('UPDATE projects SET next_number = ? WHERE id = ?', [$num + 1, $to['id']]);
                db_q('UPDATE issues SET project_id = ?, number = ?, sprint_id = NULL, updated_at = ?' . ($id === (int)$i['id'] ? ', parent_id = NULL' : '') . ' WHERE id = ?', [$to['id'], $num, now(), $id]);
                log_activity($id, (int)$me['id'], 'project_id', $i['pkey'], $to['pkey']);
            }
            db_q('UPDATE issues SET parent_id = NULL WHERE parent_id = ? AND project_id <> ?', [$i['id'], $to['id']]);
            $n = issue_by_id((int)$i['id']);
            flash("$oldKey moved to {$to['pkey']} and is now " . issue_key($n) . '.');
            redirect(url('issue', ['key' => issue_key($n)]));
        }
        // update (full edit form or a single quick field)
        $allowed = ['title', 'description', 'type', 'status', 'priority', 'assignee_id', 'sprint_id', 'parent_id', 'story_points', 'due_date', 'labels'];
        $src = array_intersect_key($_POST, array_flip($allowed));
        if (post('assign_me') === '1') $src['assignee_id'] = (string)$me['id'];
        [$clean, $err] = issue_input($src, $i);
        if (!$err) {
            $n = update_issue($i, $clean, $me);
            if ($n) flash('Saved.');
            redirect(url('issue', ['key' => issue_key($i)]));
        }
    }
    $comments = db_all('SELECT * FROM comments WHERE issue_id = ? ORDER BY created_at, id', [$i['id']]);
    $files = db_all('SELECT * FROM attachments WHERE issue_id = ? ORDER BY created_at', [$i['id']]);
    $history = db_all('SELECT * FROM activity WHERE issue_id = ? ORDER BY created_at DESC, id DESC LIMIT 200', [$i['id']]);
    $children = db_all(ISSUE_SELECT . ' WHERE i.parent_id = ? ORDER BY i.number', [$i['id']]);
    $parent = $i['parent_id'] ? issue_by_id((int)$i['parent_id']) : null;
    render('issue', ['title' => issue_key($i) . ' ' . $i['title'], 'i' => $i, 'project' => project_by_id((int)$i['project_id']), 'tab' => null,
        'comments' => $comments, 'files' => $files, 'history' => $history, 'children' => $children, 'parent' => $parent, 'err' => $err, 'editing' => get('edit') === '1' || $err]);
}

function page_comment(): void {
    $me = require_role('viewer');
    if (!is_post()) redirect(url());
    csrf_check();
    $i = issue_by_id((int)post('issue_id')); if (!$i) not_found('Issue');
    $back = url('issue', ['key' => issue_key($i)]);
    if (post('action') === 'delete') {
        $c = db_one('SELECT * FROM comments WHERE id = ? AND issue_id = ?', [(int)post('comment_id'), $i['id']]);
        if (!$c) not_found('Comment');
        if ((int)$c['user_id'] !== (int)$me['id'] && !can('admin')) forbidden();
        db_q('DELETE FROM comments WHERE id = ?', [$c['id']]);
        flash('Comment deleted.');
        redirect($back . '#comments');
    }
    if (post('action') === 'edit') {
        $c = db_one('SELECT * FROM comments WHERE id = ? AND issue_id = ?', [(int)post('comment_id'), $i['id']]);
        if (!$c) not_found('Comment');
        if ((int)$c['user_id'] !== (int)$me['id']) forbidden();
        $body = str_replace("\r\n", "\n", post('body'));
        if ($body !== '' && mb_strlen($body) <= 20000) db_update('comments', (int)$c['id'], ['body' => $body, 'updated_at' => now()]);
        redirect($back . '#c' . $c['id']);
    }
    $body = str_replace("\r\n", "\n", post('body'));
    if ($body === '' || mb_strlen($body) > 20000) { flash('Write a comment first (up to 20,000 characters).', 'err'); redirect($back . '#comments'); }
    $id = db_insert('comments', ['issue_id' => $i['id'], 'user_id' => $me['id'], 'body' => $body, 'created_at' => now()]);
    touch_issue((int)$i['id']);
    redirect($back . '#c' . $id);
}

// ======================================================= attachments
function page_attach(): void {
    $me = require_role('member');
    if (!is_post()) redirect(url());
    csrf_check();
    $i = issue_by_id((int)post('issue_id')); if (!$i) not_found('Issue');
    $back = url('issue', ['key' => issue_key($i)]) . '#files';
    if (post('action') === 'delete') {
        $a = db_one('SELECT * FROM attachments WHERE id = ? AND issue_id = ?', [(int)post('attachment_id'), $i['id']]);
        if (!$a) not_found('File');
        if ((int)$a['user_id'] !== (int)$me['id'] && !can('admin')) forbidden();
        @unlink(data_dir() . '/attachments/' . basename($a['stored_name']));
        db_q('DELETE FROM attachments WHERE id = ?', [$a['id']]);
        log_activity((int)$i['id'], (int)$me['id'], 'attachment', $a['filename'], null);
        flash('File removed.'); redirect($back);
    }
    $max = (int)cfg('max_upload_mb') * 1048576;
    $files = $_FILES['files'] ?? null;
    if (!$files || !is_array($files['name'])) { flash('Choose a file to attach.', 'err'); redirect($back); }
    $n = 0;
    foreach ($files['name'] as $idx => $name) {
        $errc = $files['error'][$idx];
        if ($errc === UPLOAD_ERR_NO_FILE) continue;
        if ($errc === UPLOAD_ERR_INI_SIZE || $errc === UPLOAD_ERR_FORM_SIZE || $files['size'][$idx] > $max) { flash($name . ' is larger than ' . cfg('max_upload_mb') . ' MB.', 'err'); continue; }
        if ($errc !== UPLOAD_ERR_OK || !is_uploaded_file($files['tmp_name'][$idx])) { flash('Upload of ' . $name . ' failed.', 'err'); continue; }
        $clean = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/', '_', basename((string)$name));
        $clean = mb_substr($clean !== '' ? $clean : 'file', -200);
        $stored = bin2hex(random_bytes(20));
        if (!move_uploaded_file($files['tmp_name'][$idx], data_dir() . '/attachments/' . $stored)) { flash('Could not save ' . $clean . '. Check the data folder can be written.', 'err'); continue; }
        @chmod(data_dir() . '/attachments/' . $stored, 0640);
        $mime = function_exists('mime_content_type') ? (mime_content_type(data_dir() . '/attachments/' . $stored) ?: 'application/octet-stream') : 'application/octet-stream';
        db_insert('attachments', ['issue_id' => $i['id'], 'user_id' => $me['id'], 'filename' => $clean, 'stored_name' => $stored, 'size' => (int)$files['size'][$idx], 'mime' => substr($mime, 0, 120), 'created_at' => now()]);
        log_activity((int)$i['id'], (int)$me['id'], 'attachment', null, $clean);
        $n++;
    }
    if ($n) { touch_issue((int)$i['id']); flash($n === 1 ? 'File attached.' : "$n files attached."); }
    redirect($back);
}

function page_file(): void {
    require_login();
    $a = db_one('SELECT * FROM attachments WHERE id = ?', [(int)get('id')]);
    if (!$a) not_found('File');
    $path = data_dir() . '/attachments/' . basename($a['stored_name']);
    if (!is_file($path)) not_found('File');
    $inline = in_array($a['mime'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf'], true) && get('dl') !== '1';
    header_remove('Content-Security-Policy');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
    header('Content-Type: ' . ($inline ? $a['mime'] : 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    $fn = str_replace(['"', "\r", "\n"], '', $a['filename']);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\x20-\x7E]/', '_', $fn) . '"; filename*=UTF-8\'\'' . rawurlencode($fn));
    header('Cache-Control: private, max-age=3600');
    readfile($path);
    exit;
}
