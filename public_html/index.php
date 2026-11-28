<?php
require __DIR__ . '/boot.php';

$user = current_user();
$profile = null;
if ($user) [$user, $profile] = require_profile();
$fav = favorite_ids($profile);

$hero = hero_items($profile);
$rows = [];
if ($profile) {
    $cw = continue_watching($profile);
    if ($cw) $rows[] = render_row('Continuar assistindo', $cw, $fav, ['progress' => true]);
}
$rows[] = render_row('Em alta', catalog_list('1=1', [], 'v.views DESC, v.created_at DESC', 20, 0, $profile), $fav, ['more' => url('busca', ['sort' => 'populares'])]);
if ($profile) {
    $list = my_list($profile, 20);
    if ($list) $rows[] = render_row('Minha Lista', $list, $fav, ['more' => url('minha-lista')]);
}
$rows[] = render_row('Adicionados recentemente', catalog_list('1=1', [], 'v.created_at DESC', 20, 0, $profile), $fav, ['more' => url('busca', ['sort' => 'recentes'])]);
$rows[] = render_row($profile ? 'Recomendados para você' : 'Mais bem avaliados', recommended($profile, 20), $fav);
$rows[] = render_row('Séries para maratonar', catalog_list("v.kind = 'series'", [], 'v.views DESC', 20, 0, $profile), $fav, ['more' => url('categoria', ['tipo' => 'series'])]);
foreach (db_all('SELECT id, name, slug FROM categories WHERE show_on_home = 1 ORDER BY sort_order, name') as $c) {
    $items = catalog_list('v.id IN (SELECT video_id FROM video_categories WHERE category_id = ?)', [(int)$c['id']], 'v.rating_avg DESC, v.views DESC', 20, 0, $profile);
    if (count($items) >= 2) $rows[] = render_row($c['name'], $items, $fav, ['more' => url('categoria', ['slug' => $c['slug']])]);
}
$rows = array_filter($rows);

page_header(['active' => 'home', 'body_class' => 'page-home', 'desc' => setting('seo_description', ''), 'og_type' => 'website']);
echo render_hero($hero, $fav);
?>
<div class="rows<?= $hero ? ' rows-over-hero' : ' rows-top' ?>">
  <?php if ($rows): echo implode("\n", $rows); else: ?>
    <div class="empty-state big">
      <?= icon('film', 'icon-lg') ?>
      <h2>O catálogo ainda está vazio</h2>
      <p class="muted">Em breve teremos novidades por aqui.</p>
      <?php if (can('videos')): ?><a class="btn btn-primary" href="<?= url('admin/video-edit') ?>">Adicionar primeiro título</a><?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php
page_footer(['js' => ['home.js']]);
