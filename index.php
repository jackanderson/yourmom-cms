<?php require __DIR__ . '/cms.php'; ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($cms->config['site']['name'] ?? 'Your Mom CMS') ?></title>
  <link rel="stylesheet" href="<?= h($cms->script_path) ?>/site.css">
  <script defer src="<?= h($cms->script_path) ?>/site.js"></script>
</head>
<body data-base="<?= h($cms->script_path) ?>" data-csrf="<?= h($_SESSION['csrf']) ?>" data-authenticated="<?= $cms->isAuthed ? '1' : '0' ?>" data-username="<?= h($cms->username) ?>">
<div id="custom-doc">
  <div id="hd"></div>
  <main id="bd">
    <?php $cms->echoMenu(); ?>
    <?php if ($cms->currentSection === 'thoughts'): ?>
      <div id="welcome"><img src="<?= h($cms->script_path) ?>/img/me.jpg" alt="Portrait"><?= h($cms->config['site']['welcome_text'] ?? '') ?></div>
    <?php endif; ?>
    <?php $cms->echoSectionList(); ?>
  </main>
  <footer id="ft"><hr><?= date('Y') ?> <?= h($cms->config['site']['author'] ?? 'Jack Anderson') ?> | Your Mom CMS | <a href="<?= h($cms->script_path) ?>/admin">Admin</a></footer>
</div>
<dialog id="captchaUsernameDialog">
  <form id="authForm">
    <h2>Comment authentication</h2>
    <p>Enter your name and the characters shown below.</p>
    <label>Name <input name="username" maxlength="80" required autocomplete="nickname"></label>
    <input type="hidden" name="challenge">
    <button type="button" id="newCaptcha">New image</button>
    <img id="captchaimg" alt="CAPTCHA challenge">
    <label>Characters <input name="captcha" maxlength="16" required autocomplete="off" autocapitalize="none" spellcheck="false"></label>
    <p class="error" role="status"></p>
    <button type="submit">Continue</button><button type="button" id="cancelAuth">Cancel</button>
  </form>
</dialog>
</body>
</html>
