<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, DB, HttpError, Request, Security};
use VT\Services\{AssistantMemory, AssistantService};

/** Endpunkte rund um den KI-Assistenten: privater Kanal, Aufträge, Bestätigungen, Protokoll. */
final class AssistantController
{
    private static function ready(): void
    {
        if (!AssistantService::enabled()) throw new HttpError(409, t('ai.not_configured'), 'conflict');
    }

    public static function channel(Request $r): array
    {
        self::ready();
        $c = AssistantService::channelFor(Auth::id());
        return ['id' => (int)$c['id'], 'name' => AssistantService::name(), 'mode' => AssistantService::mode(),
            'prompts' => array_map(fn($k) => t("ai.prompt.$k"), ['day', 'overdue', 'status', 'distribute', 'report', 'inbox'])];
    }

    /** Führt einen wartenden Auftrag aus (der Browser ruft das direkt nach dem Senden auf und wartet auf die Antwort). */
    public static function run(Request $r, array $p): array
    {
        self::ready();
        $uid = Auth::id();
        session_write_close();
        return AssistantService::runJob((int)$p['id'], $uid);
    }

    public static function confirm(Request $r, array $p): array
    {
        self::ready();
        return AssistantService::confirm((int)$p['id'], Auth::id());
    }

    public static function reject(Request $r, array $p): array
    {
        return AssistantService::reject((int)$p['id'], Auth::id());
    }

    public static function undo(Request $r, array $p): array
    {
        self::ready();
        return AssistantService::undo((int)$p['id'], Auth::id());
    }

    public static function actions(Request $r): array
    {
        return AssistantService::log(Auth::id(), (int)($r->int('limit') ?? 50));
    }

    /** Löscht den gesamten privaten Chatverlauf mit dem Assistenten (Gedächtnis und Erinnerungen bleiben). */
    public static function clearChannel(Request $r): array
    {
        self::ready();
        $c = AssistantService::channelFor(Auth::id());
        if (DB::val("SELECT 1 FROM vt_ai_jobs WHERE channel_id=? AND status IN ('pending','running') AND created_at > ?", [$c['id'], date('Y-m-d H:i:s', time() - 300)])) throw new HttpError(409, t('ai.clear_busy'), 'conflict');
        $n = (int)DB::val('SELECT COUNT(*) FROM vt_messages WHERE channel_id=?', [$c['id']]);
        DB::exec('DELETE FROM vt_ai_actions WHERE channel_id=?', [$c['id']]);
        DB::exec('DELETE FROM vt_ai_jobs WHERE channel_id=?', [$c['id']]);
        DB::exec('DELETE FROM vt_messages WHERE channel_id=?', [$c['id']]);
        Security::audit('assistant.chat_cleared', null, ['messages' => $n]);
        return ['ok' => true, 'deleted' => $n];
    }

    // ---- Gedächtnis und Erinnerungen (je Person)

    public static function memories(Request $r): array { return AssistantMemory::memories(Auth::id()); }

    public static function memoryAdd(Request $r): array
    {
        if (!Security::hit('mem:' . Auth::id(), 60, 300)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        return AssistantMemory::remember(Auth::id(), $r->str('body'));
    }

    public static function memoryDelete(Request $r, array $p): array { AssistantMemory::forget(Auth::id(), (int)$p['id']); return ['ok' => true]; }

    public static function reminders(Request $r): array { return AssistantMemory::reminders(Auth::id(), $r->str('all') === '1'); }

    public static function reminderAdd(Request $r): array
    {
        if (!Security::hit('rem:' . Auth::id(), 60, 300)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        return AssistantMemory::addReminder(Auth::id(), ['remind_at' => $r->str('remind_at'), 'text' => $r->str('text'), 'instruction' => $r->str('instruction'), 'repeat' => $r->str('repeat') ?: 'none', 'task_id' => $r->int('task_id')]);
    }

    public static function reminderDelete(Request $r, array $p): array { AssistantMemory::deleteReminder(Auth::id(), (int)$p['id']); return ['ok' => true]; }
}
