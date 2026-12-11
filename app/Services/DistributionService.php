<?php
declare(strict_types=1);

namespace VT\Services;

use VT\Core\DB;

/**
 * Auslastung je Person und Vorschläge zur Aufgabenverteilung.
 * Die Berechnung ist bewusst einfach und nachvollziehbar: offene Aufgaben (geschätzte Minuten, sonst 60) im Verhältnis zur
 * Kapazität der nächsten zwei Wochen (Wochenstunden aus dem Profil, Standard 40, abzüglich eingetragener Abwesenheiten).
 */
final class DistributionService
{
    public const DEFAULT_MINUTES = 60;
    public const WINDOW_WEEKS = 2;

    public static function capacityHours(?string $prefsJson): int
    {
        $p = $prefsJson ? json_decode($prefsJson, true) : [];
        $h = is_array($p) ? (int)($p['capacity_hours'] ?? 40) : 40;
        return max(4, min(80, $h ?: 40));
    }

    /** @return array<int,array> Mitglieder mit Kennzahlen */
    public static function workload(int $wid, ?int $projectId = null): array
    {
        $today = date('Y-m-d');
        $members = DB::all('SELECT u.id,u.name,u.color,u.job_title,u.avatar,u.prefs,u.last_seen FROM vt_workspace_members m JOIN vt_users u ON u.id=m.user_id WHERE m.workspace_id=? AND u.active=1 ORDER BY u.name', [$wid]);
        $params = [$wid];
        $pf = '';
        if ($projectId) { $pf = ' AND t.project_id=?'; $params[] = $projectId; }
        $rows = DB::all("SELECT t.id,t.assignee_id,t.priority,t.due_date,t.estimate_minutes,t.start_date FROM vt_tasks t LEFT JOIN vt_statuses s ON s.id=t.status_id
            WHERE t.workspace_id=? AND t.archived=0 AND t.completed_at IS NULL AND (s.kind IS NULL OR s.kind IN ('open','active')) AND t.assignee_id IS NOT NULL$pf", $params);
        $by = [];
        foreach ($rows as $t) $by[(int)$t['assignee_id']][] = $t;
        $tracked = array_column(DB::all('SELECT te.user_id, SUM(te.minutes) mins FROM vt_time_entries te JOIN vt_tasks t ON t.id=te.task_id WHERE t.workspace_id=? AND te.started_at >= ? GROUP BY te.user_id', [$wid, date('Y-m-d', strtotime('-7 days'))]), 'mins', 'user_id');
        // Abwesenheiten der nächsten zwei Wochen verringern die Kapazität (Werktage Mo–Fr)
        $wFrom = $today; $wTo = date('Y-m-d', strtotime("+" . (self::WINDOW_WEEKS * 7 - 1) . ' days'));
        $workdays = max(1, AbsenceService::workdays($wFrom, $wTo));
        $ids = array_map(fn($u) => (int)$u['id'], $members);
        $missed = AbsenceService::missedDays($ids, $wFrom, $wTo);
        $absNow = AbsenceService::currentlyAbsent($ids, $today);
        $out = [];
        foreach ($members as $u) {
            $list = $by[(int)$u['id']] ?? [];
            $planned = $overdue = $due7 = $unest = $high = 0;
            foreach ($list as $t) {
                $min = $t['estimate_minutes'] !== null ? (int)$t['estimate_minutes'] : self::DEFAULT_MINUTES;
                if ($t['estimate_minutes'] === null) $unest++;
                $planned += $min;
                if ($t['due_date'] && $t['due_date'] < $today) $overdue++;
                if ($t['due_date'] && $t['due_date'] >= $today && $t['due_date'] <= date('Y-m-d', strtotime('+7 days'))) $due7++;
                if ((int)$t['priority'] >= 3) $high++;
            }
            $cap = self::capacityHours($u['prefs']);
            $miss = min($workdays, (int)($missed[(int)$u['id']] ?? 0));
            $capMin = (int)round($cap * 60 * self::WINDOW_WEEKS * ($workdays - $miss) / $workdays);
            $pct = $capMin > 0 ? (int)round($planned / $capMin * 100) : ($planned > 0 ? 200 : 0);
            $out[] = [
                'id' => (int)$u['id'], 'name' => $u['name'], 'color' => $u['color'], 'job_title' => $u['job_title'],
                'avatar' => $u['avatar'] ? url('avatar/' . $u['id']) : null,
                'open' => count($list), 'overdue' => $overdue, 'due_7d' => $due7, 'high_priority' => $high, 'unestimated' => $unest,
                'planned_minutes' => $planned, 'tracked_minutes_7d' => (int)($tracked[$u['id']] ?? 0), 'capacity_hours' => $cap,
                'capacity_minutes' => $capMin, 'absent_days' => $miss, 'absent_now' => isset($absNow[(int)$u['id']]), 'absent_until' => $absNow[(int)$u['id']]['until'] ?? null,
                'load_pct' => $pct, 'level' => $pct > 100 ? 'over' : ($pct >= 70 ? 'high' : ($pct >= 30 ? 'ok' : 'free')),
            ];
        }
        return $out;
    }

    /**
     * Vorschläge: nicht zugewiesene Aufgaben (und bei $rebalance Überhang überlasteter Personen) werden auf die Person mit der
     * geringsten Auslastung verteilt; Erfahrung im Projekt (erledigte Aufgaben der letzten 90 Tage) wirkt als Bonus.
     * @return array{suggestions:array,load:array}
     */
    public static function suggest(int $wid, ?int $projectId = null, bool $rebalance = false, int $limit = 60): array
    {
        $members = self::workload($wid);
        if (!$members) return ['suggestions' => [], 'load' => []];
        $state = [];
        foreach ($members as $m) $state[$m['id']] = ['m' => $m, 'cap' => $m['capacity_minutes'], 'load' => $m['planned_minutes'], 'added' => 0];

        $pf = $projectId ? ' AND t.project_id=' . (int)$projectId : '';
        $openCond = "t.archived=0 AND t.completed_at IS NULL AND (s.kind IS NULL OR s.kind IN ('open','active'))";
        $pool = DB::all("SELECT t.id,t.title,t.project_id,t.priority,t.due_date,t.estimate_minutes,t.assignee_id,p.name AS project_name FROM vt_tasks t
            JOIN vt_projects p ON p.id=t.project_id LEFT JOIN vt_statuses s ON s.id=t.status_id
            WHERE t.workspace_id=? AND $openCond AND t.assignee_id IS NULL AND t.parent_id IS NULL$pf ORDER BY t.priority DESC, t.due_date IS NULL, t.due_date, t.id LIMIT 200", [$wid]);

        if ($rebalance) {
            foreach ($state as $uid => $s) {
                if ($s['load'] <= $s['cap']) continue;
                // Überhang: niedrig priorisierte, nicht begonnene Aufgaben mit spätester Fälligkeit zuerst abgeben
                $cands = DB::all("SELECT t.id,t.title,t.project_id,t.priority,t.due_date,t.estimate_minutes,t.assignee_id,p.name AS project_name FROM vt_tasks t
                    JOIN vt_projects p ON p.id=t.project_id LEFT JOIN vt_statuses s ON s.id=t.status_id
                    WHERE t.workspace_id=? AND $openCond AND (s.kind IS NULL OR s.kind='open') AND t.assignee_id=? AND t.parent_id IS NULL$pf
                    ORDER BY t.priority ASC, t.due_date IS NULL DESC, t.due_date DESC LIMIT 40", [$wid, $uid]);
                foreach ($cands as $t) {
                    if ($state[$uid]['load'] <= $state[$uid]['cap']) break;
                    $min = $t['estimate_minutes'] !== null ? (int)$t['estimate_minutes'] : self::DEFAULT_MINUTES;
                    $state[$uid]['load'] -= $min;
                    $t['from'] = $uid;
                    $pool[] = $t;
                }
            }
        }
        if (!$pool) return ['suggestions' => [], 'load' => self::loadView($state)];

        // Erfahrung: erledigte Aufgaben je Projekt und Person (90 Tage)
        $exp = [];
        foreach (DB::all('SELECT assignee_id, project_id, COUNT(*) n FROM vt_tasks WHERE workspace_id=? AND completed_at >= ? AND assignee_id IS NOT NULL GROUP BY assignee_id, project_id', [$wid, date('Y-m-d', strtotime('-90 days'))]) as $x) {
            $exp[(int)$x['project_id']][(int)$x['assignee_id']] = (int)$x['n'];
        }

        usort($pool, fn($a, $b) => [$b['priority'], $a['due_date'] ?? '9999'] <=> [$a['priority'], $b['due_date'] ?? '9999']);
        $out = [];
        foreach (array_slice($pool, 0, $limit) as $t) {
            $min = $t['estimate_minutes'] !== null ? (int)$t['estimate_minutes'] : self::DEFAULT_MINUTES;
            $best = null; $bestScore = INF; $why = '';
            foreach ($state as $uid => $s) {
                if (isset($t['from']) && (int)$t['from'] === $uid) continue;
                if ($s['cap'] <= 0) continue; // in den nächsten zwei Wochen durchgehend abwesend
                $ratio = ($s['load'] + $min) / $s['cap'];
                $n = $exp[(int)$t['project_id']][$uid] ?? 0;
                $score = $ratio - min(0.15, $n * 0.03);
                if ($score < $bestScore) { $bestScore = $score; $best = $uid; $why = $n > 0 ? 'exp' : 'load'; }
            }
            if ($best === null) continue;
            $state[$best]['load'] += $min;
            $state[$best]['added']++;
            $out[] = [
                'task_id' => (int)$t['id'], 'title' => $t['title'], 'project_id' => (int)$t['project_id'], 'project_name' => $t['project_name'],
                'priority' => (int)$t['priority'], 'due_date' => $t['due_date'], 'minutes' => $min,
                'from_id' => isset($t['from']) ? (int)$t['from'] : null,
                'assignee_id' => $best, 'assignee_name' => $state[$best]['m']['name'], 'reason' => $why,
                'load_after_pct' => (int)round($state[$best]['load'] / max(1, $state[$best]['cap']) * 100),
            ];
        }
        return ['suggestions' => $out, 'load' => self::loadView($state)];
    }

    private static function loadView(array $state): array
    {
        $o = [];
        foreach ($state as $uid => $s) $o[] = ['id' => $uid, 'name' => $s['m']['name'], 'before_pct' => $s['m']['load_pct'], 'after_pct' => $s['cap'] > 0 ? (int)round($s['load'] / $s['cap'] * 100) : $s['m']['load_pct'], 'added' => $s['added']];
        return $o;
    }
}
