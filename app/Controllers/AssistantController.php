<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, HttpError, Request};
use VT\Services\AssistantService;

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
}
