<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require __DIR__ . '/_catalog.php';
$user = require_admin('banners');

$self = url('admin/banners');
$errors = [];

function banner_link_ok(string $l): bool
{
    if ($l === '') return true;
    if (strlen($l) > 255 || preg_match('/[\s"\'<>\\\\]/', $l)) return false;
    return cat_https_url($l, 255) || (bool)preg_match('#^/(?!/)#', $l);
}

$editId = (int)($_GET['edit'] ?? 0);
$form = ['id' => 0, 'title' => '', 'subtitle' => '', 'video_id' => 0, 'link_url' => '', 'sort_order' => '', 'active' => 1, 'image' => null];

if (is_post()) {
    csrf_check();
    $action = post_str('action', 10);
    $id = (int)($_POST['id'] ?? 0);
    $row = $id ? db_one('SELECT * FROM banners WHERE id = ?', [$id]) : null;

    if ($action === 'delete') {
        if ($row) {
            db_exec('DELETE FROM banners WHERE id = ?', [$id]);
            delete_image($row['image']);
            activity_log('banner.delete', 'banner', $id, $row['title']);
        }
        admin_done('success', 'Banner excluído.', $self);
    }
    if ($action === 'toggle') {
        if ($row) {
            db_exec('UPDATE banners SET active = 1 - active WHERE id = ?', [$id]);
            activity_log('banner.toggle', 'banner', $id);
        }
        admin_done('success', 'Banner atualizado.', $self);
    }
    if ($action === 'save') {
        if ($id && !$row) admin_done('error', 'Banner não encontrado.', $self);
        $title = post_str('title', 120);
        $subtitle = post_str('subtitle', 255);
        $videoId = (int)($_POST['video_id'] ?? 0);
        $link = post_str('link_url', 255);
        $orderRaw = post_str('sort_order', 7);
        $active = !empty($_POST['active']) ? 1 : 0;
        $form = ['id' => $id, 'title' => $title, 'subtitle' => $subtitle, 'video_id' => $videoId, 'link_url' => $link, 'sort_order' => $orderRaw, 'active' => $active, 'image' => $row['image'] ?? null];

        if ($title === '') $errors[] = 'Informe o título do banner.';
        if ($videoId && !db_val('SELECT COUNT(*) FROM videos WHERE id = ?', [$videoId])) $errors[] = 'O título vinculado não existe.';
        if (!banner_link_ok($link)) $errors[] = 'O link deve começar com https:// ou ser um caminho do site (ex.: /planos.php).';
        if ($orderRaw !== '' && !preg_match('/^\d{1,6}$/', $orderRaw)) $errors[] = 'A ordem deve ser um número inteiro.';

        $newImg = null;
        if (!$errors) {
            try {
                $newImg = handle_image_upload('image', 'banner');
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
        if (!$errors) {
            $image = $row['image'] ?? null;
            $oldImg = null;
            if ($newImg) {
                $oldImg = $image;
                $image = $newImg;
            } elseif (!empty($_POST['remove_image'])) {
                $oldImg = $image;
                $image = null;
            }
            $order = $orderRaw !== '' ? (int)$orderRaw : ($row ? (int)$row['sort_order'] : (int)db_val('SELECT COALESCE(MAX(sort_order), 0) FROM banners') + 1);
            try {
                if ($row) {
                    db_exec('UPDATE banners SET title=?, subtitle=?, image=?, video_id=?, link_url=?, sort_order=?, active=? WHERE id=?',
                        [$title, $subtitle, $image, $videoId ?: null, $link !== '' ? $link : null, $order, $active, $id]);
                } else {
                    $id = db_insert('INSERT INTO banners (title, subtitle, image, video_id, link_url, sort_order, active) VALUES (?,?,?,?,?,?,?)',
                        [$title, $subtitle, $image, $videoId ?: null, $link !== '' ? $link : null, $order, $active]);
                }
            } catch (Throwable $e) {
                delete_image($newImg);
                error_log('banners: ' . $e->getMessage());
                $errors[] = 'Não foi possível salvar o banner. Tente novamente.';
            }
            if (!$errors) {
                delete_image($oldImg);
                activity_log($row ? 'banner.update' : 'banner.create', 'banner', $id, $title);
                admin_done('success', $row ? 'Banner atualizado.' : 'Banner criado.', $self);
            }
        }
    } elseif ($action !== '') {
        admin_done('error', 'Ação inválida.', $self);
    }
} elseif ($editId && ($r = db_one('SELECT * FROM banners WHERE id = ?', [$editId]))) {
    $form = ['id' => (int)$r['id'], 'title' => $r['title'], 'subtitle' => $r['subtitle'], 'video_id' => (int)$r['video_id'], 'link_url' => $r['link_url'] ?? '', 'sort_order' => $r['sort_order'], 'active' => (int)$r['active'], 'image' => $r['image']];
}

$banners = db_all('SELECT b.*, v.title AS video_title FROM banners b LEFT JOIN videos v ON v.id = b.video_id ORDER BY b.sort_order, b.id');
$videos = db_all('SELECT id, title, kind, status FROM videos ORDER BY title LIMIT 2000');
$previewImg = img_url($form['image'], $form['title'] ?: 'Banner', 'backdrop');

admin_header('Banners da home', 'banners', [
    'css' => ['admin-catalog.css'],
    'subtitle' => 'Destaques do carrossel da página inicial. Arraste pela alça para ordenar.',
    'actions' => $form['id'] ? '<a class="btn btn-primary" href="' . e($self) . '">' . icon('plus') . ' Novo banner</a>' : '',
]);
?>
<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><strong>Não foi possível salvar:</strong>
    <ul class="error-list"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<div class="form-grid">
  <section class="form-card" aria-labelledby="h-list">
    <h3 id="h-list"><?= icon('image') ?> Banners (<?= count($banners) ?>)</h3>
    <?php if (!$banners): ?>
      <div class="empty-state"><?= icon('image') ?><p>Nenhum banner cadastrado. Sem banners ativos, a home usa os títulos em destaque.</p></div>
    <?php else: ?>
      <ul class="sortable-list" data-reorder="banners" data-parent="0">
        <?php foreach ($banners as $b): $bid = (int)$b['id']; ?>
          <li class="sortable-item<?= (int)$form['id'] === $bid ? ' is-editing' : '' ?>" data-id="<?= $bid ?>">
            <span class="drag-handle" title="Arrastar para reordenar" aria-hidden="true"><?= icon('grip') ?></span>
            <img class="cell-thumb banner-thumb" src="<?= e(img_url($b['image'], $b['title'], 'backdrop')) ?>" alt="" loading="lazy" width="120" height="50">
            <div class="grow">
              <strong><?= e($b['title']) ?></strong>
              <small class="muted d-block"><?= $b['video_title'] ? 'Título: ' . e($b['video_title']) : ($b['link_url'] ? 'Link: ' . e($b['link_url']) : 'Sem destino') ?></small>
              <?= $b['active'] ? '<span class="badge badge-success">Ativo</span>' : '<span class="badge">Inativo</span>' ?>
            </div>
            <form method="post" action="<?= e($self) ?>" class="actions">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= $bid ?>">
              <button type="button" class="icon-btn" data-move="-1" aria-label="Mover <?= e($b['title']) ?> para cima"><?= icon('chevron-up') ?></button>
              <button type="button" class="icon-btn" data-move="1" aria-label="Mover <?= e($b['title']) ?> para baixo"><?= icon('chevron-down') ?></button>
              <button class="icon-btn" type="submit" name="action" value="toggle" title="<?= $b['active'] ? 'Desativar' : 'Ativar' ?>" aria-label="<?= $b['active'] ? 'Desativar' : 'Ativar' ?> <?= e($b['title']) ?>"><?= icon($b['active'] ? 'eye-off' : 'eye') ?></button>
              <a class="icon-btn" href="<?= e(url('admin/banners', ['edit' => $bid])) ?>" aria-label="Editar <?= e($b['title']) ?>"><?= icon('pencil') ?></a>
              <button class="icon-btn" type="submit" name="action" value="delete" aria-label="Excluir <?= e($b['title']) ?>" data-confirm="Excluir o banner “<?= e($b['title']) ?>”?" data-confirm-ok="Excluir"><?= icon('trash') ?></button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <aside>
    <section class="form-card" id="form" aria-labelledby="h-form">
      <h3 id="h-form"><?= icon($form['id'] ? 'pencil' : 'plus') ?> <?= $form['id'] ? 'Editar banner' : 'Novo banner' ?></h3>
      <div class="banner-preview" aria-label="Pré-visualização do banner">
        <img id="bannerPreview" src="<?= e($previewImg) ?>" data-default="<?= e($previewImg) ?>" alt="">
        <div class="banner-preview-text"><strong data-bind="title"><?= e($form['title'] ?: 'Título do banner') ?></strong><span data-bind="subtitle"><?= e($form['subtitle']) ?></span></div>
      </div>
      <form method="post" action="<?= e($self) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
        <div class="field"><label for="b-title">Título *</label><input class="input" id="b-title" name="title" maxlength="120" required value="<?= e($form['title']) ?>" data-bind-to="title"></div>
        <div class="field"><label for="b-sub">Subtítulo</label><input class="input" id="b-sub" name="subtitle" maxlength="255" value="<?= e($form['subtitle']) ?>" data-bind-to="subtitle"></div>
        <div class="field"><label for="b-img">Imagem (recomendada 1920×800)</label>
          <input class="input" id="b-img" type="file" name="image" accept="image/jpeg,image/png,image/webp" data-preview="#bannerPreview">
          <?php if ($form['image']): ?><label class="check"><input type="checkbox" name="remove_image" value="1"> Remover imagem atual</label><?php endif; ?>
          <div class="field-hint">Sem imagem, o banner usa o fundo do título vinculado.</div></div>
        <div class="field"><label for="b-video">Título vinculado</label>
          <select class="select" id="b-video" name="video_id">
            <option value="0">— Nenhum —</option>
            <?php foreach ($videos as $v): ?><option value="<?= (int)$v['id'] ?>"<?= (int)$form['video_id'] === (int)$v['id'] ? ' selected' : '' ?>><?= e($v['title']) ?> (<?= $v['kind'] === 'series' ? 'série' : 'filme' ?><?= $v['status'] !== 'published' ? ', ' . e(['draft' => 'rascunho', 'scheduled' => 'agendado'][$v['status']] ?? $v['status']) : '' ?>)</option><?php endforeach; ?>
          </select>
          <div class="field-hint">Só aparecem na home banners cujo título esteja publicado.</div></div>
        <div class="field"><label for="b-link">Link opcional</label><input class="input" id="b-link" name="link_url" maxlength="255" value="<?= e($form['link_url']) ?>" placeholder="https://… ou /planos.php"></div>
        <div class="form-row">
          <div class="field"><label for="b-order">Ordem</label><input class="input" id="b-order" name="sort_order" type="number" min="0" max="999999" value="<?= e($form['sort_order']) ?>" placeholder="auto"></div>
          <div class="field"><span class="label">Exibição</span><label class="check"><input type="checkbox" name="active" value="1"<?= $form['active'] ? ' checked' : '' ?>> Ativo</label></div>
        </div>
        <button class="btn btn-primary btn-block" type="submit"><?= icon('save') ?> Salvar banner</button>
        <?php if ($form['id']): ?><a class="btn btn-ghost btn-block" style="margin-top:8px" href="<?= e($self) ?>">Cancelar edição</a><?php endif; ?>
      </form>
    </section>
  </aside>
</div>
<?php admin_footer(['js' => ['admin-video.js', 'admin-catalog.js']]); ?>
