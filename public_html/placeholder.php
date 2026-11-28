<?php
// Gera capas SVG (gradiente + título) quando um título não tem imagem enviada.
$title = mb_substr((string)($_GET['t'] ?? 'ITAFLIX'), 0, 60);
$kindParam = $_GET['k'] ?? 'poster';
$kind = $kindParam === 'poster' ? 'poster' : 'wide';
$showTitle = $kindParam !== 'backdrop'; // fundos de herói/título não repetem o nome
$palettes = [
    ['#e50914', '#7a0a35'], ['#7c3aed', '#1e1b4b'], ['#0ea5e9', '#1e3a8a'], ['#10b981', '#064e3b'],
    ['#f59e0b', '#7c2d12'], ['#ec4899', '#4c1d95'], ['#6366f1', '#0f172a'], ['#f43f5e', '#4a044e'],
    ['#14b8a6', '#134e4a'], ['#f97316', '#450a0a'],
];
$h = crc32($title);
[$c1, $c2] = $palettes[$h % count($palettes)];
[$w, $hh] = $kind === 'poster' ? [400, 600] : [1280, 720];
$words = preg_split('/\s+/', trim($title)) ?: [];
$lines = [];
$cur = '';
$max = $kind === 'poster' ? 12 : 26;
foreach ($words as $wd) {
    if (mb_strlen($cur . ' ' . $wd) > $max && $cur !== '') {
        $lines[] = $cur;
        $cur = $wd;
    } else {
        $cur = trim($cur . ' ' . $wd);
    }
}
if ($cur !== '') $lines[] = $cur;
$lines = array_slice($lines, 0, 4);
$fs = $kind === 'poster' ? 46 : 84;
$y0 = ($hh / 2) - (count($lines) - 1) * $fs * 0.6;
$esc = fn($s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
echo '<?xml version="1.0" encoding="UTF-8"?>';
?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 <?= $w ?> <?= $hh ?>" width="<?= $w ?>" height="<?= $hh ?>" role="img" aria-label="<?= $esc($title) ?>">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="<?= $c1 ?>"/><stop offset="1" stop-color="<?= $c2 ?>"/></linearGradient>
    <radialGradient id="r" cx="0.2" cy="0.1" r="0.9"><stop offset="0" stop-color="#fff" stop-opacity=".28"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient>
    <linearGradient id="s" x1="0" y1="0" x2="0" y2="1"><stop offset=".45" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#000" stop-opacity=".6"/></linearGradient>
  </defs>
  <rect width="<?= $w ?>" height="<?= $hh ?>" fill="url(#g)"/>
  <rect width="<?= $w ?>" height="<?= $hh ?>" fill="url(#r)"/>
  <circle cx="<?= $w * 0.85 ?>" cy="<?= $hh * 0.18 ?>" r="<?= $hh * 0.28 ?>" fill="#fff" opacity=".07"/>
  <circle cx="<?= $w * 0.1 ?>" cy="<?= $hh * 0.9 ?>" r="<?= $hh * 0.22 ?>" fill="#000" opacity=".12"/>
  <rect width="<?= $w ?>" height="<?= $hh ?>" fill="url(#s)"/>
  <g font-family="Poppins, Inter, Arial, sans-serif" font-weight="800" fill="#fff" text-anchor="middle">
    <?php if ($showTitle): foreach ($lines as $i => $ln): ?>
    <text x="<?= $w / 2 ?>" y="<?= $y0 + $i * $fs * 1.2 ?>" font-size="<?= $fs ?>"><?= $esc(mb_strtoupper($ln)) ?></text>
    <?php endforeach; endif; ?>
  </g>
  <text x="<?= $w / 2 ?>" y="<?= $hh - ($kind === 'poster' ? 28 : 40) ?>" text-anchor="middle" font-family="Impact, 'Bebas Neue', Arial, sans-serif" font-size="<?= $kind === 'poster' ? 20 : 30 ?>" letter-spacing="6" fill="#fff" opacity=".7">ITAFLIX</text>
</svg>
