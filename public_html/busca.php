<?php
require __DIR__ . '/boot.php';

$user = current_user();
$profile = null;
if ($user) [$user, $profile] = require_profile();
$fav = favorite_ids($profile);

$f = [
    'q' => get_str('q', 80), 'cat' => (int)($_GET['cat'] ?? 0), 'year' => (int)($_GET['ano'] ?? 0),
    'age' => get_str('classificacao', 3), 'min_rating' => (float)($_GET['nota'] ?? 0), 'kind' => get_str('tipo', 8),
];
$sort = get_str('sort', 12) ?: ($f['q'] !== '' ? 'populares' : 'recentes');
[$w, $params] = search_where($f);
$pg = paginate(catalog_count($w, $params, $profile), 24, (int)($_GET['p'] ?? 1));
$items = catalog_list($w, $params, sort_sql($sort), $pg['per'], $pg['offset'], $profile);
$years = db_all('SELECT DISTINCT year FROM videos WHERE year IS NOT NULL AND status <> ? ORDER BY year DESC LIMIT 60', ['draft']);
$keep = array_filter(['q' => $f['q'], 'cat' => $f['cat'] ?: '', 'ano' => $f['year'] ?: '', 'classificacao' => $f['age'], 'nota' => $f['min_rating'] ?: '', 'tipo' => $f['kind'], 'sort' => $sort]);

page_header(['title' => $f['q'] !== '' ? 'Busca: ' . $f['q'] : 'Buscar', 'body_class' => 'page-list', 'noindex' => true]);
?>
<section class="list-page">
  <div class="list-head">
    <div>
      <h1><?= $f['q'] !== '' ? 'Resultados para “' . e($f['q']) . '”' : 'Buscar títulos' ?></h1>
      <p class="muted small"><?= (int)$pg['total'] ?> resultado<?= $pg['total'] === 1 ? '' : 's' ?></p>
    </div>
  </div>
  <form method="get" class="filters panel" role="search">
    <div class="search-input-lg">
      <?= icon('search') ?>
      <input class="input" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Título, elenco, diretor, tags…" maxlength="80" aria-label="Buscar">
    </div>
    <div class="filter-grid">
      <div><label class="label" for="f-tipo">Tipo</label>
        <select class="select" id="f-tipo" name="tipo"><option value="">Todos</option><option value="movie" <?= $f['kind'] === 'movie' ? 'selected' : '' ?>>Filmes</option><option value="series" <?= $f['kind'] === 'series' ? 'selected' : '' ?>>Séries</option></select></div>
      <div><label class="label" for="f-cat">Gênero</label>
        <select class="select" id="f-cat" name="cat"><option value="">Todos</option><?php foreach (nav_categories() as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $f['cat'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div><label class="label" for="f-ano">Ano</label>
        <select class="select" id="f-ano" name="ano"><option value="">Todos</option><?php foreach ($years as $y): ?><option value="<?= (int)$y['year'] ?>" <?= $f['year'] === (int)$y['year'] ? 'selected' : '' ?>><?= (int)$y['year'] ?></option><?php endforeach; ?></select></div>
      <div><label class="label" for="f-class">Classificação até</label>
        <select class="select" id="f-class" name="classificacao"><option value="">Qualquer</option><?php foreach (['L', '10', '12', '14', '16', '18'] as $a): ?><option value="<?= $a ?>" <?= $f['age'] === $a ? 'selected' : '' ?>><?= e(age_label($a)) ?></option><?php endforeach; ?></select></div>
      <div><label class="label" for="f-nota">Nota mínima</label>
        <select class="select" id="f-nota" name="nota"><option value="">Qualquer</option><?php foreach ([3, 3.5, 4, 4.5] as $n): ?><option value="<?= $n ?>" <?= $f['min_rating'] == $n ? 'selected' : '' ?>><?= str_replace('.', ',', (string)$n) ?>+ ★</option><?php endforeach; ?></select></div>
      <div><label class="label" for="f-sort">Ordenar por</label>
        <select class="select" id="f-sort" name="sort"><?php foreach (['recentes' => 'Mais recentes', 'populares' => 'Mais populares', 'nota' => 'Melhor avaliados', 'ano' => 'Ano', 'titulo' => 'A–Z'] as $k => $l): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="filter-actions">
      <button class="btn btn-primary" type="submit"><?= icon('search') ?> Buscar</button>
      <a class="btn btn-ghost" href="<?= url('busca') ?>">Limpar filtros</a>
    </div>
  </form>
  <?php if ($items): ?>
    <div class="grid"><?php foreach ($items as $v) echo render_card($v, $fav); ?></div>
    <?= pagination_html($pg, $keep) ?>
  <?php else: ?>
    <div class="empty-state"><?= icon('search', 'icon-lg') ?><h2>Nenhum resultado</h2><p class="muted">Tente outros termos ou remova alguns filtros.</p></div>
  <?php endif; ?>
</section>
<?php
page_footer(['js' => ['home.js']]);
