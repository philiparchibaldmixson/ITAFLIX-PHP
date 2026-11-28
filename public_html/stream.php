<?php
// Entrega de vídeos (e legendas) guardados FORA do public_html, com suporte a HTTP Range.
define('ITAFLIX_NO_GZIP', true);
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/boot.php';

$info = verify_stream_token((string)($_GET['t'] ?? ''));
if (!$info) abort(403, 'Link de vídeo inválido ou expirado. Recarregue a página.');
[$kind, $id] = $info;

// Proteção contra hotlinking: se houver Referer, ele precisa ser do próprio site.
$ref = $_SERVER['HTTP_REFERER'] ?? '';
if ($ref !== '') {
    $rh = parse_url($ref, PHP_URL_HOST);
    $mine = explode(':', $_SERVER['HTTP_HOST'] ?? '')[0];
    if ($rh && strcasecmp($rh, $mine) !== 0) abort(403, 'Acesso não permitido.');
}

$user = current_user();
$file = null;
$mime = 'video/mp4';

if ($kind === 'sub') {
    $s = db_one('SELECT s.file, s.video_id FROM subtitles s WHERE s.id = ?', [$id]);
    if (!$s || !preg_match('/^[a-f0-9]{24}\.vtt$/', $s['file'])) abort(404);
    $video = db_one('SELECT * FROM videos v WHERE v.id = ? AND ' . VISIBLE_SQL, [$s['video_id']]);
    if (!$video || !can_watch($video, $user)) abort(403);
    $file = STORAGE_PATH . '/subtitles/' . $s['file'];
    $mime = 'text/vtt; charset=utf-8';
} else {
    if ($kind === 'episode') {
        $row = db_one('SELECT e.source_type, e.source_value, e.video_id FROM episodes e WHERE e.id = ?', [$id]);
        $videoId = $row['video_id'] ?? 0;
    } else {
        $row = db_one('SELECT source_type, source_value FROM videos WHERE id = ?', [$id]);
        $videoId = $id;
    }
    if (!$row || $row['source_type'] !== 'file') abort(404);
    $video = db_one('SELECT * FROM videos v WHERE v.id = ? AND ' . VISIBLE_SQL, [$videoId]);
    if (!$video && can('videos')) $video = db_one('SELECT * FROM videos WHERE id = ?', [$videoId]);
    if (!$video || !can_watch($video, $user)) abort(403, 'Seu plano não inclui este conteúdo.');
    $file = video_file_path((string)$row['source_value']);
    $mime = str_ends_with((string)$row['source_value'], '.webm') ? 'video/webm' : 'video/mp4';
}
if (!$file || !is_file($file)) abort(404);

// Libera o lock da sessão para permitir requisições paralelas (seek).
session_write_close();

$size = filesize($file);
$mtime = filemtime($file);
$etag = '"' . md5($file . $size . $mtime) . '"';
$start = 0;
$end = $size - 1;
$status = 200;

while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=3600');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline');

if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag && !isset($_SERVER['HTTP_RANGE'])) {
    http_response_code(304);
    exit;
}

if (isset($_SERVER['HTTP_RANGE'])) {
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim(explode(',', $_SERVER['HTTP_RANGE'])[0]), $m) || ($m[1] === '' && $m[2] === '')) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    if ($m[1] === '') { // últimos N bytes
        $start = max(0, $size - (int)$m[2]);
    } else {
        $start = (int)$m[1];
        if ($m[2] !== '') $end = min((int)$m[2], $size - 1);
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    $status = 206;
    header("Content-Range: bytes $start-$end/$size");
}
$length = $end - $start + 1;
http_response_code($status);
header('Content-Length: ' . $length);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;

@set_time_limit(0);
ignore_user_abort(false);
$fp = fopen($file, 'rb');
if (!$fp) abort(500);
fseek($fp, $start);
$left = $length;
while ($left > 0 && !feof($fp)) {
    $buf = fread($fp, (int)min(262144, $left));
    if ($buf === false || $buf === '') break;
    echo $buf;
    $left -= strlen($buf);
    flush();
    if (connection_aborted()) break;
}
fclose($fp);
