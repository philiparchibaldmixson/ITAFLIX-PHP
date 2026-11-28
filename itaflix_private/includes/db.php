<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!defined('DB_NAME')) throw new RuntimeException('Banco não configurado');
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . (defined('DB_PORT') ? DB_PORT : 3306) . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET NAMES utf8mb4, time_zone = '-03:00'");
    return $pdo;
}

function db_run(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $i = 1;
    foreach ($params as $k => $v) {
        $name = is_int($k) ? $i++ : $k;
        if (is_int($v)) $st->bindValue($name, $v, PDO::PARAM_INT);
        elseif (is_bool($v)) $st->bindValue($name, $v ? 1 : 0, PDO::PARAM_INT);
        elseif ($v === null) $st->bindValue($name, null, PDO::PARAM_NULL);
        else $st->bindValue($name, (string)$v);
    }
    $st->execute();
    return $st;
}

function db_all(string $sql, array $params = []): array
{
    return db_run($sql, $params)->fetchAll();
}

function db_one(string $sql, array $params = []): ?array
{
    $r = db_run($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function db_val(string $sql, array $params = [])
{
    $r = db_run($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}

/** Executa INSERT/UPDATE/DELETE e devolve o nº de linhas afetadas. */
function db_exec(string $sql, array $params = []): int
{
    return db_run($sql, $params)->rowCount();
}

function db_insert(string $sql, array $params = []): int
{
    db_run($sql, $params);
    return (int)db()->lastInsertId();
}

/** Lista de IDs para cláusula IN (?,?,?) — nunca interpolar valores crus. */
function db_in(array $ids): string
{
    return implode(',', array_fill(0, max(1, count($ids)), '?'));
}
