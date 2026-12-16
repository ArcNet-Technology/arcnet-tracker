<?php defined('ARC') or exit; if (!empty($err)): ?>
<div class="flash flash-err" role="alert"><?php foreach ((array)$err as $e): ?><div><?= h($e) ?></div><?php endforeach; ?></div>
<?php endif; ?>
