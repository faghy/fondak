<?php namespace Fondak; defined('FONDAK') || exit; ?>
<div class="page-head"><h1><?= icon('alert') ?><?= e($title) ?></h1></div>
<?php if ($error instanceof DbError): ?>
<div class="note error"><?= icon('alert') ?><div>
  <strong><?= e($error->getMessage()) ?></strong>
  <?php if ($error->detail !== ''): ?><p><?= e($error->detail) ?></p><?php endif ?>
  <?php if ($error->hint !== ''): ?><p class="muted"><?= e($error->hint) ?></p><?php endif ?>
  <?php if ($error->sqlState !== ''): ?><p class="mono muted">SQLSTATE <?= e($error->sqlState) ?></p><?php endif ?>
</div></div>
<?php else: ?>
<p class="muted"><?= e($text ?? t('error.generic_text')) ?></p>
<?php endif ?>
<p><a class="btn" href="<?= e(url()) ?>"><?= icon('chevron-left') ?><?= e(t('action.back_home')) ?></a></p>
