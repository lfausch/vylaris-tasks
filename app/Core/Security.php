<?php
declare(strict_types=1);

namespace VT\Core;

/** Rate-Limiting, Brute-Force-Schutz, Audit-Log, Upload-Prüfung. */
final class Security
{
    /** Zählt einen Treffer; gibt false zurück, wenn das Limit überschritten ist. */
    public static function hit(string $key, int $max, int $windowSec, int $blockSec = 0): bool
    {
        $key = substr($key, 0, 190);
        $nowTs = time();
        $row = DB::one('SELECT hits, window_start, blocked_until FROM vt_rate_limits WHERE rkey=?', [$key]);
        if ($row && (int)$row['blocked_until'] > $nowTs) return false;
        if (!$row || $nowTs - (int)$row['window_start'] >= $windowSec) {
            DB::q('INSERT INTO vt_rate_limits (rkey,hits,window_start,blocked_until) VALUES (?,?,?,0)
                   ON DUPLICATE KEY UPDATE hits=VALUES(hits), window_start=VALUES(window_start), blocked_until=0', [$key, 1, $nowTs]);
            return true;
        }
        $hits = (int)$row['hits'] + 1;
        $blocked = ($hits > $max && $blockSec > 0) ? $nowTs + $blockSec : 0;
        DB::q('UPDATE vt_rate_limits SET hits=?, blocked_until=? WHERE rkey=?', [$hits, $blocked, $key]);
        return $hits <= $max;
    }

    public static function remaining(string $key, int $max): int
    {
        $h = (int)DB::val('SELECT hits FROM vt_rate_limits WHERE rkey=?', [substr($key, 0, 190)]);
        return max(0, $max - $h);
    }

    public static function retryAfter(string $key): int
    {
        $b = (int)DB::val('SELECT blocked_until FROM vt_rate_limits WHERE rkey=?', [substr($key, 0, 190)]);
        return max(0, $b - time());
    }

    public static function audit(string $action, ?string $target = null, array $data = [], ?int $userId = null): void
    {
        try {
            DB::insert('vt_audit_log', [
                'user_id' => $userId ?? Auth::id(),
                'action' => $action,
                'target' => $target,
                'data' => $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null,
                'ip' => client_ip(),
            ]);
        } catch (\Throwable) {
        }
    }

    public static function cleanup(): void
    {
        DB::exec('DELETE FROM vt_rate_limits WHERE window_start < ? AND blocked_until < ?', [time() - 86400, time()]);
        DB::exec('DELETE FROM vt_login_tokens WHERE expires_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        DB::exec('DELETE FROM vt_audit_log WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 400 * 86400)]);
        DB::exec('DELETE FROM vt_api_log WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 30 * 86400)]);
    }

    /** Erlaubte Upload-Typen (Whitelist über Erweiterung + tatsächlichen MIME-Typ). */
    public const ALLOWED = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'gif' => ['image/gif'], 'webp' => ['image/webp'],
        'pdf' => ['application/pdf'], 'txt' => ['text/plain'], 'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'doc' => ['application/msword'], 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls' => ['application/vnd.ms-excel'], 'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'ppt' => ['application/vnd.ms-powerpoint'], 'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'ico' => ['image/vnd.microsoft.icon', 'image/x-icon', 'application/octet-stream'], 'zip' => ['application/zip'], 'md' => ['text/plain', 'text/markdown'], 'json' => ['application/json', 'text/plain'],
    ];

    /**
     * Speichert eine hochgeladene Datei sicher ausserhalb des Web-Zugriffs (storage/uploads).
     * @return array{filename:string,stored_name:string,mime:string,size:int}
     */
    public static function storeUpload(array $f, int $maxBytes = 15728640, ?array $onlyImages = null): array
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'] ?? '')) {
            throw new HttpError(422, t('err.upload_failed'), 'upload_failed');
        }
        if ($f['size'] > $maxBytes) throw new HttpError(413, t('err.upload_too_big', ['max' => human_size($maxBytes)]), 'upload_too_big');
        $name = preg_replace('/[^\p{L}\p{N} ._()\-]/u', '_', basename((string)$f['name'])) ?: 'datei';
        $name = mb_substr($name, 0, 150);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::ALLOWED[$ext])) throw new HttpError(422, t('err.upload_type'), 'upload_type');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: 'application/octet-stream';
        if (!in_array($mime, self::ALLOWED[$ext], true)) throw new HttpError(422, t('err.upload_type'), 'upload_type');
        if ($onlyImages !== null && !in_array($ext, $onlyImages, true)) throw new HttpError(422, t('err.upload_type'), 'upload_type');
        $stored = bin2hex(random_bytes(16)) . '.dat';
        $dir = APP_ROOT . '/storage/uploads';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        if (!move_uploaded_file($f['tmp_name'], "$dir/$stored")) throw new HttpError(500, t('err.upload_failed'), 'upload_failed');
        return ['filename' => $name, 'stored_name' => $stored, 'mime' => $mime, 'size' => (int)$f['size']];
    }
}
