<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

const IMAGE_MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const IMAGE_PRESETS = [
    'poster' => ['w' => 600, 'h' => 900, 'mode' => 'cover'],
    'backdrop' => ['w' => 1920, 'h' => 1080, 'mode' => 'cover'],
    'banner' => ['w' => 1920, 'h' => 800, 'mode' => 'cover'],
    'thumb' => ['w' => 640, 'h' => 360, 'mode' => 'cover'],
    'logo' => ['w' => 400, 'h' => 120, 'mode' => 'contain', 'format' => 'png'],
    'favicon' => ['w' => 128, 'h' => 128, 'mode' => 'contain', 'format' => 'png'],
];

function upload_error_message(int $code): string
{
    return [
        UPLOAD_ERR_INI_SIZE => 'O arquivo excede o limite do servidor (upload_max_filesize).',
        UPLOAD_ERR_FORM_SIZE => 'O arquivo Ã© grande demais.',
        UPLOAD_ERR_PARTIAL => 'O envio foi interrompido. Tente novamente.',
        UPLOAD_ERR_NO_TMP_DIR => 'Pasta temporÃ¡ria ausente no servidor.',
        UPLOAD_ERR_CANT_WRITE => 'Falha ao gravar o arquivo no servidor.',
    ][$code] ?? 'Falha no envio do arquivo.';
}

/**
 * Recebe uma imagem de $_FILES[$field], valida (MIME real + getimagesize) e a RECRIA via GD.
 * Devolve o nome do arquivo salvo em uploads/images ou null se nada foi enviado.
 */
function handle_image_upload(string $field, string $preset = 'poster'): ?string
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if (is_array($f['error']) || $f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException(upload_error_message((int)$f['error']));
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Upload invÃ¡lido.');
    if ($f['size'] > 8 * 1024 * 1024) throw new RuntimeException('A imagem deve ter no mÃ¡ximo 8 MB.');
    return save_image_file($f['tmp_name'], $preset);
}

function save_image_file(string $tmp, string $preset = 'poster'): string
{
    if (!function_exists('imagecreatefromstring')) throw new RuntimeException('A extensÃ£o GD nÃ£o estÃ¡ ativa no servidor.');
    $opts = IMAGE_PRESETS[$preset] ?? IMAGE_PRESETS['poster'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!isset(IMAGE_MIMES[$mime])) throw new RuntimeException('Formato invÃ¡lido. Use JPG, PNG ou WebP.');
    $info = @getimagesize($tmp);
    if (!$info || $info[0] < 16 || $info[1] < 16 || $info[0] * $info[1] > 40000000) throw new RuntimeException('Imagem invÃ¡lida ou grande demais.');
    $src = @imagecreatefromstring((string)file_get_contents($tmp));
    if (!$src) throw new RuntimeException('NÃ£o foi possÃ­vel processar a imagem.');

    $sw = imagesx($src);
    $sh = imagesy($src);
    $tw = $opts['w'];
    $th = $opts['h'];
    $format = $opts['format'] ?? (function_exists('imagewebp') ? 'webp' : 'jpg');

    if ($opts['mode'] === 'cover') {
        $ratio = $tw / $th;
        if ($sw / $sh > $ratio) {
            $ch = $sh;
            $cw = (int)round($sh * $ratio);
        } else {
            $cw = $sw;
            $ch = (int)round($sw / $ratio);
        }
        $sx = intdiv($sw - $cw, 2);
        $sy = intdiv($sh - $ch, 2);
        $ow = min($tw, $cw);
        $oh = max(1, (int)round($ow / $ratio));
    } else {
        $scale = min($tw / $sw, $th / $sh, 1);
        $cw = $sw;
        $ch = $sh;
        $sx = $sy = 0;
        $ow = max(1, (int)round($sw * $scale));
        $oh = max(1, (int)round($sh * $scale));
    }
    $dst = imagecreatetruecolor($ow, $oh);
    if ($format === 'png' || $format === 'webp') {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    } else {
        imagefill($dst, 0, 0, imagecolorallocate($dst, 0, 0, 0));
    }
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $ow, $oh, $cw, $ch);

    $dir = PUBLIC_PATH . '/uploads/images';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(16)) . '.' . $format;
    $path = $dir . '/' . $name;
    $ok = match ($format) {
        'png' => imagepng($dst, $path, 7),
        'webp' => imagewebp($dst, $path, 82),
        default => imagejpeg($dst, $path, 85),
    };
    if (!$ok) throw new RuntimeException('NÃ£o foi possÃ­vel salvar a imagem (verifique permissÃµes de uploads/images).');
    @chmod($path, 0644);
    return $name;
}

function delete_image(?string $name): void
{
    if ($name && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name)) {
        $p = PUBLIC_PATH . '/uploads/images/' . $name;
        if (is_file($p)) @unlink($p);
    }
}
