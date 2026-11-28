<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require __DIR__ . '/_catalog.php';
$user = require_admin('videos');

$vid = (int)($_GET['video'] ?? 0);
$video = $vid ? db_one('SELECT id, title, slug, kind FROM videos WHERE id = ?', [$vid]) : null;
if (!$video) abort(404, 'Série não encontrada.');
if ($video['kind'] !== 'series') admin_done('error', 'Este título é um filme: a fonte do vídeo é configurada na tela de edição.', url('admin/video-edit', ['id' => $vid]));
$base = url('admin/episodes', ['video' => $vid]);

function ep_season(int $id, int $vid): ?array
{
    return $id ? db_one('SELECT * FROM seasons WHERE id = ? AND video_id = ?', [$id, $vid]) : null;
}

function ep_episode(int $id, int $vid): ?array
{
    return $id ? db_one('SELECT * FROM episodes WHERE id = ? AND video_id = ?', [$id, $vid]) : null;
}

function ep_source_badge(array $ep): string
{
    if (empty($ep['source_value'])) return '<span class="badge badge-warning">Sem vídeo</span>';
    return '<span class="badge">' . e(['file' => 'Arquivo enviado', 'external' => 'Link externo', 'embed' => 'Embed'][$ep['source_type']] ?? $ep['source_type']) . '</span>';
}

$errors = [];
$epForm = null; // dados do formulário de episódio quando houver erro de validação

if (is_post()) {
    csrf_check();
    $action = post_str('action', 30);

    if ($action === 'save_season') {
        $sid = (int)($_POST['season_id'] ?? 0);
        $season = ep_season($sid, $vid);
        if ($sid && !$season) admin_done('error', 'Temporada não encontrada.', $base);
        $num = cat_post_int('number', 1, 999);
        $stitle = post_str('title', 120);
        if ($num === null || $num === -1) admin_done('error', 'Informe o número da temporada (1 a 999).', $base . '#temporadas');
        if ((int)db_val('SELECT COUNT(*) FROM seasons WHERE video_id = ? AND number = ? AND id <> ?', [$vid, $num, $sid]) > 0) admin_done('error', "A temporada $num já existe nesta série.", $base . '#temporadas');
        if ($season) {
            db_exec('UPDATE seasons SET number = ?, title = ? WHERE id = ?', [$num, $stitle, $sid]);
            activity_log('season.update', 'video', $vid, "T$num");
            admin_done('success', 'Temporada atualizada.', $base . '#temporadas');
        }
        $order = (int)db_val('SELECT COALESCE(MAX(sort_order), 0) FROM seasons WHERE video_id = ?', [$vid]) + 1;
        $sid = db_insert('INSERT INTO seasons (video_id, number, title, sort_order) VALUES (?,?,?,?)', [$vid, $num, $stitle, $order]);
        activity_log('season.create', 'video', $vid, "T$num");
        admin_done('success', 'Temporada criada. Agora adicione os episódios.', url('admin/episodes', ['video' => $vid, 'season' => $sid]) . '#episodio');
    }

    if ($action === 'delete_season') {
        $season = ep_season((int)($_POST['season_id'] ?? 0), $vid);
        if ($season) {
            $epIds = array_map('intval', array_column(db_all('SELECT id FROM episodes WHERE season_id = ?', [$season['id']]), 'id'));
            $assets = cat_collect_assets([], $epIds);
            if ($epIds) db_exec('DELETE FROM subtitles WHERE episode_id IN (' . db_in($epIds) . ')', $epIds);
            db_exec('DELETE FROM episodes WHERE season_id = ?', [$season['id']]);
            db_exec('DELETE FROM seasons WHERE id = ?', [$season['id']]);
            cat_purge_assets($assets);
            activity_log('season.delete', 'video', $vid, 'T' . $season['number']);
        }
        admin_done('success', 'Temporada excluída.', $base . '#temporadas');
    }

    if ($action === 'delete_episode') {
        $ep = ep_episode((int)($_POST['episode_id'] ?? 0), $vid);
        if ($ep) {
            $assets = cat_collect_assets([], [(int)$ep['id']]);
            db_exec('DELETE FROM subtitles WHERE episode_id = ?', [$ep['id']]);
            db_exec('DELETE FROM episodes WHERE id = ?', [$ep['id']]);
            cat_purge_assets($assets);
            activity_log('episode.delete', 'video', $vid, $ep['title']);
        }
        admin_done('success', 'Episódio excluído.', $base);
    }

    if ($action === 'add_subtitle' || $action === 'delete_subtitle') {
        $ep = ep_episode((int)($_POST['episode_id'] ?? 0), $vid);
        if (!$ep) admin_done('error', 'Episódio não encontrado.', $base);
        $back = url('admin/episodes', ['video' => $vid, 'edit_episode' => $ep['id']]) . '#legendas';
        if ($action === 'add_subtitle') {
            try {
                cat_save_subtitle('sub_file', $vid, (int)$ep['id'], post_str('sub_lang', 10), post_str('sub_label', 40));
                activity_log('subtitle.add', 'video', $vid, 'ep ' . $ep['id']);
                admin_done('success', 'Legenda enviada.', $back);
            } catch (RuntimeException $ex) {
                admin_done('error', $ex->getMessage(), $back);
            }
        }
        $sub = db_one('SELECT * FROM subtitles WHERE id = ? AND video_id = ? AND episode_id = ?', [(int)($_POST['subtitle_id'] ?? 0), $vid, $ep['id']]);
        if ($sub) {
            db_exec('DELETE FROM subtitles WHERE id = ?', [$sub['id']]);
            cat_delete_subtitle_file($sub['file']);
        }
        admin_done('success', 'Legenda removida.', $back);
    }

    if ($action === 'save_episode') {
        $eid = (int)($_POST['episode_id'] ?? 0);
        $ep = ep_episode($eid, $vid);
        if ($eid && !$ep) admin_done('error', 'Episódio não encontrado.', $base);
        $season = ep_season((int)($_POST['season_id'] ?? 0), $vid);
        $num = cat_post_int('number', 1, 9999);
        $etitle = post_str('title', 160);
        $syn = post_str('synopsis', 3000);
        $dur = cat_post_int('duration_min', 1, 65535);
        $iStart = cat_post_int('intro_start', 0, 65535);
        $iEnd = cat_post_int('intro_end', 0, 65535);
        $epForm = ['id' => $eid, 'season_id' => (int)($_POST['season_id'] ?? 0), 'number' => post_str('number', 6), 'title' => $etitle, 'synopsis' => $syn,
            'duration_min' => post_str('duration_min', 6), 'intro_start' => post_str('intro_start', 6), 'intro_end' => post_str('intro_end', 6)];

        if (!$season) $errors[] = 'Selecione a temporada.';
        if ($num === null || $num === -1) $errors[] = 'Informe o número do episódio (1 a 9999).';
        if ($etitle === '') $errors[] = 'Informe o título do episódio.';
        if ($dur === -1) $errors[] = 'A duração deve ser um número de minutos entre 1 e 65535.';
        if ($iStart === -1 || $iEnd === -1) $errors[] = 'Os tempos da abertura devem ser segundos entre 0 e 65535.';
        elseif (($iStart === null) !== ($iEnd === null)) $errors[] = 'Informe início e fim da abertura (ou deixe ambos em branco).';
        elseif ($iStart !== null && $iEnd <= $iStart) $errors[] = 'O fim da abertura deve ser maior que o início.';
        if ($season && $num > 0 && (int)db_val('SELECT COUNT(*) FROM episodes WHERE season_id = ? AND number = ? AND id <> ?', [$season['id'], $num, $eid]) > 0) $errors[] = "O episódio $num já existe nesta temporada.";
        $srcErr = null;
        [$srcType, $srcValue] = cat_read_source($ep['source_type'] ?? null, $ep['source_value'] ?? null, $srcErr);
        if ($srcErr) $errors[] = $srcErr;

        $newThumb = null;
        if (!$errors) {
            try {
                $newThumb = handle_image_upload('thumb', 'thumb');
            } catch (RuntimeException $ex) {
                $errors[] = $ex->getMessage();
            }
        }
        if (!$errors) {
            $thumb = $ep['thumb'] ?? null;
            $oldThumb = null;
            if ($newThumb) {
                $oldThumb = $thumb;
                $thumb = $newThumb;
            } elseif (!empty($_POST['remove_thumb'])) {
                $oldThumb = $thumb;
                $thumb = null;
            }
            try {
                if ($ep) {
                    $order = (int)$ep['sort_order'];
                    if ((int)$ep['season_id'] !== (int)$season['id']) $order = (int)db_val('SELECT COALESCE(MAX(sort_order), 0) FROM episodes WHERE season_id = ?', [$season['id']]) + 1;
                    db_exec('UPDATE episodes SET season_id=?, number=?, title=?, synopsis=?, duration_min=?, thumb=?, source_type=?, source_value=?, intro_start=?, intro_end=?, sort_order=? WHERE id=?',
                        [$season['id'], $num, $etitle, $syn !== '' ? $syn : null, $dur, $thumb, $srcType, $srcValue, $iStart, $iEnd, $order, $eid]);
                } else {
                    $order = (int)db_val('SELECT COALESCE(MAX(sort_order), 0) FROM episodes WHERE season_id = ?', [$season['id']]) + 1;
                    $eid = db_insert('INSERT INTO episodes (season_id, video_id, number, title, synopsis, duration_min, thumb, source_type, source_value, intro_start, intro_end, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                        [$season['id'], $vid, $num, $etitle, $syn !== '' ? $syn : null, $dur, $thumb, $srcType, $srcValue, $iStart, $iEnd, $order]);
                }
            } catch (Throwable $ex) {
                delete_image($newThumb);
                error_log('episodes: ' . $ex->getMessage());
                $errors[] = 'Não foi possível salvar o episódio. Tente novamente.';
            }
            if (!$errors) {
                delete_image($oldThumb);
                if ($ep) cat_release_source($ep['source_type'], $ep['source_value'], $srcType, $srcValue);
                activity_log($ep ? 'episode.update' : 'episode.create', 'video', $vid, $etitle);
                admin_done('success', $ep ? 'Episódio atualizado.' : 'Episódio criado.', $base . '#temporada-' . (int)$season['id']);
            }
        }
    }
}

// ---------- Estado da tela ----------
$tree = series_tree($vid);
$seasonEdit = ep_season((int)($_GET['edit_season'] ?? 0), $vid);
$editEp = null;
if (!$epForm) {
    $editEp = ep_episode((int)($_GET['edit_episode'] ?? 0), $vid);
    if ($editEp) {
        $epForm = ['id' => (int)$editEp['id'], 'season_id' => (int)$editEp['season_id'], 'number' => $editEp['number'], 'title' => $editEp['title'], 'synopsis' => $editEp['synopsis'] ?? '',
            'duration_min' => $editEp['duration_min'] ?? '', 'intro_start' => $editEp['intro_start'] ?? '', 'intro_end' => $editEp['intro_end'] ?? ''];
    } else {
        $pre = ep_season((int)($_GET['season'] ?? 0), $vid);
        if ($pre) {
            $next = (int)db_val('SELECT COALESCE(MAX(number), 0) FROM episodes WHERE season_id = ?', [$pre['id']]) + 1;
            $epForm = ['id' => 0, 'season_id' => (int)$pre['id'], 'number' => $next, 'title' => '', 'synopsis' => '', 'duration_min' => '', 'intro_start' => '', 'intro_end' => ''];
        }
    }
} else {
    $editEp = $epForm['id'] ? ep_episode($epForm['id'], $vid) : null;
}
$source = cat_source_state($editEp);
$nextSeasonNumber = $tree ? max(array_map(fn($s) => (int)$s['number'], $tree)) + 1 : 1;
$epSubs = $editEp ? db_all('SELECT id, lang, label FROM subtitles WHERE video_id = ? AND episode_id = ? ORDER BY id', [$vid, $editEp['id']]) : [];

admin_header('Episódios: ' . $video['title'], 'videos', [
    'css' => ['admin-catalog.css'],
    'subtitle' => count($tree) . ' temporada(s) · ' . array_sum(array_map(fn($s) => count($s['episodes']), $tree)) . ' episódio(s)',
    'actions' => '<a class="btn btn-ghost" href="' . e(url('admin/videos')) . '">' . icon('arrow-left') . ' Títulos</a>'
        . '<a class="btn btn-soft" href="' . e(url('admin/video-edit', ['id' => $vid])) . '">' . icon('pencil') . ' Editar série</a>',
]);
?>
<div class="alert alert-info" role="note"><?= icon('info') ?> <strong>Direitos autorais:</strong> publique apenas conteúdo próprio ou devidamente licenciado.</div>
<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><strong>Não foi possível salvar o episódio:</strong>
    <ul class="error-list"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if ($epForm): ?>
<section class="form-card" id="episodio" aria-labelledby="h-ep">
  <h3 id="h-ep"><?= icon('film') ?> <?= $epForm['id'] ? 'Editar episódio' : 'Novo episódio' ?></h3>
  <form method="post" action="<?= e($base) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_episode"><input type="hidden" name="episode_id" value="<?= (int)$epForm['id'] ?>">
    <div class="form-row">
      <div class="field"><label for="ep-season">Temporada</label>
        <select class="select" id="ep-season" name="season_id" required>
          <?php foreach ($tree as $s): ?><option value="<?= (int)$s['id'] ?>"<?= (int)$epForm['season_id'] === (int)$s['id'] ? ' selected' : '' ?>>Temporada <?= (int)$s['number'] ?><?= $s['title'] !== '' ? ' — ' . e($s['title']) : '' ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label for="ep-number">Número</label><input class="input" id="ep-number" name="number" type="number" min="1" max="9999" required value="<?= e($epForm['number']) ?>"></div>
      <div class="field"><label for="ep-duration">Duração (min)</label><input class="input" id="ep-duration" name="duration_min" type="number" min="1" max="65535" value="<?= e($epForm['duration_min']) ?>"></div>
    </div>
    <div class="field"><label for="ep-title">Título *</label><input class="input" id="ep-title" name="title" maxlength="160" required value="<?= e($epForm['title']) ?>"></div>
    <div class="field"><label for="ep-synopsis">Sinopse</label><textarea class="textarea" id="ep-synopsis" name="synopsis" maxlength="3000" rows="3"><?= e($epForm['synopsis']) ?></textarea></div>
    <div class="ep-media">
      <div class="field"><span class="label">Miniatura (16:9)</span>
        <img class="img-preview wide" id="thumbPreview" src="<?= e(img_url($editEp['thumb'] ?? null, $epForm['title'], 'backdrop')) ?>" data-default="<?= e(img_url($editEp['thumb'] ?? null, $epForm['title'], 'backdrop')) ?>" alt="Pré-visualização da miniatura">
        <input class="input" type="file" name="thumb" accept="image/jpeg,image/png,image/webp" aria-label="Enviar miniatura" data-preview="#thumbPreview">
        <?php if (!empty($editEp['thumb'])): ?><label class="check"><input type="checkbox" name="remove_thumb" value="1"> Remover miniatura atual</label><?php endif; ?></div>
      <div>
        <span class="label">Fonte do vídeo</span>
        <?= cat_source_box('ep', $source) ?>
        <div class="form-row intro-row">
          <div class="field"><label for="ep-is">Abertura: início (s)</label><input class="input" id="ep-is" name="intro_start" type="number" min="0" max="65535" value="<?= e($epForm['intro_start']) ?>"></div>
          <div class="field"><label for="ep-ie">Abertura: fim (s)</label><input class="input" id="ep-ie" name="intro_end" type="number" min="0" max="65535" value="<?= e($epForm['intro_end']) ?>"></div>
        </div>
      </div>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar episódio</button>
      <a class="btn btn-ghost" href="<?= e($base) ?>">Cancelar</a>
    </div>
  </form>
</section>
<?php if ($editEp) echo '<div id="legendas">' . cat_subtitles_card($vid, (int)$editEp['id'], $epSubs, $base) . '</div>'; ?>
<?php endif; ?>

<section class="form-card" id="temporadas" aria-labelledby="h-seasons">
  <h3 id="h-seasons"><?= icon('layers') ?> Temporadas</h3>
  <?php if ($tree): ?>
    <p class="field-hint">Arraste pela alça (ou use as setas) para reordenar as temporadas.</p>
    <ul class="sortable-list" data-reorder="seasons" data-parent="<?= $vid ?>">
      <?php foreach ($tree as $s): ?>
        <li class="sortable-item" data-id="<?= (int)$s['id'] ?>">
          <span class="drag-handle" aria-hidden="true"><?= icon('grip') ?></span>
          <div class="grow"><strong>Temporada <?= (int)$s['number'] ?></strong><?= $s['title'] !== '' ? ' — ' . e($s['title']) : '' ?> <small class="muted">· <?= count($s['episodes']) ?> ep.</small></div>
          <div class="actions">
            <button type="button" class="icon-btn" data-move="-1" aria-label="Mover temporada <?= (int)$s['number'] ?> para cima"><?= icon('chevron-up') ?></button>
            <button type="button" class="icon-btn" data-move="1" aria-label="Mover temporada <?= (int)$s['number'] ?> para baixo"><?= icon('chevron-down') ?></button>
            <a class="btn btn-soft btn-sm" href="<?= e(url('admin/episodes', ['video' => $vid, 'season' => $s['id']])) ?>#episodio"><?= icon('plus') ?> Episódio</a>
            <a class="icon-btn" href="<?= e(url('admin/episodes', ['video' => $vid, 'edit_season' => $s['id']])) ?>#temporadas" aria-label="Editar temporada <?= (int)$s['number'] ?>"><?= icon('pencil') ?></a>
            <form method="post" action="<?= e($base) ?>" class="inline-form" data-confirm="Excluir a temporada <?= (int)$s['number'] ?> e todos os seus episódios (vídeos enviados e legendas também serão apagados)?">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete_season"><input type="hidden" name="season_id" value="<?= (int)$s['id'] ?>">
              <button class="icon-btn" type="submit" aria-label="Excluir temporada <?= (int)$s['number'] ?>"><?= icon('trash') ?></button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p class="muted">Nenhuma temporada ainda. Crie a primeira abaixo.</p>
  <?php endif; ?>
  <form method="post" action="<?= e($base) ?>" class="season-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_season"><input type="hidden" name="season_id" value="<?= (int)($seasonEdit['id'] ?? 0) ?>">
    <div class="field"><label for="se-number"><?= $seasonEdit ? 'Número' : 'Nova temporada: número' ?></label><input class="input" id="se-number" name="number" type="number" min="1" max="999" required value="<?= (int)($seasonEdit['number'] ?? $nextSeasonNumber) ?>"></div>
    <div class="field grow"><label for="se-title">Título (opcional)</label><input class="input" id="se-title" name="title" maxlength="120" value="<?= e($seasonEdit['title'] ?? '') ?>"></div>
    <div class="field"><button class="btn btn-primary" type="submit"><?= icon($seasonEdit ? 'save' : 'plus') ?> <?= $seasonEdit ? 'Salvar' : 'Adicionar' ?></button>
      <?php if ($seasonEdit): ?><a class="btn btn-ghost" href="<?= e($base) ?>#temporadas">Cancelar</a><?php endif; ?></div>
  </form>
</section>

<?php foreach ($tree as $s): ?>
<section class="form-card" id="temporada-<?= (int)$s['id'] ?>" aria-labelledby="h-s<?= (int)$s['id'] ?>">
  <h3 id="h-s<?= (int)$s['id'] ?>"><?= icon('tv') ?> Temporada <?= (int)$s['number'] ?><?= $s['title'] !== '' ? ' — ' . e($s['title']) : '' ?></h3>
  <?php if ($s['episodes']): ?>
    <ul class="sortable-list" data-reorder="episodes" data-parent="<?= (int)$s['id'] ?>">
      <?php foreach ($s['episodes'] as $ep): ?>
        <li class="sortable-item" data-id="<?= (int)$ep['id'] ?>">
          <span class="drag-handle" aria-hidden="true"><?= icon('grip') ?></span>
          <img class="cell-thumb wide" src="<?= e(img_url($ep['thumb'], $ep['title'], 'backdrop')) ?>" alt="" loading="lazy" width="80" height="45">
          <div class="grow"><strong>E<?= (int)$ep['number'] ?> · <?= e($ep['title']) ?></strong>
            <small class="muted"><?= $ep['duration_min'] ? ' · ' . e(fmt_duration((int)$ep['duration_min'])) : '' ?></small><br><?= ep_source_badge($ep) ?></div>
          <div class="actions">
            <button type="button" class="icon-btn" data-move="-1" aria-label="Mover episódio <?= (int)$ep['number'] ?> para cima"><?= icon('chevron-up') ?></button>
            <button type="button" class="icon-btn" data-move="1" aria-label="Mover episódio <?= (int)$ep['number'] ?> para baixo"><?= icon('chevron-down') ?></button>
            <a class="icon-btn" href="<?= e(url('admin/episodes', ['video' => $vid, 'edit_episode' => $ep['id']])) ?>#episodio" aria-label="Editar episódio <?= (int)$ep['number'] ?>"><?= icon('pencil') ?></a>
            <form method="post" action="<?= e($base) ?>" class="inline-form" data-confirm="Excluir o episódio “<?= e($ep['title']) ?>”? O vídeo enviado e as legendas também serão apagados.">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete_episode"><input type="hidden" name="episode_id" value="<?= (int)$ep['id'] ?>">
              <button class="icon-btn" type="submit" aria-label="Excluir episódio <?= (int)$ep['number'] ?>"><?= icon('trash') ?></button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p class="muted">Nenhum episódio nesta temporada.</p>
  <?php endif; ?>
  <p style="margin:14px 0 0"><a class="btn btn-soft btn-sm" href="<?= e(url('admin/episodes', ['video' => $vid, 'season' => $s['id']])) ?>#episodio"><?= icon('plus') ?> Adicionar episódio</a></p>
</section>
<?php endforeach; ?>
<?php admin_footer(['js' => ['upload.js', 'admin-video.js', 'admin-catalog.js']]); ?>
