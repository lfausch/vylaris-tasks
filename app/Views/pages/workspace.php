<div class="mx-auto max-w-[1280px] px-4 py-6 sm:px-8" x-data="workspacePage(<?= (int)$wid ?>)">
  <template x-if="ws">
  <div>
    <div class="mb-6 flex flex-wrap items-center gap-3">
      <span class="flex h-11 w-11 items-center justify-center rounded-xl text-xl text-white" :style="'background:'+ws.color"><i class="bx" :class="'bx-'+(ws.icon||'folder').replace(/^bx-/,'')"></i></span>
      <div class="min-w-0 flex-1"><h1 class="truncate text-2xl" x-text="ws.name"></h1><p class="truncate text-mute" x-text="ws.description||''"></p></div>
      <div class="flex flex-wrap gap-2">
        <a :href="VT.url('w/'+ws.id+'/tasks')" class="btn btn-secondary"><i class="bx bx-list-check"></i><?= e(t('nav.tasks')) ?></a>
        <a :href="VT.url('w/'+ws.id+'/team')" class="btn btn-secondary"><i class="bx bx-group"></i><?= e(t('nav.team')) ?></a>
        <a :href="VT.url('w/'+ws.id+'/chat')" class="btn btn-secondary"><i class="bx bx-message-square-dots"></i><?= e(t('nav.chat')) ?></a>
        <a :href="VT.url('w/'+ws.id+'/settings')" class="btn btn-secondary"><i class="bx bx-cog"></i><?= e(t('nav.settings')) ?></a>
        <button type="button" class="btn btn-primary" @click="openNew()"><i class="bx bx-plus"></i><?= e(t('js.new_project')) ?></button>
      </div>
    </div>
    <div class="mb-4 flex flex-wrap items-center gap-2">
      <div class="seg"><button type="button" :class="{active:filter==='active'}" @click="filter='active'"><?= e(t('js.proj_active')) ?></button><button type="button" :class="{active:filter==='planned'}" @click="filter='planned'"><?= e(t('js.proj_planned')) ?></button><button type="button" :class="{active:filter==='completed'}" @click="filter='completed'"><?= e(t('js.proj_done')) ?></button><button type="button" :class="{active:filter==='archived'}" @click="filter='archived'"><?= e(t('js.proj_archived')) ?></button></div>
      <div class="ml-auto flex -space-x-2"><template x-for="m in meta.members.slice(0,8)" :key="m.id"><span class="avatar h-7 w-7 border-2 border-app text-[10px]" :style="'background:'+m.color" :title="m.name" x-html="VT.avatar(m)"></span></template></div>
    </div>
    <div class="grid gap-4 [grid-template-columns:repeat(auto-fill,minmax(min(100%,18rem),1fr))]">
      <template x-for="p in shown" :key="p.id">
        <a :href="VT.url('w/'+ws.id+'/p/'+p.id)" class="card group block min-w-0 overflow-hidden p-4 transition-shadow hover:shadow-pop">
          <div class="mb-3 flex items-center gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-lg text-white" :style="'background:'+p.color"><i class="bx" :class="'bx-'+(p.icon||'folder').replace(/^bx-/,'')"></i></span><div class="min-w-0 flex-1"><p class="line-clamp-2 break-words font-semibold leading-snug" :title="p.name" x-text="p.name"></p><p class="text-xs text-mute" x-text="statusLabel(p.status)+(p.end_date?' · bis '+VT.fmtDate(p.end_date):'')"></p></div><i class="bx" :class="VT.prio(p.priority).icon" :style="'color:'+VT.prio(p.priority).color" x-show="p.priority>2"></i></div>
          <div class="progress"><span :style="'width:'+p.progress+'%;background:'+p.color"></span></div>
          <div class="mt-2 flex flex-wrap items-center justify-between gap-x-2 text-xs text-mute"><span x-text="p.progress+'% · '+p.task_done+'/'+p.task_total+' Aufgaben'"></span><span class="font-medium text-red-600" x-show="p.task_overdue" x-text="p.task_overdue+' überfällig'"></span></div>
        </a>
      </template>
    </div>
    <div class="empty" x-show="!shown.length && !loading"><i class="bx bx-folder-open"></i><p class="font-medium"><?= e(t('js.no_projects')) ?></p><button class="btn btn-primary mt-3" @click="openNew()"><?= e(t('js.new_project')) ?></button></div>

    <section class="mt-10"><h2 class="mb-3 text-lg"><?= e(t('js.recent_activity')) ?></h2>
      <div class="card divide-y divide-line"><template x-for="a in activities" :key="a.id"><div class="flex items-center gap-3 px-4 py-2.5 text-[13px]"><span class="avatar h-6 w-6 text-[10px]" :style="'background:'+a.user_color" x-html="VT.avatar({name:a.user_name})"></span><span><span class="font-medium" x-text="a.user_name||'System'"></span> <span class="text-mute" x-text="VT.describeActivity(a)"></span> <button type="button" class="font-medium hover:underline" x-show="a.task_id&&a.task_title" @click="VT.openTask(a.task_id)" x-text="a.task_title"></button></span><span class="ml-auto text-xs text-mute" x-text="VT.relTime(a.created_at)"></span></div></template><p class="px-4 py-6 text-center text-xs text-mute" x-show="!activities.length"><?= e(t('js.no_activity')) ?></p></div></section>

    <!-- Neues Projekt -->
    <div x-show="modal" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" @keydown.escape.window="modal=false">
      <div class="backdrop absolute inset-0" @click="modal=false"></div>
      <form class="modal relative animate-pop-in" @submit.prevent="create()" role="dialog" aria-modal="true">
        <div class="modal-head"><h2 class="text-base"><?= e(t('js.new_project')) ?></h2><button type="button" class="btn btn-ghost btn-icon btn-sm" @click="modal=false" aria-label="<?= e(t('js.close')) ?>"><i class="bx bx-x text-lg"></i></button></div>
        <div class="modal-body space-y-3">
          <div><label class="label"><?= e(t('js.name')) ?></label><input class="input" x-model="form.name" required maxlength="160" x-ref="pname"></div>
          <div class="grid grid-cols-2 gap-3"><div><label class="label"><?= e(t('js.start')) ?></label><input type="date" class="input" x-model="form.start_date"></div><div><label class="label"><?= e(t('js.end')) ?></label><input type="date" class="input" x-model="form.end_date"></div></div>
          <div><label class="label"><?= e(t('js.template')) ?></label><select class="select" x-model="form.template_id"><option value=""><?= e(t('js.no_template')) ?></option><template x-for="tp in meta.templates" :key="tp.id"><option :value="tp.id" x-text="tp.name"></option></template></select><p class="hint" x-show="form.template_id"><?= e(t('js.template_hint')) ?></p></div>
          <div><label class="label"><?= e(t('js.color')) ?></label><div class="flex flex-wrap gap-2"><template x-for="c in COLORS" :key="c"><button type="button" class="h-7 w-7 rounded-full ring-offset-2 ring-offset-surface" :class="form.color===c?'ring-2 ring-primary':''" :style="'background:'+c" @click="form.color=c" :aria-label="c"></button></template></div></div>
          <div><label class="label"><?= e(t('js.icon')) ?></label><div class="flex flex-wrap gap-1.5"><template x-for="i in ICONS" :key="i"><button type="button" class="btn btn-icon btn-sm" :class="form.icon===i?'btn-soft':'btn-secondary'" @click="form.icon=i"><i class="bx" :class="'bx-'+i"></i></button></template></div></div>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-secondary" @click="modal=false"><?= e(t('js.cancel')) ?></button><button class="btn btn-primary" :disabled="!form.name.trim()"><?= e(t('js.create')) ?></button></div>
      </form>
    </div>
  </div>
  </template>
</div>
