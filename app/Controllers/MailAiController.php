<?php
declare(strict_types=1);

namespace VT\Controllers;

use VT\Core\{Auth, Crypto, DB, HttpError, Request, Security};
use VT\Services\{Access, MailAiService};

final class MailAiController
{
    private static function own(int $id): array
    {
        $a = DB::one('SELECT * FROM vt_mail_accounts WHERE id=? AND user_id=?', [$id, Auth::id()]);
        if (!$a) throw new HttpError(404, t('err.not_found'), 'not_found');
        return $a;
    }

    private static function shape(array $a): array
    {
        return ['id' => (int)$a['id'], 'name' => $a['name'], 'host' => $a['host'], 'port' => (int)$a['port'], 'encryption' => $a['encryption'], 'username' => $a['username'],
            'folder' => $a['folder'], 'active' => (bool)$a['active'], 'default_workspace_id' => $a['default_workspace_id'] ? (int)$a['default_workspace_id'] : null,
            'last_checked_at' => $a['last_checked_at'], 'last_error' => $a['last_error'], 'has_password' => $a['password_enc'] !== ''];
    }

    public static function accounts(Request $r): array
    {
        return ['accounts' => array_map([self::class, 'shape'], DB::all('SELECT * FROM vt_mail_accounts WHERE user_id=? ORDER BY id', [Auth::id()])), 'ai_configured' => MailAiService::aiConfigured()];
    }

    public static function accountSave(Request $r, array $p = []): array
    {
        $uid = Auth::id();
        $cur = isset($p['id']) ? self::own((int)$p['id']) : null;
        $host = trim($r->str('host'));
        $user = trim($r->str('username'));
        if ($host === '' || $user === '' || !preg_match('/^[A-Za-z0-9.\-]+$/', $host)) throw new HttpError(422, t('err.invalid'), 'validation');
        $enc = in_array($r->str('encryption'), ['ssl', 'tls', 'none'], true) ? $r->str('encryption') : 'ssl';
        $wid = $r->int('default_workspace_id');
        if ($wid) Access::workspace($uid, $wid);
        $data = ['name' => mb_substr(trim($r->str('name')) ?: $host, 0, 80), 'host' => $host, 'port' => max(1, min(65535, (int)$r->int('port', 993))), 'encryption' => $enc,
            'username' => mb_substr($user, 0, 190), 'folder' => mb_substr(trim($r->str('folder')) ?: 'INBOX', 0, 120), 'default_workspace_id' => $wid ?: null, 'active' => $r->input('active') === null ? 1 : (int)(bool)$r->input('active')];
        if ($r->str('password') !== '') $data['password_enc'] = Crypto::encrypt($r->str('password'));
        elseif (!$cur) throw new HttpError(422, t('err.invalid'), 'validation');
        if ($cur) {
            if ($cur['host'] !== $host || $cur['username'] !== $user || $cur['folder'] !== $data['folder']) $data += ['last_uid' => 0, 'uid_validity' => null];
            DB::update('vt_mail_accounts', $data, 'id=?', [$cur['id']]);
            $id = (int)$cur['id'];
        } else {
            $id = DB::insert('vt_mail_accounts', $data + ['user_id' => $uid]);
        }
        Security::audit('mailaccount.save', (string)$id);
        return self::shape(self::own($id));
    }

    public static function accountDelete(Request $r, array $p): array
    {
        $a = self::own((int)$p['id']);
        DB::exec('DELETE FROM vt_mail_accounts WHERE id=?', [$a['id']]);
        return ['ok' => true];
    }

    /** Verbindungsprüfung (mit gespeicherten oder neu eingegebenen Daten). */
    public static function accountTest(Request $r): array
    {
        if (!Security::hit('imaptest:' . Auth::id(), 10, 300)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        $pass = $r->str('password');
        if ($pass === '' && $r->int('id')) $pass = Crypto::decrypt((string)self::own((int)$r->int('id'))['password_enc']) ?? '';
        $host = trim($r->str('host'));
        if (!preg_match('/^[A-Za-z0-9.\-]+$/', $host)) throw new HttpError(422, t('err.invalid'), 'validation');
        $c = new \VT\Services\ImapClient($host, (int)$r->int('port', 993), in_array($r->str('encryption'), ['ssl', 'tls', 'none'], true) ? $r->str('encryption') : 'ssl', trim($r->str('username')), $pass);
        try {
            $c->connect();
            $folder = $r->str('folder') ?: 'INBOX';
            $st = $c->examine($folder);
            $folders = $c->listFolders();
            return ['ok' => true, 'exists' => $st['exists'], 'folders' => array_slice($folders, 0, 60)];
        } catch (\Throwable $e) {
            throw new HttpError(422, $e->getMessage(), 'imap_failed');
        } finally {
            $c->close();
        }
    }

    public static function accountCheck(Request $r, array $p): array
    {
        $a = self::own((int)$p['id']);
        if (!Security::hit('imapcheck:' . Auth::id(), 10, 300)) throw new HttpError(429, t('err.rate'), 'rate_limited');
        try {
            $n = MailAiService::fetch($a);
            DB::update('vt_mail_accounts', ['last_error' => null, 'last_checked_at' => now()], 'id=?', [$a['id']]);
        } catch (\Throwable $e) {
            DB::update('vt_mail_accounts', ['last_error' => mb_substr($e->getMessage(), 0, 250), 'last_checked_at' => now()], 'id=?', [$a['id']]);
            throw new HttpError(422, $e->getMessage(), 'imap_failed');
        }
        return ['new_mails' => $n, 'note' => MailAiService::aiConfigured() ? t('inbox.analysis_cron') : t('inbox.ai_off')];
    }

    // ---- Entwürfe

    private static function draft(int $id): array
    {
        $d = DB::one('SELECT * FROM vt_task_drafts WHERE id=? AND owner_id=?', [$id, Auth::id()]);
        if (!$d) throw new HttpError(404, t('err.not_found'), 'not_found');
        return $d;
    }

    public static function drafts(Request $r): array
    {
        $st = in_array($r->str('status'), ['pending', 'approved', 'rejected'], true) ? $r->str('status') : 'pending';
        return DB::all('SELECT d.*, m.subject AS mail_subject, m.from_addr AS mail_from, m.received_at AS mail_received, m.body AS mail_body
            FROM vt_task_drafts d JOIN vt_mail_messages m ON m.id=d.mail_id WHERE d.owner_id=? AND d.status=? ORDER BY d.id DESC LIMIT 100', [Auth::id(), $st]);
    }

    public static function draftUpdate(Request $r, array $p): array
    {
        $d = self::draft((int)$p['id']);
        if ($d['status'] !== 'pending') throw new HttpError(409, t('err.draft_done'), 'conflict');
        $x = [];
        if ($r->input('title') !== null && trim($r->str('title')) !== '') $x['title'] = mb_substr(trim($r->str('title')), 0, 255);
        if ($r->input('description') !== null) $x['description'] = mb_substr($r->str('description'), 0, 4000);
        if ($r->input('priority') !== null) $x['priority'] = max(0, min(4, (int)$r->input('priority')));
        if (array_key_exists('due_date', $r->body)) $x['due_date'] = valid_date($r->body['due_date']);
        if (array_key_exists('workspace_id', $r->body)) {
            $w = $r->body['workspace_id'] ? (int)$r->body['workspace_id'] : null;
            if ($w) Access::workspace(Auth::id(), $w);
            $x['workspace_id'] = $w;
            if ($w !== ($d['workspace_id'] ? (int)$d['workspace_id'] : null)) { $x['project_id'] = null; $x['assignee_id'] = null; }
        }
        if (array_key_exists('project_id', $r->body)) {
            $pid = $r->body['project_id'] ? (int)$r->body['project_id'] : null;
            if ($pid) { $proj = Access::project(Auth::id(), $pid); $x['workspace_id'] = (int)$proj['workspace_id']; }
            $x['project_id'] = $pid;
        }
        if (array_key_exists('assignee_id', $r->body)) {
            $a = $r->body['assignee_id'] ? (int)$r->body['assignee_id'] : null;
            $w = (int)($x['workspace_id'] ?? $d['workspace_id']);
            if ($a && (!$w || !Access::isMember($w, $a))) throw new HttpError(422, t('err.assignee_invalid'), 'validation');
            $x['assignee_id'] = $a;
        }
        DB::update('vt_task_drafts', $x, 'id=?', [$d['id']]);
        return ['ok' => true];
    }

    public static function draftApprove(Request $r, array $p): array
    {
        $uid = Auth::id();
        $d = self::draft((int)$p['id']);
        if ($d['status'] !== 'pending') throw new HttpError(409, t('err.draft_done'), 'conflict');
        $tid = MailAiService::approve($d, $uid, $r->body);
        DB::update('vt_task_drafts', ['status' => 'approved', 'task_id' => $tid], 'id=?', [$d['id']]);
        $t = DB::one('SELECT workspace_id,project_id FROM vt_tasks WHERE id=?', [$tid]);
        return ['task_id' => $tid, 'workspace_id' => (int)$t['workspace_id'], 'project_id' => (int)$t['project_id']];
    }

    public static function draftReject(Request $r, array $p): array
    {
        $d = self::draft((int)$p['id']);
        DB::update('vt_task_drafts', ['status' => 'rejected'], 'id=? AND status=\'pending\'', [$d['id']]);
        return ['ok' => true];
    }
}
