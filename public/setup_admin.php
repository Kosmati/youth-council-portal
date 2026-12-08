<?php
/**
 * public/setup_admin.php  --  ONE-TIME helper to create the first admin account
 * -----------------------------------------------------------------------------
 * !!! DELETE THIS FILE IMMEDIATELY AFTER USE !!!
 *
 * Safety net: the script refuses to run once any user exists in the database,
 * so a forgotten copy on a server cannot be used to add a rogue admin.
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';
$pdo = require __DIR__ . '/../config/db.php';

$errors  = [];
$created = false;
$username = '';

// Safety check: if any account exists, the script is disabled (so a forgotten copy cannot add a rogue admin).
$countStmt = $pdo->prepare('SELECT COUNT(*) FROM users');
$countStmt->execute();
$alreadySetUp = (int) $countStmt->fetchColumn() > 0;

if (!$alreadySetUp && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['password_confirm'] ?? '');

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please reload the page.';
    }
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
        $errors[] = 'Username must be 3-50 characters: letters, digits, dot, dash or underscore.';
    }
    if (strlen($password) < 10) {
        $errors[] = 'Password must be at least 10 characters long.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            "INSERT INTO users (username, password_hash, role) VALUES (:username, :hash, 'admin')"
        );
        $stmt->execute([
            ':username' => $username,
            ':hash'     => password_hash($password, PASSWORD_DEFAULT),   // salted + adaptive hash
        ]);
        $created = true;
    }
}

$pageTitle  = 'Admin Setup';
$activePage = '';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Initial Admin Setup</h1>
</div>

<div class="alert alert-warning" role="alert">
    <strong>Security warning:</strong> delete <code>public/setup_admin.php</code> as soon as you have created your account.
</div>

<?php if ($created): ?>
    <div class="alert alert-success" role="status">
        Admin account <strong><?= e($username) ?></strong> created.
        Now <strong>delete this file</strong>, then <a href="login.php">sign in</a>.
    </div>

<?php elseif ($alreadySetUp): ?>
    <div class="alert alert-error" role="alert">
        An account already exists, so setup is disabled. Please delete this file from the server.
    </div>

<?php else: ?>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error" role="alert"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form class="form-card" method="post" action="setup_admin.php" style="max-width:420px">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="username">Admin username</label>
            <input type="text" id="username" name="username" required maxlength="50"
                   autocomplete="username" value="<?= e($username) ?>">
        </div>
        <div class="form-group">
            <label for="password">Password (min. 10 characters)</label>
            <input type="password" id="password" name="password" required autocomplete="new-password">
        </div>
        <div class="form-group">
            <label for="password_confirm">Confirm password</label>
            <input type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password">
        </div>
        <button type="submit" class="btn">Create admin account</button>
    </form>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
