<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Config, HttpError, Request, Security};
use VT\Services\CronService;

/** GET/POST /cron/{job}?key=GEHEIMNIS  – job: recurrence|reminders|mail|imap|cleanup|all */
final class CronController
{
    public static function run(Request $r, array $p): never
    {
        $ip = client_ip();
        if (!Security::hit("cron:$ip", 30, 300, 900)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        $secret = Config::cronSecret();
        $given = $r->header('X-Cron-Key') ?: (string)($r->query['key'] ?? '');
        if ($secret === '' || $given === '' || !hash_equals($secret, $given)) {
            Security::audit('cron.denied', $p['job']);
            throw new HttpError(403, t('err.forbidden'), 'forbidden');
        }
        if ($p['job'] !== 'all' && !isset(CronService::JOBS[$p['job']])) throw new HttpError(404, t('err.not_found'), 'not_found');
        @set_time_limit(300);
        ignore_user_abort(true);
        json_out(['ok' => true, 'job' => $p['job'], 'result' => CronService::run($p['job'], !empty($r->query['force']))]);
    }
}
