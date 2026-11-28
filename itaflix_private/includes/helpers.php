<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') return true;
    if (($_SERVER['SERVER_PORT'] ?? '') == 443) return true;
    return false;
}

/** Caminho base do site em relação à raiz do domínio (ex.: "" ou "/itaflix"). */
function base_path(): string
{
    static $base = null;
    if ($base !== null) return $base;
    if (defined('BASE_PATH_OVERRIDE')) return $base = rtrim(BASE_PATH_OVERRIDE, '/');
    $doc = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $dir = realpath(PUBLIC_PATH) ?: PUBLIC_PATH;
    $doc = str_replace('\\', '/', $doc);
    $dir = str_replace('\\', '/', $dir);
    if ($doc !== '' && strpos($dir, $doc) === 0) {
        $base = rtrim(substr($dir, strlen($doc)), '/');
    } else {
        $base = '';
    }
    return $base;
}

function base_url(): string
{
    if (defined('BASE_URL_OVERRIDE') && BASE_URL_OVERRIDE !== '') return rtrim(BASE_URL_OVERRIDE, '/');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) $host = 'localhost';
    return (is_https() ? 'https' : 'http') . '://' . $host . base_path();
}

/**
 * Central de URLs. Se um dia o servidor aceitar rewrite, basta alterar aqui.
 * url('assistir', ['slug' => 'x']) => /assistir.php?slug=x
 * Nomes com "/" (ex.: 'admin/videos') apontam para admin/videos.php.
 */
function url(string $name = 'home', array $q = []): string
{
    static $map = [
        'home' => '', 'filmes' => 'categoria.php?tipo=movie', 'series' => 'categoria.php?tipo=series',
    ];
    $base = base_path();
    if ($name === 'home') {
        $u = $base . '/';
    } elseif (isset($map[$name])) {
        $u = $base . '/' . $map[$name];
    } else {
        $u = $base . '/' . $name . '.php';
    }
    if ($q) {
        $q = array_filter($q, fn($v) => $v !== null && $v !== '');
        if ($q) $u .= (strpos($u, '?') === false ? '?' : '&') . http_build_query($q);
    }
    return $u;
}

function asset(string $path): string
{
    $file = PUBLIC_PATH . '/assets/' . $path;
    $v = is_file($file) ? filemtime($file) : ITAFLIX_VERSION;
    return base_path() . '/assets/' . $path . '?v=' . $v;
}

function redirect(string $to, int $code = 302): void
{
    header('Location: ' . $to, true, $code);
    exit;
}

function is_api_request(): bool
{
    $uri = $_SERVER['SCRIPT_NAME'] ?? '';
    return strpos($uri, '/api/') !== false || (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json');
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function abort(int $code = 404, string $message = ''): void
{
    if (is_api_request()) json_out(['ok' => false, 'error' => $message ?: 'Erro ' . $code], $code);
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code($code);
    header('Cache-Control: no-store');
    render_error_page($code, $message);
    exit;
}

function &settings_store(): array
{
    static $all = null;
    if ($all === null) {
        $all = [];
        if (defined('DB_NAME')) {
            try {
                foreach (db_all('SELECT k, v FROM settings') as $r) $all[$r['k']] = $r['v'];
            } catch (Throwable $e) {
            }
        }
    }
    return $all;
}

function setting(string $key, $default = '')
{
    $all = settings_store();
    return isset($all[$key]) && $all[$key] !== '' ? $all[$key] : $default;
}

function set_setting(string $key, string $value): void
{
    db_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $value]);
    $all = &settings_store();
    $all[$key] = $value;
}

function site_name(): string
{
    return setting('site_name', 'ITAFLIX');
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function slugify(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if ($t !== false && $t !== '') $text = $t;
    }
    $map = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n'];
    $text = strtr($text, $map);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');
    return $text !== '' ? substr($text, 0, 120) : 'item';
}

/** Gera um slug único para $table.$col, ignorando o registro $ignoreId. */
function unique_slug(string $table, string $text, int $ignoreId = 0, string $col = 'slug'): string
{
    if (!in_array($table, ['videos', 'categories', 'plans'], true)) throw new InvalidArgumentException('Tabela inválida');
    $base = slugify($text);
    $slug = $base;
    $i = 2;
    while (db_val("SELECT COUNT(*) FROM `$table` WHERE `$col` = ? AND id <> ?", [$slug, $ignoreId]) > 0) {
        $slug = $base . '-' . $i++;
    }
    return $slug;
}

function flash(?string $type = null, ?string $msg = null)
{
    if ($type !== null && $msg !== null) {
        $_SESSION['_flash'][] = ['type' => $type, 'msg' => $msg];
        return null;
    }
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

function old(string $key, $default = '')
{
    return e($_POST[$key] ?? $_GET[$key] ?? $default);
}

function post_str(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    if (!is_string($v)) return '';
    return mb_substr(trim($v), 0, $max);
}

function get_str(string $key, int $max = 255): string
{
    $v = $_GET[$key] ?? '';
    if (!is_string($v)) return '';
    return mb_substr(trim($v), 0, $max);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

function fmt_duration(?int $min): string
{
    if (!$min) return '';
    $h = intdiv($min, 60);
    $m = $min % 60;
    return $h > 0 ? ($m > 0 ? "{$h}h {$m}min" : "{$h}h") : "{$m}min";
}

function fmt_money($v): string
{
    return 'R$ ' . number_format((float)$v, 2, ',', '.');
}

function fmt_date(?string $d, bool $time = false): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    return $t ? date($time ? 'd/m/Y H:i' : 'd/m/Y', $t) : '—';
}

function time_ago(?string $d): string
{
    $t = $d ? strtotime($d) : 0;
    if (!$t) return '';
    $s = max(0, time() - $t);
    if ($s < 60) return 'agora mesmo';
    if ($s < 3600) return 'há ' . intdiv($s, 60) . ' min';
    if ($s < 86400) return 'há ' . intdiv($s, 3600) . ' h';
    if ($s < 2592000) return 'há ' . intdiv($s, 86400) . ' d';
    return date('d/m/Y', $t);
}

function age_label(string $r): string
{
    return $r === 'L' ? 'Livre' : $r . ' anos';
}

function age_short(string $r): string
{
    return $r === 'L' ? 'L' : $r;
}

/** URL de imagem enviada ou placeholder SVG gerado (funciona sem arquivos externos). */
function img_url(?string $path, string $title = '', string $kind = 'poster'): string
{
    if ($path) {
        if (preg_match('#^https?://#i', $path)) return $path;
        return base_path() . '/uploads/images/' . rawurlencode($path);
    }
    return base_path() . '/placeholder.php?' . http_build_query(['t' => $title, 'k' => $kind]);
}

function icon(string $name, string $class = ''): string
{
    return '<svg class="icon ' . e($class) . '" aria-hidden="true" focusable="false"><use href="' . base_path() . '/assets/img/icons.svg#' . e($name) . '"/></svg>';
}

function logo_html(): string
{
    $logo = setting('logo');
    if ($logo) return '<img src="' . e(img_url($logo)) . '" alt="' . e(site_name()) . '" class="logo-img">';
    return '<span class="logo-text">' . e(strtoupper(site_name())) . '</span>';
}

function activity_log(string $action, string $entity = '', ?int $entityId = null, string $details = ''): void
{
    try {
        $u = $_SESSION['uid'] ?? null;
        db_exec('INSERT INTO activity_logs (user_id, action, entity, entity_id, details, ip) VALUES (?,?,?,?,?,?)',
            [$u, mb_substr($action, 0, 60), mb_substr($entity, 0, 40), $entityId, mb_substr($details, 0, 500), client_ip()]);
    } catch (Throwable $e) {
    }
}

/** Endpoints JSON: exige POST + CSRF e devolve o corpo (JSON ou formulário) como array. */
function api_post(): array
{
    if (!is_post()) json_out(['ok' => false, 'error' => 'Método não permitido.'], 405);
    csrf_check();
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ct, 'application/json') !== false) {
        $d = json_decode((string)file_get_contents('php://input'), true);
        return is_array($d) ? $d : [];
    }
    return $_POST;
}

function random_token(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

function b64url(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function b64url_decode(string $s): string
{
    return (string)base64_decode(strtr($s, '-_', '+/'));
}

/** Arquivo de log protegido: começa com <?php exit; ?> e usa extensão .php. */
function secure_log(string $name, string $line): void
{
    $dir = STORAGE_PATH . '/logs';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $file = $dir . '/' . $name . '.log.php';
    if (!is_file($file)) @file_put_contents($file, "<?php exit; ?>\n");
    @file_put_contents($file, '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n", FILE_APPEND | LOCK_EX);
}

function setup_error_handling(): void
{
    $dev = APP_ENV === 'development';
    error_reporting(E_ALL);
    ini_set('display_errors', $dev ? '1' : '0');
    ini_set('log_errors', '1');
    $dir = STORAGE_PATH . '/logs';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $file = $dir . '/php-errors.log.php';
    if (!is_file($file)) @file_put_contents($file, "<?php exit; ?>\n");
    @ini_set('error_log', $file);
    set_exception_handler(function (Throwable $e) {
        error_log('Exceção: ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
        if (APP_ENV === 'development') {
            http_response_code(500);
            echo '<pre>' . e($e) . '</pre>';
            exit;
        }
        abort(500);
    });
}

function paginate(int $total, int $perPage, int $page): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'per' => $perPage, 'total' => $total];
}

function pagination_html(array $p, array $extra = [], ?string $base = null): string
{
    if ($p['pages'] <= 1) return '';
    $base = $base ?? strtok($_SERVER['REQUEST_URI'], '?');
    $link = function (int $n) use ($base, $extra) {
        return e($base . '?' . http_build_query(array_merge($extra, ['p' => $n])));
    };
    $h = '<nav class="pagination" aria-label="Paginação">';
    if ($p['page'] > 1) $h .= '<a class="page-link" href="' . $link($p['page'] - 1) . '" aria-label="Anterior">‹</a>';
    $start = max(1, $p['page'] - 2);
    $end = min($p['pages'], $p['page'] + 2);
    if ($start > 1) $h .= '<a class="page-link" href="' . $link(1) . '">1</a>' . ($start > 2 ? '<span class="page-dots">…</span>' : '');
    for ($i = $start; $i <= $end; $i++) {
        $h .= '<a class="page-link' . ($i === $p['page'] ? ' active' : '') . '" href="' . $link($i) . '"' . ($i === $p['page'] ? ' aria-current="page"' : '') . '>' . $i . '</a>';
    }
    if ($end < $p['pages']) $h .= ($end < $p['pages'] - 1 ? '<span class="page-dots">…</span>' : '') . '<a class="page-link" href="' . $link($p['pages']) . '">' . $p['pages'] . '</a>';
    if ($p['page'] < $p['pages']) $h .= '<a class="page-link" href="' . $link($p['page'] + 1) . '" aria-label="Próxima">›</a>';
    return $h . '</nav>';
}

function valid_email(string $e): bool
{
    return mb_strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false;
}

function password_error(string $pw): ?string
{
    if (mb_strlen($pw) < 8) return 'A senha deve ter pelo menos 8 caracteres.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'A senha deve conter letras e números.';
    if (mb_strlen($pw) > 200) return 'Senha muito longa.';
    return null;
}

function hash_password(string $pw): string
{
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    try {
        return password_hash($pw, $algo);
    } catch (Throwable $e) {
        return password_hash($pw, PASSWORD_BCRYPT);
    }
}
