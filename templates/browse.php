<?php namespace Fondak; defined('FONDAK') || exit;
$cell = require __DIR__ . '/_cell.php';
$kind = Catalog::KINDS[$rel['kind']];
$base = ['db' => $db, 'schema' => $schema, 'table' => $table];
$state = $base + ['sort' => $sort, 'dir' => $desc ? 'desc' : null, 'f' => $filters, 'size' => $size !== (int) Config::get('page_size') ? $size : null];
$pages = max(1, (int) ceil($total / $size));
$first = $total ? ($page - 1) * $size + 1 : 0;
$last = min($total, $page * $size);
$categories = array_column($columns, 'category', 'name');
$canDelete = $writable && $rel['can_delete'] === 't';
?>
<div class="page-head">
  <h1><?= icon($kind) ?><?= e($table) ?></h1>
  <span class="badge"><?= e(t('kind.' . $kind)) ?></span>
  <?php if ($rel['comment']): ?><span class="muted"><?= e($rel['comment']) ?></span><?php endif ?>
</div>
<?php require __DIR__ . '/_tabs.php'; ?>
<?php if (!$pk && in_array($rel['kind'], ['r', 'p'], true) && !$readOnly): ?>
<div class="note info"><?= icon('info') ?><div><?= e(t('browse.no_pk')) ?></div></div>
<?php endif ?>

<form id="filters" method="get" action="<?= e(url()) ?>"><?= sticky_fields() ?>
  <?php foreach (['db' => $db, 'schema' => $schema, 'table' => $table, 'sort' => $sort, 'dir' => $desc ? 'desc' : null] as $k => $v): if ($v !== null): ?>
  <input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>">
  <?php endif; endforeach ?>
</form>

<div class="toolbar">
  <?php if ($writable && $rel['can_insert'] === 't'): ?>
  <a class="btn primary small" href="<?= e(url($base + ['p' => 'insert'])) ?>"><?= icon('plus') ?><?= e(t('browse.insert')) ?></a>
  <?php endif ?>
  <?php if ($canDelete): ?>
  <button class="btn danger small" type="submit" form="rows" name="a" value="delete" disabled data-needs-selection data-confirm="<?= e(t('browse.confirm_delete')) ?>"><?= icon('trash') ?><span><?= e(t('browse.delete')) ?> (<span data-selected-count>0</span>)</span></button>
  <?php endif ?>
  <?php if ($filters): ?>
  <a class="btn small" href="<?= e(url(array_diff_key($state, ['f' => 1]))) ?>"><?= icon('x') ?><?= e(t('browse.clear_filters')) ?></a>
  <?php endif ?>
  <span class="spacer"></span>
  <div class="pager">
    <span class="info"><?= e(t('browse.range', ['from' => number($first), 'to' => number($last), 'total' => ($approx ? '~' : '') . number($total)])) ?></span>
    <a class="icon-btn<?= $page <= 1 ? ' hidden' : '' ?>" href="<?= e(url($state + ['page' => $page - 1])) ?>" aria-label="<?= e(t('browse.prev')) ?>"><?= icon('chevron-left') ?></a>
    <a class="icon-btn<?= $page >= $pages ? ' hidden' : '' ?>" href="<?= e(url($state + ['page' => $page + 1])) ?>" aria-label="<?= e(t('browse.next')) ?>"><?= icon('chevron') ?></a>
    <select name="size" form="filters" data-autosubmit aria-label="<?= e(t('browse.page_size')) ?>">
      <?php foreach ([25, 50, 100, 250, 500] as $n): ?><option<?= $n === $size ? ' selected' : '' ?>><?= $n ?></option><?php endforeach ?>
    </select>
  </div>
</div>

<form id="rows" method="post" action="<?= e(url($state + ['page' => $page > 1 ? $page : null])) ?>"><?= csrf_field() ?></form>
<div class="grid-wrap">
  <table class="grid">
    <thead>
      <tr>
        <?php if ($writable): ?><th class="tools"><?php if ($canDelete): ?><input type="checkbox" data-check-all aria-label="<?= e(t('browse.select_all')) ?>"><?php endif ?></th><?php endif ?>
        <?php foreach ($columns as $c):
            $on = $sort === $c['name'];
            $next = !$on ? ['sort' => $c['name']] : (!$desc ? ['sort' => $c['name'], 'dir' => 'desc'] : ['sort' => null, 'dir' => null]); ?>
        <th class="<?= $on ? 'on' : '' ?>" title="<?= e($c['comment'] ?? '') ?>">
          <a href="<?= e(url(array_merge($state, $next))) ?>"><?= $c['pk'] !== null ? icon('key') : '' ?><?= e($c['name']) ?><?= $on ? icon($desc ? 'sort-down' : 'sort-up') : '' ?></a>
          <span class="type"><?= e($c['type']) ?></span>
        </th>
        <?php endforeach ?>
      </tr>
      <tr class="filters">
        <?php if ($writable): ?><th class="tools"><button class="icon-btn" type="submit" form="filters" title="<?= e(t('browse.filter')) ?>" aria-label="<?= e(t('browse.filter')) ?>"><?= icon('filter') ?></button></th><?php endif ?>
        <?php foreach ($columns as $c): ?>
        <th><input type="text" form="filters" name="f[<?= e($c['name']) ?>]" value="<?= e($filters[$c['name']] ?? '') ?>" placeholder="<?= e(t('browse.filter_hint')) ?>" aria-label="<?= e(t('browse.filter') . ' ' . $c['name']) ?>" spellcheck="false" autocomplete="off"></th>
        <?php endforeach ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $row):
          $key = $writable ? row_key(array_map(static fn ($k) => $row[$k], $pk)) : null; ?>
      <tr>
        <?php if ($writable): ?>
        <td class="tools">
          <?php if ($canDelete): ?><input type="checkbox" form="rows" name="keys[]" value="<?= e($key) ?>" aria-label="<?= e(t('browse.select')) ?>"><?php endif ?>
          <?php if ($rel['can_update'] === 't'): ?><a href="<?= e(url($base + ['p' => 'edit', 'k' => $key])) ?>" title="<?= e(t('browse.edit')) ?>" aria-label="<?= e(t('browse.edit')) ?>"><?= icon('edit') ?></a><?php endif ?>
        </td>
        <?php endif ?>
        <?php foreach ($row as $name => $value): [$class, $html] = $cell($value, $categories[$name] ?? ''); ?>
        <td class="<?= $class ?>"><?= $html ?></td>
        <?php endforeach ?>
      </tr>
      <?php endforeach ?>
    </tbody>
  </table>
  <?php if (!$rows): ?><div class="empty-state"><?= e(t($filters ? 'browse.no_match' : 'browse.empty')) ?></div><?php endif ?>
</div>
