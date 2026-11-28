<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

/** Itens do menu: [chave, rótulo, ícone, página, permissão] */
function admin_menu(): array
{
    return [
        'Geral' => [
            ['dashboard', 'Dashboard', 'layout-dashboard', 'index', 'dashboard'],
        ],
        'Catálogo' => [
            ['videos', 'Filmes e séries', 'film', 'videos', 'videos'],
            ['categories', 'Categorias', 'tag', 'categories', 'catalog'],
            ['banners', 'Banners da home', 'image', 'banners', 'banners'],
        ],
        'Pessoas' => [
            ['users', 'Usuários', 'users', 'users', 'users'],
        ],
        'Monetização' => [
            ['plans', 'Planos', 'crown', 'plans', 'plans'],
            ['coupons', 'Cupons', 'ticket', 'coupons', 'plans'],
            ['payments', 'Pagamentos', 'credit-card', 'payments', 'payments'],
        ],
        'Moderação' => [
            ['comments', 'Comentários', 'message-square', 'comments', 'moderation'],
            ['reports', 'Denúncias e DMCA', 'flag', 'reports', 'moderation'],
            ['inbox', 'Mensagens de contato', 'inbox', 'inbox', 'inbox'],
        ],
        'Sistema' => [
            ['settings', 'Configurações', 'settings', 'settings', 'settings'],
            ['diagnostics', 'Diagnóstico', 'server', 'diagnostics', 'diagnostics'],
            ['logs', 'Logs de atividade', 'activity', 'logs', 'logs'],
            ['backup', 'Backup', 'database', 'backup', 'backup'],
        ],
    ];
}

/**
 * Abre a página do admin (head + sidebar + topbar).
 * $o: css[] (arquivos em assets/css), actions (HTML de botões no topo), subtitle.
 */
function admin_header(string $title, string $active = '', array $o = []): void
{
    $u = current_user();
    header('Content-Type: text/html; charset=utf-8');
    no_cache_headers();
    $theme = setting('default_theme', 'dark') === 'light' ? 'light' : 'dark';
    ?>
<!doctype html>
<html lang="pt-BR" data-theme="<?= $theme ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> · Admin <?= e(site_name()) ?></title>
<?= csrf_meta() ?>
<link rel="icon" href="<?= base_path() ?>/assets/img/favicon.svg">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/base.css') ?>">
<link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
<?php foreach ($o['css'] ?? [] as $css): ?><link rel="stylesheet" href="<?= asset('css/' . $css) ?>"><?php endforeach; ?>
<style><?= theme_css() ?></style>
<script nonce="<?= csp_nonce() ?>">try{var t=localStorage.getItem('itaflix-theme');if(t==='light'||t==='dark')document.documentElement.dataset.theme=t;if(localStorage.getItem('itaflix-admin-collapsed')==='1')document.documentElement.classList.add('sb-collapsed');}catch(e){}</script>
</head>
<body class="admin-body">
<a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<div class="admin-shell">
  <aside class="sidebar" id="sidebar" aria-label="Menu do painel">
    <div class="sidebar-head">
      <a class="logo" href="<?= url('admin/index') ?>"><?= logo_html() ?><span class="logo-tag">ADMIN</span></a>
    </div>
    <nav class="sidebar-nav">
      <?php foreach (admin_menu() as $group => $items):
          $visible = array_filter($items, fn($i) => can($i[4]));
          if (!$visible) continue; ?>
        <div class="nav-group"><span class="nav-group-title"><?= e($group) ?></span>
          <?php foreach ($visible as [$key, $label, $ic, $page]): ?>
            <a class="side-link<?= $active === $key ? ' active' : '' ?>" href="<?= url('admin/' . $page) ?>" title="<?= e($label) ?>"><?= icon($ic) ?><span><?= e($label) ?></span></a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <a class="side-link" href="<?= url('home') ?>" target="_blank" rel="noopener" title="Ver site"><?= icon('external') ?><span>Ver o site</span></a>
    </div>
  </aside>
  <div class="sidebar-overlay" id="sidebarOverlay"></div>
  <div class="admin-main">
    <header class="topbar">
      <button class="icon-btn" id="sidebarToggle" aria-label="Recolher ou expandir menu" aria-controls="sidebar"><?= icon('panel-left') ?></button>
      <h1 class="topbar-title"><?= e($title) ?></h1>
      <div class="topbar-actions">
        <button class="icon-btn theme-toggle" id="themeToggle" aria-label="Alternar tema"><?= icon('moon', 'i-dark') ?><?= icon('sun', 'i-light') ?></button>
        <div class="topbar-user">
          <?= avatar_html('a' . (($u['id'] % 8) + 1), $u['name'], 'avatar-sm') ?>
          <div class="topbar-user-info"><strong><?= e($u['name']) ?></strong><small><?= e(ROLE_LABELS[$u['role']] ?? $u['role']) ?></small></div>
        </div>
        <form method="post" action="<?= url('admin/logout') ?>"><?= csrf_field() ?><button class="icon-btn" type="submit" aria-label="Sair" title="Sair"><?= icon('log-out') ?></button></form>
      </div>
    </header>
    <main class="admin-content" id="conteudo">
      <?php if (!empty($o['actions']) || !empty($o['subtitle'])): ?>
        <div class="page-head">
          <div><?php if (!empty($o['subtitle'])): ?><p class="muted"><?= e($o['subtitle']) ?></p><?php endif; ?></div>
          <div class="page-actions"><?= $o['actions'] ?? '' ?></div>
        </div>
      <?php endif; ?>
      <?php if (is_dir(PUBLIC_PATH . '/install') && can('settings')): ?>
        <div class="alert alert-warning"><?= icon('alert') ?> <strong>Atenção:</strong> a pasta <code>/install</code> ainda existe. Apague-a do servidor por segurança.</div>
      <?php endif; ?>
      <?php foreach (flash() ?? [] as $f): ?>
        <div class="alert alert-<?= $f['type'] === 'error' ? 'error' : e($f['type']) ?>" role="status"><?= e($f['msg']) ?></div>
      <?php endforeach; ?>
<?php
}

/** Fecha a página. $o: js[] (arquivos em assets/js ou URLs completas), js_config[] */
function admin_footer(array $o = []): void
{
    ?>
    </main>
  </div>
</div>
<div class="toast-wrap" id="toasts" aria-live="polite"></div>
<?= js_config($o['js_config'] ?? []) ?>
<script src="<?= asset('js/core.js') ?>" defer></script>
<script src="<?= asset('js/admin.js') ?>" defer></script>
<?php foreach ($o['js'] ?? [] as $js): ?><script src="<?= preg_match('#^https?://#', $js) ? e($js) : asset('js/' . $js) ?>" defer></script><?php endforeach; ?>
</body>
</html>
<?php
}

/** Registra atividade + flash + redireciona (padrão de todas as ações POST do admin). */
function admin_done(string $type, string $msg, string $to): void
{
    flash($type, $msg);
    redirect($to);
}

/** Lê parâmetros comuns de listagens: q, sort, dir, p. */
function list_params(array $allowedSorts, string $defaultSort, string $defaultDir = 'DESC'): array
{
    $sort = get_str('sort', 30);
    if (!in_array($sort, $allowedSorts, true)) $sort = $defaultSort;
    $d = strtoupper(get_str('dir', 4));
    $dir = in_array($d, ['ASC', 'DESC'], true) ? $d : $defaultDir;
    return ['q' => get_str('q', 100), 'sort' => $sort, 'dir' => $dir, 'p' => max(1, (int)($_GET['p'] ?? 1))];
}

/** Cabeçalho de coluna ordenável. */
function sort_th(string $label, string $col, array $lp, array $keep = []): string
{
    $dir = ($lp['sort'] === $col && $lp['dir'] === 'ASC') ? 'DESC' : 'ASC';
    $q = http_build_query(array_merge($keep, ['q' => $lp['q'], 'sort' => $col, 'dir' => $dir]));
    $arrow = $lp['sort'] === $col ? ($lp['dir'] === 'ASC' ? ' ▲' : ' ▼') : '';
    return '<th><a href="?' . e($q) . '">' . e($label) . $arrow . '</a></th>';
}

function status_badge(string $status): string
{
    $map = [
        'published' => ['Publicado', 'success'], 'draft' => ['Rascunho', ''], 'scheduled' => ['Agendado', 'info'],
        'active' => ['Ativo', 'success'], 'banned' => ['Banido', 'danger'], 'pending' => ['Pendente', 'warning'],
        'approved' => ['Aprovado', 'success'], 'refunded' => ['Estornado', 'danger'], 'rejected' => ['Recusado', 'danger'],
        'expired' => ['Expirado', ''], 'cancelled' => ['Cancelado', ''], 'visible' => ['Visível', 'success'], 'hidden' => ['Oculto', 'danger'],
        'open' => ['Aberta', 'warning'], 'resolved' => ['Resolvida', 'success'], 'dismissed' => ['Descartada', ''],
    ];
    [$label, $cls] = $map[$status] ?? [$status, ''];
    return '<span class="badge' . ($cls ? ' badge-' . $cls : '') . '">' . e($label) . '</span>';
}
