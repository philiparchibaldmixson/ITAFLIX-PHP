<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
$user = require_admin('dashboard');

$seeMoney = can('payments');
$seeLogs = can('logs');
$months = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

// ---------- Cartões ----------
$totalUsers = (int)db_val('SELECT COUNT(*) FROM users');
$subscribers = (int)db_val('SELECT COUNT(*) FROM users u JOIN plans p ON p.id = u.plan_id WHERE u.plan_expires_at > NOW() AND p.level > 0');
$publishedVideos = (int)db_val('SELECT COUNT(*) FROM videos v WHERE ' . VISIBLE_SQL);
$totalViews = (int)db_val('SELECT COALESCE(SUM(views), 0) FROM videos');
$revenueMonth = $revenueTotal = 0.0;
if ($seeMoney) {
    $revenueMonth = (float)db_val("SELECT COALESCE(SUM(amount), 0) FROM payments_log WHERE status = 'approved' AND created_at >= ?", [date('Y-m-01 00:00:00')]);
    $revenueTotal = (float)db_val("SELECT COALESCE(SUM(amount), 0) FROM payments_log WHERE status = 'approved'");
}

// ---------- Gráficos (zeros nos períodos vazios) ----------
$days = [];
for ($i = 29; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i day"))] = 0;
foreach (db_all('SELECT DATE(viewed_at) AS d, COUNT(*) AS n FROM view_log WHERE viewed_at >= ? GROUP BY DATE(viewed_at)', [array_key_first($days) . ' 00:00:00']) as $r) {
    if (isset($days[$r['d']])) $days[$r['d']] = (int)$r['n'];
}
$viewsChart = ['labels' => array_map(fn($d) => date('d/m', strtotime($d)), array_keys($days)), 'data' => array_values($days)];

$weeks = [];
$monday = strtotime('monday this week');
for ($i = 11; $i >= 0; $i--) $weeks[date('Y-m-d', strtotime("-$i week", $monday))] = 0;
foreach (db_all('SELECT DATE(DATE_SUB(created_at, INTERVAL WEEKDAY(created_at) DAY)) AS w, COUNT(*) AS n FROM users WHERE created_at >= ? GROUP BY w', [array_key_first($weeks) . ' 00:00:00']) as $r) {
    if (isset($weeks[$r['w']])) $weeks[$r['w']] = (int)$r['n'];
}
$signupsChart = ['labels' => array_map(fn($d) => date('d/m', strtotime($d)), array_keys($weeks)), 'data' => array_values($weeks)];

$top = db_all('SELECT title, views FROM videos WHERE views > 0 ORDER BY views DESC, id LIMIT 10');
$topChart = ['labels' => array_column($top, 'title'), 'data' => array_map('intval', array_column($top, 'views'))];

$revenueChart = null;
if ($seeMoney) {
    $mon = [];
    for ($i = 11; $i >= 0; $i--) $mon[date('Y-m', strtotime(date('Y-m-01') . " -$i month"))] = 0.0;
    foreach (db_all("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, SUM(amount) AS total FROM payments_log WHERE status = 'approved' AND created_at >= ? GROUP BY ym", [array_key_first($mon) . '-01 00:00:00']) as $r) {
        if (isset($mon[$r['ym']])) $mon[$r['ym']] = round((float)$r['total'], 2);
    }
    $revenueChart = ['labels' => array_map(fn($ym) => $months[(int)substr($ym, 5, 2) - 1] . '/' . substr($ym, 2, 2), array_keys($mon)), 'data' => array_values($mon)];
}

// ---------- Pendências ----------
$pending = [];
if (can('moderation')) {
    $pending[] = ['Comentários pendentes', (int)db_val("SELECT COUNT(*) FROM comments WHERE status = 'pending'"), url('admin/comments'), 'message-square'];
    $pending[] = ['Denúncias abertas', (int)db_val("SELECT COUNT(*) FROM reports WHERE status = 'open'"), url('admin/reports'), 'flag'];
}
if ($seeMoney) $pending[] = ['Pagamentos pendentes', (int)db_val("SELECT COUNT(*) FROM payments_log WHERE status = 'pending'"), url('admin/payments'), 'credit-card'];
if (can('inbox')) $pending[] = ['Mensagens não lidas', (int)db_val('SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL'), url('admin/inbox'), 'inbox'];

$activities = $seeLogs ? db_all('SELECT a.action, a.entity, a.details, a.created_at, u.name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8') : [];

admin_header('Dashboard', 'dashboard', ['css' => ['admin-catalog.css'], 'subtitle' => 'Olá, ' . explode(' ', $user['name'])[0] . '! Veja como está o ' . site_name() . ' hoje.']);
?>
<div class="alert alert-info" role="note"><?= icon('info') ?> <strong>Direitos autorais:</strong> publique apenas conteúdo próprio ou devidamente licenciado. Remova imediatamente qualquer título alvo de denúncia procedente (veja <em>Denúncias e DMCA</em>).</div>

<div class="stat-grid">
  <div class="stat-card"><div class="stat-icon"><?= icon('users') ?></div><div class="stat-label">Usuários</div><div class="stat-value"><?= number_format($totalUsers, 0, ',', '.') ?></div><div class="stat-sub">cadastros no total</div></div>
  <div class="stat-card"><div class="stat-icon"><?= icon('crown') ?></div><div class="stat-label">Assinantes ativos</div><div class="stat-value"><?= number_format($subscribers, 0, ',', '.') ?></div><div class="stat-sub">planos pagos vigentes</div></div>
  <div class="stat-card"><div class="stat-icon"><?= icon('film') ?></div><div class="stat-label">Vídeos publicados</div><div class="stat-value"><?= number_format($publishedVideos, 0, ',', '.') ?></div><div class="stat-sub">filmes e séries no ar</div></div>
  <div class="stat-card"><div class="stat-icon"><?= icon('eye') ?></div><div class="stat-label">Visualizações</div><div class="stat-value"><?= number_format($totalViews, 0, ',', '.') ?></div><div class="stat-sub">acumuladas</div></div>
  <?php if ($seeMoney): ?>
    <div class="stat-card"><div class="stat-icon"><?= icon('dollar') ?></div><div class="stat-label">Receita do mês</div><div class="stat-value"><?= e(fmt_money($revenueMonth)) ?></div><div class="stat-sub">pagamentos aprovados em <?= e($months[(int)date('n') - 1]) ?></div></div>
    <div class="stat-card"><div class="stat-icon"><?= icon('credit-card') ?></div><div class="stat-label">Receita total</div><div class="stat-value"><?= e(fmt_money($revenueTotal)) ?></div><div class="stat-sub">desde o início</div></div>
  <?php endif; ?>
</div>

<div class="chart-grid">
  <section class="chart-card" aria-labelledby="c1"><h3 id="c1">Visualizações por dia <small class="muted">(30 dias)</small></h3><div class="chart-box"><canvas id="chartViews" role="img" aria-label="Gráfico de linhas: visualizações por dia nos últimos 30 dias"></canvas></div></section>
  <section class="chart-card" aria-labelledby="c2"><h3 id="c2">Cadastros por semana <small class="muted">(12 semanas)</small></h3><div class="chart-box"><canvas id="chartSignups" role="img" aria-label="Gráfico de barras: novos cadastros por semana"></canvas></div></section>
  <section class="chart-card" aria-labelledby="c3"><h3 id="c3">Top 10 títulos por visualizações</h3><div class="chart-box"><canvas id="chartTop" role="img" aria-label="Gráfico de barras: títulos mais assistidos"></canvas></div></section>
  <?php if ($seeMoney): ?>
    <section class="chart-card" aria-labelledby="c4"><h3 id="c4">Receita mensal <small class="muted">(12 meses)</small></h3><div class="chart-box"><canvas id="chartRevenue" role="img" aria-label="Gráfico de barras: receita por mês"></canvas></div></section>
  <?php endif; ?>
</div>

<div class="dash-grid">
  <?php if ($pending): ?>
  <section class="panel" aria-labelledby="h-pend">
    <h3 id="h-pend">Pendências</h3>
    <div class="pending-list">
      <?php foreach ($pending as [$label, $n, $href, $ic]): ?>
        <a class="pending-item" href="<?= e($href) ?>"><?= icon($ic) ?><span><?= e($label) ?></span><span class="count<?= $n ? '' : ' zero' ?>"><?= number_format($n, 0, ',', '.') ?></span></a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
  <?php if ($seeLogs): ?>
  <section class="panel" aria-labelledby="h-act">
    <h3 id="h-act">Últimas atividades</h3>
    <?php if ($activities): ?>
      <ul class="activity-list">
        <?php foreach ($activities as $a): ?>
          <li><span><strong><?= e($a['name'] ?? 'Sistema') ?></strong> · <code><?= e($a['action']) ?></code><?= $a['details'] !== '' ? ' <span class="muted">' . e(mb_strimwidth($a['details'], 0, 60, '…')) . '</span>' : '' ?></span><time datetime="<?= e($a['created_at']) ?>"><?= e(time_ago($a['created_at'])) ?></time></li>
        <?php endforeach; ?>
      </ul>
      <p style="margin:12px 0 0"><a href="<?= e(url('admin/logs')) ?>"><u>Ver todos os logs</u></a></p>
    <?php else: ?>
      <p class="muted">Nenhuma atividade registrada ainda.</p>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>
<?php
admin_footer([
    'js' => ['https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js', 'admin-dashboard.js'],
    'js_config' => ['dashboard' => ['views' => $viewsChart, 'signups' => $signupsChart, 'top' => $topChart, 'revenue' => $revenueChart]],
]);
