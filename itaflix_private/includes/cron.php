<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

/** Tarefas periódicas. Devolve um resumo (usado pelo cron real e pelo pseudo-cron). */
function run_cron_tasks(): array
{
    $out = [];
    $out['publicados'] = db_exec("UPDATE videos SET status = 'published' WHERE status = 'scheduled' AND publish_at IS NOT NULL AND publish_at <= NOW()");
    $out['assinaturas_expiradas'] = expire_subscriptions();
    $out['reset_tokens'] = db_exec('DELETE FROM password_resets WHERE expires_at < NOW() OR used_at IS NOT NULL');
    $out['remember_tokens'] = db_exec('DELETE FROM remember_tokens WHERE expires_at < NOW()');
    $out['tentativas_login'] = db_exec('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    $out['rate_limits'] = db_exec('DELETE FROM rate_limits WHERE reset_at < NOW()');
    $out['pedidos_abandonados'] = db_exec("UPDATE payments_log SET status = 'rejected' WHERE status = 'pending' AND created_at < ?", [date('Y-m-d H:i:s', time() - 7 * 86400)]);
    $out['pendentes_nao_confirmados'] = db_exec("DELETE FROM users WHERE status = 'pending' AND created_at < ?", [date('Y-m-d H:i:s', time() - 7 * 86400)]);
    $removed = 0;
    foreach (glob(STORAGE_PATH . '/chunks/*', GLOB_ONLYDIR) ?: [] as $dir) {
        if (filemtime($dir) < time() - 2 * 86400) {
            foreach (glob($dir . '/*') ?: [] as $f) @unlink($f);
            @rmdir($dir);
            $removed++;
        }
    }
    $out['uploads_abandonados'] = $removed;
    return $out;
}

/** Pseudo-cron: roda no fim de requisições GET a cada ~10 min, com trava no banco. */
function pseudo_cron(): void
{
    try {
        if (setting('pseudo_cron', '1') !== '1' || mt_rand(1, 8) !== 1) return;
        $got = db_exec("UPDATE cron_lock SET locked_until = DATE_ADD(NOW(), INTERVAL 5 MINUTE), last_run = NOW()
            WHERE name = 'main' AND (locked_until IS NULL OR locked_until < NOW()) AND (last_run IS NULL OR last_run < DATE_SUB(NOW(), INTERVAL 10 MINUTE))");
        if ($got !== 1) return;
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        run_cron_tasks();
        db_exec("UPDATE cron_lock SET locked_until = NULL WHERE name = 'main'");
    } catch (Throwable $e) {
        error_log('pseudo_cron: ' . $e->getMessage());
    }
}
