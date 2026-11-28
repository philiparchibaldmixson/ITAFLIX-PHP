<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
$in = api_post();
$user = require_login();
rate_limit_or_abort('report', 15, 3600);

$type = (string)($in['type'] ?? '');
$targetId = (int)($in['target_id'] ?? 0);
$reason = mb_substr(trim((string)($in['reason'] ?? 'Conteúdo inadequado')), 0, 80);
$details = mb_substr(trim((string)($in['details'] ?? '')), 0, 1000);
if (!in_array($type, ['comment', 'video'], true)) json_out(['ok' => false, 'error' => 'Tipo inválido.'], 422);
$table = $type === 'comment' ? 'comments' : 'videos';
if (!db_val("SELECT COUNT(*) FROM $table WHERE id = ?", [$targetId])) json_out(['ok' => false, 'error' => 'Item não encontrado.'], 404);
if (db_val("SELECT COUNT(*) FROM reports WHERE type = ? AND target_id = ? AND user_id = ? AND status = 'open'", [$type, $targetId, $user['id']])) {
    json_out(['ok' => true, 'message' => 'Você já denunciou este item. Obrigado!']);
}
db_exec('INSERT INTO reports (type, target_id, user_id, reporter_name, reporter_email, reason, details) VALUES (?,?,?,?,?,?,?)',
    [$type, $targetId, $user['id'], $user['name'], $user['email'], $reason, $details]);
json_out(['ok' => true, 'message' => 'Denúncia enviada. Nossa equipe vai analisar.']);
