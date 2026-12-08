<?php
/**
 * includes/i18n.php  --  Minimal internationalisation layer
 * -----------------------------------------------------------------------------
 * Two independent language concepts live in this project:
 *
 *  1. INTERFACE language  - what the visitor reads (menus, buttons, messages).
 *     Chosen with the language switcher; remembered in the session and a cookie.
 *
 *  2. INITIATIVE language - the language an initiative itself is written in.
 *     Chosen by the author when submitting; stored in initiatives.language and
 *     shown as a label on the card. It does NOT change with the interface.
 *
 * Both use the same four codes, so one list serves both.
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

/** code => native name (never translated: each language names itself). */
const UI_LANGUAGES = [
    'en' => 'English',
    'pl' => 'Polski',
    'ja' => '日本語',
    'zh' => '中文',
];

/** Languages an initiative can be written in (same list). */
const INITIATIVE_LANGUAGES = UI_LANGUAGES;

/**
 * Work out the interface language:
 * session -> cookie -> browser's Accept-Language header -> English.
 */
function detect_language(): string
{
    $fromSession = $_SESSION['lang'] ?? '';
    if (isset(UI_LANGUAGES[$fromSession])) {
        return $fromSession;
    }

    $fromCookie = $_COOKIE['ycp_lang'] ?? '';
    if (is_string($fromCookie) && isset(UI_LANGUAGES[$fromCookie])) {
        return $fromCookie;
    }

    foreach (explode(',', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
        $code = strtolower(substr(trim($part), 0, 2));
        if (isset(UI_LANGUAGES[$code])) {
            return $code;
        }
    }

    return 'en';
}

/** Interface language for the current request (computed once). */
function current_lang(): string
{
    static $lang = null;
    return $lang ??= detect_language();
}

/** Load a language file (cached). Returns key => text. */
function translations(string $lang): array
{
    static $cache = [];
    return $cache[$lang] ??= require __DIR__ . '/lang/' . $lang . '.php';
}

/**
 * Translate a key and substitute {placeholders}. Returns RAW text.
 * Use this for JSON, headers and anywhere the text is not placed into HTML.
 * Falls back to English, then to the key itself, so a missing key never breaks a page.
 */
function tr(string $key, array $vars = []): string
{
    $text = translations(current_lang())[$key] ?? translations('en')[$key] ?? $key;
    foreach ($vars as $name => $value) {
        $text = str_replace('{' . $name . '}', (string) $value, $text);
    }
    return $text;
}

/**
 * Translate and HTML-escape. Use this inside templates:  <?= t('nav.board') ?>
 * The whole result is escaped, so user data passed as a placeholder is safe too.
 */
function t(string $key, array $vars = []): string
{
    return e(tr($key, $vars));
}

/** Localised label of a category stored in the database (English value). */
function category_label(string $dbValue): string
{
    $key = CATEGORY_KEYS[$dbValue] ?? null;
    return $key !== null ? tr($key) : $dbValue;
}

/** Localised label of a status. */
function status_label(string $status): string
{
    return tr('status.' . $status);
}

/** Localised label of a role. */
function role_label(string $role): string
{
    return tr('role.' . $role);
}
