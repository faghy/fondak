<?php namespace Fondak; defined('FONDAK') || exit; ?>
<div class="page-head">
  <h1><?= icon('server') ?><?= e($serverName) ?></h1>
  <span class="badge">PostgreSQL <?= e($version) ?></span>
  <span class="badge accent"><?= e($login['user']) ?></span>
</div>
<?php if ($databases): ?>
<div class="cards">
  <?php foreach ($databases as $d): ?>
  <a class="db-card" href="<?= e(url(['db' => $d['name']])) ?>">
    <strong><?= icon('database') ?><?= e($d['name']) ?></strong>
    <dl>
      <dt><?= e(t('db.size')) ?></dt><dd><?= e(bytes($d['size'])) ?></dd>
      <dt><?= e(t('db.owner')) ?></dt><dd><?= e($d['owner']) ?></dd>
      <dt><?= e(t('db.encoding')) ?></dt><dd><?= e($d['encoding']) ?></dd>
    </dl>
  </a>
  <?php endforeach ?>
</div>
<?php else: ?>
<div class="card empty-state"><?= e(t('db.none')) ?></div>
<?php endif ?>
