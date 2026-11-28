<?php
require __DIR__ . '/boot.php';
$user = require_login();
$self = url('perfil');
$tab = in_array($_GET['aba'] ?? '', ['dados', 'seguranca', 'assinatura', 'privacidade'], true) ? $_GET['aba'] : 'dados';

if (is_post()) {
    csrf_check();
    rate_limit_or_abort('account', 30, 600);
    $action = post_str('action', 20);
    $pw = $_POST['current_password'] ?? '';
    $needPw = fn() => password_verify($pw, $user['password_hash']);

    if ($action === 'dados') {
        $name = post_str('name', 100);
        $email = mb_strtolower(post_str('email', 190));
        if (mb_strlen($name) < 2) flash('error', 'Informe seu nome.');
        elseif (!valid_email($email)) flash('error', 'E-mail inválido.');
        elseif ($email !== $user['email'] && !$needPw()) flash('error', 'Para alterar o e-mail, informe sua senha atual.');
        elseif ($email !== $user['email'] && db_val('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', [$email, $user['id']])) flash('error', 'Este e-mail já está em uso.');
        else {
            db_exec('UPDATE users SET name = ?, email = ? WHERE id = ?', [$name, $email, $user['id']]);
            flash('success', 'Dados atualizados.');
        }
        redirect($self . '?aba=dados');
    }
    if ($action === 'senha') {
        $new = $_POST['new_password'] ?? '';
        if (!$needPw()) flash('error', 'Senha atual incorreta.');
        elseif ($err = password_error($new)) flash('error', $err);
        elseif ($new !== ($_POST['new_password2'] ?? '')) flash('error', 'As senhas não conferem.');
        else {
            db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [hash_password($new), $user['id']]);
            db_exec('DELETE FROM remember_tokens WHERE user_id = ?', [$user['id']]);
            session_regenerate_id(true);
            flash('success', 'Senha alterada com sucesso.');
        }
        redirect($self . '?aba=seguranca');
    }
    if ($action === 'excluir') {
        if (!$needPw()) {
            flash('error', 'Senha incorreta. A conta não foi excluída.');
            redirect($self . '?aba=privacidade');
        }
        if ($user['role'] === 'superadmin' && (int)db_val("SELECT COUNT(*) FROM users WHERE role = 'superadmin'") <= 1) {
            flash('error', 'Você é o único Super Admin. Transfira o papel antes de excluir a conta.');
            redirect($self . '?aba=privacidade');
        }
        activity_log('account.delete', 'user', (int)$user['id']);
        delete_user_account((int)$user['id']);
        logout_user(false);
        flash('success', 'Sua conta e seus dados foram excluídos.');
        redirect(url('home'));
    }
}

$payments = db_all('SELECT p.*, pl.name AS plan_name FROM payments_log p JOIN plans pl ON pl.id = p.plan_id WHERE p.user_id = ? ORDER BY p.created_at DESC LIMIT 30', [$user['id']]);
$profiles = user_profiles((int)$user['id']);
$tabs = ['dados' => ['Meus dados', 'user'], 'seguranca' => ['Segurança', 'lock'], 'assinatura' => ['Plano e pagamentos', 'credit-card'], 'privacidade' => ['Privacidade', 'shield']];
$payBadge = ['approved' => ['Aprovado', 'success'], 'pending' => ['Pendente', 'warning'], 'refunded' => ['Estornado', 'danger'], 'rejected' => ['Recusado', 'danger']];

page_header(['title' => 'Minha conta', 'private' => true, 'noindex' => true, 'body_class' => 'page-account']);
?>
<section class="account">
  <aside class="account-nav">
    <div class="account-user"><?= avatar_html('a1', $user['name'], 'avatar-lg') ?><strong><?= e($user['name']) ?></strong><small class="muted"><?= e($user['email']) ?></small>
      <span class="badge badge-accent"><?= icon('crown', 'icon-sm') ?> <?= e($user['plan_level'] > 0 ? $user['plan_name'] : 'Grátis') ?></span></div>
    <nav>
      <?php foreach ($tabs as $k => [$label, $ic]): ?><a class="account-link<?= $tab === $k ? ' active' : '' ?>" href="<?= e($self . '?aba=' . $k) ?>"><?= icon($ic) ?> <?= e($label) ?></a><?php endforeach; ?>
      <a class="account-link" href="<?= url('perfis', ['gerenciar' => 1]) ?>"><?= icon('users') ?> Gerenciar perfis</a>
    </nav>
  </aside>
  <div class="account-main">
    <?php if ($tab === 'dados'): ?>
      <div class="panel"><h1 class="h2">Meus dados</h1>
        <form method="post" novalidate data-validate><?= csrf_field() ?><input type="hidden" name="action" value="dados">
          <div class="form-row">
            <div class="field"><label for="name">Nome</label><input class="input" id="name" name="name" value="<?= e($user['name']) ?>" required maxlength="100"></div>
            <div class="field"><label for="email">E-mail</label><input class="input" type="email" id="email" name="email" value="<?= e($user['email']) ?>" required></div>
          </div>
          <div class="field"><label for="cp1">Senha atual <small>(necessária apenas para trocar o e-mail)</small></label><input class="input" type="password" id="cp1" name="current_password" autocomplete="current-password"></div>
          <button class="btn btn-primary" type="submit">Salvar alterações</button>
        </form>
        <hr class="sep"><h2 class="h3">Perfis</h2>
        <div class="profile-chips"><?php foreach ($profiles as $p): ?><span class="profile-chip"><?= avatar_html($p['avatar'], $p['name'], 'avatar-sm') ?> <?= e($p['name']) ?><?= $p['is_kids'] ? ' <span class="badge badge-info">Infantil</span>' : '' ?></span><?php endforeach; ?></div>
        <a class="btn btn-soft btn-sm" href="<?= url('perfis', ['gerenciar' => 1]) ?>">Gerenciar perfis</a>
      </div>
    <?php elseif ($tab === 'seguranca'): ?>
      <div class="panel"><h1 class="h2">Alterar senha</h1>
        <form method="post" novalidate data-validate><?= csrf_field() ?><input type="hidden" name="action" value="senha">
          <div class="field"><label for="cp2">Senha atual</label><input class="input" type="password" id="cp2" name="current_password" required autocomplete="current-password"></div>
          <div class="field"><label for="np">Nova senha</label><div class="pw-wrap"><input class="input" type="password" id="np" name="new_password" required minlength="8" autocomplete="new-password" data-pw-meter="#pwMeter"><button type="button" class="icon-btn pw-toggle" aria-label="Mostrar senha"><?= icon('eye') ?></button></div><div class="pw-meter" id="pwMeter"><span></span></div></div>
          <div class="field"><label for="np2">Confirmar nova senha</label><input class="input" type="password" id="np2" name="new_password2" required data-match="#np" autocomplete="new-password"></div>
          <button class="btn btn-primary" type="submit">Alterar senha</button>
        </form>
      </div>
    <?php elseif ($tab === 'assinatura'): ?>
      <div class="panel"><h1 class="h2">Plano e pagamentos</h1>
        <div class="plan-now">
          <div><span class="muted small">Plano atual</span><h2><?= e($user['plan_level'] > 0 ? $user['plan_name'] : 'Grátis') ?></h2>
            <?php if ($user['plan_level'] > 0 && $user['plan_expires_at']): ?><p class="muted">Válido até <?= e(fmt_date($user['plan_expires_at'])) ?></p><?php endif; ?></div>
          <a class="btn btn-primary" href="<?= url('planos') ?>"><?= $user['plan_level'] > 0 ? 'Renovar ou mudar de plano' : 'Ver planos' ?></a>
        </div>
        <h2 class="h3">Histórico de pagamentos</h2>
        <?php if ($payments): ?>
          <div class="table-wrap"><table class="table"><thead><tr><th>Data</th><th>Plano</th><th>Valor</th><th>Status</th><th></th></tr></thead><tbody>
            <?php foreach ($payments as $p): [$bl, $bc] = $payBadge[$p['status']] ?? [$p['status'], '']; ?>
              <tr><td><?= e(fmt_date($p['created_at'], true)) ?></td><td><?= e($p['plan_name']) ?></td><td><?= e(fmt_money($p['amount'])) ?></td>
                <td><span class="badge badge-<?= $bc ?>"><?= e($bl) ?></span></td>
                <td class="num"><?php if ($p['status'] === 'pending'): ?><a class="link" href="<?= e(url('checkout', ['pedido' => $p['id']])) ?>">Pagar</a><?php endif; ?></td></tr>
            <?php endforeach; ?>
          </tbody></table></div>
        <?php else: ?><p class="muted">Você ainda não tem pagamentos.</p><?php endif; ?>
      </div>
    <?php else: ?>
      <div class="panel"><h1 class="h2">Privacidade e dados (LGPD)</h1>
        <p class="muted">Você pode excluir sua conta e todos os seus dados (perfis, histórico, lista e comentários) a qualquer momento. Esta ação é permanente. Leia nossa <a class="link" href="<?= url('privacidade') ?>">Política de Privacidade</a>.</p>
        <form method="post" class="danger-zone"><?= csrf_field() ?><input type="hidden" name="action" value="excluir">
          <h3>Excluir minha conta</h3>
          <div class="field"><label for="cp3">Confirme sua senha</label><input class="input" type="password" id="cp3" name="current_password" required autocomplete="current-password"></div>
          <button class="btn btn-danger" type="submit" data-confirm="Excluir sua conta definitivamente? Esta ação não pode ser desfeita." data-confirm-ok="Excluir minha conta"><?= icon('trash') ?> Excluir conta</button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php
page_footer(['js' => ['auth.js']]);
