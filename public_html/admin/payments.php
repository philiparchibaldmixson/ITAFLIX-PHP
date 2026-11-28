<?php
define('ITAFLIX_NO_CRON', true);
if (isset($_GET['export'])) define('ITAFLIX_NO_GZIP', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('payments');

const PAY_KEYS = ['q', 'status', 'method', 'from', 'to', 'sort', 'dir', 'p', 'view'];
const PAY_STATUSES = ['pending' => 'Pendente', 'approved' => 'Aprovado', 'refunded' => 'Estornado', 'rejected' => 'Recusado'];
const PAY_METHODS = ['manual' => 'Manual', 'pix' => 'PIX', 'mercadopago' => 'Mercado Pago'];

// ---------- Ações ----------
if (is_post()) {
    csrf_check();
    $back = sys_back_url('payments', post_str('qs', 400), PAY_KEYS);
    $action = post_str('action', 10);
    $pid = (int)($_POST['id'] ?? 0);
    $p = $pid > 0 ? db_one('SELECT id, status FROM payments_log WHERE id = ?', [$pid]) : null;
    if (!$p) admin_done('error', 'Pagamento não encontrado.', $back);

    if ($action === 'approve') {
        if (!in_array($p['status'], ['pending', 'rejected'], true)) admin_done('error', 'Somente pagamentos pendentes ou recusados podem ser aprovados.', $back);
        if (approve_payment($pid, (int)$user['id'])) admin_done('success', "Pagamento #$pid aprovado e plano liberado ao usuário.", $back);
        admin_done('error', 'Não foi possível aprovar: o pagamento já foi aprovado ou o plano/usuário não existe mais.', $back);
    }
    if ($action === 'reject') {
        if ($p['status'] !== 'pending') admin_done('error', 'Somente pagamentos pendentes podem ser recusados.', $back);
        reject_payment($pid);
        admin_done('success', "Pagamento #$pid recusado.", $back);
    }
    if ($action === 'refund') {
        [$ok, $msg] = refund_payment($pid);
        admin_done($ok ? 'success' : 'error', "Pagamento #$pid: $msg", $back);
    }
    admin_done('error', 'Ação inválida.', $back);
}

// ---------- Filtros ----------
$lp = list_params(['id', 'user', 'plan', 'amount', 'method', 'status', 'created'], 'created', 'DESC');
$status = get_str('status', 12);
$method = get_str('method', 12);
$from = get_str('from', 10);
$to = get_str('to', 10);
if (!isset(PAY_STATUSES[$status])) $status = '';
if (!isset(PAY_METHODS[$method])) $method = '';
if ($from !== '' && !sys_valid_date($from)) $from = '';
if ($to !== '' && !sys_valid_date($to)) $to = '';

$fromSql = 'FROM payments_log pl JOIN users u ON u.id = pl.user_id JOIN plans pn ON pn.id = pl.plan_id LEFT JOIN coupons c ON c.id = pl.coupon_id';
$where = ['1=1'];
$params = [];
if ($lp['q'] !== '') {
    $like = '%' . like_escape($lp['q']) . '%';
    $where[] = '(u.name LIKE ? OR u.email LIKE ? OR pl.gateway_id LIKE ?' . (ctype_digit($lp['q']) ? ' OR pl.id = ?' : '') . ')';
    array_push($params, $like, $like, $like);
    if (ctype_digit($lp['q'])) $params[] = (int)$lp['q'];
}
if ($method !== '') { $where[] = 'pl.method = ?'; $params[] = $method; }
if ($from !== '') { $where[] = 'pl.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to !== '') { $where[] = 'pl.created_at <= ?'; $params[] = $to . ' 23:59:59'; }
$whereNoStatus = implode(' AND ', $where);
$paramsNoStatus = $params;
if ($status !== '') { $where[] = 'pl.status = ?'; $params[] = $status; }
$whereSql = implode(' AND ', $where);

$sortCols = ['id' => 'pl.id', 'user' => 'u.name', 'plan' => 'pn.name', 'amount' => 'pl.amount', 'method' => 'pl.method', 'status' => 'pl.status', 'created' => 'pl.created_at'];
$orderSql = $sortCols[$lp['sort']] . ' ' . $lp['dir'] . ', pl.id DESC';
$selectSql = 'SELECT pl.id, pl.amount, pl.discount, pl.method, pl.status, pl.gateway_id, pl.created_at, u.id AS user_id, u.name AS user_name, u.email, pn.name AS plan_name, c.code AS coupon ';

$keep = array_filter(['status' => $status, 'method' => $method, 'from' => $from, 'to' => $to], fn($v) => $v !== '');

// ---------- Exportação CSV ----------
if (isset($_GET['export'])) {
    activity_log('payments.export', 'payment', null, 'Exportação CSV');
    $gen = (function () use ($selectSql, $fromSql, $whereSql, $orderSql, $params) {
        foreach (sys_chunked($selectSql . $fromSql . ' WHERE ' . $whereSql . ' ORDER BY ' . $orderSql, $params) as $r) {
            yield [$r['id'], $r['created_at'], $r['user_name'], $r['email'], $r['plan_name'], $r['coupon'] ?? '',
                number_format((float)$r['amount'], 2, ',', ''), number_format((float)$r['discount'], 2, ',', ''),
                PAY_METHODS[$r['method']] ?? $r['method'], PAY_STATUSES[$r['status']] ?? $r['status'], $r['gateway_id'] ?? ''];
        }
    })();
    sys_csv_download('pagamentos-' . date('Ymd-His') . '.csv', ['ID', 'Data', 'Usuário', 'E-mail', 'Plano', 'Cupom', 'Valor (R$)', 'Desconto (R$)', 'Método', 'Status', 'ID no gateway'], $gen);
}

// Totais respeitam todos os filtros, exceto o de status.
$totals = ['pending' => [0, 0.0], 'approved' => [0, 0.0], 'refunded' => [0, 0.0], 'rejected' => [0, 0.0]];
foreach (db_all("SELECT pl.status, COUNT(*) AS n, COALESCE(SUM(pl.amount), 0) AS s $fromSql WHERE $whereNoStatus GROUP BY pl.status", $paramsNoStatus) as $t) {
    $totals[$t['status']] = [(int)$t['n'], (float)$t['s']];
}

$total = (int)db_val("SELECT COUNT(*) $fromSql WHERE $whereSql", $params);
$pg = paginate($total, SYS_PER_PAGE, $lp['p']);
$rows = db_all($selectSql . $fromSql . " WHERE $whereSql ORDER BY $orderSql LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $params);

$viewId = ctype_digit(get_str('view', 10)) ? (int)get_str('view', 10) : 0;
$detail = null;
if ($viewId > 0) {
    $detail = db_one('SELECT pl.*, u.name AS user_name, u.email, pn.name AS plan_name, pn.level AS plan_level, c.code AS coupon, c.percent AS coupon_percent,
        s.status AS sub_status, s.starts_at, s.ends_at
        FROM payments_log pl JOIN users u ON u.id = pl.user_id JOIN plans pn ON pn.id = pl.plan_id
        LEFT JOIN coupons c ON c.id = pl.coupon_id LEFT JOIN subscriptions s ON s.id = pl.subscription_id WHERE pl.id = ?', [$viewId]);
}

$qBase = array_merge($keep, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir']]);
$pageQ = $pg['page'] > 1 ? ['p' => $pg['page']] : [];
$curQs = http_build_query(array_filter(array_merge($qBase, $pageQ), fn($v) => $v !== ''));
$detailQs = http_build_query(array_filter(array_merge($qBase, $pageQ, ['view' => $viewId ?: '']), fn($v) => $v !== ''));

/** Formulário de ação (com confirmação). */
function pay_action_form(int $id, string $action, string $label, string $icon, string $btn, string $confirm, string $qs): string
{
    return '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="qs" value="' . e($qs) . '"><button class="btn ' . e($btn) . ' btn-sm" type="submit" data-confirm="' . e($confirm) . '" data-confirm-ok="' . e($label) . '">' . icon($icon) . ' ' . e($label) . '</button></form>';
}

function pay_actions(array $p, string $qs): string
{
    $id = (int)$p['id'];
    $h = '';
    if (in_array($p['status'], ['pending', 'rejected'], true)) {
        $h .= pay_action_form($id, 'approve', 'Aprovar', 'check-circle', 'btn-success', "Aprovar manualmente o pagamento #$id? O plano será liberado e o usuário receberá um e-mail.", $qs);
    }
    if ($p['status'] === 'pending') {
        $h .= pay_action_form($id, 'reject', 'Recusar', 'x', 'btn-soft', "Recusar o pagamento #$id?", $qs);
    }
    if ($p['status'] === 'approved') {
        $h .= pay_action_form($id, 'refund', 'Estornar', 'refresh', 'btn-danger', "Estornar o pagamento #$id? O usuário volta ao plano gratuito e, no Mercado Pago, o valor é devolvido ao pagador.", $qs);
    }
    return $h;
}

admin_header('Pagamentos', 'payments', [
    'css' => ['admin-system.css'],
    'subtitle' => number_format($total, 0, ',', '.') . ' pagamento(s) no filtro atual',
    'actions' => '<a class="btn btn-ghost btn-sm" href="' . e(url('admin/payments', array_merge($qBase, ['export' => 1]))) . '">' . icon('download') . ' Exportar CSV</a>',
]);
?>
<div class="stat-grid sys-stats">
  <?php foreach (['approved' => ['Aprovado', 'check-circle'], 'pending' => ['Pendente', 'clock'], 'refunded' => ['Estornado', 'refresh'], 'rejected' => ['Recusado', 'ban']] as $k => [$label, $ic]): ?>
    <a class="stat-card<?= $status === $k ? ' is-active' : '' ?>" href="<?= e(url('admin/payments', array_merge(array_diff_key($qBase, ['status' => 1]), ['status' => $status === $k ? '' : $k]))) ?>">
      <div class="stat-icon"><?= icon($ic) ?></div>
      <div class="stat-label"><?= e($label) ?></div>
      <div class="stat-value"><?= e(fmt_money($totals[$k][1])) ?></div>
      <div class="stat-sub"><?= (int)$totals[$k][0] ?> pagamento(s)</div>
    </a>
  <?php endforeach; ?>
</div>

<?php if ($viewId > 0): ?>
  <?php if (!$detail): ?>
    <div class="alert alert-error">Pagamento #<?= $viewId ?> não encontrado.</div>
  <?php else:
      $payload = json_decode((string)$detail['gateway_payload'], true);
      $ticket = is_array($payload) && !empty($payload['ticket']) && preg_match('#^https://#i', (string)$payload['ticket']) ? $payload['ticket'] : null; ?>
    <section class="panel sys-detail" aria-label="Detalhes do pagamento">
      <div class="page-head"><h3 style="margin:0">Pagamento #<?= (int)$detail['id'] ?> <?= status_badge($detail['status']) ?></h3>
        <div class="page-actions"><?= pay_actions($detail, $detailQs) ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/payments', array_merge($qBase, $pageQ))) ?>"><?= icon('x') ?> Fechar</a></div></div>
      <dl class="kv">
        <dt>Usuário</dt><dd><a href="<?= e(url('admin/user-edit', ['id' => $detail['user_id']])) ?>"><?= e($detail['user_name']) ?></a> · <?= e($detail['email']) ?></dd>
        <dt>Plano</dt><dd><?= e($detail['plan_name']) ?> (nível <?= (int)$detail['plan_level'] ?>)</dd>
        <dt>Valor cobrado</dt><dd><?= e(fmt_money($detail['amount'])) ?><?= (float)$detail['discount'] > 0 ? ' <span class="muted">(desconto de ' . e(fmt_money($detail['discount'])) . ')</span>' : '' ?></dd>
        <dt>Cupom</dt><dd><?= $detail['coupon'] ? '<code>' . e($detail['coupon']) . '</code> · ' . (int)$detail['coupon_percent'] . '%' : '—' ?></dd>
        <dt>Método</dt><dd><?= e(PAY_METHODS[$detail['method']] ?? $detail['method']) ?></dd>
        <dt>ID no gateway</dt><dd><?= $detail['gateway_id'] ? '<code>' . e($detail['gateway_id']) . '</code>' : '—' ?></dd>
        <dt>Assinatura</dt><dd><?= $detail['subscription_id'] ? '#' . (int)$detail['subscription_id'] . ' · ' . status_badge((string)$detail['sub_status']) . ($detail['ends_at'] ? ' até ' . e(fmt_date($detail['ends_at'])) : '') : '—' ?></dd>
        <dt>Criado em</dt><dd><?= e(fmt_date($detail['created_at'], true)) ?></dd>
        <dt>Atualizado em</dt><dd><?= e(fmt_date($detail['updated_at'], true)) ?></dd>
        <?php if ($ticket): ?><dt>Comprovante</dt><dd><a href="<?= e($ticket) ?>" target="_blank" rel="noopener noreferrer">Abrir no Mercado Pago <?= icon('external', 'icon-sm') ?></a></dd><?php endif; ?>
        <dt>Código PIX (copia e cola)</dt><dd><?= $detail['pix_code'] ? '<code class="break-all">' . e($detail['pix_code']) . '</code>' : '—' ?></dd>
      </dl>
    </section>
  <?php endif; ?>
<?php endif; ?>

<form class="toolbar" method="get" role="search">
  <div class="search-input"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($lp['q']) ?>" placeholder="Usuário, e-mail, ID do pagamento ou do gateway" aria-label="Buscar pagamentos"></div>
  <select class="select" name="status" aria-label="Status"><option value="">Todos os status</option><?php foreach (PAY_STATUSES as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <select class="select" name="method" aria-label="Método"><option value="">Todos os métodos</option><?php foreach (PAY_METHODS as $k => $l): ?><option value="<?= e($k) ?>"<?= $method === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <label class="inline-field"><span class="muted">De</span><input class="input" type="date" name="from" value="<?= e($from) ?>"></label>
  <label class="inline-field"><span class="muted">Até</span><input class="input" type="date" name="to" value="<?= e($to) ?>"></label>
  <input type="hidden" name="sort" value="<?= e($lp['sort']) ?>"><input type="hidden" name="dir" value="<?= e($lp['dir']) ?>">
  <button class="btn btn-primary btn-sm" type="submit"><?= icon('filter') ?> Filtrar</button>
  <?php if ($lp['q'] !== '' || $keep): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/payments')) ?>">Limpar</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="panel empty-state"><?= icon('credit-card') ?><p>Nenhum pagamento encontrado.</p></div>
<?php else: ?>
<div class="table-wrap">
  <table class="table">
    <thead><tr>
      <?= sort_th('#', 'id', $lp, $keep) ?><?= sort_th('Data', 'created', $lp, $keep) ?><?= sort_th('Usuário', 'user', $lp, $keep) ?><?= sort_th('Plano', 'plan', $lp, $keep) ?>
      <?= sort_th('Valor', 'amount', $lp, $keep) ?><?= sort_th('Método', 'method', $lp, $keep) ?><?= sort_th('Status', 'status', $lp, $keep) ?><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?= e(url('admin/payments', array_merge($qBase, $pageQ, ['view' => $r['id']]))) ?>">#<?= (int)$r['id'] ?></a></td>
        <td><?= e(fmt_date($r['created_at'], true)) ?></td>
        <td><a href="<?= e(url('admin/user-edit', ['id' => $r['user_id']])) ?>"><strong><?= e($r['user_name']) ?></strong></a><small class="muted" style="display:block"><?= e($r['email']) ?></small></td>
        <td><?= e($r['plan_name']) ?><?= $r['coupon'] ? '<small class="muted" style="display:block">Cupom ' . e($r['coupon']) . '</small>' : '' ?></td>
        <td class="num"><?= e(fmt_money($r['amount'])) ?></td>
        <td><?= e(PAY_METHODS[$r['method']] ?? $r['method']) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td><div class="actions">
          <?= pay_actions($r, $curQs) ?>
          <a class="btn btn-soft btn-sm" href="<?= e(url('admin/payments', array_merge($qBase, $pageQ, ['view' => $r['id']]))) ?>"><?= icon('eye') ?> Detalhes</a>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= pagination_html($pg, $qBase) ?>
<?php endif; ?>
<?php admin_footer(); ?>
