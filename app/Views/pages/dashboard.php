<div class="mx-auto max-w-[1280px] px-4 py-6 sm:px-8" x-data="dashboard">
  <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div><p class="text-mute" x-text="today"></p><h1 class="text-2xl" x-text="greeting"></h1></div>
    <div class="flex flex-wrap gap-2">
      <button type="button" class="btn btn-primary" @click="quickTask()"><i class="bx bx-plus"></i><?= e(t('js.new_task')) ?></button>
      <a href="<?= e(url('my-tasks')) ?>" class="btn btn-secondary"><i class="bx bx-task"></i><?= e(t('nav.my_tasks')) ?></a>
      <a href="<?= e(url('chat')) ?>" class="btn btn-secondary"><i class="bx bx-message-square-dots"></i><?= e(t('nav.chat')) ?></a>
      <button type="button" class="btn btn-ghost" @click="customize=!customize" aria-label="<?= e(t('js.customize')) ?>" :aria-pressed="customize" :class="{'!bg-primary/10 !text-primary-ink':customize}"><i class="bx bx-customize"></i><span class="hidden sm:inline"><?= e(t('js.customize')) ?></span></button>
    </div>
  </div>

  <div x-show="customize" x-cloak class="card card-pad mb-5"><p class="mb-2 font-medium"><?= e(t('js.widgets')) ?></p><p class="mb-3 text-xs text-mute"><?= e(t('js.widgets_hint')) ?></p>
    <div class="flex flex-wrap gap-3"><template x-for="w in ALL" :key="w.k"><label class="flex items-center gap-2"><input type="checkbox" class="check" :checked="!hidden.includes(w.k)" @change="toggle(w.k)"><span x-text="w.label"></span></label></template></div>
    <button type="button" class="btn btn-ghost btn-sm mt-3" @click="resetLayout()"><?= e(t('js.reset')) ?></button></div>

  <div x-show="loading" class="grid gap-4 md:grid-cols-3"><template x-for="i in 3"><div class="skeleton h-40"></div></template></div>
  <div x-show="!loading && !data.hasWorkspaces" x-cloak class="card empty"><i class="bx bx-folder-plus"></i><p class="font-medium"><?= e(t('js.dash_empty_title')) ?></p><p class="text-xs"><?= e(t('js.dash_empty_text')) ?></p><button class="btn btn-primary mt-4" @click="$dispatch('new-ws')"><?= e(t('js.new_workspace')) ?></button></div>

  <div x-show="!loading && data.hasWorkspaces" x-cloak class="grid gap-4 lg:grid-cols-3">
    <template x-for="w in order" :key="w">
      <section class="card flex min-h-[120px] flex-col" :class="[def(w).span, {'ring-2 ring-primary/40': over===w}]" :draggable="customize" @dragstart="drag=w" @dragend="drag=null;over=null" @dragover.prevent="over=w" @drop.prevent="dropOn(w)" x-show="!hidden.includes(w)">
        <header class="flex items-center gap-2 border-b border-line px-4 py-3"><i class="bx text-lg text-mute" :class="def(w).icon"></i><h2 class="text-sm" x-text="def(w).label"></h2><span class="badge ml-1" x-show="count(w)!==null" x-text="count(w)"></span><i class="bx bx-grid-vertical ml-auto cursor-grab text-mute" x-show="customize"></i></header>
        <div class="min-h-0 flex-1 p-2">
          <template x-if="w==='stats'"><div class="grid grid-cols-2 gap-3 p-2 sm:grid-cols-4">
            <div><p class="text-2xl font-semibold" x-text="data.open"></p><p class="text-xs text-mute"><?= e(t('js.stat_open')) ?></p></div>
            <div><p class="text-2xl font-semibold" :class="{'text-red-600':data.overdue.length}" x-text="data.overdue.length"></p><p class="text-xs text-mute"><?= e(t('js.stat_overdue')) ?></p></div>
            <div><p class="text-2xl font-semibold" x-text="data.stats.done_total"></p><p class="text-xs text-mute"><?= e(t('js.stat_done')) ?></p></div>
            <div><p class="text-2xl font-semibold" x-text="VT.fmtMinutes(data.stats.minutes_week)"></p><p class="text-xs text-mute"><?= e(t('js.stat_time')) ?></p></div>
            <div class="col-span-2 sm:col-span-4"><p class="mb-2 text-xs text-mute"><?= e(t('js.stat_chart')) ?></p><div class="flex h-20 items-end gap-2"><template x-for="d in bars" :key="d.day"><div class="flex flex-1 flex-col items-center gap-1"><div class="w-full rounded-t-md bg-primary/80 transition-all" :style="'height:'+Math.max(4,d.h)+'%'" :title="d.n+' erledigt'"></div><span class="text-[10px] text-mute" x-text="d.label"></span></div></template></div></div>
          </div></template>
          <template x-if="['overdue','today','week'].includes(w)"><div>
            <template x-for="t in data[w]" :key="t.id"><button type="button" class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left hover:bg-sunken" @click="VT.openTask(t.id)"><i class="bx" :class="VT.prio(t.priority).icon" :style="'color:'+VT.prio(t.priority).color"></i><span class="min-w-0 flex-1 truncate" x-text="t.title"></span><span class="text-xs" :class="VT.dueClass(t,false)" x-text="VT.fmtDate(t.due_date)"></span></button></template>
            <p x-show="!data[w].length" class="px-3 py-6 text-center text-xs text-mute" x-text="emptyText(w)"></p></div></template>
          <template x-if="w==='projects'"><div class="grid min-w-0 gap-2 [grid-template-columns:repeat(auto-fill,minmax(min(100%,15rem),1fr))]">
            <template x-for="p in data.projects" :key="p.id"><a :href="VT.url('w/'+p.workspace_id+'/p/'+p.id)" class="block min-w-0 overflow-hidden rounded-xl border border-line p-3 transition-colors hover:border-primary/40 hover:bg-sunken"><div class="mb-2 flex items-start gap-2"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-white" :style="'background:'+p.color"><i class="bx" :class="'bx-'+p.icon.replace(/^bx-/,'')"></i></span><div class="min-w-0 flex-1"><p class="line-clamp-2 break-words font-medium leading-snug" :title="p.name" x-text="p.name"></p><p class="truncate text-xs text-mute" x-text="p.workspace_name"></p></div></div><div class="progress"><span :style="'width:'+p.progress+'%;background:'+p.color"></span></div><p class="mt-1.5 flex flex-wrap justify-between gap-x-2 text-xs text-mute"><span x-text="p.task_done+'/'+p.task_total+' erledigt'"></span><span class="text-red-600" x-show="p.task_overdue" x-text="p.task_overdue+' überfällig'"></span></p></a></template>
            <p x-show="!data.projects.length" class="col-span-full px-3 py-6 text-center text-xs text-mute"><?= e(t('js.no_projects')) ?></p></div></template>
          <template x-if="w==='activity'"><div>
            <template x-for="a in data.activities" :key="a.id"><div class="flex items-start gap-2.5 rounded-lg px-2.5 py-2"><span class="avatar mt-0.5 h-6 w-6 shrink-0 text-[10px]" :style="'background:'+a.user_color" x-html="VT.avatar({name:a.user_name})"></span><div class="min-w-0 flex-1 text-[13px]"><span class="font-medium" x-text="a.user_name||'System'"></span> <span class="text-mute" x-text="VT.describeActivity(a)"></span> <button type="button" class="font-medium hover:underline" x-show="a.task_id && a.task_title" @click="VT.openTask(a.task_id)" x-text="a.task_title"></button><span x-show="!a.task_id" class="font-medium" x-text="a.project_name||(a.data&&(a.data.name||a.data.title))||''"></span><p class="text-xs text-mute" x-text="VT.relTime(a.created_at)"></p></div></div></template>
            <p x-show="!data.activities.length" class="px-3 py-6 text-center text-xs text-mute"><?= e(t('js.no_activity')) ?></p></div></template>
          <template x-if="w==='notifications'"><div>
            <template x-for="n in notifs" :key="n.id"><a :href="VT.url(n.url||'notifications')" class="flex items-start gap-2.5 rounded-lg px-2.5 py-2 hover:bg-sunken" @click="markRead(n)"><span class="dot mt-1.5" :class="n.read_at?'opacity-0':''" style="background:rgb(var(--c-primary))"></span><div class="min-w-0 flex-1"><p class="truncate text-[13px]" x-text="n.title"></p><p class="text-xs text-mute" x-text="VT.relTime(n.created_at)"></p></div></a></template>
            <p x-show="!notifs.length" class="px-3 py-6 text-center text-xs text-mute"><?= e(t('js.no_notifications')) ?></p></div></template>
          <template x-if="w==='drafts'"><div class="p-2"><p class="text-[13px] text-mute" x-show="data.stats.drafts===0"><?= e(t('js.no_drafts')) ?></p><a href="<?= e(url('inbox')) ?>" x-show="data.stats.drafts>0" class="flex items-center gap-3 rounded-xl bg-primary/10 p-3 text-primary-ink hover:bg-primary/15"><i class="bx bx-bot text-2xl"></i><span><span class="block font-semibold" x-text="data.stats.drafts+' '+VT.t('drafts_waiting')"></span><span class="text-xs"><?= e(t('js.review_drafts')) ?></span></span></a></div></template>
        </div>
      </section>
    </template>
  </div>
</div>
