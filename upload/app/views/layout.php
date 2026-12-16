<?php defined('ARC') or exit;
$me = current_user();
$project = $project ?? null; $tab = $tab ?? null; $bare = $bare ?? false;
$v = APP_VERSION;
?><!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf" content="<?= h(csrf_token()) ?>">
<title><?= h(($title ?? '') !== '' ? $title . ' · ' : '') ?><?= h(cfg('app_name')) ?></title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/app.css?v=<?= h($v) ?>">
<script src="assets/app.js?v=<?= h($v) ?>" defer></script>
</head>
<body class="<?= $bare ? 'bare' : '' ?>">
<?php if (!$bare && $me): ?>
<header class="top">
  <a class="brand" href="<?= h(url()) ?>"><span class="logo">A</span><span><?= h(cfg('app_name')) ?></span></a>
  <nav class="mainnav">
    <a href="<?= h(url()) ?>">Home</a>
    <details class="menu">
      <summary>Projects</summary>
      <div class="menu-pop">
        <?php foreach (projects_list() as $pp): ?>
          <a href="<?= h(url('board', ['key' => $pp['pkey']])) ?>"><span class="pk"><?= h($pp['pkey']) ?></span> <?= h($pp['name']) ?></a>
        <?php endforeach; ?>
        <a class="sep" href="<?= h(url('projects')) ?>">All projects</a>
      </div>
    </details>
    <a href="<?= h(url('issues', ['assignee' => 'me', 'open' => '1'])) ?>">My work</a>
    <a href="<?= h(url('issues')) ?>">Issues</a>
    <?php if (can('member')): ?><a class="btn btn-primary btn-sm" href="<?= h(url('create', $project ? ['project' => $project['pkey']] : [])) ?>" id="createBtn" title="Create issue (c)">+ Create</a><?php endif; ?>
  </nav>
  <form class="search" action="index.php" method="get" role="search">
    <input type="hidden" name="p" value="issues">
    <input type="search" name="q" placeholder="Search or ARC-12" aria-label="Search issues" id="globalSearch">
  </form>
  <details class="menu usermenu">
    <summary><?= avatar($me) ?></summary>
    <div class="menu-pop right">
      <div class="menu-head"><strong><?= h($me['name']) ?></strong><br><small><?= h($me['email']) ?> · <?= h(ucfirst($me['role'])) ?></small></div>
      <a href="<?= h(url('profile')) ?>">Profile and password</a>
      <?php if (can('admin')): ?><a href="<?= h(url('users')) ?>">Users</a><?php endif; ?>
      <form method="post" action="<?= h(url('logout')) ?>"><?= csrf_field() ?><button class="linkbtn" type="submit">Sign out</button></form>
    </div>
  </details>
</header>
<?php endif; ?>

<div class="wrap<?= $project && $tab ? ' with-side' : '' ?>">
<?php if (!$bare && $me && $project && $tab): ?>
  <aside class="side">
    <div class="side-proj"><span class="pk big"><?= h($project['pkey']) ?></span><div><strong><?= h($project['name']) ?></strong><small>Software project</small></div></div>
    <a class="<?= $tab === 'board' ? 'on' : '' ?>" href="<?= h(url('board', ['key' => $project['pkey']])) ?>">▦ Board</a>
    <a class="<?= $tab === 'backlog' ? 'on' : '' ?>" href="<?= h(url('backlog', ['key' => $project['pkey']])) ?>">☰ Backlog</a>
    <a class="<?= $tab === 'issues' ? 'on' : '' ?>" href="<?= h(url('issues', ['project' => $project['pkey']])) ?>">⌕ Issues</a>
    <?php if (can('admin')): ?><a class="<?= $tab === 'settings' ? 'on' : '' ?>" href="<?= h(url('project_edit', ['key' => $project['pkey']])) ?>">⚙ Settings</a><?php endif; ?>
  </aside>
<?php endif; ?>
<main class="main">
<?php foreach (flash() as [$kind, $msg]): ?>
  <div class="flash flash-<?= h($kind) ?>" role="status"><?= h($msg) ?></div>
<?php endforeach; ?>
<?= $content ?>
</main>
</div>
</body>
</html>
