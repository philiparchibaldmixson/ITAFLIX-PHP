<?php
// Execução real via cron do cPanel:  php /home/USUARIO/itaflix_private/cron.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
define('ITAFLIX', true);
define('PRIVATE_PATH', __DIR__);
define('STORAGE_PATH', __DIR__ . '/storage');
date_default_timezone_set('America/Sao_Paulo');
require __DIR__ . '/config.php';
define('PUBLIC_PATH', defined('PUBLIC_DIR') ? PUBLIC_DIR : dirname(__DIR__) . '/public_html');
foreach (['helpers', 'db', 'mailer', 'payments', 'cron'] as $inc) require __DIR__ . '/includes/' . $inc . '.php';

$r = run_cron_tasks();
db_exec("INSERT INTO cron_lock (name, last_run) VALUES ('main', NOW()) ON DUPLICATE KEY UPDATE last_run = NOW(), locked_until = NULL");
echo date('c') . ' ' . json_encode($r, JSON_UNESCAPED_UNICODE) . PHP_EOL;
