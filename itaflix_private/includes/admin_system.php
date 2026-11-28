<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

/**
 * Helpers compartilhados pelas páginas "sistema" do admin
 * (usuários, planos, cupons, pagamentos, moderação, configurações, diagnóstico, logs, backup).
 * Incluído a partir de cada página com: require PRIVATE_PATH . '/includes/admin_system.php';
 */

const SYS_PER_PAGE = 20;

// ---------- CSV ----------

/** Neutraliza injeção de fórmulas em planilhas (=, +, -, @, TAB, CR no início). */
function sys_csv_cell($v): string
{
    if (is_int($v) || is_float($v)) return (string)$v;
    $s = (string)$v;
    if ($s !== '' && strpbrk($s[0], "=+-@\t\r") !== false) $s = "'" . $s;
    return $s;
}

/** Envia um CSV (UTF-8 com BOM, separador ";") e encerra. $rows pode ser um generator. */
function sys_csv_download(string $filename, array $header, iterable $rows): void
{
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $header, ';', '"', '');
    foreach ($rows as $r) fputcsv($out, array_map('sys_csv_cell', $r), ';', '"', '');
    fclose($out);
    exit;
}

/** Percorre uma consulta em blocos (evita carregar tudo na memória). O SQL deve ter ORDER BY determinístico. */
function sys_chunked(string $sql, array $params, int $chunk = 1000, int $max = 100000): Generator
{
    for ($off = 0; $off < $max; $off += $chunk) {
        $rows = db_all($sql . ' LIMIT ' . (int)$chunk . ' OFFSET ' . (int)$off, $params);
        foreach ($rows as $r) yield $r;
        if (count($rows) < $chunk) break;
    }
}

// ---------- Utilidades de lista / URL ----------

/** Monta URL de volta (PRG) a partir de uma query string vinda de formulário, aceitando só as chaves permitidas. */
function sys_back_url(string $page, string $qs, array $allowed): string
{
    parse_str($qs, $in);
    $q = [];
    foreach ($allowed as $k) {
        if (isset($in[$k]) && is_string($in[$k]) && $in[$k] !== '') $q[$k] = mb_substr($in[$k], 0, 120);
    }
    return url('admin/' . $page, $q);
}

/** Valida uma data Y-m-d. */
function sys_valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

function sys_int_list($v): array
{
    if (!is_array($v)) return [];
    $out = [];
    foreach ($v as $x) {
        if (is_string($x) && ctype_digit($x) && (int)$x > 0) $out[(int)$x] = (int)$x;
    }
    return array_slice(array_values($out), 0, 500);
}

/** Converte "19,90" / "1.234,50" / "19.90" em float; null se inválido. */
function sys_parse_money(string $s): ?float
{
    $s = trim(str_replace(['R$', ' '], '', $s));
    if ($s === '') return null;
    if (strpos($s, ',') !== false) $s = str_replace(',', '.', str_replace('.', '', $s));
    return preg_match('/^\d{1,8}(\.\d{1,2})?$/', $s) ? (float)$s : null;
}

function sys_human_bytes($b): string
{
    $b = (float)$b;
    $u = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    while ($b >= 1024 && $i < count($u) - 1) {
        $b /= 1024;
        $i++;
    }
    return number_format($b, $i ? 1 : 0, ',', '.') . ' ' . $u[$i];
}

/** Interpreta valores do php.ini como "128M", "2G" em bytes (-1 = ilimitado). */
function sys_ini_bytes(string $v): int
{
    $v = trim($v);
    if ($v === '' || $v === '-1') return -1;
    $n = (float)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        // no break
        case 'm': $n *= 1024;
        // no break
        case 'k': $n *= 1024;
    }
    return (int)$n;
}

// ---------- Regras de papéis (RBAC) ----------

/** Papéis que $actor pode atribuir. */
function sys_assignable_roles(array $actor): array
{
    return $actor['role'] === 'superadmin' ? array_keys(ROLE_LEVELS) : ['user', 'moderator', 'editor'];
}

/** Admin não mexe em Admin/SuperAdmin; Super Admin mexe em todos. */
function sys_can_manage_user(array $actor, array $target): bool
{
    if ($actor['role'] === 'superadmin') return true;
    return role_level($target['role']) < ROLE_LEVELS['admin'];
}

/** Há outro superadmin ativo além de $exceptId? */
function sys_other_active_superadmin(int $exceptId): bool
{
    return (int)db_val("SELECT COUNT(*) FROM users WHERE role = 'superadmin' AND status = 'active' AND id <> ?", [$exceptId]) > 0;
}

/**
 * Banir / desbanir / excluir com todas as regras. Devolve [bool ok, mensagem].
 */
function sys_user_action(string $action, array $actor, int $targetId): array
{
    $t = db_one('SELECT id, name, email, role, status FROM users WHERE id = ?', [$targetId]);
    if (!$t) return [false, 'Usuário não encontrado.'];
    if ((int)$t['id'] === (int)$actor['id']) return [false, 'Você não pode fazer isso na própria conta.'];
    if (!sys_can_manage_user($actor, $t)) return [false, 'Você não tem permissão para gerenciar ' . $t['name'] . ' (' . (ROLE_LABELS[$t['role']] ?? $t['role']) . ').'];
    $lastSuper = $t['role'] === 'superadmin' && !sys_other_active_superadmin((int)$t['id']);

    switch ($action) {
        case 'ban':
            if ($lastSuper) return [false, 'Não é possível banir o último Super Admin.'];
            if ($t['status'] === 'banned') return [false, $t['name'] . ' já está banido.'];
            db_exec("UPDATE users SET status = 'banned' WHERE id = ?", [$t['id']]);
            db_exec('DELETE FROM remember_tokens WHERE user_id = ?', [$t['id']]);
            activity_log('user.ban', 'user', (int)$t['id'], 'Papel: ' . $t['role']);
            return [true, 'Usuário banido.'];
        case 'unban':
            if ($t['status'] !== 'banned') return [false, $t['name'] . ' não está banido.'];
            db_exec("UPDATE users SET status = 'active' WHERE id = ?", [$t['id']]);
            activity_log('user.unban', 'user', (int)$t['id']);
            return [true, 'Usuário reativado.'];
        case 'delete':
            if ($lastSuper) return [false, 'Não é possível excluir o último Super Admin.'];
            activity_log('user.delete', 'user', (int)$t['id'], 'Conta excluída (papel: ' . $t['role'] . ')');
            delete_user_account((int)$t['id']);
            return [true, 'Conta excluída.'];
    }
    return [false, 'Ação inválida.'];
}

function sys_role_badge(string $role): string
{
    $cls = ['superadmin' => 'badge-accent', 'admin' => 'badge-accent', 'editor' => 'badge-info', 'moderator' => 'badge-info'][$role] ?? '';
    return '<span class="badge ' . $cls . '">' . e(ROLE_LABELS[$role] ?? $role) . '</span>';
}

function sys_method_label(string $m): string
{
    return ['manual' => 'Manual', 'pix' => 'PIX', 'mercadopago' => 'Mercado Pago'][$m] ?? $m;
}
