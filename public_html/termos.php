<?php
require __DIR__ . '/boot.php';

$name = e(site_name());
$dmca = e(url('contato', ['assunto' => 'dmca']));
$contato = e(url('contato'));
legal_page('Termos de Uso', 'terms_text', <<<HTML
<h2>1. Aceitação</h2>
<p>Ao criar uma conta ou utilizar o {$name}, você concorda com estes Termos de Uso. Se não concordar, não utilize o serviço.</p>
<h2>2. O serviço</h2>
<p>O {$name} é uma plataforma de streaming que disponibiliza conteúdo próprio ou devidamente licenciado. O catálogo pode ser alterado a qualquer momento, e alguns títulos exigem plano pago.</p>
<h2>3. Conta e segurança</h2>
<p>Você é responsável por manter a confidencialidade da sua senha e por todas as atividades realizadas na sua conta. É proibido compartilhar o acesso de forma que contrarie o plano contratado.</p>
<h2>4. Uso permitido</h2>
<p>É proibido copiar, baixar, redistribuir, gravar ou explorar comercialmente o conteúdo, burlar mecanismos de proteção, realizar engenharia reversa ou usar robôs para acessar o serviço.</p>
<h2>5. Comentários</h2>
<p>Comentários devem ser respeitosos. Conteúdo ofensivo, ilegal ou que viole direitos de terceiros poderá ser removido e a conta suspensa.</p>
<h2>6. Planos e pagamentos</h2>
<p>Os planos pagos dão acesso ao período contratado. Pagamentos por PIX são processados por terceiros ou aprovados manualmente. Pedidos de estorno seguem o Código de Defesa do Consumidor.</p>
<h2>7. Direitos autorais e DMCA</h2>
<p>Respeitamos a propriedade intelectual. Se você acredita que algum conteúdo viola seus direitos, envie uma notificação pela página de <a class="link" href="{$dmca}">Contato</a> com a identificação da obra, do material questionado e seus dados. Analisaremos e, se procedente, removeremos o conteúdo prontamente.</p>
<h2>8. Limitação de responsabilidade</h2>
<p>O serviço é oferecido "como está". Não garantimos disponibilidade ininterrupta e não nos responsabilizamos por indisponibilidades fora do nosso controle.</p>
<h2>9. Alterações</h2>
<p>Podemos atualizar estes termos. O uso continuado após a atualização representa concordância com a nova versão.</p>
<h2>10. Contato</h2>
<p>Dúvidas? Fale conosco pela página de <a class="link" href="{$contato}">Contato</a>.</p>
HTML);
