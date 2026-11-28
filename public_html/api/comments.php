<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
$in = api_post();
$user = require_login();
rate_limit_or_abort('comment', 12, 600);

$action = (string)($in['action'] ?? 'create');
if ($action === 'create') {
    $videoId = (int)($in['video_id'] ?? 0);
    $body = trim(preg_replace('/\s+/u', ' ', (string)($in['body'] ?? '')));
    if (mb_strlen($body) < 2) json_out(['ok' => false, 'error' => 'Escreva um comentário.'], 422);
    if (mb_strlen($body) > 1000) json_out(['ok' => false, 'error' => 'Comentário muito longo (máx. 1000 caracteres).'], 422);
    if (!db_val('SELECT COUNT(*) FROM videos WHERE id = ?', [$videoId])) json_out(['ok' => false, 'error' => 'Título não encontrado.'], 404);
    if (db_val("SELECT COUNT(*) FROM comments WHERE user_id = ? AND video_id = ? AND body = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)", [$user['id'], $videoId, $body])) {
        json_out(['ok' => false, 'error' => 'Você já enviou este comentário.'], 409);
    }
    $id = db_insert('INSERT INTO comments (video_id, user_id, body, status) VALUES (?,?,?,?)', [$videoId, $user['id'], $body, 'visible']);
    json_out(['ok' => true, 'comment' => ['id' => $id, 'body' => $body, 'name' => explode(' ', $user['name'])[0], 'user_id' => (int)$user['id'], 'when' => 'agora mesmo']]);
}
if ($action === 'delete') {
    $id = (int)($in['id'] ?? 0);
    $n = db_exec('DELETE FROM comments WHERE id = ? AND user_id = ?', [$id, $user['id']]);
    json_out(['ok' => $n > 0]);
}
json_out(['ok' => false, 'error' => 'Ação inválida.'], 400);
