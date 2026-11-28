<?php
define('ITAFLIX_NO_CRON', true);
if (isset($_GET['export'])) define('ITAFLIX_NO_GZIP', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('users');

const USERS_KEYS = ['q', 'role', 'status', 'plan', 'sort', 'dir', 'p'];

// ---------- Ações em massa ----------
if (is_post()) {
    csrf_check();
    $back = sys_back_url('users', post_str('qs', 400), USERS_KEYS);
    $bulk = post_str('bulk', 10);
    $ids = sys_int_list($_POST['ids'] ?? []);
    if (!in_array($bulk, ['ban', 'unban', 'delete'], true) || !$ids) {
        admin_done('error', 'Selecione ao menos um usuário e uma ação.', $back);
    }
    $ok = 0;
    $fails = [];
    foreach ($ids as $id) {
        [$r, $m] = sys_user_action($bulk, $user, $id);
        $r ? $ok++ : $fails[] = $m;
    }
    $verbs = ['ban' => 'banido(s)', 'unban' => 'reativado(s)', 'delete' => 'excluído(s)'];
    if ($fails) flash('error', count($fails) . ' não processado(s): ' . implode(' ', array_slice(array_unique($fails), 0, 3)));
    if ($ok) flash('success', $ok . ' usuário(s) ' . $verbs[$bulk] . '.');
    redirect($back);
}

// ---------- Filtros ----------
$lp = list_params(['id', 'name', 'email', 'role', 'status', 'plan', 'created', 'login'], 'created', 'DESC');
$role = get_str('role', 20);
$status = get_str('status', 20);
$planId = ctype_digit(get_str('plan', 10)) ? (int)get_str('plan', 10) : 0;
if (!isset(ROLE_LEVELS[$role])) $role = '';
if (!in_array($status, ['active', 'banned', 'pending'], true)) $status = '';

$where = ['1=1'];
$params = [];
if ($lp['q'] !== '') {
    $like = '%' . like_escape($lp['q']) . '%';
    $where[] = '(u.name LIKE ? OR u.email LIKE ?' . (ctype_digit($lp['q']) ? ' OR u.id = ?' : '') . ')';
    array_push($params, $like, $like);
    if (ctype_digit($lp['q'])) $params[] = (int)$lp['q'];
}
if ($role !== '') { $where[] = 'u.role = ?'; $params[] = $role; }
if ($status !== '') { $where[] = 'u.status = ?'; $params[] = $status; }
if ($planId > 0) { $where[] = 'u.plan_id = ?'; $params[] = $planId; }
$whereSql = implode(' AND ', $where);

$sortCols = ['id' => 'u.id', 'name' => 'u.name', 'email' => 'u.email', 'role' => 'u.role', 'status' => 'u.status',
    'plan' => 'p.level', 'created' => 'u.created_at', 'login' => 'u.last_login_at'];
$orderSql = $sortCols[$lp['sort']] . ' ' . $lp['dir'] . ', u.id DESC';
$fromSql = 'FROM users u LEFT JOIN plans p ON p.id = u.plan_id WHERE ' . $whereSql;
$selectSql = 'SELECT u.id, u.name, u.email, u.role, u.status, u.plan_id, u.plan_expires_at, u.created_at, u.last_login_at, p.name AS plan_name, p.level AS plan_level ';

// ---------- Exportação CSV ----------
if (isset($_GET['export'])) {
    activity_log('users.export', 'user', null, 'Exportação CSV');
    $gen = (function () use ($selectSql, $fromSql, $orderSql, $params) {
        foreach (sys_chunked($selectSql . $fromSql . ' ORDER BY ' . $orderSql, $params) as $r) {
            yield [$r['id'], $r['name'], $r['email'], ROLE_LABELS[$r['role']] ?? $r['role'], $r['status'], $r['plan_name'] ?? '',
                $r['plan_expires_at'] ?? '', $r['created_at'], $r['last_login_at'] ?? ''];
        }
    })();
    sys_csv_download('usuarios-' . date('Ymd-His') . '.csv', ['ID', 'Nome', 'E-mail', 'Papel', 'Status', 'Plano', 'Validade do plano', 'Cadastro', 'Último login'], $gen);
}

$total = (int)db_val('SELECT COUNT(*) ' . $fromSql, $params);
$pg = paginate($total, SYS_PER_PAGE, $lp['p']);
$rows = db_all($selectSql . $fromSql . ' ORDER BY ' . $orderSql . ' LIMIT ' . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $params);
$plans = db_all('SELECT id, name FROM plans ORDER BY sort_order, id');

$keep = array_filter(['role' => $role, 'status' => $status, 'plan' => $planId ?: ''], fn($v) => $v !== '');
$curQs = http_build_query(array_filter(array_merge($keep, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir'], 'p' => $pg['page'] > 1 ? $pg['page'] : '']), fn($v) => $v !== ''));
$exportUrl = url('admin/users', array_merge($keep, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir'], 'export' => 1]));

admin_header('Usuários', 'users', [
    'subtitle' => number_format($total, 0, ',', '.') . ' usuário(s) encontrado(s)',
    'actions' => '<a class="btn btn-ghost btn-sm" href="' . e($exportUrl) . '">' . icon('download') . ' Exportar CSV</a>',
    'css' => ['admin-system.css'],
]);
?>
<form class="toolbar" method="get" role="search">
  <div class="search-input"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($lp['q']) ?>" placeholder="Buscar por nome, e-mail ou ID" aria-label="Buscar usuários"></div>
  <select class="select" name="role" aria-label="Filtrar por papel">
    <option value="">Todos os papéis</option>
    <?php foreach (ROLE_LABELS as $k => $l): ?><option value="<?= e($k) ?>"<?= $role === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
  </select>
  <select class="select" name="status" aria-label="Filtrar por status">
    <option value="">Todos os status</option>
    <?php foreach (['active' => 'Ativos', 'pending' => 'Pendentes', 'banned' => 'Banidos'] as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
  </select>
  <select class="select" name="plan" aria-label="Filtrar por plano">
    <option value="">Todos os planos</option>
    <?php foreach ($plans as $pl): ?><option value="<?= (int)$pl['id'] ?>"<?= $planId === (int)$pl['id'] ? ' selected' : '' ?>><?= e($pl['name']) ?></option><?php endforeach; ?>
  </select>
  <input type="hidden" name="sort" value="<?= e($lp['sort']) ?>"><input type="hidden" name="dir" value="<?= e($lp['dir']) ?>">
  <button class="btn btn-primary btn-sm" type="submit"><?= icon('filter') ?> Filtrar</button>
  <?php if ($lp['q'] !== '' || $role !== '' || $status !== '' || $planId): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/users')) ?>">Limpar</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="panel empty-state"><?= icon('users') ?><p>Nenhum usuário encontrado com esses filtros.</p></div>
<?php else: ?>
<form method="post" data-bulk>
  <?= csrf_field() ?>
  <input type="hidden" name="qs" value="<?= e($curQs) ?>">
  <div class="bulk-bar" role="region" aria-label="Ações em massa">
    <strong><span data-count>0</span> selecionado(s)</strong>
    <button class="btn btn-sm btn-soft" type="submit" name="bulk" value="unban" data-confirm="Reativar os usuários selecionados?" data-confirm-ok="Reativar"><?= icon('check-circle') ?> Desbanir</button>
    <button class="btn btn-sm btn-soft" type="submit" name="bulk" value="ban" data-confirm="Banir os usuários selecionados? Eles perderão o acesso imediatamente."><?= icon('ban') ?> Banir</button>
    <button class="btn btn-sm btn-danger" type="submit" name="bulk" value="delete" data-confirm="Excluir DEFINITIVAMENTE as contas selecionadas, com perfis, histórico e pagamentos? Esta ação não pode ser desfeita." data-confirm-ok="Excluir"><?= icon('trash') ?> Excluir</button>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr>
        <th style="width:40px"><input type="checkbox" class="bulk-all" aria-label="Selecionar todos"></th>
        <?= sort_th('Usuário', 'name', $lp, $keep) ?>
        <?= sort_th('Papel', 'role', $lp, $keep) ?>
        <?= sort_th('Status', 'status', $lp, $keep) ?>
        <?= sort_th('Plano', 'plan', $lp, $keep) ?>
        <?= sort_th('Cadastro', 'created', $lp, $keep) ?>
        <?= sort_th('Último login', 'login', $lp, $keep) ?>
        <th></th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $self = (int)$r['id'] === (int)$user['id'];
          $manage = !$self && sys_can_manage_user($user, $r);
          $expired = $r['plan_expires_at'] && strtotime($r['plan_expires_at']) < time(); ?>
        <tr>
          <td><input type="checkbox" class="bulk-check" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Selecionar <?= e($r['name']) ?>"<?= $manage ? '' : ' disabled' ?>></td>
          <td>
            <div class="cell-title">
              <?= avatar_html('a' . (($r['id'] % 8) + 1), $r['name'], 'avatar-sm') ?>
              <div><strong><a href="<?= e(url('admin/user-edit', ['id' => $r['id']])) ?>"><?= e($r['name']) ?></a><?= $self ? ' <span class="badge">você</span>' : '' ?></strong><small><?= e($r['email']) ?> · #<?= (int)$r['id'] ?></small></div>
            </div>
          </td>
          <td><?= sys_role_badge($r['role']) ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td>
            <?= e($r['plan_name'] ?? '—') ?>
            <?php if ($r['plan_expires_at'] && (int)$r['plan_level'] > 0): ?><small class="muted" style="display:block"><?= $expired ? 'Expirou em ' : 'Até ' ?><?= e(fmt_date($r['plan_expires_at'])) ?></small><?php endif; ?>
          </td>
          <td><?= e(fmt_date($r['created_at'])) ?></td>
          <td><?= $r['last_login_at'] ? e(time_ago($r['last_login_at'])) : '—' ?></td>
          <td><div class="actions"><a class="btn btn-soft btn-sm" href="<?= e(url('admin/user-edit', ['id' => $r['id']])) ?>"><?= icon('pencil') ?> <?= $manage || $self ? 'Editar' : 'Ver' ?></a></div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</form>
<?= pagination_html($pg, array_merge($keep, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir']])) ?>
<?php endif; ?>
<?php admin_footer(); ?>
