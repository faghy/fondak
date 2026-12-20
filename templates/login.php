<?php namespace Fondak; defined('FONDAK') || exit; ?>
<main class="login">
  <div class="login-brand">
    <img src="assets/favicon.svg?v=<?= VERSION ?>" alt="">
    <strong>Fondak</strong>
    <span><?= e(t('app.tagline')) ?></span>
  </div>
  <div class="card">
    <?php if ($error): ?><div class="note error" role="alert"><?= icon('alert') ?><div><?= e($error) ?></div></div><?php endif ?>
    <form method="post" action="<?= e($action) ?>" autocomplete="on">
      <?= csrf_field() ?><input type="hidden" name="a" value="login">
      <?php if (count($servers) > 1): ?>
      <div class="field">
        <label for="server"><?= e(t('login.server')) ?></label>
        <select id="server" name="server">
          <?php foreach ($servers as $i => $name): ?><option value="<?= $i ?>"><?= e($name) ?></option><?php endforeach ?>
        </select>
      </div>
      <?php endif ?>
      <div class="field">
        <label for="user"><?= e(t('login.user')) ?></label>
        <input id="user" type="text" name="user" required autocomplete="username" autocapitalize="off" spellcheck="false" autofocus>
      </div>
      <div class="field">
        <label for="password"><?= e(t('login.password')) ?></label>
        <input id="password" type="password" name="password" required autocomplete="current-password">
      </div>
      <label class="check"><input type="checkbox" name="read_only" value="1"> <?= e(t('login.read_only')) ?></label>
      <button class="btn primary" type="submit"><?= e(t('login.submit')) ?></button>
    </form>
  </div>
  <div class="login-foot">
    <button class="icon-btn" type="button" data-theme-toggle aria-label="<?= e(t('nav.theme')) ?>"><svg class="i t-auto" aria-hidden="true"><use href="assets/icons.svg?v=<?= VERSION ?>#contrast"></use></svg><svg class="i t-light" aria-hidden="true"><use href="assets/icons.svg?v=<?= VERSION ?>#sun"></use></svg><svg class="i t-dark" aria-hidden="true"><use href="assets/icons.svg?v=<?= VERSION ?>#moon"></use></svg></button>
    <?php foreach (I18n::LANGUAGES as $code => $name): if ($code !== I18n::lang()): ?>
    <a class="icon-btn lang" href="<?= e(url(array_intersect_key($_GET, array_flip(['db', 'schema', 'table', 'p', 'site'])) + ['lang' => $code])) ?>" hreflang="<?= $code ?>"><?= e($name) ?></a>
    <?php endif; endforeach ?>
  </div>
</main>
