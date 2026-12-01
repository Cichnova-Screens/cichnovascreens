<?php
/**
 * mailer.php — odesílání e-mailů přes SMTP (bez externích knihoven).
 * Nastavení se čte z config.php, viz config-smtp-snippet.php:
 *   SMTP_HOST, SMTP_PORT, SMTP_SECURE ('tls' = STARTTLS, 'ssl' = implicitní SSL, '' = bez šifrování),
 *   SMTP_USER, SMTP_PASS, SMTP_FROM, SMTP_FROM_NAME, SMTP_VERIFY_PEER (nepovinné, výchozí true)
 */

function mail_configured(): bool {
    return defined('SMTP_HOST') && SMTP_HOST !== '' && defined('SMTP_FROM') && SMTP_FROM !== '';
}

function mail_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function mail_enc_header(string $s): string {
    $s = str_replace(["\r", "\n"], ' ', $s);
    return preg_match('/^[\x20-\x7e]*$/', $s) ? $s : '=?UTF-8?B?' . base64_encode($s) . '?=';
}

/* Odešle HTML e-mail (s textovou alternativou). Při chybě vrátí false a text chyby do $err. */
function smtp_send(string $to, string $subject, string $html, string $text, string &$err = ''): bool {
    if (!mail_configured()) { $err = 'SMTP není nastaveno v config.php.'; return false; }
    $to = str_replace(["\r", "\n", '<', '>'], '', $to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $err = 'Neplatná adresa příjemce.'; return false; }

    $host = (string)SMTP_HOST;
    $secure = defined('SMTP_SECURE') ? strtolower((string)SMTP_SECURE) : 'tls';
    $port = defined('SMTP_PORT') ? (int)SMTP_PORT : ($secure === 'ssl' ? 465 : 587);
    $user = defined('SMTP_USER') ? (string)SMTP_USER : '';
    $pass = defined('SMTP_PASS') ? (string)SMTP_PASS : '';
    $from = str_replace(["\r", "\n", '<', '>'], '', (string)SMTP_FROM);
    $fromName = defined('SMTP_FROM_NAME') ? (string)SMTP_FROM_NAME : '';
    $verify = !defined('SMTP_VERIFY_PEER') || SMTP_VERIFY_PEER;

    $ctx = stream_context_create(['ssl' => ['verify_peer' => $verify, 'verify_peer_name' => $verify, 'SNI_enabled' => true, 'peer_name' => $host]]);
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) { $err = "Připojení k SMTP selhalo: $errstr ($errno)"; return false; }
    stream_set_timeout($fp, 15);

    $read = function () use ($fp): array {
        $text = ''; $code = 0;
        while (($line = fgets($fp, 1024)) !== false) {
            $text .= $line;
            $code = (int)substr($line, 0, 3);
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return [$code, trim($text)];
    };
    $cmd = function (string $c, array $ok) use ($fp, $read, &$err): bool {
        if ($c !== '') fwrite($fp, $c . "\r\n");
        [$code, $text] = $read();
        if (!in_array($code, $ok, true)) { $err = 'SMTP server odpověděl: ' . $text; return false; }
        return true;
    };
    $fail = function () use ($fp) { @fwrite($fp, "QUIT\r\n"); @fclose($fp); return false; };

    if (!$cmd('', [220])) return $fail();
    $ehlo = preg_replace('/[^a-z0-9.\-]/i', '', (string)(substr(strrchr($from, '@') ?: '@localhost', 1))) ?: 'localhost';
    if (!$cmd("EHLO $ehlo", [250])) return $fail();
    if ($secure === 'tls') {
        if (!$cmd('STARTTLS', [220])) return $fail();
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { $err = 'Nepodařilo se navázat šifrované spojení (STARTTLS).'; return $fail(); }
        if (!$cmd("EHLO $ehlo", [250])) return $fail();
    }
    if ($user !== '') {
        if (!$cmd('AUTH LOGIN', [334]) || !$cmd(base64_encode($user), [334]) || !$cmd(base64_encode($pass), [235])) {
            if ($err === '' || strpos($err, 'odpověděl') !== false) $err = 'SMTP přihlášení selhalo (zkontrolujte SMTP_USER / SMTP_PASS). ' . $err;
            return $fail();
        }
    }
    if (!$cmd("MAIL FROM:<$from>", [250]) || !$cmd("RCPT TO:<$to>", [250, 251]) || !$cmd('DATA', [354])) return $fail();

    $boundary = 'b' . bin2hex(random_bytes(12));
    $fromHdr = ($fromName !== '' ? mail_enc_header($fromName) . ' ' : '') . "<$from>";
    $headers = [
        "From: $fromHdr", "To: <$to>", 'Subject: ' . mail_enc_header($subject),
        'Date: ' . date('r'), 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $ehlo . '>',
        'MIME-Version: 1.0', "Content-Type: multipart/alternative; boundary=\"$boundary\"",
        'Auto-Submitted: auto-generated',
    ];
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) .
            "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) .
            "--$boundary--\r\n";
    $data = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $data));
    $data = str_replace("\n", "\r\n", $data);
    fwrite($fp, $data . "\r\n.\r\n");
    [$code, $text2] = $read();
    @fwrite($fp, "QUIT\r\n"); @fclose($fp);
    if ($code !== 250) { $err = 'SMTP server odmítl zprávu: ' . $text2; return false; }
    return true;
}

/* Společný vzhled e-mailů. */
function mail_layout(string $title, string $inner): string {
    return '<!DOCTYPE html><html lang="cs"><body style="margin:0;padding:24px;background:#0f172a;font-family:Arial,Helvetica,sans-serif;">'
        . '<table role="presentation" align="center" width="100%" style="max-width:520px;background:#111c33;border-radius:16px;border:1px solid #1e293b;">'
        . '<tr><td style="padding:28px 28px 8px;"><div style="font-size:13px;letter-spacing:.08em;color:#ED6B06;font-weight:700;">SŠ A VOŠ INFORMATIKY A FINANCÍ BRNO</div>'
        . '<div style="font-size:22px;color:#f8fafc;font-weight:700;margin-top:6px;">' . mail_h($title) . '</div></td></tr>'
        . '<tr><td style="padding:12px 28px 28px;color:#cbd5e1;font-size:15px;line-height:1.55;">' . $inner . '</td></tr></table></body></html>';
}

/* Ověřovací kód při přihlášení na novém zařízení. */
function mail_send_code(string $to, string $code, string $ip, string $ua, string &$err = ''): bool {
    $inner = '<p style="margin:0 0 14px;">Někdo se přihlásil do administrace z nového zařízení. Pro dokončení přihlášení zadejte tento kód:</p>'
        . '<div style="font-size:34px;letter-spacing:.35em;font-weight:700;color:#f8fafc;background:#0b1224;border-radius:12px;padding:16px 0;text-align:center;">' . mail_h($code) . '</div>'
        . '<p style="margin:14px 0 0;">Kód platí 10 minut.</p>'
        . '<p style="margin:14px 0 0;font-size:13px;color:#94a3b8;">IP adresa: ' . mail_h($ip) . '<br>Zařízení: ' . mail_h(mb_substr($ua, 0, 120)) . '</p>'
        . '<p style="margin:14px 0 0;font-size:13px;color:#94a3b8;">Pokud jste se nepřihlašovali vy, kód nikomu nesdělujte a změňte si heslo.</p>';
    $text = "Ověřovací kód pro přihlášení do administrace: $code\nKód platí 10 minut.\nIP: $ip\nPokud jste se nepřihlašovali vy, kód nikomu nesdělujte a změňte si heslo.";
    return smtp_send($to, "Ověřovací kód: $code", mail_layout('Ověření přihlášení', $inner), $text, $err);
}

/* Pozvánka nového uživatele do administrace. */
function mail_send_invite(string $to, string $link, string $label, string $expires, string &$err = ''): bool {
    $inner = '<p style="margin:0 0 14px;">' . ($label !== '' ? 'Dobrý den, ' . mail_h($label) . '.<br>' : '') . 'byl vám vytvořen přístup do administrace kiosku a televizí Střední škola a vyšší odborná škola informatiky a financí Brno.</p>'
        . '<p style="margin:0 0 20px;">Kliknutím na tlačítko si nastavíte heslo a PIN a účet se aktivuje.</p>'
        . '<p style="margin:0 0 20px;text-align:center;"><a href="' . mail_h($link) . '" style="display:inline-block;background:#ED6B06;color:#fff;text-decoration:none;font-weight:700;padding:13px 26px;border-radius:12px;">Dokončit registraci</a></p>'
        . '<p style="margin:0;font-size:13px;color:#94a3b8;">Odkaz je jednorázový a platí do ' . mail_h($expires) . '.<br>Nefunguje tlačítko? Zkopírujte adresu: <span style="word-break:break-all;">' . mail_h($link) . '</span></p>';
    $text = "Byl vám vytvořen přístup do administrace kiosku a televizí Střední škola a vyšší odborná škola informatiky a financí Brno.\nDokončete registraci: $link\nOdkaz je jednorázový a platí do $expires.";
    return smtp_send($to, 'Pozvánka do administrace Střední škola a vyšší odborná škola informatiky a financí Brno', mail_layout('Pozvánka do administrace', $inner), $text, $err);
}