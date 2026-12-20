<?php namespace Fondak; defined('FONDAK') || exit;
$isTable = !empty($table);
$action = url(['db' => $db, 'schema' => $schema ?? null, 'table' => $table ?? null, 'p' => 'export']);
$site = $cleitext['current'] ?? null;
?>
<div class="page-head"><h1><?= icon('download') ?><?= e($isTable ? $table : $db) ?></h1></div>
<?php require __DIR__ . '/_tabs.php'; ?>
<form class="card" method="post" action="<?= e($action) ?>">
  <?= csrf_field() ?><input type="hidden" name="a" value="export">
  <?php if ($isTable): ?>
  <h2><?= e(t('export.format')) ?></h2>
  <div class="choices">
    <label class="choice"><input type="radio" name="format" value="csv" checked><strong>CSV</strong><span><?= e(t('export.csv')) ?></span></label>
    <label class="choice"><input type="radio" name="format" value="sql"><strong>SQL</strong><span><?= e(t('export.sql')) ?></span></label>
  </div>
  <div class="field">
    <label for="delimiter"><?= e(t('export.delimiter')) ?></label>
    <select id="delimiter" name="delimiter">
      <option value=","><?= e(t('export.comma')) ?></option>
      <option value=";"><?= e(t('export.semicolon')) ?></option>
      <option value="tab"><?= e(t('export.tab')) ?></option>
    </select>
    <p class="hint"><?= e(t('export.delimiter_hint')) ?></p>
  </div>
  <?php endif ?>
  <h2><?= e(t('export.content')) ?></h2>
  <?php if (!$pgDump): ?>
  <div class="note info"><?= icon('info') ?><div><?= e(t($isTable ? 'export.no_pg_dump_table' : 'export.no_pg_dump')) ?></div></div>
  <?php endif ?>
  <div class="choices">
    <?php foreach (['data' => 'export.data', 'both' => 'export.both', 'schema' => 'export.schema'] as $value => $label):
        $needsDump = !$isTable || $value !== 'data'; ?>
    <label class="choice"><input type="radio" name="with" value="<?= $value ?>"<?= ($isTable ? $value === 'data' : $value === 'both') && (!$needsDump || $pgDump) ? ' checked' : '' ?><?= $needsDump && !$pgDump ? ' disabled' : '' ?>><strong><?= e(t($label)) ?></strong><span><?= e(t($label . '_hint')) ?></span></label>
    <?php endforeach ?>
  </div>
  <?php if (isset($cleitext) && $pgDump): ?>
  <label class="check"><input type="checkbox" name="rls" value="1"<?= $site ? '' : ' disabled' ?>> <?= e(t('export.rls', ['site' => $cleitext['info']['name'] ?? ($site ?? '–')])) ?></label>
  <p class="hint"><?= e(t('export.rls_hint')) ?></p>
  <?php endif ?>
  <div class="actions">
    <button class="btn primary" type="submit"<?= !$isTable && !$pgDump ? ' disabled' : '' ?>><?= icon('download') ?><?= e(t('export.download')) ?></button>
  </div>
</form>
