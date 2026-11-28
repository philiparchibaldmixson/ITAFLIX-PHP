# ITAFLIX — plataforma de streaming (HTML + CSS + JS + PHP)

Site de streaming completo para hospedagem compartilhada **HostGator**, usando apenas HTML5, CSS3, JavaScript puro e PHP 8 + MySQL (PDO). **Não usa `.htaccess`, `.user.ini` nem `php.ini`**: segurança, cache, compressão e roteamento são feitos em PHP.

> Use somente conteúdo **próprio ou licenciado**. O painel traz aviso de direitos autorais, fluxo de denúncia/DMCA e página de Termos de Uso.

## O que vem pronto

- **Site:** home estilo Netflix (hero rotativo com trailer mudo, carrosséis), categorias, filmes, séries (temporadas/episódios), detalhes, busca com autocomplete e filtros, Minha Lista, histórico, avaliação 1–5, comentários com denúncia.
- **Contas:** cadastro e login (Argon2id/bcrypt), "lembrar-me", recuperação de senha e confirmação de e-mail, anti força bruta, até 5 perfis por conta e modo infantil.
- **Player próprio:** play/pause, barra de progresso com tempo, volume, velocidade, qualidade (HLS), legendas `.vtt`, tela cheia, picture-in-picture, atalhos (Espaço/K, ←/→/J/L, ↑/↓, F, M, C), pular abertura, próximo episódio automático e **retomar de onde parou** (salva a cada 10 s).
- **Fontes de vídeo:** arquivo enviado (entregue por `stream.php` com HTTP Range e token temporário), links externos (YouTube, Vimeo, Google Drive, Bunny/Cloudflare, MP4/HLS) e iframe.
- **Planos e pagamento:** Grátis/Básico/Premium com controle de acesso, cupons, PIX estático "copia e cola", **Mercado Pago PIX** (cURL + webhook) ou aprovação manual pelo admin.
- **Admin (`/admin`):** níveis Super Admin, Admin, Editor e Moderador; dashboard com gráficos; CRUD de filmes/séries/episódios; **upload em partes** (1,5 MB) com pausa/retomada; categorias, banners, planos, cupons, usuários, pagamentos (CSV), moderação, DMCA, mensagens de contato, configurações, diagnóstico do servidor, logs e backup SQL.
- **PWA leve** (manifest + service worker), `sitemap.php`, `robots.txt`, Open Graph e JSON-LD.

## Estrutura

```
itaflix_private/            # FORA do public_html (config, código, vídeos, logs, backups)
├── includes/               # núcleo PHP (db, auth, helpers, segurança, layout, pagamentos, e-mail…)
├── storage/                # videos/, chunks/, subtitles/, backups/, logs/
├── config.php              # criado pelo instalador
└── cron.php                # tarefas agendadas (cron do cPanel)
public_html/                # público
├── index.php, busca.php, categoria.php, detalhes.php, serie.php, assistir.php, …
├── stream.php              # entrega de vídeos com Range + token
├── api/                    # endpoints JSON
├── admin/                  # painel
├── install/                # instalador (se autoapaga ao concluir)
├── assets/                 # css, js, img
├── uploads/images/         # imagens (recriadas via GD)
├── boot.php                # bootstrap de todas as páginas
└── path.php                # caminho da pasta privada (PRIVATE_PATH)
```

> **Nota de modelagem:** séries ficam na tabela `videos` com `kind = 'series'` (e `seasons`/`episodes`), em vez de uma tabela `series` separada. Isso simplifica favoritos, histórico, busca e categorias.

## Deploy na HostGator (passo a passo)

1. **PHP:** no cPanel → *MultiPHP Manager*, escolha **PHP 8.1 ou superior** para o domínio. Em *Select PHP Version / Extensions*, confirme: `pdo_mysql`, `gd`, `fileinfo`, `mbstring`, `curl`, `openssl`.
2. **Banco de dados:** cPanel → *MySQL® Databases*. Crie o banco (ex.: `usuario_itaflix`), crie um usuário com senha forte e adicione o usuário ao banco com **todos os privilégios**.
3. **Envie os arquivos** (Gerenciador de Arquivos ou FTP):
   - o conteúdo de `public_html/` (deste projeto) → para `public_html/` do cPanel (ou a pasta do domínio);
   - a pasta `itaflix_private/` → para o **diretório home** (`/home/USUARIO/itaflix_private`), **acima** do `public_html`.
   - Dê permissão de escrita (755 ou 775) em `itaflix_private/` (para o `config.php`), `itaflix_private/storage/*` e `public_html/uploads/images/`.
4. **Instale:** acesse `https://seudominio.com.br/install/`, confira os requisitos, informe os dados do banco, o nome do site e o administrador. O instalador cria as tabelas, o `config.php` (na pasta privada), marca a instalação e **se autoapaga**. Confirme que a pasta `/install` sumiu; se não, apague manualmente.
5. **SSL:** cPanel → *SSL/TLS Status* → *Run AutoSSL*. O site já redireciona HTTP→HTTPS em PHP.
6. **Limites de upload (opcional):** o sistema funciona com limites baixos porque envia vídeos em pedaços de 1,5 MB. Se quiser, ajuste em *MultiPHP INI Editor*: `upload_max_filesize = 8M`, `post_max_size = 10M`, `memory_limit = 256M`, `max_execution_time = 120`.
7. **Cron (recomendado):** cPanel → *Cron Jobs*, a cada 5 minutos:
   ```
   */5 * * * * /usr/local/bin/php /home/USUARIO/itaflix_private/cron.php >/dev/null 2>&1
   ```
   Ele publica títulos agendados, expira assinaturas e limpa tokens/uploads abandonados. Sem cron, o **pseudo-cron** (liga/desliga em *Configurações > Avançado*) executa as mesmas tarefas a cada ~10 min durante os acessos.
8. **Configure** em *Admin → Configurações*: logo e cores, SMTP (e-mail transacional), chave PIX e/ou Mercado Pago, textos legais. Edite `public_html/robots.txt` e troque `SEUDOMINIO.com.br`.
9. Rode *Admin → Diagnóstico* e corrija qualquer item em vermelho.

### Se o painel acusar "pasta privada dentro do public_html"
Se a hospedagem não permitir enviar arquivos acima do `public_html`, envie `itaflix_private/` para dentro dele com um nome aleatório (ex.: `public_html/_p_8f3a91c2d7`) e edite `public_html/path.php`:
```php
define('PRIVATE_PATH', __DIR__ . '/_p_8f3a91c2d7');
```
Todos os arquivos PHP sensíveis começam com a trava `defined('ITAFLIX') || (http_response_code(403) && exit);` (acesso direto devolve 403), as pastas têm `index.php` vazio (sem listagem), e logs/backups usam `.log.php`/`.sql.php` iniciando com `<?php exit; ?>`. **Vídeos enviados** nesse cenário ficariam acessíveis por nome aleatório; prefira a pasta fora do `public_html` ou use links externos/CDN.

## Sem .htaccess: como verificar

- `https://seudominio.com.br/itaflix_private/config.php` deve dar **404** (fora do domínio) ou **403/página em branco**.
- `https://seudominio.com.br/uploads/images/` não pode listar arquivos.
- Vídeo enviado **não** pode ser aberto por link direto: só por `stream.php?t=TOKEN`, que expira (4 h), é amarrado ao usuário/rede e rejeita acesso sem login, plano insuficiente ou `Referer` de outro site.
- *Admin → Diagnóstico* confirma HTTPS, pasta privada, instalador removido e permissões.

## Usando o painel

- **Novo título:** *Filmes e séries → Novo título*. Escolha filme ou série, preencha os dados, envie poster/backdrop (são recriados via GD em WebP/JPEG) e escolha a fonte do vídeo: **Enviar arquivo** (upload em partes, com pausar/retomar), **Link externo** ou **Embed**. Defina status (rascunho/publicado/agendado), plano mínimo e destaque.
- **Séries:** crie a série e use *Gerenciar episódios* para temporadas e episódios (arraste para ordenar).
- **Pagamentos manuais:** *Pagamentos → Aprovar* libera o plano e envia e-mail ao cliente.
- **Mercado Pago:** em *Configurações → Pagamentos* escolha o modo "Mercado Pago", informe o *Access Token* e (opcional) o *Webhook secret*. No painel do Mercado Pago, configure a notificação para `https://seudominio.com.br/api/webhook.php`. O pagamento é sempre reconsultado na API antes de ser aprovado.
- **Backup:** *Backup* gera o dump SQL (em `storage/backups`, protegido). Baixe também por FTP as pastas `storage/videos` e `public_html/uploads`.

## Checklist de segurança pós-instalação

- [ ] Pasta `/install` removida.
- [ ] `itaflix_private/` fora do `public_html` (ou renomeada com sufixo aleatório).
- [ ] HTTPS ativo (AutoSSL) e `APP_ENV` = `production` no `config.php`.
- [ ] Senha forte no Super Admin e no banco; crie contas individuais para a equipe com o menor papel necessário.
- [ ] SMTP configurado (recuperação de senha e confirmação de e-mail).
- [ ] Cron configurado e testado (*Diagnóstico → Executar tarefas agora*).
- [ ] `robots.txt` com o domínio correto; sitemap enviado ao Google Search Console.
- [ ] Rotina de backup (SQL + vídeos) definida.
- [ ] Textos de Termos e Privacidade revisados por um profissional.

## Segurança implementada

PDO com *prepared statements* em todas as consultas; `htmlspecialchars` em toda saída; token CSRF em todos os formulários e chamadas AJAX; CSP com *nonce*, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy e HSTS enviados por PHP; cookies `HttpOnly`/`Secure`/`SameSite=Lax` e `session_regenerate_id` no login; limite de tentativas de login e *rate limiting* por IP; imagens validadas por `finfo`+`getimagesize` e recriadas via GD com nome aleatório; vídeos validados por MIME real/assinatura e guardados fora do público; RBAC verificado no servidor em toda página/endpoint do admin; erros não exibidos em produção (log protegido em `storage/logs`).

## Teste local (opcional)

Requer PHP 8.1+ com `pdo_mysql`, `gd`, `fileinfo`, `mbstring`, `curl` e um MySQL/MariaDB:

```
php -S 127.0.0.1:8080 -t public_html
```
Abra `http://127.0.0.1:8080/install/`. Para ver erros do PHP localmente, troque `APP_ENV` para `'development'` no `config.php`.

## Atalhos do player

`Espaço`/`K` pausar · `←`/`J` −10 s · `→`/`L` +10 s · `↑`/`↓` volume · `F` tela cheia · `M` mudo · `C` legendas · `0–9` salta para 0–90 %.

## Limitações conhecidas

- Fontes YouTube/Vimeo/Drive abrem em iframe (sem retomada nem controles próprios).
- O progresso do upload avança por pedaço concluído; recarregar a página durante um upload exige reiniciá-lo.
- A integração com Mercado Pago foi escrita conforme a API pública, mas depende de credenciais reais para teste ponta a ponta.
- Os vídeos de demonstração são clipes curtos públicos; troque-os pelos seus.
