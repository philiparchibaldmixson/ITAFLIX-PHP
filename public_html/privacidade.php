<?php
require __DIR__ . '/boot.php';

$name = e(site_name());
$contato = e(url('contato'));
$perfil = e(url('perfil', ['aba' => 'privacidade']));
legal_page('Política de Privacidade', 'privacy_text', <<<HTML
<p>Esta política explica como o {$name} trata seus dados pessoais, em conformidade com a Lei Geral de Proteção de Dados (LGPD – Lei 13.709/2018).</p>
<h2>1. Dados que coletamos</h2>
<p><strong>Cadastro:</strong> nome, e-mail e senha (armazenada apenas como hash criptográfico). <strong>Uso:</strong> perfis, títulos assistidos, progresso, lista de favoritos, avaliações e comentários. <strong>Técnicos:</strong> endereço IP, navegador e registros de acesso, usados por segurança e prevenção a fraudes. <strong>Pagamentos:</strong> valor, plano e status; dados de pagamento são tratados pelo provedor (PIX/Mercado Pago) e não ficam em nossos servidores.</p>
<h2>2. Para que usamos</h2>
<p>Prestar o serviço, personalizar recomendações, retomar de onde você parou, processar pagamentos, enviar e-mails transacionais (confirmação, recuperação de senha), moderar conteúdo e cumprir obrigações legais.</p>
<h2>3. Cookies</h2>
<p>Usamos cookies essenciais de sessão e de "lembrar-me" para manter você conectado, além do armazenamento local do navegador para guardar suas preferências (como o tema claro/escuro). Não usamos cookies de publicidade.</p>
<h2>4. Compartilhamento</h2>
<p>Não vendemos seus dados. Compartilhamos apenas com prestadores necessários à operação (hospedagem, e-mail, pagamentos) e quando exigido por lei.</p>
<h2>5. Seus direitos</h2>
<p>Você pode confirmar a existência de tratamento, acessar, corrigir, anonimizar, portar e <strong>excluir</strong> seus dados. A exclusão da conta pode ser feita a qualquer momento em <a class="link" href="{$perfil}">Minha conta &gt; Privacidade</a>. Para outras solicitações, use a página de <a class="link" href="{$contato}">Contato</a>.</p>
<h2>6. Retenção e segurança</h2>
<p>Mantemos os dados enquanto a conta estiver ativa. Adotamos medidas técnicas como criptografia de senhas, HTTPS, proteção contra CSRF/XSS e controle de acesso.</p>
<h2>7. Crianças</h2>
<p>Perfis infantis filtram o conteúdo por classificação indicativa. Contas devem ser criadas por maiores de 18 anos ou com autorização de responsável.</p>
<h2>8. Alterações</h2>
<p>Podemos atualizar esta política; avisaremos sobre mudanças relevantes.</p>
HTML);
