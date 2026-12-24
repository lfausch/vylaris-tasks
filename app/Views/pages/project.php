<div class="mx-auto flex h-full max-w-[1400px] flex-col px-4 pt-6 sm:px-8" x-data="projectPage({wid: <?= (int)$boot['wid'] ?>, pid: <?= (int)$boot['pid'] ?>, tab: <?= e(json_encode($boot['tab'] ?: 'tasks')) ?>})">
  <template x-if="p">
  <div class="flex min-h-0 flex-1 flex-col">
    <h1 class="sr-only" x-text="p.name"></h1>
    <header class="mb-4 flex flex-wrap items-center gap-3">
      <a :href="VT.url('w/'+wid)" class="btn btn-ghost btn-icon" aria-label="<?= e(t('js.back')) ?>"><i class="bx bx-arrow-back"></i></a>
      <span class="relative flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-xl text-white" :style="'background:'+p.color"><i class="bx" :class="'bx-'+(p.icon||'folder').replace(/^bx-/,'')"></i></span>
      <div class="min-w-0 flex-1">
        <input class="w-full bg-transparent text-2xl font-semibold tracking-tight outline-none" x-model="p.name" @change="save({name:p.name})" maxlength="160" aria-label="<?= e(t('js.name')) ?>">
        <p class="text-xs text-mute"><span x-text="stat.task_done+'/'+stat.task_total+' Aufgaben'"></span> · <span x-text="stat.progress+'%'"></span><span class="text-red-600" x-show="stat.task_overdue"> · <span x-text="stat.task_overdue+' überfällig'"></span></span></p>
      </div>
      <div class="flex items-center gap-2">
        <select class="select input-sm w-auto" :value="p.status" @change="save({status:$event.target.value})" aria-label="<?= e(t('js.status')) ?>"><template x-for="s in STATUS" :key="s[0]"><option :value="s[0]" :selected="p.status===s[0]" x-text="s[1]"></option></template></select>
        <div class="relative" x-data="{o:false}" @click.outside="o=false"><button type="button" class="btn btn-secondary btn-sm btn-icon" @click="o=!o" aria-label="<?= e(t('js.more')) ?>"><i class="bx bx-dots-horizontal-rounded text-lg"></i></button>
          <div x-show="o" x-cloak class="menu absolute right-0 top-full z-30 mt-1 w-56" @click="o=false"><button class="menu-item" @click="saveTemplate()"><i class="bx bx-copy-alt"></i><?= e(t('js.save_as_template')) ?></button><button class="menu-item" @click="tab='overview'"><i class="bx bx-cog"></i><?= e(t('js.project_settings')) ?></button><div class="menu-sep"></div><button class="menu-item danger" @click="remove()"><i class="bx bx-trash"></i><?= e(t('js.delete_project')) ?></button></div></div>
      </div>
    </header>
    <div class="tabs mb-4 shrink-0" role="tablist"><template x-for="tb in TABS" :key="tb[0]"><button type="button" class="tab" role="tab" :class="{active:tab===tb[0]}" :aria-selected="tab===tb[0]" @click="setTab(tb[0])"><i class="bx" :class="tb[2]"></i><span x-text="tb[1]"></span></button></template></div>

    <!-- Aufgaben -->
    <div x-show="tab==='tasks'" class="min-h-0 flex-1 overflow-y-auto pb-6" x-data="taskViews({scope:'project', id:pid, wid:wid, pid:pid})"><?php include __DIR__ . '/../partials/task_views.php'; ?></div>

    <!-- Übersicht -->
    <div x-show="tab==='overview'" x-cloak class="min-h-0 flex-1 overflow-y-auto pb-8">
      <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
          <section class="card card-pad"><h2 class="section-title mb-2"><?= e(t('js.description')) ?></h2>
            <div x-data="richEditor({placeholder: VT.t('project_desc_placeholder'), users: () => meta.members, minHeight: 120})" x-effect="set(p.description, 'p'+p.id)" @rich-change="descDraft=$event.detail" @rich-blur="saveDesc()"></div></section>
          <section class="card card-pad"><div class="mb-2 flex items-center justify-between"><h2 class="section-title"><?= e(t('js.milestones')) ?></h2><button type="button" class="btn btn-ghost btn-xs" @click="addMilestone()"><i class="bx bx-plus"></i><?= e(t('js.add')) ?></button></div>
            <template x-for="m in p.milestones" :key="m.id"><div class="group flex items-center gap-2 py-1.5"><input type="checkbox" class="check" :checked="m.done" @change="patchMs(m,{done:$event.target.checked})"><span class="flex-1 truncate" :class="{'line-through text-mute':m.done}" x-text="m.title"></span><input type="date" class="input input-sm w-[150px]" :value="m.due_date||''" @change="patchMs(m,{due_date:$event.target.value||null})"><button type="button" class="btn btn-ghost btn-icon btn-xs opacity-0 group-hover:opacity-100" @click="delMs(m)" aria-label="<?= e(t('js.delete')) ?>"><i class="bx bx-trash"></i></button></div></template>
            <p class="py-3 text-xs text-mute" x-show="!p.milestones.length"><?= e(t('js.no_milestones')) ?></p></section>
          <section class="card card-pad"><div class="mb-2 flex items-center justify-between"><h2 class="section-title"><?= e(t('js.goals')) ?> <span class="text-mute" x-show="p.goals.length" x-text="'· '+p.goals.filter(g=>g.done).length+'/'+p.goals.length"></span></h2><button type="button" class="btn btn-ghost btn-xs" @click="addGoal()"><i class="bx bx-plus"></i><?= e(t('js.add')) ?></button></div>
            <div class="progress mb-2" x-show="p.goals.length"><span :style="'width:'+(p.goals.length?Math.round(100*p.goals.filter(g=>g.done).length/p.goals.length):0)+'%'"></span></div>
            <template x-for="g in p.goals" :key="g.id"><div class="group flex items-center gap-2 py-1.5"><input type="checkbox" class="check" :checked="g.done" @change="patchGoal(g,{done:$event.target.checked})"><span class="flex-1" :class="{'line-through text-mute':g.done}" x-text="g.title"></span><button type="button" class="btn btn-ghost btn-icon btn-xs opacity-0 group-hover:opacity-100" @click="delGoal(g)" aria-label="<?= e(t('js.delete')) ?>"><i class="bx bx-trash"></i></button></div></template>
            <p class="py-3 text-xs text-mute" x-show="!p.goals.length"><?= e(t('js.no_goals')) ?></p></section>
          <section class="card card-pad"><h2 class="section-title mb-3"><?= e(t('js.activity')) ?></h2>
            <template x-for="a in activity" :key="a.id"><div class="flex items-baseline gap-2 py-1 text-[13px]"><span class="font-medium" x-text="a.user_name||'System'"></span><span class="text-mute" x-text="VT.describeActivity(a)"></span><button type="button" class="truncate font-medium hover:underline" x-show="a.task_id&&a.task_title" @click="VT.openTask(a.task_id)" x-text="a.task_title"></button><span class="ml-auto shrink-0 text-xs text-mute" x-text="VT.relTime(a.created_at)"></span></div></template>
            <p class="text-xs text-mute" x-show="!activity.length"><?= e(t('js.no_activity')) ?></p></section>
        </div>
        <div class="space-y-5">
          <section class="card card-pad"><h2 class="section-title mb-3"><?= e(t('js.details')) ?></h2>
            <div class="space-y-3">
              <div><label class="label"><?= e(t('js.priority')) ?></label><div class="seg w-full"><template x-for="pr in VT.PRIO" :key="pr.v"><button type="button" class="flex-1" :class="{active:p.priority===pr.v}" @click="save({priority:pr.v})" :title="pr.label"><i class="bx" :class="pr.icon" :style="p.priority===pr.v?'color:'+pr.color:''"></i></button></template></div></div>
              <div class="grid grid-cols-2 gap-2"><div><label class="label"><?= e(t('js.start')) ?></label><input type="date" class="input input-sm" :value="p.start_date||''" @change="save({start_date:$event.target.value||null})"></div><div><label class="label"><?= e(t('js.end')) ?></label><input type="date" class="input input-sm" :value="p.end_date||''" @change="save({end_date:$event.target.value||null})"></div></div>
              <div><label class="label"><?= e(t('js.owner')) ?></label><select class="select input-sm" @change="save({owner_id:$event.target.value?+$event.target.value:null})"><option value="" :selected="!p.owner_id">–</option><template x-for="m in meta.members" :key="m.id"><option :value="m.id" :selected="p.owner_id===m.id" x-text="m.name"></option></template></select></div>
              <div><label class="label"><?= e(t('js.color')) ?></label><div class="flex flex-wrap gap-2"><template x-for="c in COLORS" :key="c"><button type="button" class="h-6 w-6 rounded-full ring-offset-2 ring-offset-surface" :class="p.color===c?'ring-2 ring-primary':''" :style="'background:'+c" @click="save({color:c})" :aria-label="c"></button></template></div></div>
              <div><label class="label"><?= e(t('js.icon')) ?></label><div class="flex flex-wrap gap-1.5"><template x-for="i in ICONS" :key="i"><button type="button" class="btn btn-icon btn-xs" :class="p.icon===i?'btn-soft':'btn-secondary'" @click="save({icon:i})"><i class="bx" :class="'bx-'+i"></i></button></template></div></div>
              <div><label class="label"><?= e(t('js.labels')) ?></label><div class="flex flex-wrap gap-1.5"><template x-for="l in meta.labels" :key="l.id"><button type="button" class="chip" :class="p.label_ids.includes(l.id)?'':'opacity-40'" :style="VT.chipStyle(l.color)" @click="toggleLabel(l.id)" x-text="l.name"></button></template><span class="text-xs text-mute" x-show="!meta.labels.length"><?= e(t('js.no_labels')) ?></span></div></div>
            </div></section>
          <section class="card card-pad"><h2 class="section-title mb-3"><?= e(t('js.project_members')) ?></h2>
            <div class="space-y-1"><template x-for="m in meta.members" :key="m.id"><label class="flex cursor-pointer items-center gap-2 rounded-lg px-1.5 py-1 hover:bg-sunken"><input type="checkbox" class="check" :checked="p.member_ids.includes(m.id)" @change="toggleMember(m.id)"><span class="avatar h-6 w-6 text-[10px]" :style="'background:'+m.color" x-html="VT.avatar(m)"></span><span class="flex-1 truncate" x-text="m.name"></span><span class="dot" :class="m.online?'bg-emerald-500':'bg-slate-300'"></span></label></template></div></section>
        </div>
      </div>
    </div>

    <!-- Chat -->
    <div x-show="tab==='chat'" x-cloak class="relative min-h-0 flex-1 pb-6"><template x-if="chatLoaded"><div class="h-full" x-data="chatPanel({channel: p.channel_id})"><?php $chatList = false; include __DIR__ . '/../partials/chat_panel.php'; ?></div></template></div>

    <!-- Dateien & Kommentare -->
    <div x-show="tab==='files'" x-cloak class="min-h-0 flex-1 overflow-y-auto pb-8">
      <div class="grid gap-5 lg:grid-cols-2">
        <section class="card card-pad" @dragover.prevent @drop.prevent="upload($event.dataTransfer.files)"><div class="mb-3 flex items-center justify-between"><h2 class="section-title"><?= e(t('js.attachments')) ?></h2><label class="btn btn-secondary btn-sm cursor-pointer"><i class="bx bx-upload"></i><?= e(t('js.upload')) ?><input type="file" multiple class="sr-only" @change="upload($event.target.files);$event.target.value=''"></label></div>
          <template x-for="a in files" :key="a.id"><div class="group flex items-center gap-2 py-1.5"><i class="bx bx-file text-mute"></i><a :href="VT.url('files/'+a.id)" target="_blank" rel="noopener" class="flex-1 truncate hover:underline" x-text="a.filename"></a><span class="text-xs text-mute" x-text="VT.fmtSize(a.size)"></span><button type="button" class="btn btn-ghost btn-icon btn-xs opacity-0 group-hover:opacity-100" @click="delFile(a)" aria-label="<?= e(t('js.delete')) ?>"><i class="bx bx-trash"></i></button></div></template>
          <p class="py-4 text-center text-xs text-mute" x-show="!files.length"><?= e(t('js.drop_files')) ?></p></section>
        <section class="card card-pad"><h2 class="section-title mb-3"><?= e(t('js.comments')) ?></h2>
          <template x-for="c in comments" :key="c.id"><div class="mb-3 flex gap-2.5"><span class="avatar h-7 w-7 shrink-0 text-[10px]" :style="'background:'+c.user_color" x-html="VT.avatar({name:c.user_name,avatar:c.user_avatar})"></span><div class="min-w-0 flex-1"><div class="flex items-baseline gap-2"><span class="font-medium" x-text="c.user_name"></span><span class="text-xs text-mute" x-text="VT.relTime(c.created_at)"></span><button type="button" class="ml-auto text-xs text-mute hover:text-red-600" x-show="c.user_id===VT.me.id" @click="delComment(c)"><?= e(t('js.delete')) ?></button></div><div class="prose-vt" x-html="c.body"></div></div></div></template>
          <div x-data="richEditor({placeholder: VT.t('comment_placeholder'), users: () => meta.members, minHeight: 60, compact:true})" x-effect="set('', 'pc'+commentReset)" @rich-change="newComment=$event.detail"></div>
          <div class="mt-2 flex justify-end"><button type="button" class="btn btn-primary btn-sm" :disabled="!VT.hasText(newComment)" @click="sendComment()"><i class="bx bx-send"></i><?= e(t('js.send')) ?></button></div></section>
      </div>
    </div>
  </div>
  </template>
</div>
