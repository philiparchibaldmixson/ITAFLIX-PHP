<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

/** Página de detalhes (filme) / página da série (temporadas e episódios). */
function render_title_page(array $v, string $expectedKind): void
{
    $user = current_user();
    $profile = null;
    if ($user) [$user, $profile] = require_profile();
    if ($v['kind'] !== $expectedKind) redirect(video_link($v), 301);

    $fav = favorite_ids($profile);
    $isFav = in_array((int)$v['id'], $fav, true);
    $cats = video_category_list((int)$v['id']);
    $canWatch = can_watch($v, $user);
    $needPlan = PLAN_NAMES[(int)$v['min_plan']] ?? 'Premium';
    $trailer = youtube_embed($v['trailer_url']);
    $myRating = $user ? (int)db_val('SELECT stars FROM ratings WHERE user_id = ? AND video_id = ?', [$user['id'], $v['id']]) : 0;
    $hist = $profile ? db_one('SELECT * FROM watch_history WHERE profile_id = ? AND video_id = ? ORDER BY updated_at DESC LIMIT 1', [$profile['id'], $v['id']]) : null;
    $seasons = $v['kind'] === 'series' ? series_tree((int)$v['id']) : [];
    $histMap = [];
    if ($profile && $seasons) {
        foreach (db_all('SELECT episode_id, position_sec, duration_sec, completed FROM watch_history WHERE profile_id = ? AND video_id = ?', [$profile['id'], $v['id']]) as $h) $histMap[(int)$h['episode_id']] = $h;
    }

    // Botão principal
    $playUrl = url('assistir', ['slug' => $v['slug']]);
    $playLabel = 'Assistir';
    if ($v['kind'] === 'series') {
        $target = null;
        if ($hist && (int)$hist['episode_id']) $target = (int)$hist['episode_id'];
        else $target = ($first = first_episode((int)$v['id'])) ? (int)$first['id'] : null;
        $playUrl = $target ? url('assistir', ['slug' => $v['slug'], 'ep' => $target]) : '';
    }
    if ($hist && !$hist['completed'] && $hist['position_sec'] > 10) $playLabel = 'Continuar assistindo';

    $comments = db_all("SELECT c.id, c.body, c.created_at, c.user_id, u.name FROM comments c JOIN users u ON u.id = c.user_id
        WHERE c.video_id = ? AND c.status = 'visible' ORDER BY c.created_at DESC LIMIT 30", [$v['id']]);

    $bg = img_url($v['backdrop'] ?: $v['poster'], $v['title'], 'backdrop');
    $desc = mb_strimwidth((string)$v['synopsis'], 0, 180, '…');
    page_header([
        'title' => $v['title'], 'desc' => $desc, 'image' => img_url($v['poster'] ?: $v['backdrop'], $v['title']),
        'og_type' => $v['kind'] === 'series' ? 'video.tv_show' : 'video.movie', 'body_class' => 'page-title',
        'canonical' => base_url() . '/' . ($v['kind'] === 'series' ? 'serie' : 'detalhes') . '.php?slug=' . rawurlencode($v['slug']),
    ]);
    $ld = ['@context' => 'https://schema.org', '@type' => $v['kind'] === 'series' ? 'TVSeries' : 'Movie', 'name' => $v['title'], 'description' => $desc,
        'datePublished' => $v['year'] ? (string)$v['year'] : null, 'image' => $bg, 'genre' => array_column($cats, 'name')];
    if ($v['rating_count'] > 0) $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => (float)$v['rating_avg'], 'ratingCount' => (int)$v['rating_count'], 'bestRating' => 5];
    echo '<script type="application/ld+json">' . json_encode(array_filter($ld), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
    ?>
<section class="title-hero">
  <div class="title-bg"><img src="<?= e($bg) ?>" alt="" fetchpriority="high"></div>
  <div class="title-shade"></div>
  <div class="title-inner">
    <div class="title-poster"><img src="<?= e(img_url($v['poster'], $v['title'], 'poster')) ?>" alt="Pôster de <?= e($v['title']) ?>"></div>
    <div class="title-info">
      <span class="hero-kicker"><?= $v['kind'] === 'series' ? 'SÉRIE' : 'FILME' ?><?= (int)$v['min_plan'] > 0 ? ' · ' . e(mb_strtoupper($needPlan)) : '' ?></span>
      <h1 class="hero-title"><?= e($v['title']) ?></h1>
      <div class="hero-meta">
        <?php if ($v['rating_count'] > 0): ?><span class="rating"><?= icon('star', 'icon-sm') ?> <?= number_format((float)$v['rating_avg'], 1, ',', '') ?> <small>(<?= (int)$v['rating_count'] ?>)</small></span><?php endif; ?>
        <?php if ($v['year']): ?><span><?= (int)$v['year'] ?></span><?php endif; ?>
        <span class="badge-age age-<?= e($v['age_rating']) ?>" title="<?= e(age_label($v['age_rating'])) ?>"><?= e(age_short($v['age_rating'])) ?></span>
        <?php if ($v['kind'] === 'movie' && $v['duration_min']): ?><span><?= e(fmt_duration((int)$v['duration_min'])) ?></span><?php endif; ?>
        <?php if ($v['kind'] === 'series'): ?><span><?= count($seasons) ?> temporada<?= count($seasons) === 1 ? '' : 's' ?></span><?php endif; ?>
      </div>
      <?php if ($cats): ?><div class="chips chips-sm"><?php foreach ($cats as $c): ?><a class="chip" href="<?= e(url('categoria', ['slug' => $c['slug']])) ?>"><?= e($c['name']) ?></a><?php endforeach; ?></div><?php endif; ?>
      <p class="title-synopsis"><?= nl2br(e($v['synopsis'])) ?></p>
      <div class="hero-buttons">
        <?php if (!$user): ?>
          <a class="btn btn-primary btn-lg" href="<?= e(url('login', ['next' => $_SERVER['REQUEST_URI']])) ?>"><?= icon('play') ?> Entrar para assistir</a>
        <?php elseif (!$canWatch): ?>
          <a class="btn btn-primary btn-lg" href="<?= e(url('planos')) ?>"><?= icon('crown') ?> Assine o plano <?= e($needPlan) ?></a>
        <?php elseif ($playUrl): ?>
          <a class="btn btn-primary btn-lg" href="<?= e($playUrl) ?>"><?= icon('play') ?> <?= e($playLabel) ?></a>
        <?php endif; ?>
        <?php if ($trailer): ?><button type="button" class="btn btn-glass btn-lg" data-trailer-modal="<?= e($trailer) ?>"><?= icon('film') ?> Trailer</button><?php endif; ?>
        <?php if ($profile): ?>
          <button type="button" class="btn-circle btn-circle-lg fav-btn<?= $isFav ? ' active' : '' ?>" data-fav="<?= (int)$v['id'] ?>" aria-pressed="<?= $isFav ? 'true' : 'false' ?>" aria-label="Minha Lista"><?= icon($isFav ? 'check' : 'plus') ?></button>
        <?php endif; ?>
      </div>
      <?php if ($user): ?>
        <div class="rate-box" data-rate-box="<?= (int)$v['id'] ?>" data-mine="<?= $myRating ?>">
          <span class="muted small">Sua avaliação:</span>
          <div class="stars" role="radiogroup" aria-label="Avaliar de 1 a 5 estrelas">
            <?php for ($i = 1; $i <= 5; $i++): ?><button type="button" class="star<?= $i <= $myRating ? ' on' : '' ?>" data-rate="<?= $i ?>" role="radio" aria-checked="<?= $i === $myRating ? 'true' : 'false' ?>" aria-label="<?= $i ?> estrela<?= $i > 1 ? 's' : '' ?>"><?= icon('star') ?></button><?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<div class="title-body">
  <?php if ($v['kind'] === 'series'): ?>
    <section class="episodes-section" aria-label="Episódios">
      <div class="section-head">
        <h2>Episódios</h2>
        <?php if (count($seasons) > 1): ?>
          <select class="select season-select" id="seasonSelect" aria-label="Escolher temporada">
            <?php foreach ($seasons as $i => $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['title'] ?: 'Temporada ' . $s['number']) ?></option><?php endforeach; ?>
          </select>
        <?php endif; ?>
      </div>
      <?php if (!$seasons): ?><p class="muted">Os episódios serão adicionados em breve.</p><?php endif; ?>
      <?php foreach ($seasons as $i => $s): ?>
        <div class="season-pane" data-season="<?= (int)$s['id'] ?>" <?= $i > 0 ? 'hidden' : '' ?>>
          <?php foreach ($s['episodes'] as $ep):
              $h = $histMap[(int)$ep['id']] ?? null;
              $pct = $h && $h['duration_sec'] ? min(100, round($h['position_sec'] / $h['duration_sec'] * 100)) : 0;
              $thumb = img_url($ep['thumb'] ?: ($v['backdrop'] ?: null), $ep['title'], 'wide');
              $href = $user && $canWatch ? url('assistir', ['slug' => $v['slug'], 'ep' => $ep['id']]) : ($user ? url('planos') : url('login', ['next' => $_SERVER['REQUEST_URI']]));
              ?>
            <a class="episode" href="<?= e($href) ?>">
              <span class="ep-num"><?= (int)$ep['number'] ?></span>
              <span class="ep-thumb"><img src="<?= e($thumb) ?>" alt="" loading="lazy"><span class="ep-play"><?= icon('play') ?></span>
                <?php if ($pct): ?><span class="progress-line"><span style="width:<?= $pct ?>%"></span></span><?php endif; ?></span>
              <span class="ep-info"><strong><?= e($ep['title']) ?></strong>
                <small class="muted"><?= $ep['duration_min'] ? e(fmt_duration((int)$ep['duration_min'])) : '' ?><?= $h && $h['completed'] ? ' · Assistido' : '' ?></small>
                <span class="ep-syn"><?= e(mb_strimwidth((string)$ep['synopsis'], 0, 180, '…')) ?></span></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>

  <section class="details-grid" aria-label="Detalhes">
    <div><h3>Elenco</h3><p class="muted"><?= e($v['cast_list'] ?: 'Não informado') ?></p></div>
    <div><h3>Direção</h3><p class="muted"><?= e($v['director'] ?: 'Não informado') ?></p></div>
    <div><h3>Classificação</h3><p class="muted"><?= e(age_label($v['age_rating'])) ?></p></div>
    <?php if ($v['tags']): ?><div><h3>Tags</h3><p class="muted"><?= e($v['tags']) ?></p></div><?php endif; ?>
  </section>

  <?php echo render_row('Títulos semelhantes', similar_videos($v, $profile, 14), $fav); ?>

  <section class="comments" id="comentarios" aria-label="Comentários" data-video="<?= (int)$v['id'] ?>">
    <h2>Comentários <span class="muted small" id="commentCount">(<?= count($comments) ?>)</span></h2>
    <?php if ($user): ?>
      <form class="comment-form" id="commentForm">
        <?= avatar_html($profile['avatar'] ?? 'a1', $profile['name'] ?? $user['name']) ?>
        <div class="grow">
          <label class="sr-only" for="commentBody">Escreva um comentário</label>
          <textarea class="textarea" id="commentBody" name="body" rows="2" maxlength="1000" placeholder="O que você achou?" required></textarea>
          <div class="comment-actions"><small class="muted">Seja respeitoso. Comentários são moderados.</small><button class="btn btn-primary btn-sm" type="submit">Publicar</button></div>
        </div>
      </form>
    <?php else: ?>
      <p class="muted"><a class="link" href="<?= e(url('login', ['next' => $_SERVER['REQUEST_URI']])) ?>">Entre</a> para comentar.</p>
    <?php endif; ?>
    <ul class="comment-list" id="commentList">
      <?php foreach ($comments as $c): ?>
        <li class="comment" data-id="<?= (int)$c['id'] ?>">
          <?= avatar_html('a' . (($c['user_id'] % 12) + 1), $c['name']) ?>
          <div class="grow">
            <div class="comment-head"><strong><?= e(explode(' ', $c['name'])[0]) ?></strong><small class="muted"><?= e(time_ago($c['created_at'])) ?></small></div>
            <p><?= nl2br(e($c['body'])) ?></p>
            <?php if ($user): ?><button type="button" class="link-btn" data-report-comment="<?= (int)$c['id'] ?>"><?= icon('flag', 'icon-sm') ?> Denunciar</button><?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if (!$comments): ?><p class="muted" id="noComments">Seja o primeiro a comentar.</p><?php endif; ?>
  </section>
</div>
<?php
    page_footer(['js' => ['home.js', 'title.js']]);
}
