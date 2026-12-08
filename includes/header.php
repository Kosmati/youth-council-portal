<?php
/**
 * includes/header.php
 * Shared page header, navigation (depends on the user's role) and language switcher.
 * Expects (optional) variables set by the including page:
 *   $pageTitle  - string (already translated), used in <title>
 *   $activePage - string: board | submit | project | admin | users | login | register
 *
 * @author Mateusz Kostrzeński
 */
$pageTitle  = $pageTitle  ?? tr('brand.title');
$activePage = $activePage ?? '';
$flash      = flash_get();   // consumed here, so every page shows redirect notices
?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- CSRF token for JavaScript: app.js reads it and sends it to vote.php in a header. -->
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> | <?= t('brand.title') ?></title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="index.php">
            <span class="brand-mark" aria-hidden="true">YC</span>
            <span class="brand-text"><?= t('brand.title') ?> <small><?= t('brand.subtitle') ?></small></span>
        </a>

        <!-- Main navigation. Each link is shown only if the signed-in role is allowed to open that page -->
        <!-- (the server checks the role again on the page itself, so hiding a link is only convenience). -->
        <nav class="main-nav" aria-label="<?= t('nav.main') ?>">
            <a href="index.php" class="<?= $activePage === 'board' ? 'active' : '' ?>"><?= t('nav.board') ?></a>

            <!-- member+  : submit an idea -->
            <?php if (has_role('member')): ?>
                <a href="submit.php" class="<?= $activePage === 'submit' ? 'active' : '' ?>"><?= t('nav.submit') ?></a>
            <?php endif; ?>
            <!-- coordinator+ : add a project -->
            <?php if (has_role('coordinator')): ?>
                <a href="project_new.php" class="<?= $activePage === 'project' ? 'active' : '' ?>"><?= t('nav.project_new') ?></a>
            <?php endif; ?>
            <!-- board+ : council panel (review initiatives) -->
            <?php if (has_role('board')): ?>
                <a href="admin.php" class="<?= $activePage === 'admin' ? 'active' : '' ?>"><?= t('nav.panel') ?></a>
            <?php endif; ?>
            <!-- admin : account management -->
            <?php if (has_role('admin')): ?>
                <a href="users.php" class="<?= $activePage === 'users' ? 'active' : '' ?>"><?= t('nav.users') ?></a>
            <?php endif; ?>

            <!-- Signed in -> logout link; guests -> login and (optionally) register links -->
            <?php if (is_logged_in()): ?>
                <a href="logout.php"><?= t('nav.logout', ['user' => $_SESSION['username'] ?? '']) ?></a>
            <?php else: ?>
                <a href="login.php" class="<?= $activePage === 'login' ? 'active' : '' ?>"><?= t('nav.login') ?></a>
                <?php if (ALLOW_REGISTRATION): ?>
                    <a href="register.php" class="<?= $activePage === 'register' ? 'active' : '' ?>"><?= t('nav.register') ?></a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>

        <!-- Interface language switcher (handled by lang.php) -->
        <div class="lang-switch" role="group" aria-label="<?= t('lang.switch') ?>">
            <?php foreach (UI_LANGUAGES as $code => $name): ?>
                <a href="lang.php?lang=<?= e($code) ?>" lang="<?= e($code) ?>" hreflang="<?= e($code) ?>"
                   class="<?= $code === current_lang() ? 'active' : '' ?>"
                   <?= $code === current_lang() ? 'aria-current="true"' : '' ?>><?= e($name) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</header>
<main class="container">
<!-- One-time notice (success / error) saved by the previous page before a redirect -->
<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>" role="status">
        <?= t($flash['key'], $flash['vars']) ?>
    </div>
<?php endif; ?>
