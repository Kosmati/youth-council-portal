<?php
/**
 * includes/helpers.php
 * -----------------------------------------------------------------------------
 * Shared helper functions used by every public page:
 *   - secure session start
 *   - output escaping  (e)
 *   - CSRF token generation / verification
 *   - role-based access control (member < coordinator < board < admin)
 *   - flash messages
 *   - application-wide constants (categories, statuses, roles)
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Session bootstrap with hardened cookie flags
// ---------------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,                                   // until browser closes
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),           // HTTPS-only when available
        'httponly' => true,                                // not readable from JavaScript
        'samesite' => 'Lax',                               // basic cross-site protection
    ]);
    session_start();
}

// ---------------------------------------------------------------------------
// Application constants
// ---------------------------------------------------------------------------

/** Set to false to disable public self-registration (accounts then come from an admin). */
const ALLOW_REGISTRATION = true;

/** Allowed initiative categories (also used as a server-side whitelist). */
const CATEGORIES = [
    'Education & IT',
    'Public Transport',
    'Civic Engagement',
    'Culture & Sport',
    'Environment',
];

/** Database value of a category => translation key. */
const CATEGORY_KEYS = [
    'Education & IT'   => 'cat.education_it',
    'Public Transport' => 'cat.public_transport',
    'Civic Engagement' => 'cat.civic_engagement',
    'Culture & Sport'  => 'cat.culture_sport',
    'Environment'      => 'cat.environment',
];

/** Allowed statuses (labels come from the language files: status.<value>). */
const STATUSES = ['submitted', 'under_review', 'approved', 'completed', 'rejected'];

/** Statuses a coordinator may choose when publishing a project. */
const PROJECT_STATUSES = ['under_review', 'approved', 'completed'];

/**
 * Roles and their rank. A higher rank inherits every permission of the lower ones.
 *
 *   member       (1)  submit ideas
 *   coordinator  (2)  + add projects
 *   board        (3)  + review initiatives (status, comments, delete)
 *   admin        (4)  + manage user accounts and roles
 */
const ROLE_LEVELS = [
    'member'      => 1,
    'coordinator' => 2,
    'board'       => 3,
    'admin'       => 4,
];

// Translation layer (needs e() and the constants above at call time only).
require_once __DIR__ . '/i18n.php';

// ---------------------------------------------------------------------------
// Output escaping (XSS protection)
// ---------------------------------------------------------------------------

/**
 * Escape a value for safe output inside HTML (text nodes AND attributes).
 * Every piece of user-generated data must pass through this function.
 */
function e(?string $str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

// ---------------------------------------------------------------------------
// CSRF protection (synchronizer token pattern)
// ---------------------------------------------------------------------------

/** Return the per-session CSRF token, creating it on first use. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Render a hidden <input> carrying the CSRF token for HTML forms. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Compare a submitted token with the session token in constant time. */
function csrf_verify(?string $token): bool
{
    return is_string($token)
        && $token !== ''
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

// ---------------------------------------------------------------------------
// Authentication & role-based access control
// ---------------------------------------------------------------------------

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

/** Numeric rank of a role name (0 for unknown / no role). */
function role_level(?string $role): int
{
    return ROLE_LEVELS[$role ?? ''] ?? 0;
}

/** True when the signed-in user has at least the given role. */
function has_role(string $minRole): bool
{
    return is_logged_in() && role_level($_SESSION['role'] ?? null) >= role_level($minRole);
}

/**
 * Gatekeeper for protected pages.
 *  - not signed in            -> redirect to login.php
 *  - account deleted meanwhile -> session is cleared, redirect to login.php
 *  - role too low             -> 403 page
 *
 * The role is re-read from the database on every protected request, so an
 * administrator's role change or account deletion takes effect immediately
 * instead of waiting for the user's session to end.
 */
function require_role(PDO $pdo, string $minRole): void
{
    if (!is_logged_in()) {
        flash_set('error', 'auth.login_required');
        redirect('login.php');
    }

    $stmt = $pdo->prepare('SELECT username, role FROM users WHERE id = :id');
    $stmt->execute([':id' => $_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row) {                                   // account no longer exists
        $_SESSION = [];
        session_regenerate_id(true);
        flash_set('error', 'auth.login_required');
        redirect('login.php');
    }

    $_SESSION['role']     = $row['role'];          // refresh from the source of truth
    $_SESSION['username'] = $row['username'];

    if (!has_role($minRole)) {
        render_forbidden();
    }
}

/** Show a 403 page and stop. */
function render_forbidden(): void
{
    http_response_code(403);
    $pageTitle  = tr('err.forbidden_title');
    $activePage = '';
    require __DIR__ . '/header.php';
    echo '<div class="alert alert-error" role="alert"><strong>' . t('err.forbidden_title') . '</strong><br>'
       . t('err.forbidden_text') . '</div>';
    require __DIR__ . '/footer.php';
    exit;
}

/** Send a redirect header and stop script execution. */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

// ---------------------------------------------------------------------------
// Flash messages (one-time notices that survive a single redirect)
// Stored as a translation KEY so they render in the language active when shown.
// ---------------------------------------------------------------------------

function flash_set(string $type, string $key, array $vars = []): void
{
    $_SESSION['flash'] = ['type' => $type, 'key' => $key, 'vars' => $vars];
}

/** @return array{type:string,key:string,vars:array}|null */
function flash_get(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}
