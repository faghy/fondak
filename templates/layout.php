<?php namespace Fondak; defined('FONDAK') || exit;
/** @var string $content @var string $title */
$bare = $template === 'login' || empty($login);
$v = '?v=' . VERSION;
?><!DOCTYPE html>
<html lang="<?= e(I18n::lang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?= e($title) ?> · Fondak</title>
<link rel="icon" href="assets/favicon.svg<?= $v ?>" type="image/svg+xml">
<link rel="stylesheet" href="assets/fondak.css<?= $v ?>">
<script src="assets/theme.js<?= $v ?>"></script>
<script src="assets/fondak.js<?= $v ?>" defer></script>
</head>
<?php if ($bare): ?>
<body class="bare">
<?= $content ?>
</body>
<?php else:
    $site = $cleitext ?? null;
    $here = static fn (array $p = []) => url(['db' => $db ?? null] + $p);
?>
<body>
<div class="app">
  <header class="top">
    <button class="icon-btn menu-btn" type="button" data-toggle="sidebar" aria-label="<?= e(t('nav.menu')) ?>"><?= icon('menu') ?></button>
    <a class="brand" href="<?= e(url()) ?>"><img src="assets/favicon.svg<?= $v ?>" alt=""><span>Fondak</span></a>
    <nav class="crumbs" aria-label="<?= e(t('nav.path')) ?>">
      <?= icon('chevron') ?><a href="<?= e(url()) ?>"><?= e($serverName) ?></a>
      <?php if (!empty($db)): ?><?= icon('chevron') ?><a href="<?= e($here()) ?>"><?= e($db) ?></a><?php endif ?>
      <?php if (!empty($table)): ?><?= icon('chevron') ?><span><?= e($schema) ?></span><?= icon('chevron') ?><strong><?= e($table) ?></strong><?php endif ?>
    </nav>
    <div class="top-actions">
      <?php if ($site !== null && $site['locked']): ?>
      <span class="site-fixed" title="<?= e(t('site.locked')) ?>"><?= icon('globe') ?><span><?= e($site['info']['name'] ?? $site['current']) ?></span><?= icon('lock') ?></span>
      <?php elseif ($site !== null): ?>
      <details class="site<?= $site['current'] ? '' : ' none' ?>">
        <summary title="<?= e(t('site.title')) ?>"><?= icon('globe') ?><span><?= e($site['current'] ? ($site['info']['name'] ?? $site['current']) : t('site.none')) ?></span></summary>
        <div class="pop">
          <form method="post" action="<?= e(url(['db' => $db, 'schema' => $schema ?? null, 'table' => $table ?? null, 'p' => $_GET['p'] ?? null])) ?>">
            <?= csrf_field() ?><input type="hidden" name="a" value="site">
            <label for="site-pick"><?= e(t('site.title')) ?></label>
            <?php if ($site['sites'] !== null): ?>
            <select id="site-pick" name="site" data-autosubmit>
              <option value=""><?= e(t('site.none')) ?></option>
              <?php foreach ($site['sites'] as $s): ?>
              <option value="<?= e($s['id']) ?>"<?= $s['id'] === $site['current'] ? ' selected' : '' ?>><?= e($s['name'] . ' (' . $s['slug'] . ')' . ($s['domains'] ? ' — ' . $s['domains'] : '')) ?></option>
              <?php endforeach ?>
            </select>
            <?php else: ?>
            <input id="site-pick" type="text" name="site" value="<?= e($site['current'] ?? '') ?>" placeholder="00000000-0000-0000-0000-000000000000" spellcheck="false" autocomplete="off">
            <p class="hint"><?= e(t('site.manual')) ?></p>
            <?php endif ?>
            <div class="row"><button class="btn small primary" type="submit"><?= e(t('site.apply')) ?></button></div>
          </form>
          <p class="hint"><?= e(t('site.explain')) ?></p>
        </div>
      </details>
      <?php endif ?>
      <?php if ($readOnly): ?><span class="badge warn" title="<?= e(t('readonly.explain')) ?>"><?= icon('lock') ?><?= e(t('readonly')) ?></span><?php endif ?>
      <button class="icon-btn" type="button" data-theme-toggle aria-label="<?= e(t('nav.theme')) ?>" title="<?= e(t('nav.theme')) ?>"><svg class="i t-auto" aria-hidden="true"><use href="assets/icons.svg<?= $v ?>#contrast"></use></svg><svg class="i t-light" aria-hidden="true"><use href="assets/icons.svg<?= $v ?>#sun"></use></svg><svg class="i t-dark" aria-hidden="true"><use href="assets/icons.svg<?= $v ?>#moon"></use></svg></button>
      <?php $other = I18n::lang() === 'it' ? 'en' : 'it'; ?>
      <a class="icon-btn lang" href="<?= e(url(array_merge(array_intersect_key($_GET, array_flip(['db', 'schema', 'table', 'p'])), ['lang' => $other]))) ?>" hreflang="<?= $other ?>" title="<?= e(I18n::LANGUAGES[$other]) ?>"><?= strtoupper($other) ?></a>
      <?php $who = ($login['label'] ?? '') !== '' ? $login['label'] : $login['user']; ?>
      <?php if ($who !== ''): ?><span class="who" title="<?= e($who) ?>"><?= e($who) ?></span><?php endif ?>
      <form method="post" action="<?= e(url()) ?>"><?= csrf_field() ?><input type="hidden" name="a" value="logout"><button class="icon-btn" type="submit" title="<?= e(t('nav.logout')) ?>" aria-label="<?= e(t('nav.logout')) ?>"><?= icon('logout') ?></button></form>
    </div>
  </header>

  <aside class="side" id="sidebar">
    <div class="side-head">
      <?php if (!empty($locked)): ?>
      <p class="db-fixed" title="<?= e(t('nav.locked')) ?>"><?= icon('database') ?><span><?= e($db) ?></span><?= icon('lock') ?></p>
      <?php else: ?>
      <form method="get" action="<?= e(url()) ?>">
        <label class="hidden" for="db-pick"><?= e(t('nav.database')) ?></label>
        <select id="db-pick" name="db" data-autosubmit>
          <option value=""><?= e(t('nav.all_databases')) ?></option>
          <?php foreach ($databases ?? [] as $d): ?>
          <option value="<?= e($d['name']) ?>"<?= ($db ?? '') === $d['name'] ? ' selected' : '' ?>><?= e($d['name']) ?></option>
          <?php endforeach ?>
        </select>
        <noscript><button class="btn small" type="submit"><?= e(t('nav.open')) ?></button></noscript>
      </form>
      <?php endif ?>
      <?php if (!empty($tree)): ?>
      <input type="search" placeholder="<?= e(t('nav.filter')) ?>" data-tree-filter aria-label="<?= e(t('nav.filter')) ?>">
      <?php endif ?>
    </div>
    <nav class="tree">
      <?php if (!empty($tree)):
          $open = count($tree) <= 3;
          foreach ($tree as $schemaName => $rels): ?>
      <details<?= $open || $schemaName === ($schema ?? null) || ($schemaName === 'public' && empty($schema)) ? ' open' : '' ?>>
        <summary><?= icon('schema') ?><span><?= e($schemaName) ?></span><span class="count"><?= count($rels) ?></span></summary>
        <?php if ($rels): ?>
        <ul>
          <?php foreach ($rels as $r): $kind = Catalog::KINDS[$r['kind']]; ?>
          <li><a class="<?= $schemaName === ($schema ?? null) && $r['name'] === ($table ?? null) ? 'on' : '' ?>" href="<?= e($here(['schema' => $schemaName, 'table' => $r['name']])) ?>" title="<?= e($r['comment'] ?? $r['name']) ?>"><?= icon($kind) ?><span><?= e($r['name']) ?></span></a></li>
          <?php endforeach ?>
        </ul>
        <?php else: ?>
        <div class="empty"><?= e(t('db.no_tables')) ?></div>
        <?php endif ?>
      </details>
      <?php endforeach; elseif (empty($db)): ?>
      <ul>
        <?php foreach ($databases ?? [] as $d): ?>
        <li><a href="<?= e(url(['db' => $d['name']])) ?>"><?= icon('database') ?><span><?= e($d['name']) ?></span></a></li>
        <?php endforeach ?>
      </ul>
      <?php endif ?>
    </nav>
  </aside>

  <main class="main" id="main">
    <?php foreach ($flashes as [$type, $message]): ?>
    <div class="note <?= e($type) ?>" role="status"><?= icon($type === 'ok' ? 'check' : 'alert') ?><div><?= e($message) ?></div></div>
    <?php endforeach ?>
    <?= $content ?>
    <p class="foot">Fondak <?= e(VERSION) ?> · <?= e(t('app.tagline')) ?></p>
  </main>
</div>
<dialog id="confirm">
  <form method="dialog">
    <p data-confirm-text></p>
    <div class="actions">
      <button class="btn" value="cancel" type="submit"><?= e(t('action.cancel')) ?></button>
      <button class="btn danger" value="ok" type="submit"><?= e(t('action.confirm')) ?></button>
    </div>
  </form>
</dialog>
</body>
<?php endif ?>
</html>
