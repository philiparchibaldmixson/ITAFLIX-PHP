<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

function safe_color(string $c, string $fallback): string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : $fallback;
}

function theme_css(): string
{
    $a = safe_color(setting('accent_color', '#E50914'), '#E50914');
    $b = safe_color(setting('accent_color_2', '#FF4D6D'), '#FF4D6D');
    return ':root{--accent:' . $a . ';--accent-2:' . $b . ';}';
}

function nav_categories(): array
{
    static $c = null;
    if ($c === null) {
        try {
            $c = db_all('SELECT id, name, slug FROM categories ORDER BY sort_order, name');
        } catch (Throwable $e) {
            $c = [];
        }
    }
    return $c;
}

function js_config(array $extra = []): string
{
    $u = current_user();
    $p = $u ? current_profile() : null;
    $cfg = array_merge([
        'base' => base_path(),
        'csrf' => csrf_token(),
        'loggedIn' => (bool)$u,
        'profileId' => $p ? (int)$p['id'] : 0,
        'siteName' => site_name(),
    ], $extra);
    return '<script nonce="' . csp_nonce() . '">window.ITAFLIX=' . json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
}

/**
 * Abre a página: <head>, navbar. Opções: title, desc, image, canonical, active, bare, noindex, body_class, css[].
 */
function page_header(array $o = []): void
{
    $name = site_name();
    $title = !empty($o['title']) ? $o['title'] . ' · ' . $name : $name . ' — ' . setting('site_tagline', '');
    $desc = $o['desc'] ?? setting('seo_description', '');
    $canonical = $o['canonical'] ?? (base_url() . strtok($_SERVER['REQUEST_URI'] ?? '/', '#'));
    $image = $o['image'] ?? '';
    $theme = setting('default_theme', 'dark') === 'light' ? 'light' : 'dark';
    $fav = setting('favicon');
    header('Content-Type: text/html; charset=utf-8');
    if (!empty($o['private'])) no_cache_headers();
    ?>
<!doctype html>
<html lang="pt-BR" data-theme="<?= $theme ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e(mb_substr($desc, 0, 200)) ?>">
<link rel="canonical" href="<?= e($canonical) ?>">
<?php if (!empty($o['noindex'])): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
<meta property="og:type" content="<?= e($o['og_type'] ?? 'website') ?>">
<meta property="og:site_name" content="<?= e($name) ?>">
<meta property="og:title" content="<?= e($o['title'] ?? $name) ?>">
<meta property="og:description" content="<?= e(mb_substr($desc, 0, 200)) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<?php if ($image): ?><meta property="og:image" content="<?= e(preg_match('#^https?://#', $image) ? $image : base_url() . $image) ?>"><?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#0b0b10">
<?= csrf_meta() ?>
<link rel="manifest" href="<?= base_path() ?>/manifest.json">
<link rel="icon" href="<?= $fav ? e(img_url($fav)) : base_path() . '/assets/img/favicon.svg' ?>">
<link rel="apple-touch-icon" href="<?= base_path() ?>/assets/img/favicon.svg">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/base.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?php foreach ($o['css'] ?? [] as $css): ?><link rel="stylesheet" href="<?= asset('css/' . $css) ?>"><?php endforeach; ?>
<style><?= theme_css() ?></style>
<script nonce="<?= csp_nonce() ?>">try{var t=localStorage.getItem('itaflix-theme');if(t==='light'||t==='dark')document.documentElement.dataset.theme=t;}catch(e){}</script>
</head>
<body class="<?= e($o['body_class'] ?? '') ?>">
<a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<?php if (empty($o['bare'])) render_navbar($o['active'] ?? ''); ?>
<main id="conteudo">
<?php
    foreach (flash() ?? [] as $f) {
        echo '<div class="flash flash-' . e($f['type']) . '" role="status">' . e($f['msg']) . '</div>';
    }
}

function render_navbar(string $active = ''): void
{
    $u = current_user();
    $p = $u ? current_profile() : null;
    $links = [
        'home' => ['Início', url('home')],
        'filmes' => ['Filmes', url('categoria', ['tipo' => 'movie'])],
        'series' => ['Séries', url('categoria', ['tipo' => 'series'])],
    ];
    if ($u) $links['lista'] = ['Minha Lista', url('minha-lista')];
    $links['planos'] = ['Planos', url('planos')];
    ?>
<header class="navbar" id="navbar">
  <div class="nav-inner">
    <button class="icon-btn nav-toggle" id="navToggle" aria-label="Abrir menu" aria-expanded="false" aria-controls="navMenu"><?= icon('menu') ?></button>
    <a class="logo" href="<?= url('home') ?>" aria-label="<?= e(site_name()) ?> - Início"><?= logo_html() ?></a>
    <nav class="nav-menu" id="navMenu" aria-label="Principal">
      <?php foreach ($links as $k => [$label, $href]): ?>
        <a href="<?= e($href) ?>" class="nav-link<?= $active === $k ? ' active' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <div class="nav-dropdown">
        <button class="nav-link nav-drop-btn" aria-haspopup="true" aria-expanded="false">Categorias <?= icon('chevron-down', 'icon-sm') ?></button>
        <div class="dropdown-panel cats-panel">
          <?php foreach (nav_categories() as $c): ?>
            <a href="<?= e(url('categoria', ['slug' => $c['slug']])) ?>"><?= e($c['name']) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    </nav>
    <div class="nav-actions">
      <form class="search-box" id="searchBox" action="<?= url('busca') ?>" method="get" role="search">
        <button type="button" class="icon-btn search-toggle" id="searchToggle" aria-label="Buscar"><?= icon('search') ?></button>
        <input type="search" name="q" id="searchInput" placeholder="Títulos, elenco, gêneros…" autocomplete="off" aria-label="Buscar títulos" maxlength="80">
        <div class="search-suggest" id="searchSuggest" role="listbox" hidden></div>
      </form>
      <button class="icon-btn theme-toggle" id="themeToggle" aria-label="Alternar tema claro/escuro"><?= icon('moon', 'i-dark') ?><?= icon('sun', 'i-light') ?></button>
      <?php if ($u): ?>
        <div class="nav-dropdown profile-menu">
          <button class="profile-btn" aria-haspopup="true" aria-expanded="false" aria-label="Menu do perfil">
            <?= $p ? avatar_html($p['avatar'], $p['name'], 'avatar-sm') : avatar_html('a1', $u['name'], 'avatar-sm') ?>
            <?= icon('chevron-down', 'icon-sm') ?>
          </button>
          <div class="dropdown-panel right">
            <div class="dropdown-head"><strong><?= e($p['name'] ?? $u['name']) ?></strong><small><?= e($u['plan_name'] ?? 'Grátis') ?></small></div>
            <a href="<?= url('perfis') ?>"><?= icon('users') ?> Trocar perfil</a>
            <a href="<?= url('perfil') ?>"><?= icon('user') ?> Minha conta</a>
            <a href="<?= url('minha-lista') ?>"><?= icon('list') ?> Minha Lista</a>
            <a href="<?= url('planos') ?>"><?= icon('crown') ?> Planos</a>
            <?php if ($u['role_level'] >= 1): ?><a href="<?= url('admin/index') ?>"><?= icon('shield') ?> Painel admin</a><?php endif; ?>
            <form method="post" action="<?= url('logout') ?>"><?= csrf_field() ?><button type="submit"><?= icon('log-out') ?> Sair</button></form>
          </div>
        </div>
      <?php else: ?>
        <a class="btn btn-ghost btn-sm hide-sm" href="<?= e(url('login')) ?>">Entrar</a>
        <a class="btn btn-primary btn-sm" href="<?= e(url('cadastro')) ?>">Cadastre-se</a>
      <?php endif; ?>
    </div>
  </div>
</header>
<?php
}

function page_footer(array $o = []): void
{
    echo "</main>\n";
    if (empty($o['bare'])) {
        ?>
<footer class="site-footer">
  <div class="footer-inner">
    <div class="footer-brand">
      <a class="logo" href="<?= url('home') ?>"><?= logo_html() ?></a>
      <p><?= e(setting('site_tagline', '')) ?></p>
    </div>
    <nav class="footer-links" aria-label="Rodapé">
      <a href="<?= url('faq') ?>">Perguntas frequentes</a>
      <a href="<?= url('planos') ?>">Planos</a>
      <a href="<?= url('contato') ?>">Contato</a>
      <a href="<?= url('termos') ?>">Termos de Uso</a>
      <a href="<?= url('privacidade') ?>">Privacidade</a>
      <a href="<?= url('contato', ['assunto' => 'dmca']) ?>">Direitos autorais (DMCA)</a>
    </nav>
  </div>
  <p class="footer-copy">&copy; <?= date('Y') ?> <?= e(site_name()) ?>. Todos os direitos reservados. Conteúdo próprio ou licenciado.</p>
</footer>
<?php
    }
    ?>
<div class="toast-wrap" id="toasts" aria-live="polite"></div>
<?= js_config($o['js_config'] ?? []) ?>
<script src="<?= asset('js/core.js') ?>" defer></script>
<script src="<?= asset('js/app.js') ?>" defer></script>
<?php foreach ($o['js'] ?? [] as $js): ?><script src="<?= preg_match('#^https?://#', $js) ? e($js) : asset('js/' . $js) ?>" defer></script><?php endforeach; ?>
</body>
</html>
<?php
}

function render_card(array $v, array $favIds = [], array $opts = []): string
{
    $wide = !empty($opts['wide']);
    $title = $v['title'];
    $link = $opts['link'] ?? video_link($v);
    $img = $wide
        ? img_url($v['backdrop'] ?: $v['poster'], $title, 'wide')
        : img_url($v['poster'], $title, 'poster');
    $isFav = in_array((int)$v['id'], $favIds, true);
    $meta = [];
    if (!empty($v['rating_avg']) && $v['rating_avg'] > 0) $meta[] = '<span class="rating">' . icon('star', 'icon-sm') . number_format((float)$v['rating_avg'], 1, ',', '') . '</span>';
    if (!empty($v['year'])) $meta[] = '<span>' . (int)$v['year'] . '</span>';
    if ($v['kind'] === 'series') $meta[] = '<span>Série</span>';
    elseif (!empty($v['duration_min'])) $meta[] = '<span>' . e(fmt_duration((int)$v['duration_min'])) . '</span>';
    $playUrl = $opts['play'] ?? ($v['kind'] === 'series' ? $link : url('assistir', ['slug' => $v['slug']]));
    $progress = '';
    if (!empty($opts['progress'])) {
        $pct = (int)min(100, max(0, $opts['progress']));
        $progress = '<div class="progress-line" aria-label="Progresso ' . $pct . '%"><span style="width:' . $pct . '%"></span></div>';
    }
    $sub = '';
    if (!empty($v['ep_title'])) $sub = '<small class="card-sub">T' . (int)$v['season_number'] . ':E' . (int)$v['ep_number'] . ' · ' . e($v['ep_title']) . '</small>';
    ob_start(); ?>
<article class="card<?= $wide ? ' card-wide' : '' ?>" data-video="<?= (int)$v['id'] ?>">
  <a class="card-link" href="<?= e($link) ?>" aria-label="<?= e($title) ?>">
    <div class="card-poster">
      <img src="<?= e($img) ?>" alt="<?= e($title) ?>" loading="lazy" decoding="async" width="<?= $wide ? 320 : 200 ?>" height="<?= $wide ? 180 : 300 ?>">
      <span class="badge-age age-<?= e($v['age_rating']) ?>" title="Classificação: <?= e(age_label($v['age_rating'])) ?>"><?= e(age_short($v['age_rating'])) ?></span>
      <?php if ((int)$v['min_plan'] > 0): ?><span class="badge-premium" title="Conteúdo <?= e(PLAN_NAMES[(int)$v['min_plan']] ?? 'Premium') ?>"><?= icon('crown', 'icon-sm') ?></span><?php endif; ?>
      <?= $progress ?>
    </div>
  </a>
  <div class="card-info">
    <h3 class="card-title"><?= e($title) ?></h3>
    <?= $sub ?>
    <div class="card-meta"><?= implode('', $meta) ?></div>
    <div class="card-actions">
      <a class="btn-circle btn-circle-primary" href="<?= e($playUrl) ?>" aria-label="Assistir <?= e($title) ?>"><?= icon('play') ?></a>
      <button type="button" class="btn-circle fav-btn<?= $isFav ? ' active' : '' ?>" data-fav="<?= (int)$v['id'] ?>" aria-pressed="<?= $isFav ? 'true' : 'false' ?>" aria-label="<?= $isFav ? 'Remover da' : 'Adicionar à' ?> Minha Lista"><?= icon($isFav ? 'check' : 'plus') ?></button>
      <a class="btn-circle" href="<?= e($link) ?>" aria-label="Mais informações"><?= icon('info') ?></a>
    </div>
  </div>
</article>
<?php
    return ob_get_clean();
}

function render_row(string $title, array $items, array $favIds = [], array $opts = []): string
{
    if (!$items) return '';
    ob_start(); ?>
<section class="row" aria-label="<?= e($title) ?>">
  <div class="row-head">
    <h2 class="row-title"><?= e($title) ?></h2>
    <?php if (!empty($opts['more'])): ?><a class="row-more" href="<?= e($opts['more']) ?>">Ver tudo <?= icon('chevron-right', 'icon-sm') ?></a><?php endif; ?>
  </div>
  <div class="carousel">
    <button class="carousel-btn prev" type="button" aria-label="Anterior"><?= icon('chevron-left') ?></button>
    <div class="track" tabindex="-1">
      <?php foreach ($items as $v) {
          $o = $opts['card'] ?? [];
          if (!empty($opts['progress']) && !empty($v['duration_sec'])) {
              $o['progress'] = ($v['position_sec'] / max(1, $v['duration_sec'])) * 100;
              $o['wide'] = true;
              $o['play'] = url('assistir', ['slug' => $v['slug'], 'ep' => !empty($v['episode_id']) ? $v['episode_id'] : null]);
          }
          echo render_card($v, $favIds, $o);
      } ?>
    </div>
    <button class="carousel-btn next" type="button" aria-label="Próximo"><?= icon('chevron-right') ?></button>
  </div>
</section>
<?php
    return ob_get_clean();
}

function render_hero(array $items, array $favIds = []): string
{
    if (!$items) return '';
    ob_start(); ?>
<section class="hero" id="hero" aria-roledescription="carrossel" aria-label="Destaques">
  <?php foreach ($items as $i => $v):
      $bg = img_url(($v['banner_image'] ?? null) ?: $v['backdrop'], $v['title'], 'backdrop');
      $trailer = youtube_embed($v['trailer_url'] ?? null);
      $vid = '';
      if ($trailer && preg_match('#/embed/([\w-]{11})#', $trailer, $m)) $vid = $m[1];
      $heading = !empty($v['banner_title']) ? $v['banner_title'] : $v['title'];
      $isFav = in_array((int)$v['id'], $favIds, true);
      ?>
    <div class="hero-slide<?= $i === 0 ? ' active' : '' ?>" data-index="<?= $i ?>"<?= $vid ? ' data-trailer="' . e($vid) . '"' : '' ?> <?= $i === 0 ? '' : 'aria-hidden="true"' ?>>
      <div class="hero-media">
        <img src="<?= e($bg) ?>" alt="" <?= $i === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?>>
        <div class="hero-trailer"></div>
      </div>
      <div class="hero-shade"></div>
      <div class="hero-content">
        <span class="hero-kicker"><?= $v['kind'] === 'series' ? 'SÉRIE' : 'FILME' ?> <?= (int)$v['featured'] ? '· DESTAQUE' : '' ?></span>
        <h1 class="hero-title"><?= e($heading) ?></h1>
        <div class="hero-meta">
          <?php if ($v['rating_avg'] > 0): ?><span class="rating"><?= icon('star', 'icon-sm') ?> <?= number_format((float)$v['rating_avg'], 1, ',', '') ?></span><?php endif; ?>
          <?php if ($v['year']): ?><span><?= (int)$v['year'] ?></span><?php endif; ?>
          <span class="badge-age age-<?= e($v['age_rating']) ?>"><?= e(age_short($v['age_rating'])) ?></span>
          <?php if ($v['kind'] === 'movie' && $v['duration_min']): ?><span><?= e(fmt_duration((int)$v['duration_min'])) ?></span><?php endif; ?>
        </div>
        <p class="hero-synopsis"><?= e(!empty($v['banner_subtitle']) ? $v['banner_subtitle'] : mb_strimwidth((string)$v['synopsis'], 0, 220, '…')) ?></p>
        <div class="hero-buttons">
          <a class="btn btn-primary btn-lg" href="<?= e($v['kind'] === 'series' ? video_link($v) : url('assistir', ['slug' => $v['slug']])) ?>"><?= icon('play') ?> Assistir</a>
          <a class="btn btn-glass btn-lg" href="<?= e(video_link($v)) ?>"><?= icon('info') ?> Mais informações</a>
          <button type="button" class="btn-circle btn-circle-lg fav-btn<?= $isFav ? ' active' : '' ?>" data-fav="<?= (int)$v['id'] ?>" aria-pressed="<?= $isFav ? 'true' : 'false' ?>" aria-label="Minha Lista"><?= icon($isFav ? 'check' : 'plus') ?></button>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
  <?php if (count($items) > 1): ?>
    <div class="hero-dots" role="tablist" aria-label="Escolher destaque">
      <?php foreach ($items as $i => $v): ?><button type="button" role="tab" class="hero-dot<?= $i === 0 ? ' active' : '' ?>" data-go="<?= $i ?>" aria-label="Destaque <?= $i + 1 ?>"></button><?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php
    return ob_get_clean();
}

/** Páginas institucionais: usa o texto editado no admin (settings) ou o padrão. */
function legal_page(string $title, string $settingKey, string $defaultHtml): void
{
    $custom = trim((string)setting($settingKey, ''));
    page_header(['title' => $title, 'body_class' => 'page-legal', 'desc' => $title . ' do ' . site_name()]);
    echo '<article class="legal"><h1>' . e($title) . '</h1><p class="muted small">Última atualização: ' . date('d/m/Y') . '</p>';
    if ($custom !== '') {
        foreach (preg_split('/\R{2,}/', $custom) as $para) echo '<p>' . nl2br(e(trim($para))) . '</p>';
    } else {
        echo $defaultHtml;
    }
    echo '</article>';
    page_footer();
}

function render_error_page(int $code, string $message = ''): void
{
    $titles = [
        403 => ['Acesso negado', 'Você não tem permissão para ver esta página.'],
        404 => ['Página não encontrada', 'O endereço que você acessou não existe ou foi removido.'],
        419 => ['Sessão expirada', 'Recarregue a página e tente novamente.'],
        429 => ['Calma lá!', 'Muitas requisições em pouco tempo.'],
        500 => ['Algo deu errado', 'Tivemos um problema inesperado. Já estamos de olho.'],
        503 => ['Voltamos já', 'Estamos em manutenção.'],
    ];
    [$t, $d] = $titles[$code] ?? ['Erro ' . $code, 'Não foi possível concluir a solicitação.'];
    if ($message !== '') $d = $message;
    header('Content-Type: text/html; charset=utf-8');
    try {
        $a = safe_color(setting('accent_color', '#E50914'), '#E50914');
        $name = site_name();
    } catch (Throwable $e) {
        $a = '#E50914';
        $name = 'ITAFLIX';
    }
    $home = function_exists('base_path') ? base_path() . '/' : '/';
    ?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($t) ?> · <?= e($name) ?></title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:radial-gradient(circle at 30% 20%,<?= $a ?>33,transparent 55%),#0b0b10;color:#f2f2f6;font-family:Inter,system-ui,sans-serif;text-align:center;padding:24px}
.box{max-width:520px}.logo{font-family:'Bebas Neue',Impact,sans-serif;font-size:2.4rem;letter-spacing:.12em;color:<?= $a ?>;text-decoration:none}
.code{font-size:clamp(5rem,22vw,9rem);font-weight:800;line-height:1;margin:.2em 0;background:linear-gradient(135deg,<?= $a ?>,#ff7a8a);-webkit-background-clip:text;background-clip:text;color:transparent}
h1{margin:0 0 .4em;font-size:1.6rem}p{color:#a8a8b8;line-height:1.6}a.btn{display:inline-block;margin-top:18px;padding:13px 28px;border-radius:10px;background:<?= $a ?>;color:#fff;text-decoration:none;font-weight:600}
</style></head>
<body><div class="box"><a class="logo" href="<?= e($home) ?>"><?= e(strtoupper($name)) ?></a><div class="code"><?= (int)$code ?></div><h1><?= e($t) ?></h1><p><?= e($d) ?></p><a class="btn" href="<?= e($home) ?>">Voltar ao início</a></div></body></html>
<?php
}

/** Abre uma página de autenticação (cartão central com logo). Fechar com auth_close(). */
function auth_open(string $title, string $subtitle = '', array $o = []): void
{
    page_header(array_merge(['title' => $title, 'bare' => true, 'noindex' => true, 'body_class' => 'auth-body', 'private' => true], $o));
    ?>
<div class="auth-wrap">
  <div class="auth-bg" aria-hidden="true"></div>
  <a class="auth-logo logo" href="<?= url('home') ?>"><?= logo_html() ?></a>
  <section class="auth-card">
    <h1><?= e($title) ?></h1>
    <?php if ($subtitle): ?><p class="muted"><?= e($subtitle) ?></p><?php endif; ?>
<?php
}

function auth_close(array $o = []): void
{
    echo "  </section>\n</div>\n";
    page_footer(array_merge(['bare' => true], $o));
}
