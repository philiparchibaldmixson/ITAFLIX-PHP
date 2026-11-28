<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
$in = api_post();
$user = require_login();
rate_limit_or_abort('rating', 60, 600);
$videoId = (int)($in['video_id'] ?? 0);
$stars = (int)($in['stars'] ?? 0);
if ($stars < 1 || $stars > 5) json_out(['ok' => false, 'error' => 'Nota inválida.'], 422);
if (!db_val('SELECT COUNT(*) FROM videos WHERE id = ?', [$videoId])) json_out(['ok' => false, 'error' => 'Título não encontrado.'], 404);

db_exec('INSERT INTO ratings (user_id, video_id, stars) VALUES (?,?,?) ON DUPLICATE KEY UPDATE stars = VALUES(stars)', [$user['id'], $videoId, $stars]);
refresh_rating($videoId);
$v = db_one('SELECT rating_avg, rating_count FROM videos WHERE id = ?', [$videoId]);
json_out(['ok' => true, 'stars' => $stars, 'avg' => (float)$v['rating_avg'], 'count' => (int)$v['rating_count']]);
