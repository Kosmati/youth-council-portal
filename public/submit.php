<?php
/**
 * public/submit.php  --  Submit a new idea
 * -----------------------------------------------------------------------------
 * Permission: member or higher (member, coordinator, board, admin).
 * Flow: GET shows the form -> POST validates (CSRF + fields) -> INSERT -> redirect.
 * The author name is the signed-in username, so it cannot be spoofed.
 * Client-side validation (app.js) improves UX; this file is the real gatekeeper.
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';
$pdo = require __DIR__ . '/../config/db.php';
require_role($pdo, 'member');

$errors = [];
$values = [
    'title'       => '',
    'category'    => '',
    'language'    => current_lang(),     // sensible default: the language the visitor reads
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

        // Validate (mb_strlen counts characters, not bytes: important for Japanese/Chinese).
        $titleLen = mb_strlen($values['title']);
        $descLen  = mb_strlen($values['description']);

        if ($titleLen < 5 || $titleLen > 150) {
            $errors['title'] = tr('err.title');
        }
        if (!in_array($values['category'], CATEGORIES, true)) {
            $errors['category'] = tr('err.category');
        }
        if (!array_key_exists($values['language'], INITIATIVE_LANGUAGES)) {
            $errors['language'] = tr('err.language');
        }
        if ($descLen < 20) {
            $errors['description'] = tr('err.description_min');
        } elseif ($descLen > 5000) {
            $errors['description'] = tr('err.description_max');
        }

        // No validation errors -> save the idea with a prepared statement (no SQL injection possible).
        if (!$errors) {
            $stmt = $pdo->prepare(
                "INSERT INTO initiatives (title, category, description, author_name, language, type, status)
                 VALUES (:title, :category, :description, :author_name, :language, 'idea', 'submitted')"
            );
            $stmt->execute([
                ':title'       => $values['title'],
                ':category'    => $values['category'],
                ':description' => $values['description'],
                ':author_name' => $_SESSION['username'],
                ':language'    => $values['language'],
            ]);

            redirect('index.php?submitted=1');   // Post/Redirect/Get
        }
    }
}

$pageTitle  = tr('submit.title');
$activePage = 'submit';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1><?= t('submit.title') ?></h1>
    <p><?= t('submit.intro') ?></p>
</div>

<?php if (isset($errors['form'])): ?>
    <div class="alert alert-error" role="alert"><?= e($errors['form']) ?></div>
<?php endif; ?>

<!-- The form. data-validate turns on client-side checks in app.js; csrf_field() adds the hidden CSRF token. -->
<form class="form-card" method="post" action="submit.php" novalidate data-validate>
    <?= csrf_field() ?>
    <p class="hint"><?= t('submit.posting_as', ['user' => $_SESSION['username']]) ?></p>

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
        <label for="description"><?= t('field.description') ?></label>
        <textarea id="description" name="description" required maxlength="5000"
                  data-label="<?= t('field.description') ?>" data-min="20" data-max="5000"><?= e($values['description']) ?></textarea>
        <div class="hint"><?= t('hint.description') ?></div>
        <div class="field-error" data-error-for="description"><?= e($errors['description'] ?? '') ?></div>
    </div>

    <button type="submit" class="btn"><?= t('submit.button') ?></button>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>
