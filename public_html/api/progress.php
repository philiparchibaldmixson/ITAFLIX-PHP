<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
$in = api_post();
[$user, $profile] = require_profile();

$videoId = (int)($in['video_id'] ?? 0);
$epId = (int)($in['episode_id'] ?? 0);
$pos = max(0, (int)floor((float)($in['position'] ?? 0)));
$dur = max(0, (int)floor((float)($in['duration'] ?? 0)));
if ($dur > 0 && $pos > $dur) $pos = $dur;
if (!$videoId || !db_val('SELECT COUNT(*) FROM videos WHERE id = ?', [$videoId])) json_out(['ok' => false, 'error' => 'Título inválido.'], 404);
if ($epId && !db_val('SELECT COUNT(*) FROM episodes WHERE id = ? AND video_id = ?', [$epId, $videoId])) json_out(['ok' => false, 'error' => 'Episódio inválido.'], 404);

$completed = !empty($in['completed']) || ($dur > 0 && $pos >= $dur * 0.97) ? 1 : 0;
db_exec('INSERT INTO watch_history (profile_id, video_id, episode_id, position_sec, duration_sec, completed) VALUES (?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE position_sec = VALUES(position_sec), duration_sec = VALUES(duration_sec), completed = VALUES(completed), updated_at = NOW()',
    [$profile['id'], $videoId, $epId, $pos, $dur, $completed]);
json_out(['ok' => true]);
