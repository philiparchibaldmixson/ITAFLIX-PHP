<?php
require __DIR__ . '/boot.php';

$subjects = ['duvida' => 'Dúvida geral', 'suporte' => 'Suporte técnico', 'pagamento' => 'Pagamento / plano', 'dmca' => 'Direitos autorais (DMCA)', 'lgpd' => 'Privacidade / LGPD', 'outro' => 'Outro'];
$subject = isset($subjects[$_GET['assunto'] ?? '']) ? $_GET['assunto'] : 'duvida';
$errors = [];
$sent = false;
$u = current_user();

// Token de tempo assinado: bloqueia robôs que enviam instantaneamente.
function contact_ts_token(): string
{
    $ts = time();
    return $ts . '.' . hash_hmac('sha256', 'contact|' . $ts, APP_KEY);
}

if (is_post()) {
    csrf_check();
    rate_limit_or_abort('contact', 5, 3600);
    $name = post_str('name', 100);
    $email = post_str('email', 190);
    $subject = isset($subjects[$_POST['subject'] ?? '']) ? $_POST['subject'] : 'duvida';
    $msg = post_str('message', 3000);
    $url = post_str('url', 300);
    [$ts, $sig] = array_pad(explode('.', (string)($_POST['ts'] ?? ''), 2), 2, '');
    $age = time() - (int)$ts;
    if (post_str('website') !== '' || !hash_equals(hash_hmac('sha256', 'contact|' . (int)$ts, APP_KEY), $sig) || $age < 3 || $age > 7200) {
        $errors[] = 'Não foi possível validar o envio. Recarregue a página e tente novamente.';
    }
    if (mb_strlen($name) < 2) $errors[] = 'Informe seu nome.';
    if (!valid_email($email)) $errors[] = 'Informe um e-mail válido.';
    if (mb_strlen($msg) < 10) $errors[] = 'Escreva uma mensagem com pelo menos 10 caracteres.';
    if (preg_match_all('#https?://#i', $msg) > 3 && $subject !== 'dmca') $errors[] = 'Mensagem com muitos links. Remova alguns e tente novamente.';
    if (!$errors) {
        db_exec('INSERT INTO contact_messages (name, email, subject, message, ip) VALUES (?,?,?,?,?)', [$name, $email, $subjects[$subject], $msg . ($url ? "\n\nURL: $url" : ''), client_ip()]);
        if ($subject === 'dmca') {
            db_exec('INSERT INTO reports (type, user_id, reporter_name, reporter_email, reason, details) VALUES (?,?,?,?,?,?)',
                ['dmca', $u['id'] ?? null, $name, $email, 'Notificação de direitos autorais', ($url ? "URL: $url\n\n" : '') . $msg]);
        }
        $to = setting('contact_email');
        if ($to) send_mail($to, '[' . site_name() . '] ' . $subjects[$subject] . ' - ' . $name, mail_template('Nova mensagem de contato',
            '<p><strong>' . e($name) . '</strong> (' . e($email) . ')</p><p>' . nl2br(e($msg)) . '</p>' . ($url ? '<p>URL: ' . e($url) . '</p>' : '')));
        $sent = true;
    }
}

page_header(['title' => 'Contato', 'body_class' => 'page-legal', 'desc' => 'Fale com a equipe do ' . site_name()]);
?>
<article class="legal contact">
  <h1>Contato</h1>
  <?php if ($sent): ?>
    <div class="alert alert-success" role="status"><strong>Mensagem enviada!</strong> Responderemos o mais breve possível no e-mail informado.</div>
    <a class="btn btn-primary" href="<?= url('home') ?>">Voltar ao início</a>
  <?php else: ?>
    <p class="muted">Dúvidas, sugestões ou notificações de direitos autorais? Preencha o formulário.</p>
    <?php foreach ($errors as $er): ?><div class="alert alert-error" role="alert"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" class="panel" novalidate data-validate>
      <?= csrf_field() ?>
      <input type="hidden" name="ts" value="<?= e(contact_ts_token()) ?>">
      <div class="hp-field" aria-hidden="true"><label>Não preencha<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="form-row">
        <div class="field"><label for="name">Nome</label><input class="input" id="name" name="name" required maxlength="100" value="<?= old('name', $u['name'] ?? '') ?>"></div>
        <div class="field"><label for="email">E-mail</label><input class="input" type="email" id="email" name="email" required value="<?= old('email', $u['email'] ?? '') ?>"></div>
      </div>
      <div class="field"><label for="subject">Assunto</label>
        <select class="select" id="subject" name="subject"><?php foreach ($subjects as $k => $l): ?><option value="<?= $k ?>" <?= $subject === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <?php if ($subject === 'dmca'): ?>
        <div class="alert alert-info">Para notificações de direitos autorais, informe: a obra protegida, o endereço (URL) do conteúdo questionado, seus dados de contato e uma declaração de boa-fé de que você é o titular ou o representante autorizado.</div>
        <div class="field"><label for="url">Endereço (URL) do conteúdo questionado</label><input class="input" id="url" name="url" maxlength="300" value="<?= old('url') ?>"></div>
      <?php endif; ?>
      <div class="field"><label for="message">Mensagem</label><textarea class="textarea" id="message" name="message" rows="6" required minlength="10" maxlength="3000"><?= old('message') ?></textarea></div>
      <button class="btn btn-primary btn-lg" type="submit">Enviar mensagem</button>
    </form>
  <?php endif; ?>
</article>
<?php
page_footer(['js' => ['auth.js']]);
