<?php
require __DIR__ . '/boot.php';
$user = require_login();
$self = url('checkout');
$mode = setting('payment_mode', 'manual') === 'mercadopago' && setting('mp_access_token') ? 'mercadopago' : 'manual';

// ---- Acompanhamento de um pedido ----
$orderId = (int)($_GET['pedido'] ?? 0);
if ($orderId) {
    $o = db_one('SELECT p.*, pl.name AS plan_name FROM payments_log p JOIN plans pl ON pl.id = p.plan_id WHERE p.id = ? AND p.user_id = ?', [$orderId, $user['id']]);
    if (!$o) abort(404);
    $pix = '';
    $qr = '';
    if ($o['status'] === 'pending') {
        if ($o['method'] === 'mercadopago') {
            if (!$o['pix_code']) {
                [$ok, $err] = mp_create_pix($orderId, $user, db_one('SELECT * FROM plans WHERE id = ?', [$o['plan_id']]));
                if (!$ok) flash('error', $err);
                $o = db_one('SELECT p.*, pl.name AS plan_name FROM payments_log p JOIN plans pl ON pl.id = p.plan_id WHERE p.id = ?', [$orderId]);
            }
            $pix = (string)$o['pix_code'];
            $payload = json_decode((string)$o['gateway_payload'], true) ?: [];
            if (!empty($payload['qr_base64']) && preg_match('#^[A-Za-z0-9+/=]+$#', $payload['qr_base64'])) $qr = 'data:image/png;base64,' . $payload['qr_base64'];
        } elseif (setting('pix_key')) {
            $pix = pix_brcode(setting('pix_key'), (float)$o['amount'], 'ITX' . $orderId);
        }
    }
    page_header(['title' => 'Pedido #' . $orderId, 'active' => 'planos', 'private' => true, 'noindex' => true, 'body_class' => 'page-checkout']);
    ?>
<section class="checkout">
  <div class="panel checkout-card" id="orderBox" data-order="<?= $orderId ?>" data-status="<?= e($o['status']) ?>" data-home="<?= e(url('home')) ?>">
    <?php if ($o['status'] === 'approved'): ?>
      <div class="center"><div class="success-badge"><?= icon('check', 'icon-lg') ?></div><h1>Pagamento confirmado!</h1>
        <p class="muted">Seu plano <strong><?= e($o['plan_name']) ?></strong> já está ativo<?= $user['plan_expires_at'] ? ' até ' . e(fmt_date($user['plan_expires_at'])) : '' ?>.</p>
        <a class="btn btn-primary btn-lg" href="<?= url('home') ?>">Começar a assistir</a></div>
    <?php elseif ($o['status'] === 'pending'): ?>
      <h1>Pague com PIX</h1>
      <p class="muted">Pedido #<?= $orderId ?> · Plano <strong><?= e($o['plan_name']) ?></strong> · <strong><?= e(fmt_money($o['amount'])) ?></strong></p>
      <?php if ($pix): ?>
        <div class="pix-grid">
          <?php if ($qr): ?><div class="pix-qr"><img src="<?= e($qr) ?>" alt="QR Code PIX" width="220" height="220"></div><?php endif; ?>
          <div class="pix-code">
            <label class="label" for="pixCode">PIX copia e cola</label>
            <textarea class="textarea" id="pixCode" readonly rows="4"><?= e($pix) ?></textarea>
            <button class="btn btn-primary btn-block" type="button" data-copy="#pixCode"><?= icon('copy') ?> Copiar código</button>
          </div>
        </div>
      <?php endif; ?>
      <?php if ($o['method'] === 'mercadopago'): ?>
        <p class="status-wait"><span class="dot-pulse"></span> Aguardando pagamento… a confirmação é automática.</p>
      <?php else: ?>
        <div class="alert alert-info"><?= nl2br(e(setting('pix_instructions', 'Faça o PIX e aguarde a aprovação pela nossa equipe.'))) ?><br>
          <?php if (!$pix): ?>Entre em <a class="link" href="<?= url('contato') ?>">contato</a> para receber os dados de pagamento.<?php endif; ?></div>
        <p class="muted small">Após o pagamento, nossa equipe aprova seu pedido manualmente (geralmente em poucas horas). Você receberá um e-mail de confirmação.</p>
      <?php endif; ?>
    <?php else: ?>
      <div class="center"><h1>Pedido <?= e($o['status'] === 'refunded' ? 'estornado' : 'não concluído') ?></h1>
        <p class="muted">Este pedido não está mais ativo.</p><a class="btn btn-primary" href="<?= url('planos') ?>">Ver planos</a></div>
    <?php endif; ?>
  </div>
</section>
<?php
    page_footer(['js' => ['checkout.js']]);
    exit;
}

// ---- Novo pedido ----
$plan = get_plan((int)($_REQUEST['plan'] ?? 0));
if (!$plan || (float)$plan['price'] <= 0) redirect(url('planos'));

$couponCode = strtoupper(post_str('coupon', 40) ?: get_str('coupon', 40));
[$coupon, $discount, $couponErr] = apply_coupon($couponCode, (float)$plan['price']);
$total = max(0, round((float)$plan['price'] - $discount, 2));

if (is_post() && post_str('action') === 'confirm') {
    csrf_check();
    rate_limit_or_abort('checkout', 10, 600);
    if ($couponCode !== '' && $couponErr) {
        flash('error', $couponErr);
    } else {
        $id = create_order($user, $plan, $couponCode, $total <= 0 ? 'manual' : $mode);
        redirect($self . '?pedido=' . $id);
    }
}

page_header(['title' => 'Assinar ' . $plan['name'], 'active' => 'planos', 'private' => true, 'noindex' => true, 'body_class' => 'page-checkout']);
?>
<section class="checkout">
  <div class="checkout-grid">
    <div class="panel">
      <h1>Finalizar assinatura</h1>
      <form method="post" class="coupon-form">
        <input type="hidden" name="plan" value="<?= (int)$plan['id'] ?>">
        <?= csrf_field() ?>
        <div class="field">
          <label for="coupon">Cupom de desconto</label>
          <div class="inline-field">
            <input class="input" id="coupon" name="coupon" value="<?= e($couponCode) ?>" placeholder="CÓDIGO" maxlength="40" autocomplete="off">
            <button class="btn btn-soft" type="submit" name="action" value="apply">Aplicar</button>
          </div>
          <?php if ($couponCode !== '' && $couponErr): ?><div class="field-error"><?= e($couponErr) ?></div><?php endif; ?>
          <?php if ($coupon): ?><div class="field-hint ok-text">Cupom aplicado: <?= (int)$coupon['percent'] ?>% de desconto.</div><?php endif; ?>
        </div>
        <h2 class="h3">Forma de pagamento</h2>
        <div class="pay-method"><?= icon('smartphone') ?><div><strong>PIX</strong><small class="muted"><?= $mode === 'mercadopago' && $total > 0 ? 'Confirmação automática em segundos.' : 'Pague pelo seu banco; aprovação pela nossa equipe.' ?></small></div></div>
        <button class="btn btn-primary btn-lg btn-block" type="submit" name="action" value="confirm"><?= $total > 0 ? 'Gerar PIX de ' . e(fmt_money($total)) : 'Ativar plano grátis' ?></button>
      </form>
    </div>
    <aside class="panel order-summary">
      <h2 class="h3">Resumo</h2>
      <div class="sum-row"><span>Plano <?= e($plan['name']) ?></span><strong><?= e(fmt_money($plan['price'])) ?></strong></div>
      <?php if ($discount > 0): ?><div class="sum-row ok-text"><span>Desconto</span><strong>− <?= e(fmt_money($discount)) ?></strong></div><?php endif; ?>
      <div class="sum-row total"><span>Total</span><strong><?= e(fmt_money($total)) ?></strong></div>
      <p class="muted small">Período: <?= (int)$plan['period_days'] ?> dias. A renovação é manual — você escolhe quando continuar.</p>
      <ul class="plan-features compact"><?php foreach (array_filter(array_map('trim', explode("\n", (string)$plan['features']))) as $f): ?><li><?= icon('check') ?> <?= e($f) ?></li><?php endforeach; ?></ul>
    </aside>
  </div>
</section>
<?php
page_footer();
