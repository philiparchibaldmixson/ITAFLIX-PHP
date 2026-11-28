<?php
define('ITAFLIX_NO_CRON', true);
if (isset($_GET['download']) || isset($_POST['download'])) define('ITAFLIX_NO_GZIP', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('backup');

const BK_NAME_RE = '/^backup-\d{8}-\d{6}-[a-f0-9]{8}\.sql\.php$/';
const BK_GUARD = "<?php exit; ?>\n";   // 1ª linha: impede a leitura/execução direta do arquivo
const BK_BATCH_ROWS = 300;
const BK_BATCH_BYTES = 1048576;

function bk_dir(): string
{
    $dir = STORAGE_PATH . '/backups';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    return $dir;
}

function bk_list(): array
{
    $out = [];
    foreach (glob(bk_dir() . '/backup-*.sql.php') ?: [] as $f) {
        $n = basename($f);
        if (preg_match(BK_NAME_RE, $n)) $out[] = ['name' => $n, 'size' => (int)filesize($f), 'time' => (int)filemtime($f)];
    }
    usort($out, fn($a, $b) => $b['time'] <=> $a['time'] ?: strcmp($b['name'], $a['name']));
    return $out;
}

function bk_ident(string $s): string
{
    return '`' . str_replace('`', '``', $s) . '`';
}

/** Representa um valor como literal SQL. $kind: bin | num | str */
function bk_literal(PDO $pdo, $v, string $kind): string
{
    if ($v === null) return 'NULL';
    if (is_float($v)) return rtrim(sprintf('%.17g', $v));
    if ($kind === 'bin') return $v === '' ? "''" : '0x' . bin2hex((string)$v);
    if ($kind === 'num' && is_numeric($v)) return (string)$v;
    // "<?" é neutralizado para o arquivo .php nunca abrir um bloco PHP por acidente (em MySQL, "\?" equivale a "?").
    return str_replace('<?', '<\\?', $pdo->quote((string)$v));
}

/** Gera o dump completo em blocos. Devolve [ok, nome|erro, estatísticas]. */
function bk_create(): array
{
    @set_time_limit(0);
    @ignore_user_abort(true);
    $dir = bk_dir();
    if (!is_dir($dir) || !is_writable($dir)) return [false, 'A pasta storage/backups não existe ou não tem permissão de escrita.', []];
    $name = 'backup-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql.php';
    $tmp = $dir . '/' . $name . '.tmp';
    $fh = @fopen($tmp, 'wb');
    if (!$fh) return [false, 'Não foi possível criar o arquivo de backup.', []];

    $pdo = db();
    $stats = ['tables' => 0, 'rows' => 0];
    try {
        fwrite($fh, BK_GUARD);
        fwrite($fh, "-- ITAFLIX backup\n-- Gerado em " . date('Y-m-d H:i:s') . "\n-- Banco: " . DB_NAME . ' · Servidor: ' . $pdo->query('SELECT VERSION()')->fetchColumn() . "\n");
        fwrite($fh, "-- Para restaurar: phpMyAdmin > Importar (veja as instruções na página de backup)\n\n");
        fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        foreach ($tables as $trow) {
            $table = $trow[0];
            $tq = bk_ident($table);
            $create = $pdo->query('SHOW CREATE TABLE ' . $tq)->fetch(PDO::FETCH_NUM);
            fwrite($fh, "-- Tabela $table\nDROP TABLE IF EXISTS $tq;\n" . $create[1] . ";\n\n");
            $stats['tables']++;

            $kinds = [];
            foreach ($pdo->query('SHOW COLUMNS FROM ' . $tq)->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $kinds[$c['Field']] = preg_match('/(blob|binary|bit)/i', $c['Type']) ? 'bin' : (preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double|real)/i', $c['Type']) ? 'num' : 'str');
            }
            $pk = [];
            foreach ($pdo->query('SHOW KEYS FROM ' . $tq . " WHERE Key_name = 'PRIMARY'")->fetchAll(PDO::FETCH_ASSOC) as $k) $pk[(int)$k['Seq_in_index']] = $k['Column_name'];
            ksort($pk);
            $pk = array_values($pk);
            $keyset = count($pk) === 1 && ($kinds[$pk[0]] ?? '') === 'num'
                && stripos((string)db_val('SELECT DATA_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $pk[0]]), 'int') !== false;
            $order = $pk ? ' ORDER BY ' . implode(', ', array_map('bk_ident', $pk)) : '';

            $cols = null;
            $values = [];
            $bytes = 0;
            $flush = function () use ($fh, $tq, &$cols, &$values, &$bytes) {
                if (!$values) return;
                fwrite($fh, 'INSERT INTO ' . $tq . ' (' . $cols . ") VALUES\n" . implode(",\n", $values) . ";\n");
                $values = [];
                $bytes = 0;
            };

            $last = null;
            $offset = 0;
            while (true) {
                if ($keyset) {
                    $rows = $last === null
                        ? db_all('SELECT * FROM ' . $tq . $order . ' LIMIT ' . BK_BATCH_ROWS)
                        : db_all('SELECT * FROM ' . $tq . ' WHERE ' . bk_ident($pk[0]) . ' > ?' . $order . ' LIMIT ' . BK_BATCH_ROWS, [$last]);
                } else {
                    $rows = db_all('SELECT * FROM ' . $tq . $order . ' LIMIT ' . BK_BATCH_ROWS . ' OFFSET ' . $offset);
                    $offset += BK_BATCH_ROWS;
                }
                if (!$rows) break;
                foreach ($rows as $row) {
                    if ($cols === null) $cols = implode(', ', array_map('bk_ident', array_keys($row)));
                    $vals = [];
                    foreach ($row as $col => $v) $vals[] = bk_literal($pdo, $v, $kinds[$col] ?? 'str');
                    $line = '(' . implode(', ', $vals) . ')';
                    $values[] = $line;
                    $bytes += strlen($line);
                    $stats['rows']++;
                    if (count($values) >= BK_BATCH_ROWS || $bytes >= BK_BATCH_BYTES) $flush();
                }
                if ($keyset) $last = end($rows)[$pk[0]];
                if (count($rows) < BK_BATCH_ROWS) break;
            }
            $flush();
            fwrite($fh, "\n");
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n-- Fim do backup\n");
        fclose($fh);
        $final = $dir . '/' . $name;
        if (!rename($tmp, $final)) throw new RuntimeException('Não foi possível finalizar o arquivo.');
        @chmod($final, 0640);
        $stats['size'] = (int)filesize($final);
        return [true, $name, $stats];
    } catch (Throwable $ex) {
        if (is_resource($fh)) fclose($fh);
        @unlink($tmp);
        secure_log('backup', 'Falha no backup: ' . $ex->getMessage());
        return [false, 'Falha ao gerar o backup: ' . mb_substr($ex->getMessage(), 0, 200), []];
    }
}

// ---------- Download (sem a linha de proteção) ----------
$dl = isset($_POST['download']) ? $_POST['download'] : ($_GET['download'] ?? null);
if ($dl !== null) {
    if (is_post()) {
        csrf_check();
    } elseif (!is_string($_GET['_csrf'] ?? null) || !hash_equals(csrf_token(), $_GET['_csrf'])) {
        abort(419, 'Link de download expirado. Volte à página de backup e tente novamente.');
    }
    $dl = is_string($dl) ? $dl : '';
    $path = bk_dir() . '/' . $dl;
    if (!preg_match(BK_NAME_RE, $dl) || !is_file($path)) abort(404, 'Backup não encontrado.');
    $fh = fopen($path, 'rb');
    if (!$fh || fread($fh, strlen(BK_GUARD)) !== BK_GUARD) abort(500, 'Arquivo de backup inválido.');
    activity_log('backup.download', 'backup', null, $dl);
    session_write_close();
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="' . substr($dl, 0, -4) . '"');
    header('Content-Length: ' . max(0, filesize($path) - strlen(BK_GUARD)));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    while (!feof($fh)) {
        echo fread($fh, 1048576);
        flush();
    }
    fclose($fh);
    exit;
}

$self = url('admin/backup');

if (is_post()) {
    csrf_check();
    $action = post_str('action', 10);
    if ($action === 'create') {
        [$ok, $res, $st] = bk_create();
        if ($ok) {
            activity_log('backup.create', 'backup', null, $res . ' (' . $st['tables'] . ' tabelas, ' . $st['rows'] . ' linhas)');
            admin_done('success', 'Backup criado: ' . substr($res, 0, -4) . ' · ' . $st['tables'] . ' tabelas, ' . number_format($st['rows'], 0, ',', '.') . ' linhas, ' . sys_human_bytes($st['size']) . '.', $self);
        }
        admin_done('error', $res, $self);
    }
    if ($action === 'delete') {
        $file = post_str('file', 80);
        $path = bk_dir() . '/' . $file;
        if (!preg_match(BK_NAME_RE, $file) || !is_file($path)) admin_done('error', 'Backup não encontrado.', $self);
        @unlink($path);
        activity_log('backup.delete', 'backup', null, $file);
        admin_done('success', 'Backup excluído.', $self);
    }
    admin_done('error', 'Ação inválida.', $self);
}

$backups = bk_list();
$dirOk = is_dir(bk_dir()) && is_writable(bk_dir());
$free = @disk_free_space(bk_dir());

admin_header('Backup do banco de dados', 'backup', [
    'css' => ['admin-system.css'],
    'subtitle' => 'Exportação completa do banco em SQL, gerada pelo PHP (sem acesso ao terminal).',
    'actions' => '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="action" value="create"><button class="btn btn-primary btn-sm" type="submit" data-confirm="Gerar um novo backup agora? Em bancos grandes pode levar alguns minutos; não feche a página." data-confirm-ok="Gerar backup"' . ($dirOk ? '' : ' disabled') . '>' . icon('database') . ' Gerar backup agora</button></form>',
]);
?>
<?php if (!$dirOk): ?><div class="alert alert-error"><?= icon('alert') ?> A pasta <code>itaflix_private/storage/backups</code> não existe ou não é gravável. Ajuste a permissão (755) para gerar backups.</div><?php endif; ?>

<div class="form-grid">
  <div>
    <h2 class="section-title">Backups armazenados</h2>
    <?php if (!$backups): ?>
      <div class="panel empty-state"><?= icon('database') ?><p>Nenhum backup gerado ainda.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Arquivo</th><th>Criado em</th><th class="num">Tamanho</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($backups as $b): ?>
            <tr>
              <td><code><?= e(substr($b['name'], 0, -4)) ?></code></td>
              <td><?= e(date('d/m/Y H:i', $b['time'])) ?> <small class="muted">(<?= e(time_ago(date('Y-m-d H:i:s', $b['time']))) ?>)</small></td>
              <td class="num"><?= e(sys_human_bytes($b['size'])) ?></td>
              <td><div class="actions">
                <form method="post" class="inline-form" data-no-lock><?= csrf_field() ?><input type="hidden" name="download" value="<?= e($b['name']) ?>"><button class="btn btn-soft btn-sm" type="submit"><?= icon('download') ?> Baixar</button></form>
                <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="file" value="<?= e($b['name']) ?>">
                  <button class="btn btn-ghost btn-sm" type="submit" aria-label="Excluir backup" data-confirm="Excluir este backup do servidor? Baixe uma cópia antes, se necessário." data-confirm-ok="Excluir"><?= icon('trash') ?></button></form>
              </div></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?php if ($free !== false): ?><p class="field-hint">Espaço livre em disco: <?= e(sys_human_bytes($free)) ?>.</p><?php endif; ?>
  </div>

  <aside>
    <div class="form-card">
      <h3><?= icon('shield') ?> Segurança</h3>
      <p class="muted">Os arquivos ficam em <code>itaflix_private/storage/backups</code> (fora do site) com extensão <code>.sql.php</code> e a primeira linha <code>&lt;?php exit; ?&gt;</code>, então não podem ser lidos por URL. Eles contêm dados de usuários: baixe, guarde em local seguro e apague as cópias antigas do servidor.</p>
    </div>
    <div class="form-card">
      <h3><?= icon('upload') ?> Como restaurar</h3>
      <ol class="steps">
        <li>Baixe o backup (arquivo <code>.sql</code>).</li>
        <li>No cPanel, abra o <strong>phpMyAdmin</strong> e selecione o banco do ITAFLIX.</li>
        <li>Vá em <strong>Importar</strong>, escolha o arquivo e mantenha a codificação <strong>utf-8</strong>.</li>
        <li>Clique em <strong>Executar</strong>. As tabelas existentes são recriadas (<code>DROP TABLE IF EXISTS</code>), então a restauração substitui os dados atuais.</li>
        <li>Se o arquivo for grande demais para o phpMyAdmin, compacte-o em .zip/.gz ou peça ao suporte da hospedagem para importar.</li>
      </ol>
    </div>
    <div class="form-card">
      <h3><?= icon('folder') ?> Vídeos e uploads</h3>
      <p class="muted">O backup SQL <strong>não inclui arquivos</strong>. Copie também, via FTP/Gerenciador de Arquivos:</p>
      <ul class="steps">
        <li><code>itaflix_private/storage/videos</code> e <code>storage/subtitles</code> (vídeos e legendas enviados);</li>
        <li><code>public_html/uploads/images</code> (pôsteres, banners, logo);</li>
        <li><code>itaflix_private/config.php</code> (credenciais — guarde com cuidado).</li>
      </ul>
    </div>
  </aside>
</div>
<?php admin_footer(); ?>
