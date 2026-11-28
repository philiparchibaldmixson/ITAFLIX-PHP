<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

const PLAN_NAMES = [0 => 'Grátis', 1 => 'Básico', 2 => 'Premium'];

/** Nível de plano efetivo do usuário (equipe interna enxerga tudo). */
function user_plan_level(?array $u): int
{
    if (!$u) return 0;
    if (($u['role_level'] ?? 0) >= 1) return 2;
    return (int)($u['plan_level'] ?? 0);
}

function can_watch(array $video, ?array $u): bool
{
    return user_plan_level($u) >= (int)$video['min_plan'];
}

function client_net_key(): string
{
    $ip = client_ip();
    if (strpos($ip, ':') !== false) {
        $bin = inet_pton($ip);
        return $bin ? bin2hex(substr($bin, 0, 6)) : $ip; // /48
    }
    $p = explode('.', $ip);
    return $p[0] . '.' . $p[1] . '.' . ($p[2] ?? '0'); // /24 (tolera troca de IP em redes móveis)
}

/** Token HMAC temporário: kind|id|uid|rede|expiração. */
function make_stream_token(string $kind, int $id, int $ttl = 14400): string
{
    $uid = (int)($_SESSION['uid'] ?? 0);
    $payload = $kind . '|' . $id . '|' . $uid . '|' . client_net_key() . '|' . (time() + $ttl);
    $sig = hash_hmac('sha256', $payload, APP_KEY);
    return b64url($payload) . '.' . $sig;
}

/** Devolve [kind, id] se o token for válido para o usuário/rede atual. */
function verify_stream_token(string $token): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 2) return null;
    $payload = b64url_decode($parts[0]);
    if (!hash_equals(hash_hmac('sha256', $payload, APP_KEY), $parts[1])) return null;
    $f = explode('|', $payload);
    if (count($f) !== 5) return null;
    [$kind, $id, $uid, $net, $exp] = $f;
    if ((int)$exp < time()) return null;
    if ((int)$uid !== (int)($_SESSION['uid'] ?? 0)) return null;
    if ($net !== client_net_key()) return null;
    return [$kind, (int)$id];
}

/**
 * Classifica a fonte de vídeo e devolve ['mode' => 'native|hls|iframe', 'src' => url].
 * Fontes enviadas passam por stream.php (token temporário).
 */
function resolve_source(string $type, ?string $value, string $kind, int $id): ?array
{
    $value = trim((string)$value);
    if ($value === '') return null;
    if ($type === 'file') {
        return ['mode' => 'native', 'src' => base_path() . '/stream.php?t=' . rawurlencode(make_stream_token($kind, $id))];
    }
    if ($type === 'embed') {
        if (preg_match('#<iframe[^>]+src=["\']([^"\']+)["\']#i', $value, $m)) $value = html_entity_decode($m[1]);
        return preg_match('#^https://#i', $value) ? ['mode' => 'iframe', 'src' => $value] : null;
    }
    if (!preg_match('#^https?://#i', $value)) return null;
    if (preg_match('#(?:youtube\.com/watch\?(?:.*&)?v=|youtu\.be/|youtube\.com/embed/|youtube\.com/shorts/)([\w-]{11})#i', $value, $m)) {
        return ['mode' => 'iframe', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0&modestbranding=1'];
    }
    if (preg_match('#vimeo\.com/(?:video/)?(\d+)#i', $value, $m)) {
        return ['mode' => 'iframe', 'src' => 'https://player.vimeo.com/video/' . $m[1]];
    }
    if (preg_match('#drive\.google\.com/file/d/([\w-]+)#i', $value, $m) || preg_match('#drive\.google\.com/open\?id=([\w-]+)#i', $value, $m)) {
        return ['mode' => 'iframe', 'src' => 'https://drive.google.com/file/d/' . $m[1] . '/preview'];
    }
    if (preg_match('#(iframe\.mediadelivery\.net|cloudflarestream\.com|/embed/)#i', $value)) {
        return ['mode' => 'iframe', 'src' => $value];
    }
    $path = parse_url($value, PHP_URL_PATH) ?: '';
    if (preg_match('/\.m3u8$/i', $path)) return ['mode' => 'hls', 'src' => $value];
    return ['mode' => 'native', 'src' => $value];
}

function youtube_embed(?string $url): ?string
{
    if (!$url) return null;
    $r = resolve_source('external', $url, 'video', 0);
    return $r && $r['mode'] === 'iframe' ? $r['src'] : null;
}

function video_file_path(string $name): ?string
{
    if (!preg_match('/^[a-f0-9]{32}\.(mp4|webm)$/', $name)) return null;
    $p = STORAGE_PATH . '/videos/' . $name;
    return is_file($p) ? $p : null;
}
