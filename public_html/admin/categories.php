<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
$user = require_admin('catalog');

$self = url('admin/categories');

/** Valida os campos do POST. Devolve [dados|null, erro|null]. */
function category_input(int $id): array
{
    $name = post_str('name', 60);
    $desc = post_str('description', 255);
    $order = post_str('sort_order', 7);
    if ($name === '') return [null, 'Informe o nome da categoria.'];
    if ($order !== '' && !preg_match('/^\d{1,6}$/', $order)) return [null, 'A ordem deve ser um número inteiro (0 a 999999).'];
    $slugIn = slugify(post_str('slug', 70) !== '' ? post_str('slug', 70) : $name);
    $slug = unique_slug('categories', substr($slugIn, 0, 60), $id);
    return [['name' => $name, 'slug' => $slug, 'description' => $desc, 'sort_order' => $order === '' ? null : (int)$order, 'show' => !empty($_POST['show_on_home']) ? 1 : 0], null];
}

if (is_post()) {
    csrf_check();
    $action = post_str('action', 10);
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $cat = db_one('SELECT id, name FROM categories WHERE id = ?', [$id]);
        if ($cat) {
            db_exec('DELETE FROM categories WHERE id = ?', [$id]);
            activity_log('category.delete', 'category', $id, $cat['name']);
            admin_done('success', 'Categoria “' . $cat['name'] . '” excluída.', $self);
        }
        admin_done('error', 'Categoria não encontrada.', $self);
    }

    if ($action === 'create' || $action === 'update') {
        if ($action === 'update' && !db_val('SELECT COUNT(*) FROM categories WHERE id = ?', [$id])) admin_done('error', 'Categoria não encontrada.', $self);
        [$d, $err] = category_input($action === 'update' ? $id : 0);
        if ($err) admin_done('error', $err, $self);
        try {
            if ($action === 'create') {
                $order = $d['sort_order'] ?? ((int)db_val('SELECT COALESCE(MAX(sort_order), 0) FROM categories') + 1);
                $id = db_insert('INSERT INTO categories (name, slug, description, sort_order, show_on_home) VALUES (?,?,?,?,?)', [$d['name'], $d['slug'], $d['description'], $order, $d['show']]);
                activity_log('category.create', 'category', $id, $d['name']);
                admin_done('success', 'Categoria criada.', $self);
            }
            db_exec('UPDATE categories SET name = ?, slug = ?, description = ?, sort_order = COALESCE(?, sort_order), show_on_home = ? WHERE id = ?',
                [$d['name'], $d['slug'], $d['description'], $d['sort_order'], $d['show'], $id]);
            activity_log('category.update', 'category', $id, $d['name']);
            admin_done('success', 'Categoria atualizada.', $self . '#cat-' . $id);
        } catch (PDOException $e) {
            admin_done('error', 'Não foi possível salvar: o endereço (slug) já está em uso.', $self);
        }
    }
    admin_done('error', 'Ação inválida.', $self);
}

$cats = db_all('SELECT c.*, (SELECT COUNT(*) FROM video_categories vc WHERE vc.category_id = c.id) AS total FROM categories c ORDER BY c.sort_order, c.name');
$nextOrder = $cats ? max(array_map(fn($c) => (int)$c['sort_order'], $cats)) + 1 : 1;

admin_header('Categorias', 'categories', ['css' => ['admin-catalog.css'], 'subtitle' => count($cats) . ' categoria(s). Arraste pela alça para definir a ordem de exibição.']);
?>
<section class="form-card" aria-labelledby="h-new">
  <h3 id="h-new"><?= icon('plus') ?> Nova categoria</h3>
  <form method="post" action="<?= e($self) ?>" class="cat-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="field"><label for="n-name">Nome *</label><input class="input" id="n-name" name="name" maxlength="60" required></div>
    <div class="field"><label for="n-slug">Slug</label><input class="input" id="n-slug" name="slug" maxlength="70" placeholder="automático"></div>
    <div class="field cat-desc"><label for="n-desc">Descrição</label><input class="input" id="n-desc" name="description" maxlength="255"></div>
    <div class="field cat-order"><label for="n-order">Ordem</label><input class="input" id="n-order" name="sort_order" type="number" min="0" max="999999" value="<?= $nextOrder ?>"></div>
    <div class="field cat-home"><label class="check"><input type="checkbox" name="show_on_home" value="1" checked> Exibir na home</label></div>
    <div class="field"><button class="btn btn-primary" type="submit"><?= icon('plus') ?> Adicionar</button></div>
  </form>
</section>

<section class="form-card" aria-labelledby="h-list">
  <h3 id="h-list"><?= icon('tag') ?> Categorias cadastradas</h3>
  <?php if (!$cats): ?>
    <div class="empty-state"><?= icon('tag') ?><p>Nenhuma categoria cadastrada.</p></div>
  <?php else: ?>
    <ul class="sortable-list" data-reorder="categories" data-parent="0" data-handle-only>
      <?php foreach ($cats as $c): $cid = (int)$c['id']; ?>
        <li class="sortable-item" id="cat-<?= $cid ?>" data-id="<?= $cid ?>">
          <span class="drag-handle" title="Arrastar para reordenar" aria-hidden="true"><?= icon('grip') ?></span>
          <form method="post" action="<?= e($self) ?>" class="cat-form grow">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>">
            <div class="field"><label for="c<?= $cid ?>-name">Nome</label><input class="input" id="c<?= $cid ?>-name" name="name" maxlength="60" required value="<?= e($c['name']) ?>"></div>
            <div class="field"><label for="c<?= $cid ?>-slug">Slug</label><input class="input" id="c<?= $cid ?>-slug" name="slug" maxlength="70" value="<?= e($c['slug']) ?>"></div>
            <div class="field cat-desc"><label for="c<?= $cid ?>-desc">Descrição</label><input class="input" id="c<?= $cid ?>-desc" name="description" maxlength="255" value="<?= e($c['description']) ?>"></div>
            <div class="field cat-order"><label for="c<?= $cid ?>-order">Ordem</label><input class="input" id="c<?= $cid ?>-order" name="sort_order" type="number" min="0" max="999999" value="<?= (int)$c['sort_order'] ?>"></div>
            <div class="field cat-home"><label class="check"><input type="checkbox" name="show_on_home" value="1"<?= $c['show_on_home'] ? ' checked' : '' ?>> Na home</label></div>
            <div class="field cat-count"><span class="badge" title="Títulos nesta categoria"><?= (int)$c['total'] ?> título(s)</span></div>
            <div class="field cat-actions">
              <button class="btn btn-soft btn-sm" type="submit" name="action" value="update"><?= icon('save') ?> Salvar</button>
              <button class="btn btn-ghost btn-sm" type="submit" name="action" value="delete" formnovalidate aria-label="Excluir <?= e($c['name']) ?>" data-confirm="Excluir a categoria “<?= e($c['name']) ?>”? Os <?= (int)$c['total'] ?> título(s) vinculados não serão apagados, apenas desvinculados." data-confirm-ok="Excluir"><?= icon('trash') ?></button>
              <button type="button" class="icon-btn" data-move="-1" aria-label="Mover <?= e($c['name']) ?> para cima"><?= icon('chevron-up') ?></button>
              <button type="button" class="icon-btn" data-move="1" aria-label="Mover <?= e($c['name']) ?> para baixo"><?= icon('chevron-down') ?></button>
            </div>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
<?php admin_footer(['js' => ['admin-catalog.js']]); ?>
