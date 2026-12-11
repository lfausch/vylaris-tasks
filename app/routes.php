<?php
declare(strict_types=1);

use VT\Controllers\{AdminController, ChatController, CronController, MailAiController, NotificationController, PageController, ProjectController, TaskController, UserController, WorkspaceController, AuthController};
use VT\Core\Router;

return function (Router $r): void {
    // ---------- Seiten
    $r->get('/', [PageController::class, 'dashboard']);
    $r->get('/login', [AuthController::class, 'loginForm'], ['public' => true]);
    $r->post('/login', [AuthController::class, 'loginSubmit'], ['public' => true]);
    $r->get('/auth/verify', [AuthController::class, 'verify'], ['public' => true]);
    $r->post('/auth/verify', [AuthController::class, 'verifyConfirm'], ['public' => true]);
    $r->post('/logout', [AuthController::class, 'logout']);
    $r->get('/invite/{token}', [AuthController::class, 'inviteForm'], ['public' => true]);
    $r->post('/invite/{token}', [AuthController::class, 'inviteAccept'], ['public' => true]);
    $r->get('/my-tasks', [PageController::class, 'myTasks']);
    $r->get('/w/{id}', [PageController::class, 'workspace']);
    $r->get('/w/{id}/tasks', [PageController::class, 'workspaceTasks']);
    $r->get('/w/{id}/chat', [PageController::class, 'workspaceChat']);
    $r->get('/w/{id}/settings', [PageController::class, 'workspaceSettings']);
    $r->get('/w/{id}/p/{pid}', [PageController::class, 'project']);
    $r->get('/chat', [PageController::class, 'globalChat']);
    $r->get('/notifications', [PageController::class, 'notifications']);
    $r->get('/inbox', [PageController::class, 'inbox']);
    $r->get('/settings', [PageController::class, 'settings']);
    $r->get('/api-docs', [PageController::class, 'apiDocs']);
    $r->get('/brand/{file}', [PageController::class, 'brandFile'], ['public' => true]);
    $r->get('/avatar/{id}', [PageController::class, 'avatar']);
    $r->get('/projectimg/{id}', [PageController::class, 'projectImage']);
    $r->get('/files/{id}', [TaskController::class, 'download']);
    $r->get('/cron/{job}', [CronController::class, 'run'], ['public' => true, 'nocsrf' => true]);
    $r->post('/cron/{job}', [CronController::class, 'run'], ['public' => true, 'nocsrf' => true]);

    // ---------- REST-API v1
    $a = '/api/v1';
    $r->get("$a/me", [UserController::class, 'me']);
    $r->patch("$a/me", [UserController::class, 'updateMe']);
    $r->post("$a/me/avatar", [UserController::class, 'avatar']);
    $r->get("$a/users", [UserController::class, 'index']);
    $r->post("$a/invitations", [UserController::class, 'invite']);
    $r->get("$a/invitations", [UserController::class, 'invitations']);
    $r->delete("$a/invitations/{id}", [UserController::class, 'invitationDelete']);
    $r->get("$a/api-keys", [UserController::class, 'keys']);
    $r->post("$a/api-keys", [UserController::class, 'keyCreate']);
    $r->delete("$a/api-keys/{id}", [UserController::class, 'keyRevoke']);
    $r->get("$a/api-keys/{id}/log", [UserController::class, 'keyLog']);

    $r->get("$a/workspaces", [WorkspaceController::class, 'index']);
    $r->post("$a/workspaces", [WorkspaceController::class, 'create']);
    $r->get("$a/workspaces/{id}", [WorkspaceController::class, 'show']);
    $r->patch("$a/workspaces/{id}", [WorkspaceController::class, 'update']);
    $r->delete("$a/workspaces/{id}", [WorkspaceController::class, 'delete']);
    $r->get("$a/workspaces/{id}/meta", [WorkspaceController::class, 'meta']);
    $r->get("$a/workspaces/{id}/members", [WorkspaceController::class, 'membersIndex']);
    $r->post("$a/workspaces/{id}/members", [WorkspaceController::class, 'addMember']);
    $r->delete("$a/workspaces/{id}/members/{uid}", [WorkspaceController::class, 'removeMember']);
    $r->post("$a/workspaces/{id}/statuses", [WorkspaceController::class, 'statusCreate']);
    $r->post("$a/workspaces/{id}/statuses/reorder", [WorkspaceController::class, 'statusReorder']);
    $r->patch("$a/statuses/{id}", [WorkspaceController::class, 'statusUpdate']);
    $r->delete("$a/statuses/{id}", [WorkspaceController::class, 'statusDelete']);
    $r->post("$a/workspaces/{id}/labels", [WorkspaceController::class, 'labelCreate']);
    $r->patch("$a/labels/{id}", [WorkspaceController::class, 'labelUpdate']);
    $r->delete("$a/labels/{id}", [WorkspaceController::class, 'labelDelete']);
    $r->post("$a/workspaces/{id}/fields", [WorkspaceController::class, 'fieldCreate']);
    $r->delete("$a/fields/{id}", [WorkspaceController::class, 'fieldDelete']);
    $r->get("$a/workspaces/{id}/activities", [WorkspaceController::class, 'activities']);
    $r->post("$a/workspaces/{id}/views", [WorkspaceController::class, 'viewCreate']);
    $r->delete("$a/views/{id}", [WorkspaceController::class, 'viewDelete']);

    $r->get("$a/workspaces/{id}/projects", [ProjectController::class, 'index']);
    $r->post("$a/workspaces/{id}/projects", [ProjectController::class, 'create']);
    $r->get("$a/projects/{id}", [ProjectController::class, 'show']);
    $r->patch("$a/projects/{id}", [ProjectController::class, 'update']);
    $r->delete("$a/projects/{id}", [ProjectController::class, 'delete']);
    $r->post("$a/projects/{id}/image", [ProjectController::class, 'image']);
    $r->get("$a/projects/{id}/activities", [ProjectController::class, 'activities']);
    $r->post("$a/projects/{id}/milestones", [ProjectController::class, 'milestoneCreate']);
    $r->patch("$a/milestones/{id}", [ProjectController::class, 'milestoneUpdate']);
    $r->delete("$a/milestones/{id}", [ProjectController::class, 'milestoneDelete']);
    $r->post("$a/projects/{id}/goals", [ProjectController::class, 'goalCreate']);
    $r->patch("$a/goals/{id}", [ProjectController::class, 'goalUpdate']);
    $r->delete("$a/goals/{id}", [ProjectController::class, 'goalDelete']);
    $r->get("$a/workspaces/{id}/templates", [ProjectController::class, 'templates']);
    $r->post("$a/workspaces/{id}/templates", [ProjectController::class, 'templateCreate']);
    $r->post("$a/projects/{id}/save-as-template", [ProjectController::class, 'templateFromProject']);
    $r->get("$a/templates/{id}", [ProjectController::class, 'templateShow']);
    $r->patch("$a/templates/{id}", [ProjectController::class, 'templateUpdate']);
    $r->post("$a/templates/{id}/duplicate", [ProjectController::class, 'templateDuplicate']);
    $r->delete("$a/templates/{id}", [ProjectController::class, 'templateDelete']);

    $r->get("$a/tasks", [TaskController::class, 'mine']);
    $r->get("$a/tasks/search", [TaskController::class, 'search']);
    $r->post("$a/tasks/bulk", [TaskController::class, 'bulk']);
    $r->get("$a/workspaces/{id}/tasks", [TaskController::class, 'workspaceTasks']);
    $r->get("$a/projects/{id}/tasks", [TaskController::class, 'projectTasks']);
    $r->post("$a/projects/{id}/tasks", [TaskController::class, 'create']);
    $r->get("$a/tasks/{id}", [TaskController::class, 'show']);
    $r->patch("$a/tasks/{id}", [TaskController::class, 'update']);
    $r->delete("$a/tasks/{id}", [TaskController::class, 'delete']);
    $r->post("$a/tasks/{id}/move", [TaskController::class, 'move']);
    $r->get("$a/tasks/{id}/activities", [TaskController::class, 'activities']);
    $r->post("$a/tasks/{id}/checklists", [TaskController::class, 'checklistCreate']);
    $r->patch("$a/checklists/{id}", [TaskController::class, 'checklistUpdate']);
    $r->delete("$a/checklists/{id}", [TaskController::class, 'checklistDelete']);
    $r->post("$a/checklists/{id}/items", [TaskController::class, 'itemCreate']);
    $r->patch("$a/checklist-items/{id}", [TaskController::class, 'itemUpdate']);
    $r->delete("$a/checklist-items/{id}", [TaskController::class, 'itemDelete']);
    $r->get("$a/{entity}/{id}/comments", [TaskController::class, 'comments']);
    $r->post("$a/{entity}/{id}/comments", [TaskController::class, 'commentCreate']);
    $r->patch("$a/comments/{id}", [TaskController::class, 'commentUpdate']);
    $r->delete("$a/comments/{id}", [TaskController::class, 'commentDelete']);
    $r->get("$a/{entity}/{id}/attachments", [TaskController::class, 'attachments']);
    $r->post("$a/{entity}/{id}/attachments", [TaskController::class, 'attachmentCreate']);
    $r->delete("$a/attachments/{id}", [TaskController::class, 'attachmentDelete']);
    $r->post("$a/tasks/{id}/dependencies", [TaskController::class, 'depAdd']);
    $r->delete("$a/tasks/{id}/dependencies/{other}", [TaskController::class, 'depRemove']);
    $r->post("$a/tasks/{id}/links", [TaskController::class, 'linkAdd']);
    $r->delete("$a/tasks/{id}/links/{other}", [TaskController::class, 'linkRemove']);
    $r->post("$a/tasks/{id}/time/start", [TaskController::class, 'timeStart']);
    $r->post("$a/time/stop", [TaskController::class, 'timeStop']);
    $r->get("$a/time/running", [TaskController::class, 'runningTimer']);
    $r->post("$a/tasks/{id}/time", [TaskController::class, 'timeAdd']);
    $r->delete("$a/time/{id}", [TaskController::class, 'timeDelete']);

    $r->get("$a/dashboard", [PageController::class, 'dashboardData']);
    $r->get("$a/notifications", [NotificationController::class, 'index']);
    $r->get("$a/notifications/count", [NotificationController::class, 'count']);
    $r->post("$a/notifications/read", [NotificationController::class, 'read']);
    $r->post("$a/notifications/{id}/read", [NotificationController::class, 'readOne']);

    // Chat
    $r->get("$a/chat/channels", [ChatController::class, 'channels']);
    $r->get("$a/chat/channels/{id}/messages", [ChatController::class, 'messages']);
    $r->get("$a/chat/channels/{id}/poll", [ChatController::class, 'poll']);
    $r->post("$a/chat/channels/{id}/messages", [ChatController::class, 'send']);
    $r->post("$a/chat/channels/{id}/typing", [ChatController::class, 'typing']);
    $r->post("$a/chat/channels/{id}/read", [ChatController::class, 'markRead']);
    $r->get("$a/chat/channels/{id}/search", [ChatController::class, 'search']);
    $r->get("$a/chat/messages/{id}/thread", [ChatController::class, 'thread']);
    $r->patch("$a/chat/messages/{id}", [ChatController::class, 'edit']);
    $r->delete("$a/chat/messages/{id}", [ChatController::class, 'delete']);
    $r->post("$a/chat/messages/{id}/reactions", [ChatController::class, 'react']);
    $r->post("$a/chat/messages/{id}/task", [ChatController::class, 'toTask']);
    $r->get("$a/chat/unread", [ChatController::class, 'unread']);
    $r->get("$a/chat/profile/{id}", [ChatController::class, 'profile']);

    // KI / E-Mail
    $r->get("$a/mail-accounts", [MailAiController::class, 'accounts']);
    $r->post("$a/mail-accounts", [MailAiController::class, 'accountSave']);
    $r->patch("$a/mail-accounts/{id}", [MailAiController::class, 'accountSave']);
    $r->delete("$a/mail-accounts/{id}", [MailAiController::class, 'accountDelete']);
    $r->post("$a/mail-accounts/test", [MailAiController::class, 'accountTest']);
    $r->post("$a/mail-accounts/{id}/check", [MailAiController::class, 'accountCheck']);
    $r->get("$a/drafts", [MailAiController::class, 'drafts']);
    $r->patch("$a/drafts/{id}", [MailAiController::class, 'draftUpdate']);
    $r->post("$a/drafts/{id}/approve", [MailAiController::class, 'draftApprove']);
    $r->post("$a/drafts/{id}/reject", [MailAiController::class, 'draftReject']);

    // Administration (nur Hauptkonto)
    $r->get("$a/admin/settings", [AdminController::class, 'settings']);
    $r->patch("$a/admin/settings", [AdminController::class, 'saveSettings']);
    $r->post("$a/admin/branding/{kind}", [AdminController::class, 'brandingUpload']);
    $r->post("$a/admin/smtp-test", [AdminController::class, 'smtpTest']);
    $r->post("$a/admin/ai-test", [AdminController::class, 'aiTest']);
    $r->get("$a/admin/audit", [AdminController::class, 'audit']);
    $r->get("$a/admin/users", [AdminController::class, 'users']);
    $r->patch("$a/admin/users/{id}", [AdminController::class, 'userUpdate']);
    $r->post("$a/admin/cron-secret", [AdminController::class, 'cronRotate']);
    $r->get("$a/admin/update/check", [AdminController::class, 'updateCheck']);
    $r->post("$a/admin/update/run", [AdminController::class, 'updateRun']);
    $r->post("$a/admin/update/rollback", [AdminController::class, 'updateRollback']);
};
