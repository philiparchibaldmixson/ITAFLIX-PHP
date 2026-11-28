<?php
require __DIR__ . '/boot.php';

$next = safe_next($_GET['next'] ?? $_POST['next'] ?? '');
if (current_user()) redirect($next);

$error = null;
if (is_post()) {
    csrf_check();
    rate_limit_or_abort('login', 40, 600);
    if (post_str('website') !== '') abort(400); // honeypot
    $u = attempt_login(post_str('email', 190), $_POST['password'] ?? '', $error);
    if ($u) {
        login_user($u, !empty($_POST['remember']));
        redirect(url('perfis', ['next' => $next]));
    }
}

auth_open('Entrar', 'Bem-vindo de volta! Continue de onde parou.');
if (isset($_GET['pendente'])) echo '<div class="alert alert-warning">Confirme seu e-mail para ativar a conta. Verifique sua caixa de entrada e o spam.</div>';
if (isset($_GET['senha'])) echo '<div class="alert alert-success">Senha alterada com sucesso. Entre com a nova senha.</div>';
if ($error) echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';
?>
    <form method="post" novalidate data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <div class="hp-field" aria-hidden="true"><label>Não preencha<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="field">
        <label for="email">E-mail</label>
        <input class="input" type="email" id="email" name="email" value="<?= old('email') ?>" required autocomplete="email" autofocus>
      </div>
      <div class="field">
        <label for="password">Senha</label>
        <div class="pw-wrap">
          <input class="input" type="password" id="password" name="password" required autocomplete="current-password">
          <button type="button" class="icon-btn pw-toggle" aria-label="Mostrar senha"><?= icon('eye') ?></button>
        </div>
      </div>
      <div class="auth-row">
        <label class="check"><input type="checkbox" name="remember" value="1" checked> Lembrar-me</label>
        <a class="link" href="<?= url('recuperar-senha') ?>">Esqueci a senha</a>
      </div>
      <button class="btn btn-primary btn-lg btn-block" type="submit">Entrar</button>
    </form>
    <p class="auth-switch">Novo por aqui? <a class="link" href="<?= e(url('cadastro')) ?>">Crie sua conta grátis</a></p>
<?php
auth_close(['js' => ['auth.js']]);
