<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
$in = api_post();
[$user, $profile] = require_profile();
$videoId = (int)($in['video_id'] ?? 0);
if (!db_val('SELECT COUNT(*) FROM videos WHERE id = ?', [$videoId])) json_out(['ok' => false, 'error' => 'Título não encontrado.'], 404);

$exists = db_val('SELECT COUNT(*) FROM favorites WHERE profile_id = ? AND video_id = ?', [$profile['id'], $videoId]) > 0;
if ($exists) {
    db_exec('DELETE FROM favorites WHERE profile_id = ? AND video_id = ?', [$profile['id'], $videoId]);
} else {
    db_exec('INSERT IGNORE INTO favorites (profile_id, video_id) VALUES (?, ?)', [$profile['id'], $videoId]);
}
json_out(['ok' => true, 'active' => !$exists, 'message' => $exists ? 'Removido da Minha Lista' : 'Adicionado à Minha Lista']);
