<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

const ROLE_LEVELS = ['user' => 0, 'moderator' => 1, 'editor' => 2, 'admin' => 3, 'superadmin' => 4];
const ROLE_LABELS = ['user' => 'Usuário', 'moderator' => 'Moderador', 'editor' => 'Editor', 'admin' => 'Administrador', 'superadmin' => 'Super Admin'];
/** Permissão => nível mínimo de papel exigido (verificado SEMPRE no servidor). */
const PERMISSIONS = [
    'dashboard' => 1, 'moderation' => 1, 'inbox' => 1,
    'videos' => 2, 'catalog' => 2, 'upload' => 2, 'banners' => 2,
    'users' => 3, 'payments' => 3, 'plans' => 3, 'logs' => 3, 'diagnostics' => 3,
    'settings' => 4, 'backup' => 4, 'roles' => 4,
];

function max_profiles(int $planLevel): int
{
    return [0 => 2, 1 => 3, 2 => 5][$planLevel] ?? 2;
}

function role_level(string $role): int
{
    return ROLE_LEVELS[$role] ?? 0;
}

function current_user(bool $refresh = false): ?array
{
    static $cache = false;
    if ($refresh) $cache = false;
    if ($cache !== false) return $cache;
    $cache = null;
    if (empty($_SESSION['uid']) && !defined('ITAFLIX_NO_REMEMBER')) try_remember_login();
    if (empty($_SESSION['uid'])) return null;
    $u = db_one('SELECT u.*, p.name AS plan_name, p.level AS plan_level_raw FROM users u LEFT JOIN plans p ON p.id = u.plan_id WHERE u.id = ?', [(int)$_SESSION['uid']]);
    if (!$u || $u['status'] === 'banned') {
        logout_user(false);
        return null;
    }
    $active = $u['plan_id'] && (!$u['plan_expires_at'] || strtotime($u['plan_expires_at']) > time());
    $u['plan_level'] = $active ? (int)$u['plan_level_raw'] : 0;
    $u['role_level'] = role_level($u['role']);
    $_SESSION['role_level'] = $u['role_level'];
    $cache = $u;
    return $u;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function safe_next(?string $next): string
{
    $next = (string)$next;
    if ($next === '' || $next[0] !== '/' || strpos($next, '//') === 0 || strpos($next, '\\') !== false || preg_match('/[\r\n]/', $next)) return url('home');
    return $next;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        if (is_api_request()) json_out(['ok' => false, 'error' => 'Faça login para continuar.'], 401);
        redirect(url('login', ['next' => $_SERVER['REQUEST_URI'] ?? '']));
    }
    if ($u['status'] === 'pending') {
        if (is_api_request()) json_out(['ok' => false, 'error' => 'Confirme seu e-mail para continuar.'], 403);
        redirect(url('login', ['pendente' => 1]));
    }
    return $u;
}

function can(string $perm): bool
{
    $u = current_user();
    return $u && !empty($_SESSION['admin_ok']) && $u['role_level'] >= (PERMISSIONS[$perm] ?? 99);
}

/** Guarda de todas as páginas/endpoints do admin. */
function require_admin(string $perm = 'dashboard'): array
{
    $u = current_user();
    $ok = $u && !empty($_SESSION['admin_ok']) && $u['role_level'] >= 1;
    if (!$ok) {
        if (is_api_request()) json_out(['ok' => false, 'error' => 'Acesso negado.'], 401);
        redirect(url('admin/login'));
    }
    if ($u['role_level'] < (PERMISSIONS[$perm] ?? 99)) {
        if (is_api_request()) json_out(['ok' => false, 'error' => 'Você não tem permissão para esta ação.'], 403);
        abort(403, 'Você não tem permissão para acessar esta área.');
    }
    no_cache_headers();
    return $u;
}

function login_throttled(string $email): bool
{
    $ipFails = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND success = 0 AND created_at > ?', [client_ip(), date('Y-m-d H:i:s', time() - 900)]);
    $mailFails = (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND success = 0 AND created_at > ?', [$email, date('Y-m-d H:i:s', time() - 900)]);
    return $ipFails >= 10 || $mailFails >= 5;
}

function record_login_attempt(string $email, bool $ok): void
{
    db_exec('INSERT INTO login_attempts (ip, email, success) VALUES (?,?,?)', [client_ip(), mb_substr($email, 0, 190), $ok ? 1 : 0]);
    if ($ok) db_exec('DELETE FROM login_attempts WHERE email = ? AND success = 0', [$email]);
}

/**
 * Valida credenciais (com proteção contra força bruta). Devolve o usuário ou null + $error.
 */
function attempt_login(string $email, string $password, ?string &$error = null): ?array
{
    $email = mb_strtolower(trim($email));
    if (!valid_email($email) || $password === '') {
        $error = 'Informe um e-mail e senha válidos.';
        return null;
    }
    if (login_throttled($email)) {
        $error = 'Muitas tentativas. Aguarde 15 minutos e tente novamente.';
        return null;
    }
    $u = db_one('SELECT * FROM users WHERE email = ?', [$email]);
    // Hash fictício mantém o tempo de resposta parecido quando o e-mail não existe.
    $hash = $u['password_hash'] ?? '$2y$10$usesomesillystringforsalt.abcdefghijklmnopqrstuvwxyzABCDE';
    $ok = password_verify($password, $hash);
    if (!$u || !$ok) {
        record_login_attempt($email, false);
        $error = 'E-mail ou senha incorretos.';
        return null;
    }
    if ($u['status'] === 'banned') {
        $error = 'Esta conta está suspensa. Entre em contato com o suporte.';
        return null;
    }
    if ($u['status'] === 'pending' && setting('require_email_verification', '0') === '1') {
        $error = 'Confirme seu e-mail antes de entrar. Verifique sua caixa de entrada.';
        return null;
    }
    record_login_attempt($email, true);
    if (password_needs_rehash($u['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
        try {
            db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [hash_password($password), $u['id']]);
        } catch (Throwable $e) {
        }
    }
    return $u;
}

function login_user(array $u, bool $remember = false): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    unset($_SESSION['profile_id'], $_SESSION['admin_ok']);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    db_exec('UPDATE users SET last_login_at = NOW(), last_ip = ? WHERE id = ?', [client_ip(), $u['id']]);
    if ($remember) issue_remember_token((int)$u['id']);
    current_user(true);
}

function cookie_opts(int $expires): array
{
    return ['expires' => $expires, 'path' => base_path() . '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax'];
}

function issue_remember_token(int $uid): void
{
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $exp = time() + 30 * 86400;
    db_exec('INSERT INTO remember_tokens (user_id, selector, token_hash, expires_at) VALUES (?,?,?,?)',
        [$uid, $selector, hash('sha256', $validator), date('Y-m-d H:i:s', $exp)]);
    setcookie('itaflix_rem', $selector . ':' . $validator, cookie_opts($exp));
}

function try_remember_login(): void
{
    $c = $_COOKIE['itaflix_rem'] ?? '';
    if (!is_string($c) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $c, $m)) return;
    $row = db_one('SELECT * FROM remember_tokens WHERE selector = ? AND expires_at > NOW()', [$m[1]]);
    if (!$row || !hash_equals($row['token_hash'], hash('sha256', $m[2]))) {
        setcookie('itaflix_rem', '', cookie_opts(time() - 3600));
        return;
    }
    $u = db_one('SELECT * FROM users WHERE id = ? AND status = ?', [$row['user_id'], 'active']);
    if (!$u) return;
    db_exec('DELETE FROM remember_tokens WHERE id = ?', [$row['id']]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    issue_remember_token((int)$u['id']);
}

function logout_user(bool $redirect = true): void
{
    $c = $_COOKIE['itaflix_rem'] ?? '';
    if (is_string($c) && preg_match('/^([a-f0-9]{24}):/', $c, $m)) {
        try {
            db_exec('DELETE FROM remember_tokens WHERE selector = ?', [$m[1]]);
        } catch (Throwable $e) {
        }
    }
    setcookie('itaflix_rem', '', cookie_opts(time() - 3600));
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    current_user(true);
    if ($redirect) redirect(url('home'));
}

/** Cria conta. Devolve [id|null, erro|null]. */
function register_user(string $name, string $email, string $password): array
{
    $name = trim(preg_replace('/\s+/', ' ', $name));
    $email = mb_strtolower(trim($email));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) return [null, 'Informe seu nome (2 a 100 caracteres).'];
    if (!valid_email($email)) return [null, 'Informe um e-mail válido.'];
    if ($err = password_error($password)) return [null, $err];
    if (db_val('SELECT COUNT(*) FROM users WHERE email = ?', [$email]) > 0) return [null, 'Este e-mail já está cadastrado.'];

    $needVerify = setting('require_email_verification', '0') === '1';
    $token = random_token(24);
    $freePlan = (int)db_val('SELECT id FROM plans WHERE level = 0 ORDER BY id LIMIT 1');
    $id = db_insert('INSERT INTO users (name, email, password_hash, status, verify_token, plan_id) VALUES (?,?,?,?,?,?)',
        [$name, $email, hash_password($password), $needVerify ? 'pending' : 'active', $token, $freePlan ?: null]);
    db_exec('INSERT INTO profiles (user_id, name, avatar) VALUES (?,?,?)', [$id, mb_substr(explode(' ', $name)[0], 0, 40), 'a' . random_int(1, 8)]);

    $link = base_url() . '/verificar-email.php?token=' . $token;
    send_mail($email, 'Confirme seu e-mail - ' . site_name(), mail_template('Bem-vindo(a) ao ' . site_name() . '!',
        '<p>Olá, ' . e(explode(' ', $name)[0]) . '! Confirme seu e-mail para ativar sua conta.</p>', 'Confirmar e-mail', $link));
    return [$id, null];
}

function verify_email_token(string $token): bool
{
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) return false;
    $n = db_exec("UPDATE users SET email_verified_at = NOW(), verify_token = NULL, status = IF(status = 'pending', 'active', status) WHERE verify_token = ?", [$token]);
    return $n > 0;
}

function start_password_reset(string $email): void
{
    $u = db_one('SELECT id, name, email FROM users WHERE email = ? AND status <> ?', [mb_strtolower(trim($email)), 'banned']);
    if (!$u) return;
    $token = random_token(32);
    db_exec('DELETE FROM password_resets WHERE user_id = ?', [$u['id']]);
    db_exec('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?,?,?)', [$u['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600)]);
    $link = base_url() . '/recuperar-senha.php?token=' . $token;
    send_mail($u['email'], 'Redefinição de senha - ' . site_name(), mail_template('Redefinir sua senha',
        '<p>Recebemos um pedido para redefinir a senha da sua conta. O link vale por 1 hora. Se não foi você, ignore este e-mail.</p>', 'Criar nova senha', $link));
}

function find_password_reset(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    return db_one('SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()', [hash('sha256', $token)]);
}

function finish_password_reset(array $reset, string $newPassword): void
{
    db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [hash_password($newPassword), $reset['user_id']]);
    db_exec('UPDATE password_resets SET used_at = NOW() WHERE id = ?', [$reset['id']]);
    db_exec('DELETE FROM remember_tokens WHERE user_id = ?', [$reset['user_id']]);
}

// ---------- Perfis ----------
function user_profiles(int $uid): array
{
    return db_all('SELECT * FROM profiles WHERE user_id = ? ORDER BY id', [$uid]);
}

function current_profile(): ?array
{
    static $cache = false;
    if ($cache !== false) return $cache;
    $cache = null;
    $u = current_user();
    if (!$u) return null;
    $pid = (int)($_SESSION['profile_id'] ?? 0);
    if ($pid) $cache = db_one('SELECT * FROM profiles WHERE id = ? AND user_id = ?', [$pid, $u['id']]);
    if (!$cache) {
        $list = user_profiles((int)$u['id']);
        if (count($list) === 1) {
            $cache = $list[0];
            $_SESSION['profile_id'] = (int)$cache['id'];
        }
    }
    return $cache;
}

function select_profile(int $id): bool
{
    $u = current_user();
    if (!$u) return false;
    $p = db_one('SELECT id FROM profiles WHERE id = ? AND user_id = ?', [$id, $u['id']]);
    if (!$p) return false;
    $_SESSION['profile_id'] = $id;
    return true;
}

/** Exige login + perfil escolhido (redireciona para a seleção de perfil). */
function require_profile(): array
{
    $u = require_login();
    $p = current_profile();
    if (!$p) {
        if (is_api_request()) json_out(['ok' => false, 'error' => 'Selecione um perfil.'], 403);
        redirect(url('perfis', ['next' => $_SERVER['REQUEST_URI'] ?? '']));
    }
    return [$u, $p];
}

const AVATAR_KEYS = ['a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7', 'a8', 'a9', 'a10', 'a11', 'a12'];

function avatar_html(string $key, string $name, string $class = ''): string
{
    $key = in_array($key, AVATAR_KEYS, true) ? $key : 'a1';
    $initial = mb_strtoupper(mb_substr($name, 0, 1));
    return '<span class="avatar avatar-' . $key . ' ' . e($class) . '" aria-hidden="true">' . e($initial) . '</span>';
}

function delete_user_account(int $uid): void
{
    db_exec('DELETE FROM users WHERE id = ?', [$uid]);
}
