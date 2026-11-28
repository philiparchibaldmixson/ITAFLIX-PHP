<?php
// Webhook do Mercado Pago. O pagamento é SEMPRE reconsultado na API antes de aprovar.
define('ITAFLIX_NO_CRON', true);
define('ITAFLIX_NO_SESSION', true);
require __DIR__ . '/../boot.php';

$raw = (string)file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];
$dataId = (string)($body['data']['id'] ?? ($_GET['data_id'] ?? ($_GET['id'] ?? '')));
$type = (string)($body['type'] ?? ($_GET['type'] ?? ($_GET['topic'] ?? '')));

if ($dataId === '' || !preg_match('/^\d{1,20}$/', $dataId) || !in_array($type, ['payment', ''], true)) json_out(['ok' => true]);
if (!mp_verify_signature($dataId)) {
    secure_log('payments', 'Webhook com assinatura inválida id=' . $dataId . ' ip=' . client_ip());
    json_out(['ok' => false, 'error' => 'Assinatura inválida'], 401);
}
try {
    $ok = mp_sync_payment($dataId);
    secure_log('payments', 'Webhook id=' . $dataId . ' aprovado=' . ($ok ? 'sim' : 'nao'));
} catch (Throwable $e) {
    secure_log('payments', 'Webhook erro id=' . $dataId . ': ' . $e->getMessage());
    json_out(['ok' => false], 500);
}
json_out(['ok' => true]);
