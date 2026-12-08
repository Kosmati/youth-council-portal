<?php
/**
 * public/logout.php  --  End the session and return to the public board.
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';

// 1. Clear all session data held on the server.
$_SESSION = [];

// 2. Expire the session cookie in the browser.
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}

// 3. Destroy the session itself.
session_destroy();

redirect('index.php');
