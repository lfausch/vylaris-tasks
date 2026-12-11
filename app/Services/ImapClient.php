<?php
declare(strict_types=1);

namespace VT\Services;

/**
 * Minimaler, ausschliesslich lesender IMAP-Client (ohne PHP-imap-Erweiterung).
 * Verwendet nur LOGIN, EXAMINE (schreibgeschützt), UID SEARCH, UID FETCH mit BODY.PEEK. Löscht oder versendet nie etwas.
 */
final class ImapClient
{
    /** @var resource|null */
    private $fp = null;
    private int $tag = 0;

    public function __construct(private string $host, private int $port, private string $enc, private string $user, private string $pass) {}

    public function connect(): void
    {
        $remote = ($this->enc === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) throw new \RuntimeException("IMAP-Verbindung fehlgeschlagen: $errstr ($errno)");
        $this->fp = $fp;
        stream_set_timeout($fp, 25);
        $greet = (string)fgets($fp, 2048);
        if (!str_starts_with($greet, '* OK') && !str_starts_with($greet, '* PREAUTH')) throw new \RuntimeException('Unerwartete IMAP-Begrüssung');
        if ($this->enc === 'tls') {
            $this->cmd('STARTTLS');
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new \RuntimeException('STARTTLS fehlgeschlagen');
        }
        $this->cmd('LOGIN ' . $this->quote($this->user) . ' ' . $this->quote($this->pass));
    }

    private function quote(string $s): string
    {
        return '"' . addcslashes(str_replace(["\r", "\n"], '', $s), "\"\\") . '"';
    }

    /** @return string[] Rohzeilen der Antwort (inkl. Literale) */
    private function cmd(string $cmd): array
    {
        $tag = 'A' . (++$this->tag);
        fwrite($this->fp, "$tag $cmd\r\n");
        $lines = [];
        while (($line = fgets($this->fp, 65536)) !== false) {
            // Literal {n}
            if (preg_match('/\{(\d+)\}\r?\n$/', $line, $m)) {
                $n = (int)$m[1];
                $buf = '';
                while (strlen($buf) < $n && !feof($this->fp)) {
                    $chunk = fread($this->fp, min(65536, $n - strlen($buf)));
                    if ($chunk === false || $chunk === '') break;
                    $buf .= $chunk;
                }
                $lines[] = $line . $buf;
                continue;
            }
            if (str_starts_with($line, $tag . ' ')) {
                if (!preg_match('/^' . $tag . ' OK/i', $line)) {
                    throw new \RuntimeException('IMAP-Fehler: ' . trim(preg_replace('/^' . $tag . '\s+/', '', $line) ?? $line));
                }
                return $lines;
            }
            $lines[] = $line;
        }
        throw new \RuntimeException('IMAP-Verbindung unterbrochen');
    }

    /** @return array{uidvalidity:string,uidnext:int,exists:int} */
    public function examine(string $folder): array
    {
        $lines = $this->cmd('EXAMINE ' . $this->quote($folder));
        $all = implode('', $lines);
        return [
            'uidvalidity' => preg_match('/UIDVALIDITY (\d+)/', $all, $m) ? $m[1] : '',
            'uidnext' => preg_match('/UIDNEXT (\d+)/', $all, $m) ? (int)$m[1] : 0,
            'exists' => preg_match('/(\d+) EXISTS/', $all, $m) ? (int)$m[1] : 0,
        ];
    }

    public function listFolders(): array
    {
        $out = [];
        foreach ($this->cmd('LIST "" "*"') as $l) {
            if (preg_match('/^\* LIST \(([^)]*)\) "[^"]*" (?:"((?:[^"\\\\]|\\\\.)*)"|(\S+))/', $l, $m)) {
                if (stripos($m[1], '\\Noselect') !== false) continue;
                $out[] = $m[2] !== '' ? stripcslashes($m[2]) : $m[3];
            }
        }
        return $out;
    }

    /** @return int[] UIDs grösser als $lastUid */
    public function newUids(int $lastUid, int $limit = 25): array
    {
        $lines = $this->cmd('UID SEARCH UID ' . ($lastUid + 1) . ':*');
        $uids = [];
        foreach ($lines as $l) if (str_starts_with($l, '* SEARCH')) foreach (preg_split('/\s+/', trim(substr($l, 8))) as $u) if (ctype_digit($u) && (int)$u > $lastUid) $uids[] = (int)$u;
        sort($uids);
        return array_slice($uids, 0, $limit);
    }

    /** Lädt den Anfang einer Nachricht (read-only, ohne \Seen zu setzen). */
    public function fetchRaw(int $uid, int $maxBytes = 90000): string
    {
        $lines = $this->cmd("UID FETCH $uid (BODY.PEEK[]<0.$maxBytes>)");
        $raw = implode('', $lines);
        if (preg_match('/\{(\d+)\}\r?\n/', $raw, $m, PREG_OFFSET_CAPTURE)) {
            return substr($raw, $m[0][1] + strlen($m[0][0]), (int)$m[1][0]);
        }
        return '';
    }

    public function close(): void
    {
        if ($this->fp) {
            try { fwrite($this->fp, 'A' . (++$this->tag) . " LOGOUT\r\n"); } catch (\Throwable) {}
            fclose($this->fp);
            $this->fp = null;
        }
    }

    // ---------------------------------------------------------------- MIME

    /** @return array{from:string,subject:string,message_id:?string,date:?string,body:string} */
    public static function parse(string $raw): array
    {
        [$hdr, $body] = self::split($raw);
        $h = self::headers($hdr);
        $text = self::textFrom($h, $body);
        return [
            'from' => self::decodeWords($h['from'] ?? ''), 'to' => self::decodeWords($h['to'] ?? ''), 'cc' => self::decodeWords($h['cc'] ?? ''), 'subject' => self::decodeWords($h['subject'] ?? ''),
            'message_id' => isset($h['message-id']) ? trim($h['message-id']) : null,
            'date' => isset($h['date']) && ($t = strtotime($h['date'])) ? date('Y-m-d H:i:s', $t) : null,
            'body' => trim($text),
        ];
    }

    /**
     * Zerlegt eine Adresszeile («Name <a@b.ch>, c@d.ch») in Einträge mit E-Mail (klein geschrieben) und Name.
     * @return array<int,array{email:string,name:string}>
     */
    public static function addresses(string $line): array
    {
        $out = []; $buf = ''; $q = false; $angle = false;
        foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            if ($ch === '"') $q = !$q;
            elseif (!$q && $ch === '<') $angle = true;
            elseif (!$q && $ch === '>') $angle = false;
            if ($ch === ',' && !$q && !$angle) { $out[] = $buf; $buf = ''; continue; }
            $buf .= $ch;
        }
        $out[] = $buf;
        $res = [];
        foreach ($out as $part) {
            $part = trim($part);
            if ($part === '') continue;
            if (preg_match('/<([^<>@\s]+@[^<>\s]+)>/', $part, $m)) $email = $m[1];
            elseif (preg_match('/([^\s<>",;]+@[^\s<>",;]+)/', $part, $m)) $email = $m[1];
            else continue;
            $name = trim(preg_replace('/<[^>]*>/', '', $part) ?? '', " \t\"'");
            if ($name === $email) $name = '';
            $res[] = ['email' => mb_strtolower($email), 'name' => $name];
        }
        return $res;
    }

    private static function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        return $pos === false ? [$raw, ''] : [substr($raw, 0, $pos), substr($raw, $pos + 2)];
    }

    private static function headers(string $hdr): array
    {
        $hdr = preg_replace("/\n[ \t]+/", ' ', $hdr) ?? $hdr;
        $out = [];
        foreach (explode("\n", $hdr) as $line) if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $k = strtolower(trim($k));
            if (!isset($out[$k])) $out[$k] = trim($v);
        }
        return $out;
    }

    public static function decodeWords(string $s): string
    {
        $s = preg_replace('/(\?=)\s+(=\?)/', '$1$2', $s) ?? $s;
        return trim((string)preg_replace_callback('/=\?([^?]+)\?([BbQq])\?([^?]*)\?=/', function ($m) {
            $txt = strtoupper($m[2]) === 'B' ? base64_decode($m[3]) : quoted_printable_decode(str_replace('_', ' ', $m[3]));
            return self::toUtf8((string)$txt, $m[1]);
        }, $s));
    }

    private static function toUtf8(string $s, string $charset): string
    {
        $charset = strtoupper(trim($charset));
        if ($charset === 'UTF-8' || $charset === 'US-ASCII' || $charset === '') return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
        $r = @mb_convert_encoding($s, 'UTF-8', $charset);
        return $r === false ? $s : $r;
    }

    private static function param(string $header, string $name): ?string
    {
        return preg_match('/' . $name . '\s*=\s*(?:"([^"]*)"|([^;\s]+))/i', $header, $m) ? ($m[1] !== '' ? $m[1] : ($m[2] ?? null)) : null;
    }

    private static function textFrom(array $h, string $body, int $depth = 0): string
    {
        $ct = strtolower($h['content-type'] ?? 'text/plain');
        $cte = strtolower($h['content-transfer-encoding'] ?? '7bit');
        if ($depth > 5) return '';
        if (str_starts_with($ct, 'multipart/')) {
            $b = self::param($h['content-type'] ?? '', 'boundary');
            if (!$b) return '';
            $plain = $html = '';
            foreach (preg_split('/\n--' . preg_quote($b, '/') . '(?:--)?[ \t]*\n?/', "\n" . $body) ?: [] as $part) {
                if (trim($part) === '') continue;
                [$ph, $pb] = self::split($part);
                $hh = self::headers($ph);
                if (str_contains(strtolower($hh['content-disposition'] ?? ''), 'attachment')) continue;
                $pct = strtolower($hh['content-type'] ?? 'text/plain');
                $t = self::textFrom($hh, $pb, $depth + 1);
                if ($t === '') continue;
                if (str_starts_with($pct, 'text/html')) $html = $html ?: $t; else $plain = $plain ?: $t;
            }
            return $plain !== '' ? $plain : $html;
        }
        if (!str_starts_with($ct, 'text/')) return '';
        $data = match ($cte) {
            'base64' => (string)base64_decode(preg_replace('/\s+/', '', $body) ?? ''),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
        $data = self::toUtf8($data, self::param($h['content-type'] ?? '', 'charset') ?? 'UTF-8');
        if (str_starts_with($ct, 'text/html')) {
            $data = preg_replace('#<(script|style)\b.*?</\1>#is', '', $data) ?? $data;
            $data = preg_replace('#<br\s*/?>|</p>|</div>|</tr>|</li>#i', "\n", $data) ?? $data;
            $data = html_entity_decode(strip_tags($data), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return trim((string)preg_replace(["/[ \t]+/", "/\n{3,}/"], [' ', "\n\n"], $data));
    }
}
