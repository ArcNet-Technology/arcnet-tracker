<?php defined('ARC') or exit; ?>
<div class="card narrow">
  <h1><?= h($title) ?></h1>
  <p><?= h($message) ?></p>
  <p><a class="btn" href="<?= h(url()) ?>">Go to Home</a></p>
</div>
