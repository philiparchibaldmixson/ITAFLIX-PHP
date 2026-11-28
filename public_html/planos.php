<?php
require __DIR__ . '/boot.php';
$user = current_user();
$plans = active_plans();
$current = $user ? (int)$user['plan_level'] : -1;

page_header(['title' => 'Planos', 'active' => 'planos', 'body_class' => 'page-plans', 'desc' => 'Escolha o plano ideal e assista a filmes e séries sem limites.']);
?>
<section class="plans-page">
  <div class="plans-head">
    <h1>Escolha o plano perfeito para você</h1>
    <p class="muted">Cancele quando quiser. Sem fidelidade. Pagamento por PIX.</p>
  </div>
  <div class="plans-grid">
    <?php foreach ($plans as $p):
        $features = array_filter(array_map('trim', explode("\n", (string)$p['features'])));
        $isCurrent = $user && (int)$user['plan_id'] === (int)$p['id'] && $current === (int)$p['level'];
        ?>
      <article class="plan-card<?= $p['highlight'] ? ' featured' : '' ?>">
        <?php if ($p['highlight']): ?><span class="plan-ribbon">Mais popular</span><?php endif; ?>
        <h2><?= e($p['name']) ?></h2>
        <p class="muted"><?= e($p['description']) ?></p>
        <div class="plan-price">
          <?php if ((float)$p['price'] <= 0): ?><strong>Grátis</strong>
          <?php else: ?><span class="cur">R$</span><strong><?= number_format((float)$p['price'], 2, ',', '.') ?></strong><span class="per">/<?= (int)$p['period_days'] === 30 ? 'mês' : (int)$p['period_days'] . ' dias' ?></span><?php endif; ?>
        </div>
        <ul class="plan-features"><?php foreach ($features as $f): ?><li><?= icon('check') ?> <?= e($f) ?></li><?php endforeach; ?></ul>
        <?php if ($isCurrent): ?>
          <span class="btn btn-ghost btn-block" aria-disabled="true">Seu plano atual<?= $user['plan_expires_at'] && (float)$p['price'] > 0 ? ' · até ' . e(fmt_date($user['plan_expires_at'])) : '' ?></span>
          <?php if ((float)$p['price'] > 0): ?><a class="btn btn-soft btn-block" style="margin-top:8px" href="<?= e(url('checkout', ['plan' => $p['id']])) ?>">Renovar</a><?php endif; ?>
        <?php elseif ((float)$p['price'] <= 0): ?>
          <a class="btn btn-ghost btn-block" href="<?= e($user ? url('home') : url('cadastro')) ?>"><?= $user ? 'Explorar' : 'Começar grátis' ?></a>
        <?php elseif (!$user): ?>
          <a class="btn <?= $p['highlight'] ? 'btn-primary' : 'btn-ghost' ?> btn-block" href="<?= e(url('cadastro')) ?>">Assinar</a>
        <?php else: ?>
          <a class="btn <?= $p['highlight'] ? 'btn-primary' : 'btn-ghost' ?> btn-block" href="<?= e(url('checkout', ['plan' => $p['id']])) ?>">Assinar <?= e($p['name']) ?></a>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
  <p class="center muted small">Dúvidas? Veja as <a class="link" href="<?= url('faq') ?>">perguntas frequentes</a> ou fale com a gente em <a class="link" href="<?= url('contato') ?>">Contato</a>.</p>
</section>
<?php
page_footer();
