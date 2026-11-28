<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
// Consulta o status de um pedido (polling do checkout PIX).
$user = require_login();
no_cache_headers();
$id = (int)($_GET['id'] ?? 0);
$p = db_one('SELECT id, status, method, gateway_id FROM payments_log WHERE id = ? AND user_id = ?', [$id, $user['id']]);
if (!$p) json_out(['ok' => false, 'error' => 'Pedido não encontrado.'], 404);
if ($p['status'] === 'pending' && $p['method'] === 'mercadopago' && $p['gateway_id'] && rate_limit('paystatus-' . $id, 20, 60)) {
    try {
        mp_sync_payment($p['gateway_id']);
        $p['status'] = db_val('SELECT status FROM payments_log WHERE id = ?', [$id]);
    } catch (Throwable $e) {
    }
}
json_out(['ok' => true, 'status' => $p['status']]);
