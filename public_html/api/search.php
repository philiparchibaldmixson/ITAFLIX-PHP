<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
// Autocomplete da busca (GET). Respeita o perfil infantil.
header('Cache-Control: no-store');
$q = get_str('q', 60);
if (mb_strlen($q) < 2) json_out(['ok' => true, 'items' => []]);
rate_limit_or_abort('search', 120, 60);
$profile = current_user() ? current_profile() : null;
[$w, $params] = search_where(['q' => $q]);
$rows = catalog_list($w, $params, 'v.views DESC', 6, 0, $profile);
$items = array_map(fn($v) => [
    'title' => $v['title'], 'year' => $v['year'], 'kind' => $v['kind'], 'age' => age_short($v['age_rating']),
    'url' => video_link($v), 'poster' => img_url($v['poster'], $v['title'], 'poster'),
], $rows);
json_out(['ok' => true, 'items' => $items, 'all' => url('busca', ['q' => $q])]);
