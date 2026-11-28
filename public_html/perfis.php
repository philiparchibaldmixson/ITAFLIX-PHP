<?php
require __DIR__ . '/boot.php';
$user = require_login();
$next = safe_next($_GET['next'] ?? $_POST['next'] ?? '');
$manage = isset($_GET['gerenciar']);
$profiles = user_profiles((int)$user['id']);
$maxProfiles = max_profiles((int)$user['plan_level']);
$self = url('perfis');

if (is_post()) {
    csrf_check();
    $action = post_str('action', 20);
    $pid = (int)($_POST['profile_id'] ?? 0);
    $name = post_str('name', 40);
    $avatar = in_array($_POST['avatar'] ?? '', AVATAR_KEYS, true) ? $_POST['avatar'] : 'a1';
    $kids = !empty($_POST['is_kids']) ? 1 : 0;
    if ($action === 'select') {
        if (select_profile($pid)) redirect($next);
        flash('error', 'Perfil inválido.');
        redirect($self);
    }
    if ($action === 'create') {
        if (count($profiles) >= $maxProfiles) flash('error', "Seu plano permite até $maxProfiles perfis. Faça upgrade para adicionar mais.");
        elseif (mb_strlen($name) < 1) flash('error', 'Informe um nome para o perfil.');
        else {
            db_exec('INSERT INTO profiles (user_id, name, avatar, is_kids) VALUES (?,?,?,?)', [$user['id'], $name, $avatar, $kids]);
            flash('success', 'Perfil criado.');
        }
        redirect($self . '?gerenciar=1');
    }
    if ($action === 'update') {
        if (mb_strlen($name) < 1) flash('error', 'Informe um nome para o perfil.');
        else {
            db_exec('UPDATE profiles SET name = ?, avatar = ?, is_kids = ? WHERE id = ? AND user_id = ?', [$name, $avatar, $kids, $pid, $user['id']]);
            flash('success', 'Perfil atualizado.');
        }
        redirect($self . '?gerenciar=1');
    }
    if ($action === 'delete') {
        if (count($profiles) <= 1) flash('error', 'Você precisa manter pelo menos um perfil.');
        else {
            db_exec('DELETE FROM profiles WHERE id = ? AND user_id = ?', [$pid, $user['id']]);
            if (($_SESSION['profile_id'] ?? 0) == $pid) unset($_SESSION['profile_id']);
            flash('success', 'Perfil removido.');
        }
        redirect($self . '?gerenciar=1');
    }
}

// Com um único perfil e fora do modo de gerenciamento, entra direto.
if (!$manage && count($profiles) === 1) {
    select_profile((int)$profiles[0]['id']);
    redirect($next);
}

$editId = (int)($_GET['editar'] ?? 0);
$editing = null;
foreach ($profiles as $p) if ((int)$p['id'] === $editId) $editing = $p;
$adding = isset($_GET['novo']) && count($profiles) < $maxProfiles;

page_header(['title' => $manage ? 'Gerenciar perfis' : 'Quem está assistindo?', 'noindex' => true, 'private' => true, 'body_class' => 'profiles-body', 'bare' => true]);
?>
<div class="profiles-wrap">
  <a class="logo auth-logo" href="<?= url('home') ?>"><?= logo_html() ?></a>
  <h1 class="profiles-title"><?= $manage ? 'Gerenciar perfis' : 'Quem está assistindo?' ?></h1>

  <?php if ($editing || $adding): ?>
    <form method="post" class="panel profile-form" data-no-lock>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
      <input type="hidden" name="profile_id" value="<?= (int)($editing['id'] ?? 0) ?>">
      <h2><?= $editing ? 'Editar perfil' : 'Novo perfil' ?></h2>
      <div class="field"><label for="pname">Nome</label><input class="input" id="pname" name="name" maxlength="40" required value="<?= e($editing['name'] ?? '') ?>" autofocus></div>
      <div class="field"><span class="label">Avatar</span>
        <div class="avatar-picker">
          <?php foreach (AVATAR_KEYS as $k): ?>
            <label><input type="radio" name="avatar" value="<?= $k ?>" <?= ($editing['avatar'] ?? 'a1') === $k ? 'checked' : '' ?>><?= avatar_html($k, $editing['name'] ?? 'A') ?></label>
          <?php endforeach; ?>
        </div>
      </div>
      <label class="check"><input type="checkbox" name="is_kids" value="1" <?= !empty($editing['is_kids']) ? 'checked' : '' ?>> Perfil infantil (somente conteúdo Livre e 10 anos)</label>
      <div class="profile-form-actions">
        <button class="btn btn-primary" type="submit">Salvar</button>
        <a class="btn btn-ghost" href="<?= e($self . '?gerenciar=1') ?>">Cancelar</a>
      </div>
    </form>
    <?php if ($editing && count($profiles) > 1): ?>
      <form method="post" class="center" style="margin-top:14px">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="profile_id" value="<?= (int)$editing['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit" data-confirm="Excluir o perfil '<?= e($editing['name']) ?>' e todo o seu histórico e Minha Lista?" data-confirm-ok="Excluir"><?= icon('trash') ?> Excluir perfil</button>
      </form>
    <?php endif; ?>
  <?php else: ?>
    <div class="profiles-grid">
      <?php foreach ($profiles as $p): ?>
        <?php if ($manage): ?>
          <a class="profile-tile" href="<?= e($self . '?gerenciar=1&editar=' . (int)$p['id']) ?>">
            <span class="profile-avatar manage"><?= avatar_html($p['avatar'], $p['name'], 'avatar-lg') ?><span class="profile-edit"><?= icon('pencil') ?></span></span>
            <span class="profile-name"><?= e($p['name']) ?></span><?php if ($p['is_kids']): ?><span class="badge badge-info">Infantil</span><?php endif; ?>
          </a>
        <?php else: ?>
          <form method="post" class="profile-tile-form" data-no-lock>
            <?= csrf_field() ?><input type="hidden" name="action" value="select"><input type="hidden" name="profile_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="next" value="<?= e($next) ?>">
            <button class="profile-tile" type="submit">
              <span class="profile-avatar"><?= avatar_html($p['avatar'], $p['name'], 'avatar-lg') ?></span>
              <span class="profile-name"><?= e($p['name']) ?></span><?php if ($p['is_kids']): ?><span class="badge badge-info">Infantil</span><?php endif; ?>
            </button>
          </form>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if (count($profiles) < $maxProfiles): ?>
        <a class="profile-tile" href="<?= e($self . '?gerenciar=1&novo=1') ?>">
          <span class="profile-avatar add"><span class="avatar avatar-lg add-avatar"><?= icon('plus', 'icon-lg') ?></span></span>
          <span class="profile-name">Adicionar perfil</span>
        </a>
      <?php endif; ?>
    </div>
    <p class="center">
      <?php if ($manage): ?><a class="btn btn-primary" href="<?= e($self) ?>">Concluído</a>
      <?php else: ?><a class="btn btn-ghost" href="<?= e($self . '?gerenciar=1') ?>">Gerenciar perfis</a><?php endif; ?>
    </p>
  <?php endif; ?>
</div>
<?php
page_footer(['bare' => true]);
