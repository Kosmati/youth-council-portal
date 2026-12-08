<?php
/**
 * public/admin.php  --  Council panel (initiative review)
 * -----------------------------------------------------------------------------
 * Permission: board or higher (board, admin).
 * Actions (all POST + CSRF protected, followed by a redirect):
 *   action=update : change status and write/update the official council comment
 *   action=delete : permanently remove an initiative (e.g. spam)
 * Account management is NOT here; it is administrator-only (users.php).
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';
$pdo = require __DIR__ . '/../config/db.php';
require_role($pdo, 'board');

// ---------------------------------------------------------------------------
// Handle POST actions
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        flash_set('error', 'err.invalid_token');
        redirect('admin.php');
    }

    // Which button was pressed: 'update' (status + comment) or 'delete'. The ID is validated as a positive integer.
    $action = (string) ($_POST['action'] ?? '');
    $id     = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($id === false || $id === null) {
        flash_set('error', 'err.invalid_id');
        redirect('admin.php');
    }

    // UPDATE: status must be one of the allowed values; an empty comment box clears the public comment.
    if ($action === 'update') {
        $status  = (string) ($_POST['status'] ?? '');
        $comment = trim((string) ($_POST['council_comment'] ?? ''));

        if (!in_array($status, STATUSES, true)) {
            flash_set('error', 'err.status');
        } elseif (mb_strlen($comment) > 2000) {
            flash_set('error', 'err.comment_long');
        } else {
            $stmt = $pdo->prepare(
                'UPDATE initiatives
                    SET status = :status, council_comment = :comment
                  WHERE id = :id'
            );
            $stmt->execute([
                ':status'  => $status,
                ':comment' => $comment === '' ? null : $comment,   // empty box clears the comment
                ':id'      => $id,
            ]);
            flash_set('success', 'flash.updated', ['id' => $id]);
        }
    // DELETE: also removes the initiative's vote rows automatically (ON DELETE CASCADE in the database).
    } elseif ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM initiatives WHERE id = :id');
        $stmt->execute([':id' => $id]);
        flash_set('success', 'flash.deleted', ['id' => $id]);
    } else {
        flash_set('error', 'err.unknown_action');
    }

    redirect('admin.php');     // Post/Redirect/Get
}

// ---------------------------------------------------------------------------
// Load data for display
// ---------------------------------------------------------------------------
$stmt = $pdo->prepare(
    'SELECT id, title, category, description, author_name, language, type, status,
            council_comment, votes_count, created_at
       FROM initiatives
      ORDER BY (status = \'submitted\') DESC, created_at DESC, id DESC'   // new items first
);
$stmt->execute();
$initiatives = $stmt->fetchAll();

$pageTitle  = tr('admin.title');
$activePage = 'admin';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1><?= t('admin.title') ?></h1>
    <p><?= t('admin.intro', ['user' => $_SESSION['username'], 'role' => role_label($_SESSION['role'])]) ?></p>
</div>

<?php if (!$initiatives): ?>
    <div class="empty-state"><p><?= t('admin.empty') ?></p></div>
<?php endif; ?>

<!-- One block per initiative. Update and delete are two separate forms, each with its own CSRF token. -->
<section class="admin-list">
    <?php foreach ($initiatives as $item): ?>
        <?php $iid = (int) $item['id']; ?>
        <article class="admin-item">
            <div class="admin-item-head">
                <div>
                    <h3 lang="<?= e($item['language']) ?>">#<?= $iid ?> &middot; <?= e($item['title']) ?></h3>
                    <div class="card-meta">
                        <?= e(category_label($item['category'])) ?> &middot;
                        <?= e(tr('type.' . $item['type'])) ?> &middot;
                        <span lang="<?= e($item['language']) ?>">🌐 <?= e(INITIATIVE_LANGUAGES[$item['language']] ?? $item['language']) ?></span> &middot;
                        <?= e($item['author_name']) ?> &middot;
                        <?= e(date('Y-m-d', strtotime($item['created_at']))) ?> &middot;
                        <?= t('admin.votes', ['n' => (int) $item['votes_count']]) ?>
                    </div>
                </div>
                <span class="badge badge-<?= e($item['status']) ?>"><?= e(status_label($item['status'])) ?></span>
            </div>

            <p class="admin-desc" lang="<?= e($item['language']) ?>"><?= e($item['description']) ?></p>

            <!-- Update form -->
            <form method="post" action="admin.php" id="update-form-<?= $iid ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= $iid ?>">

                <div class="admin-form">
                    <div class="form-group">
                        <label for="status-<?= $iid ?>"><?= t('field.status') ?></label>
                        <select id="status-<?= $iid ?>" name="status">
                            <?php foreach (STATUSES as $value): ?>
                                <option value="<?= e($value) ?>" <?= $value === $item['status'] ? 'selected' : '' ?>><?= e(status_label($value)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="comment-<?= $iid ?>"><?= t('admin.comment_label') ?></label>
                        <textarea id="comment-<?= $iid ?>" name="council_comment" lang="<?= e($item['language']) ?>"
                                  style="min-height:80px" maxlength="2000"><?= e($item['council_comment'] ?? '') ?></textarea>
                    </div>
                </div>
            </form>

            <div class="admin-actions">
                <!-- Linked to the update form above through the "form" attribute -->
                <button type="submit" class="btn" form="update-form-<?= $iid ?>"><?= t('admin.save') ?></button>

                <!-- Delete form (separate form; JS shows a confirmation prompt) -->
                <form class="inline-form" method="post" action="admin.php"
                      data-confirm="<?= t('admin.confirm_delete', ['id' => $iid]) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= $iid ?>">
                    <button type="submit" class="btn btn-danger"><?= t('admin.delete') ?></button>
                </form>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
