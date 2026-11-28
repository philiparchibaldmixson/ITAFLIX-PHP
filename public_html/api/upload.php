<?php
/**
 * Upload de vídeo em partes (chunked) — ações: init, chunk, status, finish, abort.
 * Os arquivos ficam SEMPRE fora do public_html (STORAGE_PATH).
 */
define('ITAFLIX_NO_CRON', true);
define('ITAFLIX_NO_GZIP', true);
require __DIR__ . '/../boot.php';

const UP_CHUNK_SIZE = 1572864;          // 1,5 MB
const UP_MAX_CHUNK_BYTES = 2097152;     // 2 MB
const UP_MAX_SIZE = 4294967296;         // 4 GB
const UP_MAX_CHUNKS = 5000;
const UP_EXTS = ['mp4', 'webm'];
const UP_MIMES = [
    'mp4' => ['video/mp4', 'video/x-m4v', 'video/quicktime'],
    'webm' => ['video/webm', 'video/x-matroska'],
];

if (!is_post()) json_out(['ok' => false, 'error' => 'Método não permitido.'], 405);
$user = require_admin('upload');

// post_max_size estourado: o PHP descarta $_POST e $_FILES silenciosamente.
if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/') === 0) {
    json_out(['ok' => false, 'error' => 'O pedaço enviado excede o limite do servidor (post_max_size).'], 413);
}
csrf_check();
session_write_close(); // não trava outras requisições do admin durante o envio

@set_time_limit(0);
@ignore_user_abort(true);

$in = $_POST;
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0) {
    $json = json_decode((string)file_get_contents('php://input'), true);
    $in = is_array($json) ? $json : [];
}
$action = is_string($in['action'] ?? null) ? $in['action'] : '';

function up_fail(string $msg, int $code = 400): never
{
    json_out(['ok' => false, 'error' => $msg], $code);
}

function up_int($v): ?int
{
    if (is_int($v)) return $v >= 0 ? $v : null;
    if (is_string($v) && ctype_digit($v) && strlen($v) < 12) return (int)$v;
    return null;
}

/** Valida o id e o dono do upload; devolve [pasta, meta]. */
function up_load($id, int $uid): array
{
    if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/', $id)) up_fail('Identificador de upload inválido.');
    $dir = STORAGE_PATH . '/chunks/' . $id;
    $metaFile = $dir . '/meta.json';
    if (!is_dir($dir) || !is_file($metaFile)) up_fail('Upload não encontrado ou expirado. Inicie novamente.', 404);
    $meta = json_decode((string)file_get_contents($metaFile), true);
    if (!is_array($meta) || (int)($meta['uid'] ?? 0) !== $uid) up_fail('Upload não encontrado.', 404);
    return [$dir, $meta];
}

function up_expected_size(array $meta, int $index): int
{
    $total = (int)$meta['total'];
    return $index < $total - 1 ? UP_CHUNK_SIZE : (int)$meta['size'] - UP_CHUNK_SIZE * ($total - 1);
}

function up_rmdir(string $dir): void
{
    foreach (scandir($dir) ?: [] as $f) {
        if ($f !== '.' && $f !== '..' && is_file($dir . '/' . $f)) @unlink($dir . '/' . $f);
    }
    @rmdir($dir);
}

/** Índices das partes presentes e com o tamanho esperado. */
function up_received(string $dir, array $meta): array
{
    $ok = [];
    for ($i = 0, $n = (int)$meta['total']; $i < $n; $i++) {
        $f = $dir . '/part_' . $i;
        if (is_file($f) && filesize($f) === up_expected_size($meta, $i)) $ok[] = $i;
    }
    return $ok;
}

$uid = (int)$user['id'];

switch ($action) {
    case 'init': {
        $name = is_string($in['filename'] ?? null) ? $in['filename'] : '';
        $size = up_int($in['size'] ?? null);
        $total = up_int($in['total_chunks'] ?? null);
        if (($in['kind'] ?? 'video') !== 'video') up_fail('Tipo de arquivo inválido.');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, UP_EXTS, true)) up_fail('Formato não suportado. Envie um arquivo .mp4 ou .webm.');
        if (!$size || $size > UP_MAX_SIZE) up_fail('O arquivo deve ter entre 1 byte e 4 GB.');
        if (!$total || $total > UP_MAX_CHUNKS || $total !== (int)ceil($size / UP_CHUNK_SIZE)) up_fail('Quantidade de partes inválida.');
        $free = @disk_free_space(STORAGE_PATH);
        if ($free !== false && $free < $size * 2 + 50 * 1048576) up_fail('Espaço em disco insuficiente no servidor para este arquivo.', 507);

        $base = STORAGE_PATH . '/chunks';
        if (!is_dir($base) && !@mkdir($base, 0755, true)) up_fail('Não foi possível criar a pasta de envio no servidor.', 500);
        $id = bin2hex(random_bytes(16));
        $dir = $base . '/' . $id;
        if (!@mkdir($dir, 0755)) up_fail('Não foi possível criar a pasta de envio no servidor.', 500);
        $meta = ['uid' => $uid, 'size' => $size, 'total' => $total, 'ext' => $ext, 'created' => time()];
        if (file_put_contents($dir . '/meta.json', json_encode($meta)) === false) {
            up_rmdir($dir);
            up_fail('Não foi possível gravar o envio no servidor.', 500);
        }
        json_out(['ok' => true, 'upload_id' => $id, 'chunk_size' => UP_CHUNK_SIZE]);
    }

    case 'chunk': {
        [$dir, $meta] = up_load($in['upload_id'] ?? null, $uid);
        $index = up_int($in['index'] ?? null);
        if ($index === null || $index >= (int)$meta['total']) up_fail('Índice de parte inválido.');
        $f = $_FILES['chunk'] ?? null;
        if (!$f || is_array($f['error'])) up_fail('Parte não recebida.');
        if ($f['error'] !== UPLOAD_ERR_OK) up_fail(upload_error_message((int)$f['error']), 400);
        if ($f['size'] > UP_MAX_CHUNK_BYTES) up_fail('Parte maior que o permitido.', 413);
        if ($f['size'] !== up_expected_size($meta, $index)) up_fail('Tamanho da parte inesperado. Recarregue e tente novamente.');
        if (!is_uploaded_file($f['tmp_name'])) up_fail('Upload inválido.');
        $tmp = $dir . '/tmp_' . $index . '_' . bin2hex(random_bytes(4));
        if (!@move_uploaded_file($f['tmp_name'], $tmp)) up_fail('Falha ao gravar a parte no servidor.', 500);
        if (!@rename($tmp, $dir . '/part_' . $index)) {
            @unlink($tmp);
            up_fail('Falha ao gravar a parte no servidor.', 500);
        }
        json_out(['ok' => true, 'index' => $index]);
    }

    case 'status': {
        [$dir, $meta] = up_load($in['upload_id'] ?? null, $uid);
        json_out(['ok' => true, 'received' => up_received($dir, $meta), 'total' => (int)$meta['total'], 'size' => (int)$meta['size'], 'chunk_size' => UP_CHUNK_SIZE]);
    }

    case 'finish': {
        [$dir, $meta] = up_load($in['upload_id'] ?? null, $uid);
        $total = (int)$meta['total'];
        $ext = (string)$meta['ext'];
        if (!in_array($ext, UP_EXTS, true)) up_fail('Upload inválido.');
        if (count(up_received($dir, $meta)) !== $total) up_fail('Ainda faltam partes. Retome o envio.', 409);

        $lock = fopen($dir . '/.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) up_fail('Este arquivo já está sendo finalizado.', 409);

        $assembled = $dir . '/assembled.tmp';
        $final = null;
        try {
            $out = fopen($assembled, 'wb');
            if (!$out) throw new RuntimeException('Não foi possível criar o arquivo final.');
            for ($i = 0; $i < $total; $i++) {
                $src = fopen($dir . '/part_' . $i, 'rb');
                if (!$src) throw new RuntimeException('Falha ao ler uma das partes.');
                $ok = stream_copy_to_stream($src, $out) !== false;
                fclose($src);
                if (!$ok) throw new RuntimeException('Falha ao montar o arquivo (disco cheio?).');
            }
            if (!fflush($out) || !fclose($out)) throw new RuntimeException('Falha ao montar o arquivo (disco cheio?).');
            clearstatcache(true, $assembled);
            $bytes = filesize($assembled);
            if ($bytes !== (int)$meta['size']) throw new RuntimeException('O tamanho do arquivo não confere. Envie novamente.');

            $head = (string)file_get_contents($assembled, false, null, 0, 16);
            $sigOk = $ext === 'mp4' ? substr($head, 4, 4) === 'ftyp' : substr($head, 0, 4) === "\x1A\x45\xDF\xA3";
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($assembled);
            if (!$sigOk || !in_array($mime, UP_MIMES[$ext], true)) throw new RuntimeException('O arquivo não é um vídeo ' . strtoupper($ext) . ' válido.');

            $vdir = STORAGE_PATH . '/videos';
            if (!is_dir($vdir) && !@mkdir($vdir, 0755, true)) throw new RuntimeException('Pasta de vídeos indisponível no servidor.');
            $name = bin2hex(random_bytes(16)) . '.' . $ext;
            $final = $vdir . '/' . $name;
            if (!@rename($assembled, $final)) {
                if (!@copy($assembled, $final)) throw new RuntimeException('Não foi possível salvar o vídeo no servidor.');
                @unlink($assembled);
            }
            @chmod($final, 0644);
        } catch (Throwable $e) {
            if (isset($out) && is_resource($out)) fclose($out);
            @unlink($assembled);
            if ($final && is_file($final)) @unlink($final); // não deixa arquivo parcial
            flock($lock, LOCK_UN);
            fclose($lock);
            up_fail($e->getMessage(), 422);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
        up_rmdir($dir);
        activity_log('upload.video', 'upload', null, $name . ' (' . $bytes . ' bytes)');
        json_out(['ok' => true, 'file' => $name, 'size' => $bytes]);
    }

    case 'abort': {
        [$dir] = up_load($in['upload_id'] ?? null, $uid);
        up_rmdir($dir);
        json_out(['ok' => true]);
    }

    default:
        up_fail('Ação inválida.');
}
