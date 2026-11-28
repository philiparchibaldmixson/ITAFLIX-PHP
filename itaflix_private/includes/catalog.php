<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

const VISIBLE_SQL = "(v.status = 'published' OR (v.status = 'scheduled' AND v.publish_at <= NOW()))";
const CARD_COLS = 'v.id, v.kind, v.title, v.slug, v.year, v.age_rating, v.poster, v.backdrop, v.rating_avg, v.rating_count, v.min_plan, v.duration_min, v.synopsis, v.featured, v.views, v.trailer_url, v.created_at';

function kids_sql(?array $profile): string
{
    return ($profile && !empty($profile['is_kids'])) ? " AND v.age_rating IN ('L','10')" : '';
}

function catalog_list(string $where = '1=1', array $params = [], string $order = 'v.created_at DESC', int $limit = 20, int $offset = 0, ?array $profile = null): array
{
    $sql = 'SELECT ' . CARD_COLS . ' FROM videos v WHERE ' . VISIBLE_SQL . kids_sql($profile) . " AND ($where) ORDER BY $order LIMIT $limit OFFSET $offset";
    return db_all($sql, $params);
}

function catalog_count(string $where = '1=1', array $params = [], ?array $profile = null): int
{
    return (int)db_val('SELECT COUNT(*) FROM videos v WHERE ' . VISIBLE_SQL . kids_sql($profile) . " AND ($where)", $params);
}

function favorite_ids(?array $profile): array
{
    if (!$profile) return [];
    return array_map('intval', array_column(db_all('SELECT video_id FROM favorites WHERE profile_id = ?', [$profile['id']]), 'video_id'));
}

function continue_watching(array $profile, int $limit = 20): array
{
    $sql = 'SELECT ' . CARD_COLS . ', h.position_sec, h.duration_sec, h.episode_id, h.updated_at AS watched_at,
            e.title AS ep_title, e.number AS ep_number, s.number AS season_number
            FROM watch_history h
            JOIN videos v ON v.id = h.video_id
            LEFT JOIN episodes e ON e.id = h.episode_id AND h.episode_id > 0
            LEFT JOIN seasons s ON s.id = e.season_id
            WHERE h.profile_id = ? AND h.completed = 0 AND h.position_sec > 5 AND ' . VISIBLE_SQL . kids_sql($profile) . '
            ORDER BY h.updated_at DESC LIMIT ' . (int)$limit;
    return db_all($sql, [$profile['id']]);
}

function my_list(array $profile, int $limit = 60, int $offset = 0): array
{
    $sql = 'SELECT ' . CARD_COLS . ' FROM favorites f JOIN videos v ON v.id = f.video_id WHERE f.profile_id = ? AND ' . VISIBLE_SQL . kids_sql($profile)
        . ' ORDER BY f.created_at DESC LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;
    return db_all($sql, [$profile['id']]);
}

function history_list(array $profile, int $limit = 40): array
{
    $sql = 'SELECT ' . CARD_COLS . ', h.position_sec, h.duration_sec, h.completed, h.updated_at AS watched_at
            FROM watch_history h JOIN videos v ON v.id = h.video_id
            WHERE h.profile_id = ? AND ' . VISIBLE_SQL . kids_sql($profile) . ' AND h.id IN (SELECT MAX(id) FROM watch_history WHERE profile_id = ? GROUP BY video_id)
            ORDER BY h.updated_at DESC LIMIT ' . (int)$limit;
    return db_all($sql, [$profile['id'], $profile['id']]);
}

function recommended(?array $profile, int $limit = 20): array
{
    if ($profile) {
        $cats = db_all('SELECT vc.category_id, COUNT(*) c FROM video_categories vc
            WHERE vc.video_id IN (SELECT video_id FROM watch_history WHERE profile_id = ? UNION SELECT video_id FROM favorites WHERE profile_id = ?)
            GROUP BY vc.category_id ORDER BY c DESC LIMIT 3', [$profile['id'], $profile['id']]);
        if ($cats) {
            $ids = array_map('intval', array_column($cats, 'category_id'));
            $where = 'v.id IN (SELECT video_id FROM video_categories WHERE category_id IN (' . db_in($ids) . '))'
                . ' AND v.id NOT IN (SELECT video_id FROM watch_history WHERE profile_id = ' . (int)$profile['id'] . ')';
            $list = catalog_list($where, $ids, 'v.rating_avg DESC, v.views DESC', $limit, 0, $profile);
            if (count($list) >= 4) return $list;
        }
    }
    return catalog_list('1=1', [], 'v.rating_avg DESC, v.views DESC', $limit, 0, $profile);
}

function hero_items(?array $profile): array
{
    $items = [];
    $rows = db_all('SELECT b.title AS banner_title, b.subtitle AS banner_subtitle, b.image AS banner_image, b.link_url, ' . CARD_COLS . '
        FROM banners b JOIN videos v ON v.id = b.video_id
        WHERE b.active = 1 AND ' . VISIBLE_SQL . kids_sql($profile) . ' ORDER BY b.sort_order, b.id LIMIT 6');
    foreach ($rows as $r) {
        $items[] = $r;
    }
    if (!$items) {
        $items = catalog_list('v.featured = 1', [], 'v.created_at DESC', 5, 0, $profile);
        if (!$items) $items = catalog_list('1=1', [], 'v.views DESC', 3, 0, $profile);
    }
    return $items;
}

function video_category_list(int $id): array
{
    return db_all('SELECT c.id, c.name, c.slug FROM categories c JOIN video_categories vc ON vc.category_id = c.id WHERE vc.video_id = ? ORDER BY c.sort_order', [$id]);
}

/** Carrega um título pelo slug. Quem tem permissão de catálogo vê rascunhos (pré-visualização). */
function get_video_by_slug(string $slug, ?array $profile = null): ?array
{
    $v = db_one('SELECT v.* FROM videos v WHERE v.slug = ?', [$slug]);
    if (!$v) return null;
    $visible = $v['status'] === 'published' || ($v['status'] === 'scheduled' && $v['publish_at'] && strtotime($v['publish_at']) <= time());
    if (!$visible && !can('videos')) return null;
    if ($profile && !empty($profile['is_kids']) && !in_array($v['age_rating'], ['L', '10'], true)) return null;
    return $v;
}

function similar_videos(array $video, ?array $profile, int $limit = 12): array
{
    $cats = array_map('intval', array_column(video_category_list((int)$video['id']), 'id'));
    if (!$cats) return catalog_list('v.id <> ?', [(int)$video['id']], 'v.views DESC', $limit, 0, $profile);
    $where = 'v.id <> ? AND v.id IN (SELECT video_id FROM video_categories WHERE category_id IN (' . db_in($cats) . '))';
    return catalog_list($where, array_merge([(int)$video['id']], $cats), 'v.rating_avg DESC, v.views DESC', $limit, 0, $profile);
}

function series_tree(int $videoId): array
{
    $seasons = db_all('SELECT * FROM seasons WHERE video_id = ? ORDER BY sort_order, number', [$videoId]);
    $eps = db_all('SELECT * FROM episodes WHERE video_id = ? ORDER BY sort_order, number', [$videoId]);
    foreach ($seasons as &$s) {
        $s['episodes'] = array_values(array_filter($eps, fn($e) => (int)$e['season_id'] === (int)$s['id']));
    }
    return $seasons;
}

function get_episode(int $id): ?array
{
    return db_one('SELECT e.*, s.number AS season_number, s.title AS season_title FROM episodes e JOIN seasons s ON s.id = e.season_id WHERE e.id = ?', [$id]);
}

function next_episode(array $ep): ?array
{
    $all = db_all('SELECT e.id, e.title, e.number, s.number AS season_number FROM episodes e JOIN seasons s ON s.id = e.season_id
        WHERE e.video_id = ? ORDER BY s.sort_order, s.number, e.sort_order, e.number', [$ep['video_id']]);
    foreach ($all as $i => $row) {
        if ((int)$row['id'] === (int)$ep['id']) return $all[$i + 1] ?? null;
    }
    return null;
}

function first_episode(int $videoId): ?array
{
    return db_one('SELECT e.* FROM episodes e JOIN seasons s ON s.id = e.season_id WHERE e.video_id = ? ORDER BY s.sort_order, s.number, e.sort_order, e.number LIMIT 1', [$videoId]);
}

function video_subtitles(int $videoId, int $episodeId = 0): array
{
    return db_all('SELECT id, lang, label FROM subtitles WHERE video_id = ? AND episode_id = ? ORDER BY id', [$videoId, $episodeId]);
}

function like_escape(string $s): string
{
    return addcslashes($s, '%_\\');
}

/** Filtros de busca: q, cat, year, age, min_rating, kind, sort. */
function search_where(array $f): array
{
    $w = ['1=1'];
    $p = [];
    if (($f['q'] ?? '') !== '') {
        $like = '%' . like_escape($f['q']) . '%';
        $w[] = '(v.title LIKE ? OR v.cast_list LIKE ? OR v.tags LIKE ? OR v.director LIKE ? OR v.synopsis LIKE ?)';
        array_push($p, $like, $like, $like, $like, $like);
    }
    if (!empty($f['cat'])) {
        $w[] = 'v.id IN (SELECT video_id FROM video_categories WHERE category_id = ?)';
        $p[] = (int)$f['cat'];
    }
    if (!empty($f['year'])) {
        $w[] = 'v.year = ?';
        $p[] = (int)$f['year'];
    }
    if (!empty($f['age']) && in_array($f['age'], ['L', '10', '12', '14', '16', '18'], true)) {
        $order = ['L' => 0, '10' => 1, '12' => 2, '14' => 3, '16' => 4, '18' => 5];
        $allowed = array_keys(array_filter($order, fn($o) => $o <= $order[$f['age']]));
        $w[] = 'v.age_rating IN (' . db_in($allowed) . ')';
        $p = array_merge($p, $allowed);
    }
    if (!empty($f['min_rating'])) {
        $w[] = 'v.rating_avg >= ?';
        $p[] = (float)$f['min_rating'];
    }
    if (!empty($f['kind']) && in_array($f['kind'], ['movie', 'series'], true)) {
        $w[] = 'v.kind = ?';
        $p[] = $f['kind'];
    }
    return [implode(' AND ', $w), $p];
}

function sort_sql(string $sort): string
{
    return [
        'recentes' => 'v.created_at DESC',
        'populares' => 'v.views DESC, v.created_at DESC',
        'nota' => 'v.rating_avg DESC, v.rating_count DESC',
        'ano' => 'v.year DESC, v.created_at DESC',
        'titulo' => 'v.title ASC',
    ][$sort] ?? 'v.created_at DESC';
}

function video_link(array $v): string
{
    return $v['kind'] === 'series' ? url('serie', ['slug' => $v['slug']]) : url('detalhes', ['slug' => $v['slug']]);
}

function refresh_rating(int $videoId): void
{
    db_exec('UPDATE videos SET rating_avg = COALESCE((SELECT AVG(stars) FROM ratings WHERE video_id = ?), 0), rating_count = (SELECT COUNT(*) FROM ratings WHERE video_id = ?) WHERE id = ?',
        [$videoId, $videoId, $videoId]);
}
