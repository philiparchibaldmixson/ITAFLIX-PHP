<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('inbox');

const INBOX_KEYS = ['q', 'f', 'sort', 'dir', 'p', 'view'];
const INBOX_ACTIONS = ['read' => 'marcada(s) como lida(s)', 'unread' => 'marcada(s) como não lida(s)', 'delete' => 'excluída(s)'];

/** Link mailto de resposta (e-mail já validado no cadastro da mensagem). */
function inbox_mailto(array $m): string
{
    return 'mailto:' . $m['email'] . '?subject=' . rawurlencode('Re: ' . ($m['subject'] !== '' ? $m['subject'] : 'Contato ' . site_name()));
}

// ---------- Ações ----------
if (is_post()) {
    csrf_check();
    $back = sys_back_url('inbox', post_str('qs', 400), INBOX_KEYS);
    $one = post_str('one', 30);
    if ($one !== '' && preg_match('/^(read|unread|delete):(\d+)$/', $one, $m)) {
        $action = $m[1];
        $ids = [(int)$m[2]];
    } else {
        $action = post_str('bulk', 10);
        $ids = sys_int_list($_POST['ids'] ?? []);
    }
    if (!isset(INBOX_ACTIONS[$action]) || !$ids) admin_done('error', 'Selecione ao menos uma mensagem e uma ação.', $back);
    $in = db_in($ids);
    if ($action === 'delete') {
        $n = db_exec("DELETE FROM contact_messages WHERE id IN ($in)", $ids);
        // Evita voltar para o detalhe de uma mensagem que acabou de ser excluída.
        $back = sys_back_url('inbox', preg_replace('/(^|&)view=\d+/', '', post_str('qs', 400)), INBOX_KEYS);
    } elseif ($action === 'read') {
        $n = db_exec("UPDATE contact_messages SET read_at = COALESCE(read_at, NOW()) WHERE id IN ($in)", $ids);
    } else {
        $n = db_exec("UPDATE contact_messages SET read_at = NULL WHERE id IN ($in)", $ids);
    }
    activity_log('inbox.' . $action, 'contact', count($ids) === 1 ? $ids[0] : null, count($ids) . ' mensagem(ns)');
    admin_done('success', $n . ' mensagem(ns) ' . INBOX_ACTIONS[$action] . '.', $back);
}

// ---------- Filtros ----------
$lp = list_params(['id', 'name', 'subject', 'created'], 'created', 'DESC');
$f = get_str('f', 6);
if (!in_array($f, ['unread', 'read'], true)) $f = '';
$where = ['1=1'];
$params = [];
if ($lp['q'] !== '') {
    $like = '%' . like_escape($lp['q']) . '%';
    $where[] = '(name LIKE ? OR email LIKE ? OR subject LIKE ? OR message LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
$whereNoF = implode(' AND ', $where);
$paramsNoF = $params;
if ($f === 'unread') $where[] = 'read_at IS NULL';
if ($f === 'read') $where[] = 'read_at IS NOT NULL';
$whereSql = implode(' AND ', $where);
$sortCols = ['id' => 'id', 'name' => 'name', 'subject' => 'subject', 'created' => 'created_at'];

$total = (int)db_val("SELECT COUNT(*) FROM contact_messages WHERE $whereSql", $params);
$pg = paginate($total, SYS_PER_PAGE, $lp['p']);
$rows = db_all("SELECT id, name, email, subject, message, read_at, created_at FROM contact_messages WHERE $whereSql ORDER BY {$sortCols[$lp['sort']]} {$lp['dir']}, id DESC LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $params);
$unreadInSearch = (int)db_val("SELECT COUNT(*) FROM contact_messages WHERE $whereNoF AND read_at IS NULL", $paramsNoF);
$unreadAll = (int)db_val('SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL');

$viewId = ctype_digit(get_str('view', 10)) ? (int)get_str('view', 10) : 0;
$msg = $viewId ? db_one('SELECT * FROM contact_messages WHERE id = ?', [$viewId]) : null;
if ($msg && !$msg['read_at']) {
    db_exec('UPDATE contact_messages SET read_at = NOW() WHERE id = ?', [$viewId]);
    $msg['read_at'] = now();
    foreach ($rows as &$rw) if ((int)$rw['id'] === $viewId) $rw['read_at'] = $msg['read_at'];
    unset($rw);
    $unreadAll = max(0, $unreadAll - 1);
    $unreadInSearch = max(0, $unreadInSearch - 1);
}

$keep = array_filter(['f' => $f], fn($v) => $v !== '');
$qBase = array_merge($keep, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir']]);
$pageQ = $pg['page'] > 1 ? ['p' => $pg['page']] : [];
$curQs = http_build_query(array_filter(array_merge($qBase, $pageQ), fn($v) => $v !== ''));
$detailQs = http_build_query(array_filter(array_merge($qBase, $pageQ, ['view' => $viewId ?: '']), fn($v) => $v !== ''));

admin_header('Mensagens de contato', 'inbox', ['css' => ['admin-system.css'], 'subtitle' => $unreadAll . ' não lida(s) no total']);
?>
<?php if ($viewId): ?>
  <?php if (!$msg): ?>
    <div class="alert alert-error">Mensagem #<?= $viewId ?> não encontrada.</div>
  <?php else: ?>
    <section class="panel sys-detail" aria-label="Mensagem">
      <div class="page-head">
        <h3 style="margin:0"><?= e($msg['subject'] !== '' ? $msg['subject'] : '(sem assunto)') ?></h3>
        <div class="page-actions">
          <a class="btn btn-primary btn-sm" href="<?= e(inbox_mailto($msg)) ?>"><?= icon('mail') ?> Responder por e-mail</a>
          <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="qs" value="<?= e($detailQs) ?>">
            <button class="btn btn-soft btn-sm" type="submit" name="one" value="unread:<?= (int)$msg['id'] ?>"><?= icon('eye-off') ?> Marcar como não lida</button>
            <button class="btn btn-ghost btn-sm" type="submit" name="one" value="delete:<?= (int)$msg['id'] ?>" data-confirm="Excluir esta mensagem?" data-confirm-ok="Excluir"><?= icon('trash') ?> Excluir</button></form>
          <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/inbox', array_merge($qBase, $pageQ))) ?>"><?= icon('x') ?> Fechar</a>
        </div>
      </div>
      <dl class="kv">
        <dt>De</dt><dd><?= e($msg['name']) ?> · <a href="mailto:<?= e($msg['email']) ?>"><?= e($msg['email']) ?></a></dd>
        <dt>Recebida em</dt><dd><?= e(fmt_date($msg['created_at'], true)) ?> · IP <?= e($msg['ip']) ?></dd>
      </dl>
      <div class="message-body"><?= nl2br(e($msg['message']), false) ?></div>
    </section>
  <?php endif; ?>
<?php endif; ?>

<nav class="tabs" aria-label="Filtro">
  <a class="tab<?= $f === '' ? ' active' : '' ?>" href="<?= e(url('admin/inbox', ['q' => $lp['q']])) ?>">Todas</a>
  <a class="tab<?= $f === 'unread' ? ' active' : '' ?>" href="<?= e(url('admin/inbox', ['q' => $lp['q'], 'f' => 'unread'])) ?>">Não lidas <span class="badge badge-danger"><?= $unreadInSearch ?></span></a>
  <a class="tab<?= $f === 'read' ? ' active' : '' ?>" href="<?= e(url('admin/inbox', ['q' => $lp['q'], 'f' => 'read'])) ?>">Lidas</a>
</nav>

<form class="toolbar" method="get" role="search">
  <div class="search-input"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($lp['q']) ?>" placeholder="Buscar por nome, e-mail, assunto ou texto" aria-label="Buscar mensagens"></div>
  <?php if ($f): ?><input type="hidden" name="f" value="<?= e($f) ?>"><?php endif; ?>
  <input type="hidden" name="sort" value="<?= e($lp['sort']) ?>"><input type="hidden" name="dir" value="<?= e($lp['dir']) ?>">
  <button class="btn btn-primary btn-sm" type="submit">Buscar</button>
</form>

<?php if (!$rows): ?>
  <div class="panel empty-state"><?= icon('inbox') ?><p>Nenhuma mensagem encontrada.</p></div>
<?php else: ?>
<form method="post" data-bulk>
  <?= csrf_field() ?><input type="hidden" name="qs" value="<?= e($curQs) ?>">
  <div class="bulk-bar" role="region" aria-label="Ações em massa">
    <strong><span data-count>0</span> selecionada(s)</strong>
    <button class="btn btn-sm btn-soft" type="submit" name="bulk" value="read"><?= icon('check-circle') ?> Marcar como lidas</button>
    <button class="btn btn-sm btn-soft" type="submit" name="bulk" value="unread"><?= icon('eye-off') ?> Marcar como não lidas</button>
    <button class="btn btn-sm btn-danger" type="submit" name="bulk" value="delete" data-confirm="Excluir as mensagens selecionadas?" data-confirm-ok="Excluir"><?= icon('trash') ?> Excluir</button>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th style="width:40px"><input type="checkbox" class="bulk-all" aria-label="Selecionar todas"></th><?= sort_th('Remetente', 'name', $lp, $keep) ?><?= sort_th('Assunto', 'subject', $lp, $keep) ?><?= sort_th('Data', 'created', $lp, $keep) ?><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $unread = !$r['read_at'];
          $viewLink = url('admin/inbox', array_merge($qBase, $pageQ, ['view' => $r['id']])); ?>
        <tr class="<?= $unread ? 'row-unread' : '' ?>">
          <td><input type="checkbox" class="bulk-check" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Selecionar mensagem <?= (int)$r['id'] ?>"></td>
          <td><strong><?= e($r['name']) ?></strong> <?= $unread ? '<span class="badge badge-danger">Nova</span>' : '' ?><small class="muted" style="display:block"><?= e($r['email']) ?></small></td>
          <td class="wrap-cell"><a href="<?= e($viewLink) ?>"><strong><?= e($r['subject'] !== '' ? $r['subject'] : '(sem assunto)') ?></strong></a><small class="muted" style="display:block"><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', $r['message']), 0, 110, '…')) ?></small></td>
          <td><?= e(fmt_date($r['created_at'], true)) ?></td>
          <td><div class="actions">
            <a class="btn btn-soft btn-sm" href="<?= e($viewLink) ?>"><?= icon('eye') ?> Ver</a>
            <a class="btn btn-ghost btn-sm" href="<?= e(inbox_mailto($r)) ?>" aria-label="Responder <?= e($r['name']) ?>" title="Responder por e-mail"><?= icon('mail') ?></a>
            <?php if ($unread): ?>
              <button class="btn btn-ghost btn-sm" type="submit" name="one" value="read:<?= (int)$r['id'] ?>" aria-label="Marcar como lida" title="Marcar como lida"><?= icon('check') ?></button>
            <?php endif; ?>
            <button class="btn btn-ghost btn-sm" type="submit" name="one" value="delete:<?= (int)$r['id'] ?>" aria-label="Excluir mensagem <?= (int)$r['id'] ?>" title="Excluir" data-confirm="Excluir esta mensagem?" data-confirm-ok="Excluir"><?= icon('trash') ?></button>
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
