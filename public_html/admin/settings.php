<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
require PRIVATE_PATH . '/includes/admin_layout.php';
require PRIVATE_PATH . '/includes/admin_system.php';
$user = require_admin('settings');

const SET_TABS = [
    'geral' => ['Geral', 'settings'], 'aparencia' => ['Aparência', 'image'], 'email' => ['E-mail', 'mail'], 'pagamentos' => ['Pagamentos', 'credit-card'],
    'seo' => ['SEO', 'globe'], 'legal' => ['Legal', 'file-text'], 'avancado' => ['Avançado', 'server'],
];

/** Valor bruto da configuração (setting() devolve o padrão quando o valor é vazio). */
function s_raw(string $k, string $d = ''): string
{
    $a = settings_store();
    return isset($a[$k]) ? (string)$a[$k] : $d;
}

/** Grava só o que mudou; devolve as chaves alteradas. */
function s_save(array $pairs): array
{
    $changed = [];
    foreach ($pairs as $k => $v) {
        if (s_raw($k) !== (string)$v) {
            set_setting($k, (string)$v);
            $changed[] = $k;
        }
    }
    return $changed;
}

function s_flag(array $src, string $k): string
{
    return !empty($src[$k]) ? '1' : '0';
}

$tab = is_post() ? post_str('tab', 12) : get_str('tab', 12);
if (!isset(SET_TABS[$tab])) $tab = 'geral';
$self = url('admin/settings', ['tab' => $tab]);
$errors = [];
$posted = false;

if (is_post()) {
    csrf_check();
    $action = post_str('action', 12);
    $posted = true;
    $pairs = [];
    $newFiles = [];
    $oldFiles = [];

    if ($action === 'test_mail') {
        $to = mb_strtolower(post_str('test_to', 190));
        if (!valid_email($to)) admin_done('error', 'Informe um e-mail de destino válido para o teste.', $self);
        if (!rate_limit('admin-test-mail', 5, 300)) admin_done('error', 'Muitos testes seguidos. Aguarde alguns minutos.', $self);
        $html = mail_template('E-mail de teste', '<p>Se você está lendo esta mensagem, o envio de e-mails do ' . e(site_name()) . ' está funcionando.</p>');
        try {
            if (setting('smtp_host')) smtp_send($to, 'Teste de e-mail - ' . site_name(), $html, mail_from_address(), setting('mail_from_name', site_name()));
            elseif (!send_mail($to, 'Teste de e-mail - ' . site_name(), $html)) throw new RuntimeException('a função mail() do PHP falhou. Configure um servidor SMTP.');
            activity_log('settings.test_mail', 'settings', null, 'Teste de e-mail enviado');
            admin_done('success', 'E-mail de teste enviado para ' . $to . '. Verifique também a caixa de spam.', $self);
        } catch (Throwable $ex) {
            secure_log('mail', 'Teste de e-mail falhou: ' . $ex->getMessage());
            admin_done('error', 'Falha ao enviar: ' . mb_substr($ex->getMessage(), 0, 200), $self);
        }
    }

    switch ($tab) {
        case 'geral':
            $name = post_str('site_name', 60);
            $tagline = post_str('site_tagline', 160);
            $contact = mb_strtolower(post_str('contact_email', 190));
            if (mb_strlen($name) < 2) $errors[] = 'Informe o nome do site (2 a 60 caracteres).';
            if ($contact !== '' && !valid_email($contact)) $errors[] = 'O e-mail de contato é inválido.';
            $pairs = ['site_name' => $name, 'site_tagline' => $tagline, 'contact_email' => $contact,
                'allow_registration' => s_flag($_POST, 'allow_registration'), 'require_email_verification' => s_flag($_POST, 'require_email_verification'),
                'maintenance' => s_flag($_POST, 'maintenance')];
            break;

        case 'aparencia':
            foreach (['accent_color' => 'cor de destaque', 'accent_color_2' => '2ª cor'] as $k => $label) {
                $c = post_str($k, 7);
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $c)) $errors[] = "A $label deve estar no formato #RRGGBB.";
                $pairs[$k] = strtoupper($c);
            }
            $theme = post_str('default_theme', 5);
            if (!in_array($theme, ['dark', 'light'], true)) $errors[] = 'Tema padrão inválido.';
            $pairs['default_theme'] = $theme;
            foreach (['logo' => 'logo', 'favicon' => 'favicon'] as $field => $preset) {
                try {
                    $new = $errors ? null : handle_image_upload($field, $preset);
                } catch (Throwable $ex) {
                    $errors[] = ($field === 'logo' ? 'Logo: ' : 'Favicon: ') . $ex->getMessage();
                    $new = null;
                }
                $current = s_raw($field);
                if ($new) {
                    $newFiles[] = $new;
                    $oldFiles[] = $current;
                    $pairs[$field] = $new;
                } elseif (!empty($_POST['remove_' . $field])) {
                    $oldFiles[] = $current;
                    $pairs[$field] = '';
                }
            }
            break;

        case 'email':
            $host = post_str('smtp_host', 190);
            $port = (int)($_POST['smtp_port'] ?? 0);
            $secure = post_str('smtp_secure', 4);
            $from = mb_strtolower(post_str('mail_from', 190));
            if ($host !== '' && !preg_match('/^[A-Za-z0-9.\-]+$/', $host)) $errors[] = 'Servidor SMTP inválido.';
            if ($port < 1 || $port > 65535) $errors[] = 'Porta SMTP inválida.';
            if (!in_array($secure, ['tls', 'ssl', 'none'], true)) $errors[] = 'Segurança SMTP inválida.';
            if ($from !== '' && !valid_email($from)) $errors[] = 'O e-mail remetente é inválido.';
            $pairs = ['smtp_host' => $host, 'smtp_port' => (string)$port, 'smtp_user' => post_str('smtp_user', 190), 'smtp_secure' => $secure,
                'mail_from' => $from, 'mail_from_name' => post_str('mail_from_name', 80)];
            $pass = (string)($_POST['smtp_pass'] ?? '');
            if (strlen($pass) > 200) $errors[] = 'Senha SMTP longa demais.';
            elseif ($pass !== '') $pairs['smtp_pass'] = $pass;
            elseif (!empty($_POST['clear_smtp_pass'])) $pairs['smtp_pass'] = '';
            break;

        case 'pagamentos':
            $mode = post_str('payment_mode', 12);
            if (!in_array($mode, ['manual', 'mercadopago'], true)) $errors[] = 'Modo de pagamento inválido.';
            $pix = post_str('pix_key', 140);
            if (preg_match('/[\x00-\x1F\x7F]/', $pix)) $errors[] = 'A chave PIX contém caracteres inválidos.';
            $pairs = ['payment_mode' => $mode, 'pix_key' => $pix, 'pix_instructions' => post_str('pix_instructions', 500)];
            $token = trim((string)($_POST['mp_access_token'] ?? ''));
            $secret = trim((string)($_POST['mp_webhook_secret'] ?? ''));
            if ($token !== '') {
                if (!preg_match('/^[A-Za-z0-9_\-]{10,300}$/', $token)) $errors[] = 'Access Token do Mercado Pago em formato inválido.';
                else $pairs['mp_access_token'] = $token;
            } elseif (!empty($_POST['clear_mp_access_token'])) $pairs['mp_access_token'] = '';
            if ($secret !== '') {
                if (!preg_match('/^\S{8,200}$/', $secret)) $errors[] = 'Webhook secret em formato inválido.';
                else $pairs['mp_webhook_secret'] = $secret;
            } elseif (!empty($_POST['clear_mp_webhook_secret'])) $pairs['mp_webhook_secret'] = '';
            $finalToken = array_key_exists('mp_access_token', $pairs) ? $pairs['mp_access_token'] : s_raw('mp_access_token');
            if ($mode === 'mercadopago' && $finalToken === '') $errors[] = 'Para usar o Mercado Pago, informe o Access Token.';
            break;

        case 'seo':
            $pairs = ['seo_description' => post_str('seo_description', 300)];
            break;

        case 'legal':
            foreach (['terms_text', 'privacy_text'] as $k) {
                $t = str_replace(["\r\n", "\r"], "\n", post_str($k, 30000));
                if (strlen($t) > 60000) $errors[] = 'Texto longo demais.';
                $pairs[$k] = $t;
            }
            break;

        case 'avancado':
            $pairs = ['pseudo_cron' => s_flag($_POST, 'pseudo_cron')];
            break;
    }

    if (!$errors) {
        $changed = s_save($pairs);
        foreach ($oldFiles as $old) if ($old !== '' && !in_array($old, $newFiles, true)) delete_image($old);
        activity_log('settings.update', 'settings', null, 'Aba: ' . $tab . '; alterados: ' . ($changed ? implode(', ', $changed) : 'nenhum'));
        admin_done('success', $changed ? 'Configurações salvas.' : 'Nenhuma alteração para salvar.', $self);
    }
    foreach ($newFiles as $nf) delete_image($nf);
}

/** Valor de campo: o enviado (se houve erro de validação) ou o salvo. */
function fv(string $k, string $d = ''): string
{
    global $posted;
    if ($posted && isset($_POST[$k]) && is_string($_POST[$k])) return $_POST[$k];
    return s_raw($k, $d);
}

function fchk(string $k, string $d = '0'): bool
{
    global $posted;
    return $posted ? !empty($_POST[$k]) : s_raw($k, $d) === '1';
}

function secret_hint(string $k): string
{
    return s_raw($k) !== '' ? '<span class="badge badge-success">Definido</span> Deixe em branco para manter o valor atual.' : '<span class="badge">Não definido</span>';
}

$accent = safe_color(fv('accent_color', '#E50914'), '#E50914');
$accent2 = safe_color(fv('accent_color_2', '#FF4D6D'), '#FF4D6D');
$theme = fv('default_theme', 'dark') === 'light' ? 'light' : 'dark';
$lastCron = db_val("SELECT last_run FROM cron_lock WHERE name = 'main'");

admin_header('Configurações', 'settings', ['css' => ['admin-system.css'], 'subtitle' => 'Ajustes gerais do site. Valores secretos nunca são exibidos.']);
?>
<nav class="tabs" aria-label="Seções de configuração">
  <?php foreach (SET_TABS as $k => [$label, $ic]): ?>
    <a class="tab<?= $tab === $k ? ' active' : '' ?>" href="<?= e(url('admin/settings', ['tab' => $k])) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= icon($ic, 'icon-sm') ?> <?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><ul class="plain-list"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if ($tab === 'geral'): ?>
<form class="form-card settings-form" method="post" novalidate>
  <h3><?= icon('settings') ?> Informações gerais</h3>
  <?= csrf_field() ?><input type="hidden" name="tab" value="geral">
  <div class="form-row">
    <div class="field"><label for="site_name">Nome do site</label><input class="input" id="site_name" name="site_name" maxlength="60" required value="<?= e(fv('site_name', 'ITAFLIX')) ?>"></div>
    <div class="field"><label for="contact_email">E-mail de contato</label><input class="input" type="email" id="contact_email" name="contact_email" maxlength="190" value="<?= e(fv('contact_email')) ?>"></div>
  </div>
  <div class="field"><label for="site_tagline">Slogan</label><input class="input" id="site_tagline" name="site_tagline" maxlength="160" value="<?= e(fv('site_tagline')) ?>"></div>
  <div class="check-list">
    <label class="check"><input type="checkbox" name="allow_registration" value="1"<?= fchk('allow_registration', '1') ? ' checked' : '' ?>> Permitir novos cadastros</label>
    <label class="check"><input type="checkbox" name="require_email_verification" value="1"<?= fchk('require_email_verification') ? ' checked' : '' ?>> Exigir confirmação de e-mail para entrar</label>
    <label class="check"><input type="checkbox" name="maintenance" value="1"<?= fchk('maintenance') ? ' checked' : '' ?>> <strong>Modo manutenção</strong> (visitantes veem aviso 503; Administradores continuam acessando)</label>
  </div>
  <?php if (s_raw('maintenance') === '1'): ?><div class="alert alert-warning"><?= icon('alert') ?> O site está em <strong>modo manutenção</strong> neste momento.</div><?php endif; ?>
  <button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar</button>
</form>

<?php elseif ($tab === 'aparencia'): ?>
<form class="form-grid settings-form" method="post" enctype="multipart/form-data" novalidate data-preview-form>
  <?= csrf_field() ?><input type="hidden" name="tab" value="aparencia">
  <div>
    <div class="form-card">
      <h3><?= icon('image') ?> Identidade visual</h3>
      <div class="form-row">
        <div class="field">
          <label for="logo">Logo (PNG, JPG ou WebP, até 8 MB)</label>
          <input class="input" type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp" data-preview-img="#pvLogo">
          <?php if (s_raw('logo') !== ''): ?><label class="check"><input type="checkbox" name="remove_logo" value="1"> Remover logo atual</label><?php endif; ?>
        </div>
        <div class="field">
          <label for="favicon">Favicon (quadrado, PNG/JPG/WebP)</label>
          <input class="input" type="file" id="favicon" name="favicon" accept="image/png,image/jpeg,image/webp" data-preview-img="#pvFav">
          <?php if (s_raw('favicon') !== ''): ?><label class="check"><input type="checkbox" name="remove_favicon" value="1"> Remover favicon atual</label><?php endif; ?>
        </div>
      </div>
      <div class="form-row">
        <div class="field"><label for="accent_color">Cor de destaque</label>
          <div class="color-pair"><input type="color" id="accent_color" name="accent_color" value="<?= e($accent) ?>" data-pv="--accent"><input class="input mono" type="text" value="<?= e($accent) ?>" maxlength="7" aria-label="Código hexadecimal da cor de destaque" data-hex-for="accent_color"></div></div>
        <div class="field"><label for="accent_color_2">2ª cor (gradiente)</label>
          <div class="color-pair"><input type="color" id="accent_color_2" name="accent_color_2" value="<?= e($accent2) ?>" data-pv="--accent-2"><input class="input mono" type="text" value="<?= e($accent2) ?>" maxlength="7" aria-label="Código hexadecimal da segunda cor" data-hex-for="accent_color_2"></div></div>
        <div class="field"><label for="default_theme">Tema padrão</label>
          <select class="select" id="default_theme" name="default_theme" data-pv-theme><option value="dark"<?= $theme === 'dark' ? ' selected' : '' ?>>Escuro</option><option value="light"<?= $theme === 'light' ? ' selected' : '' ?>>Claro</option></select></div>
      </div>
      <button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar aparência</button>
    </div>
  </div>
  <aside>
    <div class="form-card">
      <h3><?= icon('eye') ?> Pré-visualização</h3>
      <div class="theme-preview" id="themePreview" data-theme="<?= e($theme) ?>" style="--accent:<?= e($accent) ?>;--accent-2:<?= e($accent2) ?>">
        <div class="pv-nav">
          <?php if (s_raw('logo') !== ''): ?><img id="pvLogo" class="pv-logo" src="<?= e(img_url(s_raw('logo'))) ?>" alt="Logo atual">
          <?php else: ?><img id="pvLogo" class="pv-logo hidden" alt="Pré-visualização do logo"><span class="pv-logo-text" id="pvLogoText"><?= e(strtoupper(site_name())) ?></span><?php endif; ?>
          <?php if (s_raw('favicon') !== ''): ?><img id="pvFav" class="pv-fav" src="<?= e(img_url(s_raw('favicon'))) ?>" alt="Favicon atual">
          <?php else: ?><img id="pvFav" class="pv-fav hidden" alt="Pré-visualização do favicon"><?php endif; ?>
        </div>
        <div class="pv-hero"><strong>Título em destaque</strong><span>Descrição curta do filme ou série.</span>
          <span class="btn btn-primary btn-sm pv-btn"><?= icon('play') ?> Assistir</span></div>
        <div class="pv-row"><span class="pv-chip">Ação</span><span class="pv-chip active">Drama</span><span class="pv-chip">Comédia</span></div>
      </div>
      <p class="field-hint">A pré-visualização é atualizada ao vivo e só é aplicada ao site depois de salvar.</p>
    </div>
  </aside>
</form>

<?php elseif ($tab === 'email'): ?>
<form class="form-card settings-form" method="post" novalidate>
  <h3><?= icon('mail') ?> Servidor de e-mail (SMTP)</h3>
  <p class="muted">Sem servidor SMTP, o sistema usa a função <code>mail()</code> do PHP (menos confiável na hospedagem compartilhada). Recomenda-se usar o SMTP da própria conta de e-mail do domínio.</p>
  <?= csrf_field() ?><input type="hidden" name="tab" value="email">
  <div class="form-row">
    <div class="field"><label for="smtp_host">Servidor SMTP</label><input class="input" id="smtp_host" name="smtp_host" maxlength="190" value="<?= e(fv('smtp_host')) ?>" placeholder="mail.seudominio.com.br" autocomplete="off"></div>
    <div class="field"><label for="smtp_port">Porta</label><input class="input" type="number" id="smtp_port" name="smtp_port" min="1" max="65535" value="<?= e(fv('smtp_port', '587')) ?>"></div>
    <div class="field"><label for="smtp_secure">Segurança</label>
      <select class="select" id="smtp_secure" name="smtp_secure"><?php foreach (['tls' => 'TLS / STARTTLS (587)', 'ssl' => 'SSL (465)', 'none' => 'Nenhuma (25)'] as $k => $l): ?><option value="<?= $k ?>"<?= fv('smtp_secure', 'tls') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="smtp_user">Usuário</label><input class="input" id="smtp_user" name="smtp_user" maxlength="190" value="<?= e(fv('smtp_user')) ?>" autocomplete="off"></div>
    <div class="field"><label for="smtp_pass">Senha</label><input class="input" type="password" id="smtp_pass" name="smtp_pass" maxlength="200" value="" autocomplete="new-password" placeholder="<?= s_raw('smtp_pass') !== '' ? '••••••••••••' : '' ?>">
      <div class="field-hint"><?= secret_hint('smtp_pass') ?></div>
      <?php if (s_raw('smtp_pass') !== ''): ?><label class="check"><input type="checkbox" name="clear_smtp_pass" value="1"> Remover senha salva</label><?php endif; ?></div>
  </div>
  <div class="form-row">
    <div class="field"><label for="mail_from">E-mail remetente</label><input class="input" type="email" id="mail_from" name="mail_from" maxlength="190" value="<?= e(fv('mail_from')) ?>" placeholder="nao-responda@seudominio.com.br"></div>
    <div class="field"><label for="mail_from_name">Nome do remetente</label><input class="input" id="mail_from_name" name="mail_from_name" maxlength="80" value="<?= e(fv('mail_from_name', site_name())) ?>"></div>
  </div>
  <button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar e-mail</button>
</form>
<form class="form-card settings-form" method="post" novalidate>
  <h3><?= icon('arrow-right') ?> Enviar e-mail de teste</h3>
  <p class="muted">Usa as configurações já <strong>salvas</strong>. Salve antes de testar.</p>
  <?= csrf_field() ?><input type="hidden" name="tab" value="email"><input type="hidden" name="action" value="test_mail">
  <div class="inline-row">
    <div class="field grow"><label for="test_to">Enviar para</label><input class="input" type="email" id="test_to" name="test_to" maxlength="190" required value="<?= e($user['email']) ?>"></div>
    <button class="btn btn-soft" type="submit"><?= icon('mail') ?> Enviar e-mail de teste</button>
  </div>
</form>

<?php elseif ($tab === 'pagamentos'): ?>
<form class="form-card settings-form" method="post" novalidate>
  <h3><?= icon('credit-card') ?> Pagamentos</h3>
  <?= csrf_field() ?><input type="hidden" name="tab" value="pagamentos">
  <div class="field"><label for="payment_mode">Modo de pagamento</label>
    <select class="select" id="payment_mode" name="payment_mode">
      <option value="manual"<?= fv('payment_mode', 'manual') === 'manual' ? ' selected' : '' ?>>Manual (PIX com aprovação pela equipe)</option>
      <option value="mercadopago"<?= fv('payment_mode', 'manual') === 'mercadopago' ? ' selected' : '' ?>>Mercado Pago (PIX automático)</option>
    </select>
    <?php if (!function_exists('curl_init')): ?><div class="field-error">A extensão cURL não está ativa: o Mercado Pago não funcionará neste servidor.</div><?php endif; ?></div>
  <div class="form-row">
    <div class="field"><label for="pix_key">Chave PIX</label><input class="input" id="pix_key" name="pix_key" maxlength="140" value="<?= e(fv('pix_key')) ?>" autocomplete="off"></div>
  </div>
  <div class="field"><label for="pix_instructions">Instruções de pagamento (exibidas ao cliente)</label><textarea class="textarea" id="pix_instructions" name="pix_instructions" rows="3" maxlength="500"><?= e(fv('pix_instructions')) ?></textarea></div>
  <h3 class="sub-h"><?= icon('key') ?> Mercado Pago</h3>
  <div class="form-row">
    <div class="field"><label for="mp_access_token">Access Token</label><input class="input" type="password" id="mp_access_token" name="mp_access_token" maxlength="300" value="" autocomplete="new-password" placeholder="<?= s_raw('mp_access_token') !== '' ? '••••••••••••' : 'APP_USR-…' ?>">
      <div class="field-hint"><?= secret_hint('mp_access_token') ?></div>
      <?php if (s_raw('mp_access_token') !== ''): ?><label class="check"><input type="checkbox" name="clear_mp_access_token" value="1"> Remover token salvo</label><?php endif; ?></div>
    <div class="field"><label for="mp_webhook_secret">Webhook secret (assinatura)</label><input class="input" type="password" id="mp_webhook_secret" name="mp_webhook_secret" maxlength="200" value="" autocomplete="new-password" placeholder="<?= s_raw('mp_webhook_secret') !== '' ? '••••••••••••' : '' ?>">
      <div class="field-hint"><?= secret_hint('mp_webhook_secret') ?></div>
      <?php if (s_raw('mp_webhook_secret') !== ''): ?><label class="check"><input type="checkbox" name="clear_mp_webhook_secret" value="1"> Remover secret salvo</label><?php endif; ?></div>
  </div>
  <div class="field"><label for="webhook_url">URL do webhook (cadastre no painel do Mercado Pago, evento “Pagamentos”)</label>
    <div class="inline-row"><input class="input mono" id="webhook_url" type="text" readonly value="<?= e(base_url() . '/api/webhook.php') ?>">
      <button class="btn btn-soft btn-sm" type="button" data-copy="#webhook_url"><?= icon('copy') ?> Copiar</button></div>
    <?php if (!is_https()): ?><div class="field-error">O Mercado Pago exige HTTPS para notificações. Ative o SSL no domínio.</div><?php endif; ?></div>
  <button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar pagamentos</button>
</form>

<?php elseif ($tab === 'seo'): ?>
<form class="form-card settings-form" method="post" novalidate>
  <h3><?= icon('globe') ?> SEO</h3>
  <?= csrf_field() ?><input type="hidden" name="tab" value="seo">
  <div class="field"><label for="seo_description">Descrição padrão (meta description)</label>
    <textarea class="textarea" id="seo_description" name="seo_description" rows="3" maxlength="300" data-count="#seoCount"><?= e(fv('seo_description')) ?></textarea>
    <div class="field-hint">Usada nas páginas sem descrição própria. Ideal: até 160 caracteres. <span id="seoCount"><?= mb_strlen(fv('seo_description')) ?></span>/300</div></div>
  <button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar SEO</button>
</form>

<?php elseif ($tab === 'legal'): ?>
<form class="form-card settings-form" method="post" novalidate>
  <h3><?= icon('file-text') ?> Textos legais</h3>
  <p class="muted">Texto simples. Separe os parágrafos com uma linha em branco. Se ficar vazio, as páginas públicas mostram o texto padrão.</p>
  <?= csrf_field() ?><input type="hidden" name="tab" value="legal">
  <div class="field"><label for="terms_text">Termos de uso</label><textarea class="textarea tall" id="terms_text" name="terms_text" rows="12"><?= e(fv('terms_text')) ?></textarea></div>
  <div class="field"><label for="privacy_text">Política de privacidade</label><textarea class="textarea tall" id="privacy_text" name="privacy_text" rows="12"><?= e(fv('privacy_text')) ?></textarea></div>
  <button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar textos</button>
</form>

<?php elseif ($tab === 'avancado'): ?>
<form class="form-card settings-form" method="post" novalidate>
  <h3><?= icon('server') ?> Avançado</h3>
  <?= csrf_field() ?><input type="hidden" name="tab" value="avancado">
  <label class="check"><input type="checkbox" name="pseudo_cron" value="1"<?= fchk('pseudo_cron', '1') ? ' checked' : '' ?>> <strong>Pseudo-cron</strong> — executa as tarefas agendadas (publicar títulos agendados, expirar assinaturas, limpeza) durante visitas ao site</label>
  <p class="field-hint">Desative apenas se configurar um cron real no painel da hospedagem apontando para <code>itaflix_private/cron.php</code>.</p>
  <p class="muted">Última execução: <strong><?= $lastCron ? e(fmt_date($lastCron, true)) : 'nunca' ?></strong> · <a href="<?= e(url('admin/diagnostics')) ?>">Executar agora no Diagnóstico</a></p>
  <button class="btn btn-primary" type="submit"><?= icon('save') ?> Salvar</button>
</form>
<?php endif; ?>
<?php admin_footer(['js' => ['admin-settings.js']]); ?>
