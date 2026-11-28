<?php
require __DIR__ . '/boot.php';
$ok = verify_email_token(get_str('token', 64));
flash($ok ? 'success' : 'error', $ok ? 'E-mail confirmado! Agora é só entrar.' : 'Link de confirmação inválido ou já utilizado.');
redirect(url('login'));
