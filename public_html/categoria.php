<?php
require __DIR__ . '/boot.php';

$user = current_user();
$profile = null;
if ($user) [$user, $profile] = require_profile();
$fav = favorite_ids($profile);

$slug = get_str('slug', 80);
$tipo = in_array($_GET['tipo'] ?? '', ['movie', 'series'], true) ? $_GET['tipo'] : '';
$sort = get_str('sort', 12) ?: 'recentes';
$cat = null;
if ($slug !== '') {
    $cat = db_one('SELECT * FROM categories WHERE slug = ?', [$slug]);
    if (!$cat) abort(404);
}

$where = ['1=1'];
$params = [];
if ($cat) {
    $where[] = 'v.id IN (SELECT video_id FROM video_categories WHERE category_id = ?)';
    $params[] = (int)$cat['id'];
}
if ($tipo) {
    $where[] = 'v.kind = ?';
    $params[] = $tipo;
}
$w = implode(' AND ', $where);
$pg = paginate(catalog_count($w, $params, $profile), 24, (int)($_GET['p'] ?? 1));
$items = catalog_list($w, $params, sort_sql($sort), $pg['per'], $pg['offset'], $profile);

$heading = $cat ? $cat['name'] : ($tipo === 'movie' ? 'Filmes' : ($tipo === 'series' ? 'Séries' : 'Todo o catálogo'));
$active = $tipo === 'movie' ? 'filmes' : ($tipo === 'series' ? 'series' : '');
$keep = array_filter(['slug' => $slug, 'tipo' => $tipo, 'sort' => $sort !== 'recentes' ? $sort : '']);

page_header([
    'title' => $heading, 'active' => $active, 'body_class' => 'page-list',
    'desc' => $cat ? ($cat['description'] ?: 'Assista a títulos de ' . $cat['name'] . ' no ' . site_name()) : 'Explore filmes e séries no ' . site_name(),
]);
?>
<section class="list-page">
  <div class="list-head">
    <div>
      <h1><?= e($heading) ?></h1>
      <?php if ($cat && $cat['description']): ?><p class="muted"><?= e($cat['description']) ?></p><?php endif; ?>
      <p class="muted small"><?= (int)$pg['total'] ?> título<?= $pg['total'] === 1 ? '' : 's' ?></p>
    </div>
    <form method="get" class="sort-form">
      <?php foreach (['slug' => $slug, 'tipo' => $tipo] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
      <label class="sr-only" for="sort">Ordenar por</label>
      <select class="select" id="sort" name="sort" data-autosubmit>
        <?php foreach (['recentes' => 'Mais recentes', 'populares' => 'Mais populares', 'nota' => 'Melhor avaliados', 'ano' => 'Ano', 'titulo' => 'A–Z'] as $k => $l): ?>
          <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button class="btn btn-soft btn-sm" type="submit">Ordenar</button></noscript>
    </form>
  </div>
  <div class="chips">
    <a class="chip<?= !$cat && !$tipo ? ' active' : '' ?>" href="<?= url('categoria') ?>">Tudo</a>
    <?php foreach (nav_categories() as $c): ?>
      <a class="chip<?= $cat && $cat['id'] == $c['id'] ? ' active' : '' ?>" href="<?= e(url('categoria', ['slug' => $c['slug']])) ?>"><?= e($c['name']) ?></a>
    <?php endforeach; ?>
  </div>
  <?php if ($items): ?>
    <div class="grid"><?php foreach ($items as $v) echo render_card($v, $fav); ?></div>
    <?= pagination_html($pg, $keep) ?>
  <?php else: ?>
    <div class="empty-state"><?= icon('film', 'icon-lg') ?><h2>Nada por aqui ainda</h2><p class="muted">Não encontramos títulos nesta seleção.</p></div>
  <?php endif; ?>
</section>
<?php
page_footer(['js' => ['home.js']]);
