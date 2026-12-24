<div class="mx-auto flex h-full max-w-[1600px] flex-col px-4 py-6 sm:px-8" x-data="teamPage(<?= (int)$wid ?>)">
  <div class="mb-4 flex flex-wrap items-center gap-2">
    <a href="<?= e(url('w/' . $wid)) ?>" class="btn btn-ghost btn-icon" aria-label="<?= e(t('js.back')) ?>"><i class="bx bx-arrow-back"></i></a>
    <h1 class="mr-auto text-2xl"><?= e($title) ?></h1>
    <select class="select input-sm w-auto" x-model="projectId" @change="load()" aria-label="<?= e(t('js.project')) ?>"><option value=""><?= e(t('js.team_all_projects')) ?></option><template x-for="p in projects" :key="p.id"><option :value="p.id" x-text="p.name"></option></template></select>
    <button type="button" class="btn btn-secondary btn-sm" @click="openSuggest(false)"><i class="bx bx-bulb"></i><?= e(t('js.team_suggest')) ?></button>
    <button type="button" class="btn btn-secondary btn-sm" @click="openSuggest(true)"><i class="bx bx-transfer-alt"></i><?= e(t('js.team_rebalance')) ?></button>
  </div>
  <p class="mb-4 max-w-3xl text-xs text-mute"><?= e(t('js.team_help')) ?></p>

  <div x-show="loading" class="grid grid-cols-3 gap-4"><div class="skeleton h-40"></div><div class="skeleton h-40"></div><div class="skeleton h-40"></div></div>

  <div class="flex min-h-0 flex-1 gap-3 overflow-x-auto pb-3" x-show="!loading" x-cloak>
    <template x-for="c in columns" :key="c.key">
      <section class="flex w-[290px] shrink-0 flex-col rounded-xl border border-line bg-sunken/60" :class="{'col-drop': over===c.key}"
        @dragover.prevent="over=c.key" @dragleave="over===c.key && (over=null)" @drop.prevent="drop(c)">
        <header class="border-b border-line px-3 py-3">
          <div class="flex items-center gap-2.5">
            <template x-if="c.user"><span class="avatar h-8 w-8" :style="'background:'+c.user.color" x-html="VT.avatar(c.user)"></span></template>
            <template x-if="!c.user"><span class="flex h-8 w-8 items-center justify-center rounded-full bg-mute/20 text-mute"><i class="bx bx-user-x text-lg"></i></span></template>
            <div class="min-w-0 flex-1"><div class="truncate text-[13px] font-semibold" x-text="c.label"></div><div class="truncate text-xs text-mute" x-text="c.sub"></div></div>
            <span class="badge" :class="levelClass(c.user && c.user.level)" x-show="c.user" x-text="c.user ? c.user.load_pct + ' %' : ''"></span>
          </div>
          <template x-if="c.user"><div class="mt-2.5">
            <div class="progress"><span :style="'width:'+Math.min(100,c.user.load_pct)+'%;background:'+levelColor(c.user.level)"></span></div>
            <div class="mt-1.5 flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] text-mute">
              <span x-text="VT.fmtHours(c.user.planned_minutes)+' / '+VT.fmtHours(c.user.capacity_minutes)+' h'"></span>
              <span x-show="c.user.overdue" class="text-red-600"><span x-text="c.user.overdue"></span> <?= e(t('js.team_overdue')) ?></span>
              <span x-show="c.user.absent_now" class="text-amber-600"><i class="bx bx-calendar-x align-middle"></i> <span x-text="c.user.absent_until ? VT.t('team_absent', {date: VT.fmtDate(c.user.absent_until)}) : ''"></span></span>
              <span x-show="!c.user.absent_now && c.user.absent_days" x-text="VT.t('team_absent_days', {n: c.user.absent_days})"></span>
              <span x-show="c.user.unestimated"><span x-text="c.user.unestimated"></span> <?= e(t('js.team_unestimated')) ?></span>
            </div>
          </div></template>
        </header>
        <div tabindex="0" class="scroll-y min-h-[120px] flex-1 space-y-2 p-2.5">
          <template x-for="t in c.tasks" :key="t.id">
            <article class="task-card" :class="{dragging: drag && drag.id===t.id}" draggable="true" @dragstart="drag=t; $event.dataTransfer.effectAllowed='move'; $event.dataTransfer.setData('text/plain', t.id)" @dragend="drag=null; over=null" @click="VT.openTask(t.id)">
              <div class="flex items-start gap-2"><i class="bx prio-flag mt-0.5" :class="PRIO[t.priority].icon" :style="'color:'+PRIO[t.priority].color" :title="PRIO[t.priority].label"></i><span class="min-w-0 flex-1 text-[13px] leading-snug" x-text="t.title"></span></div>
              <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px] text-mute">
                <span class="chip" x-text="projectName(t.project_id)"></span>
                <span x-show="t.due_date" :class="t.due_date && t.due_date < today ? 'text-red-600' : ''"><i class="bx bx-calendar align-middle"></i> <span x-text="t.due_date ? VT.fmtDate(t.due_date) : ''"></span></span>
                <span x-show="t.estimate_minutes"><i class="bx bx-time-five align-middle"></i> <span x-text="VT.fmtHours(t.estimate_minutes)+' h'"></span></span>
              </div>
            </article>
          </template>
          <p class="px-2 py-6 text-center text-xs text-mute" x-show="!c.tasks.length"><?= e(t('js.team_empty_col')) ?></p>
        </div>
      </section>
    </template>
  </div>

  <!-- Verteil-Vorschläge -->
  <div x-show="sug.open" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" @keydown.escape.window="sug.open=false">
    <div class="backdrop absolute inset-0" @click="sug.open=false"></div>
    <div class="modal relative max-w-3xl" role="dialog" aria-modal="true">
      <div class="modal-head"><h2 class="text-base" x-text="sug.rebalance ? '<?= e(t('js.team_rebalance')) ?>' : '<?= e(t('js.team_suggest')) ?>'"></h2><button type="button" class="btn btn-ghost btn-icon btn-sm" @click="sug.open=false" aria-label="<?= e(t('js.close')) ?>"><i class="bx bx-x"></i></button></div>
      <div class="modal-body max-h-[60vh] overflow-y-auto">
        <div x-show="sug.loading" class="skeleton h-24"></div>
        <p class="py-6 text-center text-mute" x-show="!sug.loading && !sug.items.length"><?= e(t('js.team_no_suggestions')) ?></p>
        <div x-show="!sug.loading && sug.items.length">
          <div class="mb-3 flex flex-wrap gap-2">
            <template x-for="l in sug.load" :key="l.id"><span class="chip" x-show="l.added || l.after_pct!==l.before_pct"><span x-text="l.name"></span>: <span x-text="l.before_pct"></span> % <i class="bx bx-right-arrow-alt"></i> <strong x-text="l.after_pct+' %'"></strong></span></template>
          </div>
          <ul class="divide-y divide-line rounded-lg border border-line">
            <template x-for="s in sug.items" :key="s.task_id">
              <li class="flex items-center gap-3 px-3 py-2.5 text-[13px]">
                <input type="checkbox" class="check" x-model="s.take" :aria-label="s.title">
                <div class="min-w-0 flex-1"><div class="truncate font-medium" x-text="s.title"></div><div class="truncate text-xs text-mute"><span x-text="s.project_name"></span><span x-show="s.from_id"> · <?= e(t('js.team_from')) ?> <span x-text="nameOf(s.from_id)"></span></span> · <span x-text="s.reason==='exp' ? '<?= e(t('js.team_reason_exp')) ?>' : '<?= e(t('js.team_reason_load')) ?>'"></span></div></div>
                <i class="bx bx-right-arrow-alt text-mute"></i>
                <select class="select input-sm w-40" x-model.number="s.assignee_id"><template x-for="u in members" :key="u.id"><option :value="u.id" x-text="u.name"></option></template></select>
              </li>
            </template>
          </ul>
        </div>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-secondary" @click="sug.open=false"><?= e(t('js.cancel')) ?></button><button type="button" class="btn btn-primary" :disabled="!sug.items.some((s)=>s.take)||sug.applying" @click="applySuggestions()"><i class="bx bx-check"></i><?= e(t('js.team_apply')) ?></button></div>
    </div>
  </div>
</div>
