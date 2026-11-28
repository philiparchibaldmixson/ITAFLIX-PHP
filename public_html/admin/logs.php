<?php
define('ITAFLIX_NO_CRON', true);
if (isset($_GET['export'])) define('ITAFLIX_NO_GZIP', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('logs');

const LOG_PER_PAGE = 30;

$lp = list_params(['id', 'created', 'user', 'action', 'ip'], 'created', 'DESC');
$userQ = get_str('user', 100);
$action = get_str('action', 60);
$from = get_str('from', 10);
$to = get_str('to', 10);
if ($from !== '' && !sys_valid_date($from)) $from = '';
if ($to !== '' && !sys_valid_date($to)) $to = '';

$fromSql = 'FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id';
$where = ['1=1'];
$params = [];
if ($lp['q'] !== '') {
    $like = '%' . like_escape($lp['q']) . '%';
    $where[] = '(l.details LIKE ? OR l.action LIKE ? OR l.ip LIKE ? OR l.entity LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if ($userQ !== '') {
    $like = '%' . like_escape($userQ) . '%';
    $where[] = '(u.name LIKE ? OR u.email LIKE ?' . (ctype_digit($userQ) ? ' OR l.user_id = ?' : '') . ')';
    array_push($params, $like, $like);
    if (ctype_digit($userQ)) $params[] = (int)$userQ;
}
if ($action !== '') {
    $where[] = 'l.action LIKE ?';
    $params[] = like_escape($action) . '%';
}
if ($from !== '') { $where[] = 'l.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to !== '') { $where[] = 'l.created_at <= ?'; $params[] = $to . ' 23:59:59'; }
$whereSql = implode(' AND ', $where);

$sortCols = ['id' => 'l.id', 'created' => 'l.created_at', 'user' => 'u.name', 'action' => 'l.action', 'ip' => 'l.ip'];
$orderSql = $sortCols[$lp['sort']] . ' ' . $lp['dir'] . ', l.id DESC';
$selectSql = 'SELECT l.id, l.user_id, l.action, l.entity, l.entity_id, l.details, l.ip, l.created_at, u.name AS user_name, u.email ';
$keep = array_filter(['user' => $userQ, 'action' => $action, 'from' => $from, 'to' => $to], fn($v) => $v !== '');

if (isset($_GET['export'])) {
    activity_log('logs.export', 'logs', null, 'Exportação CSV');
    $gen = (function () use ($selectSql, $fromSql, $whereSql, $orderSql, $params) {
        foreach (sys_chunked($selectSql . $fromSql . ' WHERE ' . $whereSql . ' ORDER BY ' . $orderSql, $params, 1000, 50000) as $r) {
            yield [$r['id'], $r['created_at'], $r['user_name'] ?? ($r['user_id'] ? '#' . $r['user_id'] : 'Sistema'), $r['email'] ?? '', $r['action'], $r['entity'], $r['entity_id'] ?? '', $r['details'], $r['ip']];
        }
    })();
    sys_csv_download('logs-' . date('Ymd-His') . '.csv', ['ID', 'Data', 'Usuário', 'E-mail', 'Ação', 'Entidade', 'ID da entidade', 'Detalhes', 'IP'], $gen);
}

$total = (int)db_val("SELECT COUNT(*) $fromSql WHERE $whereSql", $params);
$pg = paginate($total, LOG_PER_PAGE, $lp['p']);
$rows = db_all($selectSql . $fromSql . " WHERE $whereSql ORDER BY $orderSql LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $params);
$actions = array_column(db_all('SELECT DISTINCT action FROM activity_logs ORDER BY action LIMIT 200'), 'action');

$qBase = array_merge($keep, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir']]);

/** Link para a entidade registrada, quando existir uma tela de admin para ela. */
function log_entity_link(array $r): string
{
    $id = (int)$r['entity_id'];
    if (!$id) return $r['entity'] !== '' ? e($r['entity']) : '—';
    $label = e($r['entity']) . ' #' . $id;
    $map = ['user' => url('admin/user-edit', ['id' => $id]), 'payment' => url('admin/payments', ['view' => $id]), 'report' => url('admin/reports', ['view' => $id]),
        'plan' => url('admin/plans', ['edit' => $id]), 'coupon' => url('admin/coupons', ['edit' => $id])];
    return isset($map[$r['entity']]) ? '<a href="' . e($map[$r['entity']]) . '">' . $label . '</a>' : $label;
}

admin_header('Logs de atividade', 'logs', [
    'css' => ['admin-system.css'],
    'subtitle' => number_format($total, 0, ',', '.') . ' registro(s)',
    'actions' => '<a class="btn btn-ghost btn-sm" href="' . e(url('admin/logs', array_merge($qBase, ['export' => 1]))) . '">' . icon('download') . ' Exportar CSV</a>',
]);
?>
<form class="toolbar" method="get" role="search">
  <div class="search-input"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($lp['q']) ?>" placeholder="Buscar em detalhes, ação ou IP" aria-label="Buscar nos logs"></div>
  <input class="input" type="text" name="user" value="<?= e($userQ) ?>" placeholder="Usuário (nome, e-mail ou ID)" aria-label="Filtrar por usuário" maxlength="100">
  <input class="input" type="text" name="action" value="<?= e($action) ?>" placeholder="Ação (ex.: user.)" list="actionList" aria-label="Filtrar por ação" maxlength="60">
  <datalist id="actionList"><?php foreach ($actions as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?></datalist>
  <label class="inline-field"><span class="muted">De</span><input class="input" type="date" name="from" value="<?= e($from) ?>"></label>
  <label class="inline-field"><span class="muted">Até</span><input class="input" type="date" name="to" value="<?= e($to) ?>"></label>
  <input type="hidden" name="sort" value="<?= e($lp['sort']) ?>"><input type="hidden" name="dir" value="<?= e($lp['dir']) ?>">
  <button class="btn btn-primary btn-sm" type="submit"><?= icon('filter') ?> Filtrar</button>
  <?php if ($lp['q'] !== '' || $keep): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/logs')) ?>">Limpar</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="panel empty-state"><?= icon('activity') ?><p>Nenhum registro encontrado.</p></div>
<?php else: ?>
<div class="table-wrap">
  <table class="table">
    <thead><tr><?= sort_th('Data', 'created', $lp, $keep) ?><?= sort_th('Usuário', 'user', $lp, $keep) ?><?= sort_th('Ação', 'action', $lp, $keep) ?><th>Entidade</th><th>Detalhes</th><?= sort_th('IP', 'ip', $lp, $keep) ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="nowrap"><?= e(fmt_date($r['created_at'], true)) ?></td>
        <td><?php if ($r['user_id'] && $r['user_name'] !== null): ?><a href="<?= e(url('admin/user-edit', ['id' => $r['user_id']])) ?>"><?= e($r['user_name']) ?></a><small class="muted" style="display:block"><?= e($r['email']) ?></small>
          <?php elseif ($r['user_id']): ?><span class="muted">Usuário #<?= (int)$r['user_id'] ?> (excluído)</span>
          <?php else: ?><span class="muted">Sistema / visitante</span><?php endif; ?></td>
        <td><code><?= e($r['action']) ?></code></td>
        <td><?= log_entity_link($r) ?></td>
        <td class="wrap-cell"><?= e($r['details']) ?></td>
        <td class="nowrap"><?= e($r['ip']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= pagination_html($pg, $qBase) ?>
<?php endif; ?>
<?php admin_footer(); ?>
