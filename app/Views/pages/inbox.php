<div class="mx-auto max-w-[1000px] px-4 py-6 sm:px-8" x-data="inboxPage">
  <div class="mb-5"><h1 class="text-2xl"><?= e(t('nav.inbox')) ?></h1><p class="text-mute"><?= e(t('js.inbox_sub')) ?></p></div>
  <div class="mb-4 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-800 dark:text-amber-200"><i class="bx bx-shield-quarter mr-1 align-middle text-base"></i><?= e(t('js.inbox_safety')) ?></div>
  <div class="tabs mb-4"><button type="button" class="tab" :class="{active:tab==='drafts'}" @click="tab='drafts'"><?= e(t('js.drafts')) ?> <span class="badge" x-show="drafts.length" x-text="drafts.length"></span></button><button type="button" class="tab" x-show="VT.me.is_admin" :class="{active:tab==='accounts'}" @click="tab='accounts'"><?= e(t('js.mail_accounts')) ?></button><button type="button" class="tab" x-show="VT.me.is_admin" :class="{active:tab==='plan'}" @click="tab='plan'; loadPlan()"><?= e(t('js.cc_log')) ?></button></div>

  <div x-show="tab==='drafts'">
    <div class="mb-3 flex items-center gap-2"><div class="seg"><button type="button" :class="{active:status==='pending'}" @click="status='pending';loadDrafts()"><?= e(t('js.pending')) ?></button><button type="button" :class="{active:status==='approved'}" @click="status='approved';loadDrafts()"><?= e(t('js.approved')) ?></button><button type="button" :class="{active:status==='rejected'}" @click="status='rejected';loadDrafts()"><?= e(t('js.rejected')) ?></button></div>
      <button type="button" class="btn btn-secondary btn-sm ml-auto" @click="checkAll()" :disabled="busy" :aria-busy="busy"><i class="bx bx-refresh" :class="{'animate-spin':busy}"></i><?= e(t('js.check_now')) ?></button></div>
    <div class="space-y-3">
      <template x-for="d in drafts" :key="d.id">
        <article class="card card-pad">
          <div class="mb-3 flex items-start gap-3"><i class="bx bx-envelope mt-0.5 text-xl text-mute"></i><div class="min-w-0 flex-1"><p class="truncate font-medium" x-text="d.mail_subject||'(ohne Betreff)'"></p><p class="truncate text-xs text-mute" x-text="d.mail_from+' · '+VT.fmtDateTime(d.mail_received)"></p></div><button type="button" class="btn btn-ghost btn-xs" @click="d._show=!d._show"><i class="bx" :class="d._show?'bx-chevron-up':'bx-chevron-down'"></i><?= e(t('js.original')) ?></button></div>
          <pre class="mb-3 max-h-48 overflow-auto whitespace-pre-wrap rounded-lg bg-sunken p-3 text-xs" x-show="d._show" x-text="d.mail_body"></pre>
          <div class="grid gap-3 sm:grid-cols-2">
            <div class="sm:col-span-2"><label class="label"><?= e(t('js.title')) ?></label><input class="input" x-model="d.title" :disabled="d.status!=='pending'" @change="saveDraft(d)" maxlength="255"></div>
            <div class="sm:col-span-2"><label class="label"><?= e(t('js.description')) ?></label><textarea class="textarea" rows="3" x-model="d.description" :disabled="d.status!=='pending'" @change="saveDraft(d)" maxlength="4000"></textarea></div>
            <div><label class="label"><?= e(t('js.workspace')) ?></label><select class="select" :disabled="d.status!=='pending'" @change="setWs(d,$event.target.value)"><option value="" :selected="!d.workspace_id">–</option><template x-for="w in VT.boot.workspaces" :key="w.id"><option :value="w.id" :selected="+d.workspace_id===w.id" x-text="w.name"></option></template></select></div>
            <div><label class="label"><?= e(t('js.project')) ?></label><select class="select" :disabled="d.status!=='pending'||!d.workspace_id" @change="setProject(d,$event.target.value)"><option value="" :selected="!d.project_id">–</option><template x-for="p in (projs[d.workspace_id]||[])" :key="p.id"><option :value="p.id" :selected="+d.project_id===p.id" x-text="p.name"></option></template></select></div>
            <div><label class="label"><?= e(t('js.assignee')) ?></label><select class="select" :disabled="d.status!=='pending'||!d.workspace_id" @change="d.assignee_id=$event.target.value?+$event.target.value:null;saveDraft(d)"><option value="" :selected="!d.assignee_id">–</option><template x-for="m in (mems[d.workspace_id]||[])" :key="m.id"><option :value="m.id" :selected="+d.assignee_id===m.id" x-text="m.name"></option></template></select></div>
            <div class="grid grid-cols-2 gap-3"><div><label class="label"><?= e(t('js.priority')) ?></label><select class="select" :disabled="d.status!=='pending'" @change="d.priority=+$event.target.value;saveDraft(d)"><template x-for="p in VT.PRIO" :key="p.v"><option :value="p.v" :selected="+d.priority===p.v" x-text="p.label"></option></template></select></div><div><label class="label"><?= e(t('js.due')) ?></label><input type="date" class="input" :disabled="d.status!=='pending'" :value="d.due_date||''" @change="d.due_date=$event.target.value||null;saveDraft(d)"></div></div>
          </div>
          <p class="mt-2 text-xs text-mute" x-show="d.reason"><i class="bx bx-bot align-middle"></i> <span x-text="d.reason"></span></p>
          <div class="mt-4 flex justify-end gap-2" x-show="d.status==='pending'"><button type="button" class="btn btn-secondary btn-sm" @click="reject(d)"><i class="bx bx-x"></i><?= e(t('js.reject')) ?></button><button type="button" class="btn btn-primary btn-sm" @click="approve(d)" :disabled="!d.project_id"><i class="bx bx-check"></i><?= e(t('js.approve_create')) ?></button></div>
          <p class="mt-3 text-xs text-mute" x-show="d.status==='approved'&&d.task_id"><a href="#" class="text-primary-ink hover:underline" @click.prevent="VT.openTask(d.task_id)"><?= e(t('js.open_task')) ?></a></p>
        </article>
      </template>
    </div>
    <div class="empty" x-show="!drafts.length && !loading"><i class="bx bx-bot"></i><p class="font-medium"><?= e(t('js.no_drafts')) ?></p><p class="text-xs"><?= e(t('js.no_drafts_hint')) ?></p></div>
  </div>

  <div x-show="tab==='plan'" x-cloak>
    <p class="mb-3 max-w-3xl text-xs text-mute"><?= e(t('js.cc_help')) ?></p>
    <div class="card divide-y divide-line overflow-hidden">
      <template x-for="m in plan" :key="m.id"><div class="px-4 py-3"><div class="flex items-center gap-2"><i class="bx bx-envelope text-lg text-mute"></i><p class="min-w-0 flex-1 truncate text-[13px] font-medium" x-text="m.subject||'(ohne Betreff)'"></p><span class="text-xs text-mute" x-text="VT.fmtDateTime(m.received_at)"></span></div>
        <p class="mt-0.5 truncate text-xs text-mute" x-text="m.from+(m.to?' → '+m.to:'')"></p>
        <p class="mt-1 text-xs" :class="m.analyzed?'':'text-mute'"><i class="bx align-middle" :class="m.analyzed?'bx-check-circle text-emerald-600':'bx-time-five'"></i> <span x-text="m.outcome||VT.t('cc_waiting')"></span> <template x-for="id in m.task_ids" :key="id"><a href="#" class="ml-1 text-primary-ink hover:underline" @click.prevent="VT.openTask(id)">#<span x-text="id"></span></a></template></p></div></template>
      <div class="empty" x-show="!plan.length"><i class="bx bx-envelope"></i><p><?= e(t('js.cc_empty')) ?></p></div>
    </div>
  </div>

  <div x-show="tab==='accounts'" x-cloak>
    <p class="mb-3 rounded-lg bg-sunken px-3 py-2 text-xs text-mute" x-show="!aiConfigured"><i class="bx bx-info-circle align-middle"></i> <?= e(t('js.ai_not_configured')) ?></p>
    <div class="space-y-3">
      <template x-for="a in accounts" :key="a.id"><div class="card card-pad"><div class="flex items-center gap-3"><i class="bx bx-envelope text-xl text-mute"></i><div class="min-w-0 flex-1"><p class="truncate font-medium"><span x-text="a.name"></span> <span class="badge ml-1 bg-primary/10 text-primary-ink" x-show="a.mode==='cc'"><?= e(t('js.cc_mode_badge')) ?></span></p><p class="truncate text-xs text-mute" x-text="a.username+' @ '+a.host+':'+a.port+' · '+a.folder"></p></div><span class="badge" :class="a.active?'':'opacity-60'" x-text="a.active?VT.t('active'):VT.t('paused')"></span><button class="btn btn-secondary btn-sm" @click="checkAccount(a)"><i class="bx bx-refresh"></i><?= e(t('js.check_now')) ?></button><button class="btn btn-ghost btn-sm" @click="edit(a)"><i class="bx bx-edit"></i></button><button class="btn btn-ghost btn-icon btn-sm" @click="delAccount(a)" aria-label="<?= e(t('js.delete')) ?>"><i class="bx bx-trash"></i></button></div>
        <p class="mt-2 text-xs text-red-600" x-show="a.last_error" x-text="a.last_error"></p><p class="mt-1 text-xs text-mute" x-show="a.last_checked_at" x-text="VT.t('last_checked')+' '+VT.relTime(a.last_checked_at)"></p></div></template>
    </div>
    <button type="button" class="btn btn-primary mt-4" x-show="!accounts.length" @click="edit(null)"><i class="bx bx-plus"></i><?= e(t('js.add_account')) ?></button>

    <div x-show="form" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" @keydown.escape.window="form=null">
      <div class="backdrop absolute inset-0" @click="form=null"></div>
      <template x-if="form"><form class="modal relative animate-pop-in" @submit.prevent="saveAccount()" role="dialog" aria-modal="true"><div class="modal-head"><h2 class="text-base" x-text="form.id?VT.t('edit_account'):VT.t('add_account')"></h2></div>
        <div class="modal-body grid gap-3 sm:grid-cols-2">
          <div class="sm:col-span-2"><label class="label"><?= e(t('js.name')) ?></label><input class="input" x-model="form.name" maxlength="80" placeholder="Support-Postfach"></div>
          <div><label class="label"><?= e(t('js.imap_host')) ?></label><input class="input" x-model="form.host" required placeholder="imap.example.com"></div>
          <div class="grid grid-cols-2 gap-3"><div><label class="label"><?= e(t('js.port')) ?></label><input type="number" class="input" x-model.number="form.port" min="1" max="65535"></div><div><label class="label"><?= e(t('js.encryption')) ?></label><select class="select" x-model="form.encryption"><option value="ssl">SSL/TLS</option><option value="tls">STARTTLS</option><option value="none"><?= e(t('js.none')) ?></option></select></div></div>
          <div><label class="label"><?= e(t('js.username')) ?></label><input class="input" x-model="form.username" required autocomplete="off"></div>
          <div><label class="label"><?= e(t('js.password')) ?></label><input type="password" class="input" x-model="form.password" autocomplete="new-password" :placeholder="form.id?VT.t('keep_password'):''"></div>
          <div><label class="label"><?= e(t('js.folder')) ?></label><input class="input" x-model="form.folder" placeholder="INBOX"></div>
          <div><label class="label"><?= e(t('js.default_workspace')) ?></label><select class="select" x-model="form.default_workspace_id"><option value="">–</option><template x-for="w in VT.boot.workspaces" :key="w.id"><option :value="w.id" x-text="w.name"></option></template></select></div>
          <div class="sm:col-span-2"><label class="label"><?= e(t('js.mail_mode')) ?></label><select class="select" x-model="form.mode"><option value="drafts"><?= e(t('js.mail_mode_drafts')) ?></option><option value="cc"><?= e(t('js.mail_mode_cc')) ?></option></select><p class="hint" x-show="form.mode==='cc'"><?= e(t('js.mail_mode_cc_hint')) ?></p></div>
          <div x-show="form.mode==='cc'"><label class="label"><?= e(t('js.mail_address')) ?></label><input type="email" class="input" x-model="form.address" placeholder="planung@firma.ch"></div>
          <div x-show="form.mode==='cc'"><label class="label"><?= e(t('js.default_project')) ?></label><select class="select" x-model="form.default_project_id" @focus="loadFormProjects()"><option value="">–</option><template x-for="p in formProjects" :key="p.id"><option :value="p.id" x-text="p.name"></option></template></select></div>
          <label class="flex items-center gap-2 sm:col-span-2"><input type="checkbox" class="check" x-model="form.active"><?= e(t('js.account_active')) ?></label>
          <p class="text-xs" :class="testMsg.ok?'text-emerald-600':'text-red-600'" x-show="testMsg.text" x-text="testMsg.text"></p>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-ghost mr-auto" @click="testAccount()" :disabled="testing" :aria-busy="testing"><i class="bx bx-plug"></i><?= e(t('js.test_connection')) ?></button><button type="button" class="btn btn-secondary" @click="form=null"><?= e(t('js.cancel')) ?></button><button class="btn btn-primary"><?= e(t('js.save')) ?></button></div></form></template>
    </div>
  </div>
</div>
