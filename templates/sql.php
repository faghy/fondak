<?php namespace Fondak; defined('FONDAK') || exit;
$cell = require __DIR__ . '/_cell.php';
$numeric = ['int2', 'int4', 'int8', 'float4', 'float8', 'numeric', 'oid', 'money'];
$limit = 1000;
?>
<div class="page-head"><h1><?= icon('terminal') ?><?= e(!empty($table) ? $table : $db) ?></h1></div>
<?php require __DIR__ . '/_tabs.php'; ?>
<form class="editor" method="post" action="<?= e(url(['db' => $db, 'schema' => $schema ?? null, 'table' => $table ?? null, 'p' => 'sql'])) ?>">
  <?= csrf_field() ?><input type="hidden" name="a" value="sql">
  <label class="hidden" for="sql">SQL</label>
  <textarea id="sql" name="sql" class="code" spellcheck="false" autocapitalize="off" data-sql-editor autofocus><?= e($sql) ?></textarea>
  <div class="toolbar">
    <button class="btn primary" type="submit"><?= icon('play') ?><?= e(t('sql.run')) ?></button>
    <span class="hint"><?= e(t('sql.shortcut')) ?></span>
    <span class="spacer"></span>
    <?php if ($readOnly): ?><span class="badge warn"><?= icon('lock') ?><?= e(t('readonly')) ?></span><?php endif ?>
  </div>
</form>

<?php if ($openTransaction): ?>
<div class="note warn"><?= icon('alert') ?><div><?= e(t('sql.open_transaction')) ?></div></div>
<?php endif ?>
<?php foreach ($notices as $notice): ?>
<div class="note info"><?= icon('info') ?><div class="mono"><?= e(trim($notice)) ?></div></div>
<?php endforeach ?>

<?php foreach ($runs as $n => $run): ?>
<section class="result">
  <?php if ($run['error']): $err = $run['error']; ?>
  <div class="note error"><?= icon('alert') ?><div>
    <strong><?= e($err->getMessage()) ?></strong>
    <?php if ($err->detail !== ''): ?><p><?= e($err->detail) ?></p><?php endif ?>
    <?php if ($err->hint !== ''): ?><p class="muted"><?= e($err->hint) ?></p><?php endif ?>
    <?php if ($err->position > 0 && function_exists('mb_substr')):
        $before = mb_substr($sql, 0, $err->position - 1);
        $lineNo = substr_count($before, "\n") + 1;
        $lineStart = mb_strrpos($before, "\n");
        $col = $lineStart === false ? mb_strlen($before) : mb_strlen($before) - $lineStart - 1;
        $line = explode("\n", $sql)[$lineNo - 1] ?? ''; ?>
    <pre class="err-pos"><?= e(t('sql.line', ['line' => $lineNo]) . ': ' . $line . "\n" . str_repeat(' ', mb_strlen(t('sql.line', ['line' => $lineNo])) + 2 + $col) . '^') ?></pre>
    <?php endif ?>
    <?php if ($err->sqlState !== ''): ?><p class="mono muted">SQLSTATE <?= e($err->sqlState) ?></p><?php endif ?>
  </div></div>
  <?php else:
      $r = $run['result'];
      $rows = pg_num_rows($r);
      $fields = pg_num_fields($r); ?>
  <div class="result-head">
    <strong><?= e(pg_result_status($r, PGSQL_STATUS_STRING)) ?></strong>
    <span>·</span><span><?= e(number($run['ms'], $run['ms'] < 10 ? 2 : 0)) ?> ms</span>
    <?php if ($fields): ?><span>·</span><span><?= e(t('sql.rows', ['count' => number($rows)])) ?></span><?php endif ?>
    <?php if ($rows > $limit): ?><span class="badge warn"><?= e(t('sql.truncated', ['count' => number($limit)])) ?></span><?php endif ?>
    <?php if (!$fields && pg_affected_rows($r) > 0): ?><span>·</span><span><?= e(t('sql.affected', ['count' => number(pg_affected_rows($r))])) ?></span><?php endif ?>
  </div>
  <?php if ($fields):
      $cats = [];
      for ($f = 0; $f < $fields; $f++) {
          $type = pg_field_type($r, $f);
          $cats[$f] = in_array($type, $numeric, true) ? 'N' : ($type === 'bool' ? 'B' : '');
      } ?>
  <div class="grid-wrap"><table class="grid">
    <thead><tr>
      <?php for ($f = 0; $f < $fields; $f++): ?><th><?= e(pg_field_name($r, $f)) ?><span class="type"><?= e(pg_field_type($r, $f)) ?></span></th><?php endfor ?>
    </tr></thead>
    <tbody>
    <?php for ($i = 0; $i < min($rows, $limit); $i++): $row = pg_fetch_row($r, $i); ?>
      <tr><?php foreach ($row as $f => $value): [$class, $html] = $cell($value, $cats[$f]); ?><td class="<?= $class ?>"><?= $html ?></td><?php endforeach ?></tr>
    <?php endfor ?>
    </tbody>
  </table>
  <?php if (!$rows): ?><div class="empty-state"><?= e(t('sql.no_rows')) ?></div><?php endif ?>
  </div>
  <?php endif ?>
  <?php endif ?>
</section>
<?php endforeach ?>

<?php if ($history): ?>
<details class="history">
  <summary><?= icon('history') ?><?= e(t('sql.history')) ?></summary>
  <ol>
    <?php foreach ($history as $h): ?><li><button type="button" data-sql="<?= e($h) ?>"><?= e($h) ?></button></li><?php endforeach ?>
  </ol>
</details>
<?php endif ?>
