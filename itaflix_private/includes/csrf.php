<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_meta(): string
{
    return '<meta name="csrf-token" content="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

/** Exige token CSRF válido em requisições POST (formulários e AJAX). */
function csrf_check(): void
{
    if (!csrf_valid()) {
        if (is_api_request()) json_out(['ok' => false, 'error' => 'Sessão expirada. Recarregue a página.'], 419);
        abort(419, 'Sessão expirada. Volte, recarregue a página e tente novamente.');
    }
}
