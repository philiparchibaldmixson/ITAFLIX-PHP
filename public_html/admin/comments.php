<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('moderation');

const COM_KEYS = ['q', 'status', 'reported', 'sort', 'dir', 'p'];
const COM_ACTIONS = ['hide' => 'ocultado(s)', 'show' => 'publicado(s)', 'delete' => 'excluído(s)'];

// ---------- Ações (individuais e em massa) ----------
if (is_post()) {
    csrf_check();
    $back = sys_back_url('comments', post_str('qs', 400), COM_KEYS);
    $action = '';
    $ids = [];
    $one = post_str('one', 30);
    if ($one !== '' && preg_match('/^(hide|show|delete):(\d+)$/', $one, $m)) {
        $action = $m[1];
        $ids = [(int)$m[2]];
    } else {
        $action = post_str('bulk', 10);
        $ids = sys_int_list($_POST['ids'] ?? []);
    }
    if (!isset(COM_ACTIONS[$action]) || !$ids) admin_done('error', 'Selecione ao menos um comentário e uma ação.', $back);

    $in = db_in($ids);
    if ($action === 'delete') {
        $n = db_exec("DELETE FROM comments WHERE id IN ($in)", $ids);
    } else {
        $n = db_exec('UPDATE comments SET status = ? WHERE id IN (' . $in . ')', array_merge([$action === 'hide' ? 'hidden' : 'visible'], $ids));
    }
    if ($action !== 'show') {
        db_exec("UPDATE reports SET status = 'resolved' WHERE type = 'comment' AND status = 'open' AND target_id IN ($in)", $ids);
    }
    activity_log('comment.' . $action, 'comment', count($ids) === 1 ? $ids[0] : null, count($ids) . ' comentário(s)');
    admin_done('success', $n . ' comentário(s) ' . COM_ACTIONS[$action] . ($action !== 'show' ? '; denúncias abertas deles foram marcadas como resolvidas.' : '.'), $back);
}

// ---------- Filtros ----------
$lp = list_params(['id', 'created', 'status', 'user', 'video', 'reports'], 'created', 'DESC');
$status = get_str('status', 10);
if (!in_array($status, ['visible', 'hidden', 'pending'], true)) $status = '';
$reported = get_str('reported', 1) === '1';

$fromSql = 'FROM comments c JOIN users u ON u.id = c.user_id JOIN videos v ON v.id = c.video_id';
$where = ['1=1'];
$params = [];
if ($lp['q'] !== '') {
    $like = '%' . like_escape($lp['q']) . '%';
    $where[] = '(c.body LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR v.title LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
$whereNoStatus = implode(' AND ', $where);
$paramsNoStatus = $params;
if ($status !== '') { $where[] = 'c.status = ?'; $params[] = $status; }
if ($reported) $where[] = "EXISTS (SELECT 1 FROM reports r WHERE r.type = 'comment' AND r.target_id = c.id AND r.status = 'open')";
$whereSql = implode(' AND ', $where);

$sortCols = ['id' => 'c.id', 'created' => 'c.created_at', 'status' => 'c.status', 'user' => 'u.name', 'video' => 'v.title', 'reports' => 'rep_open'];
$total = (int)db_val("SELECT COUNT(*) $fromSql WHERE $whereSql", $params);
$pg = paginate($total, SYS_PER_PAGE, $lp['p']);
$rows = db_all("SELECT c.id, c.body, c.status, c.created_at, u.id AS user_id, u.name AS user_name, u.email, v.title, v.slug, v.kind,
    (SELECT COUNT(*) FROM reports r WHERE r.type = 'comment' AND r.target_id = c.id) AS rep_total,
    (SELECT COUNT(*) FROM reports r WHERE r.type = 'comment' AND r.target_id = c.id AND r.status = 'open') AS rep_open
    $fromSql WHERE $whereSql ORDER BY {$sortCols[$lp['sort']]} {$lp['dir']}, c.id DESC LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $params);

$counts = ['' => 0, 'visible' => 0, 'hidden' => 0, 'pending' => 0];
foreach (db_all("SELECT c.status, COUNT(*) AS n $fromSql WHERE $whereNoStatus GROUP BY c.status", $paramsNoStatus) as $r) {
    $counts[$r['status']] = (int)$r['n'];
    $counts[''] += (int)$r['n'];
}

$keep = array_filter(['status' => $status, 'reported' => $reported ? '1' : ''], fn($v) => $v !== '');
$qBase = array_merge($keep, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir']]);
$curQs = http_build_query(array_filter(array_merge($qBase, $pg['page'] > 1 ? ['p' => $pg['page']] : []), fn($v) => $v !== ''));

admin_header('Comentários', 'comments', ['css' => ['admin-system.css'], 'subtitle' => number_format($total, 0, ',', '.') . ' comentário(s)']);
?>
<nav class="tabs" aria-label="Filtro por status">
  <?php foreach (['' => 'Todos', 'visible' => 'Visíveis', 'hidden' => 'Ocultos', 'pending' => 'Pendentes'] as $k => $l): ?>
    <a class="tab<?= $status === $k && !$reported ? ' active' : '' ?>" href="<?= e(url('admin/comments', ['q' => $lp['q'], 'status' => $k])) ?>"><?= e($l) ?> (<?= (int)$counts[$k] ?>)</a>
  <?php endforeach; ?>
  <a class="tab<?= $reported ? ' active' : '' ?>" href="<?= e(url('admin/comments', ['q' => $lp['q'], 'reported' => 1])) ?>"><?= icon('flag', 'icon-sm') ?> Com denúncias abertas</a>
</nav>

<form class="toolbar" method="get" role="search">
  <div class="search-input"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($lp['q']) ?>" placeholder="Buscar no texto, autor ou título" aria-label="Buscar comentários"></div>
  <?php foreach ($keep as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
  <input type="hidden" name="sort" value="<?= e($lp['sort']) ?>"><input type="hidden" name="dir" value="<?= e($lp['dir']) ?>">
  <button class="btn btn-primary btn-sm" type="submit">Buscar</button>
</form>

<?php if (!$rows): ?>
  <div class="panel empty-state"><?= icon('message-square') ?><p>Nenhum comentário encontrado.</p></div>
<?php else: ?>
<form method="post" data-bulk>
  <?= csrf_field() ?><input type="hidden" name="qs" value="<?= e($curQs) ?>">
  <div class="bulk-bar" role="region" aria-label="Ações em massa">
    <strong><span data-count>0</span> selecionado(s)</strong>
    <button class="btn btn-sm btn-soft" type="submit" name="bulk" value="show"><?= icon('eye') ?> Mostrar</button>
    <button class="btn btn-sm btn-soft" type="submit" name="bulk" value="hide" data-confirm="Ocultar os comentários selecionados?" data-confirm-ok="Ocultar"><?= icon('eye-off') ?> Ocultar</button>
    <button class="btn btn-sm btn-danger" type="submit" name="bulk" value="delete" data-confirm="Excluir definitivamente os comentários selecionados?" data-confirm-ok="Excluir"><?= icon('trash') ?> Excluir</button>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr>
        <th style="width:40px"><input type="checkbox" class="bulk-all" aria-label="Selecionar todos"></th>
        <th>Comentário</th><?= sort_th('Autor', 'user', $lp, $keep) ?><?= sort_th('Título', 'video', $lp, $keep) ?><?= sort_th('Status', 'status', $lp, $keep) ?><?= sort_th('Denúncias', 'reports', $lp, $keep) ?><?= sort_th('Data', 'created', $lp, $keep) ?><th></th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><input type="checkbox" class="bulk-check" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Selecionar comentário <?= (int)$r['id'] ?>"></td>
          <td class="wrap-cell"><?= nl2br(e(mb_strimwidth($r['body'], 0, 300, '…')), false) ?></td>
          <td><a href="<?= e(url('admin/user-edit', ['id' => $r['user_id']])) ?>"><?= e($r['user_name']) ?></a><small class="muted" style="display:block"><?= e($r['email']) ?></small></td>
          <td><a href="<?= e(video_link($r)) ?>" target="_blank" rel="noopener"><?= e($r['title']) ?> <?= icon('external', 'icon-sm') ?></a></td>
          <td><?= status_badge($r['status']) ?></td>
          <td><?php if ($r['rep_total'] > 0): ?><a href="<?= e(url('admin/reports', ['type' => 'comment', 'target' => $r['id']])) ?>"><span class="badge <?= $r['rep_open'] > 0 ? 'badge-danger' : '' ?>"><?= icon('flag', 'icon-sm') ?> <?= (int)$r['rep_total'] ?><?= $r['rep_open'] > 0 ? ' (' . (int)$r['rep_open'] . ' aberta' . ($r['rep_open'] > 1 ? 's' : '') . ')' : '' ?></span></a><?php else: ?>—<?php endif; ?></td>
          <td><?= e(fmt_date($r['created_at'], true)) ?></td>
          <td><div class="actions">
            <?php if ($r['status'] === 'visible'): ?>
              <button class="btn btn-soft btn-sm" type="submit" name="one" value="hide:<?= (int)$r['id'] ?>" aria-label="Ocultar comentário <?= (int)$r['id'] ?>" title="Ocultar"><?= icon('eye-off') ?></button>
            <?php else: ?>
              <button class="btn btn-soft btn-sm" type="submit" name="one" value="show:<?= (int)$r['id'] ?>" aria-label="Mostrar comentário <?= (int)$r['id'] ?>" title="<?= $r['status'] === 'pending' ? 'Aprovar' : 'Mostrar' ?>"><?= icon('check-circle') ?></button>
            <?php endif; ?>
            <button class="btn btn-ghost btn-sm" type="submit" name="one" value="delete:<?= (int)$r['id'] ?>" aria-label="Excluir comentário <?= (int)$r['id'] ?>" title="Excluir" data-confirm="Excluir definitivamente este comentário?" data-confirm-ok="Excluir"><?= icon('trash') ?></button>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</form>
<?= pagination_html($pg, $qBase) ?>
<?php endif; ?>
<?php admin_footer(); ?>
