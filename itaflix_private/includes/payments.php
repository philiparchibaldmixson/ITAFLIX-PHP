<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

function active_plans(): array
{
    return db_all('SELECT * FROM plans WHERE active = 1 ORDER BY sort_order, id');
}

function get_plan(int $id): ?array
{
    return db_one('SELECT * FROM plans WHERE id = ? AND active = 1', [$id]);
}

/** Valida cupom e calcula o desconto. Devolve [cupom|null, desconto, erro|null]. */
function apply_coupon(string $code, float $price): array
{
    $code = strtoupper(trim($code));
    if ($code === '') return [null, 0.0, null];
    $c = db_one('SELECT * FROM coupons WHERE code = ? AND active = 1', [$code]);
    if (!$c) return [null, 0.0, 'Cupom inválido.'];
    if ($c['valid_until'] && strtotime($c['valid_until'] . ' 23:59:59') < time()) return [null, 0.0, 'Este cupom expirou.'];
    if ($c['max_uses'] > 0 && $c['used'] >= $c['max_uses']) return [null, 0.0, 'Este cupom atingiu o limite de usos.'];
    return [$c, round($price * $c['percent'] / 100, 2), null];
}

/** Cria o pedido (pagamento pendente). Valor 0 aprova imediatamente. Devolve o ID em payments_log. */
function create_order(array $user, array $plan, string $couponCode, string $method): int
{
    [$coupon, $discount] = apply_coupon($couponCode, (float)$plan['price']);
    $amount = max(0, round((float)$plan['price'] - $discount, 2));
    $subId = db_insert('INSERT INTO subscriptions (user_id, plan_id, status) VALUES (?,?,?)', [$user['id'], $plan['id'], 'pending']);
    $payId = db_insert('INSERT INTO payments_log (user_id, subscription_id, plan_id, coupon_id, amount, discount, method, status) VALUES (?,?,?,?,?,?,?,?)',
        [$user['id'], $subId, $plan['id'], $coupon['id'] ?? null, $amount, $discount, $method, 'pending']);
    if ($amount <= 0) approve_payment($payId);
    return $payId;
}

function approve_payment(int $payId, ?int $adminId = null): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $p = db_one('SELECT * FROM payments_log WHERE id = ? FOR UPDATE', [$payId]);
        if (!$p || $p['status'] === 'approved') {
            $pdo->rollBack();
            return false;
        }
        $plan = db_one('SELECT * FROM plans WHERE id = ?', [$p['plan_id']]);
        $user = db_one('SELECT * FROM users WHERE id = ?', [$p['user_id']]);
        if (!$plan || !$user) {
            $pdo->rollBack();
            return false;
        }
        $start = time();
        // Renovação do mesmo plano soma ao período restante.
        if ((int)$user['plan_id'] === (int)$plan['id'] && $user['plan_expires_at'] && strtotime($user['plan_expires_at']) > $start) {
            $start = strtotime($user['plan_expires_at']);
        }
        $end = $start + (int)$plan['period_days'] * 86400;
        db_exec('UPDATE payments_log SET status = ? WHERE id = ?', ['approved', $payId]);
        if ($p['subscription_id']) {
            db_exec('UPDATE subscriptions SET status = ?, starts_at = ?, ends_at = ? WHERE id = ?', ['active', date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $end), $p['subscription_id']]);
        }
        db_exec('UPDATE users SET plan_id = ?, plan_expires_at = ? WHERE id = ?', [$plan['id'], date('Y-m-d H:i:s', $end), $user['id']]);
        if ($p['coupon_id']) db_exec('UPDATE coupons SET used = used + 1 WHERE id = ?', [$p['coupon_id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    activity_log('payment.approve', 'payment', $payId, $adminId ? 'Aprovação manual' : 'Aprovação automática');
    send_mail($user['email'], 'Pagamento confirmado - ' . site_name(), mail_template('Pagamento confirmado!',
        '<p>Seu plano <strong>' . e($plan['name']) . '</strong> está ativo até ' . date('d/m/Y', $end) . '. Bom divertimento!</p>', 'Começar a assistir', base_url() . '/'));
    return true;
}

function refund_payment(int $payId): array
{
    $p = db_one('SELECT * FROM payments_log WHERE id = ?', [$payId]);
    if (!$p || $p['status'] !== 'approved') return [false, 'Somente pagamentos aprovados podem ser estornados.'];
    if ($p['method'] === 'mercadopago' && $p['gateway_id'] && setting('mp_access_token')) {
        [$code, $res] = mp_request('POST', '/v1/payments/' . rawurlencode($p['gateway_id']) . '/refunds', []);
        if ($code >= 300) return [false, 'Mercado Pago recusou o estorno: ' . ($res['message'] ?? "HTTP $code")];
    }
    db_exec('UPDATE payments_log SET status = ? WHERE id = ?', ['refunded', $payId]);
    if ($p['subscription_id']) db_exec('UPDATE subscriptions SET status = ?, ends_at = NOW() WHERE id = ?', ['refunded', $p['subscription_id']]);
    $free = (int)db_val('SELECT id FROM plans WHERE level = 0 ORDER BY id LIMIT 1');
    db_exec('UPDATE users SET plan_id = ?, plan_expires_at = NULL WHERE id = ? AND plan_id = ?', [$free ?: null, $p['user_id'], $p['plan_id']]);
    activity_log('payment.refund', 'payment', $payId);
    return [true, 'Pagamento estornado.'];
}

function reject_payment(int $payId): void
{
    db_exec("UPDATE payments_log SET status = 'rejected' WHERE id = ? AND status = 'pending'", [$payId]);
    db_exec("UPDATE subscriptions SET status = 'cancelled' WHERE id = (SELECT subscription_id FROM payments_log WHERE id = ?) AND status = 'pending'", [$payId]);
    activity_log('payment.reject', 'payment', $payId);
}

function expire_subscriptions(): int
{
    $n = db_exec("UPDATE subscriptions SET status = 'expired' WHERE status = 'active' AND ends_at < NOW()");
    $free = (int)db_val('SELECT id FROM plans WHERE level = 0 ORDER BY id LIMIT 1');
    if ($free) {
        db_exec('UPDATE users SET plan_id = ?, plan_expires_at = NULL WHERE plan_expires_at IS NOT NULL AND plan_expires_at < NOW() AND plan_id <> ?', [$free, $free]);
    }
    return $n;
}

// ---------- PIX estático (copia e cola) ----------
function pix_field(string $id, string $value): string
{
    return $id . str_pad((string)strlen($value), 2, '0', STR_PAD_LEFT) . $value;
}

function crc16_ccitt(string $s): string
{
    $crc = 0xFFFF;
    for ($i = 0, $n = strlen($s); $i < $n; $i++) {
        $crc ^= ord($s[$i]) << 8;
        for ($b = 0; $b < 8; $b++) {
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
        }
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

function pix_ascii(string $s, int $max): string
{
    $s = strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ú' => 'U', 'Ç' => 'C']);
    $s = preg_replace('/[^A-Za-z0-9 ]/', '', $s);
    return strtoupper(substr(trim($s) ?: 'ITAFLIX', 0, $max));
}

function pix_brcode(string $key, float $amount, string $txid): string
{
    $merchant = pix_field('00', 'br.gov.bcb.pix') . pix_field('01', trim($key));
    $payload = pix_field('00', '01')
        . pix_field('26', $merchant)
        . pix_field('52', '0000')
        . pix_field('53', '986')
        . ($amount > 0 ? pix_field('54', number_format($amount, 2, '.', '')) : '')
        . pix_field('58', 'BR')
        . pix_field('59', pix_ascii(site_name(), 25))
        . pix_field('60', 'BRASIL')
        . pix_field('62', pix_field('05', preg_replace('/[^A-Za-z0-9]/', '', $txid) ?: '***'))
        . '6304';
    return $payload . crc16_ccitt($payload);
}

// ---------- Mercado Pago ----------
function mp_request(string $method, string $path, array $body = []): array
{
    $token = setting('mp_access_token');
    if (!$token || !function_exists('curl_init')) return [0, ['message' => 'Mercado Pago não configurado']];
    $ch = curl_init('https://api.mercadopago.com' . $path);
    $headers = ['Authorization: Bearer ' . $token, 'Content-Type: application/json', 'X-Idempotency-Key: ' . bin2hex(random_bytes(12))];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_SSL_VERIFYPEER => true,
    ]);
    if ($method !== 'GET') curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string)$res, true) ?: []];
}

/** Gera cobrança PIX no Mercado Pago e grava QR/copia e cola no pedido. */
function mp_create_pix(int $payId, array $user, array $plan): array
{
    $p = db_one('SELECT * FROM payments_log WHERE id = ?', [$payId]);
    [$code, $res] = mp_request('POST', '/v1/payments', [
        'transaction_amount' => (float)$p['amount'],
        'description' => 'Plano ' . $plan['name'] . ' - ' . site_name(),
        'payment_method_id' => 'pix',
        'external_reference' => (string)$payId,
        'notification_url' => base_url() . '/api/webhook.php',
        'date_of_expiration' => date('Y-m-d\TH:i:s.000P', time() + 1800),
        'payer' => ['email' => $user['email'], 'first_name' => explode(' ', $user['name'])[0]],
    ]);
    if ($code >= 300 || empty($res['id'])) {
        secure_log('payments', 'MP erro ' . $code . ': ' . json_encode($res));
        return [false, 'Não foi possível gerar o PIX agora. Tente novamente em instantes.'];
    }
    $tx = $res['point_of_interaction']['transaction_data'] ?? [];
    db_exec('UPDATE payments_log SET gateway_id = ?, pix_code = ?, gateway_payload = ? WHERE id = ?',
        [(string)$res['id'], $tx['qr_code'] ?? null, json_encode(['qr_base64' => $tx['qr_code_base64'] ?? null, 'ticket' => $tx['ticket_url'] ?? null]), $payId]);
    return [true, null];
}

/** Consulta o pagamento no MP (fonte da verdade) e aprova se estiver "approved". */
function mp_sync_payment(string $gatewayId): bool
{
    [$code, $res] = mp_request('GET', '/v1/payments/' . rawurlencode($gatewayId));
    if ($code !== 200 || empty($res['external_reference'])) return false;
    $payId = (int)$res['external_reference'];
    $row = db_one('SELECT id, gateway_id, amount FROM payments_log WHERE id = ?', [$payId]);
    if (!$row || (string)$row['gateway_id'] !== (string)$gatewayId) return false;
    if (($res['status'] ?? '') === 'approved' && (float)($res['transaction_amount'] ?? 0) + 0.001 >= (float)$row['amount']) return approve_payment($payId);
    if (in_array($res['status'] ?? '', ['rejected', 'cancelled'], true)) reject_payment($payId);
    return false;
}

function mp_verify_signature(string $dataId): bool
{
    $secret = setting('mp_webhook_secret');
    if ($secret === '') return true; // validação opcional; o pagamento é sempre reconsultado na API
    $sig = $_SERVER['HTTP_X_SIGNATURE'] ?? '';
    $reqId = $_SERVER['HTTP_X_REQUEST_ID'] ?? '';
    if (!preg_match('/ts=(\d+)/', $sig, $t) || !preg_match('/v1=([a-f0-9]+)/', $sig, $v)) return false;
    $manifest = 'id:' . strtolower($dataId) . ';request-id:' . $reqId . ';ts:' . $t[1] . ';';
    return hash_equals(hash_hmac('sha256', $manifest, $secret), $v[1]);
}
