<?php
declare(strict_types=1);

namespace VT\Services;

use VT\Core\{Config, DB, Security};

/** Hintergrundjobs ohne Dauerprozess: per HTTP-Cron-URL oder (optional) opportunistisch bei Seitenaufrufen. */
final class CronService
{
    /** Job => [Beschreibung, Mindestabstand in Sekunden, Sperrdauer] */
    public const JOBS = [
        'recurrence' => ['Wiederkehrende Aufgaben erzeugen', 300, 120],
        'reminders' => ['Fristen-Erinnerungen vorbereiten', 600, 120],
        'mail' => ['Ausstehende E-Mail-Benachrichtigungen versenden', 30, 120],
        'imap' => ['E-Mail-Postfächer prüfen und KI-Analyse durchführen', 240, 600],
        'assistant' => ['KI-Assistent: liegengebliebene Aufträge abarbeiten', 60, 300],
        'wakeups' => ['Assistent: fällige Erinnerungen und geplante Aufträge auslösen', 60, 120],
        'cleanup' => ['Bereinigungsarbeiten (Tokens, Logs, Rate-Limits, temporäre Dateien)', 3600, 300],
    ];

    public static function run(string $job, bool $force = false): array
    {
        if ($job === 'all') {
            $res = [];
            foreach (array_keys(self::JOBS) as $j) $res[$j] = self::run($j, $force);
            return $res;
        }
        if (!isset(self::JOBS[$job])) throw new \InvalidArgumentException('Unbekannter Job');
        [, $minGap, $lockFor] = self::JOBS[$job];
        $now = time();
        DB::q('INSERT IGNORE INTO vt_locks (name, locked_until) VALUES (?,0)', [$job]);
        // Atomare Sperre: verhindert parallele Ausführung
        $got = DB::exec('UPDATE vt_locks SET locked_until=? WHERE name=? AND locked_until < ?' . ($force ? '' : ' AND (last_run_at IS NULL OR last_run_at < ?)'),
            $force ? [$now + $lockFor, $job, $now] : [$now + $lockFor, $job, $now, date('Y-m-d H:i:s', $now - $minGap)]);
        if (!$got) return ['status' => 'skipped'];
        $start = microtime(true);
        try {
            $result = match ($job) {
                'recurrence' => ['created' => TaskService::runScheduledRecurrences()],
                'reminders' => ['reminders' => Notifier::dueReminders()],
                'mail' => ['sent' => Notifier::sendPendingEmails()],
                'imap' => MailAiService::runAll(),
                'assistant' => AssistantService::runPending(),
                'wakeups' => AssistantMemory::deliverDue(),
                'cleanup' => self::cleanup(),
            };
            $status = 'ok';
        } catch (\Throwable $e) {
            error_log("Cron $job: " . $e->getMessage());
            $result = ['error' => mb_substr($e->getMessage(), 0, 200)];
            $status = 'error';
        }
        DB::exec('UPDATE vt_locks SET locked_until=0, last_run_at=?, last_result=? WHERE name=?', [now(), mb_substr($status . ' ' . json_encode($result, JSON_UNESCAPED_UNICODE), 0, 250), $job]);
        return ['status' => $status, 'duration_ms' => (int)((microtime(true) - $start) * 1000)] + $result;
    }

    private static function cleanup(): array
    {
        Security::cleanup();
        $n = 0;
        foreach (glob(APP_ROOT . '/storage/tmp/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - 86400) { @unlink($f); $n++; }
        }
        foreach (glob(APP_ROOT . '/storage/sessions/sess_*') ?: [] as $f) {
            if (filemtime($f) < time() - 15 * 86400) @unlink($f);
        }
        DB::exec('DELETE FROM vt_notifications WHERE read_at IS NOT NULL AND created_at < ?', [date('Y-m-d H:i:s', time() - 90 * 86400)]);
        DB::exec('DELETE FROM vt_invitations WHERE (accepted_at IS NOT NULL OR expires_at < ?) AND created_at < ?', [now(), date('Y-m-d H:i:s', time() - 30 * 86400)]);
        DB::exec('DELETE FROM vt_chat_reads WHERE typing_until IS NOT NULL AND typing_until < ? AND last_read_id = 0', [now()]);
        return ['tmp_removed' => $n];
    }

    /** Opportunistischer Lauf (ohne echten Cron) – höchstens alle 60 Sekunden, nur leichte Jobs. */
    public static function lazy(): void
    {
        try {
            if (Config::setting('lazy_cron', '1') !== '1') return;
            if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
            $f = APP_ROOT . '/storage/cache/lazycron';
            if (is_file($f) && filemtime($f) > time() - 60) return;
            @touch($f);
            self::run('mail');
            self::run('reminders');
            self::run('wakeups');
            self::run('recurrence');
            self::run('cleanup');
        } catch (\Throwable $e) {
            error_log('Lazy-Cron: ' . $e->getMessage());
        }
    }

    public static function status(): array
    {
        $rows = array_column(DB::all('SELECT name,last_run_at,last_result FROM vt_locks'), null, 'name');
        $out = [];
        foreach (self::JOBS as $k => [$desc]) $out[] = ['job' => $k, 'description' => $desc, 'last_run_at' => $rows[$k]['last_run_at'] ?? null, 'last_result' => $rows[$k]['last_result'] ?? null];
        return $out;
    }
}
