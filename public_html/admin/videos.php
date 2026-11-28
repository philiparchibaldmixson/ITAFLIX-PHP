<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require __DIR__ . '/_catalog.php';
$user = require_admin('videos');

/** Um título pode ser publicado? Filme precisa de fonte; série, de ao menos um episódio com fonte. */
function video_publishable(array $v): bool
{
    if ($v['kind'] === 'movie') return !empty($v['source_value']);
    return (int)db_val("SELECT COUNT(*) FROM episodes WHERE video_id = ? AND source_value IS NOT NULL AND source_value <> ''", [$v['id']]) > 0;
}

function delete_videos(array $ids): int
{
    $n = 0;
    foreach ($ids as $id) {
        $v = db_one('SELECT id, title FROM videos WHERE id = ?', [$id]);
        if (!$v) continue;
        $assets = cat_collect_assets([(int)$id]);
        db_exec('DELETE FROM episodes WHERE video_id = ?', [$id]); // garante a limpeza mesmo sem cascata
        db_exec('DELETE FROM subtitles WHERE video_id = ?', [$id]);
        db_exec('DELETE FROM videos WHERE id = ?', [$id]);
        cat_purge_assets($assets);
        activity_log('video.delete', 'video', (int)$id, $v['title']);
        $n++;
    }
    return $n;
}

$filters = ['kind' => get_str('kind', 10), 'status' => get_str('status', 10), 'cat' => (int)($_GET['cat'] ?? 0)];
if (!in_array($filters['kind'], ['movie', 'series'], true)) $filters['kind'] = '';
if (!in_array($filters['status'], ['draft', 'published', 'scheduled'], true)) $filters['status'] = '';
$sortCols = ['title' => 'v.title', 'kind' => 'v.kind', 'status' => 'v.status', 'min_plan' => 'v.min_plan', 'year' => 'v.year', 'views' => 'v.views', 'created_at' => 'v.created_at'];
$lp = list_params(array_keys($sortCols), 'created_at', 'DESC');
$keep = array_filter(['kind' => $filters['kind'], 'status' => $filters['status'], 'cat' => $filters['cat'] ?: null]);
$listUrl = url('admin/videos', array_merge($keep, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir'], 'p' => $lp['p'] > 1 ? $lp['p'] : null]));

if (is_post()) {
    csrf_check();
    $back = $listUrl;
    $row = post_str('row', 30);
    $bulk = post_str('bulk', 20);
    $ids = [];
    $action = '';
    if (preg_match('/^(toggle|delete):(\d+)$/', $row, $m)) {
        $action = $m[1];
        $ids = [(int)$m[2]];
    } elseif (in_array($bulk, ['publish', 'draft', 'feature', 'unfeature', 'delete'], true)) {
        $action = $bulk;
        $raw = $_POST['ids'] ?? [];
        $ids = is_array($raw) ? array_values(array_unique(array_filter(array_map('intval', $raw), fn($i) => $i > 0))) : [];
        $ids = array_slice($ids, 0, 200);
    }
    if (!$action || !$ids) admin_done('error', 'Selecione ao menos um título e uma ação.', $back);

    if ($action === 'delete') {
        $n = delete_videos($ids);
        admin_done('success', $n === 1 ? 'Título excluído.' : "$n títulos excluídos.", $back);
    }
    if ($action === 'feature' || $action === 'unfeature') {
        $n = db_exec('UPDATE videos SET featured = ? WHERE id IN (' . db_in($ids) . ')', array_merge([$action === 'feature' ? 1 : 0], $ids));
        activity_log('video.' . $action, 'video', null, implode(',', $ids));
        admin_done('success', "Destaque atualizado ($n título(s)).", $back);
    }
    // publish | draft | toggle
    $rows = db_all('SELECT id, kind, status, source_value FROM videos WHERE id IN (' . db_in($ids) . ')', $ids);
    $done = 0;
    $skipped = 0;
    foreach ($rows as $v) {
        $target = $action === 'toggle' ? ($v['status'] === 'published' ? 'draft' : 'published') : ($action === 'publish' ? 'published' : 'draft');
        if ($target === 'published' && !video_publishable($v)) {
            $skipped++;
            continue;
        }
        db_exec('UPDATE videos SET status = ?, publish_at = NULL WHERE id = ?', [$target, $v['id']]);
        activity_log('video.' . $target, 'video', (int)$v['id']);
        $done++;
    }
    $msg = "$done título(s) atualizado(s).";
    if ($skipped) $msg .= " $skipped não publicado(s): falta a fonte do vídeo (ou episódios).";
    admin_done($done || !$skipped ? 'success' : 'error', $msg, $back);
}

$where = ['1=1'];
$params = [];
if ($lp['q'] !== '') {
    $where[] = 'v.title LIKE ?';
    $params[] = '%' . like_escape($lp['q']) . '%';
}
if ($filters['kind'] !== '') {
    $where[] = 'v.kind = ?';
    $params[] = $filters['kind'];
}
if ($filters['status'] !== '') {
    $where[] = 'v.status = ?';
    $params[] = $filters['status'];
}
if ($filters['cat'] > 0) {
    $where[] = 'v.id IN (SELECT video_id FROM video_categories WHERE category_id = ?)';
    $params[] = $filters['cat'];
}
$whereSql = implode(' AND ', $where);
$total = (int)db_val("SELECT COUNT(*) FROM videos v WHERE $whereSql", $params);
$pg = paginate($total, 20, $lp['p']);
$order = $sortCols[$lp['sort']] . ' ' . $lp['dir'] . ', v.id DESC';
$rows = db_all("SELECT v.id, v.kind, v.title, v.slug, v.year, v.poster, v.status, v.publish_at, v.min_plan, v.featured, v.views, v.created_at,
    (SELECT COUNT(*) FROM episodes e WHERE e.video_id = v.id) AS ep_count
    FROM videos v WHERE $whereSql ORDER BY $order LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $params);
$categories = db_all('SELECT id, name FROM categories ORDER BY sort_order, name');
$hasFilter = $lp['q'] !== '' || $keep;

admin_header('Filmes e séries', 'videos', [
    'css' => ['admin-catalog.css'],
    'subtitle' => $total . ($total === 1 ? ' título' : ' títulos') . ' no catálogo',
    'actions' => '<a class="btn btn-soft" href="' . e(url('admin/video-edit', ['kind' => 'series'])) . '">' . icon('tv') . ' Nova série</a>'
        . '<a class="btn btn-primary" href="' . e(url('admin/video-edit', ['kind' => 'movie'])) . '">' . icon('plus') . ' Novo título</a>',
]);
?>
<form class="toolbar" method="get" role="search" aria-label="Filtrar títulos">
  <div class="search-input"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($lp['q']) ?>" placeholder="Buscar por título…" aria-label="Buscar por título"></div>
  <select class="select" name="kind" aria-label="Tipo">
    <option value="">Todos os tipos</option>
    <option value="movie"<?= $filters['kind'] === 'movie' ? ' selected' : '' ?>>Filmes</option>
    <option value="series"<?= $filters['kind'] === 'series' ? ' selected' : '' ?>>Séries</option>
  </select>
  <select class="select" name="status" aria-label="Status">
    <option value="">Todos os status</option>
    <option value="published"<?= $filters['status'] === 'published' ? ' selected' : '' ?>>Publicados</option>
    <option value="draft"<?= $filters['status'] === 'draft' ? ' selected' : '' ?>>Rascunhos</option>
    <option value="scheduled"<?= $filters['status'] === 'scheduled' ? ' selected' : '' ?>>Agendados</option>
  </select>
  <select class="select" name="cat" aria-label="Categoria">
    <option value="">Todas as categorias</option>
    <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $filters['cat'] === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
  </select>
  <input type="hidden" name="sort" value="<?= e($lp['sort']) ?>"><input type="hidden" name="dir" value="<?= e($lp['dir']) ?>">
  <button class="btn btn-soft" type="submit"><?= icon('filter') ?> Filtrar</button>
  <?php if ($hasFilter): ?><a class="btn btn-ghost" href="<?= e(url('admin/videos')) ?>">Limpar</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="panel empty-state">
    <?= icon('film') ?>
    <p><?= $hasFilter ? 'Nenhum título encontrado com esses filtros.' : 'Nenhum título cadastrado ainda.' ?></p>
    <?php if (!$hasFilter): ?><a class="btn btn-primary" href="<?= e(url('admin/video-edit')) ?>"><?= icon('plus') ?> Cadastrar o primeiro título</a><?php endif; ?>
  </div>
<?php else: ?>
<form method="post" action="<?= e($listUrl) ?>" data-bulk>
  <?= csrf_field() ?>
  <div class="bulk-bar" role="region" aria-label="Ações em massa">
    <strong><span data-count>0</span> selecionado(s)</strong>
    <button class="btn btn-soft btn-sm" type="submit" name="bulk" value="publish"><?= icon('check') ?> Publicar</button>
    <button class="btn btn-soft btn-sm" type="submit" name="bulk" value="draft"><?= icon('eye-off') ?> Rascunho</button>
    <button class="btn btn-soft btn-sm" type="submit" name="bulk" value="feature"><?= icon('star') ?> Destacar</button>
    <button class="btn btn-soft btn-sm" type="submit" name="bulk" value="unfeature">Remover destaque</button>
    <button class="btn btn-danger btn-sm" type="submit" name="bulk" value="delete" data-confirm="Excluir os títulos selecionados? Imagens, vídeos enviados e legendas também serão apagados. Esta ação não pode ser desfeita." data-confirm-ok="Excluir"><?= icon('trash') ?> Excluir</button>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr>
        <th scope="col" style="width:36px"><input type="checkbox" class="bulk-all" aria-label="Selecionar todos"></th>
        <?= sort_th('Título', 'title', $lp, $keep) ?>
        <?= sort_th('Tipo', 'kind', $lp, $keep) ?>
        <?= sort_th('Status', 'status', $lp, $keep) ?>
        <?= sort_th('Acesso', 'min_plan', $lp, $keep) ?>
        <?= sort_th('Ano', 'year', $lp, $keep) ?>
        <?= sort_th('Views', 'views', $lp, $keep) ?>
        <?= sort_th('Criado em', 'created_at', $lp, $keep) ?>
        <th scope="col"><span class="sr-only">Ações</span></th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $v): $id = (int)$v['id']; ?>
        <tr>
          <td><input type="checkbox" class="bulk-check" name="ids[]" value="<?= $id ?>" aria-label="Selecionar <?= e($v['title']) ?>"></td>
          <td>
            <div class="cell-title">
              <img class="cell-thumb" src="<?= e(img_url($v['poster'], $v['title'], 'poster')) ?>" alt="" loading="lazy" width="44" height="62">
              <div>
                <strong><a href="<?= e(url('admin/video-edit', ['id' => $id])) ?>"><?= e($v['title']) ?></a></strong>
                <small><?= e($v['slug']) ?><?= $v['kind'] === 'series' ? ' · ' . (int)$v['ep_count'] . ' ep.' : '' ?></small>
              </div>
            </div>
          </td>
          <td><span class="badge"><?= $v['kind'] === 'series' ? icon('tv', 'icon-sm') . ' Série' : icon('film', 'icon-sm') . ' Filme' ?></span></td>
          <td><?= status_badge($v['status']) ?><?= $v['status'] === 'scheduled' && $v['publish_at'] ? '<br><small class="muted">' . e(fmt_date($v['publish_at'], true)) . '</small>' : '' ?>
            <?= $v['featured'] ? '<span class="badge badge-accent" title="Em destaque">' . icon('star', 'icon-sm') . ' Destaque</span>' : '' ?></td>
          <td><span class="badge<?= (int)$v['min_plan'] > 0 ? ' badge-info' : '' ?>"><?= e(CAT_PLAN_LABELS[(int)$v['min_plan']] ?? '—') ?></span></td>
          <td><?= $v['year'] ? (int)$v['year'] : '—' ?></td>
          <td class="num"><?= number_format((int)$v['views'], 0, ',', '.') ?></td>
          <td><?= e(fmt_date($v['created_at'])) ?></td>
          <td>
            <div class="actions">
              <a class="icon-btn" href="<?= e(url('admin/video-edit', ['id' => $id])) ?>" title="Editar" aria-label="Editar <?= e($v['title']) ?>"><?= icon('pencil') ?></a>
              <?php if ($v['kind'] === 'series'): ?><a class="icon-btn" href="<?= e(url('admin/episodes', ['video' => $id])) ?>" title="Temporadas e episódios" aria-label="Episódios de <?= e($v['title']) ?>"><?= icon('layers') ?></a><?php endif; ?>
              <a class="icon-btn" href="<?= e($v['kind'] === 'series' ? url('serie', ['slug' => $v['slug']]) : url('detalhes', ['slug' => $v['slug']])) ?>" target="_blank" rel="noopener" title="Ver no site" aria-label="Ver <?= e($v['title']) ?> no site"><?= icon('external') ?></a>
              <button class="icon-btn" type="submit" name="row" value="toggle:<?= $id ?>" title="<?= $v['status'] === 'published' ? 'Voltar para rascunho' : 'Publicar' ?>" aria-label="<?= $v['status'] === 'published' ? 'Voltar para rascunho' : 'Publicar' ?>: <?= e($v['title']) ?>"><?= icon($v['status'] === 'published' ? 'eye-off' : 'eye') ?></button>
              <button class="icon-btn" type="submit" name="row" value="delete:<?= $id ?>" title="Excluir" aria-label="Excluir <?= e($v['title']) ?>" data-confirm="Excluir “<?= e($v['title']) ?>”? Imagens, vídeos enviados e legendas também serão apagados." data-confirm-ok="Excluir"><?= icon('trash') ?></button>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</form>
<?= pagination_html($pg, array_filter(array_merge($keep, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir']])), url('admin/videos')) ?>
<?php endif; ?>
<?php admin_footer(); ?>
