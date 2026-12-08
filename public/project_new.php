<?php
/**
 * public/project_new.php  --  Add a project directly to the board
 * -----------------------------------------------------------------------------
 * Permission: coordinator or higher (coordinator, board, admin).
 * Unlike an idea (which starts as "submitted" and waits for review), a project
 * is published immediately with a status chosen by the coordinator.
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';
$pdo = require __DIR__ . '/../config/db.php';
require_role($pdo, 'coordinator');

$errors = [];
$values = [
    'title'       => '',
    'category'    => '',
    'language'    => current_lang(),
    'author_name' => $_SESSION['username'],
    'status'      => 'approved',
    'description' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $errors['form'] = tr('err.session_expired');
    } else {
        // Read every expected field from the POST body and trim spaces; unknown fields are ignored.
        foreach ($values as $field => $_) {
            $values[$field] = trim((string) ($_POST[$field] ?? ''));
        }

        // Validation. mb_strlen counts characters (not bytes), which matters for Japanese / Chinese text.
        $titleLen  = mb_strlen($values['title']);
        $authorLen = mb_strlen($values['author_name']);
        $descLen   = mb_strlen($values['description']);

        if ($titleLen < 5 || $titleLen > 150) {
            $errors['title'] = tr('err.title');
        }
        if (!in_array($values['category'], CATEGORIES, true)) {
            $errors['category'] = tr('err.category');
        }
        if (!array_key_exists($values['language'], INITIATIVE_LANGUAGES)) {
            $errors['language'] = tr('err.language');
        }
        if ($authorLen < 2 || $authorLen > 100) {
            $errors['author_name'] = tr('err.author');
        }
        if (!in_array($values['status'], PROJECT_STATUSES, true)) {
            $errors['status'] = tr('err.status');
        }
        if ($descLen < 20) {
            $errors['description'] = tr('err.description_min');
        } elseif ($descLen > 5000) {
            $errors['description'] = tr('err.description_max');
        }

        // No errors -> publish the project immediately (type 'project') with the status chosen by the coordinator.
        if (!$errors) {
            $stmt = $pdo->prepare(
                "INSERT INTO initiatives (title, category, description, author_name, language, type, status)
                 VALUES (:title, :category, :description, :author_name, :language, 'project', :status)"
            );
            $stmt->execute([
                ':title'       => $values['title'],
                ':category'    => $values['category'],
                ':description' => $values['description'],
                ':author_name' => $values['author_name'],
                ':language'    => $values['language'],
                ':status'      => $values['status'],
            ]);

            redirect('index.php?project=1');
        }
    }
}

$pageTitle  = tr('project.title');
$activePage = 'project';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1><?= t('project.title') ?></h1>
    <p><?= t('project.intro') ?></p>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-error" role="alert"><?= e($errors['form']) ?></div>
<?php endif; ?>

<!-- The form. data-validate turns on client-side checks in app.js; csrf_field() adds the hidden CSRF token. -->
<form class="form-card" method="post" action="project_new.php" novalidate data-validate>
    <?= csrf_field() ?>

    <div class="form-group">
        <label for="title"><?= t('field.title') ?></label>
        <input type="text" id="title" name="title" maxlength="150" required
               data-label="<?= t('field.title') ?>" data-min="5" data-max="150"
               value="<?= e($values['title']) ?>">
        <div class="field-error" data-error-for="title"><?= e($errors['title'] ?? '') ?></div>
    </div>

    <div class="form-group">
        <label for="category"><?= t('field.category') ?></label>
        <select id="category" name="category" required data-label="<?= t('field.category') ?>">
            <option value=""><?= t('field.select_category') ?></option>
            <?php foreach (CATEGORIES as $cat): ?>
                <option value="<?= e($cat) ?>" <?= $cat === $values['category'] ? 'selected' : '' ?>><?= e(category_label($cat)) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="field-error" data-error-for="category"><?= e($errors['category'] ?? '') ?></div>
    </div>

    <div class="form-group">
        <label for="language"><?= t('field.language') ?></label>
        <select id="language" name="language" required data-label="<?= t('field.language') ?>">
            <?php foreach (INITIATIVE_LANGUAGES as $code => $name): ?>
                <option value="<?= e($code) ?>" lang="<?= e($code) ?>" <?= $code === $values['language'] ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="hint"><?= t('hint.language') ?></div>
        <div class="field-error" data-error-for="language"><?= e($errors['language'] ?? '') ?></div>
    </div>

    <div class="form-group">
        <label for="author_name"><?= t('field.author') ?></label>
        <input type="text" id="author_name" name="author_name" maxlength="100" required
               data-label="<?= t('field.author') ?>" data-min="2" data-max="100"
               value="<?= e($values['author_name']) ?>">
        <div class="field-error" data-error-for="author_name"><?= e($errors['author_name'] ?? '') ?></div>
    </div>

    <div class="form-group">
        <label for="status"><?= t('field.status') ?></label>
        <select id="status" name="status" required data-label="<?= t('field.status') ?>">
            <?php foreach (PROJECT_STATUSES as $st): ?>
                <option value="<?= e($st) ?>" <?= $st === $values['status'] ? 'selected' : '' ?>><?= e(status_label($st)) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="field-error" data-error-for="status"><?= e($errors['status'] ?? '') ?></div>
    </div>

    <div class="form-group">
        <label for="description"><?= t('field.description') ?></label>
        <textarea id="description" name="description" required maxlength="5000"
                  data-label="<?= t('field.description') ?>" data-min="20" data-max="5000"><?= e($values['description']) ?></textarea>
        <div class="hint"><?= t('hint.description') ?></div>
        <div class="field-error" data-error-for="description"><?= e($errors['description'] ?? '') ?></div>
    </div>

    <button type="submit" class="btn"><?= t('project.button') ?></button>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>
