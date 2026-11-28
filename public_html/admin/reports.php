<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('moderation');

const REP_KEYS = ['q', 'type', 'status', 'target', 'all', 'sort', 'dir', 'p', 'view'];
const REP_TYPES = ['comment' => 'Comentário', 'video' => 'Vídeo', 'dmca' => 'DMCA / Direitos autorais'];
const REP_STATUSES = ['open' => 'Abertas', 'resolved' => 'Resolvidas', 'dismissed' => 'Descartadas'];

/** Localiza um vídeo por ID, URL do site (?slug=), slug ou título exato. */
function rep_find_video(string $text, int $idHint): ?array
{
    if ($idHint > 0) return db_one('SELECT id, title, slug, status FROM videos WHERE id = ?', [$idHint]);
    $text = trim($text);
    if ($text === '') return null;
    $slug = '';
    if (preg_match('#^https?://#i', $text)) {
        parse_str((string)parse_url($text, PHP_URL_QUERY), $q);
        $slug = isset($q['slug']) && is_string($q['slug']) ? $q['slug'] : '';
    }
    foreach ([['slug', $slug], ['title', $text], ['slug', slugify($text)]] as [$col, $val]) {
        if ($val === '') continue;
        $v = db_one("SELECT id, title, slug, status FROM videos WHERE $col = ? LIMIT 1", [$val]);
        if ($v) return $v;
    }
    return null;
}

/** Despublica o vídeo (rascunho), tira dos destaques/banners e resolve denúncias abertas dele. */
function rep_takedown_video(int $videoId, int $reportId): bool
{
    if (!db_val('SELECT id FROM videos WHERE id = ?', [$videoId])) return false;
    db_exec("UPDATE videos SET status = 'draft', featured = 0 WHERE id = ?", [$videoId]);
    db_exec('UPDATE banners SET active = 0 WHERE video_id = ?', [$videoId]);
    db_exec("UPDATE reports SET status = 'resolved' WHERE status = 'open' AND type IN ('video','dmca') AND (target_id = ? OR id = ?)", [$videoId, $reportId]);
    return true;
}

$self = url('admin/reports');
$errors = [];
$dmca = ['name' => '', 'email' => '', 'subject' => '', 'justification' => '', 'video_id' => ''];
$openForm = get_str('new', 1) === '1';

// ---------- Ações ----------
if (is_post()) {
    csrf_check();
    $back = sys_back_url('reports', post_str('qs', 400), REP_KEYS);
    $action = post_str('action', 20);

    if ($action === 'create_dmca') {
        $dmca = ['name' => post_str('name', 100), 'email' => mb_strtolower(post_str('email', 190)), 'subject' => post_str('subject', 300),
            'justification' => post_str('justification', 3000), 'video_id' => post_str('video_id', 10)];
        if (mb_strlen($dmca['name']) < 2) $errors[] = 'Informe o nome do solicitante.';
        if (!valid_email($dmca['email'])) $errors[] = 'Informe um e-mail válido do solicitante.';
        if (mb_strlen($dmca['subject']) < 3) $errors[] = 'Informe a URL ou o título do conteúdo.';
        if (mb_strlen($dmca['justification']) < 10) $errors[] = 'Descreva a justificativa (mínimo de 10 caracteres).';
        if ($dmca['video_id'] !== '' && !ctype_digit($dmca['video_id'])) $errors[] = 'O ID do vídeo deve ser numérico.';
        if (!$errors) {
            $video = rep_find_video($dmca['subject'], (int)$dmca['video_id']);
            if ($dmca['video_id'] !== '' && !$video) $errors[] = 'Nenhum vídeo encontrado com esse ID.';
        }
        if (!$errors) {
            $details = "Conteúdo indicado: {$dmca['subject']}\n\nJustificativa: {$dmca['justification']}\n\n[Registrado manualmente por " . $user['name'] . ']';
            $newId = db_insert('INSERT INTO reports (type, target_id, user_id, reporter_name, reporter_email, reason, details) VALUES (?,?,?,?,?,?,?)',
                ['dmca', $video['id'] ?? null, null, $dmca['name'], $dmca['email'], 'Pedido de remoção (registro manual)', $details]);
            activity_log('dmca.register', 'report', $newId, $video ? 'Vídeo #' . $video['id'] : 'Vídeo não identificado');
            admin_done('success', 'Pedido de remoção registrado' . ($video ? ' e vinculado a "' . $video['title'] . '".' : '. Não foi possível identificar o vídeo automaticamente; vincule-o manualmente antes de remover.'), url('admin/reports', ['view' => $newId]));
        }
        $openForm = true;
    } else {
        $rid = (int)($_POST['id'] ?? 0);
        $rep = $rid > 0 ? db_one('SELECT * FROM reports WHERE id = ?', [$rid]) : null;
        if (!$rep) admin_done('error', 'Denúncia não encontrada.', $back);

        switch ($action) {
            case 'resolve':
            case 'dismiss':
            case 'reopen':
                $new = ['resolve' => 'resolved', 'dismiss' => 'dismissed', 'reopen' => 'open'][$action];
                db_exec('UPDATE reports SET status = ? WHERE id = ?', [$new, $rid]);
                activity_log('report.' . $action, 'report', $rid, 'Tipo: ' . $rep['type']);
                admin_done('success', 'Denúncia #' . $rid . ' atualizada.', $back);
            case 'hide_comment':
                if ($rep['type'] !== 'comment' || !$rep['target_id']) admin_done('error', 'Esta denúncia não é de um comentário.', $back);
                if (!db_val('SELECT id FROM comments WHERE id = ?', [$rep['target_id']])) admin_done('error', 'O comentário denunciado não existe mais.', $back);
                db_exec("UPDATE comments SET status = 'hidden' WHERE id = ?", [$rep['target_id']]);
                db_exec("UPDATE reports SET status = 'resolved' WHERE type = 'comment' AND target_id = ? AND status = 'open'", [$rep['target_id']]);
                activity_log('comment.hide', 'comment', (int)$rep['target_id'], 'Via denúncia #' . $rid);
                admin_done('success', 'Comentário ocultado e denúncias relacionadas resolvidas.', $back);
            case 'unpublish_video':
            case 'takedown':
                if (!in_array($rep['type'], ['video', 'dmca'], true) || !$rep['target_id']) admin_done('error', 'Esta denúncia não está vinculada a um vídeo.', $back);
                if (!rep_takedown_video((int)$rep['target_id'], $rid)) admin_done('error', 'O vídeo indicado não existe mais.', $back);
                activity_log($action === 'takedown' ? 'dmca.takedown' : 'video.unpublish', 'video', (int)$rep['target_id'], 'Via denúncia #' . $rid);
                $extra = '';
                if ($action === 'takedown' && !empty($_POST['notify']) && valid_email($rep['reporter_email'])) {
                    $sent = send_mail($rep['reporter_email'], 'Pedido de remoção atendido - ' . site_name(), mail_template('Pedido de remoção atendido',
                        '<p>Olá, ' . e($rep['reporter_name']) . '. Recebemos sua solicitação e o conteúdo indicado foi removido da plataforma ' . e(site_name()) . '.</p><p>Referência: #' . $rid . '.</p>'));
                    $extra = $sent ? ' O solicitante foi notificado por e-mail.' : ' Não foi possível enviar o e-mail ao solicitante.';
                }
                admin_done('success', 'Vídeo despublicado (rascunho) e denúncia resolvida.' . $extra, $back);
            default:
                admin_done('error', 'Ação inválida.', $back);
        }
    }
}

// ---------- Filtros ----------
$lp = list_params(['id', 'type', 'status', 'created'], 'created', 'DESC');
$type = get_str('type', 10);
$status = get_str('status', 10);
$targetId = ctype_digit(get_str('target', 10)) ? (int)get_str('target', 10) : 0;
if (!isset(REP_TYPES[$type])) $type = '';
if (!isset(REP_STATUSES[$status])) $status = '';
if ($status === '' && !isset($_GET['status']) && !isset($_GET['all']) && $type === '' && $lp['q'] === '' && !$targetId) $status = 'open';

$fromSql = "FROM reports r
    LEFT JOIN comments c ON r.type = 'comment' AND c.id = r.target_id
    LEFT JOIN users cu ON cu.id = c.user_id
    LEFT JOIN videos v ON v.id = IF(r.type = 'comment', c.video_id, r.target_id)
    LEFT JOIN users ru ON ru.id = r.user_id";
$selectSql = 'SELECT r.*, c.body AS c_body, c.status AS c_status, cu.name AS c_author, v.id AS v_id, v.title AS v_title, v.slug AS v_slug, v.kind AS v_kind, v.status AS v_status, ru.name AS ru_name ';
$where = ['1=1'];
$params = [];
if ($lp['q'] !== '') {
    $like = '%' . like_escape($lp['q']) . '%';
    $where[] = '(r.reason LIKE ? OR r.details LIKE ? OR r.reporter_name LIKE ? OR r.reporter_email LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if ($type !== '') { $where[] = 'r.type = ?'; $params[] = $type; }
if ($status !== '') { $where[] = 'r.status = ?'; $params[] = $status; }
if ($targetId) { $where[] = 'r.target_id = ?'; $params[] = $targetId; }
$whereSql = implode(' AND ', $where);
$sortCols = ['id' => 'r.id', 'type' => 'r.type', 'status' => 'r.status', 'created' => 'r.created_at'];

$total = (int)db_val("SELECT COUNT(*) $fromSql WHERE $whereSql", $params);
$pg = paginate($total, SYS_PER_PAGE, $lp['p']);
$rows = db_all($selectSql . $fromSql . " WHERE $whereSql ORDER BY {$sortCols[$lp['sort']]} {$lp['dir']}, r.id DESC LIMIT " . (int)$pg['per'] . ' OFFSET ' . (int)$pg['offset'], $params);

$openCounts = ['comment' => 0, 'video' => 0, 'dmca' => 0];
foreach (db_all("SELECT type, COUNT(*) AS n FROM reports WHERE status = 'open' GROUP BY type") as $r) $openCounts[$r['type']] = (int)$r['n'];

$viewId = ctype_digit(get_str('view', 10)) ? (int)get_str('view', 10) : 0;
$detail = $viewId ? db_one($selectSql . $fromSql . ' WHERE r.id = ?', [$viewId]) : null;

$keep = array_filter(['type' => $type, 'status' => $status, 'target' => $targetId ?: '', 'all' => $status === '' ? '1' : ''], fn($v) => $v !== '');
$qBase = array_merge($keep, ['q' => $lp['q'], 'sort' => $lp['sort'], 'dir' => $lp['dir']]);
$pageQ = $pg['page'] > 1 ? ['p' => $pg['page']] : [];
$curQs = http_build_query(array_filter(array_merge($qBase, $pageQ), fn($v) => $v !== ''));
$detailQs = http_build_query(array_filter(array_merge($qBase, $pageQ, ['view' => $viewId ?: '']), fn($v) => $v !== ''));

function rep_btn(int $id, string $action, string $label, string $icon, string $cls, string $qs, string $confirm = ''): string
{
    return '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="qs" value="' . e($qs) . '">'
        . '<button class="btn ' . e($cls) . ' btn-sm" type="submit"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . icon($icon) . ' ' . e($label) . '</button></form>';
}

function rep_target_html(array $r): string
{
    if ($r['type'] === 'comment') {
        if ($r['c_body'] === null) return '<span class="muted">Comentário removido</span>';
        return '“' . e(mb_strimwidth($r['c_body'], 0, 120, '…')) . '”<small class="muted" style="display:block">por ' . e($r['c_author']) . ' · ' . status_badge($r['c_status']) . ($r['v_title'] ? ' em ' . e($r['v_title']) : '') . '</small>';
    }
    if (!$r['v_id']) return '<span class="muted">Vídeo não identificado</span>';
    return '<strong>' . e($r['v_title']) . '</strong><small class="muted" style="display:block">' . status_badge($r['v_status']) . '</small>';
}

admin_header('Denúncias e DMCA', 'reports', [
    'css' => ['admin-system.css'],
    'subtitle' => number_format($total, 0, ',', '.') . ' denúncia(s) no filtro atual',
    'actions' => '<a class="btn btn-primary btn-sm" href="' . e(url('admin/reports', ['new' => 1]) . '#dmca-form') . '">' . icon('plus') . ' Registrar pedido de remoção</a>',
]);
?>
<div class="alert alert-warning dmca-notice" role="note">
  <?= icon('alert') ?> <strong>Direitos autorais:</strong> pedidos de remoção (DMCA / Lei 9.610/98) devem ser tratados com prioridade.
  Remova ou bloqueie o conteúdo indicado assim que o pedido for verificado e responda ao solicitante em <strong>até 48 horas</strong>, mantendo o registro (data, solicitante e providência) neste painel.
  <small style="display:block;margin-top:4px">Orientação operacional; não substitui aconselhamento jurídico.</small>
</div>

<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><ul class="plain-list"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if ($viewId): ?>
  <?php if (!$detail): ?>
    <div class="alert alert-error">Denúncia #<?= $viewId ?> não encontrada.</div>
  <?php else:
      $age = time() - strtotime($detail['created_at']);
      $overdue = $detail['type'] === 'dmca' && $detail['status'] === 'open' && $age > 48 * 3600; ?>
    <section class="panel sys-detail" aria-label="Detalhes da denúncia">
      <div class="page-head">
        <h3 style="margin:0">Denúncia #<?= (int)$detail['id'] ?> · <?= e(REP_TYPES[$detail['type']] ?? $detail['type']) ?> <?= status_badge($detail['status']) ?><?= $overdue ? ' <span class="badge badge-danger">Prazo de 48h excedido</span>' : '' ?></h3>
        <div class="page-actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/reports', array_merge($qBase, $pageQ))) ?>"><?= icon('x') ?> Fechar</a></div>
      </div>
      <dl class="kv">
        <dt>Recebida em</dt><dd><?= e(fmt_date($detail['created_at'], true)) ?> (<?= e(time_ago($detail['created_at'])) ?>)</dd>
        <dt>Motivo</dt><dd><?= e($detail['reason']) ?></dd>
        <dt>Detalhes</dt><dd><?= $detail['details'] !== null && $detail['details'] !== '' ? nl2br(e($detail['details']), false) : '—' ?></dd>
        <dt>Denunciante</dt><dd>
          <?= $detail['reporter_name'] !== '' ? e($detail['reporter_name']) : ($detail['ru_name'] ? e($detail['ru_name']) : 'Anônimo') ?>
          <?php if ($detail['reporter_email'] !== ''): ?> · <a href="mailto:<?= e($detail['reporter_email']) ?>"><?= e($detail['reporter_email']) ?></a><?php endif; ?>
          <?php if ($detail['user_id']): ?> · <a href="<?= e(url('admin/user-edit', ['id' => $detail['user_id']])) ?>">conta #<?= (int)$detail['user_id'] ?></a><?php endif; ?>
        </dd>
        <dt>Alvo</dt><dd><?= rep_target_html($detail) ?></dd>
      </dl>
      <div class="actions-row">
        <?php if ($detail['v_id']): ?><a class="btn btn-soft btn-sm" href="<?= e(video_link(['kind' => $detail['v_kind'], 'slug' => $detail['v_slug']])) ?>" target="_blank" rel="noopener"><?= icon('external') ?> Abrir vídeo</a><?php endif; ?>
        <?php if ($detail['type'] === 'comment' && $detail['c_body'] !== null && $detail['c_status'] !== 'hidden'): ?>
          <?= rep_btn((int)$detail['id'], 'hide_comment', 'Ocultar comentário', 'eye-off', 'btn-soft', $detailQs, 'Ocultar o comentário denunciado e resolver as denúncias abertas dele?') ?>
        <?php endif; ?>
        <?php if ($detail['type'] === 'video' && $detail['v_id'] && $detail['v_status'] !== 'draft'): ?>
          <?= rep_btn((int)$detail['id'], 'unpublish_video', 'Despublicar vídeo', 'ban', 'btn-soft', $detailQs, 'Despublicar (rascunho) o vídeo denunciado e resolver a denúncia?') ?>
        <?php endif; ?>
        <?php if ($detail['status'] === 'open'): ?>
          <?= rep_btn((int)$detail['id'], 'resolve', 'Marcar como resolvida', 'check-circle', 'btn-success', $detailQs) ?>
          <?= rep_btn((int)$detail['id'], 'dismiss', 'Descartar', 'x', 'btn-ghost', $detailQs, 'Descartar esta denúncia sem tomar providências?') ?>
        <?php else: ?>
          <?= rep_btn((int)$detail['id'], 'reopen', 'Reabrir', 'refresh', 'btn-ghost', $detailQs) ?>
        <?php endif; ?>
      </div>
      <?php if ($detail['type'] === 'dmca'): ?>
        <form method="post" class="takedown-box" novalidate>
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$detail['id'] ?>"><input type="hidden" name="action" value="takedown"><input type="hidden" name="qs" value="<?= e($detailQs) ?>">
          <?php if ($detail['v_id']): ?>
            <p><strong>Remover conteúdo:</strong> “<?= e($detail['v_title']) ?>” será despublicado (rascunho), sairá dos destaques e banners, e a denúncia será resolvida. O vídeo pode ser republicado no catálogo se o pedido for contestado.</p>
            <label class="check"><input type="checkbox" name="notify" value="1" checked> Notificar o solicitante por e-mail</label>
            <button class="btn btn-danger btn-sm" type="submit" data-confirm="Remover o conteúdo “<?= e($detail['v_title']) ?>” do catálogo agora?" data-confirm-ok="Remover conteúdo"><?= icon('trash') ?> Remover conteúdo</button>
          <?php else: ?>
            <p class="muted">Nenhum vídeo está vinculado a este pedido. Localize o título em <a href="<?= e(url('admin/videos')) ?>">Filmes e séries</a> e despublique-o manualmente (status “Rascunho”), depois marque este pedido como resolvido.</p>
          <?php endif; ?>
        </form>
      <?php endif; ?>
    </section>
  <?php endif; ?>
<?php endif; ?>

<nav class="tabs" aria-label="Filtro por tipo">
  <a class="tab<?= $type === '' ? ' active' : '' ?>" href="<?= e(url('admin/reports', ['status' => 'open'])) ?>">Abertas (<?= array_sum($openCounts) ?>)</a>
  <?php foreach (REP_TYPES as $k => $l): ?>
    <a class="tab<?= $type === $k ? ' active' : '' ?>" href="<?= e(url('admin/reports', ['type' => $k, 'status' => 'open'])) ?>"><?= e($l) ?> (<?= (int)$openCounts[$k] ?>)</a>
  <?php endforeach; ?>
</nav>

<form class="toolbar" method="get" role="search">
  <div class="search-input"><?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($lp['q']) ?>" placeholder="Buscar por motivo, detalhes ou denunciante" aria-label="Buscar denúncias"></div>
  <select class="select" name="type" aria-label="Tipo"><option value="">Todos os tipos</option><?php foreach (REP_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= $type === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <select class="select" name="status" aria-label="Status"><option value="">Todos os status</option><?php foreach (REP_STATUSES as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <?php if ($targetId): ?><input type="hidden" name="target" value="<?= $targetId ?>"><?php endif; ?>
  <input type="hidden" name="all" value="1">
  <input type="hidden" name="sort" value="<?= e($lp['sort']) ?>"><input type="hidden" name="dir" value="<?= e($lp['dir']) ?>">
  <button class="btn btn-primary btn-sm" type="submit"><?= icon('filter') ?> Filtrar</button>
  <?php if ($targetId): ?><a class="btn btn-ghost btn-sm" href="<?= e($self) ?>">Remover filtro de alvo</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <div class="panel empty-state"><?= icon('flag') ?><p>Nenhuma denúncia encontrada.</p></div>
<?php else: ?>
<div class="table-wrap">
  <table class="table">
    <thead><tr><?= sort_th('#', 'id', $lp, $keep) ?><?= sort_th('Tipo', 'type', $lp, $keep) ?><th>Alvo</th><th>Motivo</th><th>Denunciante</th><?= sort_th('Status', 'status', $lp, $keep) ?><?= sort_th('Data', 'created', $lp, $keep) ?><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?= e(url('admin/reports', array_merge($qBase, $pageQ, ['view' => $r['id']]))) ?>">#<?= (int)$r['id'] ?></a></td>
        <td><span class="badge<?= $r['type'] === 'dmca' ? ' badge-warning' : '' ?>"><?= e(REP_TYPES[$r['type']] ?? $r['type']) ?></span></td>
        <td class="wrap-cell"><?= rep_target_html($r) ?></td>
        <td class="wrap-cell"><?= e(mb_strimwidth($r['reason'], 0, 80, '…')) ?></td>
        <td><?= $r['reporter_name'] !== '' ? e($r['reporter_name']) : ($r['ru_name'] ? e($r['ru_name']) : '—') ?><?= $r['reporter_email'] !== '' ? '<small class="muted" style="display:block">' . e($r['reporter_email']) . '</small>' : '' ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td><?= e(fmt_date($r['created_at'], true)) ?></td>
        <td><div class="actions">
          <a class="btn btn-soft btn-sm" href="<?= e(url('admin/reports', array_merge($qBase, $pageQ, ['view' => $r['id']]))) ?>"><?= icon('eye') ?> Detalhes</a>
          <?php if ($r['status'] === 'open'): ?>
            <?= rep_btn((int)$r['id'], 'resolve', 'Resolver', 'check-circle', 'btn-ghost', $curQs) ?>
            <?= rep_btn((int)$r['id'], 'dismiss', 'Descartar', 'x', 'btn-ghost', $curQs, 'Descartar esta denúncia sem tomar providências?') ?>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= pagination_html($pg, $qBase) ?>
<?php endif; ?>

<details class="form-card dmca-form" id="dmca-form"<?= $openForm ? ' open' : '' ?>>
  <summary><?= icon('file-text') ?> Registrar pedido de remoção (DMCA) manualmente</summary>
  <p class="muted">Use quando o pedido chegar por e-mail ou outro canal. O pedido fica registrado em “Denúncias” e pode ser atendido com “Remover conteúdo”.</p>
  <form method="post" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="create_dmca"><input type="hidden" name="qs" value="<?= e($curQs) ?>">
    <div class="form-row">
      <div class="field"><label for="d-name">Nome do solicitante</label><input class="input" id="d-name" name="name" maxlength="100" required value="<?= e($dmca['name']) ?>"></div>
      <div class="field"><label for="d-email">E-mail do solicitante</label><input class="input" type="email" id="d-email" name="email" maxlength="190" required value="<?= e($dmca['email']) ?>"></div>
    </div>
    <div class="form-row">
      <div class="field"><label for="d-subject">URL ou título do conteúdo</label><input class="input" id="d-subject" name="subject" maxlength="300" required value="<?= e($dmca['subject']) ?>" placeholder="https://…/detalhes.php?slug=… ou título exato"></div>
      <div class="field"><label for="d-vid">ID do vídeo (opcional)</label><input class="input" id="d-vid" name="video_id" inputmode="numeric" maxlength="10" value="<?= e($dmca['video_id']) ?>"><div class="field-hint">Se vazio, tentamos identificar pela URL/título.</div></div>
    </div>
    <div class="field"><label for="d-just">Justificativa / titularidade dos direitos</label><textarea class="textarea" id="d-just" name="justification" rows="5" maxlength="3000" required><?= e($dmca['justification']) ?></textarea></div>
    <button class="btn btn-primary" type="submit"><?= icon('save') ?> Registrar pedido</button>
  </form>
</details>
<?php admin_footer(); ?>
