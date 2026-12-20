<?php namespace Fondak; defined('FONDAK') || exit;
$base = ['db' => $db, 'schema' => $schema ?? null, 'table' => $table ?? null];
$current = $_GET['p'] ?? '';
if (!empty($table)) {
    $tabs = ['' => ['grid', 'tab.browse'], 'structure' => ['structure', 'tab.structure'], 'sql' => ['terminal', 'tab.sql']];
    if (!empty($writable)) {
        $tabs['insert'] = ['plus', 'tab.insert'];
    }
    $tabs['export'] = ['download', 'tab.export'];
} else {
    $tabs = ['' => ['grid', 'tab.overview'], 'sql' => ['terminal', 'tab.sql'], 'export' => ['download', 'tab.export']];
    if (!$readOnly) {
        $tabs['import'] = ['upload', 'tab.import'];
    }
}
?>
<nav class="tabs">
  <?php foreach ($tabs as $p => [$ico, $label]): ?>
  <a class="<?= $current === $p || ($p === '' && $current === 'browse') ? 'on' : '' ?>" href="<?= e(url($base + ['p' => $p])) ?>"><?= icon($ico) ?><?= e(t($label)) ?></a>
  <?php endforeach ?>
</nav>
<?php if (!empty($rel) && $rel['rls'] === 't'):
    $noSite = isset($cleitext) && $cleitext['current'] === null; ?>
<div class="note <?= $noSite ? 'warn' : 'info' ?>"><?= icon('shield') ?><div>
  <?= e(t($noSite ? 'rls.no_site' : (isset($cleitext) ? 'rls.site' : 'rls.generic'), ['site' => $cleitext['info']['name'] ?? ($cleitext['current'] ?? '')])) ?>
</div></div>
<?php endif ?>
<?php if (!empty($plugin_role)): ?>
<div class="note info"><?= icon('key') ?><div><?= e(t('rls.plugin_role')) ?></div></div>
<?php endif ?>
