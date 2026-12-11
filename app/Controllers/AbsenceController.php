<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, HttpError, Request, Security};
use VT\Services\AbsenceService;

/** Abwesenheiten: eigene verwalten, Team-Übersicht lesen. */
final class AbsenceController
{
    public static function index(Request $r): array
    {
        $from = $r->str('from') ?: date('Y-m-d', strtotime('monday this week'));
        $to = $r->str('to') ?: date('Y-m-d', strtotime($from . ' +8 weeks'));
        foreach ([$from, $to] as $d) if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d)) throw new HttpError(422, t('absence.bad_date'), 'validation');
        if ((strtotime($to) - strtotime($from)) / 86400 > 366) throw new HttpError(422, t('absence.range'), 'validation');
        $wid = $r->int('workspace_id');
        if ($wid) \VT\Services\Access::workspace(Auth::id(), $wid);
        $users = $r->int('user_id');
        if ($users && !AbsenceService::canSee(Auth::id(), $users)) throw new HttpError(404, t('err.not_found'), 'not_found');
        return AbsenceService::range($from, $to, $users ? [$users] : null, $wid);
    }

    public static function create(Request $r): array
    {
        $uid = Auth::id();
        if (!Security::hit("absence:$uid", 60, 3600)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        return AbsenceService::create($uid, self::body($r));
    }

    public static function update(Request $r, array $p): array
    {
        return AbsenceService::update(Auth::id(), (int)$p['id'], self::body($r, true));
    }

    public static function delete(Request $r, array $p): array
    {
        AbsenceService::delete(Auth::id(), (int)$p['id']);
        return ['ok' => true];
    }

    private static function body(Request $r, bool $partial = false): array
    {
        $o = [];
        foreach (['user_id', 'type', 'start_date', 'end_date', 'note', 'substitute_id'] as $k) {
            $v = $r->input($k);
            if ($v !== null || !$partial) $o[$k] = $v;
        }
        return $o;
    }
}
