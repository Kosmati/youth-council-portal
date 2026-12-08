<?php
/**
 * public/lang.php  --  Switch the interface language
 * -----------------------------------------------------------------------------
 * Usage: lang.php?lang=pl   (en | pl | ja | zh)
 * Stores the choice in the session and a one-year cookie, then returns the
 * visitor to the page they came from.
 *
 * Safety: the language code is checked against a whitelist, and the redirect
 * target is rebuilt from the Referer (same host, a known file-name pattern,
 * a plain query string) instead of being copied blindly - no open redirect.
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';

$code = (string) ($_GET['lang'] ?? '');

if (isset(UI_LANGUAGES[$code])) {
    $_SESSION['lang'] = $code;
    setcookie('ycp_lang', $code, [
        'expires'  => time() + 365 * 24 * 3600,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

// Work out where to send the visitor back to.
$target  = 'index.php';
$referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');

if ($referer !== '') {
    $ref     = parse_url($referer);
    $ownHost = parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    $file    = basename((string) ($ref['path'] ?? ''));

    $sameHost  = isset($ref['host']) && $ownHost !== null && strcasecmp($ref['host'], $ownHost) === 0;
    $validFile = preg_match('/^[a-z_]+\.php$/', $file) === 1
                 && !in_array($file, ['lang.php', 'logout.php', 'vote.php', 'setup_admin.php'], true);

    if ($sameHost && $validFile) {
        $target = $file;
        $query  = (string) ($ref['query'] ?? '');
        if ($query !== '' && preg_match('/^[A-Za-z0-9_=&%.+\-]*$/', $query) === 1) {
            $target .= '?' . $query;
        }
    }
}

redirect($target);
