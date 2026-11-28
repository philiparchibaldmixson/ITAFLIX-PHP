<?php
defined('ITAFLIX') || (http_response_code(403) && exit);

function mail_template(string $title, string $bodyHtml, string $btnText = '', string $link = ''): string
{
    $accent = preg_match('/^#[0-9a-f]{6}$/i', setting('accent_color', '#E50914')) ? setting('accent_color', '#E50914') : '#E50914';
    $btn = $btnText && $link ? '<p style="margin:28px 0"><a href="' . e($link) . '" style="background:' . $accent . ';color:#fff;text-decoration:none;padding:14px 28px;border-radius:8px;font-weight:bold;display:inline-block">' . e($btnText) . '</a></p><p style="color:#888;font-size:12px">Se o botão não funcionar, copie este endereço: ' . e($link) . '</p>' : '';
    return '<!doctype html><html><body style="margin:0;background:#0b0b10;font-family:Arial,sans-serif"><div style="max-width:560px;margin:0 auto;padding:32px 20px">'
        . '<div style="font-size:30px;font-weight:900;letter-spacing:2px;color:' . $accent . ';margin-bottom:24px">' . e(strtoupper(site_name())) . '</div>'
        . '<div style="background:#16161d;border-radius:14px;padding:32px;color:#e8e8ee;line-height:1.6"><h2 style="margin-top:0;color:#fff">' . e($title) . '</h2>' . $bodyHtml . $btn . '</div>'
        . '<p style="color:#777;font-size:12px;text-align:center;margin-top:20px">&copy; ' . date('Y') . ' ' . e(site_name()) . '</p></div></body></html>';
}

function mail_from_address(): string
{
    $from = setting('mail_from');
    if ($from && valid_email($from)) return $from;
    $host = preg_replace('/^www\./', '', explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0]);
    return 'no-reply@' . $host;
}

function send_mail(string $to, string $subject, string $html): bool
{
    if (!valid_email($to)) return false;
    $from = mail_from_address();
    $fromName = setting('mail_from_name', site_name());
    try {
        if (setting('smtp_host')) return smtp_send($to, $subject, $html, $from, $fromName);
        $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: " . mb_encode_mimeheader($fromName) . " <$from>\r\nReply-To: $from\r\n";
        $ok = @mail($to, mb_encode_mimeheader($subject, 'UTF-8'), $html, $headers);
        if (!$ok) secure_log('mail', "mail() falhou para $to");
        return $ok;
    } catch (Throwable $e) {
        secure_log('mail', 'Erro ao enviar para ' . $to . ': ' . $e->getMessage());
        return false;
    }
}

function smtp_send(string $to, string $subject, string $html, string $from, string $fromName): bool
{
    $host = setting('smtp_host');
    $port = (int)setting('smtp_port', '587');
    $secure = setting('smtp_secure', 'tls');
    $user = setting('smtp_user');
    $pass = setting('smtp_pass');
    $remote = ($secure === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 12);
    if (!$fp) throw new RuntimeException("SMTP: conexão falhou ($errstr)");
    stream_set_timeout($fp, 12);
    $read = function () use ($fp) {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function (string $c, array $ok) use ($fp, $read) {
        fwrite($fp, $c . "\r\n");
        $r = $read();
        if (!in_array((int)substr($r, 0, 3), $ok, true)) throw new RuntimeException('SMTP: ' . trim($r));
        return $r;
    };
    $r = $read();
    if ((int)substr($r, 0, 3) !== 220) throw new RuntimeException('SMTP: ' . trim($r));
    $ehlo = explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0];
    $cmd("EHLO $ehlo", [250]);
    if ($secure === 'tls') {
        $cmd('STARTTLS', [220]);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('SMTP: falha no STARTTLS');
        $cmd("EHLO $ehlo", [250]);
    }
    if ($user !== '') {
        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode($user), [334]);
        $cmd(base64_encode($pass), [235]);
    }
    $cmd("MAIL FROM:<$from>", [250]);
    $cmd("RCPT TO:<$to>", [250, 251]);
    $cmd('DATA', [354]);
    $msg = "Date: " . date('r') . "\r\n"
        . 'From: ' . mb_encode_mimeheader($fromName) . " <$from>\r\n"
        . "To: <$to>\r\n"
        . 'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8') . "\r\n"
        . "Message-ID: <" . bin2hex(random_bytes(8)) . "@" . $ehlo . ">\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html));
    $msg = preg_replace('/^\./m', '..', $msg);
    $cmd($msg . "\r\n.", [250]);
    fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return true;
}
