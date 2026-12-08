<?php
/**
 * public/index.php  --  Public initiative board
 * -----------------------------------------------------------------------------
 *  - Summary counters calculated live in SQL
 *  - Filter bar: instant JS filtering (app.js) + server-side GET fallback
 *  - Initiative cards: type, language label, status badge, council comment, upvote
 *  - Interface text follows the visitor's language; each initiative keeps the
 *    language it was written in (shown as a label and set via the lang attribute).
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';
$pdo = require __DIR__ . '/../config/db.php';

// ---------------------------------------------------------------------------
// 1. Summary counters (single aggregate query)
// ---------------------------------------------------------------------------
$statsStmt = $pdo->prepare(
    "SELECT COUNT(*)                                             AS total,
            COALESCE(SUM(status IN ('approved','completed')), 0) AS approved_completed,
            COALESCE(SUM(votes_count), 0)                        AS total_votes
       FROM initiatives"
);
$statsStmt->execute();
$stats = $statsStmt->fetch();

// ---------------------------------------------------------------------------
// 2. Server-side filtering (fallback for users without JavaScript)
// ---------------------------------------------------------------------------
$filterCategory = trim((string) ($_GET['category'] ?? ''));
$filterStatus   = trim((string) ($_GET['status'] ?? ''));
$filterLanguage = trim((string) ($_GET['language'] ?? ''));
$filterKeyword  = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);

// Whitelist: ignore unknown values instead of passing them to SQL.
if (!in_array($filterCategory, CATEGORIES, true))        { $filterCategory = ''; }
if (!in_array($filterStatus, STATUSES, true))            { $filterStatus = ''; }
if (!array_key_exists($filterLanguage, INITIATIVE_LANGUAGES)) { $filterLanguage = ''; }

$where  = [];
$params = [];

if ($filterCategory !== '') {
    $where[] = 'category = :category';
    $params[':category'] = $filterCategory;
}
if ($filterStatus !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $filterStatus;
}
if ($filterLanguage !== '') {
    $where[] = 'language = :language';
    $params[':language'] = $filterLanguage;
}
if ($filterKeyword !== '') {
    // Escape LIKE wildcards typed by the user so they are matched literally.
    $like = '%' . addcslashes($filterKeyword, '%_\\') . '%';
    $where[] = '(title LIKE :kw_title OR description LIKE :kw_desc)';
    $params[':kw_title'] = $like;
    $params[':kw_desc']  = $like;
}

// The WHERE clause only ever contains fixed text; all values are bound params.
$sql = 'SELECT id, title, category, description, author_name, language, type,
               status, council_comment, votes_count, created_at
          FROM initiatives'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . ' ORDER BY created_at DESC, id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$initiatives = $stmt->fetchAll();

// IDs the SIGNED-IN USER has supported. The state comes from the database, so it
// belongs to the account: it follows the user to any device and never leaks to
// another account that uses the same browser.
$votedIds = [];
if (is_logged_in()) {
    $vs = $pdo->prepare('SELECT initiative_id FROM votes WHERE user_id = :u');
    $vs->execute([':u' => $_SESSION['user_id']]);
    $votedIds = array_map('intval', $vs->fetchAll(PDO::FETCH_COLUMN));
}
$canSeeVoters = has_role('coordinator');   // coordinator, board, admin

$pageTitle  = tr('nav.board');
$activePage = 'board';
require __DIR__ . '/../includes/header.php';
?>

<?php if (isset($_GET['submitted'])): ?>
    <div class="alert alert-success" role="status"><?= t('banner.submitted') ?></div>
<?php endif; ?>
<?php if (isset($_GET['project'])): ?>
    <div class="alert alert-success" role="status"><?= t('banner.project') ?></div>
<?php endif; ?>

<div class="page-head">
    <h1><?= t('index.title') ?></h1>
    <p><?= t('index.intro') ?></p>
</div>

<!-- Summary counters -->
<section class="stats" aria-label="<?= t('stats.label') ?>">
    <div class="stat">
        <div class="stat-value"><?= (int) $stats['total'] ?></div>
        <div class="stat-label"><?= t('stats.total') ?></div>
    </div>
    <div class="stat">
        <div class="stat-value"><?= (int) $stats['approved_completed'] ?></div>
        <div class="stat-label"><?= t('stats.approved') ?></div>
    </div>
    <div class="stat">
        <div class="stat-value" id="stat-votes"><?= (int) $stats['total_votes'] ?></div>
        <div class="stat-label"><?= t('stats.votes') ?></div>
    </div>
</section>

<!-- Filter bar: works with JS (instant) and without JS (GET request) -->
<form class="filter-bar" id="filter-form" method="get" action="index.php">
    <div class="form-group">
        <label for="filter-q"><?= t('filter.search') ?></label>
        <input type="search" id="filter-q" name="q" placeholder="<?= t('filter.search_ph') ?>"
               value="<?= e($filterKeyword) ?>" maxlength="100">
    </div>
    <div class="form-group">
        <label for="filter-category"><?= t('filter.category') ?></label>
        <select id="filter-category" name="category">
            <option value=""><?= t('filter.all_categories') ?></option>
            <?php foreach (CATEGORIES as $cat): ?>
                <option value="<?= e($cat) ?>" <?= $cat === $filterCategory ? 'selected' : '' ?>><?= e(category_label($cat)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label for="filter-status"><?= t('filter.status') ?></label>
        <select id="filter-status" name="status">
            <option value=""><?= t('filter.all_statuses') ?></option>
            <?php foreach (STATUSES as $value): ?>
                <option value="<?= e($value) ?>" <?= $value === $filterStatus ? 'selected' : '' ?>><?= e(status_label($value)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label for="filter-language"><?= t('filter.language') ?></label>
        <select id="filter-language" name="language">
            <option value=""><?= t('filter.all_languages') ?></option>
            <?php foreach (INITIATIVE_LANGUAGES as $code => $name): ?>
                <option value="<?= e($code) ?>" <?= $code === $filterLanguage ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group filter-actions">
        <button type="submit" class="btn"><?= t('filter.apply') ?></button>
        <a class="btn btn-secondary" href="index.php"><?= t('filter.reset') ?></a>
    </div>
</form>

<p class="results-info" id="results-info">
    <?= t('results.showing', ['n' => count($initiatives), 'total' => count($initiatives)]) ?>
</p>

<!-- Initiative cards -->
<section class="card-grid" aria-label="<?= t('nav.board') ?>">
    <?php foreach ($initiatives as $item): ?>
        <?php
            $hasVoted   = in_array((int) $item['id'], $votedIds, true);
            $itemLang   = $item['language'];
            // Lower-cased text blob used by the instant JS keyword search.
            $searchBlob = mb_strtolower($item['title'] . ' ' . $item['description']);
        ?>
        <article class="card"
                 data-id="<?= (int) $item['id'] ?>"
                 data-category="<?= e($item['category']) ?>"
                 data-status="<?= e($item['status']) ?>"
                 data-language="<?= e($itemLang) ?>"
                 data-search="<?= e($searchBlob) ?>">
            <div class="card-top">
                <span class="tag"><?= e(category_label($item['category'])) ?></span>
                <span class="card-top-right">
                    <?php if ($item['type'] === 'project'): ?>
                        <span class="tag tag-project"><?= t('type.project') ?></span>
                    <?php endif; ?>
                    <!-- Language label: always shown in the language's own name -->
                    <span class="tag tag-lang" lang="<?= e($itemLang) ?>" title="<?= t('card.language_title') ?>">
                        🌐 <?= e(INITIATIVE_LANGUAGES[$itemLang] ?? $itemLang) ?>
                    </span>
                    <span class="badge badge-<?= e($item['status']) ?>"><?= e(status_label($item['status'])) ?></span>
                </span>
            </div>

            <!-- Title and description carry the initiative's own language for correct fonts/screen readers -->
            <h3 lang="<?= e($itemLang) ?>"><?= e($item['title']) ?></h3>
            <div class="card-meta">
                <?= t('card.by', ['author' => $item['author_name']]) ?> &middot;
                <time datetime="<?= e(date('c', strtotime($item['created_at']))) ?>">
                    <?= e(date('Y-m-d', strtotime($item['created_at']))) ?>
                </time>
            </div>

            <p class="card-desc" lang="<?= e($itemLang) ?>"><?= e($item['description']) ?></p>

            <?php if (!empty($item['council_comment'])): ?>
                <div class="council-comment">
                    <strong><?= t('card.comment') ?></strong>
                    <span lang="<?= e($itemLang) ?>"><?= e($item['council_comment']) ?></span>
                </div>
            <?php endif; ?>

            <div class="card-footer">
                <?php if (is_logged_in()): ?>
                    <!-- Click again on a supported initiative to withdraw the support -->
                    <button type="button"
                            class="vote-btn <?= $hasVoted ? 'voted' : '' ?>"
                            data-id="<?= (int) $item['id'] ?>"
                            <?= $hasVoted ? 'title="' . t('vote.withdraw') . '"' : '' ?>>
                        <span aria-hidden="true">▲</span>
                        <span class="vote-label"><?= $hasVoted ? t('vote.supported') : t('vote.support') ?></span>
                        <span class="vote-count"><?= (int) $item['votes_count'] ?></span>
                    </button>
                <?php else: ?>
                    <!-- Guests see the count and are sent to the login page -->
                    <a class="vote-btn vote-guest" href="login.php" title="<?= t('vote.login_title') ?>">
                        <span aria-hidden="true">▲</span>
                        <span class="vote-label"><?= t('vote.login') ?></span>
                        <span class="vote-count"><?= (int) $item['votes_count'] ?></span>
                    </a>
                <?php endif; ?>
            </div>

            <?php if ($canSeeVoters): ?>
                <!-- Coordinator / board / admin: list of supporters, loaded on demand -->
                <details class="voters" data-id="<?= (int) $item['id'] ?>">
                    <summary><?= t('voters.summary') ?></summary>
                    <div class="voters-body" aria-live="polite"></div>
                </details>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</section>

<div class="empty-state" id="empty-state" <?= $initiatives ? 'hidden' : '' ?>>
    <p><strong><?= t('empty.title') ?></strong></p>
    <p><?= t('empty.hint') ?></p>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
