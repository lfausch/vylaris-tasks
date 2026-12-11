<?php
declare(strict_types=1);

namespace VT\Services;

use VT\Core\{DB, HttpError};

/**
 * Zentrale Zugriffskontrolle. Jede Datenabfrage läuft über Workspace-Mitgliedschaft –
 * so kann kein Benutzer Daten fremder Workspaces lesen oder verändern.
 */
final class Access
{
    public static function workspaceIds(int $uid): array
    {
        return array_map('intval', DB::col('SELECT workspace_id FROM vt_workspace_members WHERE user_id=?', [$uid]));
    }

    public static function workspace(int $uid, int $wid): array
    {
        $w = DB::one('SELECT w.* FROM vt_workspaces w JOIN vt_workspace_members m ON m.workspace_id=w.id AND m.user_id=? WHERE w.id=?', [$uid, $wid]);
        if (!$w) throw new HttpError(404, t('err.not_found'), 'not_found');
        return $w;
    }

    public static function project(int $uid, int $pid): array
    {
        $p = DB::one('SELECT p.* FROM vt_projects p JOIN vt_workspace_members m ON m.workspace_id=p.workspace_id AND m.user_id=? WHERE p.id=?', [$uid, $pid]);
        if (!$p) throw new HttpError(404, t('err.not_found'), 'not_found');
        return $p;
    }

    public static function task(int $uid, int $tid): array
    {
        $r = DB::one('SELECT t.* FROM vt_tasks t JOIN vt_workspace_members m ON m.workspace_id=t.workspace_id AND m.user_id=? WHERE t.id=?', [$uid, $tid]);
        if (!$r) throw new HttpError(404, t('err.not_found'), 'not_found');
        return $r;
    }

    public static function isMember(int $wid, int $uid): bool
    {
        return (bool)DB::val('SELECT 1 FROM vt_workspace_members WHERE workspace_id=? AND user_id=?', [$wid, $uid]);
    }

    /** Prüft, dass alle Benutzer-IDs Mitglieder des Workspaces sind; gibt bereinigte Liste zurück. */
    public static function membersOnly(int $wid, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return [];
        return array_map('intval', DB::col('SELECT user_id FROM vt_workspace_members WHERE workspace_id=? AND user_id IN (' . DB::in($ids) . ')', [$wid, ...$ids]));
    }

    public static function channel(int $uid, int $cid): array
    {
        $c = DB::one('SELECT * FROM vt_channels WHERE id=?', [$cid]);
        if (!$c) throw new HttpError(404, t('err.not_found'), 'not_found');
        if ($c['type'] === 'assistant') {
            if ((int)$c['owner_id'] !== $uid) throw new HttpError(404, t('err.not_found'), 'not_found');
            return $c;
        }
        if ($c['type'] !== 'global' && !self::isMember((int)$c['workspace_id'], $uid)) throw new HttpError(404, t('err.not_found'), 'not_found');
        return $c;
    }

    public static function admin(array $user): void
    {
        if (!(int)$user['is_admin']) throw new HttpError(403, t('err.admin_only'), 'forbidden');
    }
}
