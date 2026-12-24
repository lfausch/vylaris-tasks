<div x-data="taskDrawer" x-show="$store.drawer.id" x-cloak class="fixed inset-0 z-[60]" @keydown.escape.window="onEsc()" @drawer-open.window="load($event.detail)">
  <div class="backdrop absolute inset-0" @click="close()"></div>
  <aside class="drawer absolute inset-y-0 right-0 flex w-full max-w-[720px] animate-slide-in flex-col" role="dialog" aria-modal="true" :aria-label="t ? t.title : ''">
    <template x-if="loading && !t"><div class="space-y-3 p-6"><div class="skeleton h-6 w-2/3"></div><div class="skeleton h-4 w-1/3"></div><div class="skeleton h-32 w-full"></div></div></template>
    <template x-if="t">
      <div class="flex min-h-0 flex-1 flex-col">
        <!-- Kopf -->
        <div class="flex shrink-0 items-center gap-1.5 border-b border-line px-4 py-2.5">
          <nav class="flex min-w-0 flex-1 items-center gap-1 text-xs text-mute" aria-label="Pfad">
            <a :href="VT.url('w/'+t.workspace_id+'/p/'+t.project_id)" class="truncate hover:text-ink" x-text="projectName"></a>
            <template x-for="b in t.breadcrumb" :key="b.id"><span class="flex items-center gap-1"><i class="bx bx-chevron-right"></i><button type="button" class="max-w-[140px] truncate hover:text-ink" @click="VT.openTask(b.id)" x-text="b.title"></button></span></template>
          </nav>
          <button type="button" class="btn btn-ghost btn-icon btn-sm" :title="VT.t('copy_link')" :aria-label="VT.t('copy_link')" @click="copyLink()"><i class="bx bx-link"></i></button>
          <div class="relative" x-data="{o:false}" @click.outside="o=false">
            <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="o=!o" :aria-label="VT.t('more')"><i class="bx bx-dots-horizontal-rounded text-lg"></i></button>
            <div x-show="o" x-cloak class="menu absolute right-0 top-full z-10 mt-1 w-52" @click="o=false">
              <button type="button" class="menu-item" @click="duplicate()"><i class="bx bx-copy"></i><span x-text="VT.t('duplicate')"></span></button>
              <button type="button" class="menu-item" @click="openHandover()"><i class="bx bx-transfer"></i><span x-text="VT.t('ho_title')"></span></button>
              <button type="button" class="menu-item" @click="patch({archived: !t.archived})"><i class="bx bx-archive"></i><span x-text="t.archived ? VT.t('unarchive') : VT.t('archive')"></span></button>
              <div class="menu-sep"></div>
              <button type="button" class="menu-item danger" @click="remove()"><i class="bx bx-trash"></i><span x-text="VT.t('delete')"></span></button>
            </div>
          </div>
          <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="close()" :aria-label="VT.t('close')"><i class="bx bx-x text-xl"></i></button>
        </div>

        <div tabindex="0" class="scroll-y min-h-0 flex-1 px-6 pb-8 pt-5">
          <!-- Titel -->
          <div class="flex items-start gap-3">
            <input type="checkbox" class="check-round mt-1.5 shrink-0" :checked="isDone" @change="toggleDone()" :aria-label="VT.t('mark_done')">
            <textarea x-ref="title" rows="1" class="w-full resize-none bg-transparent text-xl font-semibold tracking-tight outline-none placeholder:text-mute" :class="{'line-through text-mute': isDone}" x-model="t.title" @input="autosize($el)" x-init="$nextTick(()=>autosize($el))" @blur="saveTitle()" @keydown.enter.prevent="$el.blur()" :placeholder="VT.t('task_title')" maxlength="255"></textarea>
          </div>
          <p x-show="t.blocked" class="mt-2 flex items-center gap-1.5 rounded-lg bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-300"><i class="bx bx-lock-alt"></i><span x-text="VT.t('blocked_hint')"></span></p>

          <!-- Eigenschaften -->
          <dl class="mt-5 grid grid-cols-[120px_1fr] items-center gap-x-3 gap-y-1.5 text-[13px]">
            <dt class="text-mute"><?= e(t('js.status')) ?></dt>
            <dd><select class="select input-sm w-full max-w-[240px]" :value="t.status_id" @change="patch({status_id:+$event.target.value})"><template x-for="s in meta.statuses" :key="s.id"><option :value="s.id" :selected="s.id===t.status_id" x-text="s.name"></option></template></select></dd>
            <dt class="text-mute"><?= e(t('js.priority')) ?></dt>
            <dd><div class="seg"><template x-for="p in VT.PRIO" :key="p.v"><button type="button" :class="{active:t.priority===p.v}" @click="patch({priority:p.v})" :title="p.label"><i class="bx" :class="p.icon" :style="t.priority===p.v?'color:'+p.color:''"></i><span class="hidden sm:inline" x-text="p.label"></span></button></template></div></dd>
            <dt class="text-mute"><?= e(t('js.assignee')) ?></dt>
            <dd><select class="select input-sm w-full max-w-[240px]" @change="patch({assignee_id: $event.target.value ? +$event.target.value : null})"><option value="" :selected="!t.assignee_id"><?= e(t('js.unassigned')) ?></option><template x-for="m in meta.members" :key="m.id"><option :value="m.id" :selected="m.id===t.assignee_id" x-text="m.name + (m.absent_until ? ' (' + VT.t('abs_until', {date: VT.fmtDate(m.absent_until)}) + ')' : '')"></option></template></select></dd>
            <dt class="text-mute"><?= e(t('js.participants')) ?></dt>
            <dd class="flex flex-wrap items-center gap-1.5">
              <template x-for="id in t.participant_ids" :key="id"><span class="chip"><span class="avatar h-4 w-4 text-[8px]" :style="'background:'+(member(id)||{}).color" x-html="VT.avatar(member(id)||{name:'?'})"></span><span x-text="(member(id)||{}).name"></span><button type="button" @click="toggleParticipant(id)" :aria-label="VT.t('remove')"><i class="bx bx-x"></i></button></span></template>
              <div class="relative" x-data="{o:false}" @click.outside="o=false"><button type="button" class="btn btn-ghost btn-xs" @click="o=!o"><i class="bx bx-plus"></i><?= e(t('js.add')) ?></button>
                <div x-show="o" x-cloak class="menu absolute left-0 top-full z-10 mt-1 w-56"><template x-for="m in meta.members.filter(x=>!t.participant_ids.includes(x.id))" :key="m.id"><button type="button" class="menu-item" @click="toggleParticipant(m.id);o=false"><span x-text="m.name"></span></button></template></div></div>
            </dd>
            <dt class="text-mute"><?= e(t('js.start')) ?></dt>
            <dd><input type="date" class="input input-sm w-[170px]" :value="t.start_date||''" @change="patch({start_date: $event.target.value||null})"></dd>
            <dt class="text-mute"><?= e(t('js.due')) ?></dt>
            <dd><input type="date" class="input input-sm w-[170px]" :value="t.due_date||''" @change="patch({due_date: $event.target.value||null})"></dd>
            <dt class="text-mute"><?= e(t('js.labels')) ?></dt>
            <dd class="flex flex-wrap items-center gap-1.5">
              <template x-for="l in meta.labels.filter(x=>t.label_ids.includes(x.id))" :key="l.id"><span class="chip" :style="VT.chipStyle(l.color)"><span x-text="l.name"></span><button type="button" @click="toggleLabel(l.id)" :aria-label="VT.t('remove')"><i class="bx bx-x"></i></button></span></template>
              <div class="relative" x-data="{o:false,n:''}" @click.outside="o=false"><button type="button" class="btn btn-ghost btn-xs" @click="o=!o"><i class="bx bx-plus"></i><?= e(t('js.label')) ?></button>
                <div x-show="o" x-cloak class="menu absolute left-0 top-full z-10 mt-1 w-56">
                  <template x-for="l in meta.labels.filter(x=>!t.label_ids.includes(x.id))" :key="l.id"><button type="button" class="menu-item" @click="toggleLabel(l.id);o=false"><span class="dot" :style="'background:'+l.color"></span><span x-text="l.name"></span></button></template>
                  <div class="menu-sep"></div>
                  <form class="flex gap-1 p-1" @submit.prevent="createLabel(n).then(()=>{n='';o=false})"><input class="input input-sm" x-model="n" :placeholder="VT.t('new_label')" maxlength="40"><button class="btn btn-soft btn-sm btn-icon"><i class="bx bx-plus"></i></button></form>
                </div></div>
            </dd>
            <dt class="text-mute"><?= e(t('js.estimate')) ?></dt>
            <dd class="flex items-center gap-2"><input type="number" min="0" step="0.25" class="input input-sm w-[90px]" :value="t.estimate_minutes!==null ? t.estimate_minutes/60 : ''" @change="patch({estimate_minutes: $event.target.value==='' ? null : Math.round(+$event.target.value*60)})"><span class="text-xs text-mute"><?= e(t('js.hours')) ?></span></dd>
            <dt class="text-mute"><?= e(t('js.recurrence')) ?></dt>
            <dd><div class="flex flex-wrap items-center gap-2">
              <select class="select input-sm w-[170px]" :value="recKey" @change="setRecurrence($event.target.value)">
                <option value="" :selected="recKey===''"><?= e(t('js.rec_none')) ?></option><option value="day" :selected="recKey==='day'"><?= e(t('js.rec_day')) ?></option><option value="week" :selected="recKey==='week'"><?= e(t('js.rec_week')) ?></option><option value="month" :selected="recKey==='month'"><?= e(t('js.rec_month')) ?></option><option value="year" :selected="recKey==='year'"><?= e(t('js.rec_year')) ?></option><option value="custom" :selected="recKey==='custom'"><?= e(t('js.rec_custom')) ?></option></select>
              <template x-if="recKey==='custom'"><span class="flex items-center gap-1.5 text-xs text-mute"><?= e(t('js.rec_every')) ?><input type="number" min="1" max="365" class="input input-sm w-16" :value="t.recurrence.interval" @change="setRecCustom($event.target.value, t.recurrence.unit)"><select class="select input-sm w-[110px]" @change="setRecCustom(t.recurrence.interval,$event.target.value)"><template x-for="u in [['day','Tage'],['week','Wochen'],['month','Monate'],['year','Jahre']]"><option :value="u[0]" :selected="t.recurrence.unit===u[0]" x-text="u[1]"></option></template></select></span></template>
              <template x-if="t.recurrence"><select class="select input-sm w-[190px]" :value="t.recurrence.mode" @change="patch({recurrence:{...t.recurrence, mode:$event.target.value}})"><option value="on_complete" :selected="t.recurrence.mode==='on_complete'"><?= e(t('js.rec_on_complete')) ?></option><option value="on_schedule" :selected="t.recurrence.mode==='on_schedule'"><?= e(t('js.rec_on_schedule')) ?></option></select></template>
            </div></dd>
            <template x-for="f in meta.fields" :key="f.id">
              <template x-if="true"><div class="contents"><dt class="truncate text-mute" x-text="f.name"></dt>
              <dd><template x-if="f.type==='select'"><select class="select input-sm w-full max-w-[240px]" @change="setField(f.id,$event.target.value)"><option value=""></option><template x-for="o in f.options"><option :value="o" :selected="t.fields[f.id]===o" x-text="o"></option></template></select></template>
                <template x-if="f.type==='checkbox'"><input type="checkbox" class="check" :checked="t.fields[f.id]==='1'" @change="setField(f.id,$event.target.checked?'1':'0')"></template>
                <template x-if="['text','number','date','url'].includes(f.type)"><input class="input input-sm w-full max-w-[240px]" :type="f.type==='url'?'url':f.type" :value="t.fields[f.id]||''" @change="setField(f.id,$event.target.value)"></template></dd></div></template>
            </template>
          </dl>

          <!-- Beschreibung -->
          <section class="mt-7">
            <h3 class="section-title mb-2"><?= e(t('js.description')) ?></h3>
            <div x-data="richEditor({placeholder: VT.t('desc_placeholder'), users: () => meta.members, minHeight: 110})" x-effect="set(t.description, t.id)" @rich-change="descChanged($event.detail)" @rich-blur="saveDesc()"></div>
          </section>

          <!-- Unteraufgaben -->
          <section class="mt-7">
            <div class="mb-2 flex items-center justify-between"><h3 class="section-title"><?= e(t('js.subtasks')) ?> <span class="text-mute" x-show="t.subtasks.length" x-text="'· '+t.subtask_done+'/'+t.subtasks.length"></span></h3></div>
            <div class="progress mb-2" x-show="t.subtasks.length"><span :style="'width:'+t.progress+'%'"></span></div>
            <ul class="space-y-0.5">
              <template x-for="s in t.subtasks" :key="s.id">
                <li class="group flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-sunken">
                  <input type="checkbox" class="check-round" :checked="!!s.completed_at" @change="toggleSub(s)" :aria-label="VT.t('mark_done')">
                  <button type="button" class="min-w-0 flex-1 truncate text-left" :class="{'line-through text-mute': s.completed_at}" @click="VT.openTask(s.id)" x-text="s.title"></button>
                  <span class="text-xs text-mute" x-show="s.subtask_total" x-text="s.subtask_done+'/'+s.subtask_total"></span>
                  <span class="text-xs text-mute" x-show="s.due_date" x-text="VT.fmtDate(s.due_date)"></span>
                </li>
              </template>
            </ul>
            <form class="mt-1.5 flex gap-2" @submit.prevent="addSub()"><input class="input input-sm" x-model="newSub" :placeholder="VT.t('add_subtask')" maxlength="255"><button class="btn btn-soft btn-sm" :disabled="!newSub.trim()"><i class="bx bx-plus"></i></button></form>
          </section>

          <!-- Checklisten -->
          <section class="mt-7">
            <div class="mb-2 flex items-center justify-between"><h3 class="section-title"><?= e(t('js.checklists')) ?></h3><button type="button" class="btn btn-ghost btn-xs" @click="addChecklist()"><i class="bx bx-plus"></i><?= e(t('js.checklist')) ?></button></div>
            <template x-for="c in t.checklists" :key="c.id">
              <div class="mb-3 rounded-xl border border-line p-3">
                <div class="mb-1.5 flex items-center gap-2"><input class="w-full bg-transparent font-medium outline-none" :value="c.title" @change="renameChecklist(c,$event.target.value)" maxlength="120"><span class="text-xs text-mute" x-text="c.items.filter(i=>i.done).length+'/'+c.items.length"></span><button type="button" class="btn btn-ghost btn-icon btn-xs" @click="delChecklist(c)" :aria-label="VT.t('delete')"><i class="bx bx-trash"></i></button></div>
                <template x-for="i in c.items" :key="i.id"><div class="group flex items-center gap-2 py-0.5"><input type="checkbox" class="check" :checked="i.done" @change="toggleItem(c,i,$event.target.checked)"><input class="w-full bg-transparent outline-none" :class="{'line-through text-mute':i.done}" :value="i.text" @change="editItem(i,$event.target.value)" maxlength="255"><button type="button" class="btn btn-ghost btn-icon btn-xs opacity-0 group-hover:opacity-100" @click="delItem(c,i)" :aria-label="VT.t('delete')"><i class="bx bx-x"></i></button></div></template>
                <form class="mt-1 flex gap-2" @submit.prevent="addItem(c,$event.target.elements[0])"><input class="input input-sm" :placeholder="VT.t('add_item')" maxlength="255"></form>
              </div>
            </template>
          </section>

          <!-- Abhängigkeiten & Verknüpfungen -->
          <section class="mt-7">
            <h3 class="section-title mb-2"><?= e(t('js.dependencies')) ?></h3>
            <p class="mb-2 text-xs text-mute"><?= e(t('js.dep_hint')) ?></p>
            <template x-for="d in t.dependencies" :key="d.id"><div class="flex items-center gap-2 py-1"><i class="bx" :class="+d.done ? 'bx-check-circle text-emerald-500' : 'bx-time-five text-amber-500'"></i><button type="button" class="flex-1 truncate text-left hover:underline" @click="VT.openTask(d.id)" x-text="d.title"></button><button type="button" class="btn btn-ghost btn-icon btn-xs" @click="removeDep(d.id)" :aria-label="VT.t('remove')"><i class="bx bx-x"></i></button></div></template>
            <template x-for="d in t.dependents" :key="'x'+d.id"><div class="flex items-center gap-2 py-1 text-mute"><i class="bx bx-subdirectory-right"></i><span class="text-xs"><?= e(t('js.blocks')) ?></span><button type="button" class="flex-1 truncate text-left hover:underline" @click="VT.openTask(d.id)" x-text="d.title"></button></div></template>
            <div class="mt-1 flex gap-2"><button type="button" class="btn btn-secondary btn-sm" @click="pickTask('dep')"><i class="bx bx-lock-alt"></i><?= e(t('js.add_dependency')) ?></button><button type="button" class="btn btn-secondary btn-sm" @click="pickTask('link')"><i class="bx bx-link"></i><?= e(t('js.add_link')) ?></button></div>
            <template x-for="d in t.links" :key="'l'+d.id"><div class="flex items-center gap-2 py-1"><i class="bx bx-link text-mute"></i><button type="button" class="flex-1 truncate text-left hover:underline" @click="VT.openTask(d.id)" x-text="d.title"></button><button type="button" class="btn btn-ghost btn-icon btn-xs" @click="removeLink(d.id)" :aria-label="VT.t('remove')"><i class="bx bx-x"></i></button></div></template>
          </section>

          <!-- Zeiterfassung -->
          <section class="mt-7">
            <div class="mb-2 flex items-center justify-between"><h3 class="section-title"><?= e(t('js.time_tracking')) ?> <span class="text-mute" x-text="'· '+VT.fmtMinutes(t.tracked_minutes)"></span></h3>
              <div class="flex gap-1.5"><button type="button" class="btn btn-sm" :class="t.timer_started ? 'btn-danger' : 'btn-soft'" @click="toggleTimer()"><i class="bx" :class="t.timer_started ? 'bx-stop' : 'bx-play'"></i><span x-text="t.timer_started ? VT.t('stop') : VT.t('start_timer')"></span></button><button type="button" class="btn btn-ghost btn-sm" @click="addTime()"><i class="bx bx-plus"></i><?= e(t('js.manual')) ?></button></div></div>
            <template x-for="e in t.time_entries" :key="e.id"><div class="group flex items-center gap-2 py-1 text-[13px]"><span class="w-24 text-mute" x-text="VT.fmtDateTime(e.started_at)"></span><span class="w-16 font-medium" x-text="VT.fmtMinutes(e.minutes)"></span><span class="flex-1 truncate text-mute" x-text="(memberName(e.user_id))+(e.note ? ' · '+e.note : '')"></span><button type="button" class="btn btn-ghost btn-icon btn-xs opacity-0 group-hover:opacity-100" @click="delTime(e)" :aria-label="VT.t('delete')"><i class="bx bx-trash"></i></button></div></template>
          </section>

          <!-- Anhänge -->
          <section class="mt-7" @dragover.prevent @drop.prevent="upload($event.dataTransfer.files)">
            <div class="mb-2 flex items-center justify-between"><h3 class="section-title"><?= e(t('js.attachments')) ?></h3><label class="btn btn-ghost btn-xs cursor-pointer"><i class="bx bx-paperclip"></i><?= e(t('js.upload')) ?><input type="file" multiple class="sr-only" @change="upload($event.target.files);$event.target.value=''"></label></div>
            <template x-for="a in t.attachments" :key="a.id"><div class="group flex items-center gap-2 py-1"><i class="bx bx-file text-mute"></i><a :href="VT.url('files/'+a.id)" class="flex-1 truncate hover:underline" x-text="a.filename" target="_blank" rel="noopener"></a><span class="text-xs text-mute" x-text="VT.fmtSize(a.size)"></span><button type="button" class="btn btn-ghost btn-icon btn-xs opacity-0 group-hover:opacity-100" @click="delAttachment(a)" :aria-label="VT.t('delete')"><i class="bx bx-trash"></i></button></div></template>
            <p class="text-xs text-mute" x-show="!t.attachments.length"><?= e(t('js.drop_files')) ?></p>
          </section>

          <!-- Kommentare / Aktivität -->
          <section class="mt-7">
            <div class="tabs mb-3"><button type="button" class="tab" :class="{active:tab==='comments'}" @click="tab='comments'"><?= e(t('js.comments')) ?> <span class="text-mute" x-text="comments.length||''"></span></button><button type="button" class="tab" :class="{active:tab==='activity'}" @click="tab='activity';loadActivity()"><?= e(t('js.activity')) ?></button></div>
            <div x-show="tab==='comments'">
              <template x-for="c in comments" :key="c.id">
                <div class="mb-3 flex gap-2.5"><span class="avatar h-7 w-7 shrink-0 text-[10px]" :style="'background:'+c.user_color" x-html="VT.avatar({name:c.user_name,avatar:c.user_avatar})"></span>
                  <div class="min-w-0 flex-1"><div class="flex items-baseline gap-2"><span class="font-medium" x-text="c.user_name"></span><span class="text-xs text-mute" x-text="VT.relTime(c.created_at)"></span><span class="text-xs text-mute" x-show="c.edited">(<?= e(t('js.edited')) ?>)</span>
                    <span class="ml-auto flex gap-1 opacity-0 hover:opacity-100 focus-within:opacity-100" x-show="c.user_id===VT.me.id"><button type="button" class="text-xs text-mute hover:text-ink" @click="editComment(c)"><?= e(t('js.edit')) ?></button><button type="button" class="text-xs text-mute hover:text-red-600" @click="delComment(c)"><?= e(t('js.delete')) ?></button></span></div>
                    <div class="prose-vt mt-0.5" x-html="c.body"></div></div></div>
              </template>
              <div x-data="richEditor({placeholder: VT.t('comment_placeholder'), users: () => meta.members, minHeight: 60, compact:true})" x-ref="cEditor" x-effect="set('', 'c'+t.id+'-'+commentReset)" @rich-change="newComment=$event.detail"></div>
              <div class="mt-2 flex justify-end"><button type="button" class="btn btn-primary btn-sm" :disabled="!VT.hasText(newComment)" @click="sendComment()"><i class="bx bx-send"></i><?= e(t('js.send')) ?></button></div>
            </div>
            <div x-show="tab==='activity'"><template x-for="a in activity" :key="a.id"><div class="flex items-baseline gap-2 py-1 text-[13px]"><span class="font-medium" x-text="a.user_name||'System'"></span><span class="text-mute" x-text="VT.describeActivity(a)"></span><span class="ml-auto text-xs text-mute" x-text="VT.relTime(a.created_at)"></span></div></template></div>
          </section>
        </div>
      </div>
    </template>
  </aside>

    <!-- Übergabe -->
    <div x-show="ho" x-cloak class="fixed inset-0 z-[75] flex items-center justify-center p-4" @keydown.escape.window="ho=null">
      <div class="backdrop absolute inset-0" @click="ho=null"></div>
      <template x-if="ho"><div class="modal relative max-w-lg animate-pop-in" role="dialog" aria-modal="true">
        <div class="modal-head"><h2 class="text-base"><?= e(t('js.ho_title')) ?></h2></div>
        <div class="modal-body max-h-[70vh] space-y-3 overflow-y-auto">
          <p class="text-mute"><?= e(t('js.ho_text')) ?></p>
          <div><label class="label"><?= e(t('js.ho_to')) ?></label><select class="select" x-model.number="ho.to" @change="ho.report=null"><option value="0"><?= e(t('js.ho_pick')) ?></option><template x-for="m in meta.members.filter(x => x.id !== VT.me.id)" :key="m.id"><option :value="m.id" x-text="m.name + (m.absent_until ? ' (' + VT.t('abs_until', {date: VT.fmtDate(m.absent_until)}) + ')' : '')"></option></template></select>
            <p class="mt-1 flex items-center gap-1 text-xs text-amber-600" x-show="hoAbsent()"><i class="bx bx-calendar-x"></i><span x-text="VT.t('abs_warn', {until: VT.t('abs_until', {date: VT.fmtDate(hoAbsent())})})"></span></p></div>
          <div><label class="label"><?= e(t('js.ho_note')) ?></label><textarea class="textarea" rows="3" maxlength="2000" x-model="ho.note" @input="ho.report=null" placeholder="<?= e(t('js.ho_note_hint')) ?>"></textarea></div>
          <label class="flex items-center gap-2"><input type="checkbox" class="check" x-model="ho.ai" @change="ho.report=null"><i class="bx bx-bot"></i><?= e(t('js.ho_ai')) ?></label>
          <label class="flex items-center gap-2" x-show="t.subtasks && t.subtasks.length"><input type="checkbox" class="check" x-model="ho.sub"><?= e(t('js.ho_sub')) ?></label>
          <div x-show="ho.report" class="rounded-lg border border-line bg-sunken p-3"><p class="mb-1 flex items-center gap-1.5 text-xs font-medium text-mute"><i class="bx" :class="ho.report && ho.report.ai ? 'bx-bot' : 'bx-file'"></i><span x-text="ho.report && ho.report.ai ? VT.t('ho_by_ai') : VT.t('ho_by_data')"></span></p><div class="whitespace-pre-wrap text-[13px]" x-text="ho.report ? ho.report.report : ''"></div></div>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-ghost" @click="ho=null"><?= e(t('js.cancel')) ?></button><button type="button" class="btn btn-secondary" :disabled="!ho.to || ho.busy" @click="previewHandover()"><i class="bx bx-show"></i><?= e(t('js.ho_preview')) ?></button><button type="button" class="btn btn-primary" :disabled="!ho.to || ho.busy" @click="doHandover()"><i class="bx bx-transfer"></i><?= e(t('js.ho_do')) ?></button></div>
      </div></template>
    </div>
</div>
