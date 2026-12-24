<?php /* Erwartet: Alpine-Scope "taskViews". Optional: $tvCompact */ ?>
<div class="flex min-h-0 flex-col" @contextmenu.window="menu.show=false">
  <!-- Werkzeugleiste -->
  <div class="flex flex-wrap items-center gap-2 pb-3">
    <div class="seg" role="tablist" aria-label="<?= e(t('js.views')) ?>">
      <template x-for="v in VIEWS" :key="v.k"><button type="button" role="tab" :aria-label="v.label" :aria-selected="view===v.k" :class="{active:view===v.k}" x-show="single || !['board'].includes(v.k)" @click="view=v.k;if(v.k==='timeline')$nextTick(()=>scrollToToday())"><i class="bx" :class="v.icon"></i><span class="hidden md:inline" x-text="v.label"></span></button></template>
    </div>
    <div class="relative min-w-[160px] max-w-[260px] flex-1"><i class="bx bx-search pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-mute"></i><input type="search" class="input input-sm pl-8" x-model.debounce.200ms="f.q" placeholder="<?= e(t('js.filter_tasks')) ?>" aria-label="<?= e(t('js.filter_tasks')) ?>"></div>
    <div class="relative" @click.outside="filtersOpen=false">
      <button type="button" class="btn btn-secondary btn-sm" @click="filtersOpen=!filtersOpen"><i class="bx bx-filter-alt"></i><?= e(t('js.filter')) ?><span class="badge" x-show="activeFilters>0" x-text="activeFilters"></span></button>
      <div x-show="filtersOpen" x-cloak class="menu absolute left-0 top-full z-30 mt-1.5 w-72 space-y-2.5 p-3">
        <div><label class="label"><?= e(t('js.status')) ?></label><select class="select input-sm" x-model="f.status_id"><option value=""><?= e(t('js.all')) ?></option><template x-for="s in allStatuses()" :key="s.id"><option :value="s.id" x-text="s.name"></option></template></select></div>
        <div><label class="label"><?= e(t('js.assignee')) ?></label><select class="select input-sm" x-model="f.assignee_id"><option value=""><?= e(t('js.all')) ?></option><option value="0"><?= e(t('js.unassigned')) ?></option><template x-for="m in members" :key="m.id"><option :value="m.id" x-text="m.name"></option></template></select></div>
        <div><label class="label"><?= e(t('js.priority')) ?></label><select class="select input-sm" x-model="f.priority"><option value=""><?= e(t('js.all')) ?></option><template x-for="p in VT.PRIO" :key="p.v"><option :value="p.v" x-text="p.label"></option></template></select></div>
        <div x-show="labelsAll().length"><label class="label"><?= e(t('js.label')) ?></label><select class="select input-sm" x-model="f.label_id"><option value=""><?= e(t('js.all')) ?></option><template x-for="l in labelsAll()" :key="l.id"><option :value="l.id" x-text="l.name"></option></template></select></div>
        <div x-show="cfg.scope!=='project'"><label class="label"><?= e(t('js.project')) ?></label><select class="select input-sm" x-model="f.project_id"><option value=""><?= e(t('js.all')) ?></option><template x-for="p in Object.values(projects)" :key="p.id"><option :value="p.id" x-text="p.name"></option></template></select></div>
        <label class="flex items-center gap-2"><input type="checkbox" class="check" x-model="showDone"><span><?= e(t('js.show_done')) ?></span></label>
        <div class="flex justify-between pt-1"><button type="button" class="btn btn-ghost btn-sm" @click="resetFilters()"><?= e(t('js.reset')) ?></button><button type="button" class="btn btn-soft btn-sm" x-show="single" @click="saveView();filtersOpen=false"><i class="bx bx-bookmark-plus"></i><?= e(t('js.save_view')) ?></button></div>
      </div>
    </div>
    <select class="select input-sm w-auto" x-model="group" x-show="['list','board'].includes(view)" aria-label="<?= e(t('js.group_by')) ?>">
      <option value="none"><?= e(t('js.group_none')) ?></option><option value="status" x-show="view==='list'"><?= e(t('js.status')) ?></option><option value="assignee"><?= e(t('js.assignee')) ?></option><option value="priority"><?= e(t('js.priority')) ?></option><option value="due" x-show="view==='list'"><?= e(t('js.due')) ?></option><option value="label" x-show="view==='list'"><?= e(t('js.label')) ?></option><option value="project" x-show="view==='list' && cfg.scope!=='project'"><?= e(t('js.project')) ?></option>
    </select>
    <div class="flex items-center gap-1" x-show="['list','board'].includes(view)">
      <select class="select input-sm w-auto" x-model="sortBy" aria-label="<?= e(t('js.sort')) ?>"><option value="manual"><?= e(t('js.sort_manual')) ?></option><option value="due"><?= e(t('js.due')) ?></option><option value="priority"><?= e(t('js.priority')) ?></option><option value="title"><?= e(t('js.title')) ?></option><option value="status"><?= e(t('js.status')) ?></option><option value="created"><?= e(t('js.created')) ?></option><option value="updated"><?= e(t('js.updated')) ?></option></select>
      <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="sortDir=sortDir==='asc'?'desc':'asc'" :title="sortDir==='asc'?'Aufsteigend':'Absteigend'" :aria-label="'Sortierrichtung'"><i class="bx" :class="sortDir==='asc'?'bx-sort-up':'bx-sort-down'"></i></button>
    </div>
    <label class="flex items-center gap-1.5 text-xs text-mute" x-show="view==='board'"><input type="checkbox" class="check" x-model="showSub"><?= e(t('js.show_subtasks')) ?></label>
    <div class="seg" x-show="view==='timeline'"><button type="button" :class="{active:zoom==='day'}" @click="zoom='day'"><?= e(t('js.zoom_day')) ?></button><button type="button" :class="{active:zoom==='week'}" @click="zoom='week'"><?= e(t('js.zoom_week')) ?></button><button type="button" :class="{active:zoom==='month'}" @click="zoom='month'"><?= e(t('js.zoom_month')) ?></button></div>
    <button type="button" class="btn btn-ghost btn-sm" x-show="view==='timeline'" @click="scrollToToday()"><i class="bx bx-target-lock"></i><?= e(t('js.today')) ?></button>
    <div class="ml-auto flex items-center gap-1">
      <div class="relative" x-data="{o:false}" @click.outside="o=false" x-show="savedViews.length"><button type="button" class="btn btn-ghost btn-sm" @click="o=!o"><i class="bx bx-bookmarks"></i><span class="hidden md:inline"><?= e(t('js.saved_views')) ?></span></button>
        <div x-show="o" x-cloak class="menu absolute right-0 top-full z-30 mt-1 w-60"><template x-for="v in savedViews" :key="v.id"><div class="flex items-center"><button type="button" class="menu-item flex-1" @click="applyView(v);o=false"><i class="bx bx-bookmark"></i><span class="truncate" x-text="v.name"></span></button><button type="button" class="btn btn-ghost btn-icon btn-xs" @click="deleteView(v)" aria-label="<?= e(t('js.delete')) ?>"><i class="bx bx-trash"></i></button></div></template></div></div>
      <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="exportCsv()" title="<?= e(t('js.export_csv')) ?>" aria-label="<?= e(t('js.export_csv')) ?>"><i class="bx bx-download"></i></button>
    </div>
  </div>

  <!-- Mehrfachauswahl -->
  <div x-show="selIds.length" x-cloak class="mb-3 flex flex-wrap items-center gap-2 rounded-xl border border-primary/30 bg-primary/5 px-3 py-2">
    <span class="font-medium" x-text="selIds.length + ' ' + VT.t('selected')"></span>
    <select class="select input-sm w-auto" @change="if($event.target.value){bulk({status_id:+$event.target.value});$event.target.value=''}" x-show="single"><option value=""><?= e(t('js.set_status')) ?></option><template x-for="s in statuses" :key="s.id"><option :value="s.id" x-text="s.name"></option></template></select>
    <select class="select input-sm w-auto" @change="if($event.target.value!==''){bulk({priority:+$event.target.value});$event.target.value=''}"><option value=""><?= e(t('js.set_priority')) ?></option><template x-for="p in VT.PRIO" :key="p.v"><option :value="p.v" x-text="p.label"></option></template></select>
    <select class="select input-sm w-auto" @change="if($event.target.value!==''){bulk({assignee_id:$event.target.value==='0'?null:+$event.target.value});$event.target.value=''}" x-show="single"><option value=""><?= e(t('js.set_assignee')) ?></option><option value="0"><?= e(t('js.unassigned')) ?></option><template x-for="m in members" :key="m.id"><option :value="m.id" x-text="m.name"></option></template></select>
    <button type="button" class="btn btn-ghost btn-sm" @click="bulk({archived:true})"><i class="bx bx-archive"></i><?= e(t('js.archive')) ?></button>
    <button type="button" class="btn btn-ghost btn-sm text-red-600" @click="bulkDelete()"><i class="bx bx-trash"></i><?= e(t('js.delete')) ?></button>
    <button type="button" class="btn btn-ghost btn-sm ml-auto" @click="clearSel()"><?= e(t('js.cancel_selection')) ?></button>
  </div>

  <template x-if="loading"><div class="space-y-2"><template x-for="i in 6"><div class="skeleton h-11 w-full"></div></template></div></template>
  <template x-if="error && !loading"><div class="empty"><i class="bx bx-error"></i><p><?= e(t('js.load_failed')) ?></p><button class="btn btn-secondary btn-sm mt-3" @click="load()"><?= e(t('js.retry')) ?></button></div></template>

  <!-- LISTE -->
  <div x-show="view==='list' && !loading && !error" class="min-h-0">
    <div class="mb-2 flex gap-2" x-show="single || cfg.scope==='mine'">
      <select class="select input-sm w-auto max-w-[180px]" x-model="quickProject" x-show="!cfg.pid" aria-label="<?= e(t('js.project')) ?>"><template x-for="p in Object.values(projects)" :key="p.id"><option :value="p.id" x-text="p.name"></option></template></select>
      <form class="flex flex-1 gap-2" @submit.prevent="addQuick()"><input data-quick class="input input-sm" x-model="quick" placeholder="<?= e(t('js.add_task_placeholder')) ?>" maxlength="255" aria-label="<?= e(t('js.add_task_placeholder')) ?>"><button class="btn btn-primary btn-sm" :disabled="!quick.trim()" aria-label="<?= e(t('js.add')) ?>"><i class="bx bx-plus"></i><span class="hidden sm:inline"><?= e(t('js.add')) ?></span></button></form>
    </div>
    <template x-for="g in groups" :key="g.key">
      <div class="mb-3">
        <button type="button" x-show="group!=='none'" class="mb-1 flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left hover:bg-sunken" @click="toggleGroup(g.key)">
          <i class="bx text-mute" :class="collapsed['g'+g.key] ? 'bx-chevron-right' : 'bx-chevron-down'"></i>
          <span class="dot" x-show="g.color" :style="'background:'+g.color"></span><span class="avatar h-5 w-5 text-[9px]" x-show="g.user" :style="'background:'+(g.user||{}).color" x-html="VT.avatar(g.user)"></span>
          <span class="font-semibold" x-text="g.label"></span><span class="text-xs text-mute" x-text="g.count"></span></button>
        <div x-show="!collapsed['g'+g.key]" class="card divide-y divide-line overflow-hidden">
          <template x-for="r in g.rows" :key="r.t.id">
            <div class="task-row group" :class="{selected: sel[r.t.id], 'drop-before': drop && drop.id===r.t.id && drop.pos==='before', 'drop-after': drop && drop.id===r.t.id && drop.pos==='after', 'drop-into': drop && drop.id===r.t.id && drop.pos==='into', dragging: dragId===r.t.id}"
              draggable="true" @dragstart="dragStart($event,r.t)" @dragend="dragEnd()" @dragover="dragOverRow($event,r.t)" @drop="dropRow($event,r.t)" @contextmenu.prevent="rowMenu($event,r.t)" tabindex="0" @keydown.enter.self="VT.openTask(r.t.id)">
              <input type="checkbox" class="check shrink-0 opacity-0 transition-opacity group-hover:opacity-100 focus:opacity-100" :class="{'!opacity-100': sel[r.t.id]}" x-model="sel[r.t.id]" :aria-label="VT.t('select')">
              <div class="flex min-w-0 flex-1 items-center gap-2" :style="'padding-left:'+(r.depth*22)+'px'">
                <button type="button" class="flex h-5 w-5 shrink-0 items-center justify-center rounded text-mute hover:bg-sunken" :class="{invisible: !r.kids}" @click="toggleCollapse(r.t.id)" :aria-label="VT.t('expand')"><i class="bx text-base" :class="r.open ? 'bx-chevron-down' : 'bx-chevron-right'"></i></button>
                <input type="checkbox" class="check-round shrink-0" :checked="isDone(r.t)" @change="toggleDone(r.t)" :aria-label="VT.t('mark_done')">
                <template x-if="edit && edit.id===r.t.id"><input data-edit class="input input-sm" x-model="edit.title" @keydown.enter.prevent="saveEdit()" @keydown.escape.stop="edit=null" @blur="saveEdit()" maxlength="255"></template>
                <template x-if="!(edit && edit.id===r.t.id)"><button type="button" class="min-w-0 flex-1 truncate text-left" :class="{'line-through text-mute': isDone(r.t)}" @click="VT.openTask(r.t.id)" @dblclick.prevent="startEdit(r.t)" x-text="r.t.title"></button></template>
                <i class="bx bx-lock-alt text-amber-500" x-show="r.t.blocked" :title="VT.t('blocked_hint')"></i><i class="bx bx-revision text-mute" x-show="r.t.recurrence" :title="VT.t('recurring')"></i>
                <span class="hidden items-center gap-2 text-xs text-mute sm:flex"><span x-show="r.t.subtask_total" class="flex items-center gap-0.5"><i class="bx bx-subdirectory-right"></i><span x-text="r.t.subtask_done+'/'+r.t.subtask_total"></span></span><span x-show="r.t.checklist_total" class="flex items-center gap-0.5"><i class="bx bx-list-check"></i><span x-text="r.t.checklist_done+'/'+r.t.checklist_total"></span></span><span x-show="r.t.comment_count" class="flex items-center gap-0.5"><i class="bx bx-comment"></i><span x-text="r.t.comment_count"></span></span><span x-show="r.t.attachment_count" class="flex items-center gap-0.5"><i class="bx bx-paperclip"></i><span x-text="r.t.attachment_count"></span></span></span>
                <span class="hidden gap-1 lg:flex"><template x-for="id in r.t.label_ids.slice(0,2)" :key="id"><span class="chip" x-show="lab(id)" :style="VT.chipStyle((lab(id)||{}).color)" x-text="(lab(id)||{}).name"></span></template></span>
              </div>
              <div class="hidden w-14 shrink-0 md:block" x-show="r.t.subtask_total"><div class="progress"><span :style="'width:'+r.t.progress+'%'"></span></div></div>
              <button type="button" class="badge hidden shrink-0 lg:inline-flex" :style="VT.chipStyle(statusOf(r.t.status_id).color)" @click="statusMenu($event,r.t)" x-text="statusOf(r.t.status_id).name"></button>
              <button type="button" class="prio-flag hidden shrink-0 sm:flex" @click="prioMenu($event,r.t)" :title="VT.prio(r.t.priority).label" :aria-label="VT.prio(r.t.priority).label"><i class="bx" :class="VT.prio(r.t.priority).icon" :style="'color:'+VT.prio(r.t.priority).color"></i></button>
              <button type="button" class="hidden w-[84px] shrink-0 text-right text-xs sm:block" :class="VT.dueClass(r.t, isDone(r.t))" @click="VT.openTask(r.t.id)" :aria-label="r.t.due_date ? VT.t('due_on', {date: VT.fmtDate(r.t.due_date)}) : VT.t('open_task')" x-text="VT.fmtDate(r.t.due_date)"></button>
              <button type="button" class="shrink-0" @click="assigneeMenu($event,r.t)" :title="(mem(r.t.assignee_id)||{}).name||VT.t('unassigned')"><span class="avatar h-6 w-6 text-[10px]" :class="{'border border-dashed border-line !bg-transparent text-mute': !r.t.assignee_id}" :style="r.t.assignee_id ? 'background:'+(mem(r.t.assignee_id)||{}).color : ''" x-html="r.t.assignee_id ? VT.avatar(mem(r.t.assignee_id)) : '<i class=&quot;bx bx-user&quot;></i>'"></span></button>
            </div>
          </template>
          <p x-show="!g.rows.length" class="px-4 py-3 text-xs text-mute"><?= e(t('js.no_tasks_group')) ?></p>
        </div>
      </div>
    </template>
    <div class="empty" x-show="!visible.length"><i class="bx bx-check-circle"></i><p class="font-medium"><?= e(t('js.no_tasks')) ?></p><p class="text-xs"><?= e(t('js.no_tasks_hint')) ?></p></div>
  </div>

  <!-- BOARD -->
  <div x-show="view==='board' && !loading && !error" class="scroll-y -mx-1 min-h-0 px-1 pb-4">
    <template x-for="lane in lanes" :key="lane.key">
      <div class="mb-4">
        <div class="mb-2 flex items-center gap-2 px-1" x-show="lane.label"><span class="avatar h-5 w-5 text-[9px]" x-show="lane.user" :style="'background:'+(lane.user||{}).color" x-html="VT.avatar(lane.user)"></span><span class="dot" x-show="lane.color" :style="'background:'+lane.color"></span><span class="font-semibold" x-text="lane.label"></span></div>
        <div class="flex gap-3 overflow-x-auto pb-2">
          <template x-for="st in columns" :key="st.id">
            <div class="flex w-[290px] shrink-0 flex-col rounded-xl bg-sunken p-2" :class="{'col-drop': drop && drop.col===st.id+':'+lane.key && !drop.before}" @dragover="cellOver($event,st,lane,null)" @drop="cellDrop($event,st,lane,cellTasks(st,lane))">
              <div class="flex items-center gap-2 px-1.5 pb-2 pt-1"><span class="dot" :style="'background:'+st.color"></span><span class="font-semibold" x-text="st.name"></span><span class="text-xs text-mute" x-text="cellTasks(st,lane).length"></span></div>
              <div class="flex min-h-[30px] flex-col gap-2">
                <template x-for="t in cellTasks(st,lane)" :key="t.id">
                  <div class="task-card" :class="{dragging: dragId===t.id, 'ring-2 ring-primary/50': drop && drop.before===t.id}" draggable="true" @dragstart="cardDrag($event,t)" @dragend="cardEnd($event)" @dragover="cellOver($event,st,lane,t)" @drop="cellDrop($event,st,lane,cellTasks(st,lane))" @click="VT.openTask(t.id)" @contextmenu.prevent="rowMenu($event,t)" tabindex="0" @keydown.enter.self="VT.openTask(t.id)">
                    <div class="mb-1.5 flex flex-wrap gap-1" x-show="t.label_ids.length"><template x-for="id in t.label_ids.slice(0,3)" :key="id"><span class="chip" x-show="lab(id)" :style="VT.chipStyle((lab(id)||{}).color)" x-text="(lab(id)||{}).name"></span></template></div>
                    <p class="font-medium leading-snug" :class="{'line-through text-mute': isDone(t)}" x-text="t.title"></p>
                    <div class="progress mt-2" x-show="t.subtask_total"><span :style="'width:'+t.progress+'%'"></span></div>
                    <div class="mt-2 flex items-center gap-2 text-xs text-mute">
                      <i class="bx" :class="VT.prio(t.priority).icon" :style="'color:'+VT.prio(t.priority).color" x-show="t.priority>0"></i>
                      <span :class="VT.dueClass(t,isDone(t))" x-show="t.due_date" x-text="VT.fmtDate(t.due_date)"></span>
                      <i class="bx bx-lock-alt text-amber-500" x-show="t.blocked"></i>
                      <span x-show="t.subtask_total" class="flex items-center gap-0.5"><i class="bx bx-subdirectory-right"></i><span x-text="t.subtask_done+'/'+t.subtask_total"></span></span>
                      <span x-show="t.comment_count" class="flex items-center gap-0.5"><i class="bx bx-comment"></i><span x-text="t.comment_count"></span></span>
                      <span class="ml-auto avatar h-5 w-5 text-[9px]" x-show="t.assignee_id" :style="'background:'+(mem(t.assignee_id)||{}).color" x-html="VT.avatar(mem(t.assignee_id))"></span>
                    </div>
                  </div>
                </template>
              </div>
              <form class="mt-2" x-data="{n:''}" @submit.prevent="addToColumn(st,n,lane);n=''"><input class="input input-sm bg-transparent" x-model="n" placeholder="+ <?= e(t('js.add_task_short')) ?>" maxlength="255" aria-label="<?= e(t('js.add_task_short')) ?>"></form>
            </div>
          </template>
        </div>
      </div>
    </template>
    <div class="empty" x-show="!boardTasks.length && !loading"><i class="bx bx-columns"></i><p><?= e(t('js.no_tasks')) ?></p></div>
  </div>

  <!-- ZEITLEISTE -->
  <div x-show="view==='timeline' && !loading && !error" class="card min-h-0 overflow-hidden">
    <template x-if="view==='timeline'"><div class="flex" x-show="ganttRows.length">
      <div class="w-[240px] shrink-0 border-r border-line md:w-[300px]">
        <div class="h-[56px] border-b border-line px-3 pt-8 text-xs font-medium text-mute"><?= e(t('js.task')) ?></div>
        <template x-for="r in ganttRows" :key="r.t.id"><div class="flex h-9 items-center gap-1.5 border-b border-line/60 pr-2 hover:bg-sunken" :style="'padding-left:'+(10+r.depth*16)+'px'"><span class="dot" :style="'background:'+statusOf(r.t.status_id).color"></span><button type="button" class="min-w-0 flex-1 truncate text-left text-[13px]" :class="{'line-through text-mute':isDone(r.t)}" @click="VT.openTask(r.t.id)" x-text="r.t.title"></button></div></template>
      </div>
      <div class="min-w-0 flex-1 overflow-x-auto" data-gantt-scroll>
        <div class="relative" :style="'width:'+(ganttRange.days*dayW)+'px'">
          <div class="h-[56px] border-b border-line">
            <div class="flex h-6 border-b border-line/60"><template x-for="m in ganttHeader.months" :key="m.k"><div class="shrink-0 truncate border-r border-line/60 px-2 pt-1 text-[11px] font-medium text-mute" :style="'width:'+m.w+'px'" x-text="m.label"></div></template></div>
            <div class="relative h-[30px]"><template x-for="d in ganttHeader.days" :key="d.x"><div class="absolute top-0 text-center text-[10px] leading-[14px] text-mute" :class="{'font-medium': !d.we}" :style="'left:'+d.x+'px;width:'+dayW+'px'" x-show="zoom!=='month' || true"><span x-show="zoom!=='month'" x-text="d.wd"></span><br x-show="zoom!=='month'"><span x-text="d.label"></span></div></template></div>
          </div>
          <div class="relative">
            <div class="gantt-grid absolute inset-0" :style="'background-size:'+dayW+'px 100%'"></div>
            <div class="absolute bottom-0 top-0 z-10 w-px bg-red-500/70" :style="'left:'+todayX+'px'"></div>
            <div x-html="ganttArrows()"></div>
            <template x-for="r in ganttRows" :key="r.t.id">
              <div class="relative h-9 border-b border-line/60">
                <div data-bar class="gantt-bar group absolute top-1.5 flex h-6 cursor-grab items-center rounded-md px-2 text-[11px] font-medium text-white shadow-sm" :style="'left:'+barOf(r.t).x+'px;width:'+barOf(r.t).w+'px;background:'+statusOf(r.t.status_id).color+';opacity:'+(isDone(r.t)?.55:1)" @mousedown="ganttDown($event,r.t,'move')" @dblclick="VT.openTask(r.t.id)" :title="r.t.title+' ('+VT.fmtDate(r.t.start_date||r.t.due_date)+' – '+VT.fmtDate(r.t.due_date||r.t.start_date)+')'">
                  <span class="absolute inset-y-0 left-0 rounded-md bg-black/20" :style="'width:'+r.t.progress+'%'"></span><span class="relative truncate" x-show="barOf(r.t).w>70" x-text="r.t.title"></span>
                  <span class="absolute inset-y-0 right-0 w-2 cursor-ew-resize rounded-r-md bg-black/15 opacity-0 group-hover:opacity-100" @mousedown="ganttDown($event,r.t,'resize')"></span>
                </div>
              </div>
            </template>
          </div>
        </div>
      </div>
    </div></template>
    <div class="empty" x-show="!ganttRows.length"><i class="bx bx-bar-chart-alt"></i><p class="font-medium"><?= e(t('js.no_dates')) ?></p><p class="text-xs"><?= e(t('js.no_dates_hint')) ?></p></div>
  </div>

  <!-- STRUKTUR -->
  <div x-show="view==='structure' && !loading && !error" class="card scroll-y min-h-[300px] overflow-auto p-4"><template x-if="view==='structure'"><div @click="svgClick($event)" x-html="structureSvg() || '<p class=&quot;empty&quot;>'+VT.t('no_tasks')+'</p>'"></div></template></div>

  <!-- ABHÄNGIGKEITEN -->
  <div x-show="view==='deps' && !loading && !error" class="card scroll-y min-h-[300px] overflow-auto p-4"><template x-if="view==='deps'"><div @click="svgClick($event)"><div x-html="depsSvg() || '<div class=&quot;empty&quot;><i class=&quot;bx bx-git-merge&quot;></i><p class=&quot;font-medium&quot;>'+VT.t('no_deps')+'</p><p class=&quot;text-xs&quot;>'+VT.t('no_deps_hint')+'</p></div>'"></div></div></template></div>

  <!-- Kontextmenü -->
  <div x-show="menu.show" x-cloak class="menu fixed z-[75] max-h-[70vh] w-56 overflow-y-auto" :style="'left:'+menu.x+'px;top:'+menu.y+'px'" @click.stop role="menu">
    <template x-for="(it,i) in menu.items" :key="i">
      <div><div class="menu-sep" x-show="it.sep"></div><div class="menu-label" x-show="it.head" x-text="it.head"></div>
        <button type="button" x-show="it.label" class="menu-item" :class="{active: it.active, danger: it.danger}" role="menuitem" @click="menu.show=false;it.fn()"><span class="dot" x-show="it.color && !it.icon" :style="'background:'+it.color"></span><i class="bx" x-show="it.icon" :class="it.icon" :style="it.color?'color:'+it.color:''"></i><span class="avatar h-5 w-5 text-[9px]" x-show="it.user" :style="'background:'+(it.user||{}).color" x-html="VT.avatar(it.user)"></span><span class="flex-1 truncate" x-text="it.label"></span><i class="bx bx-check" x-show="it.active"></i></button></div>
    </template>
  </div>
</div>
