<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

function csp_nonce(): string
{
    static $n = null;
    return $n ??= base64_encode(random_bytes(16));
}

function send_security_headers(): void
{
    if (headers_sent()) return;
    $nonce = csp_nonce();
    header_remove('X-Powered-By');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(self), fullscreen=(self), picture-in-picture=(self)');
    $csp = "default-src 'self'; "
        . "script-src 'self' 'nonce-$nonce' https://cdn.jsdelivr.net https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com data:; "
        . "img-src 'self' data: blob: https:; "
        . "media-src 'self' blob: https:; "
        . "connect-src 'self' https:; "
        . "frame-src https:; "
        . "worker-src 'self'; manifest-src 'self'; "
        . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'";
    header('Content-Security-Policy: ' . $csp);
    if (is_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

function force_https(): void
{
    if (is_https() || PHP_SAPI === 'cli') return;
    $host = $_SERVER['HTTP_HOST'] ?? '';
    // Em desenvolvimento local não forçamos HTTPS.
    if (APP_ENV === 'development' || preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $host)) return;
    if ($host === '' || !preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) return;
    header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('ITAFLIXSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => base_path() . '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

function no_cache_headers(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

/** Limite de requisições por IP e ação (tabela rate_limits). Retorna false se estourou. */
function rate_limit(string $action, int $max, int $windowSec): bool
{
    $bucket = substr(hash('sha256', $action . '|' . client_ip()), 0, 40);
    $row = db_one('SELECT hits, reset_at FROM rate_limits WHERE bucket = ?', [$bucket]);
    if (!$row || strtotime($row['reset_at']) < time()) {
        db_exec('REPLACE INTO rate_limits (bucket, hits, reset_at) VALUES (?, 1, ?)', [$bucket, date('Y-m-d H:i:s', time() + $windowSec)]);
        return true;
    }
    if ($row['hits'] >= $max) return false;
    db_exec('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = ?', [$bucket]);
    return true;
}

function rate_limit_or_abort(string $action, int $max, int $windowSec): void
{
    if (!rate_limit($action, $max, $windowSec)) {
        header('Retry-After: ' . $windowSec);
        abort(429, 'Muitas requisições. Aguarde um pouco e tente novamente.');
    }
}

function check_maintenance(): void
{
    if (setting('maintenance', '0') !== '1') return;
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    if (strpos($script, '/admin/') !== false || strpos($script, '/install/') !== false || strpos($script, '/api/webhook.php') !== false) return;
    if (!empty($_SESSION['uid']) && ($_SESSION['role_level'] ?? 0) >= 3) return;
    abort(503, 'Estamos em manutenção. Voltamos em breve!');
}
