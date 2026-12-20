<?php namespace Fondak; defined('FONDAK') || exit; ?>
<div class="page-head"><h1><?= icon('database') ?><?= e($db) ?></h1></div>
<?php require __DIR__ . '/_tabs.php'; ?>
<?php if (isset($cleitext)): ?>
<div class="card">
  <h2><?= icon('globe') ?><?= e(t('cleitext.title')) ?></h2>
  <p class="muted"><?= e(t('cleitext.text')) ?></p>
  <?php if ($cleitext['current'] === null): ?>
  <div class="note warn"><?= icon('alert') ?><div><?= e(t('cleitext.choose')) ?></div></div>
  <?php else: ?>
  <div class="note ok"><?= icon('check') ?><div><?= e(t('cleitext.current', ['site' => $cleitext['info']['name'] ?? $cleitext['current']])) ?></div></div>
  <?php endif ?>
  <?php if ($cleitext['sites'] === null): ?>
  <p class="hint"><?= e(t('site.manual')) ?></p>
  <?php else: ?>
  <div class="grid-wrap"><table class="grid list">
    <thead><tr><th><?= e(t('cleitext.site')) ?></th><th>slug</th><th><?= e(t('cleitext.domains')) ?></th><th><?= e(t('cleitext.status')) ?></th><th class="tools"></th></tr></thead>
    <tbody>
    <?php foreach ($cleitext['sites'] as $s): ?>
      <tr>
        <td class="name"><?= e($s['name']) ?></td>
        <td><?= e($s['slug']) ?></td>
        <td class="text"><?= e($s['domains'] ?? '') ?></td>
        <td class="text"><?= e($s['status']) ?></td>
        <td class="tools">
          <?php if ($s['id'] === $cleitext['current']): ?><span class="badge brick"><?= icon('check') ?><?= e(t('cleitext.selected')) ?></span>
          <?php elseif (!$cleitext['locked']): ?>
          <form method="post" action="<?= e(url(['db' => $db])) ?>"><?= csrf_field() ?><input type="hidden" name="a" value="site"><input type="hidden" name="site" value="<?= e($s['id']) ?>"><button class="btn small" type="submit"><?= e(t('cleitext.select')) ?></button></form>
          <?php endif ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table></div>
  <?php endif ?>
</div>
<?php endif ?>

<?php foreach ($tree as $schemaName => $rels): ?>
<div class="card">
  <h2><?= icon('schema') ?><?= e($schemaName) ?> <span class="badge"><?= count($rels) ?></span></h2>
  <?php if ($rels): ?>
  <div class="grid-wrap"><table class="grid list">
    <thead><tr><th><?= e(t('db.name')) ?></th><th><?= e(t('db.kind')) ?></th><th class="num"><?= e(t('db.rows')) ?></th><th class="num"><?= e(t('db.size')) ?></th><th><?= e(t('db.comment')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($rels as $r): $kind = Catalog::KINDS[$r['kind']]; ?>
      <tr>
        <td class="name"><a href="<?= e(url(['db' => $db, 'schema' => $schemaName, 'table' => $r['name']])) ?>"><?= icon($kind) ?><?= e($r['name']) ?></a>
          <?php if ($r['rls'] === 't'): ?> <span class="badge brick" title="<?= e(t('rls.badge_title')) ?>"><?= icon('shield') ?>RLS<?= $r['force_rls'] === 't' ? '+' : '' ?></span><?php endif ?></td>
        <td class="text"><?= e(t('kind.' . $kind)) ?></td>
        <td class="num"><?= (int) $r['estimate'] >= 0 && $r['kind'] !== 'v' ? '~' . e(number($r['estimate'])) : '–' ?></td>
        <td class="num"><?= e(bytes($r['size'])) ?></td>
        <td class="text"><?= e($r['comment'] ?? '') ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table></div>
  <?php else: ?>
  <p class="muted"><?= e(t('db.no_tables')) ?></p>
  <?php endif ?>
</div>
<?php endforeach ?>
