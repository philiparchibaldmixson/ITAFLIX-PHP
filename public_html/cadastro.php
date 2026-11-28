<?php
require __DIR__ . '/boot.php';

if (current_user()) redirect(url('home'));
if (setting('allow_registration', '1') !== '1') abort(403, 'Os cadastros estão temporariamente fechados.');

$errors = [];
$sent = false;
if (is_post()) {
    csrf_check();
    rate_limit_or_abort('register', 10, 3600);
    if (post_str('website') !== '') abort(400);
    $name = post_str('name', 100);
    $email = post_str('email', 190);
    $pw = $_POST['password'] ?? '';
    if ($pw !== ($_POST['password2'] ?? '')) $errors[] = 'As senhas não conferem.';
    if (empty($_POST['terms'])) $errors[] = 'Você precisa aceitar os Termos de Uso e a Política de Privacidade.';
    if (!$errors) {
        [$id, $err] = register_user($name, $email, $pw);
        if ($err) {
            $errors[] = $err;
        } elseif (setting('require_email_verification', '0') === '1') {
            $sent = true;
        } else {
            login_user(db_one('SELECT * FROM users WHERE id = ?', [$id]));
            flash('success', 'Conta criada! Bem-vindo(a) ao ' . site_name() . '.');
            redirect(url('perfis'));
        }
    }
}

auth_open('Criar conta', 'Cadastre-se grátis e comece a assistir agora mesmo.');
if ($sent) {
    echo '<div class="alert alert-success" role="status"><strong>Quase lá!</strong> Enviamos um link de confirmação para <strong>' . e($_POST['email'] ?? '') . '</strong>. Confirme seu e-mail para entrar.</div>';
    echo '<p class="auth-switch"><a class="link" href="' . e(url('login')) . '">Ir para o login</a></p>';
} else {
    foreach ($errors as $er) echo '<div class="alert alert-error" role="alert">' . e($er) . '</div>';
?>
    <form method="post" novalidate data-validate>
      <?= csrf_field() ?>
      <div class="hp-field" aria-hidden="true"><label>Não preencha<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="field">
        <label for="name">Nome</label>
        <input class="input" id="name" name="name" value="<?= old('name') ?>" required minlength="2" maxlength="100" autocomplete="name" autofocus>
      </div>
      <div class="field">
        <label for="email">E-mail</label>
        <input class="input" type="email" id="email" name="email" value="<?= old('email') ?>" required autocomplete="email">
      </div>
      <div class="field">
        <label for="password">Senha</label>
        <div class="pw-wrap">
          <input class="input" type="password" id="password" name="password" required minlength="8" autocomplete="new-password" data-pw-meter="#pwMeter">
          <button type="button" class="icon-btn pw-toggle" aria-label="Mostrar senha"><?= icon('eye') ?></button>
        </div>
        <div class="pw-meter" id="pwMeter"><span></span></div>
        <div class="field-hint">Mínimo de 8 caracteres, com letras e números.</div>
      </div>
      <div class="field">
        <label for="password2">Confirmar senha</label>
        <input class="input" type="password" id="password2" name="password2" required autocomplete="new-password" data-match="#password">
      </div>
      <label class="check auth-terms"><input type="checkbox" name="terms" value="1" required> <span>Li e aceito os <a class="link" href="<?= url('termos') ?>" target="_blank">Termos de Uso</a> e a <a class="link" href="<?= url('privacidade') ?>" target="_blank">Política de Privacidade</a>.</span></label>
      <button class="btn btn-primary btn-lg btn-block" type="submit">Criar minha conta</button>
    </form>
    <p class="auth-switch">Já tem conta? <a class="link" href="<?= e(url('login')) ?>">Entrar</a></p>
<?php
}
auth_close(['js' => ['auth.js']]);
