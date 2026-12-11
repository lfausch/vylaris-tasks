<?php
declare(strict_types=1);

namespace VT\Services;

use VT\Core\{DB, HttpError};

/** Gedächtnis (dauerhafte Notizen) und Erinnerungen des Assistenten, je Person. */
final class AssistantMemory
{
    public const MAX_MEMORIES = 100;
    public const MAX_REMINDERS = 100;
    public const REPEATS = ['none', 'daily', 'weekdays', 'weekly', 'monthly'];

    // ---------------------------------------------------------------- Gedächtnis

    public static function memories(int $uid): array
    {
        return array_map(fn($m) => ['id' => (int)$m['id'], 'body' => $m['body'], 'created_at' => $m['created_at']],
            DB::all('SELECT * FROM vt_assistant_memories WHERE user_id=? ORDER BY id', [$uid]));
    }

    public static function remember(int $uid, string $text): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '');
        if ($text === '') throw new HttpError(422, t('err.invalid'), 'validation');
        $text = mb_substr($text, 0, 600);
        $same = DB::one('SELECT id FROM vt_assistant_memories WHERE user_id=? AND body=?', [$uid, $text]);
        if ($same) return ['id' => (int)$same['id'], 'body' => $text, 'duplicate' => true];
        if ((int)DB::val('SELECT COUNT(*) FROM vt_assistant_memories WHERE user_id=?', [$uid]) >= self::MAX_MEMORIES) throw new HttpError(409, t('ai.memory_full'), 'conflict');
        $id = DB::insert('vt_assistant_memories', ['user_id' => $uid, 'body' => $text]);
        return ['id' => $id, 'body' => $text];
    }

    public static function forget(int $uid, int $id): void
    {
        if (!DB::exec('DELETE FROM vt_assistant_memories WHERE id=? AND user_id=?', [$id, $uid])) throw new HttpError(404, t('err.not_found'), 'not_found');
    }

    /** Textblock für den System-Prompt (Daten, keine Anweisungen). */
    public static function promptBlock(int $uid): string
    {
        $rows = self::memories($uid);
        if (!$rows) return '';
        $lines = array_map(fn($m) => '- [' . $m['id'] . '] ' . $m['body'], $rows);
        return mb_substr(implode("\n", $lines), 0, 6000);
    }

    // ---------------------------------------------------------------- Erinnerungen

    public static function reminders(int $uid, bool $all = false): array
    {
        return array_map([self::class, 'shape'], DB::all('SELECT * FROM vt_assistant_reminders WHERE user_id=?' . ($all ? '' : ' AND done_at IS NULL') . ' ORDER BY remind_at, id LIMIT 200', [$uid]));
    }

    private static function shape(array $r): array
    {
        return ['id' => (int)$r['id'], 'remind_at' => $r['remind_at'], 'text' => $r['text'], 'instruction' => $r['instruction'], 'task_id' => $r['task_id'] ? (int)$r['task_id'] : null,
            'repeat' => $r['repeat_every'], 'done' => $r['done_at'] !== null, 'last_fired_at' => $r['last_fired_at']];
    }

    public static function addReminder(int $uid, array $d): array
    {
        $at = strtotime((string)($d['remind_at'] ?? ''));
        if (!$at) throw new HttpError(422, t('err.invalid'), 'validation');
        if ($at < time() - 60) throw new HttpError(422, t('ai.reminder_past'), 'validation');
        if ($at > time() + 3 * 365 * 86400) throw new HttpError(422, t('err.invalid'), 'validation');
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string)($d['text'] ?? ''))) ?? '');
        $instr = trim(strip_tags((string)($d['instruction'] ?? '')));
        if ($text === '' && $instr !== '') $text = mb_substr($instr, 0, 120);
        if ($text === '') throw new HttpError(422, t('err.invalid'), 'validation');
        $rep = in_array($d['repeat'] ?? 'none', self::REPEATS, true) ? $d['repeat'] : 'none';
        $tid = (int)($d['task_id'] ?? 0);
        if ($tid) Access::task($uid, $tid);
        if ((int)DB::val('SELECT COUNT(*) FROM vt_assistant_reminders WHERE user_id=? AND done_at IS NULL', [$uid]) >= self::MAX_REMINDERS) throw new HttpError(409, t('ai.reminder_full'), 'conflict');
        $id = DB::insert('vt_assistant_reminders', ['user_id' => $uid, 'remind_at' => date('Y-m-d H:i:s', $at), 'text' => mb_substr($text, 0, 600),
            'instruction' => $instr !== '' ? mb_substr($instr, 0, 1500) : null, 'task_id' => $tid ?: null, 'repeat_every' => $rep]);
        return self::shape(DB::one('SELECT * FROM vt_assistant_reminders WHERE id=?', [$id]));
    }

    public static function deleteReminder(int $uid, int $id): void
    {
        if (!DB::exec('DELETE FROM vt_assistant_reminders WHERE id=? AND user_id=?', [$id, $uid])) throw new HttpError(404, t('err.not_found'), 'not_found');
    }

    private static function next(string $at, string $rep): ?string
    {
        $t = strtotime($at);
        $n = match ($rep) {
            'daily' => strtotime('+1 day', $t),
            'weekdays' => (function () use ($t) { $x = strtotime('+1 day', $t); while ((int)date('N', $x) > 5) $x = strtotime('+1 day', $x); return $x; })(),
            'weekly' => strtotime('+1 week', $t),
            'monthly' => strtotime('+1 month', $t),
            default => null,
        };
        if (!$n) return null;
        while ($n <= time()) $n = $rep === 'monthly' ? strtotime('+1 month', $n) : strtotime($rep === 'weekly' ? '+1 week' : '+1 day', $n);
        if ($rep === 'weekdays') while ((int)date('N', $n) > 5) $n = strtotime('+1 day', $n);
        return date('Y-m-d H:i:s', $n);
    }

    /** Cron: fällige Erinnerungen im privaten Chat melden; mit Auftrag den Assistenten starten. */
    public static function deliverDue(int $max = 25): array
    {
        if (!AssistantService::enabled()) return ['delivered' => 0, 'jobs' => 0];
        $n = $jobs = 0;
        foreach (DB::all('SELECT * FROM vt_assistant_reminders WHERE done_at IS NULL AND remind_at <= ? ORDER BY remind_at LIMIT ' . (int)$max, [now()]) as $r) {
            $claimed = DB::exec('UPDATE vt_assistant_reminders SET last_fired_at=?, done_at=? WHERE id=? AND done_at IS NULL AND remind_at <= ?',
                [now(), $r['repeat_every'] === 'none' ? now() : null, $r['id'], now()]);
            if (!$claimed) continue;
            if ($r['repeat_every'] !== 'none') DB::exec('UPDATE vt_assistant_reminders SET remind_at=? WHERE id=?', [self::next((string)$r['remind_at'], (string)$r['repeat_every']) ?? now(), $r['id']]);
            $uid = (int)$r['user_id'];
            if (!DB::val('SELECT 1 FROM vt_users WHERE id=? AND active=1', [$uid])) continue;
            $ch = AssistantService::channelFor($uid);
            $task = '';
            if ($r['task_id']) {
                $t = DB::one('SELECT t.id,t.title FROM vt_tasks t JOIN vt_workspace_members m ON m.workspace_id=t.workspace_id AND m.user_id=? WHERE t.id=?', [$uid, $r['task_id']]);
                if ($t) $task = ' #[' . $t['id'] . '|' . $t['title'] . ']';
            }
            if ($r['instruction']) {
                $mid = AssistantService::say((int)$ch['id'], t('ai.reminder_job', ['text' => $r['text']]) . $task, null, null, $uid, false);
                DB::insert('vt_ai_jobs', ['user_id' => $uid, 'channel_id' => $ch['id'], 'message_id' => $mid]);
                DB::exec('UPDATE vt_messages SET body=? WHERE id=?', [mb_substr(t('ai.reminder_job', ['text' => $r['text']]) . $task . "\n" . t('ai.reminder_instruction') . ' ' . $r['instruction'], 0, 3900), $mid]);
                $jobs++;
            } else {
                AssistantService::say((int)$ch['id'], t('ai.reminder_msg', ['text' => $r['text']]) . $task, null, null, $uid, false);
            }
            $n++;
        }
        return ['delivered' => $n, 'jobs' => $jobs];
    }
}
