<?php namespace Fondak; defined('FONDAK') || exit; ?>
<div class="page-head"><h1><?= icon('upload') ?><?= e($db) ?></h1></div>
<?php require __DIR__ . '/_tabs.php'; ?>
<?php if ($readOnly): ?>
<div class="note warn"><?= icon('lock') ?><div><?= e(t('readonly.explain')) ?></div></div>
<?php else: ?>
<form class="card" method="post" action="<?= e(url(['db' => $db, 'p' => 'import'])) ?>" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="a" value="import">
  <h2><?= e(t('import.title')) ?></h2>
  <p class="muted"><?= e(t('import.text')) ?></p>
  <div class="field">
    <label for="file"><?= e(t('import.file')) ?></label>
    <input id="file" type="file" name="file" accept=".sql,.gz,application/sql,text/plain,application/gzip" required>
    <p class="hint"><?= e(t('import.max', ['size' => bytes($maxUpload)])) ?></p>
  </div>
  <?php if (isset($cleitext)): ?>
  <div class="note <?= $cleitext['current'] ? 'info' : 'warn' ?>"><?= icon('globe') ?><div><?= e(t($cleitext['current'] ? 'import.site' : 'import.no_site', ['site' => $cleitext['info']['name'] ?? ($cleitext['current'] ?? '')])) ?></div></div>
  <?php endif ?>
  <div class="actions">
    <button class="btn primary" type="submit" disabled data-confirm="<?= e(t('import.confirm', ['db' => $db])) ?>"><?= icon('upload') ?><?= e(t('import.run')) ?></button>
  </div>
</form>
<?php endif ?>
