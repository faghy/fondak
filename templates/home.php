<?php namespace Fondak; defined('FONDAK') || exit; ?>
<div class="page-head">
  <h1><?= icon('server') ?><?= e($serverName !== '' ? $serverName : t('nav.databases')) ?></h1>
  <?php if ($version): ?><span class="badge">PostgreSQL <?= e($version) ?></span><?php endif ?>
  <?php if ($login['user'] !== ''): ?><span class="badge accent"><?= e($login['user']) ?></span><?php endif ?>
</div>
<?php if ($databases): ?>
<div class="cards">
  <?php foreach ($databases as $d): ?>
  <a class="db-card" href="<?= e(url(['db' => $d['name']])) ?>">
    <strong><?= icon('database') ?><?= e($d['name']) ?></strong>
    <?php if (isset($d['size'])): ?>
    <dl>
      <dt><?= e(t('db.size')) ?></dt><dd><?= e(bytes($d['size'])) ?></dd>
      <dt><?= e(t('db.owner')) ?></dt><dd><?= e($d['owner']) ?></dd>
      <dt><?= e(t('db.encoding')) ?></dt><dd><?= e($d['encoding']) ?></dd>
    </dl>
    <?php elseif (($d['note'] ?? '') !== ''): ?>
    <p class="hint"><?= e($d['note']) ?></p>
    <?php endif ?>
  </a>
  <?php endforeach ?>
</div>
<?php else: ?>
<div class="card empty-state"><?= e(t('db.none')) ?></div>
<?php endif ?>
