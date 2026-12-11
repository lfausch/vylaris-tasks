<?php
declare(strict_types=1);

namespace VT\Services;

use VT\Core\{Auth, DB, HttpError};

/**
 * Abwesenheiten (Urlaub, Krankheit, Weiterbildung, Sonstiges) mit optionaler Vertretung.
 * Sichtbar ist eine Abwesenheit für die Person selbst, für Administratoren und für alle, die mit ihr einen Workspace teilen.
 * Krankheit und Notizen sehen nur die Person selbst und Administratoren; andere sehen «Abwesend».
 */
final class AbsenceService
{
    public const TYPES = ['vacation', 'sick', 'training', 'other'];
    public const MAX_DAYS = 400;

    private static function isAdmin(?array $u = null): bool
    {
        $u ??= Auth::user();
        return $u && (int)$u['is_admin'] === 1;
    }

    private static function date(mixed $v, string $field): string
    {
        $s = is_scalar($v) ? trim((string)$v) : '';
        $d = \DateTime::createFromFormat('Y-m-d', $s);
        if (!$d || $d->format('Y-m-d') !== $s) throw new HttpError(422, t('absence.bad_date'), 'validation');
        return $s;
    }

    /** Ob $viewer die Abwesenheiten von $uid sehen darf (selbst, Admin oder gemeinsamer Workspace). */
    public static function canSee(int $viewer, int $uid): bool
    {
        if ($viewer === $uid || self::isAdmin()) return true;
        return self::shareWorkspace($viewer, $uid);
    }

    public static function shareWorkspace(int $a, int $b): bool
    {
        return (bool)DB::val('SELECT 1 FROM vt_workspace_members a JOIN vt_workspace_members b ON a.workspace_id=b.workspace_id WHERE a.user_id=? AND b.user_id=? LIMIT 1', [$a, $b]);
    }

    public static function shape(array $a, bool $full): array
    {
        $type = $a['type'];
        return [
            'id' => (int)$a['id'], 'user_id' => (int)$a['user_id'], 'user_name' => $a['user_name'] ?? null, 'user_color' => $a['user_color'] ?? null,
            'type' => $full ? $type : ($type === 'sick' ? 'other' : $type),
            'start_date' => $a['start_date'], 'end_date' => $a['end_date'],
            'note' => $full ? $a['note'] : null,
            'substitute_id' => $a['substitute_id'] ? (int)$a['substitute_id'] : null, 'substitute_name' => $a['substitute_name'] ?? null,
            'editable' => $full,
        ];
    }

    /** Abwesenheiten im Zeitraum. Ohne $userIds: alle Personen, die der Betrachter sehen darf. */
    public static function range(string $from, string $to, ?array $userIds = null, ?int $workspaceId = null): array
    {
        $me = Auth::id();
        $sql = 'SELECT a.*, u.name AS user_name, u.color AS user_color, s.name AS substitute_name FROM vt_absences a JOIN vt_users u ON u.id=a.user_id AND u.active=1 LEFT JOIN vt_users s ON s.id=a.substitute_id WHERE a.end_date>=? AND a.start_date<=?';
        $params = [$from, $to];
        if ($workspaceId) { $sql .= ' AND a.user_id IN (SELECT user_id FROM vt_workspace_members WHERE workspace_id=?)'; $params[] = $workspaceId; }
        elseif (!self::isAdmin()) { $sql .= ' AND (a.user_id=? OR a.user_id IN (SELECT b.user_id FROM vt_workspace_members b WHERE b.workspace_id IN (SELECT workspace_id FROM vt_workspace_members WHERE user_id=?)))'; array_push($params, $me, $me); }
        if ($userIds !== null) {
            if (!$userIds) return [];
            $sql .= ' AND a.user_id IN (' . implode(',', array_map('intval', $userIds)) . ')';
        }
        $sql .= ' ORDER BY a.start_date, a.id';
        return array_map(fn($a) => self::shape($a, (int)$a['user_id'] === $me || self::isAdmin()), DB::all($sql, $params));
    }

    public static function create(int $actor, array $in): array
    {
        $uid = (int)($in['user_id'] ?? 0) ?: $actor;
        if ($uid !== $actor && !self::isAdmin()) throw new HttpError(403, t('absence.forbidden'), 'forbidden');
        if (!DB::val('SELECT id FROM vt_users WHERE id=? AND active=1 AND is_assistant=0', [$uid])) throw new HttpError(422, t('absence.bad_user'), 'validation');
        $d = self::fields($uid, $in, null);
        $id = (int)DB::insert('vt_absences', ['user_id' => $uid, 'type' => $d['type'], 'start_date' => $d['start_date'], 'end_date' => $d['end_date'], 'note' => $d['note'], 'substitute_id' => $d['substitute_id'], 'created_by' => $actor]);
        if ($d['substitute_id'] && $d['substitute_id'] !== $actor) {
            $name = (string)DB::val('SELECT name FROM vt_users WHERE id=?', [$uid]);
            Notifier::notify($d['substitute_id'], 'assigned', t('absence.notif_sub', ['name' => $name, 'from' => self::fmt($d['start_date']), 'to' => self::fmt($d['end_date'])]), null, 'absences', $actor);
        }
        \VT\Core\Security::audit('absence.created', 'absence:' . $id, ['user_id' => $uid], $actor);
        return self::get($id);
    }

    public static function update(int $actor, int $id, array $in): array
    {
        $a = self::row($id, $actor);
        $d = self::fields((int)$a['user_id'], $in + ['type' => $a['type'], 'start_date' => $a['start_date'], 'end_date' => $a['end_date'], 'note' => $a['note'], 'substitute_id' => $a['substitute_id']], $a);
        DB::q('UPDATE vt_absences SET type=?, start_date=?, end_date=?, note=?, substitute_id=? WHERE id=?', [$d['type'], $d['start_date'], $d['end_date'], $d['note'], $d['substitute_id'], $id]);
        return self::get($id);
    }

    public static function delete(int $actor, int $id): void
    {
        self::row($id, $actor);
        DB::q('DELETE FROM vt_absences WHERE id=?', [$id]);
    }

    /** Eine Abwesenheit, die der Handelnde ändern darf (eigene oder als Admin). */
    public static function row(int $id, int $actor): array
    {
        $a = DB::one('SELECT * FROM vt_absences WHERE id=?', [$id]);
        if (!$a || ((int)$a['user_id'] !== $actor && !self::isAdmin())) throw new HttpError(404, t('err.not_found'), 'not_found');
        return $a;
    }

    public static function get(int $id): array
    {
        $a = DB::one('SELECT a.*, u.name AS user_name, u.color AS user_color, s.name AS substitute_name FROM vt_absences a JOIN vt_users u ON u.id=a.user_id LEFT JOIN vt_users s ON s.id=a.substitute_id WHERE a.id=?', [$id]);
        return self::shape($a, true);
    }

    private static function fields(int $uid, array $in, ?array $old): array
    {
        $type = (string)($in['type'] ?? 'vacation');
        if (!in_array($type, self::TYPES, true)) throw new HttpError(422, t('absence.bad_type'), 'validation');
        $from = self::date($in['start_date'] ?? '', 'start_date');
        $to = self::date($in['end_date'] ?? $from, 'end_date');
        if ($to < $from) throw new HttpError(422, t('absence.order'), 'validation');
        if ((strtotime($to) - strtotime($from)) / 86400 > self::MAX_DAYS) throw new HttpError(422, t('absence.too_long'), 'validation');
        $note = trim((string)($in['note'] ?? ''));
        $sub = (int)($in['substitute_id'] ?? 0) ?: null;
        if ($sub !== null) {
            if ($sub === $uid || !DB::val('SELECT id FROM vt_users WHERE id=? AND active=1 AND is_assistant=0', [$sub])) throw new HttpError(422, t('absence.bad_sub'), 'validation');
            if (!self::shareWorkspace($uid, $sub)) throw new HttpError(422, t('absence.bad_sub'), 'validation');
        }
        return ['type' => $type, 'start_date' => $from, 'end_date' => $to, 'note' => $note === '' ? null : mb_substr($note, 0, 500), 'substitute_id' => $sub];
    }

    public static function fmt(string $ymd): string
    {
        return date('d.m.Y', strtotime($ymd));
    }

    // ---- Auswirkungen auf Auslastung und Verteilung

    /** Werktage (Mo–Fr) von $from bis $to einschliesslich. */
    public static function workdays(string $from, string $to): int
    {
        $n = 0;
        for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) if ((int)date('N', $t) <= 5) $n++;
        return $n;
    }

    /**
     * Abwesende Werktage je Person im Zeitraum (überlappende Abwesenheiten zählen nur einmal).
     * @return array<int,int> user_id => Werktage
     */
    public static function missedDays(array $userIds, string $from, string $to): array
    {
        if (!$userIds) return [];
        $rows = DB::all('SELECT user_id,start_date,end_date FROM vt_absences WHERE end_date>=? AND start_date<=? AND user_id IN (' . implode(',', array_map('intval', $userIds)) . ')', [$from, $to]);
        $days = [];
        foreach ($rows as $r) {
            $s = max($r['start_date'], $from); $e = min($r['end_date'], $to);
            for ($t = strtotime($s); $t <= strtotime($e); $t += 86400) if ((int)date('N', $t) <= 5) $days[(int)$r['user_id']][date('Y-m-d', $t)] = true;
        }
        return array_map('count', $days);
    }

    /**
     * Wer ist am Stichtag abwesend? Rückgabe je Person: bis wann, Art (unmaskiert), Vertretung.
     * @return array<int,array{until:string,type:string,substitute_id:?int}>
     */
    public static function currentlyAbsent(array $userIds, ?string $day = null): array
    {
        if (!$userIds) return [];
        $day ??= date('Y-m-d');
        $out = [];
        foreach (DB::all('SELECT user_id,type,start_date,end_date,substitute_id FROM vt_absences WHERE start_date<=? AND end_date>=? AND user_id IN (' . implode(',', array_map('intval', $userIds)) . ') ORDER BY end_date', [$day, $day]) as $a) {
            $uid = (int)$a['user_id'];
            // zusammenhängende Abwesenheiten (auch Anschluss am nächsten Tag) verlängern das Ende
            $until = $a['end_date'];
            foreach (DB::all('SELECT start_date,end_date FROM vt_absences WHERE user_id=? AND start_date>? ORDER BY start_date', [$uid, $a['start_date']]) as $n) {
                if ($n['start_date'] <= date('Y-m-d', strtotime($until . ' +1 day'))) $until = max($until, $n['end_date']); else break;
            }
            if (!isset($out[$uid]) || $until > $out[$uid]['until']) $out[$uid] = ['until' => $until, 'type' => $a['type'], 'substitute_id' => $a['substitute_id'] ? (int)$a['substitute_id'] : null];
        }
        return $out;
    }
}
