<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';

$u = current_user();
if ($u && !empty($_SESSION['admin_ok']) && $u['role_level'] >= 1) redirect(url('admin/index'));

$error = null;
if (is_post()) {
    csrf_check();
    rate_limit_or_abort('admin-login', 20, 600);
    $email = post_str('email', 190);
    $user = attempt_login($email, $_POST['password'] ?? '', $error);
    if ($user) {
        if (role_level($user['role']) < 1) {
            record_login_attempt($email, false);
            $error = 'Esta conta não tem acesso ao painel.';
        } else {
            login_user($user);
            $_SESSION['admin_ok'] = true;
            activity_log('admin.login', 'user', (int)$user['id']);
            redirect(url('admin/index'));
        }
    }
}
no_cache_headers();
header('Content-Type: text/html; charset=utf-8');
$theme = setting('default_theme', 'dark') === 'light' ? 'light' : 'dark';
?>
<!doctype html>
<html lang="pt-BR" data-theme="<?= $theme ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Entrar · Admin <?= e(site_name()) ?></title>
<link rel="icon" href="<?= base_path() ?>/assets/img/favicon.svg">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/base.css') ?>">
<link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
<style><?= theme_css() ?></style>
</head>
<body class="admin-body">
<div class="login-wrap">
  <form class="login-card" method="post" novalidate>
    <a class="logo" href="<?= url('home') ?>"><?= logo_html() ?></a>
    <p class="muted center" style="margin-bottom:26px">Painel administrativo</p>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <div class="field"><label for="email">E-mail</label><input class="input" type="email" id="email" name="email" value="<?= old('email') ?>" required autocomplete="username" autofocus></div>
    <div class="field"><label for="password">Senha</label>
      <div class="pw-wrap"><input class="input" type="password" id="password" name="password" required autocomplete="current-password">
        <button type="button" class="icon-btn pw-toggle" aria-label="Mostrar senha"><?= icon('eye') ?></button></div></div>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Entrar</button>
  </form>
</div>
<script src="<?= asset('js/core.js') ?>" defer></script>
</body>
</html>
