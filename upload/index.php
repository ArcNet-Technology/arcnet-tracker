<?php
// ArcNet Tracker — single entry point. Everything else lives in /app (not reachable from the web).
define('ARC', 1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/pages.php';

$routes = [
    'home' => 'page_home', 'login' => 'page_login', 'logout' => 'page_logout', 'setup' => 'page_setup',
    'projects' => 'page_projects', 'project_edit' => 'page_project_edit',
    'board' => 'page_board', 'backlog' => 'page_backlog', 'sprint' => 'page_sprint_action',
    'issues' => 'page_issues', 'issue' => 'page_issue', 'create' => 'page_create',
    'comment' => 'page_comment', 'attach' => 'page_attach', 'file' => 'page_file',
    'move' => 'page_move', 'users' => 'page_users', 'profile' => 'page_profile',
];
$p = $_GET['p'] ?? 'home';
if (!is_string($p) || !isset($routes[$p])) not_found();

// First run: no users yet -> setup
if ($p !== 'setup' && !db_val('SELECT COUNT(*) FROM users')) redirect(url('setup'));

$routes[$p]();
