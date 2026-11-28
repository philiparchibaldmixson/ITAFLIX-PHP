<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('plans');

$self = url('admin/coupons');
$errors = [];
$editId = ctype_digit(get_str('edit', 10)) ? (int)get_str('edit', 10) : 0;
$showForm = $editId > 0 || get_str('new', 1) === '1';
$form = ['id' => 0, 'code' => '', 'percent' => 10, 'valid_until' => '', 'max_uses' => 0, 'used' => 0, 'active' => 1];
if ($editId > 0) {
    $row = db_one('SELECT * FROM coupons WHERE id = ?', [$editId]);
    if (!$row) admin_done('error', 'Cupom não encontrado.', $self);
    $form = $row;
    $form['valid_until'] = (string)($row['valid_until'] ?? '');
}

if (is_post()) {
    csrf_check();
    $action = post_str('action', 10);
    $cid = (int)($_POST['id'] ?? 0);

    if ($action === 'delete' || $action === 'toggle') {
        $c = db_one('SELECT * FROM coupons WHERE id = ?', [$cid]);
        if (!$c) admin_done('error', 'Cupom não encontrado.', $self);
        if ($action === 'toggle') {
            db_exec('UPDATE coupons SET active = 1 - active WHERE id = ?', [$cid]);
            activity_log('coupon.toggle', 'coupon', $cid, $c['active'] ? 'Desativado' : 'Ativado');
            admin_done('success', $c['active'] ? 'Cupom desativado.' : 'Cupom ativado.', $self);
        }
        db_exec('DELETE FROM coupons WHERE id = ?', [$cid]);
        activity_log('coupon.delete', 'coupon', $cid, 'Cupom: ' . $c['code']);
        admin_done('success', 'Cupom excluído.', $self);
    }

    if ($action === 'save') {
        $existing = $cid > 0 ? db_one('SELECT * FROM coupons WHERE id = ?', [$cid]) : null;
        if ($cid > 0 && !$existing) admin_done('error', 'Cupom não encontrado.', $self);
        $showForm = true;
        $form = [
            'id' => $cid, 'code' => strtoupper(post_str('code', 40)), 'percent' => (int)($_POST['percent'] ?? 0),
            'valid_until' => post_str('valid_until', 10), 'max_uses' => (int)($_POST['max_uses'] ?? 0),
            'used' => (int)($_POST['used'] ?? 0), 'active' => !empty($_POST['active']) ? 1 : 0,
        ];
        if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $form['code'])) $errors[] = 'O código deve ter de 3 a 40 caracteres: letras, números, "-" ou "_".';
        elseif (db_val('SELECT COUNT(*) FROM coupons WHERE code = ? AND id <> ?', [$form['code'], $cid]) > 0) $errors[] = 'Já existe um cupom com este código.';
        if ($form['percent'] < 1 || $form['percent'] > 100) $errors[] = 'O desconto deve ser de 1% a 100%.';
        if ($form['valid_until'] !== '' && !sys_valid_date($form['valid_until'])) $errors[] = 'Data de validade inválida.';
        if ($form['max_uses'] < 0 || $form['max_uses'] > 10000000) $errors[] = 'Máximo de usos inválido (0 = ilimitado).';
        if ($form['used'] < 0 || $form['used'] > 10000000) $errors[] = 'Quantidade de usos inválida.';
        if (!$errors) {
            $until = $form['valid_until'] !== '' ? $form['valid_until'] : null;
            if ($existing) {
                db_exec('UPDATE coupons SET code=?, percent=?, valid_until=?, max_uses=?, used=?, active=? WHERE id=?',
                    [$form['code'], $form['percent'], $until, $form['max_uses'], $form['used'], $form['active'], $cid]);
                activity_log('coupon.update', 'coupon', $cid, 'Cupom: ' . $form['code']);
                admin_done('success', 'Cupom atualizado.', $self);
            }
            $newId = db_insert('INSERT INTO coupons (code, percent, valid_until, max_uses, used, active) VALUES (?,?,?,?,?,?)',
                [$form['code'], $form['percent'], $until, $form['max_uses'], $form['used'], $form['active']]);
            activity_log('coupon.create', 'coupon', $newId, 'Cupom: ' . $form['code']);
            admin_done('success', 'Cupom criado.', $self);
        }
    }
}

$lp = list_params(['code', 'percent', 'valid_until', 'used', 'active'], 'id', 'DESC');
$sortCols = ['code' => 'code', 'percent' => 'percent', 'valid_until' => 'valid_until', 'used' => 'used', 'active' => 'active', 'id' => 'id'];
$where = '1=1';
$params = [];
if ($lp['q'] !== '') {
    $where = 'code LIKE ?';
    $params[] = '%' . like_escape(strtoupper($lp['q'])) . '%';
}
$total = (int)db_val("SELECT COUNT(*) FROM coupons WHERE $where", $params);
$pg = paginate($total, SYS_PER_PAGE, $lp['p']);
$coupons = db_all("SELECT * FROM coupons WHERE $where ORDER BY {$sortCols[$lp['sort']]} {$lp['dir']}, id DESC LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $params);

admin_header('Cupons', 'coupons', [
    'css' => ['admin-system.css'],
    'subtitle' => 'Cupons de desconto percentual aplicados no checkout dos planos.',
    'actions' => $showForm ? '' : '<a class="btn btn-primary btn-sm" href="' . e(url('admin/coupons', ['new' => 1])) . '">' . icon('plus') . ' Novo cupom</a>',
]);
?>
<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><ul class="plain-list"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if ($showForm): ?>
<form class="form-card" method="post" novalidate>
  <h3><?= icon('ticket') ?> <?= $form['id'] ? 'Editar cupom' : 'Novo cupom' ?></h3>
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
  <div class="form-row">
    <div class="field"><label for="code">Código</label><input class="input mono upper" id="code" name="code" maxlength="40" required value="<?= e($form['code']) ?>" autocomplete="off"><div class="field-hint">Salvo em maiúsculas.</div></div>
    <div class="field"><label for="percent">Desconto (%)</label><input class="input" type="number" id="percent" name="percent" min="1" max="100" required value="<?= (int)$form['percent'] ?>"></div>
    <div class="field"><label for="valid_until">Válido até</label><input class="input" type="date" id="valid_until" name="valid_until" value="<?= e($form['valid_until']) ?>"><div class="field-hint">Vazio = sem validade.</div></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="max_uses">Máximo de usos</label><input class="input" type="number" id="max_uses" name="max_uses" min="0" value="<?= (int)$form['max_uses'] ?>"><div class="field-hint">0 = ilimitado.</div></div>
    <div class="field"><label for="used">Já usado</label><input class="input" type="number" id="used" name="used" min="0" value="<?= (int)$form['used'] ?>"></div>
    <div class="field"><span class="label">Status</span><label class="check"><input type="checkbox" name="active" value="1"<?= $form['active'] ? ' checked' : '' ?>> Cupom ativo</label></div>
  </div>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar cupom</button>
    <a class="btn btn-ghost" href="<?= e($self) ?>">Cancelar</a>
  </div>
</form>
<?php endif; ?>

<form class="toolbar" method="get" role="search">
  <div class="search-input"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($lp['q']) ?>" placeholder="Buscar código" aria-label="Buscar cupom"></div>
  <button class="btn btn-primary btn-sm" type="submit">Buscar</button>
</form>

<?php if (!$coupons): ?>
  <div class="panel empty-state"><?= icon('ticket') ?><p>Nenhum cupom cadastrado.</p></div>
<?php else: ?>
<div class="table-wrap">
  <table class="table">
    <thead><tr>
      <?= sort_th('Código', 'code', $lp) ?><?= sort_th('Desconto', 'percent', $lp) ?><?= sort_th('Validade', 'valid_until', $lp) ?><?= sort_th('Usos', 'used', $lp) ?><?= sort_th('Status', 'active', $lp) ?><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($coupons as $c):
        $expired = $c['valid_until'] && strtotime($c['valid_until'] . ' 23:59:59') < time();
        $esgotado = $c['max_uses'] > 0 && $c['used'] >= $c['max_uses']; ?>
      <tr>
        <td><code><?= e($c['code']) ?></code></td>
        <td><?= (int)$c['percent'] ?>%</td>
        <td><?= $c['valid_until'] ? e(fmt_date($c['valid_until'])) . ($expired ? ' <span class="badge badge-danger">Expirado</span>' : '') : 'Sem validade' ?></td>
        <td><?= (int)$c['used'] ?> / <?= $c['max_uses'] > 0 ? (int)$c['max_uses'] : '∞' ?><?= $esgotado ? ' <span class="badge badge-warning">Esgotado</span>' : '' ?></td>
        <td><?= $c['active'] ? '<span class="badge badge-success">Ativo</span>' : '<span class="badge">Inativo</span>' ?></td>
        <td><div class="actions">
          <a class="btn btn-soft btn-sm" href="<?= e(url('admin/coupons', ['edit' => $c['id']])) ?>"><?= icon('pencil') ?> Editar</a>
          <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="toggle">
            <button class="btn btn-ghost btn-sm" type="submit"><?= $c['active'] ? 'Desativar' : 'Ativar' ?></button></form>
          <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="delete">
            <button class="btn btn-ghost btn-sm" type="submit" aria-label="Excluir cupom <?= e($c['code']) ?>" data-confirm="Excluir o cupom <?= e($c['code']) ?>? O histórico de pagamentos é mantido." data-confirm-ok="Excluir"><?= icon('trash') ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= pagination_html($pg, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir']]) ?>
<?php endif; ?>
<?php admin_footer(); ?>
