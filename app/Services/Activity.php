<?php
declare(strict_types=1);

namespace VT\Services;

use VT\Core\{Auth, DB};

final class Activity
{
    public static function log(int $wid, ?int $pid, ?int $tid, string $action, array $data = []): void
    {
        DB::insert('vt_activities', [
            'workspace_id' => $wid, 'project_id' => $pid, 'task_id' => $tid, 'user_id' => Auth::id(),
            'action' => $action, 'data' => $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }
}
