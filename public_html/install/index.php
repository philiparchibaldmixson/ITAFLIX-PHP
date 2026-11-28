<?php
define('ITAFLIX_INSTALLING', true);
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';

if ($GLOBALS['itaflix_configured']) {
    abort(403, 'O ITAFLIX já está instalado. Apague a pasta /install do servidor.');
}
no_cache_headers();

/** Divide um arquivo .sql em comandos respeitando aspas e comentários "--". */
function split_sql(string $sql): array
{
    $out = [];
    $cur = '';
    $q = null;
    $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        if ($q === null) {
            if ($c === '-' && ($sql[$i + 1] ?? '') === '-') {
                while ($i < $len && $sql[$i] !== "\n") $i++;
                continue;
            }
            if ($c === "'" || $c === '"' || $c === '`') $q = $c;
            if ($c === ';') {
                if (trim($cur) !== '') $out[] = trim($cur);
                $cur = '';
                continue;
            }
        } else {
            if ($c === '\\' && $q !== '`') {
                $cur .= $c . ($sql[++$i] ?? '');
                continue;
            }
            if ($c === $q) {
                if (($sql[$i + 1] ?? '') === $q) {
                    $cur .= $c . $c;
                    $i++;
                    continue;
                }
                $q = null;
            }
        }
        $cur .= $c;
    }
    if (trim($cur) !== '') $out[] = trim($cur);
    return $out;
}

$checks = [
    ['PHP 8.0 ou superior', version_compare(PHP_VERSION, '8.0.0', '>='), PHP_VERSION],
    ['Extensão pdo_mysql', extension_loaded('pdo_mysql'), ''],
    ['Extensão gd (imagens)', extension_loaded('gd'), ''],
    ['Extensão fileinfo', extension_loaded('fileinfo'), ''],
    ['Extensão mbstring', extension_loaded('mbstring'), ''],
    ['Extensão curl (pagamentos)', extension_loaded('curl'), ''],
    ['Pasta privada gravável', is_dir(PRIVATE_PATH) && is_writable(PRIVATE_PATH), PRIVATE_PATH],
    ['Pasta storage gravável', is_dir(STORAGE_PATH) && is_writable(STORAGE_PATH), STORAGE_PATH],
    ['Pasta uploads/images gravável', is_dir(PUBLIC_PATH . '/uploads/images') && is_writable(PUBLIC_PATH . '/uploads/images'), 'uploads/images'],
];
$critical = ['PHP 8.0 ou superior', 'Extensão pdo_mysql', 'Pasta privada gravável'];
$blocked = false;
foreach ($checks as $c) if (in_array($c[0], $critical, true) && !$c[1]) $blocked = true;

$errors = [];
$done = false;
$v = [
    'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '',
    'site_name' => 'ITAFLIX', 'admin_name' => '', 'admin_email' => '',
];

if (is_post() && !$blocked) {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = post_str($k, 120);
    $dbPass = $_POST['db_pass'] ?? '';
    $adminPass = $_POST['admin_pass'] ?? '';
    $demo = !empty($_POST['demo']);

    if ($v['db_name'] === '' || $v['db_user'] === '') $errors[] = 'Informe o nome do banco e o usuário.';
    if ($v['admin_name'] === '') $errors[] = 'Informe o nome do administrador.';
    if (!valid_email($v['admin_email'])) $errors[] = 'Informe um e-mail válido para o administrador.';
    if ($err = password_error($adminPass)) $errors[] = $err;
    if ($v['site_name'] === '') $v['site_name'] = 'ITAFLIX';

    $pdo = null;
    if (!$errors) {
        try {
            $pdo = new PDO('mysql:host=' . $v['db_host'] . ';port=' . (int)$v['db_port'] . ';dbname=' . $v['db_name'] . ';charset=utf8mb4', $v['db_user'], $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $pdo->exec("SET NAMES utf8mb4, time_zone = '-03:00'");
        } catch (Throwable $e) {
            $errors[] = 'Não foi possível conectar ao banco: ' . $e->getMessage();
        }
    }
    if (!$errors && $pdo) {
        try {
            foreach (split_sql((string)file_get_contents(__DIR__ . '/schema.sql')) as $stmt) $pdo->exec($stmt);
            if ($demo) foreach (split_sql((string)file_get_contents(__DIR__ . '/seed.sql')) as $stmt) $pdo->exec($stmt);
            $setting = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
            $setting->execute(['site_name', $v['site_name']]);
            $setting->execute(['mail_from_name', $v['site_name']]);
            $setting->execute(['installed_at', date('c')]);
            $premium = (int)$pdo->query('SELECT id FROM plans WHERE level = 2 ORDER BY id LIMIT 1')->fetchColumn();
            $exists = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $exists->execute([mb_strtolower($v['admin_email'])]);
            if (!$exists->fetchColumn()) {
                $pdo->prepare("INSERT INTO users (name, email, password_hash, role, status, email_verified_at, plan_id) VALUES (?,?,?,?,?,NOW(),?)")
                    ->execute([$v['admin_name'], mb_strtolower($v['admin_email']), hash_password($adminPass), 'superadmin', 'active', $premium ?: null]);
                $uid = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO profiles (user_id, name, avatar) VALUES (?,?,?)')->execute([$uid, explode(' ', $v['admin_name'])[0], 'a1']);
            }
            $cfg = "<?php\ndefined('ITAFLIX') || (http_response_code(403) && exit);\n"
                . "// Gerado pelo instalador em " . date('Y-m-d H:i:s') . "\n"
                . 'define(\'DB_HOST\', ' . var_export($v['db_host'], true) . ");\n"
                . 'define(\'DB_PORT\', ' . (int)$v['db_port'] . ");\n"
                . 'define(\'DB_NAME\', ' . var_export($v['db_name'], true) . ");\n"
                . 'define(\'DB_USER\', ' . var_export($v['db_user'], true) . ");\n"
                . 'define(\'DB_PASS\', ' . var_export($dbPass, true) . ");\n"
                . 'define(\'APP_KEY\', ' . var_export(bin2hex(random_bytes(32)), true) . ");\n"
                . "define('APP_ENV', 'production'); // use 'development' apenas localmente para ver erros\n"
                . 'define(\'PUBLIC_DIR\', ' . var_export(PUBLIC_PATH, true) . ");\n"
                . "// Opcionais: define('BASE_URL_OVERRIDE', 'https://seudominio.com.br'); define('BASE_PATH_OVERRIDE', '');\n";
            if (file_put_contents(PRIVATE_PATH . '/config.php', $cfg, LOCK_EX) === false) throw new RuntimeException('Não foi possível gravar o config.php em ' . PRIVATE_PATH);
            @chmod(PRIVATE_PATH . '/config.php', 0640);
            $done = true;
            // Autobloqueio: o config.php já impede nova execução; também tentamos apagar os arquivos.
            @unlink(__DIR__ . '/schema.sql');
            @unlink(__DIR__ . '/seed.sql');
            register_shutdown_function(function () {
                @unlink(__FILE__);
                @unlink(__DIR__ . '/index.php');
                @rmdir(__DIR__);
            });
        } catch (Throwable $e) {
            $errors[] = 'Erro durante a instalação: ' . $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="pt-BR" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Instalar ITAFLIX</title>
<link rel="icon" href="<?= base_path() ?>/assets/img/favicon.svg">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/base.css') ?>">
<link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
<style>
.install-card{width:min(760px,100%);background:var(--glass);backdrop-filter:blur(20px);border:1px solid var(--border-strong);border-radius:22px;padding:36px;box-shadow:var(--shadow)}
.install-card h2{font-size:1.05rem;margin:26px 0 14px;color:var(--accent-2)}
.chk{display:flex;gap:10px;align-items:center;padding:8px 0;border-bottom:1px solid var(--border);font-size:.92rem}.chk small{color:var(--muted);margin-left:auto;max-width:50%;text-align:right;word-break:break-all}
.ok{color:var(--success)}.bad{color:var(--danger)}
</style>
</head>
<body class="admin-body">
<div class="login-wrap">
  <div class="install-card">
    <div class="center"><span class="logo-text" style="font-size:2.8rem">ITAFLIX</span><p class="muted">Instalador</p></div>
    <?php if ($done): ?>
      <div class="alert alert-success" role="status"><strong>Instalação concluída!</strong> O arquivo de configuração foi criado e o instalador foi bloqueado.</div>
      <p>Próximos passos:</p>
      <ol>
        <li><strong>Apague a pasta <code>/install</code></strong> do servidor (caso ainda exista).</li>
        <li>Entre no painel em <a href="<?= url('admin/login') ?>"><code>/admin</code></a> e confira <em>Diagnóstico</em>.</li>
        <li>Configure SMTP, pagamentos e identidade visual em <em>Configurações</em>.</li>
      </ol>
      <p class="center"><a class="btn btn-primary btn-lg" href="<?= url('admin/login') ?>">Ir para o painel</a> <a class="btn btn-ghost btn-lg" href="<?= url('home') ?>">Ver o site</a></p>
    <?php else: ?>
      <h2>1. Requisitos do servidor</h2>
      <?php foreach ($checks as [$label, $ok, $info]): ?>
        <div class="chk"><span class="<?= $ok ? 'ok' : 'bad' ?>"><?= icon($ok ? 'check-circle' : 'alert') ?></span><?= e($label) ?><small><?= e($info) ?></small></div>
      <?php endforeach; ?>
      <?php if ($blocked): ?>
        <div class="alert alert-error" style="margin-top:18px">Corrija os itens em vermelho (principalmente a pasta privada: veja <code>path.php</code>) e recarregue.</div>
      <?php else: ?>
        <?php foreach ($errors as $er): ?><div class="alert alert-error" role="alert" style="margin-top:14px"><?= e($er) ?></div><?php endforeach; ?>
        <form method="post" autocomplete="off">
          <?= csrf_field() ?>
          <h2>2. Banco de dados (MySQL)</h2>
          <div class="form-row">
            <div class="field"><label for="db_host">Servidor</label><input class="input" id="db_host" name="db_host" value="<?= e($v['db_host']) ?>" required></div>
            <div class="field"><label for="db_port">Porta</label><input class="input" id="db_port" name="db_port" value="<?= e($v['db_port']) ?>" required></div>
          </div>
          <div class="form-row">
            <div class="field"><label for="db_name">Nome do banco</label><input class="input" id="db_name" name="db_name" value="<?= e($v['db_name']) ?>" required placeholder="usuario_itaflix"></div>
            <div class="field"><label for="db_user">Usuário</label><input class="input" id="db_user" name="db_user" value="<?= e($v['db_user']) ?>" required></div>
          </div>
          <div class="field"><label for="db_pass">Senha do banco</label><input class="input" type="password" id="db_pass" name="db_pass" autocomplete="new-password"></div>
          <h2>3. Site e administrador</h2>
          <div class="field"><label for="site_name">Nome do site</label><input class="input" id="site_name" name="site_name" value="<?= e($v['site_name']) ?>" required></div>
          <div class="form-row">
            <div class="field"><label for="admin_name">Seu nome</label><input class="input" id="admin_name" name="admin_name" value="<?= e($v['admin_name']) ?>" required></div>
            <div class="field"><label for="admin_email">E-mail (login)</label><input class="input" type="email" id="admin_email" name="admin_email" value="<?= e($v['admin_email']) ?>" required></div>
          </div>
          <div class="field"><label for="admin_pass">Senha do administrador</label><input class="input" type="password" id="admin_pass" name="admin_pass" required autocomplete="new-password"><div class="field-hint">Mínimo de 8 caracteres, com letras e números.</div></div>
          <label class="check" style="margin-bottom:22px"><input type="checkbox" name="demo" value="1" checked> Instalar conteúdo de demonstração (12 títulos, 2 séries e banners)</label>
          <button class="btn btn-primary btn-lg btn-block" type="submit">Instalar ITAFLIX</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<script src="<?= asset('js/core.js') ?>" defer></script>
</body>
</html>
