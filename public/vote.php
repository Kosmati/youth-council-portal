<?php
/**
 * public/vote.php  --  JSON API: support / withdraw support
 * -----------------------------------------------------------------------------
 * Request : POST  initiative_id=<int>  action=support|withdraw
 *           + header  X-CSRF-Token: <token>
 * Success : {"success": true, "new_votes": 43, "voted": true}
 * Failure : {"success": false, "error": "..."}  with a matching HTTP status
 *
 * Votes belong to ACCOUNTS (table `votes`, UNIQUE per user + initiative), so:
 *  - the state is the same on every device and never leaks between accounts,
 *  - a user can withdraw their support,
 *  - coordinators, board members and admins can see who supported (voters.php).
 *
 * The action is explicit (not a blind toggle), which makes the endpoint
 * idempotent: a double click or a repeated request cannot flip the state twice.
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

/** Emit a JSON response and stop. */
function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_response(['success' => false, 'error' => tr('vote.err_method')], 405);
}

if (!csrf_verify($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_response(['success' => false, 'error' => tr('vote.err_token')], 403);
}

if (!is_logged_in()) {
    json_response(['success' => false, 'error' => tr('vote.err_login')], 401);
}

$id     = filter_input(INPUT_POST, 'initiative_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$action = (string) ($_POST['action'] ?? 'support');

if ($id === false || $id === null) {
    json_response(['success' => false, 'error' => tr('vote.err_id')], 400);
}
if (!in_array($action, ['support', 'withdraw'], true)) {
    json_response(['success' => false, 'error' => tr('err.unknown_action')], 400);
}

$pdo    = require __DIR__ . '/../config/db.php';
$userId = (int) $_SESSION['user_id'];

try {
    // The account must still exist (an admin may have deleted it meanwhile).
    $u = $pdo->prepare('SELECT 1 FROM users WHERE id = :id');
    $u->execute([':id' => $userId]);
    if (!$u->fetchColumn()) {
        json_response(['success' => false, 'error' => tr('vote.err_login')], 401);
    }

    $i = $pdo->prepare('SELECT 1 FROM initiatives WHERE id = :id');
    $i->execute([':id' => $id]);
    if (!$i->fetchColumn()) {
        json_response(['success' => false, 'error' => tr('vote.err_notfound')], 404);
    }

    // Vote row and counter change together or not at all.
    $pdo->beginTransaction();

    if ($action === 'support') {
        $ins = $pdo->prepare('INSERT IGNORE INTO votes (initiative_id, user_id) VALUES (:i, :u)');
        $ins->execute([':i' => $id, ':u' => $userId]);
        if ($ins->rowCount() === 1) {            // only count a genuinely new vote
            $pdo->prepare('UPDATE initiatives SET votes_count = votes_count + 1 WHERE id = :id')
                ->execute([':id' => $id]);
        }
    } else {
        $del = $pdo->prepare('DELETE FROM votes WHERE initiative_id = :i AND user_id = :u');
        $del->execute([':i' => $id, ':u' => $userId]);
        if ($del->rowCount() === 1) {            // only decrement if a vote really existed
            $pdo->prepare('UPDATE initiatives SET votes_count = GREATEST(votes_count - 1, 0) WHERE id = :id')
                ->execute([':id' => $id]);
        }
    }

    $sel = $pdo->prepare('SELECT votes_count FROM initiatives WHERE id = :id');
    $sel->execute([':id' => $id]);
    $newVotes = (int) $sel->fetchColumn();

    $pdo->commit();

    json_response(['success' => true, 'new_votes' => $newVotes, 'voted' => $action === 'support']);
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Vote failed: ' . $ex->getMessage());
    json_response(['success' => false, 'error' => tr('vote.err_server')], 500);
}
