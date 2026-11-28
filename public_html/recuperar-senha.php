<?php
require __DIR__ . '/boot.php';

$token = get_str('token', 64);
$reset = $token !== '' ? find_password_reset($token) : null;
$errors = [];
$requested = false;

if (is_post()) {
    csrf_check();
    rate_limit_or_abort('reset', 8, 3600);
    if ($token !== '') {
        if (!$reset) {
            $errors[] = 'Este link é inválido ou expirou. Solicite um novo.';
        } else {
            $pw = $_POST['password'] ?? '';
            if ($err = password_error($pw)) $errors[] = $err;
            elseif ($pw !== ($_POST['password2'] ?? '')) $errors[] = 'As senhas não conferem.';
            else {
                finish_password_reset($reset, $pw);
                redirect(url('login', ['senha' => 1]));
            }
        }
    } else {
        if (post_str('website') === '') start_password_reset(post_str('email', 190));
        $requested = true; // resposta idêntica exista ou não o e-mail
    }
}

if ($token !== '') {
    auth_open('Nova senha', 'Crie uma nova senha para sua conta.');
    if (!$reset && !is_post()) echo '<div class="alert alert-error">Este link é inválido ou expirou. <a class="link" href="' . e(url('recuperar-senha')) . '">Solicitar novo link</a></div>';
    foreach ($errors as $er) echo '<div class="alert alert-error" role="alert">' . e($er) . '</div>';
    if ($reset): ?>
    <form method="post" novalidate data-validate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="password">Nova senha</label>
        <div class="pw-wrap"><input class="input" type="password" id="password" name="password" required minlength="8" autocomplete="new-password" data-pw-meter="#pwMeter" autofocus>
          <button type="button" class="icon-btn pw-toggle" aria-label="Mostrar senha"><?= icon('eye') ?></button></div>
        <div class="pw-meter" id="pwMeter"><span></span></div>
      </div>
      <div class="field"><label for="password2">Confirmar senha</label><input class="input" type="password" id="password2" name="password2" required data-match="#password" autocomplete="new-password"></div>
      <button class="btn btn-primary btn-lg btn-block" type="submit">Salvar nova senha</button>
    </form>
<?php endif;
} else {
    auth_open('Recuperar senha', 'Informe seu e-mail e enviaremos um link para criar uma nova senha.');
    if ($requested) echo '<div class="alert alert-success" role="status">Se o e-mail estiver cadastrado, você receberá um link em instantes. Verifique também o spam.</div>';
    ?>
    <form method="post" novalidate data-validate>
      <?= csrf_field() ?>
      <div class="hp-field" aria-hidden="true"><label>Não preencha<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="field"><label for="email">E-mail</label><input class="input" type="email" id="email" name="email" required autocomplete="email" autofocus></div>
      <button class="btn btn-primary btn-lg btn-block" type="submit">Enviar link</button>
    </form>
<?php
}
?>
    <p class="auth-switch"><a class="link" href="<?= e(url('login')) ?>">Voltar ao login</a></p>
<?php
auth_close(['js' => ['auth.js']]);
