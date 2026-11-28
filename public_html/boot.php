<?php
/**
 * Bootstrap do ITAFLIX. Todo arquivo público inclui este arquivo primeiro.
 * Constantes opcionais (definir ANTES do require):
 *   ITAFLIX_NO_GZIP      desativa compressão (streaming/downloads)
 *   ITAFLIX_NO_SESSION   não inicia sessão
 *   ITAFLIX_NO_CRON      não dispara o pseudo-cron
 *   ITAFLIX_INSTALLING   permite rodar sem config.php (instalador)
 */
defined('ITAFLIX') || define('ITAFLIX', true);
define('PUBLIC_PATH', __DIR__);
define('ITAFLIX_VERSION', '1.0.0');

require __DIR__ . '/path.php';
define('STORAGE_PATH', PRIVATE_PATH . '/storage');
date_default_timezone_set('America/Sao_Paulo');

$GLOBALS['itaflix_configured'] = is_file(PRIVATE_PATH . '/config.php');
if ($GLOBALS['itaflix_configured']) {
    require PRIVATE_PATH . '/config.php';
}
defined('APP_ENV') || define('APP_ENV', 'production');
defined('APP_KEY') || define('APP_KEY', 'instalacao-pendente');

foreach (['helpers', 'security', 'db', 'csrf', 'auth', 'access', 'catalog', 'images', 'mailer', 'payments', 'cron', 'layout'] as $inc) {
    require PRIVATE_PATH . '/includes/' . $inc . '.php';
}

setup_error_handling();

if (!$GLOBALS['itaflix_configured'] && !defined('ITAFLIX_INSTALLING')) {
    header('Location: ' . base_path() . '/install/');
    exit;
}

if (!defined('ITAFLIX_NO_GZIP') && !ini_get('zlib.output_compression') && function_exists('ob_gzhandler')) {
    ob_start('ob_gzhandler');
}

send_security_headers();
force_https();

if (!defined('ITAFLIX_NO_SESSION')) {
    start_secure_session();
}

if ($GLOBALS['itaflix_configured'] && !defined('ITAFLIX_INSTALLING')) {
    if (!defined('ITAFLIX_NO_CRON') && $_SERVER['REQUEST_METHOD'] === 'GET') {
        register_shutdown_function('pseudo_cron');
    }
    check_maintenance();
}
