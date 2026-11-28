<?php
require __DIR__ . '/boot.php';
page_header(['title' => 'Perguntas frequentes', 'body_class' => 'page-legal', 'desc' => 'Tire suas dúvidas sobre o ' . site_name()]);
$faq = [
    ['Como faço para assistir?', 'Crie sua conta gratuita, escolha um perfil e clique em qualquer título. Alguns conteúdos exigem plano Básico ou Premium.'],
    ['Preciso pagar para usar?', 'Não. O plano Grátis dá acesso a parte do catálogo. Os planos pagos liberam mais títulos e recursos.'],
    ['Como pago a assinatura?', 'Por PIX. Em planos com pagamento automático, a confirmação é imediata; no modo manual, nossa equipe aprova o pagamento em algumas horas.'],
    ['O vídeo parou — e agora?', 'Verifique sua conexão e tente reduzir a qualidade (ícone de engrenagem no player, quando disponível). Recarregar a página costuma resolver.'],
    ['O sistema lembra onde parei?', 'Sim! O progresso é salvo automaticamente a cada 10 segundos e aparece em “Continuar assistindo” na página inicial.'],
    ['Posso ter mais de um perfil?', 'Sim. Cada conta tem de 2 a 5 perfis, conforme o plano, cada um com sua própria lista e histórico. Há também o perfil infantil.'],
    ['Quais atalhos de teclado existem no player?', 'Espaço ou K: pausar · ← / →: voltar/avançar 10 s · ↑ / ↓: volume · F: tela cheia · M: mudo · C: legendas.'],
    ['Como excluo minha conta e meus dados?', 'Em Minha conta > Privacidade. A exclusão é imediata e remove seus dados (LGPD).'],
    ['Encontrei conteúdo que viola direitos autorais.', 'Envie uma notificação pela página de Contato (assunto “Direitos autorais”). Analisamos e removemos o conteúdo quando procedente.'],
];
?>
<article class="legal">
  <h1>Perguntas frequentes</h1>
  <div class="faq-list">
    <?php foreach ($faq as [$q, $a]): ?>
      <details class="faq-item"><summary><?= e($q) ?><?= icon('chevron-down') ?></summary><p><?= e($a) ?></p></details>
    <?php endforeach; ?>
  </div>
  <p class="muted">Não encontrou a resposta? <a class="link" href="<?= url('contato') ?>">Fale com a gente</a>.</p>
</article>
<?php
page_footer();
