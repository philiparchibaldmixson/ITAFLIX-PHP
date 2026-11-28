<?php
define('ITAFLIX_NO_CRON', true);
define('ITAFLIX_NO_SESSION', true);
require __DIR__ . '/boot.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
$b = base_url();
$urls = [[$b . '/', null, 'daily', '1.0'], [$b . '/planos.php', null, 'monthly', '0.5'], [$b . '/faq.php', null, 'monthly', '0.3'], [$b . '/contato.php', null, 'yearly', '0.2']];
foreach (db_all('SELECT slug FROM categories ORDER BY sort_order') as $c) $urls[] = [$b . '/categoria.php?slug=' . rawurlencode($c['slug']), null, 'weekly', '0.6'];
foreach (db_all('SELECT v.slug, v.kind, v.updated_at FROM videos v WHERE ' . VISIBLE_SQL . ' ORDER BY v.id DESC LIMIT 5000') as $v) {
    $urls[] = [$b . '/' . ($v['kind'] === 'series' ? 'serie' : 'detalhes') . '.php?slug=' . rawurlencode($v['slug']), $v['updated_at'], 'weekly', '0.8'];
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$loc, $mod, $freq, $prio]) {
    echo '  <url><loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc>' . ($mod ? '<lastmod>' . date('c', strtotime($mod)) . '</lastmod>' : '') . "<changefreq>$freq</changefreq><priority>$prio</priority></url>\n";
}
echo '</urlset>';
