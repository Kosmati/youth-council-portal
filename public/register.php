<?php
/**
 * public/register.php  --  Public self-registration
 * -----------------------------------------------------------------------------
 * Anyone can create an account, but it is ALWAYS created with the lowest role
 * ("member"). The role is hard-coded in the INSERT and never read from the form,
 * so nobody can register themselves as coordinator, board member or admin.
 * Higher roles are granted by an administrator in users.php.
 *
 * Switch ALLOW_REGISTRATION to false in includes/helpers.php to close this page.
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';
$pdo = require __DIR__ . '/../config/db.php';

if (is_logged_in()) {
    redirect('index.php');
}

$errors   = [];
$username = '';

if (ALLOW_REGISTRATION && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $errors[] = tr('err.session_expired');
    } else {
        if (preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username) !== 1) {
            $errors[] = tr('err.username_format');
        }
        if (strlen($password) < 10) {
            $errors[] = tr('err.password_short');
        }
        if ($password !== $confirm) {
            $errors[] = tr('err.password_mismatch');
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO users (username, password_hash, role) VALUES (:username, :hash, 'member')"
            );
            $stmt->execute([
                ':username' => $username,
                ':hash'     => password_hash($password, PASSWORD_DEFAULT),
            ]);
            flash_set('success', 'flash.registered');
            redirect('login.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {            // duplicate key: username is UNIQUE
                $errors[] = tr('err.username_taken');
            } else {
                throw $ex;
            }
        }
    }
}

$pageTitle  = tr('register.title');
$activePage = 'register';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1><?= t('register.title') ?></h1>
    <p><?= t('register.intro') ?></p>
</div>

<?php if (!ALLOW_REGISTRATION): ?>
    <div class="alert alert-warning" role="alert"><?= t('register.disabled') ?></div>
<?php else: ?>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error" role="alert"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form class="form-card form-narrow" method="post" action="register.php" novalidate data-validate>
        <?= csrf_field() ?>

        <div class="form-group">
            <label for="username"><?= t('field.username') ?></label>
            <input type="text" id="username" name="username" required maxlength="50" autocomplete="username"
                   data-label="<?= t('field.username') ?>" data-min="3" data-max="50"
                   value="<?= e($username) ?>">
            <div class="field-error" data-error-for="username"></div>
        </div>

        <div class="form-group">
            <label for="password"><?= t('field.password') ?></label>
            <input type="password" id="password" name="password" required autocomplete="new-password"
                   data-label="<?= t('field.password') ?>" data-min="10">
            <div class="hint"><?= t('hint.password') ?></div>
            <div class="field-error" data-error-for="password"></div>
        </div>

        <div class="form-group">
            <label for="password_confirm"><?= t('field.password_confirm') ?></label>
            <input type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password"
                   data-label="<?= t('field.password_confirm') ?>" data-min="10">
            <div class="field-error" data-error-for="password_confirm"></div>
        </div>

        <button type="submit" class="btn"><?= t('register.button') ?></button>

        <p class="hint" style="margin-top:1rem">
            <?= t('register.have_account') ?> <a href="login.php"><?= t('nav.login') ?></a>
        </p>
    </form>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
