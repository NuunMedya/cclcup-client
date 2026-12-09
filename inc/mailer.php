<?php
/**
 * E-posta gönderimi.
 *
 * config.php → 'smtp' ayarlarında sunucu (host) tanımlıysa e-postalar o hesapla
 * SMTP üzerinden gönderilir (önerilen: paylaşımlı hostinglerde PHP mail() ile
 * giden e-postalar çoğunlukla hiç çıkmaz ya da Gmail tarafından reddedilir).
 * Sunucu tanımlı değilse PHP mail() denenir.
 *
 * Ek kütüphane gerektirmez; PHP 7.1+ ile çalışır.
 */

/** Son gönderim hatası (yönetim sayfasında ve kayıt dosyasında gösterilir). */
function ccl_mail_error(?string $set = null): string
{
    static $error = '';
    if ($set !== null) {
        $error = $set;
    }
    return $error;
}

function ccl_mail_header(string $text): string
{
    return preg_match('/[^\x20-\x7E]/', $text) ? '=?UTF-8?B?' . base64_encode($text) . '?=' : $text;
}

function ccl_smtp_config(): array
{
    $s = ccl_config()['smtp'] ?? [];
    return [
        'host'   => trim((string) ($s['host'] ?? '')),
        'port'   => (int) ($s['port'] ?? 465),
        'secure' => strtolower(trim((string) ($s['secure'] ?? 'ssl'))),
        'user'   => (string) ($s['user'] ?? ''),
        'pass'   => (string) ($s['pass'] ?? ''),
        'from'   => (string) ($s['from'] ?? ''),
        'verify' => !isset($s['verify']) || filter_var($s['verify'], FILTER_VALIDATE_BOOLEAN),
    ];
}

/** Nasıl gönderileceği: 'smtp' ya da 'mail'. */
function ccl_mail_method(): string
{
    return ccl_smtp_config()['host'] !== '' ? 'smtp' : 'mail';
}

/**
 * Düz metin e-posta gönderir.
 * @param string $fromAddress SMTP kullanılıyorsa boş bırakılabilir (SMTP kullanıcısı kullanılır)
 */
function ccl_send_mail(string $to, string $subject, string $body, string $fromName, string $fromAddress = '', string $replyTo = ''): bool
{
    ccl_mail_error('');
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        ccl_mail_error('Alıcı adresi geçersiz: ' . $to);
        return false;
    }
    if ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $replyTo = '';
    }

    $smtp = ccl_smtp_config();
    if ($smtp['host'] !== '') {
        $from = filter_var($smtp['from'], FILTER_VALIDATE_EMAIL) ? $smtp['from']
            : (filter_var($smtp['user'], FILTER_VALIDATE_EMAIL) ? $smtp['user'] : $fromAddress);
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            ccl_mail_error('Gönderen adresi tanımlı değil (smtp.from).');
            return false;
        }
        return ccl_smtp_send($smtp, $from, $fromName, $to, $subject, $body, $replyTo);
    }

    if (!function_exists('mail')) {
        ccl_mail_error('Sunucuda PHP mail() kapalı ve SMTP ayarı yok.');
        return false;
    }
    $headers = ['MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: base64'];
    if (filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'From: ' . ccl_mail_header($fromName) . ' <' . $fromAddress . '>';
    }
    if ($replyTo !== '') {
        $headers[] = 'Reply-To: ' . $replyTo;
    }
    $params = filter_var($fromAddress, FILTER_VALIDATE_EMAIL) ? '-f' . $fromAddress : '';
    $ok = @mail($to, ccl_mail_header($subject), chunk_split(base64_encode($body)), implode("\r\n", $headers), $params);
    if (!$ok) {
        $err = error_get_last();
        ccl_mail_error('PHP mail() başarısız' . ($err ? ': ' . $err['message'] : '') . '. SMTP ayarlarını girmeniz önerilir.');
    }
    return $ok;
}

function ccl_smtp_send(array $s, string $from, string $fromName, string $to, string $subject, string $body, string $replyTo): bool
{
    $secure = $s['secure'];
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $s['host'] . ':' . $s['port'];
    $ctx = stream_context_create(['ssl' => [
        'verify_peer' => $s['verify'],
        'verify_peer_name' => $s['verify'],
        'allow_self_signed' => !$s['verify'],
        'SNI_enabled' => true,
        'peer_name' => $s['host'],
    ]]);
    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        ccl_mail_error('SMTP sunucusuna bağlanılamadı (' . $s['host'] . ':' . $s['port'] . '): ' . ($errstr ?: 'bilinmeyen hata'));
        return false;
    }
    stream_set_timeout($fp, 20);

    $read = static function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $cmd = static function (?string $command, array $expect, string $label) use ($fp, $read): bool {
        if ($command !== null) {
            fwrite($fp, $command . "\r\n");
        }
        $reply = $read();
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, $expect, true)) {
            ccl_mail_error('SMTP ' . $label . ' adımında hata: ' . trim($reply ?: 'yanıt yok'));
            return false;
        }
        return true;
    };

    $ehloName = preg_replace('/[^a-z0-9.\-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? '')) ?: 'localhost';
    $ok = $cmd(null, [220], 'bağlantı')
        && $cmd('EHLO ' . $ehloName, [250], 'EHLO');

    if ($ok && $secure === 'tls') {
        $ok = $cmd('STARTTLS', [220], 'STARTTLS');
        if ($ok) {
            $method = defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')
                ? STREAM_CRYPTO_METHOD_TLS_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT
                : STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (!@stream_socket_enable_crypto($fp, true, $method)) {
                ccl_mail_error('SMTP TLS şifrelemesi başlatılamadı (sertifika sorunu olabilir; smtp.verify ayarını false yapmayı deneyin).');
                $ok = false;
            } else {
                $ok = $cmd('EHLO ' . $ehloName, [250], 'EHLO');
            }
        }
    }
    if ($ok && $s['user'] !== '') {
        $ok = $cmd('AUTH LOGIN', [334], 'kimlik doğrulama')
            && $cmd(base64_encode($s['user']), [334], 'kullanıcı adı')
            && $cmd(base64_encode($s['pass']), [235], 'şifre (kullanıcı adı ya da şifre hatalı olabilir)');
    }

    if ($ok) {
        $date = date('r');
        $domain = substr(strrchr($from, '@'), 1) ?: 'localhost';
        $headers = [
            'Date: ' . $date,
            'From: ' . ccl_mail_header($fromName) . ' <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . ccl_mail_header($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        if ($replyTo !== '') {
            $headers[] = 'Reply-To: ' . $replyTo;
        }
        $message = implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($body), 76, "\r\n")) . "\r\n.";
        $ok = $cmd('MAIL FROM:<' . $from . '>', [250], 'gönderen (MAIL FROM)')
            && $cmd('RCPT TO:<' . $to . '>', [250, 251], 'alıcı (RCPT TO)')
            && $cmd('DATA', [354], 'DATA')
            && $cmd($message, [250], 'gönderim');
    }

    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return $ok;
}
