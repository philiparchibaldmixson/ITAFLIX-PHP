<?php
/** Reordenação por arrastar e soltar: POST JSON {type, parent, ids[]}. */
define('ITAFLIX_NO_CRON', true);
define('ITAFLIX_NO_GZIP', true);
require __DIR__ . '/../boot.php';

if (!is_post()) json_out(['ok' => false, 'error' => 'Método não permitido.'], 405);

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) $in = $_POST;
$type = is_string($in['type'] ?? null) ? $in['type'] : '';

// tipo => [permissão, tabela, coluna do pai (null = sem pai)]
$types = [
    'seasons' => ['videos', 'seasons', 'video_id'],
    'episodes' => ['videos', 'episodes', 'season_id'],
    'banners' => ['banners', 'banners', null],
    'categories' => ['catalog', 'categories', null],
];
if (!isset($types[$type])) json_out(['ok' => false, 'error' => 'Tipo inválido.'], 422);
[$perm, $table, $parentCol] = $types[$type];

require_admin($perm);
csrf_check();

$rawIds = $in['ids'] ?? null;
if (!is_array($rawIds) || !$rawIds || count($rawIds) > 1000) json_out(['ok' => false, 'error' => 'Lista de itens inválida.'], 422);
$ids = [];
foreach ($rawIds as $v) {
    if (!(is_int($v) || (is_string($v) && ctype_digit($v))) || (int)$v < 1) json_out(['ok' => false, 'error' => 'Lista de itens inválida.'], 422);
    $ids[] = (int)$v;
}
$ids = array_values(array_unique($ids));

$params = $ids;
$where = 'id IN (' . db_in($ids) . ')';
if ($parentCol) {
    $parent = (int)($in['parent'] ?? 0);
    if ($parent < 1) json_out(['ok' => false, 'error' => 'Item pai inválido.'], 422);
    $where .= " AND `$parentCol` = ?";
    $params[] = $parent;
}
if ((int)db_val("SELECT COUNT(*) FROM `$table` WHERE $where", $params) !== count($ids)) {
    json_out(['ok' => false, 'error' => 'Itens não pertencem a este grupo.'], 422);
}

$pdo = db();
$pdo->beginTransaction();
try {
    foreach ($ids as $pos => $id) {
        db_exec("UPDATE `$table` SET sort_order = ? WHERE id = ?", [$pos + 1, $id]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('admin-reorder: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Não foi possível salvar a ordem.'], 500);
}
json_out(['ok' => true]);
