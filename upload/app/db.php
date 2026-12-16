<?php
defined('ARC') or exit;

const SCHEMA_VERSION = '1';

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = cfg('db');
    try {
        if (($c['driver'] ?? 'sqlite') === 'mysql') {
            $pdo = new PDO('mysql:host=' . $c['mysql_host'] . ';dbname=' . $c['mysql_name'] . ';charset=utf8mb4', $c['mysql_user'], $c['mysql_pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } else {
            $file = data_dir() . '/tracker.sqlite';
            $pdo = new PDO('sqlite:' . $file, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $pdo->exec('PRAGMA foreign_keys = OFF');
            @chmod($file, 0640);
        }
    } catch (PDOException $e) {
        http_response_code(500);
        error_log('ArcNet Tracker DB: ' . $e->getMessage());
        exit('The tracker cannot open its database. Open check.php on this site for details.');
    }
    db_migrate($pdo);
    return $pdo;
}

function db_driver(): string { return (cfg('db')['driver'] ?? 'sqlite') === 'mysql' ? 'mysql' : 'sqlite'; }

function db_q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function db_all(string $sql, array $p = []): array { return db_q($sql, $p)->fetchAll(); }
function db_one(string $sql, array $p = []): ?array { $r = db_q($sql, $p)->fetch(); return $r ?: null; }
function db_val(string $sql, array $p = []) { $r = db_q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }
function db_insert(string $table, array $row): int {
    $cols = array_keys($row);
    db_q("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($row));
    return (int)db()->lastInsertId();
}
function db_update(string $table, int $id, array $row): void {
    if (!$row) return;
    $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($row)));
    db_q("UPDATE $table SET $set WHERE id = ?", array_merge(array_values($row), [$id]));
}

function db_migrate(PDO $pdo): void {
    try {
        $v = $pdo->query("SELECT v FROM meta WHERE k = 'schema'")->fetchColumn();
        if ($v === SCHEMA_VERSION) return;
    } catch (PDOException $e) { /* first run */ }

    $my = db_driver() === 'mysql';
    $pk = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $tail = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $text = $my ? 'MEDIUMTEXT' : 'TEXT';
    $ts = 'VARCHAR(19)';
    $t = [
        "meta (k VARCHAR(50) PRIMARY KEY, v $text)",
        "users (id $pk, email VARCHAR(190) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(10) NOT NULL DEFAULT 'member', active INT NOT NULL DEFAULT 1, created_at $ts, last_login $ts)",
        "projects (id $pk, pkey VARCHAR(10) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, description $text, lead_id INT,
            next_number INT NOT NULL DEFAULT 1, archived INT NOT NULL DEFAULT 0, created_at $ts)",
        "sprints (id $pk, project_id INT NOT NULL, name VARCHAR(120) NOT NULL, goal $text, state VARCHAR(10) NOT NULL DEFAULT 'planned',
            start_date VARCHAR(10), end_date VARCHAR(10), created_at $ts, completed_at $ts)",
        "issues (id $pk, project_id INT NOT NULL, number INT NOT NULL, type VARCHAR(10) NOT NULL, title VARCHAR(255) NOT NULL,
            description $text, status VARCHAR(20) NOT NULL, priority VARCHAR(10) NOT NULL, assignee_id INT, reporter_id INT,
            parent_id INT, sprint_id INT, story_points INT, due_date VARCHAR(10), labels VARCHAR(255), sort_order INT NOT NULL DEFAULT 0,
            created_at $ts, updated_at $ts, resolved_at $ts)",
        "comments (id $pk, issue_id INT NOT NULL, user_id INT, body $text NOT NULL, created_at $ts, updated_at $ts)",
        "attachments (id $pk, issue_id INT NOT NULL, user_id INT, filename VARCHAR(255) NOT NULL, stored_name VARCHAR(80) NOT NULL,
            size INT NOT NULL, mime VARCHAR(120), created_at $ts)",
        "activity (id $pk, issue_id INT NOT NULL, user_id INT, field VARCHAR(30) NOT NULL, old_value $text, new_value $text, created_at $ts)",
        "login_attempts (id $pk, ip VARCHAR(45) NOT NULL, attempted_at $ts)",
    ];
    foreach ($t as $def) $pdo->exec('CREATE TABLE IF NOT EXISTS ' . $def . $tail);
    $idx = [
        'ux_issue_num' => 'UNIQUE INDEX ux_issue_num ON issues (project_id, number)',
        'ix_issue_status' => 'INDEX ix_issue_status ON issues (status)',
        'ix_issue_assignee' => 'INDEX ix_issue_assignee ON issues (assignee_id)',
        'ix_issue_sprint' => 'INDEX ix_issue_sprint ON issues (sprint_id)',
        'ix_issue_parent' => 'INDEX ix_issue_parent ON issues (parent_id)',
        'ix_comment_issue' => 'INDEX ix_comment_issue ON comments (issue_id)',
        'ix_activity_issue' => 'INDEX ix_activity_issue ON activity (issue_id)',
        'ix_attach_issue' => 'INDEX ix_attach_issue ON attachments (issue_id)',
        'ix_login_ip' => 'INDEX ix_login_ip ON login_attempts (ip)',
    ];
    foreach ($idx as $name => $def) {
        try {
            $pdo->exec($my ? 'CREATE ' . $def : 'CREATE ' . str_replace('INDEX ', 'INDEX IF NOT EXISTS ', $def));
        } catch (PDOException $e) { /* exists (MySQL) */ }
    }
    $pdo->prepare($my ? 'REPLACE INTO meta (k, v) VALUES (?, ?)' : 'INSERT OR REPLACE INTO meta (k, v) VALUES (?, ?)')
        ->execute(['schema', SCHEMA_VERSION]);
}
