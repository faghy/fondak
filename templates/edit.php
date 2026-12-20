<?php namespace Fondak; defined('FONDAK') || exit;
$insert = $row === null;
$base = ['db' => $db, 'schema' => $schema, 'table' => $table];
$back = url($base);
?>
<div class="page-head">
  <h1><?= icon($insert ? 'plus' : 'edit') ?><?= e(t($insert ? 'edit.insert_title' : 'edit.title', ['table' => $table])) ?></h1>
</div>
<?php require __DIR__ . '/_tabs.php'; ?>
<?php if (!$writable): ?>
<div class="note warn"><?= icon('lock') ?><div><?= e(t('edit.not_writable')) ?></div></div>
<?php else: ?>
<form class="card" method="post" action="<?= e(url($base + ['p' => $insert ? 'insert' : 'edit', 'k' => $_GET['k'] ?? null])) ?>">
  <?= csrf_field() ?><input type="hidden" name="a" value="save">
  <?php if (!$insert): ?><input type="hidden" name="k" value="<?= e($_GET['k'] ?? '') ?>"><?php endif ?>
  <div class="form-grid">
  <?php foreach ($columns as $i => $c):
      $id = 'c' . $i;
      $generated = $c['generated'] !== '';
      $hasDefault = $c['default'] !== null || $c['identity'] !== '';
      $value = $insert ? ($draft['v'][$c['name']] ?? '') : $row[$c['name']];
      $isNull = !$insert ? $value === null : isset($draft['null'][$c['name']]);
      $useDefault = $insert && $hasDefault && ($draft === null || isset($draft['def'][$c['name']]));
      $long = in_array($c['category'], ['S', 'U', 'A'], true) && !preg_match('/^(character varying|character)\(\d{1,2}\)$/', $c['type'])
          || strlen((string) $value) > 80 || str_contains((string) $value, "\n");
      if (in_array($c['type'], ['json', 'jsonb'], true) && is_string($value) && ($pretty = json_decode($value)) !== null) {
          $value = json_encode($pretty, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      } ?>
    <div class="label">
      <strong><?= $c['pk'] !== null ? icon('key') : '' ?><?= e($c['name']) ?></strong>
      <code><?= e($c['type']) ?><?= $c['nullable'] === 't' ? '' : ' NOT NULL' ?></code>
    </div>
    <div class="value">
      <?php if ($generated || ($insert && $c['identity'] === 'a')): ?>
      <input id="<?= $id ?>" type="text" value="<?= e($insert ? t('edit.automatic') : $value) ?>" disabled>
      <?php elseif ($long): ?>
      <textarea id="<?= $id ?>" name="v[<?= e($c['name']) ?>]" rows="<?= min(12, max(2, substr_count((string) $value, "\n") + 2)) ?>" spellcheck="false"><?= e($value) ?></textarea>
      <?php else: ?>
      <input id="<?= $id ?>" type="text" name="v[<?= e($c['name']) ?>]" value="<?= e($value) ?>" spellcheck="false" autocomplete="off">
      <?php endif ?>
      <?php if (!$generated && !($insert && $c['identity'] === 'a')): ?>
      <div class="row">
        <?php if ($c['nullable'] === 't'): ?><label class="check"><input type="checkbox" name="null[<?= e($c['name']) ?>]" value="1" data-null data-for="<?= $id ?>"<?= $isNull ? ' checked' : '' ?>> NULL</label><?php endif ?>
        <?php if ($insert && $hasDefault): ?><label class="check" title="<?= e($c['default'] ?? '') ?>"><input type="checkbox" name="def[<?= e($c['name']) ?>]" value="1" data-default data-for="<?= $id ?>"<?= $useDefault ? ' checked' : '' ?>> <?= e(t('edit.default')) ?><?php if ($c['default'] !== null): ?> <code class="muted"><?= e(preg_replace('/^(.{40}).+$/su', '$1…', $c['default'])) ?></code><?php endif ?></label><?php endif ?>
        <?php if ($c['comment']): ?><span class="hint"><?= e($c['comment']) ?></span><?php endif ?>
      </div>
      <?php endif ?>
    </div>
  <?php endforeach ?>
  </div>
  <div class="actions">
    <button class="btn primary" type="submit"><?= icon('check') ?><?= e(t($insert ? 'edit.insert' : 'edit.save')) ?></button>
    <a class="btn" href="<?= e($back) ?>"><?= e(t('action.cancel')) ?></a>
    <?php if (!$insert && $rel['can_delete'] === 't'): ?>
    <span class="spacer"></span>
    <button class="btn danger" type="submit" form="delete-row" name="a" value="delete" disabled data-confirm="<?= e(t('edit.confirm_delete')) ?>"><?= icon('trash') ?><?= e(t('edit.delete')) ?></button>
    <?php endif ?>
  </div>
</form>
<?php if (!$insert): ?>
<form id="delete-row" method="post" action="<?= e($back) ?>"><?= csrf_field() ?><input type="hidden" name="keys[]" value="<?= e($_GET['k'] ?? '') ?>"></form>
<?php endif ?>
<?php endif ?>
