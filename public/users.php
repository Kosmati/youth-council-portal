<?php
/**
 * public/users.php  --  Account management
 * -----------------------------------------------------------------------------
 * Permission: admin ONLY. This is the one capability the board does not have.
 * Actions (POST + CSRF, then redirect):
 *   create : new account with any role
 *   role   : change an existing account's role
 *   delete : remove an account
 *
 * Lock-out protection: an administrator cannot change or delete their own
 * account here, so the system can never be left without a working admin by
 * a single careless click.
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';
$pdo = require __DIR__ . '/../config/db.php';
require_role($pdo, 'admin');

$selfId = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        flash_set('error', 'err.invalid_token');
        redirect('users.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    // ----- create ----------------------------------------------------------
    if ($action === 'create') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role     = (string) ($_POST['role'] ?? '');

        if (preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username) !== 1) {
            flash_set('error', 'err.username_format');
        } elseif (strlen($password) < 10) {
            flash_set('error', 'err.password_short');
        } elseif (!array_key_exists($role, ROLE_LEVELS)) {
            flash_set('error', 'err.invalid_role');
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (username, password_hash, role) VALUES (:username, :hash, :role)'
                );
                $stmt->execute([
                    ':username' => $username,
                    ':hash'     => password_hash($password, PASSWORD_DEFAULT),
                    ':role'     => $role,
                ]);
                flash_set('success', 'flash.user_created', ['user' => $username]);
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    flash_set('error', 'err.username_taken');
                } else {
                    throw $ex;
                }
            }
        }

    // ----- change role / delete -------------------------------------------
    } elseif ($action === 'role' || $action === 'delete') {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($id === false || $id === null) {
            flash_set('error', 'err.invalid_id');
        } elseif ($id === $selfId) {
            flash_set('error', 'err.self_modify');
        } else {
            $find = $pdo->prepare('SELECT username FROM users WHERE id = :id');
            $find->execute([':id' => $id]);
            $target = $find->fetch();

            if (!$target) {
                flash_set('error', 'err.user_not_found');
            } elseif ($action === 'delete') {
                // The user's vote rows disappear with the account (ON DELETE CASCADE),
                // so take their votes off the public counters first, in one transaction.
                $pdo->beginTransaction();
                $pdo->prepare(
                    'UPDATE initiatives
                        SET votes_count = GREATEST(votes_count - 1, 0)
                      WHERE id IN (SELECT initiative_id FROM votes WHERE user_id = :id)'
                )->execute([':id' => $id]);
                $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $id]);
                $pdo->commit();
                flash_set('success', 'flash.user_deleted', ['user' => $target['username']]);
            } else {
                $role = (string) ($_POST['role'] ?? '');
                if (!array_key_exists($role, ROLE_LEVELS)) {
                    flash_set('error', 'err.invalid_role');
                } else {
                    $upd = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                    $upd->execute([':role' => $role, ':id' => $id]);
                    flash_set('success', 'flash.user_updated', ['user' => $target['username']]);
                }
            }
        }
    } else {
        flash_set('error', 'err.unknown_action');
    }

    redirect('users.php');     // Post/Redirect/Get
}

// Load all accounts (never select password_hash for display).
$stmt = $pdo->prepare('SELECT id, username, role, created_at FROM users ORDER BY created_at DESC, id DESC');
$stmt->execute();
$users = $stmt->fetchAll();

$pageTitle  = tr('users.title');
$activePage = 'users';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1><?= t('users.title') ?></h1>
    <p><?= t('users.intro') ?></p>
</div>

<!-- Role overview -->
<section class="panel">
    <h2><?= t('users.roles_heading') ?></h2>
    <ul class="role-list">
        <?php foreach (array_keys(ROLE_LEVELS) as $r): ?>
            <li><span class="badge badge-role-<?= e($r) ?>"><?= e(role_label($r)) ?></span>
                <?= e(tr('role.desc.' . $r)) ?></li>
        <?php endforeach; ?>
    </ul>
</section>

<!-- Create account -->
<section class="panel">
    <h2><?= t('users.create_heading') ?></h2>
    <form method="post" action="users.php" class="create-user-form" novalidate data-validate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">

        <div class="form-group">
            <label for="new-username"><?= t('field.username') ?></label>
            <input type="text" id="new-username" name="username" required maxlength="50" autocomplete="off"
                   data-label="<?= t('field.username') ?>" data-min="3" data-max="50">
            <div class="field-error" data-error-for="username"></div>
        </div>
        <div class="form-group">
            <label for="new-password"><?= t('field.password') ?></label>
            <input type="password" id="new-password" name="password" required autocomplete="new-password"
                   data-label="<?= t('field.password') ?>" data-min="10">
            <div class="field-error" data-error-for="password"></div>
        </div>
        <div class="form-group">
            <label for="new-role"><?= t('field.role') ?></label>
            <select id="new-role" name="role">
                <?php foreach (array_keys(ROLE_LEVELS) as $r): ?>
                    <option value="<?= e($r) ?>"><?= e(role_label($r)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <button type="submit" class="btn"><?= t('users.create_button') ?></button>
        </div>
    </form>
</section>

<!-- Existing accounts -->
<section class="panel">
    <h2><?= t('users.list_heading') ?></h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th><?= t('users.col_username') ?></th>
                    <th><?= t('users.col_role') ?></th>
                    <th><?= t('users.col_created') ?></th>
                    <th><?= t('users.col_actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <?php $uid = (int) $u['id']; $isSelf = ($uid === $selfId); ?>
                <tr>
                    <td>
                        <?= e($u['username']) ?>
                        <?php if ($isSelf): ?><span class="hint"><?= t('users.you') ?></span><?php endif; ?>
                    </td>
                    <td><span class="badge badge-role-<?= e($u['role']) ?>"><?= e(role_label($u['role'])) ?></span></td>
                    <td><?= e(date('Y-m-d', strtotime($u['created_at']))) ?></td>
                    <td>
                        <?php if (!$isSelf): ?>
                            <div class="row-actions">
                                <form class="inline-form" method="post" action="users.php">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="role">
                                    <input type="hidden" name="id" value="<?= $uid ?>">
                                    <select name="role" aria-label="<?= t('field.role') ?>">
                                        <?php foreach (array_keys(ROLE_LEVELS) as $r): ?>
                                            <option value="<?= e($r) ?>" <?= $r === $u['role'] ? 'selected' : '' ?>><?= e(role_label($r)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-secondary btn-sm"><?= t('admin.save') ?></button>
                                </form>
                                <form class="inline-form" method="post" action="users.php"
                                      data-confirm="<?= t('users.confirm_delete', ['user' => $u['username']]) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $uid ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><?= t('admin.delete') ?></button>
                                </form>
                            </div>
                        <?php else: ?>
                            &mdash;
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
