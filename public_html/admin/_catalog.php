<?php
/** Funções compartilhadas pelas telas de catálogo do admin (vídeos, episódios). Não é uma página. */
defined('ITAFLIX') || (http_response_code(403) && exit);

const CAT_PLAN_LABELS = [0 => 'Gratuito', 1 => 'Básico', 2 => 'Premium'];
const CAT_AGES = ['L', '10', '12', '14', '16', '18'];
const CAT_SOURCE_TYPES = ['file', 'external', 'embed'];

function cat_video_file_ok(string $name): bool
{
    return (bool)preg_match('/^[a-f0-9]{32}\.(mp4|webm)$/', $name);
}

/** O arquivo de vídeo enviado ainda é usado por algum filme/episódio? */
function cat_file_in_use(string $name): bool
{
    return (int)db_val("SELECT (SELECT COUNT(*) FROM videos WHERE source_type = 'file' AND source_value = ?) + (SELECT COUNT(*) FROM episodes WHERE source_type = 'file' AND source_value = ?)", [$name, $name]) > 0;
}

/** Apaga o arquivo de vídeo do storage, se existir e ninguém mais o referenciar. */
function cat_delete_video_file(?string $name): void
{
    if (!$name || !cat_video_file_ok($name) || cat_file_in_use($name)) return;
    $p = STORAGE_PATH . '/videos/' . $name;
    if (is_file($p)) @unlink($p);
}

function cat_delete_subtitle_file(?string $name): void
{
    if ($name && preg_match('/^[a-f0-9]{24}\.vtt$/', $name)) {
        $p = STORAGE_PATH . '/subtitles/' . $name;
        if (is_file($p)) @unlink($p);
    }
}

/** Chamado depois de trocar/remover a fonte: apaga o arquivo antigo se deixou de ser usado. */
function cat_release_source(?string $oldType, ?string $oldValue, ?string $newType, ?string $newValue): void
{
    if ($oldType === 'file' && $oldValue && ($newType !== 'file' || $newValue !== $oldValue)) cat_delete_video_file($oldValue);
}

/**
 * Levanta (antes de excluir do banco) os arquivos ligados a títulos e/ou episódios.
 * $videoIds: títulos inteiros (inclui episódios e legendas); $episodeIds: episódios avulsos.
 */
function cat_collect_assets(array $videoIds = [], array $episodeIds = []): array
{
    $a = ['images' => [], 'videos' => [], 'subs' => []];
    if ($videoIds) {
        $in = db_in($videoIds);
        foreach (db_all("SELECT poster, backdrop, source_type, source_value FROM videos WHERE id IN ($in)", $videoIds) as $r) {
            array_push($a['images'], $r['poster'], $r['backdrop']);
            if ($r['source_type'] === 'file') $a['videos'][] = $r['source_value'];
        }
        foreach (db_all("SELECT thumb, source_type, source_value FROM episodes WHERE video_id IN ($in)", $videoIds) as $r) {
            $a['images'][] = $r['thumb'];
            if ($r['source_type'] === 'file') $a['videos'][] = $r['source_value'];
        }
        foreach (db_all("SELECT file FROM subtitles WHERE video_id IN ($in)", $videoIds) as $r) $a['subs'][] = $r['file'];
    }
    if ($episodeIds) {
        $in = db_in($episodeIds);
        foreach (db_all("SELECT thumb, source_type, source_value FROM episodes WHERE id IN ($in)", $episodeIds) as $r) {
            $a['images'][] = $r['thumb'];
            if ($r['source_type'] === 'file') $a['videos'][] = $r['source_value'];
        }
        foreach (db_all("SELECT file FROM subtitles WHERE episode_id IN ($in)", $episodeIds) as $r) $a['subs'][] = $r['file'];
    }
    return $a;
}

/** Remove do disco os arquivos levantados por cat_collect_assets (chamar após excluir do banco). */
function cat_purge_assets(array $a): void
{
    foreach ($a['images'] as $img) delete_image($img);
    foreach ($a['videos'] as $v) cat_delete_video_file($v);
    foreach ($a['subs'] as $s) cat_delete_subtitle_file($s);
}

/** URL https válida (sem espaços/aspas) com no máximo $max caracteres. */
function cat_https_url(string $u, int $max = 600): bool
{
    return $u !== '' && strlen($u) <= $max && preg_match('/^https:\/\/[^\s"\'<>]+$/i', $u) && filter_var($u, FILTER_VALIDATE_URL) !== false;
}

/**
 * Lê a fonte de vídeo do POST (source_type + source_file|source_external|source_embed).
 * Devolve [type, value|null]. Em caso de erro, preenche $err.
 */
function cat_read_source(?string $curType, ?string $curValue, ?string &$err = null): array
{
    $type = post_str('source_type', 10);
    if (!in_array($type, CAT_SOURCE_TYPES, true)) $type = 'external';
    if ($type === 'file') {
        $v = post_str('source_file', 80);
        if ($v === '') return ['external', null];
        if (!cat_video_file_ok($v)) {
            $err = 'Arquivo de vídeo inválido. Envie o arquivo novamente.';
            return [$curType ?: 'external', $curValue];
        }
        $isCurrent = $curType === 'file' && $curValue === $v;
        if (!$isCurrent && (!is_file(STORAGE_PATH . '/videos/' . $v) || cat_file_in_use($v))) {
            $err = 'O arquivo enviado não foi encontrado no servidor ou já está em uso. Envie novamente.';
            return [$curType ?: 'external', $curValue];
        }
        return ['file', $v];
    }
    if ($type === 'external') {
        $v = post_str('source_external', 600);
        if ($v === '') return ['external', null];
        if (!cat_https_url($v)) {
            $err = 'O link externo deve ser uma URL https:// válida (até 600 caracteres).';
            return [$curType ?: 'external', $curValue];
        }
        return ['external', $v];
    }
    $v = post_str('source_embed', 2000);
    if ($v === '') return ['embed', null];
    if (preg_match('#<iframe[^>]+src=["\']([^"\']+)["\']#i', $v, $m)) $v = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
    if (!cat_https_url($v)) {
        $err = 'O embed deve conter um <iframe> com src https:// (ou a própria URL https://).';
        return [$curType ?: 'external', $curValue];
    }
    return ['embed', $v];
}

/** Valores do formulário de fonte a partir do POST (para reexibir após erro) ou do registro. */
function cat_source_state(?array $row): array
{
    if (is_post() && isset($_POST['source_type'])) {
        return ['type' => post_str('source_type', 10), 'file' => post_str('source_file', 80), 'external' => post_str('source_external', 600), 'embed' => post_str('source_embed', 2000)];
    }
    $t = $row['source_type'] ?? 'file';
    $v = $row['source_value'] ?? '';
    if ($v === '' || $v === null) $t = 'file';
    return ['type' => $t, 'file' => $t === 'file' ? (string)$v : '', 'external' => $t === 'external' ? (string)$v : '', 'embed' => $t === 'embed' ? (string)$v : ''];
}

/** Abas "Enviar arquivo / Link externo / Embed" (comportamento em assets/js/admin-video.js). */
function cat_source_box(string $uid, array $s): string
{
    $type = in_array($s['type'], CAT_SOURCE_TYPES, true) ? $s['type'] : 'file';
    $tabs = ['file' => 'Enviar arquivo', 'external' => 'Link externo', 'embed' => 'Embed (iframe)'];
    ob_start(); ?>
    <div class="source-box" data-source-box>
      <input type="hidden" name="source_type" value="<?= e($type) ?>" data-source-type>
      <div class="source-tabs" role="tablist" aria-label="Tipo de fonte do vídeo">
        <?php foreach ($tabs as $k => $label): ?>
          <button type="button" role="tab" id="tab-<?= e($uid . '-' . $k) ?>" data-tab="<?= $k ?>" aria-controls="pane-<?= e($uid . '-' . $k) ?>" aria-selected="<?= $type === $k ? 'true' : 'false' ?>" class="<?= $type === $k ? 'active' : '' ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
      </div>
      <div class="source-pane<?= $type === 'file' ? ' active' : '' ?>" data-pane="file" id="pane-<?= e($uid) ?>-file" role="tabpanel" aria-labelledby="tab-<?= e($uid) ?>-file">
        <div data-uploader data-current="<?= e($s['file']) ?>"><input type="hidden" name="source_file" value="<?= e($s['file']) ?>" data-uploader-value></div>
        <p class="field-hint">O arquivo fica protegido no servidor e só é entregue a quem tem permissão. Formatos: MP4 (H.264/AAC) ou WebM.</p>
      </div>
      <div class="source-pane<?= $type === 'external' ? ' active' : '' ?>" data-pane="external" id="pane-<?= e($uid) ?>-external" role="tabpanel" aria-labelledby="tab-<?= e($uid) ?>-external">
        <div class="field"><label for="ext-<?= e($uid) ?>">URL do vídeo</label>
          <input class="input" type="url" id="ext-<?= e($uid) ?>" name="source_external" maxlength="600" placeholder="https://..." value="<?= e($s['external']) ?>"></div>
        <p class="field-hint">YouTube, Vimeo, Google Drive (compartilhamento público), Bunny/Cloudflare Stream, MP4 direto ou HLS (.m3u8). Somente https.</p>
      </div>
      <div class="source-pane<?= $type === 'embed' ? ' active' : '' ?>" data-pane="embed" id="pane-<?= e($uid) ?>-embed" role="tabpanel" aria-labelledby="tab-<?= e($uid) ?>-embed">
        <div class="field"><label for="emb-<?= e($uid) ?>">Código do iframe ou URL de embed</label>
          <textarea class="textarea" id="emb-<?= e($uid) ?>" name="source_embed" maxlength="2000" rows="3" placeholder='&lt;iframe src="https://..."&gt;&lt;/iframe&gt;'><?= e($s['embed']) ?></textarea></div>
        <p class="field-hint">Só o endereço (src) do iframe é salvo, e ele precisa ser https.</p>
      </div>
    </div>
    <?php return (string)ob_get_clean();
}

/**
 * Valida e grava uma legenda .vtt enviada em $_FILES[$field]. Lança RuntimeException em caso de erro.
 * Devolve o id da legenda criada.
 */
function cat_save_subtitle(string $field, int $videoId, int $episodeId, string $lang, string $label): int
{
    $f = $_FILES[$field] ?? null;
    if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Selecione um arquivo de legenda .vtt.');
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException(upload_error_message((int)$f['error']));
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Upload inválido.');
    if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'vtt') throw new RuntimeException('A legenda deve ser um arquivo .vtt (WebVTT).');
    if ($f['size'] > 1048576) throw new RuntimeException('A legenda deve ter no máximo 1 MB.');
    $lang = trim($lang);
    $label = trim($label);
    if (!preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})?$/', $lang)) throw new RuntimeException('Idioma inválido. Use um código como pt-BR, en ou es.');
    if ($label === '' || mb_strlen($label) > 40) throw new RuntimeException('Informe o rótulo da legenda (até 40 caracteres).');
    if ((int)db_val('SELECT COUNT(*) FROM subtitles WHERE video_id = ? AND episode_id = ?', [$videoId, $episodeId]) >= 20) throw new RuntimeException('Limite de 20 legendas atingido.');

    $raw = (string)file_get_contents($f['tmp_name']);
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);
    if (strpos($raw, "\0") !== false) throw new RuntimeException('Arquivo de legenda inválido.');
    if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    if (strncmp($raw, 'WEBVTT', 6) !== 0) throw new RuntimeException('O arquivo não é um WebVTT válido (deve começar com "WEBVTT").');

    $dir = STORAGE_PATH . '/subtitles';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new RuntimeException('Pasta de legendas indisponível no servidor.');
    $name = bin2hex(random_bytes(12)) . '.vtt';
    if (file_put_contents($dir . '/' . $name, $raw) === false) throw new RuntimeException('Não foi possível salvar a legenda.');
    try {
        return db_insert('INSERT INTO subtitles (video_id, episode_id, lang, label, file) VALUES (?,?,?,?,?)', [$videoId, $episodeId, $lang, $label, $name]);
    } catch (Throwable $e) {
        @unlink($dir . '/' . $name);
        throw $e;
    }
}

/** Formulário + lista de legendas (os formulários NÃO podem ficar dentro de outro <form>). */
function cat_subtitles_card(int $videoId, int $episodeId, array $list, string $action): string
{
    ob_start(); ?>
    <section class="form-card" aria-labelledby="subs-<?= $episodeId ?>">
      <h3 id="subs-<?= $episodeId ?>"><?= icon('captions') ?> Legendas (.vtt)</h3>
      <?php if ($list): ?>
        <ul class="sub-list">
          <?php foreach ($list as $s): ?>
            <li>
              <span class="badge"><?= e($s['lang']) ?></span> <strong><?= e($s['label']) ?></strong>
              <form method="post" action="<?= e($action) ?>" class="inline-form" data-confirm="Remover a legenda “<?= e($s['label']) ?>”?">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_subtitle"><input type="hidden" name="subtitle_id" value="<?= (int)$s['id'] ?>">
                <button class="btn btn-ghost btn-sm" type="submit" aria-label="Remover legenda <?= e($s['label']) ?>"><?= icon('trash') ?></button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="muted">Nenhuma legenda enviada.</p>
      <?php endif; ?>
      <form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="sub-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="add_subtitle">
        <div class="form-row">
          <div class="field"><label for="sub-lang-<?= $episodeId ?>">Idioma (código)</label><input class="input" id="sub-lang-<?= $episodeId ?>" name="sub_lang" value="pt-BR" maxlength="10" required></div>
          <div class="field"><label for="sub-label-<?= $episodeId ?>">Rótulo</label><input class="input" id="sub-label-<?= $episodeId ?>" name="sub_label" value="Português" maxlength="40" required></div>
          <div class="field"><label for="sub-file-<?= $episodeId ?>">Arquivo .vtt (até 1 MB)</label><input class="input" type="file" id="sub-file-<?= $episodeId ?>" name="sub_file" accept=".vtt,text/vtt" required></div>
        </div>
        <button class="btn btn-soft btn-sm" type="submit"><?= icon('upload') ?> Enviar legenda</button>
      </form>
    </section>
    <?php return (string)ob_get_clean();
}

function cat_post_int(string $key, int $min, int $max): ?int
{
    $v = post_str($key, 8);
    if ($v === '') return null;
    if (!preg_match('/^\d+$/', $v)) return -1;
    $n = (int)$v;
    return ($n < $min || $n > $max) ? -1 : $n;
}
