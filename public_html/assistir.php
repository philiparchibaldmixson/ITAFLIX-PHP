<?php
require __DIR__ . '/boot.php';
[$user, $profile] = require_profile();

$video = get_video_by_slug(get_str('slug', 180), $profile);
if (!$video) abort(404);

if (!can_watch($video, $user)) {
    flash('warning', 'Este conteúdo é do plano ' . (PLAN_NAMES[(int)$video['min_plan']] ?? 'Premium') . '. Faça upgrade para assistir.');
    redirect(url('planos'));
}

$episode = null;
$source = ['type' => $video['source_type'], 'value' => $video['source_value'], 'intro_start' => $video['intro_start'], 'intro_end' => $video['intro_end']];
$kindKey = 'video';
$sourceId = (int)$video['id'];
$epId = 0;
$nextUrl = null;
$nextTitle = '';

if ($video['kind'] === 'series') {
    $epId = (int)($_GET['ep'] ?? 0);
    if (!$epId) {
        $last = db_one('SELECT episode_id FROM watch_history WHERE profile_id = ? AND video_id = ? AND completed = 0 ORDER BY updated_at DESC LIMIT 1', [$profile['id'], $video['id']]);
        $first = first_episode((int)$video['id']);
        $epId = (int)($last['episode_id'] ?? ($first['id'] ?? 0));
        if (!$epId) abort(404, 'Esta série ainda não tem episódios.');
        redirect(url('assistir', ['slug' => $video['slug'], 'ep' => $epId]));
    }
    $episode = get_episode($epId);
    if (!$episode || (int)$episode['video_id'] !== (int)$video['id']) abort(404);
    $source = ['type' => $episode['source_type'], 'value' => $episode['source_value'], 'intro_start' => $episode['intro_start'], 'intro_end' => $episode['intro_end']];
    $kindKey = 'episode';
    $sourceId = $epId;
    if ($n = next_episode($episode)) {
        $nextUrl = url('assistir', ['slug' => $video['slug'], 'ep' => $n['id']]);
        $nextTitle = 'T' . $n['season_number'] . ':E' . $n['number'] . ' · ' . $n['title'];
    }
}

$res = resolve_source($source['type'], $source['value'], $kindKey, $sourceId);
if (!$res) abort(404, 'O vídeo ainda não está disponível.');

$hist = db_one('SELECT position_sec, duration_sec, completed FROM watch_history WHERE profile_id = ? AND video_id = ? AND episode_id = ?', [$profile['id'], $video['id'], $epId]);
$start = ($hist && !$hist['completed'] && $hist['position_sec'] > 5) ? (int)$hist['position_sec'] : 0;

// Conta a visualização uma vez por sessão/título.
$vk = $video['id'] . ':' . $epId;
if (empty($_SESSION['viewed'][$vk])) {
    $_SESSION['viewed'][$vk] = 1;
    db_exec('UPDATE videos SET views = views + 1 WHERE id = ?', [$video['id']]);
    db_exec('INSERT INTO view_log (video_id, user_id) VALUES (?, ?)', [$video['id'], $user['id']]);
}

$subs = [];
foreach (video_subtitles((int)$video['id'], $epId) as $s) {
    $subs[] = ['label' => $s['label'], 'lang' => $s['lang'], 'src' => base_path() . '/stream.php?t=' . rawurlencode(make_stream_token('sub', (int)$s['id']))];
}

$title = $video['title'] . ($episode ? ' · T' . $episode['season_number'] . ':E' . $episode['number'] . ' ' . $episode['title'] : '');
$config = [
    'mode' => $res['mode'], 'src' => $res['src'], 'start' => $start,
    'videoId' => (int)$video['id'], 'episodeId' => $epId, 'title' => $title,
    'introStart' => $source['intro_start'] !== null ? (int)$source['intro_start'] : null,
    'introEnd' => $source['intro_end'] !== null ? (int)$source['intro_end'] : null,
    'next' => $nextUrl, 'nextTitle' => $nextTitle, 'subs' => $subs,
    'back' => $video['kind'] === 'series' ? url('serie', ['slug' => $video['slug']]) : url('detalhes', ['slug' => $video['slug']]),
    'poster' => img_url($video['backdrop'] ?: $video['poster'], $video['title'], 'backdrop'),
];

$seasons = $video['kind'] === 'series' ? series_tree((int)$video['id']) : [];
page_header(['title' => 'Assistindo: ' . $title, 'bare' => true, 'noindex' => true, 'private' => true, 'body_class' => 'page-watch', 'css' => ['player.css']]);
?>
<div class="watch-wrap">
  <div class="player-stage">
    <?php if ($res['mode'] === 'iframe'): ?>
      <div class="player player-iframe">
        <a class="player-back" href="<?= e($config['back']) ?>" aria-label="Voltar"><?= icon('arrow-left') ?> <span><?= e($video['title']) ?></span></a>
        <iframe src="<?= e($res['src']) ?>" title="<?= e($title) ?>" allow="autoplay; fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
      </div>
    <?php else: ?>
      <div class="player" id="player" data-config="<?= e(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" tabindex="0" aria-label="Player de vídeo">
        <video class="player-video" id="video" playsinline preload="metadata" poster="<?= e($config['poster']) ?>"></video>
        <div class="player-top"><a class="player-back" href="<?= e($config['back']) ?>" aria-label="Voltar"><?= icon('arrow-left') ?> <span><?= e($title) ?></span></a></div>
        <button class="player-bigplay" type="button" id="bigPlay" aria-label="Reproduzir"><?= icon('play') ?></button>
        <div class="player-spinner" id="spinner" hidden></div>
        <div class="player-error" id="playerError" hidden></div>
        <div class="player-flash" id="flash" aria-hidden="true"></div>
        <button class="skip-intro btn btn-glass" id="skipIntro" type="button" hidden><?= icon('skip-forward') ?> Pular abertura</button>
        <div class="next-ep" id="nextEp" hidden>
          <small>A seguir</small><strong id="nextEpTitle"></strong>
          <div class="next-actions"><button class="btn btn-primary btn-sm" id="nextNow" type="button">Reproduzir <span id="nextCount"></span></button><button class="btn btn-ghost btn-sm" id="nextCancel" type="button">Cancelar</button></div>
        </div>
        <div class="player-controls" id="controls">
          <div class="seek" id="seek" role="slider" tabindex="0" aria-label="Progresso do vídeo" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
            <div class="seek-track"><div class="seek-buffer" id="seekBuffer"></div><div class="seek-played" id="seekPlayed"></div><div class="seek-thumb" id="seekThumb"></div></div>
            <div class="seek-tip" id="seekTip" hidden>0:00</div>
          </div>
          <div class="ctrl-row">
            <button class="ctrl" id="btnPlay" type="button" aria-label="Reproduzir/Pausar"><?= icon('play', 'i-play') ?><?= icon('pause', 'i-pause') ?></button>
            <button class="ctrl ctrl-hide-xs" id="btnBack10" type="button" aria-label="Voltar 10 segundos"><?= icon('rotate-ccw') ?><small>10</small></button>
            <button class="ctrl ctrl-hide-xs" id="btnFwd10" type="button" aria-label="Avançar 10 segundos"><?= icon('rotate-cw') ?><small>10</small></button>
            <div class="vol">
              <button class="ctrl" id="btnMute" type="button" aria-label="Silenciar"><?= icon('volume-2', 'i-vol') ?><?= icon('volume-x', 'i-mute') ?></button>
              <input type="range" id="vol" min="0" max="1" step="0.02" value="1" aria-label="Volume">
            </div>
            <span class="time" id="time">0:00 / 0:00</span>
            <span class="grow"></span>
            <?php if ($nextUrl): ?><button class="ctrl" id="btnNext" type="button" aria-label="Próximo episódio"><?= icon('skip-forward') ?></button><?php endif; ?>
            <div class="menu-wrap" id="menuSubsWrap" <?= $subs ? '' : 'hidden' ?>>
              <button class="ctrl" id="btnSubs" type="button" aria-label="Legendas" aria-haspopup="true"><?= icon('captions') ?></button>
              <div class="menu" id="menuSubs" hidden></div>
            </div>
            <div class="menu-wrap" id="menuQualityWrap" hidden>
              <button class="ctrl" id="btnQuality" type="button" aria-label="Qualidade" aria-haspopup="true"><?= icon('settings') ?></button>
              <div class="menu" id="menuQuality" hidden></div>
            </div>
            <div class="menu-wrap">
              <button class="ctrl ctrl-text" id="btnSpeed" type="button" aria-label="Velocidade" aria-haspopup="true">1x</button>
              <div class="menu" id="menuSpeed" hidden></div>
            </div>
            <button class="ctrl ctrl-hide-xs" id="btnPip" type="button" aria-label="Picture-in-picture"><?= icon('pip') ?></button>
            <button class="ctrl" id="btnFull" type="button" aria-label="Tela cheia"><?= icon('maximize', 'i-fs') ?><?= icon('minimize', 'i-fsx') ?></button>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <div class="watch-info">
    <div class="watch-title">
      <h1><?= e($video['title']) ?></h1>
      <?php if ($episode): ?><p class="muted">Temporada <?= (int)$episode['season_number'] ?> · Episódio <?= (int)$episode['number'] ?> — <?= e($episode['title']) ?></p><?php endif; ?>
      <p class="muted watch-syn"><?= e($episode && $episode['synopsis'] ? $episode['synopsis'] : mb_strimwidth((string)$video['synopsis'], 0, 260, '…')) ?></p>
    </div>
    <div class="watch-actions">
      <button type="button" class="btn btn-soft fav-btn<?= in_array((int)$video['id'], favorite_ids($profile), true) ? ' active' : '' ?>" data-fav="<?= (int)$video['id'] ?>" aria-label="Minha Lista"><?= icon('plus') ?> Minha Lista</button>
      <a class="btn btn-soft" href="<?= e($config['back']) ?>#comentarios"><?= icon('message-square') ?> Comentários</a>
      <?php if ($nextUrl): ?><a class="btn btn-primary" href="<?= e($nextUrl) ?>">Próximo <?= icon('skip-forward') ?></a><?php endif; ?>
    </div>
  </div>

  <?php if ($seasons): ?>
    <section class="watch-episodes" aria-label="Episódios">
      <h2>Episódios</h2>
      <?php foreach ($seasons as $s): ?>
        <h3 class="season-label"><?= e($s['title'] ?: 'Temporada ' . $s['number']) ?></h3>
        <div class="ep-strip">
          <?php foreach ($s['episodes'] as $ep): ?>
            <a class="ep-chip<?= (int)$ep['id'] === $epId ? ' current' : '' ?>" href="<?= e(url('assistir', ['slug' => $video['slug'], 'ep' => $ep['id']])) ?>">
              <strong><?= (int)$ep['number'] ?></strong><span><?= e($ep['title']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
</div>
<?php
$js = ['home.js'];
if ($res['mode'] === 'hls') $js[] = 'https://cdn.jsdelivr.net/npm/hls.js@1.5.15/dist/hls.min.js';
if ($res['mode'] !== 'iframe') $js[] = 'player.js';
page_footer(['bare' => true, 'js' => $js]);
