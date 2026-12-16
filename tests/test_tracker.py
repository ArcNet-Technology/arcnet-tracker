"""Automated checks for ArcNet Tracker against PHP's built-in server.

    python tests/test_tracker.py           (needs php and the 'requests' package)
"""
import os, re, sys, time, shutil, subprocess, tempfile, socket
import requests

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'upload')
PASS = FAIL = 0


def check(cond, name):
    global PASS, FAIL
    if cond:
        PASS += 1
    else:
        FAIL += 1
        print('FAIL:', name)


def free_port():
    s = socket.socket(); s.bind(('127.0.0.1', 0)); p = s.getsockname()[1]; s.close(); return p


def csrf(html):
    m = re.search(r'name="csrf" value="([0-9a-f]{64})"', html) or re.search(r'<meta name="csrf" content="([0-9a-f]{64})"', html)
    return m.group(1) if m else ''


class Client:
    def __init__(self, base):
        self.base = base; self.s = requests.Session()

    def get(self, q='', **kw):
        return self.s.get(self.base + '/index.php' + q, allow_redirects=kw.pop('follow', True), **kw)

    def post(self, q, data, page=None, files=None, follow=True, headers=None):
        page = page or q
        tok = csrf(self.get(page).text)
        data = dict(data); data.setdefault('csrf', tok)
        return self.s.post(self.base + '/index.php' + q, data=data, files=files, allow_redirects=follow, headers=headers or {})


def main():
    data_dir = tempfile.mkdtemp(prefix='trk-')
    port = free_port()
    env = dict(os.environ, ARC_TRACKER_DATA=data_dir)
    srv = subprocess.Popen(['php', '-d', 'upload_max_filesize=10M', '-d', 'post_max_size=12M', '-S', f'127.0.0.1:{port}', '-t', ROOT],
                           env=env, stdout=subprocess.DEVNULL, stderr=subprocess.PIPE)
    base = f'http://127.0.0.1:{port}'
    time.sleep(0.8)
    try:
        run(base, data_dir)
    finally:
        srv.terminate()
        err = srv.stderr.read().decode(errors='replace')
        bad = [l for l in err.splitlines() if re.search(r'PHP (Warning|Notice|Fatal|Deprecated|Parse)', l)]
        check(not bad, 'no PHP warnings: ' + '\n'.join(bad[:10]))
        if bad: print('\n'.join(bad[:20]))
        shutil.rmtree(data_dir, ignore_errors=True)
    print(f'\n{PASS} passed, {FAIL} failed')
    sys.exit(1 if FAIL else 0)


def run(base, data_dir):
    a = Client(base)
    # --- first run goes to setup
    r = a.get(follow=False)
    check(r.status_code == 303 and 'p=setup' in r.headers['Location'], 'first visit redirects to setup')
    r = a.get('?p=login', follow=False)
    check('p=setup' in r.headers.get('Location', ''), 'login redirects to setup while no users')
    # CSP / headers
    r = a.get('?p=setup')
    check("script-src 'self'" in r.headers.get('Content-Security-Policy', ''), 'CSP header')
    check(r.headers.get('X-Frame-Options') == 'DENY', 'frame denial')
    check('style="' not in r.text and '<script>' not in r.text, 'no inline style/script (CSP-safe)')
    # domain restriction
    r = a.post('?p=setup', {'name': 'Nimish', 'email': 'nimish@gmail.com', 'password': 'correct-horse-1', 'password2': 'correct-horse-1', 'pkey': 'ARC', 'pname': 'ArcNet Internal'})
    check('addresses can have accounts' in r.text, 'non-ArcNet email refused')
    r = a.post('?p=setup', {'name': 'Nimish', 'email': 'nimish@arcnet-technology.com', 'password': 'short', 'password2': 'short', 'pkey': 'ARC', 'pname': 'x'})
    check('at least 10' in r.text, 'short password refused')
    r = a.post('?p=setup', {'name': 'Nimish', 'email': 'nimish@arcnet-technology.com', 'password': 'correct-horse-1', 'password2': 'correct-horse-1', 'pkey': 'ARC', 'pname': 'ArcNet Internal'})
    check('Welcome' in r.text and 'ArcNet Internal' in r.text, 'setup creates admin + project')
    # setup is now closed
    anon = Client(base)
    r = anon.get('?p=setup', follow=False)
    check('p=login' in r.headers.get('Location', ''), 'setup closed after first admin')
    r = anon.get('?p=board&key=ARC', follow=False)
    check('p=login' in r.headers.get('Location', ''), 'pages need sign-in')
    # missing CSRF
    r = a.s.post(base + '/index.php?p=projects', data={'pkey': 'CSR', 'name': 'x'})
    check(r.status_code == 400, 'POST without CSRF refused')

    # --- users
    r = a.post('?p=users', {'action': 'create', 'name': 'Declan Murphy', 'email': 'declan@arcnet-technology.com', 'role': 'member', 'password': 'member-pass-1'})
    check('Account created' in r.text, 'admin creates member')
    r = a.post('?p=users', {'action': 'create', 'name': 'Vera Viewer', 'email': 'vera@arcnet-technology.com', 'role': 'viewer', 'password': 'viewer-pass-1'})
    check('Account created' in r.text, 'admin creates viewer')
    r = a.post('?p=users', {'action': 'create', 'name': 'Dup', 'email': 'DECLAN@arcnet-technology.com', 'role': 'member', 'password': 'member-pass-1'})
    check('already has that email' in r.text, 'duplicate email refused (case-insensitive)')

    # --- projects
    r = a.post('?p=projects', {'pkey': 'cli', 'name': 'Client Portal', 'description': 'Portal for clients', 'lead_id': '2'})
    check('Project CLI created' in r.text, 'project created with upper-cased key')
    r = a.post('?p=projects', {'pkey': 'CLI', 'name': 'Again'})
    check('already used' in r.text, 'duplicate project key refused')
    r = a.post('?p=projects', {'pkey': '1AB', 'name': 'Bad'})
    check('Project key' in r.text, 'bad key refused')

    # --- issues
    def create(client, **f):
        d = {'project_id': '1', 'type': 'Task', 'title': 'x', 'description': '', 'priority': 'Medium', 'status': 'To Do', 'assignee_id': '',
             'sprint_id': '', 'parent_id': '', 'story_points': '', 'due_date': '', 'labels': ''}
        d.update({k: str(v) for k, v in f.items()})
        return client.post('?p=create', d)

    r = create(a, type='Epic', title='Website relaunch')
    check('ARC-1 created' in r.text, 'epic ARC-1 created')
    r = create(a, type='Story', title='Homepage hero <script>alert(1)</script>', parent_id=1, story_points=5, labels='frontend, web',
               description='See **ARC-1** and https://example.com/a?b=1&c=ARC-1.\n- one\n- two\n```\n<b>raw</b>\n```', assignee_id=2, priority='High')
    check('ARC-2 created' in r.text, 'story created in epic')
    check('<script>alert(1)</script>' not in r.text and '&lt;script&gt;alert(1)&lt;/script&gt;' in r.text, 'title escaped')
    check('<strong><a class="ikey"' in r.text, 'issue key auto-linked in description')
    check('href="https://example.com/a?b=1&amp;c=ARC-1"' in r.text, 'URL linked and not broken by key linking')
    check('<li>one</li>' in r.text and '&lt;b&gt;raw&lt;/b&gt;' in r.text, 'list + code block rendered safely')
    check('frontend' in r.text and 'web' in r.text, 'labels saved')
    r = create(a, type='Subtask', title='Orphan')
    check('needs a parent' in r.text, 'sub-task without parent refused')
    r = create(a, type='Subtask', title='Write copy', parent_id=2)
    check('ARC-3 created' in r.text, 'sub-task created')
    r = create(a, type='Story', title='Under a story', parent_id=2)
    check('Only sub-tasks' in r.text, 'story under story refused')
    r = create(a, type='Bug', title='Login broken', priority='Highest', due_date='2020-01-01')
    check('ARC-4 created' in r.text, 'bug created')
    r = create(a, type='Task', title='Bad date', due_date='2020-13-45')
    check('Due date must be a date' in r.text, 'invalid date refused')
    r = create(a, title='', type='Task')
    check('Enter a summary' in r.text, 'empty summary refused')
    r = create(a, project_id=2, title='Portal login', type='Task')
    check('CLI-1 created' in r.text, 'per-project numbering')

    # --- issue page + edits
    r = a.get('?p=issue&key=arc-2')
    check(r.status_code == 200 and 'Homepage hero' in r.text, 'issue found by lower-case key')
    r = a.post('?p=issue&key=ARC-2', {'status': 'In Progress'})
    check('Saved' in r.text, 'quick status change')
    r = a.post('?p=issue&key=ARC-2', {'assign_me': '1'})
    r = a.get('?p=issue&key=ARC-2')
    check('changed <strong>Status</strong>' in r.text and 'In Progress' in r.text, 'history records status change')
    check('changed <strong>Assignee</strong>' in r.text, 'history records assign-to-me')
    r = a.post('?p=issue&key=ARC-1', {'parent_id': '2'}, page='?p=issue&key=ARC-1')
    check('cannot have a parent' in r.text, 'epic cannot get a parent')
    r = a.get('?p=issue&key=ARC-99')
    check(r.status_code == 404, 'missing issue 404')

    # --- comments
    r = a.post('?p=comment', {'issue_id': '2', 'body': 'Looks good <img src=x onerror=alert(1)>'}, page='?p=issue&key=ARC-2')
    check('Looks good &lt;img' in r.text, 'comment saved and escaped')

    # --- attachments
    files = {'files[]': ('notes <x>.txt', b'hello world', 'text/plain')}
    r = a.post('?p=attach', {'issue_id': '2'}, page='?p=issue&key=ARC-2', files=files)
    check('File attached' in r.text, 'attachment uploaded')
    m = re.search(r'p=file&amp;id=(\d+)"', r.text)
    check(bool(m), 'attachment link shown')
    if m:
        f = a.s.get(base + '/index.php?p=file&id=' + m.group(1))
        check(f.content == b'hello world' and 'attachment' in f.headers.get('Content-Disposition', ''), 'download returns file as attachment')
        check('sandbox' in f.headers.get('Content-Security-Policy', ''), 'download sandboxed')
        f2 = anon.s.get(base + '/index.php?p=file&id=' + m.group(1), allow_redirects=False)
        check(f2.status_code == 303, 'download needs sign-in')
    stored = os.listdir(os.path.join(data_dir, 'attachments'))
    check(len(stored) == 1 and re.fullmatch(r'[0-9a-f]{40}', stored[0]), 'stored with random name, no extension')
    files = {'files[]': ('big.bin', b'0' * (11 * 1024 * 1024), 'application/octet-stream')}
    r = a.post('?p=attach', {'issue_id': '2'}, page='?p=issue&key=ARC-2', files=files)
    check('larger than' in r.text, 'oversize upload refused')

    # --- sprints
    r = a.post('?p=sprint', {'action': 'create', 'project_id': '1'}, page='?p=backlog&key=ARC')
    check('ARC Sprint 1 created' in r.text, 'sprint created')
    r = a.post('?p=sprint', {'action': 'assign', 'project_id': '1', 'issue_id': '2', 'sprint_id': '1'}, page='?p=backlog&key=ARC')
    r = a.post('?p=sprint', {'action': 'assign', 'project_id': '1', 'issue_id': '4', 'sprint_id': '1'}, page='?p=backlog&key=ARC')
    r = a.get('?p=issue&key=ARC-3')
    check('ARC Sprint 1' in r.text, 'sub-task follows parent into sprint')
    r = a.post('?p=sprint', {'action': 'edit', 'project_id': '1', 'sprint_id': '1', 'name': 'Sprint One', 'goal': 'Ship hero', 'start_date': '2026-12-20', 'end_date': '2026-12-10'}, page='?p=backlog&key=ARC')
    check('end after start' in r.text, 'sprint end before start refused')
    r = a.post('?p=sprint', {'action': 'edit', 'project_id': '1', 'sprint_id': '1', 'name': 'Sprint One', 'goal': 'Ship hero', 'start_date': '', 'end_date': ''}, page='?p=backlog&key=ARC')
    check('Sprint saved' in r.text and 'Ship hero' in r.text, 'sprint edited')
    r = a.post('?p=sprint', {'action': 'start', 'project_id': '1', 'sprint_id': '1'}, page='?p=backlog&key=ARC')
    check('Sprint One started' in r.text and 'Homepage hero' in r.text and 'Login broken' in r.text, 'sprint started, board shows it')
    a.post('?p=sprint', {'action': 'create', 'project_id': '1'}, page='?p=backlog&key=ARC')
    r = a.post('?p=sprint', {'action': 'start', 'project_id': '1', 'sprint_id': '2'}, page='?p=backlog&key=ARC')
    check('Complete the active sprint first' in r.text, 'only one active sprint')
    # wrong project sprint
    r = a.post('?p=sprint', {'action': 'start', 'project_id': '2', 'sprint_id': '1'}, page='?p=backlog&key=CLI')
    check(r.status_code == 404, 'sprint/project mismatch refused')

    # --- board drag (AJAX)
    board = a.get('?p=board&key=ARC').text
    tok = csrf(board)
    r = a.s.post(base + '/index.php?p=move', data={'csrf': tok, 'id': '4', 'status': 'Done'}, headers={'X-Requested-With': 'fetch'})
    check(r.json().get('ok') is True, 'board move works')
    r = a.s.post(base + '/index.php?p=move', data={'csrf': tok, 'id': '4', 'status': 'Bogus'}, headers={'X-Requested-With': 'fetch'})
    check(r.status_code == 400, 'bad status refused')
    r = a.s.post(base + '/index.php?p=move', data={'csrf': 'nope', 'id': '4', 'status': 'To Do'}, headers={'X-Requested-With': 'fetch'})
    check(r.status_code == 400, 'move needs CSRF')

    # complete sprint -> unfinished go to sprint 2
    r = a.post('?p=sprint', {'action': 'complete', 'project_id': '1', 'sprint_id': '1', 'move_to': '2'}, page='?p=backlog&key=ARC')
    check('Sprint One completed: 1 done, 2 moved to ARC Sprint 2' in r.text, 'sprint completed, unfinished moved')

    # --- search
    r = a.get('?p=issues&q=hero')
    check('Homepage hero' in r.text and 'Login broken' not in r.text, 'text search')
    r = a.get('?p=issues&q=CLI-1', follow=False)
    check(r.status_code == 303 and 'key=CLI-1' in r.headers['Location'], 'key search jumps to issue')
    r = a.get('?p=issues&label=web')
    check('Homepage hero' in r.text and 'Portal login' not in r.text, 'label filter')
    r = a.get('?p=issues&assignee=me&open=1')
    check('Homepage hero' in r.text, 'my open issues')
    r = a.get('?p=issues&export=csv')
    check(r.headers['Content-Type'].startswith('text/csv') and 'ARC-2' in r.text, 'CSV export')
    create(a, title='=HYPERLINK("http://evil")', type='Task')
    r = a.get('?p=issues&export=csv')
    check("'=HYPERLINK" in r.text, 'CSV formula neutralised')

    # --- roles
    v = Client(base)
    r = v.post('?p=login', {'email': 'vera@arcnet-technology.com', 'password': 'viewer-pass-1'})
    check('Hello, Vera' in r.text, 'viewer signs in')
    check('+ Create' not in r.text, 'viewer sees no Create')
    r = v.get('?p=create')
    check(r.status_code == 403, 'viewer cannot create')
    r = v.post('?p=issue&key=ARC-2', {'status': 'Done'}, page='?p=issue&key=ARC-2')
    check(r.status_code == 403, 'viewer cannot edit')
    r = v.post('?p=comment', {'issue_id': '2', 'body': 'Viewer comment'}, page='?p=issue&key=ARC-2')
    check('Viewer comment' in r.text, 'viewer can comment')
    r = v.get('?p=users')
    check(r.status_code == 403, 'viewer cannot open Users')
    tok = csrf(v.get('?p=board&key=ARC').text)
    r = v.s.post(base + '/index.php?p=move', data={'csrf': tok, 'id': '2', 'status': 'Done'}, headers={'X-Requested-With': 'fetch'})
    check(r.status_code == 403, 'viewer cannot move cards')
    # viewer cannot delete someone else's comment
    cid = re.findall(r'name="comment_id" value="(\d+)"', a.get('?p=issue&key=ARC-2').text)
    r = v.post('?p=comment', {'action': 'delete', 'issue_id': '2', 'comment_id': min(cid, key=int) if cid else '1'}, page='?p=issue&key=ARC-2')
    check(r.status_code == 403, "can't delete another's comment")

    m = Client(base)
    r = m.post('?p=login', {'email': 'declan@arcnet-technology.com', 'password': 'member-pass-1'})
    check('Hello, Declan' in r.text, 'member signs in')
    r = m.get('?p=project_edit&key=ARC')
    check(r.status_code == 403, 'member cannot edit project settings')
    r = m.post('?p=issue&key=ARC-2', {'action': 'delete'}, page='?p=issue&key=ARC-2')
    check(r.status_code == 403, 'member cannot delete issue they did not report')

    # --- open redirect
    y = Client(base)
    r = y.post('?p=login', {'email': 'nimish@arcnet-technology.com', 'password': 'correct-horse-1', 'next': '//evil.example/x'}, page='?p=login', follow=False)
    check(r.headers.get('Location') == 'index.php', 'next=//evil ignored')

    # --- login lockout
    x = Client(base)
    for _ in range(5):
        x.post('?p=login', {'email': 'declan@arcnet-technology.com', 'password': 'wrong-password'})
    r = x.post('?p=login', {'email': 'declan@arcnet-technology.com', 'password': 'member-pass-1'})
    check('Too many wrong attempts' in r.text, 'lockout after 5 wrong passwords')

    # --- admin: keep one admin, deactivate user
    r = a.post('?p=users', {'action': 'update', 'id': '1', 'name': 'Nimish', 'email': 'nimish@arcnet-technology.com', 'role': 'member', 'active': '1', 'password': ''})
    check('at least one active admin' in r.text, 'last admin cannot be demoted')
    r = a.post('?p=users', {'action': 'update', 'id': '2', 'name': 'Declan Murphy', 'email': 'declan@arcnet-technology.com', 'role': 'member', 'active': '0', 'password': ''})
    check('now unassigned' in r.text, 'deactivate user unassigns their open issues')
    r = m.get('?p=home', follow=False)
    check(r.status_code == 303, 'deactivated user signed out')

    # --- move issue between projects, delete issue
    r = a.post('?p=issue&key=ARC-4', {'action': 'move_project', 'project_id': '2'})
    check('ARC-4 moved to CLI and is now CLI-2' in r.text, 'move issue to another project')
    r = a.post('?p=issue&key=ARC-2', {'action': 'delete'})
    check('ARC-2 deleted' in r.text, 'admin deletes issue')
    r = a.get('?p=issue&key=ARC-3')
    check(r.status_code == 404, 'sub-tasks deleted with parent')
    check(len(os.listdir(os.path.join(data_dir, 'attachments'))) == 0, 'attachment files removed with issue')

    # --- other pages render
    for q in ['?p=home', '?p=projects', '?p=backlog&key=ARC', '?p=board&key=ARC&view=all', '?p=board&key=CLI', '?p=issues', '?p=users', '?p=profile', '?p=create', '?p=project_edit&key=CLI', '?p=nope']:
        r = a.get(q)
        check(r.status_code in (200, 404) and 'Fatal' not in r.text and 'Warning' not in r.text, 'renders ' + q)

    # --- profile password change
    r = a.post('?p=profile', {'name': 'Nimish S', 'current_password': 'wrong', 'new_password': 'another-pass-1', 'new_password2': 'another-pass-1'})
    check('current password is not right' in r.text, 'password change needs current password')
    r = a.post('?p=profile', {'name': 'Nimish S', 'current_password': 'correct-horse-1', 'new_password': 'another-pass-1', 'new_password2': 'another-pass-1'})
    check('Profile saved' in r.text, 'password changed')

    # --- delete project
    r = a.post('?p=project_edit&key=CLI', {'action': 'delete', 'confirm': 'cli'})
    check('Type the project key' in r.text, 'project delete needs exact key')
    r = a.post('?p=project_edit&key=CLI', {'action': 'delete', 'confirm': 'CLI'})
    check('were deleted' in r.text, 'project deleted')

    # --- logout
    r = a.post('?p=logout', {}, page='?p=home')
    r = a.get('?p=home', follow=False)
    check(r.status_code == 303, 'signed out')

    # --- direct file access is blocked by .htaccess on Apache (not testable on php -S); check files exist
    for f in ['.htaccess', 'app/.htaccess', 'data/.htaccess']:
        check(os.path.exists(os.path.join(ROOT, f)), f + ' present')
    check('Require all denied' in open(os.path.join(data_dir, '.htaccess')).read(), 'custom data folder gets deny file')


if __name__ == '__main__':
    main()
