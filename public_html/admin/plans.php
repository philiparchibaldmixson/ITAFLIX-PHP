<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('plans');

$self = url('admin/plans');
$errors = [];
$editId = ctype_digit(get_str('edit', 10)) ? (int)get_str('edit', 10) : 0;
$showForm = $editId > 0 || get_str('new', 1) === '1';
$blank = ['id' => 0, 'name' => '', 'slug' => '', 'level' => 1, 'price' => '0,00', 'period_days' => 30, 'description' => '', 'features' => '', 'highlight' => 0, 'active' => 1, 'sort_order' => 0];
$form = $blank;
if ($editId > 0) {
    $row = db_one('SELECT * FROM plans WHERE id = ?', [$editId]);
    if (!$row) admin_done('error', 'Plano não encontrado.', $self);
    $form = $row;
    $form['price'] = number_format((float)$row['price'], 2, ',', '');
}

if (is_post()) {
    csrf_check();
    $action = post_str('action', 10);
    $pid = (int)($_POST['id'] ?? 0);

    if ($action === 'delete' || $action === 'toggle') {
        $p = db_one('SELECT * FROM plans WHERE id = ?', [$pid]);
        if (!$p) admin_done('error', 'Plano não encontrado.', $self);
        if ($action === 'toggle') {
            db_exec('UPDATE plans SET active = 1 - active WHERE id = ?', [$pid]);
            activity_log('plan.toggle', 'plan', $pid, $p['active'] ? 'Desativado' : 'Ativado');
            admin_done('success', $p['active'] ? 'Plano desativado: não aparece mais para novas assinaturas.' : 'Plano ativado.', $self);
        }
        if ((int)$p['level'] === 0) admin_done('error', 'O plano gratuito (nível 0) é necessário ao sistema e não pode ser excluído.', $self);
        $inUse = (int)db_val('SELECT (SELECT COUNT(*) FROM users WHERE plan_id = ?) + (SELECT COUNT(*) FROM payments_log WHERE plan_id = ?) + (SELECT COUNT(*) FROM subscriptions WHERE plan_id = ?)', [$pid, $pid, $pid]);
        if ($inUse > 0) admin_done('error', 'Este plano possui usuários, assinaturas ou pagamentos vinculados. Desative-o em vez de excluir.', $self);
        db_exec('DELETE FROM plans WHERE id = ?', [$pid]);
        activity_log('plan.delete', 'plan', $pid, 'Plano: ' . $p['name']);
        admin_done('success', 'Plano excluído.', $self);
    }

    if ($action === 'save') {
        $existing = $pid > 0 ? db_one('SELECT * FROM plans WHERE id = ?', [$pid]) : null;
        if ($pid > 0 && !$existing) admin_done('error', 'Plano não encontrado.', $self);
        $showForm = true;
        $form = [
            'id' => $pid, 'name' => post_str('name', 60), 'slug' => post_str('slug', 60), 'level' => (int)($_POST['level'] ?? -1),
            'price' => post_str('price', 14), 'period_days' => (int)($_POST['period_days'] ?? 0), 'description' => post_str('description', 255),
            'features' => '', 'highlight' => !empty($_POST['highlight']) ? 1 : 0, 'active' => !empty($_POST['active']) ? 1 : 0,
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
        ];
        $lines = [];
        foreach (preg_split('/\R/', (string)($_POST['features'] ?? '')) as $ln) {
            $ln = mb_substr(trim($ln), 0, 100);
            if ($ln !== '') $lines[] = $ln;
        }
        $form['features'] = implode("\n", array_slice($lines, 0, 20));

        if (mb_strlen($form['name']) < 2) $errors[] = 'Informe o nome do plano.';
        if (!in_array($form['level'], [0, 1, 2], true)) $errors[] = 'O nível deve ser 0 (grátis), 1 (básico) ou 2 (premium).';
        $price = sys_parse_money($form['price']);
        if ($price === null) $errors[] = 'Preço inválido. Use o formato 19,90.';
        if ($form['period_days'] < 1 || $form['period_days'] > 36500) $errors[] = 'O período deve estar entre 1 e 36500 dias.';
        if ($form['sort_order'] < -9999 || $form['sort_order'] > 9999) $errors[] = 'Ordem inválida.';
        if ($existing && (int)$existing['level'] === 0 && $form['level'] !== 0
            && (int)db_val('SELECT COUNT(*) FROM plans WHERE level = 0 AND id <> ?', [$pid]) === 0) {
            $errors[] = 'Deve existir ao menos um plano de nível 0 (gratuito).';
        }
        if (!$errors) {
            $slug = unique_slug('plans', $form['slug'] !== '' ? $form['slug'] : $form['name'], $pid);
            $vals = [$form['name'], $slug, $form['level'], $price, $form['period_days'], $form['description'], $form['features'], $form['highlight'], $form['active'], $form['sort_order']];
            if ($existing) {
                db_exec('UPDATE plans SET name=?, slug=?, level=?, price=?, period_days=?, description=?, features=?, highlight=?, active=?, sort_order=? WHERE id=?', array_merge($vals, [$pid]));
                activity_log('plan.update', 'plan', $pid, 'Plano: ' . $form['name']);
                admin_done('success', 'Plano atualizado.', $self);
            }
            $newId = db_insert('INSERT INTO plans (name, slug, level, price, period_days, description, features, highlight, active, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?)', $vals);
            activity_log('plan.create', 'plan', $newId, 'Plano: ' . $form['name']);
            admin_done('success', 'Plano criado.', $self);
        }
    }
}

$plans = db_all('SELECT p.*, (SELECT COUNT(*) FROM users u WHERE u.plan_id = p.id) AS users_count, (SELECT COUNT(*) FROM payments_log l WHERE l.plan_id = p.id) AS pay_count FROM plans p ORDER BY p.sort_order, p.id');
$levelNames = [0 => 'Nível 0 · Grátis', 1 => 'Nível 1 · Básico', 2 => 'Nível 2 · Premium'];

admin_header('Planos', 'plans', [
    'css' => ['admin-system.css'],
    'subtitle' => 'Defina o que cada plano oferece. O nível controla o acesso ao catálogo (min_plan dos títulos).',
    'actions' => $showForm ? '' : '<a class="btn btn-primary btn-sm" href="' . e(url('admin/plans', ['new' => 1])) . '">' . icon('plus') . ' Novo plano</a>',
]);
?>
<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><ul class="plain-list"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if ($showForm): ?>
<form class="form-card" method="post" novalidate>
  <h3><?= icon('crown') ?> <?= $form['id'] ? 'Editar plano' : 'Novo plano' ?></h3>
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
  <div class="form-row">
    <div class="field"><label for="name">Nome</label><input class="input" id="name" name="name" maxlength="60" required value="<?= e($form['name']) ?>"></div>
    <div class="field"><label for="slug">Slug (opcional)</label><input class="input" id="slug" name="slug" maxlength="60" value="<?= e($form['slug']) ?>" placeholder="gerado a partir do nome"><div class="field-hint">Único; é ajustado automaticamente se já existir.</div></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="level">Nível de acesso</label>
      <select class="select" id="level" name="level"><?php foreach ($levelNames as $k => $l): ?><option value="<?= $k ?>"<?= (int)$form['level'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="price">Preço (R$)</label><input class="input" id="price" name="price" inputmode="decimal" required value="<?= e($form['price']) ?>"></div>
    <div class="field"><label for="period_days">Período (dias)</label><input class="input" type="number" id="period_days" name="period_days" min="1" max="36500" required value="<?= (int)$form['period_days'] ?>"></div>
    <div class="field"><label for="sort_order">Ordem</label><input class="input" type="number" id="sort_order" name="sort_order" value="<?= (int)$form['sort_order'] ?>"></div>
  </div>
  <div class="field"><label for="description">Descrição curta</label><input class="input" id="description" name="description" maxlength="255" value="<?= e($form['description']) ?>"></div>
  <div class="field"><label for="features">Recursos (um por linha)</label><textarea class="textarea" id="features" name="features" rows="6"><?= e($form['features']) ?></textarea></div>
  <div class="form-row">
    <label class="check"><input type="checkbox" name="highlight" value="1"<?= $form['highlight'] ? ' checked' : '' ?>> Destacar como "mais popular"</label>
    <label class="check"><input type="checkbox" name="active" value="1"<?= $form['active'] ? ' checked' : '' ?>> Plano ativo (disponível para assinatura)</label>
  </div>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar plano</button>
    <a class="btn btn-ghost" href="<?= e($self) ?>">Cancelar</a>
  </div>
</form>
<?php endif; ?>

<div class="table-wrap">
  <table class="table">
    <thead><tr><th>Ordem</th><th>Plano</th><th>Nível</th><th class="num">Preço</th><th>Período</th><th class="num">Usuários</th><th class="num">Pagamentos</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($plans as $p): ?>
      <tr>
        <td><?= (int)$p['sort_order'] ?></td>
        <td><strong><?= e($p['name']) ?></strong><?= $p['highlight'] ? ' <span class="badge badge-accent">Destaque</span>' : '' ?><small class="muted" style="display:block"><?= e($p['slug']) ?></small></td>
        <td><?= (int)$p['level'] ?></td>
        <td class="num"><?= e(fmt_money($p['price'])) ?></td>
        <td><?= (int)$p['period_days'] >= 36500 ? 'Sem vencimento' : (int)$p['period_days'] . ' dias' ?></td>
        <td class="num"><a href="<?= e(url('admin/users', ['plan' => $p['id']])) ?>"><?= (int)$p['users_count'] ?></a></td>
        <td class="num"><?= (int)$p['pay_count'] ?></td>
        <td><?= $p['active'] ? '<span class="badge badge-success">Ativo</span>' : '<span class="badge">Inativo</span>' ?></td>
        <td><div class="actions">
          <a class="btn btn-soft btn-sm" href="<?= e(url('admin/plans', ['edit' => $p['id']])) ?>"><?= icon('pencil') ?> Editar</a>
          <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="action" value="toggle">
            <button class="btn btn-ghost btn-sm" type="submit"<?= $p['active'] ? ' data-confirm="Desativar este plano? Ele deixará de aparecer para novas assinaturas." data-confirm-ok="Desativar"' : '' ?>><?= $p['active'] ? 'Desativar' : 'Ativar' ?></button></form>
          <?php if ((int)$p['level'] > 0): ?>
          <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="action" value="delete">
            <button class="btn btn-ghost btn-sm" type="submit" aria-label="Excluir plano <?= e($p['name']) ?>" data-confirm="Excluir o plano '<?= e($p['name']) ?>'? Só é possível se não houver usuários ou pagamentos vinculados." data-confirm-ok="Excluir"><?= icon('trash') ?></button></form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php admin_footer(); ?>
