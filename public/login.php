<?php
/**
 * public/login.php  --  Sign in (member, coordinator, board or admin)
 * -----------------------------------------------------------------------------
 * Security measures:
 *  - CSRF token on the form
 *  - password_verify() against a bcrypt/argon2 hash
 *  - session_regenerate_id() after login (prevents session fixation)
 *  - identical error message for unknown user / wrong password (no user enumeration)
 *  - a hash operation is performed even for unknown users (evens out response timing)
 *  - simple brute-force throttle: 5 failures => 60 second lockout per session
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';
$pdo = require __DIR__ . '/../config/db.php';

/** Where each role lands after signing in. */
function home_for_role(string $role): string
{
    return role_level($role) >= role_level('board') ? 'admin.php' : 'index.php';
}

// Already signed in? No need to see the login form - send the user to their home page.
if (is_logged_in()) {
    redirect(home_for_role((string) ($_SESSION['role'] ?? '')));
}

const MAX_ATTEMPTS = 5;
const LOCKOUT_SECS = 60;

$error    = '';
$username = '';

$_SESSION['login_attempts']     = $_SESSION['login_attempts'] ?? 0;
$_SESSION['login_locked_until'] = $_SESSION['login_locked_until'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = tr('err.session_expired');
    } elseif ($_SESSION['login_locked_until'] > time()) {
        $error = tr('err.locked', ['s' => $_SESSION['login_locked_until'] - time()]);
    } else {
        // Look the user up by username (prepared statement). The password itself is never stored, only its hash.
        $stmt = $pdo->prepare('SELECT id, username, password_hash, role FROM users WHERE username = :username LIMIT 1');
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch();

        // Always run a hash operation, even for unknown users, to keep timing similar.
        $hashToCheck = $user['password_hash'] ?? password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $passwordOk  = password_verify($password, $hashToCheck);

        if ($user && $passwordOk) {
            session_regenerate_id(true);                 // new session ID after privilege change
            $_SESSION['user_id']  = (int) $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role']     = $user['role'];
            $_SESSION['login_attempts']     = 0;
            $_SESSION['login_locked_until'] = 0;

            // Upgrade the stored hash transparently if PHP's defaults have improved.
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                $upd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                $upd->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => $user['id']]);
            }

            redirect(home_for_role($user['role']));
        }

        // Wrong credentials: count the failure. After MAX_ATTEMPTS the session is locked for LOCKOUT_SECS seconds.
        $_SESSION['login_attempts']++;
        if ($_SESSION['login_attempts'] >= MAX_ATTEMPTS) {
            $_SESSION['login_locked_until'] = time() + LOCKOUT_SECS;
            $_SESSION['login_attempts'] = 0;
        }
        $error = tr('err.invalid_credentials');
    }
}

$pageTitle  = tr('login.title');
$activePage = 'login';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1><?= t('login.title') ?></h1>
    <p><?= t('login.intro') ?></p>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form class="form-card form-narrow" method="post" action="login.php" novalidate data-validate>
    <?= csrf_field() ?>

    <div class="form-group">
        <label for="username"><?= t('field.username') ?></label>
        <input type="text" id="username" name="username" required autocomplete="username"
               data-label="<?= t('field.username') ?>" maxlength="50" value="<?= e($username) ?>">
        <div class="field-error" data-error-for="username"></div>
    </div>

    <div class="form-group">
        <label for="password"><?= t('field.password') ?></label>
        <input type="password" id="password" name="password" required autocomplete="current-password"
               data-label="<?= t('field.password') ?>">
        <div class="field-error" data-error-for="password"></div>
    </div>

    <button type="submit" class="btn"><?= t('login.button') ?></button>

    <?php if (ALLOW_REGISTRATION): ?>
        <p class="hint" style="margin-top:1rem">
            <?= t('login.no_account') ?> <a href="register.php"><?= t('nav.register') ?></a>
        </p>
    <?php endif; ?>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>
