<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require __DIR__ . '/_catalog.php';
$user = require_admin('videos');

$id = (int)($_GET['id'] ?? 0);
$video = $id ? db_one('SELECT * FROM videos WHERE id = ?', [$id]) : null;
if ($id && !$video) abort(404, 'Título não encontrado.');
$isNew = !$video;
$editUrl = $video ? url('admin/video-edit', ['id' => $id]) : url('admin/video-edit');

// ---------- Legendas (filmes) ----------
if (is_post() && $video && in_array($_POST['action'] ?? '', ['add_subtitle', 'delete_subtitle'], true)) {
    csrf_check();
    if ($video['kind'] !== 'movie') admin_done('error', 'Legendas de séries são gerenciadas por episódio.', $editUrl);
    if ($_POST['action'] === 'add_subtitle') {
        try {
            cat_save_subtitle('sub_file', $id, 0, post_str('sub_lang', 10), post_str('sub_label', 40));
            activity_log('subtitle.add', 'video', $id, post_str('sub_label', 40));
            admin_done('success', 'Legenda enviada.', $editUrl . '#legendas');
        } catch (RuntimeException $e) {
            admin_done('error', $e->getMessage(), $editUrl . '#legendas');
        }
    }
    $sub = db_one('SELECT * FROM subtitles WHERE id = ? AND video_id = ? AND episode_id = 0', [(int)($_POST['subtitle_id'] ?? 0), $id]);
    if ($sub) {
        db_exec('DELETE FROM subtitles WHERE id = ?', [$sub['id']]);
        cat_delete_subtitle_file($sub['file']);
        activity_log('subtitle.delete', 'video', $id, $sub['label']);
    }
    admin_done('success', 'Legenda removida.', $editUrl . '#legendas');
}

// ---------- Valores do formulário ----------
$allCats = db_all('SELECT id, name FROM categories ORDER BY sort_order, name');
$errors = [];
$kindGet = get_str('kind', 10) === 'series' ? 'series' : 'movie';
$f = [
    'kind' => $video['kind'] ?? $kindGet,
    'title' => $video['title'] ?? '', 'slug' => $video['slug'] ?? '', 'synopsis' => $video['synopsis'] ?? '',
    'year' => $video['year'] ?? '', 'duration_min' => $video['duration_min'] ?? '', 'age_rating' => $video['age_rating'] ?? 'L',
    'cast_list' => $video['cast_list'] ?? '', 'director' => $video['director'] ?? '', 'tags' => $video['tags'] ?? '',
    'trailer_url' => $video['trailer_url'] ?? '', 'status' => $video['status'] ?? 'draft',
    'publish_at' => !empty($video['publish_at']) ? date('Y-m-d\TH:i', strtotime($video['publish_at'])) : '',
    'featured' => (int)($video['featured'] ?? 0), 'min_plan' => (int)($video['min_plan'] ?? 0),
    'intro_start' => $video['intro_start'] ?? '', 'intro_end' => $video['intro_end'] ?? '',
    'categories' => $video ? array_map('intval', array_column(db_all('SELECT category_id FROM video_categories WHERE video_id = ?', [$id]), 'category_id')) : [],
];

if (is_post()) {
    csrf_check();
    $kind = $isNew ? (post_str('kind', 10) === 'series' ? 'series' : 'movie') : $video['kind'];
    $title = post_str('title', 160);
    $slugIn = post_str('slug', 180);
    $synopsis = post_str('synopsis', 5000);
    $year = cat_post_int('year', 1888, (int)date('Y') + 2);
    $duration = $kind === 'movie' ? cat_post_int('duration_min', 1, 65535) : null;
    $age = post_str('age_rating', 3);
    $cast = post_str('cast_list', 500);
    $director = post_str('director', 120);
    $tags = post_str('tags', 255);
    $trailer = post_str('trailer_url', 500);
    $status = post_str('status', 10);
    $publishRaw = post_str('publish_at', 20);
    $featured = !empty($_POST['featured']) ? 1 : 0;
    $minPlan = cat_post_int('min_plan', 0, 2);
    $introStart = $kind === 'movie' ? cat_post_int('intro_start', 0, 65535) : null;
    $introEnd = $kind === 'movie' ? cat_post_int('intro_end', 0, 65535) : null;
    $catIds = [];
    foreach ((array)($_POST['categories'] ?? []) as $c) {
        if (is_scalar($c) && (int)$c > 0) $catIds[] = (int)$c;
    }
    $catIds = array_values(array_unique($catIds));
    if ($catIds) $catIds = array_map('intval', array_column(db_all('SELECT id FROM categories WHERE id IN (' . db_in($catIds) . ')', $catIds), 'id'));

    $f = array_merge($f, [
        'kind' => $kind, 'title' => $title, 'slug' => $slugIn, 'synopsis' => $synopsis, 'year' => post_str('year', 8),
        'duration_min' => post_str('duration_min', 8), 'age_rating' => $age, 'cast_list' => $cast, 'director' => $director, 'tags' => $tags,
        'trailer_url' => $trailer, 'status' => $status, 'publish_at' => $publishRaw, 'featured' => $featured, 'min_plan' => (int)$minPlan,
        'intro_start' => post_str('intro_start', 8), 'intro_end' => post_str('intro_end', 8), 'categories' => $catIds,
    ]);

    if ($title === '') $errors[] = 'Informe o título.';
    if ($year === -1) $errors[] = 'Ano inválido.';
    if ($duration === -1) $errors[] = 'A duração deve ser um número de minutos entre 1 e 65535.';
    if (!in_array($age, CAT_AGES, true)) $errors[] = 'Classificação etária inválida.';
    if ($minPlan === null || $minPlan === -1) $errors[] = 'Nível de acesso inválido.';
    if (!in_array($status, ['draft', 'published', 'scheduled'], true)) $errors[] = 'Status inválido.';
    if ($trailer !== '' && (!cat_https_url($trailer, 500) || !youtube_embed($trailer))) $errors[] = 'O trailer deve ser uma URL https do YouTube.';
    if ($introStart === -1 || $introEnd === -1) $errors[] = 'Os tempos da abertura devem ser segundos entre 0 e 65535.';
    elseif (($introStart === null) !== ($introEnd === null)) $errors[] = 'Informe início e fim da abertura (ou deixe ambos em branco).';
    elseif ($introStart !== null && $introEnd <= $introStart) $errors[] = 'O fim da abertura deve ser maior que o início.';

    $publishAt = null;
    if ($status === 'scheduled') {
        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $publishRaw);
        if (!$dt || $dt->format('Y-m-d\TH:i') !== $publishRaw) $errors[] = 'Informe a data e hora da publicação agendada.';
        elseif ($dt->getTimestamp() <= time()) $errors[] = 'A data de publicação agendada deve estar no futuro.';
        else $publishAt = $dt->format('Y-m-d H:i:s');
    }

    $srcType = 'external';
    $srcValue = null;
    if ($kind === 'movie') {
        $srcErr = null;
        [$srcType, $srcValue] = cat_read_source($video['source_type'] ?? null, $video['source_value'] ?? null, $srcErr);
        if ($srcErr) $errors[] = $srcErr;
        elseif ($status !== 'draft' && !$srcValue) $errors[] = 'Para publicar ou agendar um filme, informe a fonte do vídeo (arquivo, link ou embed).';
    } elseif ($status !== 'draft') {
        $hasEp = $video && (int)db_val("SELECT COUNT(*) FROM episodes WHERE video_id = ? AND source_value IS NOT NULL AND source_value <> ''", [$id]) > 0;
        if (!$hasEp) $errors[] = 'Para publicar uma série, cadastre ao menos um episódio com vídeo. Salve como rascunho, adicione os episódios e depois publique.';
    }

    $newPoster = $newBackdrop = null;
    if (!$errors) {
        try {
            $newPoster = handle_image_upload('poster', 'poster');
            $newBackdrop = handle_image_upload('backdrop', 'backdrop');
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
            delete_image($newPoster);
            $newPoster = null;
        }
    }

    if (!$errors) {
        $poster = $video['poster'] ?? null;
        $backdrop = $video['backdrop'] ?? null;
        $oldPoster = $oldBackdrop = null;
        if ($newPoster) {
            $oldPoster = $poster;
            $poster = $newPoster;
        } elseif (!empty($_POST['remove_poster'])) {
            $oldPoster = $poster;
            $poster = null;
        }
        if ($newBackdrop) {
            $oldBackdrop = $backdrop;
            $backdrop = $newBackdrop;
        } elseif (!empty($_POST['remove_backdrop'])) {
            $oldBackdrop = $backdrop;
            $backdrop = null;
        }
        $slug = unique_slug('videos', $slugIn !== '' ? $slugIn : $title, (int)$id);
        $pdo = db();
        $newId = $id;
        try {
            $pdo->beginTransaction();
            $vals = [$title, $slug, $synopsis !== '' ? $synopsis : null, $year, $duration, $age, $cast, $director, $tags, $poster, $backdrop,
                $trailer !== '' ? $trailer : null, $introStart, $introEnd, $status, $publishAt, $featured, $minPlan];
            if ($isNew) {
                $newId = db_insert('INSERT INTO videos (title, slug, synopsis, year, duration_min, age_rating, cast_list, director, tags, poster, backdrop, trailer_url,
                    intro_start, intro_end, status, publish_at, featured, min_plan, kind, source_type, source_value, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    array_merge($vals, [$kind, $srcType, $srcValue, (int)$user['id']]));
            } else {
                $sets = 'title=?, slug=?, synopsis=?, year=?, duration_min=?, age_rating=?, cast_list=?, director=?, tags=?, poster=?, backdrop=?, trailer_url=?,
                    intro_start=?, intro_end=?, status=?, publish_at=?, featured=?, min_plan=?';
                $p = $vals;
                if ($kind === 'movie') {
                    $sets .= ', source_type=?, source_value=?';
                    array_push($p, $srcType, $srcValue);
                }
                $p[] = $id;
                db_exec("UPDATE videos SET $sets WHERE id = ?", $p);
            }
            db_exec('DELETE FROM video_categories WHERE video_id = ?', [$newId]);
            foreach ($catIds as $cid) db_exec('INSERT INTO video_categories (video_id, category_id) VALUES (?,?)', [$newId, $cid]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            delete_image($newPoster);
            delete_image($newBackdrop);
            error_log('video-edit: ' . $e->getMessage());
            $errors[] = $e instanceof PDOException && $e->getCode() === '23000' ? 'Já existe um título com esse endereço (slug). Tente outro.' : 'Não foi possível salvar o título. Tente novamente.';
        }
        if (!$errors) {
            delete_image($oldPoster);
            delete_image($oldBackdrop);
            if ($kind === 'movie' && !$isNew) cat_release_source($video['source_type'], $video['source_value'], $srcType, $srcValue);
            activity_log($isNew ? 'video.create' : 'video.update', 'video', (int)$newId, $title);
            if ($isNew && $kind === 'series') admin_done('success', 'Série criada. Agora adicione as temporadas e episódios.', url('admin/episodes', ['video' => $newId]));
            admin_done('success', $isNew ? 'Título criado com sucesso.' : 'Título atualizado.', url('admin/video-edit', ['id' => $newId]));
        }
    }
}

$kind = $f['kind'];
$source = cat_source_state($video);
$subs = $video && $kind === 'movie' ? db_all('SELECT id, lang, label FROM subtitles WHERE video_id = ? AND episode_id = 0 ORDER BY id', [$id]) : [];
$pageTitle = $isNew ? 'Novo título' : 'Editar título';
$actions = '<a class="btn btn-ghost" href="' . e(url('admin/videos')) . '">' . icon('arrow-left') . ' Voltar</a>';
if ($video) {
    $actions .= '<a class="btn btn-soft" href="' . e($kind === 'series' ? url('serie', ['slug' => $video['slug']]) : url('detalhes', ['slug' => $video['slug']])) . '" target="_blank" rel="noopener">' . icon('external') . ' Ver no site</a>';
    if ($kind === 'series') $actions .= '<a class="btn btn-soft" href="' . e(url('admin/episodes', ['video' => $id])) . '">' . icon('layers') . ' Episódios</a>';
}
$actions .= '<button class="btn btn-primary" type="submit" form="videoForm">' . icon('save') . ' Salvar</button>';

admin_header($pageTitle, 'videos', ['css' => ['admin-catalog.css'], 'actions' => $actions]);
?>
<div class="alert alert-info" role="note"><?= icon('info') ?> <strong>Direitos autorais:</strong> publique apenas conteúdo próprio ou devidamente licenciado. Você é responsável pelos títulos que disponibiliza.</div>
<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><strong>Não foi possível salvar:</strong>
    <ul class="error-list"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form id="videoForm" method="post" action="<?= e($editUrl) ?>" enctype="multipart/form-data" data-video-form>
  <?= csrf_field() ?>
  <div class="form-grid">
    <div>
      <section class="form-card" aria-labelledby="h-info">
        <h3 id="h-info"><?= icon('film') ?> Informações</h3>
        <?php if ($isNew): ?>
          <fieldset class="field kind-field"><legend class="label">Tipo</legend>
            <label class="check"><input type="radio" name="kind" value="movie" data-kind<?= $kind === 'movie' ? ' checked' : '' ?>> Filme</label>
            <label class="check"><input type="radio" name="kind" value="series" data-kind<?= $kind === 'series' ? ' checked' : '' ?>> Série</label>
          </fieldset>
        <?php else: ?>
          <input type="hidden" name="kind" value="<?= e($kind) ?>" data-kind>
          <p><span class="badge"><?= $kind === 'series' ? icon('tv', 'icon-sm') . ' Série' : icon('film', 'icon-sm') . ' Filme' ?></span> <small class="muted">O tipo não pode ser alterado depois de criado.</small></p>
        <?php endif; ?>
        <div class="field"><label for="title">Título *</label><input class="input" id="title" name="title" maxlength="160" required value="<?= e($f['title']) ?>" data-slug-source></div>
        <div class="field"><label for="slug">Endereço (slug)</label><input class="input" id="slug" name="slug" maxlength="180" value="<?= e($f['slug']) ?>" data-slug data-auto="<?= $isNew || $f['slug'] === '' ? '1' : '0' ?>" placeholder="gerado automaticamente a partir do título">
          <div class="field-hint">Parte do link público do título. Se já existir outro igual, um número é acrescentado.</div></div>
        <div class="field"><label for="synopsis">Sinopse</label><textarea class="textarea" id="synopsis" name="synopsis" maxlength="5000" rows="5"><?= e($f['synopsis']) ?></textarea></div>
        <div class="form-row">
          <div class="field"><label for="year">Ano</label><input class="input" id="year" name="year" type="number" min="1888" max="<?= (int)date('Y') + 2 ?>" value="<?= e($f['year']) ?>"></div>
          <div class="field" data-only-kind="movie"><label for="duration_min">Duração (minutos)</label><input class="input" id="duration_min" name="duration_min" type="number" min="1" max="65535" value="<?= e($f['duration_min']) ?>"></div>
          <div class="field"><label for="age_rating">Classificação indicativa</label>
            <select class="select" id="age_rating" name="age_rating"><?php foreach (CAT_AGES as $a): ?><option value="<?= $a ?>"<?= $f['age_rating'] === $a ? ' selected' : '' ?>><?= e(age_label($a)) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="field"><label for="cast_list">Elenco</label><input class="input" id="cast_list" name="cast_list" maxlength="500" value="<?= e($f['cast_list']) ?>" placeholder="Nomes separados por vírgula"></div>
        <div class="form-row">
          <div class="field"><label for="director">Direção</label><input class="input" id="director" name="director" maxlength="120" value="<?= e($f['director']) ?>"></div>
          <div class="field"><label for="tags">Tags</label><input class="input" id="tags" name="tags" maxlength="255" value="<?= e($f['tags']) ?>" placeholder="separadas por vírgula"></div>
        </div>
      </section>

      <section class="form-card" aria-labelledby="h-cats">
        <h3 id="h-cats"><?= icon('tag') ?> Categorias</h3>
        <?php if ($allCats): ?>
          <div class="cat-picker">
            <?php foreach ($allCats as $c): ?>
              <label><input type="checkbox" name="categories[]" value="<?= (int)$c['id'] ?>"<?= in_array((int)$c['id'], $f['categories'], true) ? ' checked' : '' ?>><span><?= e($c['name']) ?></span></label>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <p class="muted">Nenhuma categoria cadastrada. <a href="<?= e(url('admin/categories')) ?>"><u>Criar categorias</u></a></p>
        <?php endif; ?>
      </section>

      <section class="form-card" data-only-kind="movie" aria-labelledby="h-src">
        <h3 id="h-src"><?= icon('play') ?> Fonte do vídeo</h3>
        <?= cat_source_box('movie', $source) ?>
        <div class="form-row intro-row">
          <div class="field"><label for="intro_start">Abertura: início (segundos)</label><input class="input" id="intro_start" name="intro_start" type="number" min="0" max="65535" value="<?= e($f['intro_start']) ?>"></div>
          <div class="field"><label for="intro_end">Abertura: fim (segundos)</label><input class="input" id="intro_end" name="intro_end" type="number" min="0" max="65535" value="<?= e($f['intro_end']) ?>"></div>
        </div>
        <div class="field-hint">Opcional. Habilita o botão “Pular abertura” no player entre esses dois instantes.</div>
      </section>

      <section class="form-card" data-only-kind="series" aria-labelledby="h-eps">
        <h3 id="h-eps"><?= icon('layers') ?> Temporadas e episódios</h3>
        <?php if ($video): ?>
          <p>Gerencie as temporadas, os episódios e as fontes de vídeo de cada episódio.</p>
          <a class="btn btn-soft" href="<?= e(url('admin/episodes', ['video' => $id])) ?>"><?= icon('layers') ?> Gerenciar episódios</a>
        <?php else: ?>
          <p class="muted">Depois de salvar a série, você será levado à tela de temporadas e episódios.</p>
        <?php endif; ?>
      </section>
    </div>

    <aside>
      <section class="form-card" aria-labelledby="h-pub">
        <h3 id="h-pub"><?= icon('eye') ?> Publicação e acesso</h3>
        <div class="field"><label for="status">Status</label>
          <select class="select" id="status" name="status" data-status>
            <option value="draft"<?= $f['status'] === 'draft' ? ' selected' : '' ?>>Rascunho</option>
            <option value="published"<?= $f['status'] === 'published' ? ' selected' : '' ?>>Publicado</option>
            <option value="scheduled"<?= $f['status'] === 'scheduled' ? ' selected' : '' ?>>Agendado</option>
          </select></div>
        <div class="field" data-show-status="scheduled"><label for="publish_at">Publicar em</label><input class="input" id="publish_at" name="publish_at" type="datetime-local" value="<?= e($f['publish_at']) ?>">
          <div class="field-hint">Horário de Brasília. Precisa ser no futuro.</div></div>
        <div class="field"><label for="min_plan">Quem pode assistir</label>
          <select class="select" id="min_plan" name="min_plan"><?php foreach (CAT_PLAN_LABELS as $lvl => $lbl): ?><option value="<?= $lvl ?>"<?= (int)$f['min_plan'] === $lvl ? ' selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?></select>
          <div class="field-hint">Gratuito: todos os logados. Básico: assinantes Básico e Premium. Premium: somente Premium.</div></div>
        <label class="check"><input type="checkbox" name="featured" value="1"<?= $f['featured'] ? ' checked' : '' ?>> Destacar na home</label>
      </section>

      <section class="form-card" aria-labelledby="h-img">
        <h3 id="h-img"><?= icon('image') ?> Imagens e trailer</h3>
        <div class="field"><span class="label">Pôster (2:3)</span>
          <img class="img-preview" id="posterPreview" src="<?= e(img_url($video['poster'] ?? null, $f['title'], 'poster')) ?>" data-default="<?= e(img_url($video['poster'] ?? null, $f['title'], 'poster')) ?>" alt="Pré-visualização do pôster">
          <input class="input" type="file" name="poster" accept="image/jpeg,image/png,image/webp" aria-label="Enviar pôster" data-preview="#posterPreview">
          <?php if (!empty($video['poster'])): ?><label class="check"><input type="checkbox" name="remove_poster" value="1"> Remover pôster atual</label><?php endif; ?></div>
        <div class="field"><span class="label">Imagem de fundo (16:9)</span>
          <img class="img-preview wide" id="backdropPreview" src="<?= e(img_url($video['backdrop'] ?? null, $f['title'], 'backdrop')) ?>" data-default="<?= e(img_url($video['backdrop'] ?? null, $f['title'], 'backdrop')) ?>" alt="Pré-visualização da imagem de fundo">
          <input class="input" type="file" name="backdrop" accept="image/jpeg,image/png,image/webp" aria-label="Enviar imagem de fundo" data-preview="#backdropPreview">
          <?php if (!empty($video['backdrop'])): ?><label class="check"><input type="checkbox" name="remove_backdrop" value="1"> Remover imagem atual</label><?php endif; ?></div>
        <div class="field"><label for="trailer_url">Trailer (URL do YouTube)</label><input class="input" id="trailer_url" name="trailer_url" type="url" maxlength="500" value="<?= e($f['trailer_url']) ?>" placeholder="https://www.youtube.com/watch?v=..."></div>
        <div class="field-hint">JPG, PNG ou WebP até 8 MB. As imagens são redimensionadas automaticamente.</div>
      </section>
      <button class="btn btn-primary btn-block" type="submit"><?= icon('save') ?> Salvar</button>
    </aside>
  </div>
</form>

<?php if ($video && $kind === 'movie') echo '<div id="legendas">' . cat_subtitles_card($id, 0, $subs, $editUrl) . '</div>'; ?>
<?php admin_footer(['js' => ['upload.js', 'admin-video.js']]); ?>
