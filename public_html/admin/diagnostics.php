<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('diagnostics');

$self = url('admin/diagnostics');

// ---------- Executar tarefas agendadas ----------
if (is_post()) {
    csrf_check();
    if (post_str('action', 10) === 'run_cron') {
        try {
            $res = run_cron_tasks();
            db_exec("INSERT INTO cron_lock (name, last_run) VALUES ('main', NOW()) ON DUPLICATE KEY UPDATE last_run = NOW(), locked_until = NULL");
            $parts = [];
            foreach ($res as $k => $v) $parts[] = str_replace('_', ' ', $k) . ': ' . (int)$v;
            activity_log('cron.manual', 'system', null, 'Tarefas executadas manualmente');
            admin_done('success', 'Tarefas executadas — ' . implode(' · ', $parts), $self);
        } catch (Throwable $ex) {
            secure_log('cron', 'Execução manual falhou: ' . $ex->getMessage());
            admin_done('error', 'Falha ao executar as tarefas: ' . mb_substr($ex->getMessage(), 0, 200), $self);
        }
    }
    admin_done('error', 'Ação inválida.', $self);
}

$checks = [];
/** Registra um item: status = ok | warn | error. */
function chk(array &$checks, string $group, string $label, string $status, string $value, string $hint = ''): void
{
    $checks[$group][] = ['label' => $label, 'status' => $status, 'value' => $value, 'hint' => $hint];
}

// ----- PHP -----
$G = 'Ambiente PHP';
chk($checks, $G, 'Versão do PHP', version_compare(PHP_VERSION, '8.0.0', '>=') ? 'ok' : 'error', PHP_VERSION,
    'O ITAFLIX exige PHP 8.0 ou superior. No cPanel: “Selecionar versão do PHP” e escolha 8.1+.');
foreach (['pdo_mysql' => 'error', 'mbstring' => 'error', 'fileinfo' => 'error', 'curl' => 'warn', 'openssl' => 'warn'] as $ext => $sev) {
    $has = extension_loaded($ext);
    $why = ['curl' => 'Necessária para Mercado Pago.', 'openssl' => 'Necessária para SMTP com TLS/SSL e chamadas HTTPS.'][$ext] ?? 'Obrigatória.';
    chk($checks, $G, 'Extensão ' . $ext, $has ? 'ok' : $sev, $has ? 'Ativa' : 'Ausente', $has ? '' : $why . ' Ative em “Selecionar versão do PHP › Extensões”.');
}
if (extension_loaded('gd')) {
    $t = imagetypes();
    $fmt = ['JPEG' => (bool)($t & IMG_JPG), 'PNG' => (bool)($t & IMG_PNG), 'WebP' => (bool)($t & IMG_WEBP)];
    $list = implode(', ', array_map(fn($k, $v) => $k . ($v ? ' ✓' : ' ✗'), array_keys($fmt), $fmt));
    $st = (!$fmt['JPEG'] || !$fmt['PNG']) ? 'error' : (!$fmt['WebP'] ? 'warn' : 'ok');
    chk($checks, $G, 'Extensão gd (imagens)', $st, $list, $st === 'ok' ? '' : 'Sem WebP as imagens são salvas em JPEG (funciona, mas ocupa mais espaço). JPEG e PNG são obrigatórios.');
} else {
    chk($checks, $G, 'Extensão gd (imagens)', 'error', 'Ausente', 'Necessária para processar pôsteres, banners e logo. Ative a extensão gd.');
}

// ----- Limites -----
$G = 'Limites e upload';
$chunk = (int)(1.5 * 1024 * 1024) + 65536; // pedaço do upload em partes + overhead do multipart
$uploadMax = sys_ini_bytes((string)ini_get('upload_max_filesize'));
$postMax = sys_ini_bytes((string)ini_get('post_max_size'));
$effective = min($uploadMax < 0 ? PHP_INT_MAX : $uploadMax, $postMax < 0 ? PHP_INT_MAX : $postMax);
chk($checks, $G, 'file_uploads', ini_get('file_uploads') ? 'ok' : 'error', ini_get('file_uploads') ? 'Ligado' : 'Desligado', 'Sem file_uploads nenhum envio funciona.');
chk($checks, $G, 'upload_max_filesize', $uploadMax >= $chunk || $uploadMax < 0 ? ($uploadMax >= 8 * 1048576 || $uploadMax < 0 ? 'ok' : 'warn') : 'error', (string)ini_get('upload_max_filesize'),
    $uploadMax >= $chunk || $uploadMax < 0 ? 'Imagens maiores que este limite serão recusadas (o editor aceita até 8 MB).' : 'Menor que um pedaço de 1,5 MB: o upload de vídeos em partes vai falhar. Aumente em “Selecionar versão do PHP › Opções”.');
chk($checks, $G, 'post_max_size', $postMax >= $chunk || $postMax < 0 ? 'ok' : 'error', (string)ini_get('post_max_size'),
    $postMax >= $chunk || $postMax < 0 ? '' : 'Menor que um pedaço de 1,5 MB: aumente post_max_size para pelo menos 4M.');
if ($effective < $chunk) {
    chk($checks, $G, 'Upload em pedaços de 1,5 MB', 'error', 'Não cabe (' . sys_human_bytes($effective) . ')', 'O limite efetivo é menor que 1,5 MB. Ajuste upload_max_filesize e post_max_size (sem .htaccess/.user.ini: use o painel da hospedagem).');
} else {
    chk($checks, $G, 'Upload em pedaços de 1,5 MB', 'ok', 'Cabe (limite efetivo ' . sys_human_bytes($effective) . ')');
}
$met = (int)ini_get('max_execution_time');
chk($checks, $G, 'max_execution_time', $met === 0 || $met >= 30 ? 'ok' : 'warn', $met === 0 ? 'Ilimitado' : $met . ' s', 'Valores baixos podem interromper backups e tarefas longas. Recomendado: 60 s ou mais.');
$mem = sys_ini_bytes((string)ini_get('memory_limit'));
chk($checks, $G, 'memory_limit', $mem < 0 || $mem >= 128 * 1048576 ? 'ok' : ($mem >= 64 * 1048576 ? 'warn' : 'error'), (string)ini_get('memory_limit'),
    'Processar imagens grandes exige memória. Recomendado: 128M ou mais.');

// ----- Segurança -----
$G = 'Segurança';
chk($checks, $G, 'HTTPS ativo', is_https() ? 'ok' : (APP_ENV === 'production' ? 'error' : 'warn'), is_https() ? 'Sim' : 'Não',
    'Instale o certificado SSL (AutoSSL/Let’s Encrypt no cPanel). Sem HTTPS, senhas e sessões trafegam sem proteção.');
$priv = realpath(PRIVATE_PATH) ?: PRIVATE_PATH;
$pub = realpath(PUBLIC_PATH) ?: PUBLIC_PATH;
$sep = DIRECTORY_SEPARATOR;
$privInside = stripos(rtrim($priv, '/\\') . $sep, rtrim($pub, '/\\') . $sep) === 0;
chk($checks, $G, 'Pasta privada fora do public_html', $privInside ? 'error' : 'ok', $privInside ? 'DENTRO do public_html' : 'Fora do public_html',
    'Mova “itaflix_private” para fora de public_html (ao lado dele) e ajuste PRIVATE_PATH em public_html/path.php. Dentro do público, config.php e backups ficam expostos.');
if ($privInside) {
    $probe = 'não testado (allow_url_fopen desligado)';
    $st = 'warn';
    if (ini_get('allow_url_fopen')) {
        $rel = str_replace('\\', '/', substr($priv, strlen(rtrim($pub, '/\\'))));
        $ctx = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => true, 'method' => 'GET'], 'ssl' => ['verify_peer' => false]]);
        $fp = @fopen(base_url() . $rel . '/config.php', 'r', false, $ctx);
        $body = '';
        $code = 0;
        if ($fp) {
            $body = (string)fread($fp, 200);
            foreach (stream_get_meta_data($fp)['wrapper_data'] ?? [] as $h) if (is_string($h) && preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $mm)) $code = (int)$mm[1];
            fclose($fp);
        }
        if ($code === 200 && $body !== '' && stripos($body, 'DB_') !== false) { $st = 'error'; $probe = 'ACESSÍVEL por URL!'; }
        elseif ($code > 0) { $st = 'warn'; $probe = 'Respondeu HTTP ' . $code . ' (não vazou o conteúdo, mas a pasta está exposta)'; }
    }
    chk($checks, $G, 'config.php inacessível por URL', $st, $probe, 'Mova a pasta privada para fora do public_html imediatamente.');
} else {
    chk($checks, $G, 'config.php inacessível por URL', 'ok', 'Protegido (fora da raiz pública)');
}
$instDir = is_dir(PUBLIC_PATH . '/install');
chk($checks, $G, 'Instalador removido', !$instDir ? 'ok' : (APP_ENV === 'production' ? 'error' : 'warn'), $instDir ? 'Pasta /install ainda existe' : 'Removido', 'Apague a pasta public_html/install pelo Gerenciador de Arquivos.');
chk($checks, $G, 'APP_ENV', APP_ENV === 'production' ? 'ok' : 'warn', APP_ENV, 'Em “development” erros detalhados aparecem na tela. Defina APP_ENV como "production" em config.php.');

// ----- Armazenamento -----
$G = 'Armazenamento';
$dirs = [STORAGE_PATH => 'storage', STORAGE_PATH . '/backups' => 'storage/backups', STORAGE_PATH . '/chunks' => 'storage/chunks', STORAGE_PATH . '/logs' => 'storage/logs',
    STORAGE_PATH . '/subtitles' => 'storage/subtitles', STORAGE_PATH . '/videos' => 'storage/videos', PUBLIC_PATH . '/uploads' => 'public_html/uploads', PUBLIC_PATH . '/uploads/images' => 'public_html/uploads/images'];
foreach ($dirs as $path => $label) {
    if (!is_dir($path)) {
        chk($checks, $G, 'Escrita em ' . $label, 'warn', 'Pasta inexistente', 'Crie a pasta (permissão 755) ou grave algo nela para o sistema criá-la automaticamente.');
        continue;
    }
    $ok = is_writable($path);
    chk($checks, $G, 'Escrita em ' . $label, $ok ? 'ok' : 'error', $ok ? 'Gravável' : 'Sem permissão de escrita', 'No Gerenciador de Arquivos, defina a permissão da pasta como 755 (ou 775) e confirme o dono.');
}
$logFile = STORAGE_PATH . '/logs/php-errors.log.php';
if (is_file($logFile)) {
    $sz = (int)filesize($logFile);
    chk($checks, $G, 'Arquivo de log de erros', !is_writable($logFile) ? 'error' : ($sz > 10 * 1048576 ? 'warn' : 'ok'), (is_writable($logFile) ? 'Gravável' : 'Somente leitura') . ' · ' . sys_human_bytes($sz),
        $sz > 10 * 1048576 ? 'O log está grande; baixe/limpe o arquivo via FTP.' : 'Garanta permissão de escrita em ' . 'storage/logs.');
} else {
    $okDir = is_dir(dirname($logFile)) && is_writable(dirname($logFile));
    chk($checks, $G, 'Arquivo de log de erros', $okDir ? 'ok' : 'warn', $okDir ? 'Será criado quando houver erros' : 'Pasta de logs sem escrita', 'Garanta permissão de escrita em storage/logs.');
}
$free = @disk_free_space(STORAGE_PATH);
$totalDisk = @disk_total_space(STORAGE_PATH);
if ($free === false) {
    chk($checks, $G, 'Espaço livre em disco', 'warn', 'Indisponível neste servidor', 'Consulte a cota de disco no painel da hospedagem.');
} else {
    chk($checks, $G, 'Espaço livre em disco', $free < 100 * 1048576 ? 'error' : ($free < 1024 * 1048576 ? 'warn' : 'ok'),
        sys_human_bytes($free) . ($totalDisk ? ' livres de ' . sys_human_bytes($totalDisk) : ''), 'Pouco espaço para vídeos e backups. Libere arquivos ou aumente o plano. (Pode refletir o disco do servidor, não a sua cota.)');
}

// ----- Banco de dados -----
$G = 'Banco de dados';
try {
    $ver = (string)db_val('SELECT VERSION()');
    $isMaria = stripos($ver, 'mariadb') !== false;
    preg_match('/\d+\.\d+(\.\d+)?/', $ver, $vm);
    $num = $vm[0] ?? '0';
    $old = $isMaria ? version_compare($num, '10.3', '<') : version_compare($num, '5.7', '<');
    chk($checks, $G, 'Conexão com o banco', 'ok', 'Conectado · ' . $ver);
    chk($checks, $G, 'Versão do servidor', $old ? 'warn' : 'ok', ($isMaria ? 'MariaDB ' : 'MySQL ') . $num, 'Recomendado MySQL 5.7+ ou MariaDB 10.3+.');
    $expected = ['plans', 'users', 'remember_tokens', 'profiles', 'categories', 'videos', 'video_categories', 'seasons', 'episodes', 'subtitles', 'favorites', 'watch_history', 'view_log', 'ratings',
        'comments', 'coupons', 'subscriptions', 'payments_log', 'password_resets', 'login_attempts', 'rate_limits', 'settings', 'banners', 'activity_logs', 'reports', 'contact_messages', 'cron_lock'];
    $have = array_map('strtolower', array_column(db_all('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()'), 't'));
    $missing = array_values(array_diff($expected, $have));
    chk($checks, $G, 'Tabelas do sistema', $missing ? 'error' : 'ok', $missing ? 'Faltando: ' . implode(', ', $missing) : count($expected) . ' tabelas presentes', 'Reimporte public_html/install/schema.sql pelo phpMyAdmin (usa CREATE IF NOT EXISTS; não apaga dados).');
} catch (Throwable $ex) {
    chk($checks, $G, 'Conexão com o banco', 'error', 'Falhou', 'Verifique DB_HOST, DB_NAME, DB_USER e DB_PASS em config.php. (' . mb_substr($ex->getMessage(), 0, 120) . ')');
}

// ----- Tarefas -----
$G = 'Tarefas agendadas';
$last = null;
try {
    $last = db_val("SELECT last_run FROM cron_lock WHERE name = 'main'");
} catch (Throwable $ex) {
}
$age = $last ? time() - strtotime($last) : null;
$pseudo = setting('pseudo_cron', '1') === '1';
chk($checks, $G, 'Última execução', $age === null ? 'warn' : ($age > 86400 ? 'warn' : 'ok'), $last ? fmt_date($last, true) . ' (' . time_ago($last) . ')' : 'Nunca executado',
    'Com visitas ao site o pseudo-cron roda sozinho; sem tráfego, configure um cron real ou use o botão abaixo.');
chk($checks, $G, 'Pseudo-cron', $pseudo ? 'ok' : 'warn', $pseudo ? 'Ligado' : 'Desligado', 'Se estiver desligado, é necessário um cron real: php /home/USUARIO/itaflix_private/cron.php (Configurações › Avançado).');

// Informações adicionais (sem status)
$info = [
    'Servidor web' => $_SERVER['SERVER_SOFTWARE'] ?? '—', 'Interface PHP (SAPI)' => PHP_SAPI, 'Sistema operacional' => PHP_OS_FAMILY,
    'Fuso horário' => date_default_timezone_get(), 'Hora do servidor' => date('d/m/Y H:i:s'), 'Versão do ITAFLIX' => ITAFLIX_VERSION,
    'OPcache' => function_exists('opcache_get_status') && ini_get('opcache.enable') ? 'Ativo' : 'Inativo',
];

$count = ['ok' => 0, 'warn' => 0, 'error' => 0];
foreach ($checks as $items) foreach ($items as $it) $count[$it['status']]++;
$labels = ['ok' => ['OK', 'badge-success', 'check-circle'], 'warn' => ['Aviso', 'badge-warning', 'alert'], 'error' => ['Erro', 'badge-danger', 'ban']];

admin_header('Diagnóstico do servidor', 'diagnostics', [
    'css' => ['admin-system.css'],
    'subtitle' => 'Verificações de ambiente, segurança e configuração da hospedagem.',
    'actions' => '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="action" value="run_cron"><button class="btn btn-primary btn-sm" type="submit">' . icon('refresh') . ' Executar tarefas agendadas agora</button></form>',
]);
?>
<div class="stat-grid sys-stats">
  <?php foreach ($labels as $k => [$l, $cls, $ic]): ?>
    <div class="stat-card"><div class="stat-icon"><?= icon($ic) ?></div><div class="stat-label"><?= e($l) ?></div><div class="stat-value"><?= (int)$count[$k] ?></div></div>
  <?php endforeach; ?>
</div>

<?php foreach ($checks as $group => $items): ?>
  <h2 class="section-title"><?= e($group) ?></h2>
  <div class="panel diag-panel">
    <?php foreach ($items as $it): [$l, $cls, $ic] = $labels[$it['status']]; ?>
      <div class="diag-row diag-<?= e($it['status']) ?>">
        <span class="diag-ico" title="<?= e($l) ?>"><?= icon($ic) ?></span>
        <div class="grow">
          <strong><?= e($it['label']) ?></strong>
          <small><?= e($it['value']) ?></small>
          <?php if ($it['status'] !== 'ok' && $it['hint'] !== ''): ?><small class="diag-hint"><?= icon('info', 'icon-sm') ?> <?= e($it['hint']) ?></small><?php endif; ?>
        </div>
        <span class="badge <?= $cls ?>"><?= e($l) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>

<h2 class="section-title">Informações do servidor</h2>
<div class="panel"><dl class="kv"><?php foreach ($info as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd><?php endforeach; ?></dl></div>
<?php admin_footer(); ?>
