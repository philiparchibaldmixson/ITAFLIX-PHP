<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('users');

$id = ctype_digit(get_str('id', 10)) ? (int)get_str('id', 10) : (int)($_POST['id'] ?? 0);
$target = $id > 0 ? db_one('SELECT * FROM users WHERE id = ?', [$id]) : null;
if (!$target) abort(404, 'Usuário não encontrado.');

$isSelf = (int)$target['id'] === (int)$user['id'];
$canManage = !$isSelf && sys_can_manage_user($user, $target);   // papel/status/senha/banir/excluir
$canEdit = $isSelf || $canManage;                                // dados básicos e plano
$self = url('admin/user-edit', ['id' => $id]);

$form = [
    'name' => $target['name'], 'email' => $target['email'], 'role' => $target['role'], 'status' => $target['status'],
    'plan_id' => (string)($target['plan_id'] ?? ''), 'plan_expires' => $target['plan_expires_at'] ? substr($target['plan_expires_at'], 0, 10) : '',
];
$errors = [];
$plans = db_all('SELECT id, name, level FROM plans ORDER BY sort_order, id');

if (is_post()) {
    csrf_check();
    $action = post_str('action', 20);

    if (in_array($action, ['ban', 'unban', 'delete'], true)) {
        [$ok, $msg] = sys_user_action($action, $user, $id);
        admin_done($ok ? 'success' : 'error', $msg, $action === 'delete' && $ok ? url('admin/users') : $self);
    }

    if ($action === 'temp_password') {
        if (!$canManage) admin_done('error', 'Você não pode redefinir a senha desta conta.', $self);
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $pw = '';
            for ($i = 0; $i < 12; $i++) $pw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        } while (password_error($pw) !== null);
        db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [hash_password($pw), $id]);
        db_exec('DELETE FROM remember_tokens WHERE user_id = ?', [$id]);
        db_exec('DELETE FROM password_resets WHERE user_id = ?', [$id]);
        activity_log('user.password_reset', 'user', $id, 'Senha temporária gerada');
        $_SESSION['_temp_pw'] = ['id' => $id, 'pw' => $pw];
        redirect($self);
    }

    if ($action === 'reset_link') {
        if (!$canManage) admin_done('error', 'Você não pode redefinir a senha desta conta.', $self);
        if ($target['status'] === 'banned') admin_done('error', 'Conta banida: reative-a antes de enviar o link.', $self);
        start_password_reset($target['email']);
        activity_log('user.password_link', 'user', $id, 'Link de redefinição enviado');
        admin_done('success', 'Link de redefinição solicitado para ' . $target['email'] . '. O envio depende da configuração de e-mail (veja Configurações › E-mail).', $self);
    }

    if ($action === 'save') {
        if (!$canEdit) admin_done('error', 'Você não tem permissão para editar esta conta.', $self);
        $form['name'] = trim(preg_replace('/\s+/', ' ', post_str('name', 100)));
        $form['email'] = mb_strtolower(post_str('email', 190));
        if (mb_strlen($form['name']) < 2) $errors[] = 'Informe o nome (2 a 100 caracteres).';
        if (!valid_email($form['email'])) $errors[] = 'Informe um e-mail válido.';
        elseif (db_val('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$form['email'], $id]) > 0) $errors[] = 'Este e-mail já pertence a outra conta.';

        if ($canManage) {
            $form['role'] = post_str('role', 20);
            $form['status'] = post_str('status', 20);
            if (!isset(ROLE_LEVELS[$form['role']])) {
                $errors[] = 'Papel inválido.';
            } elseif ($form['role'] !== $target['role'] && !in_array($form['role'], sys_assignable_roles($user), true)) {
                $errors[] = 'Você não tem permissão para atribuir o papel selecionado.';
            }
            if (!in_array($form['status'], ['active', 'banned', 'pending'], true)) $errors[] = 'Status inválido.';
            if (!$errors && $target['role'] === 'superadmin' && ($form['role'] !== 'superadmin' || $form['status'] !== 'active') && !sys_other_active_superadmin($id)) {
                $errors[] = 'Não é possível rebaixar ou desativar o último Super Admin.';
            }
        }

        $form['plan_id'] = post_str('plan_id', 10);
        $form['plan_expires'] = post_str('plan_expires', 10);
        $planRow = null;
        foreach ($plans as $pl) if ((string)$pl['id'] === $form['plan_id']) $planRow = $pl;
        if (!$planRow) $errors[] = 'Selecione um plano válido.';
        $expires = null;
        if ($planRow && (int)$planRow['level'] > 0 && $form['plan_expires'] !== '') {
            if (!sys_valid_date($form['plan_expires'])) $errors[] = 'Data de validade inválida.';
            else $expires = $form['plan_expires'] . ' 23:59:59';
        }

        if (!$errors) {
            $changes = [];
            if ($form['name'] !== $target['name']) $changes[] = 'nome';
            if ($form['email'] !== $target['email']) $changes[] = 'e-mail';
            if ($canManage && $form['role'] !== $target['role']) $changes[] = 'papel ' . $target['role'] . '→' . $form['role'];
            if ($canManage && $form['status'] !== $target['status']) $changes[] = 'status ' . $target['status'] . '→' . $form['status'];
            if ((int)$form['plan_id'] !== (int)$target['plan_id'] || $expires !== $target['plan_expires_at']) $changes[] = 'plano';
            db_exec('UPDATE users SET name = ?, email = ?, plan_id = ?, plan_expires_at = ? WHERE id = ?', [$form['name'], $form['email'], (int)$form['plan_id'], $expires, $id]);
            if ($canManage) {
                db_exec('UPDATE users SET role = ?, status = ? WHERE id = ?', [$form['role'], $form['status'], $id]);
                if ($form['status'] === 'banned') db_exec('DELETE FROM remember_tokens WHERE user_id = ?', [$id]);
            }
            activity_log('user.update', 'user', $id, $changes ? 'Alterado: ' . implode(', ', $changes) : 'Sem alterações');
            admin_done('success', 'Usuário atualizado.', $self);
        }
    }
}

$tempPw = null;
if (!empty($_SESSION['_temp_pw']) && (int)$_SESSION['_temp_pw']['id'] === $id) {
    $tempPw = $_SESSION['_temp_pw']['pw'];
    unset($_SESSION['_temp_pw']);
}

// ---------- Histórico ----------
$tabs = ['perfis' => 'Perfis', 'assistidos' => 'Assistidos', 'pagamentos' => 'Pagamentos', 'assinaturas' => 'Assinaturas', 'atividade' => 'Atividade', 'comentarios' => 'Comentários'];
$tab = get_str('tab', 20);
if (!isset($tabs[$tab])) $tab = 'perfis';
$data = [];
switch ($tab) {
    case 'perfis':
        $data = db_all('SELECT p.*, (SELECT COUNT(*) FROM watch_history h WHERE h.profile_id = p.id) AS watched, (SELECT COUNT(*) FROM favorites f WHERE f.profile_id = p.id) AS favs FROM profiles p WHERE p.user_id = ? ORDER BY p.id', [$id]);
        break;
    case 'assistidos':
        $data = db_all('SELECT h.position_sec, h.duration_sec, h.completed, h.updated_at, v.title, v.slug, v.kind, p.name AS profile_name, e.title AS ep_title, e.number AS ep_number, s.number AS season_number
            FROM watch_history h JOIN profiles p ON p.id = h.profile_id JOIN videos v ON v.id = h.video_id
            LEFT JOIN episodes e ON e.id = h.episode_id AND h.episode_id > 0 LEFT JOIN seasons s ON s.id = e.season_id
            WHERE p.user_id = ? ORDER BY h.updated_at DESC LIMIT 30', [$id]);
        break;
    case 'pagamentos':
        $data = db_all('SELECT pl.id, pl.amount, pl.discount, pl.method, pl.status, pl.gateway_id, pl.created_at, pn.name AS plan_name, c.code AS coupon
            FROM payments_log pl JOIN plans pn ON pn.id = pl.plan_id LEFT JOIN coupons c ON c.id = pl.coupon_id WHERE pl.user_id = ? ORDER BY pl.id DESC LIMIT 50', [$id]);
        break;
    case 'assinaturas':
        $data = db_all('SELECT s.id, s.status, s.starts_at, s.ends_at, s.created_at, pn.name AS plan_name FROM subscriptions s JOIN plans pn ON pn.id = s.plan_id WHERE s.user_id = ? ORDER BY s.id DESC LIMIT 50', [$id]);
        break;
    case 'atividade':
        $data = db_all("SELECT l.action, l.entity, l.entity_id, l.details, l.ip, l.created_at, l.user_id, a.name AS actor_name
            FROM activity_logs l LEFT JOIN users a ON a.id = l.user_id WHERE l.user_id = ? OR (l.entity = 'user' AND l.entity_id = ?) ORDER BY l.id DESC LIMIT 50", [$id, $id]);
        break;
    case 'comentarios':
        $data = db_all('SELECT c.id, c.body, c.status, c.created_at, v.title, v.slug, v.kind FROM comments c JOIN videos v ON v.id = c.video_id WHERE c.user_id = ? ORDER BY c.id DESC LIMIT 30', [$id]);
        break;
}
$planName = $target['plan_id'] ? (db_val('SELECT name FROM plans WHERE id = ?', [$target['plan_id']]) ?: '—') : '—';

admin_header('Usuário: ' . $target['name'], 'users', [
    'css' => ['admin-system.css'],
    'actions' => '<a class="btn btn-ghost btn-sm" href="' . e(url('admin/users')) . '">' . icon('arrow-left') . ' Voltar à lista</a>',
]);
?>
<?php if ($tempPw !== null): ?>
  <div class="alert alert-warning temp-pw" role="alert">
    <strong>Senha temporária gerada — será exibida somente agora:</strong>
    <code class="temp-pw-code"><?= e($tempPw) ?></code>
    <small>Repasse ao usuário por um canal seguro e peça para alterá-la no primeiro acesso.</small>
  </div>
<?php endif; ?>
<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><ul class="plain-list"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if (!$canEdit): ?>
  <div class="alert alert-info"><?= icon('lock') ?> Você é Administrador e esta conta é de <strong><?= e(ROLE_LABELS[$target['role']] ?? $target['role']) ?></strong>: só um Super Admin pode editá-la. Os dados abaixo estão em modo leitura.</div>
<?php endif; ?>

<div class="form-grid">
  <div>
    <form class="form-card" method="post" novalidate>
      <h3><?= icon('user') ?> Dados da conta</h3>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="save">
      <?php $ro = $canEdit ? '' : ' disabled'; ?>
      <div class="form-row">
        <div class="field"><label for="name">Nome</label><input class="input" id="name" name="name" maxlength="100" required value="<?= e($form['name']) ?>"<?= $ro ?>></div>
        <div class="field"><label for="email">E-mail</label><input class="input" type="email" id="email" name="email" maxlength="190" required value="<?= e($form['email']) ?>"<?= $ro ?>></div>
      </div>
      <div class="form-row">
        <div class="field"><label for="role">Papel</label>
          <select class="select" id="role" name="role"<?= $canManage ? '' : ' disabled' ?>>
            <?php foreach (ROLE_LABELS as $k => $l):
                $allowed = in_array($k, sys_assignable_roles($user), true) || $k === $target['role']; ?>
              <option value="<?= e($k) ?>"<?= $form['role'] === $k ? ' selected' : '' ?><?= $allowed ? '' : ' disabled' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($isSelf): ?><div class="field-hint">Você não pode alterar o próprio papel ou status.</div>
          <?php elseif ($user['role'] !== 'superadmin'): ?><div class="field-hint">Somente Super Admin atribui Administrador e Super Admin.</div><?php endif; ?>
        </div>
        <div class="field"><label for="status">Status</label>
          <select class="select" id="status" name="status"<?= $canManage ? '' : ' disabled' ?>>
            <?php foreach (['active' => 'Ativo', 'pending' => 'Pendente (e-mail não confirmado)', 'banned' => 'Banido'] as $k => $l): ?>
              <option value="<?= e($k) ?>"<?= $form['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-row">
        <div class="field"><label for="plan_id">Plano</label>
          <select class="select" id="plan_id" name="plan_id"<?= $ro ?>>
            <?php foreach ($plans as $pl): ?><option value="<?= (int)$pl['id'] ?>"<?= (string)$pl['id'] === (string)$form['plan_id'] ? ' selected' : '' ?>><?= e($pl['name']) ?> (nível <?= (int)$pl['level'] ?>)</option><?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label for="plan_expires">Plano válido até</label>
          <input class="input" type="date" id="plan_expires" name="plan_expires" value="<?= e($form['plan_expires']) ?>"<?= $ro ?>>
          <div class="field-hint">Vazio = sem vencimento. Ignorado no plano gratuito.</div>
        </div>
      </div>
      <?php if ($canEdit): ?><button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar alterações</button><?php endif; ?>
    </form>
  </div>

  <aside>
    <div class="form-card">
      <h3><?= icon('info') ?> Resumo</h3>
      <dl class="kv kv-narrow">
        <dt>ID</dt><dd>#<?= $id ?></dd>
        <dt>Conta</dt><dd><?= status_badge($target['status']) ?> <?= sys_role_badge($target['role']) ?></dd>
        <dt>Cadastro</dt><dd><?= e(fmt_date($target['created_at'], true)) ?></dd>
        <dt>Último login</dt><dd><?= e(fmt_date($target['last_login_at'], true)) ?><?= $target['last_ip'] ? ' · ' . e($target['last_ip']) : '' ?></dd>
        <dt>E-mail verificado</dt><dd><?= $target['email_verified_at'] ? e(fmt_date($target['email_verified_at'], true)) : 'Não' ?></dd>
        <dt>Plano atual</dt><dd><?= e($planName) ?></dd>
      </dl>
    </div>

    <?php if ($canManage): ?>
    <div class="form-card">
      <h3><?= icon('key') ?> Senha</h3>
      <div class="stack">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="reset_link">
          <button class="btn btn-soft btn-block" type="submit" data-confirm="Enviar um link de redefinição de senha para <?= e($target['email']) ?>?" data-confirm-ok="Enviar"><?= icon('mail') ?> Enviar link de redefinição</button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="temp_password">
          <button class="btn btn-soft btn-block" type="submit" data-confirm="Gerar uma senha temporária? A senha atual deixará de funcionar e as sessões 'lembrar-me' serão encerradas." data-confirm-ok="Gerar senha"><?= icon('lock') ?> Gerar senha temporária</button></form>
      </div>
    </div>
    <div class="form-card">
      <h3><?= icon('shield') ?> Zona de risco</h3>
      <div class="stack">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
          <?php if ($target['status'] === 'banned'): ?>
            <input type="hidden" name="action" value="unban"><button class="btn btn-soft btn-block" type="submit"><?= icon('check-circle') ?> Desbanir usuário</button>
          <?php else: ?>
            <input type="hidden" name="action" value="ban"><button class="btn btn-soft btn-block" type="submit" data-confirm="Banir <?= e($target['name']) ?>? O acesso será bloqueado imediatamente."><?= icon('ban') ?> Banir usuário</button>
          <?php endif; ?>
        </form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="delete">
          <button class="btn btn-danger btn-block" type="submit" data-confirm="Excluir DEFINITIVAMENTE a conta de <?= e($target['name']) ?>? Perfis, histórico, comentários, assinaturas e pagamentos serão apagados (LGPD). Esta ação não pode ser desfeita." data-confirm-ok="Excluir conta"><?= icon('trash') ?> Excluir conta (LGPD)</button></form>
      </div>
    </div>
    <?php endif; ?>
  </aside>
</div>

<section class="panel" id="historico" aria-label="Histórico do usuário">
  <nav class="tabs" aria-label="Seções do histórico">
    <?php foreach ($tabs as $k => $l): ?>
      <a class="tab<?= $tab === $k ? ' active' : '' ?>" href="<?= e(url('admin/user-edit', ['id' => $id, 'tab' => $k])) ?>#historico"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if (!$data): ?>
    <div class="empty-state"><?= icon('folder') ?><p>Nada por aqui ainda.</p></div>
  <?php elseif ($tab === 'perfis'): ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Perfil</th><th>Infantil</th><th>Assistidos</th><th>Favoritos</th><th>Criado em</th></tr></thead><tbody>
      <?php foreach ($data as $r): ?><tr>
        <td><div class="cell-title"><?= avatar_html($r['avatar'], $r['name'], 'avatar-sm') ?><strong><?= e($r['name']) ?></strong></div></td>
        <td><?= $r['is_kids'] ? 'Sim' : 'Não' ?></td><td><?= (int)$r['watched'] ?></td><td><?= (int)$r['favs'] ?></td><td><?= e(fmt_date($r['created_at'])) ?></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
  <?php elseif ($tab === 'assistidos'): ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Título</th><th>Perfil</th><th>Progresso</th><th>Quando</th></tr></thead><tbody>
      <?php foreach ($data as $r):
          $pct = $r['completed'] ? 100 : ($r['duration_sec'] > 0 ? min(100, (int)round($r['position_sec'] * 100 / $r['duration_sec'])) : 0); ?><tr>
        <td><strong><?= e($r['title']) ?></strong>
          <?php if ($r['ep_title']): ?><small class="muted" style="display:block">T<?= (int)$r['season_number'] ?> E<?= (int)$r['ep_number'] ?> · <?= e($r['ep_title']) ?></small><?php endif; ?></td>
        <td><?= e($r['profile_name']) ?></td>
        <td><div class="bar" title="<?= $pct ?>%"><span style="width:<?= $pct ?>%"></span></div><small class="muted"><?= $r['completed'] ? 'Concluído' : $pct . '%' ?></small></td>
        <td><?= e(time_ago($r['updated_at'])) ?></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
  <?php elseif ($tab === 'pagamentos'): ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>#</th><th>Plano</th><th class="num">Valor</th><th>Método</th><th>Cupom</th><th>Status</th><th>Data</th></tr></thead><tbody>
      <?php foreach ($data as $r): ?><tr>
        <td><a href="<?= e(url('admin/payments', ['view' => $r['id']])) ?>">#<?= (int)$r['id'] ?></a></td><td><?= e($r['plan_name']) ?></td>
        <td class="num"><?= e(fmt_money($r['amount'])) ?></td><td><?= e(sys_method_label($r['method'])) ?></td><td><?= e($r['coupon'] ?? '—') ?></td>
        <td><?= status_badge($r['status']) ?></td><td><?= e(fmt_date($r['created_at'], true)) ?></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
  <?php elseif ($tab === 'assinaturas'): ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>#</th><th>Plano</th><th>Status</th><th>Início</th><th>Fim</th><th>Criada em</th></tr></thead><tbody>
      <?php foreach ($data as $r): ?><tr>
        <td>#<?= (int)$r['id'] ?></td><td><?= e($r['plan_name']) ?></td><td><?= status_badge($r['status']) ?></td>
        <td><?= e(fmt_date($r['starts_at'])) ?></td><td><?= e(fmt_date($r['ends_at'])) ?></td><td><?= e(fmt_date($r['created_at'])) ?></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
  <?php elseif ($tab === 'atividade'): ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Quando</th><th>Ação</th><th>Detalhes</th><th>Autor</th><th>IP</th></tr></thead><tbody>
      <?php foreach ($data as $r): ?><tr>
        <td><?= e(fmt_date($r['created_at'], true)) ?></td><td><code><?= e($r['action']) ?></code></td><td><?= e($r['details']) ?></td>
        <td><?= (int)$r['user_id'] === $id ? 'O próprio usuário' : e($r['actor_name'] ?? 'Sistema') ?></td><td><?= e($r['ip']) ?></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
  <?php elseif ($tab === 'comentarios'): ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Comentário</th><th>Título</th><th>Status</th><th>Data</th></tr></thead><tbody>
      <?php foreach ($data as $r): ?><tr>
        <td class="wrap-cell"><?= e(mb_strimwidth($r['body'], 0, 160, '…')) ?></td>
        <td><a href="<?= e(video_link($r)) ?>" target="_blank" rel="noopener"><?= e($r['title']) ?></a></td>
        <td><?= status_badge($r['status']) ?></td><td><?= e(fmt_date($r['created_at'], true)) ?></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
