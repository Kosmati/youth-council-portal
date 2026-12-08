<?php
/**
 * public/voters.php  --  JSON API: who supported an initiative
 * -----------------------------------------------------------------------------
 * Permission: coordinator or higher (coordinator, board, admin).
 * Request : GET  initiative_id=<int>
 * Success : {"success": true, "voters": [{"username","role","voted_at"}], "note": "..."}
 *
 * "note" mentions earlier votes that have no account attached (for example the
 * sample data, or votes cast before accounts were required).
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function json_out(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!is_logged_in()) {
    json_out(['success' => false, 'error' => tr('vote.err_login')], 401);
}

$pdo = require __DIR__ . '/../config/db.php';

// Re-check the role in the database (same rule as every protected page).
$r = $pdo->prepare('SELECT role FROM users WHERE id = :id');
$r->execute([':id' => $_SESSION['user_id']]);
$role = $r->fetchColumn();
if ($role === false || role_level((string) $role) < role_level('coordinator')) {
    json_out(['success' => false, 'error' => tr('err.forbidden_text')], 403);
}

$id = filter_input(INPUT_GET, 'initiative_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
    json_out(['success' => false, 'error' => tr('vote.err_id')], 400);
}

$stmt = $pdo->prepare(
    'SELECT u.username, u.role, v.created_at
       FROM votes v
       JOIN users u ON u.id = v.user_id
      WHERE v.initiative_id = :id
      ORDER BY v.created_at DESC, v.id DESC'
);
$stmt->execute([':id' => $id]);
$rows = $stmt->fetchAll();

$total = $pdo->prepare('SELECT votes_count FROM initiatives WHERE id = :id');
$total->execute([':id' => $id]);
$count = $total->fetchColumn();
if ($count === false) {
    json_out(['success' => false, 'error' => tr('vote.err_notfound')], 404);
}

$voters = array_map(static fn(array $v): array => [
    'username' => $v['username'],
    'role'     => role_label($v['role']),
    'voted_at' => date('Y-m-d H:i', strtotime($v['created_at'])),
], $rows);

$unattributed = max(0, (int) $count - count($rows));

json_out([
    'success' => true,
    'voters'  => $voters,
    'note'    => $unattributed > 0 ? tr('voters.anonymous', ['n' => $unattributed]) : '',
]);
