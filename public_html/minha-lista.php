<?php
require __DIR__ . '/boot.php';
[$user, $profile] = require_profile();

$tab = ($_GET['aba'] ?? '') === 'historico' ? 'historico' : 'lista';
$fav = favorite_ids($profile);
$pg = paginate((int)db_val('SELECT COUNT(*) FROM favorites WHERE profile_id = ?', [$profile['id']]), 24, (int)($_GET['p'] ?? 1));
$items = $tab === 'lista' ? my_list($profile, $pg['per'], $pg['offset']) : history_list($profile, 60);

if ($tab === 'historico' && is_post()) {
    csrf_check();
    db_exec('DELETE FROM watch_history WHERE profile_id = ?', [$profile['id']]);
    flash('success', 'Histórico apagado.');
    redirect(url('minha-lista', ['aba' => 'historico']));
}

page_header(['title' => 'Minha Lista', 'active' => 'lista', 'body_class' => 'page-list', 'private' => true, 'noindex' => true]);
?>
<section class="list-page">
  <div class="list-head">
    <div><h1>Minha Lista</h1><p class="muted small">Perfil: <?= e($profile['name']) ?></p></div>
  </div>
  <div class="tabs-bar">
    <a class="chip<?= $tab === 'lista' ? ' active' : '' ?>" href="<?= url('minha-lista') ?>">Salvos</a>
    <a class="chip<?= $tab === 'historico' ? ' active' : '' ?>" href="<?= url('minha-lista', ['aba' => 'historico']) ?>">Histórico</a>
  </div>
  <?php if ($items): ?>
    <div class="grid">
      <?php foreach ($items as $v) {
          $o = [];
          if ($tab === 'historico' && !empty($v['duration_sec'])) $o['progress'] = $v['completed'] ? 100 : ($v['position_sec'] / max(1, $v['duration_sec'])) * 100;
          echo render_card($v, $fav, $o);
      } ?>
    </div>
    <?php if ($tab === 'lista') echo pagination_html($pg, []); ?>
    <?php if ($tab === 'historico'): ?>
      <form method="post" class="center" style="margin-top:26px"><?= csrf_field() ?>
        <button class="btn btn-ghost" type="submit" data-confirm="Apagar todo o histórico deste perfil?" data-confirm-ok="Apagar"><?= icon('trash') ?> Limpar histórico</button></form>
    <?php endif; ?>
  <?php else: ?>
    <div class="empty-state">
      <?= icon($tab === 'lista' ? 'plus' : 'clock', 'icon-lg') ?>
      <h2><?= $tab === 'lista' ? 'Sua lista está vazia' : 'Nada assistido ainda' ?></h2>
      <p class="muted"><?= $tab === 'lista' ? 'Toque no + de qualquer título para salvá-lo aqui.' : 'O que você assistir aparecerá aqui.' ?></p>
      <a class="btn btn-primary" href="<?= url('home') ?>">Explorar catálogo</a>
    </div>
  <?php endif; ?>
</section>
<?php
page_footer(['js' => ['home.js']]);
