<?php
declare(strict_types=1);

namespace VT\Core;

/** Eigener SMTP-Client (SSL/TLS/STARTTLS, AUTH LOGIN/PLAIN), keine Abhängigkeiten. */
final class Mailer
{
    public static array $lastLog = [];

    public static function config(): array
    {
        return [
            'host' => (string)Config::setting('smtp_host', ''),
            'port' => (int)Config::setting('smtp_port', '587'),
            'enc' => (string)Config::setting('smtp_enc', 'tls'),
            'user' => (string)Config::setting('smtp_user', ''),
            'pass' => ($p = (string)Config::setting('smtp_pass', '')) !== '' ? (Crypto::decrypt($p) ?? '') : '',
            'from' => (string)Config::setting('smtp_from', ''),
            'from_name' => (string)Config::setting('smtp_from_name', Branding::name()),
        ];
    }

    public static function configured(): bool
    {
        $c = self::config();
        return $c['host'] !== '' && $c['from'] !== '';
    }

    /** Rendert ein gebrandetes Mail-Template und versendet es. */
    public static function sendTemplate(string $to, string $subject, string $tpl, array $vars = []): bool
    {
        $vars += ['app' => Branding::name()];
        $html = View::renderMail($tpl, $subject, $vars);
        $text = trim(html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</p>|</tr>#i', "\n", $html) ?? ''), ENT_QUOTES, 'UTF-8'));
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        try {
            return self::send($to, $subject, $html, $text);
        } catch (\Throwable $e) {
            self::log('Mailversand fehlgeschlagen: ' . $e->getMessage());
            return false;
        }
    }

    public static function send(string $to, string $subject, string $html, string $text = '', ?array $cfg = null): bool
    {
        $c = $cfg ?? self::config();
        if ($c['host'] === '' || $c['from'] === '') throw new \RuntimeException(t('err.smtp_not_configured'));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('Ungültige Empfängeradresse');
        $to = str_replace(["\r", "\n"], '', $to);
        $boundary = 'b' . bin2hex(random_bytes(12));
        $fromName = self::encodeHeader(str_replace(["\r", "\n"], '', $c['from_name'] ?: Branding::name()));
        $domain = substr(strrchr($c['from'], '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . date('r'),
            "From: $fromName <{$c['from']}>",
            "To: <$to>",
            'Subject: ' . self::encodeHeader(str_replace(["\r", "\n"], '', $subject)),
            'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'X-Auto-Response-Suppress: All',
            "Content-Type: multipart/alternative; boundary=\"$boundary\"",
        ];
        $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($text ?: strip_tags($html))) . "\r\n"
            . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html)) . "\r\n--$boundary--\r\n";

        self::$lastLog = [];
        $host = $c['host'];
        $port = $c['port'];
        $remote = ($c['enc'] === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) throw new \RuntimeException("SMTP-Verbindung fehlgeschlagen: $errstr ($errno)");
        stream_set_timeout($fp, 20);
        try {
            self::expect($fp, [220]);
            $ehlo = 'EHLO ' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
            self::cmd($fp, $ehlo, [250]);
            if ($c['enc'] === 'tls') {
                self::cmd($fp, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new \RuntimeException('STARTTLS fehlgeschlagen');
                self::cmd($fp, $ehlo, [250]);
            }
            if ($c['user'] !== '') {
                self::cmd($fp, 'AUTH LOGIN', [334]);
                self::cmd($fp, base64_encode($c['user']), [334], true);
                self::cmd($fp, base64_encode($c['pass']), [235], true);
            }
            self::cmd($fp, 'MAIL FROM:<' . $c['from'] . '>', [250]);
            self::cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
            self::cmd($fp, 'DATA', [354]);
            $data = implode("\r\n", $headers) . "\r\n\r\n" . $body;
            $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $data));
            $data = str_replace("\n", "\r\n", $data);
            fwrite($fp, $data . "\r\n.\r\n");
            self::expect($fp, [250]);
            self::cmd($fp, 'QUIT', [221]);
        } finally {
            fclose($fp);
        }
        return true;
    }

    private static function encodeHeader(string $s): string
    {
        return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    private static function cmd($fp, string $cmd, array $ok, bool $secret = false): string
    {
        fwrite($fp, $cmd . "\r\n");
        self::$lastLog[] = 'C: ' . ($secret ? '***' : $cmd);
        return self::expect($fp, $ok);
    }

    private static function expect($fp, array $codes): string
    {
        $resp = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        self::$lastLog[] = 'S: ' . trim($resp);
        $code = (int)substr($resp, 0, 3);
        if (!in_array($code, $codes, true)) throw new \RuntimeException('SMTP-Fehler: ' . trim($resp));
        return $resp;
    }

    public static function log(string $msg): void
    {
        @file_put_contents(APP_ROOT . '/storage/logs/mail.log', '[' . now() . '] ' . $msg . "\n", FILE_APPEND);
    }
}
