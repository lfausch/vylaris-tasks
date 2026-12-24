<?php /* Erwartet Alpine-Scope "chatPanel". $chatList (bool) zeigt die Kanalliste. */ ?>
<div class="flex h-full min-h-0 overflow-hidden rounded-xl border border-line bg-surface">
  <?php if (!empty($chatList)): ?>
  <aside class="hidden w-[250px] shrink-0 flex-col border-r border-line md:flex" :class="{'!flex absolute inset-y-0 left-0 z-20 bg-surface': listOpen}">
    <div class="px-4 py-3"><h2 class="text-base"><?= e(t('nav.chat')) ?></h2></div>
    <div tabindex="0" class="scroll-y min-h-0 flex-1 px-2 pb-3">
      <template x-for="grp in channelGroups" :key="grp.key">
        <div class="mb-3"><p class="section-title px-2 pb-1" x-text="grp.label"></p>
          <template x-for="c in grp.items" :key="c.id"><button type="button" class="nav-item w-full" :class="{active: ch && ch.id===c.id}" @click="openChannel(c)"><i class="bx" :class="icon(c)"></i><span class="truncate" x-text="c.name"></span><span class="nav-count" x-show="c.unread>0" x-text="c.unread"></span></button></template></div>
      </template>
    </div>
  </aside>
  <?php endif; ?>

  <section class="flex min-w-0 flex-1 flex-col">
    <header class="flex h-12 shrink-0 items-center gap-2 border-b border-line px-4">
      <?php if (!empty($chatList)): ?><button type="button" class="btn btn-ghost btn-icon btn-sm md:hidden" @click="listOpen=!listOpen" aria-label="<?= e(t('js.channels')) ?>"><i class="bx bx-menu"></i></button><?php endif; ?>
      <i class="bx text-lg text-mute" :class="icon(ch)"></i>
      <h2 class="min-w-0 flex-1 truncate text-[15px]" x-show="ch" x-text="ch ? ch.name : ''"></h2>
      <button type="button" class="btn btn-ghost btn-sm" x-show="isAi" x-cloak @click="clearAi()"><i class="bx bx-trash"></i><?= e(t('js.ai_clear')) ?></button>
      <span class="hidden items-center gap-1 text-xs text-mute sm:flex"><span class="dot bg-emerald-500"></span><span x-text="online.length+' '+VT.t('online')"></span></span>
      <div class="relative"><i class="bx bx-search pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-mute"></i><input type="search" class="input input-sm w-[130px] pl-8 sm:w-[190px]" x-model="searchQ" @input.debounce.300ms="doSearch()" placeholder="<?= e(t('js.search')) ?>" aria-label="<?= e(t('js.search_messages')) ?>"></div>
    </header>

    <div x-show="searchQ.trim().length>1" x-cloak class="scroll-y max-h-[40%] shrink-0 space-y-1 border-b border-line bg-sunken/50 p-3">
      <p class="text-xs text-mute" x-text="searchRes.length+' '+VT.t('results')"></p>
      <template x-for="m in searchRes" :key="m.id"><div class="rounded-lg bg-surface px-3 py-2"><p class="text-xs text-mute"><span class="font-medium text-ink" x-text="uname(m.user_id)"></span> · <span x-text="VT.relTime(m.created_at)"></span></p><div class="prose-vt" x-html="body(m)"></div></div></template>
    </div>

    <div tabindex="0" class="scroll-y min-h-0 flex-1 px-4 py-3" x-ref="scroller" @scroll.passive="onScroll()">
      <div class="py-2 text-center" x-show="hasMore"><button type="button" class="btn btn-ghost btn-sm" @click="loadOlder()"><?= e(t('js.load_older')) ?></button></div>
      <div x-show="loadingMsgs" class="space-y-3"><template x-for="i in 4"><div class="flex gap-3"><div class="skeleton h-9 w-9 !rounded-full"></div><div class="flex-1 space-y-2"><div class="skeleton h-3 w-1/4"></div><div class="skeleton h-4 w-2/3"></div></div></div></template></div>
      <template x-for="(m,i) in messages" :key="m.id">
        <div>
          <div class="my-3 flex items-center gap-3 text-xs text-mute" x-show="newDay(i)"><span class="h-px flex-1 bg-line"></span><span x-text="dayLabel(m.created_at)"></span><span class="h-px flex-1 bg-line"></span></div>
          <div class="msg group" :class="{'pt-0': grouped(i)}" :id="'m'+m.id">
            <button type="button" class="avatar mt-0.5 h-9 w-9 shrink-0 text-xs" :class="{'invisible': grouped(i)}" :style="'background:'+ucolor(m.user_id)" @click="showProfile(m.user_id)" x-html="avatarOf(m.user_id)" :aria-label="uname(m.user_id)"></button>
            <div class="min-w-0 flex-1">
              <div class="flex items-baseline gap-2" x-show="!grouped(i)"><button type="button" class="font-semibold hover:underline" @click="showProfile(m.user_id)" x-text="uname(m.user_id)"></button><span class="text-xs text-mute" x-text="timeOf(m.created_at)"></span><span class="text-xs text-mute" x-show="m.edited">(<?= e(t('js.edited')) ?>)</span></div>
              <template x-if="m.deleted"><p class="italic text-mute"><?= e(t('js.msg_deleted')) ?></p></template>
              <template x-if="!m.deleted && editing && editing.id===m.id"><div class="mt-1"><textarea class="textarea" rows="2" x-model="editing.body" @keydown.enter.prevent="!$event.shiftKey && saveEdit()" @keydown.escape="editing=null" x-init="$nextTick(()=>$el.focus())"></textarea><div class="mt-1 flex gap-2"><button class="btn btn-primary btn-xs" @click="saveEdit()"><?= e(t('js.save')) ?></button><button class="btn btn-ghost btn-xs" @click="editing=null"><?= e(t('js.cancel')) ?></button></div></div></template>
              <template x-if="!m.deleted && !(editing && editing.id===m.id)"><div>
                <div class="prose-vt whitespace-pre-wrap break-words" x-html="body(m)" @click="bodyClick($event)"></div>
                <div class="mt-2 space-y-1.5" x-show="m.ai_actions && m.ai_actions.length"><template x-for="a in (m.ai_actions||[])" :key="a.id"><div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-lg border px-3 py-2 text-xs" :class="a.status==='pending' ? 'border-amber-500/50 bg-amber-500/10' : 'border-line bg-sunken'">
                  <i class="bx text-base" :class="aiIcon(a)"></i><span class="min-w-0 flex-1 break-words font-medium" x-text="a.summary"></span><span class="text-mute" x-text="aiStatus(a)"></span><span class="text-red-600" x-show="a.error" x-text="a.error"></span>
                  <span class="flex gap-1.5" x-show="a.status==='pending'"><button type="button" class="btn btn-primary btn-xs" @click="aiAct(a,'confirm')"><i class="bx bx-check"></i><?= e(t('js.ai_confirm')) ?></button><button type="button" class="btn btn-secondary btn-xs" @click="aiAct(a,'reject')"><i class="bx bx-x"></i><?= e(t('js.ai_reject')) ?></button></span>
                  <button type="button" class="btn btn-ghost btn-xs" x-show="a.undoable" @click="aiAct(a,'undo')"><i class="bx bx-undo"></i><?= e(t('js.ai_undo')) ?></button></div></template></div>
                <div class="mt-1.5 flex flex-wrap gap-2" x-show="m.attachments.length"><template x-for="a in m.attachments" :key="a.id"><div><a :href="VT.url('files/'+a.id)" target="_blank" rel="noopener" x-show="a.image"><img :src="VT.url('files/'+a.id)" :alt="a.filename" class="max-h-48 max-w-[280px] rounded-lg border border-line object-cover" loading="lazy"></a><a :href="VT.url('files/'+a.id)" target="_blank" rel="noopener" x-show="!a.image" class="chip !h-8 !px-3"><i class="bx bx-file"></i><span x-text="a.filename"></span><span class="text-mute" x-text="VT.fmtSize(a.size)"></span></a></div></template></div>
                <button type="button" class="mt-1.5 flex items-center gap-2 rounded-lg border border-line bg-sunken px-2.5 py-1.5 text-xs hover:border-primary/40" x-show="m.task" @click="VT.openTask(m.task.id)"><i class="bx bx-check-circle text-primary-ink"></i><span class="font-medium" x-text="(m.task||{}).title"></span><span class="text-mute"><?= e(t('js.task_created_from')) ?></span></button>
                <div class="mt-1.5 flex flex-wrap items-center gap-1.5" x-show="m.reactions.length || m.reply_count"><template x-for="r in m.reactions" :key="r.key"><button type="button" class="react" :class="{mine: r.users.includes(VT.me.id)}" @click="react(m,r.key)" :title="r.users.map(uname).join(', ')"><i class="bx" :class="RE[r.key]"></i><span x-text="r.users.length"></span></button></template><button type="button" class="flex items-center gap-1 text-xs font-medium text-primary-ink hover:underline" x-show="m.reply_count && !m.parent_id" @click="openThread(m)"><i class="bx bx-message-rounded-detail"></i><span x-text="m.reply_count+' '+(m.reply_count===1?VT.t('reply'):VT.t('replies'))"></span></button></div>
                <p class="mt-1 text-[11px] text-mute" x-show="readersOf(m)" x-text="readersOf(m)"></p>
              </div></template>
            </div>
            <div class="msg-tools" x-show="!m.deleted" x-data="{r:false,mm:false}" @click.outside="r=false;mm=false">
              <div class="relative"><button type="button" class="btn btn-ghost btn-icon btn-xs" @click="r=!r;mm=false" aria-label="<?= e(t('js.react')) ?>"><i class="bx bx-smile"></i></button><div x-show="r" x-cloak class="menu absolute bottom-full right-0 z-20 mb-1 flex w-auto gap-0.5 !p-1"><template x-for="(ic,k) in RE" :key="k"><button type="button" class="btn btn-ghost btn-icon btn-sm" @click="react(m,k);r=false" :title="k"><i class="bx text-lg" :class="ic"></i></button></template></div></div>
              <button type="button" class="btn btn-ghost btn-icon btn-xs" x-show="!m.parent_id" @click="openThread(m)" aria-label="<?= e(t('js.reply')) ?>"><i class="bx bx-reply"></i></button>
              <div class="relative"><button type="button" class="btn btn-ghost btn-icon btn-xs" @click="mm=!mm;r=false" aria-label="<?= e(t('js.more')) ?>"><i class="bx bx-dots-horizontal-rounded"></i></button><div x-show="mm" x-cloak class="menu absolute right-0 top-full z-20 mt-1 w-56" @click="mm=false">
                <button type="button" class="menu-item" @click="toTask(m)"><i class="bx bx-task"></i><?= e(t('js.make_task')) ?></button>
                <button type="button" class="menu-item" @click="editing={id:m.id,body:m.body}" x-show="m.user_id===VT.me.id"><i class="bx bx-edit"></i><?= e(t('js.edit')) ?></button>
                <button type="button" class="menu-item danger" @click="del(m)" x-show="m.user_id===VT.me.id"><i class="bx bx-trash"></i><?= e(t('js.delete')) ?></button></div></div>
            </div>
          </div>
        </div>
      </template>
      <div class="empty" x-show="!messages.length && !loadingMsgs && !isAi"><i class="bx bx-message-square-dots"></i><p class="font-medium"><?= e(t('js.chat_empty')) ?></p><p class="text-xs"><?= e(t('js.chat_empty_hint')) ?></p></div>
      <div class="empty" x-show="!messages.length && !loadingMsgs && isAi"><i class="bx bx-bot"></i><p class="font-medium"><?= e(t('js.ai_empty')) ?></p><p class="max-w-md text-xs"><?= e(t('js.ai_empty_hint')) ?></p></div>
    </div>

    <div class="shrink-0 px-4 pb-3">
      <button type="button" class="mb-2 w-full rounded-lg bg-primary/10 px-3 py-1.5 text-center text-xs font-medium text-primary-ink" x-show="newBelow" @click="toBottom()"><i class="bx bx-down-arrow-alt"></i><?= e(t('js.new_messages')) ?></button>
      <div class="mb-2 flex flex-wrap gap-1.5" x-show="isAi && prompts.length && !draft"><template x-for="p in prompts" :key="p"><button type="button" class="chip hover:border-primary/50" :disabled="sending" :aria-busy="sending" @click="askPrompt(p)"><i class="bx bx-bolt-circle"></i><span x-text="p"></span></button></template></div>
      <p class="h-4 px-1 text-xs text-mute" x-text="typingText"></p>
      <div class="relative rounded-xl border border-line bg-surface p-2 focus-within:border-primary/50">
        <div x-show="mention.show" x-cloak class="menu absolute bottom-full left-2 z-20 mb-1 w-60"><template x-for="(u,i) in mention.items" :key="u.id"><button type="button" class="menu-item w-full" :class="{active:i===mention.sel}" @mousedown.prevent="pickMention(u)"><span class="avatar h-5 w-5 text-[9px]" :style="'background:'+u.color" x-html="avatarU(u)"></span><span class="truncate" x-text="u.name"></span></button></template></div>
        <div class="mb-1.5 flex flex-wrap gap-1.5" x-show="files.length"><template x-for="(f,i) in files" :key="i"><span class="chip"><i class="bx bx-file"></i><span class="max-w-[160px] truncate" x-text="f.name"></span><button type="button" @click="files.splice(i,1)" aria-label="<?= e(t('js.remove')) ?>"><i class="bx bx-x"></i></button></span></template></div>
        <textarea x-ref="input" rows="1" class="max-h-40 w-full resize-none bg-transparent px-1.5 py-1 outline-none placeholder:text-mute" x-model="draft" @input="onInput($event)" @keydown="onKeydown($event)" @paste="onPaste($event)" :placeholder="isAi ? <?= e(json_encode(t('js.ai_placeholder'), JSON_UNESCAPED_UNICODE)) ?> : <?= e(json_encode(t('js.message_placeholder'), JSON_UNESCAPED_UNICODE)) ?>" aria-label="<?= e(t('js.message_placeholder')) ?>" maxlength="4000"></textarea>
        <div class="flex items-center gap-1"><label class="btn btn-ghost btn-icon btn-sm cursor-pointer" title="<?= e(t('js.attach_file')) ?>"><i class="bx bx-paperclip text-lg"></i><input type="file" multiple class="sr-only" @change="addFiles($event.target.files);$event.target.value=''"></label>
          <button type="button" class="btn btn-ghost btn-icon btn-sm" title="<?= e(t('js.mention_person')) ?>" @click="insertAt('@')"><i class="bx bx-at text-lg"></i></button>
          <button type="button" class="btn btn-ghost btn-icon btn-sm" title="<?= e(t('js.link_task')) ?>" @click="linkTask()"><i class="bx bx-link text-lg"></i></button>
          <span class="ml-auto hidden text-[11px] text-mute sm:block"><?= e(t('js.enter_send')) ?></span>
          <button type="button" class="btn btn-primary btn-sm" :disabled="sending || (!draft.trim() && !files.length)" @click="send()"><i class="bx bx-send"></i><span class="hidden sm:inline"><?= e(t('js.send')) ?></span></button></div>
      </div>
    </div>
  </section>

  <!-- Thread -->
  <aside x-show="thread" x-cloak class="absolute inset-y-0 right-0 z-20 flex w-full max-w-[380px] flex-col border-l border-line bg-surface shadow-pop md:static md:z-0 md:shadow-none">
    <header class="flex h-12 shrink-0 items-center justify-between border-b border-line px-4"><h3 class="text-[15px]"><?= e(t('js.thread')) ?></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" @click="closeThread()" aria-label="<?= e(t('js.close')) ?>"><i class="bx bx-x text-lg"></i></button></header>
    <div tabindex="0" class="scroll-y min-h-0 flex-1 space-y-3 p-4" x-ref="threadScroll">
      <template x-for="m in threadMsgs" :key="m.id"><div class="flex gap-2.5"><span class="avatar h-8 w-8 shrink-0 text-xs" :style="'background:'+ucolor(m.user_id)" x-html="avatarOf(m.user_id)"></span><div class="min-w-0 flex-1"><div class="flex items-baseline gap-2"><span class="font-semibold" x-text="uname(m.user_id)"></span><span class="text-xs text-mute" x-text="VT.relTime(m.created_at)"></span></div><p class="italic text-mute" x-show="m.deleted"><?= e(t('js.msg_deleted')) ?></p><div class="prose-vt whitespace-pre-wrap break-words" x-show="!m.deleted" x-html="body(m)" @click="bodyClick($event)"></div>
        <div class="mt-1 flex gap-1.5" x-show="!m.deleted"><template x-for="r in m.reactions" :key="r.key"><button type="button" class="react" :class="{mine:r.users.includes(VT.me.id)}" @click="react(m,r.key)"><i class="bx" :class="RE[r.key]"></i><span x-text="r.users.length"></span></button></template><button type="button" class="text-xs text-mute hover:text-ink" @click="react(m,'like')"><i class="bx bx-like"></i></button><button type="button" class="text-xs text-mute hover:text-red-600" x-show="m.user_id===VT.me.id && m.parent_id" @click="del(m)"><?= e(t('js.delete')) ?></button></div></div></div></template>
    </div>
    <form class="shrink-0 border-t border-line p-3" @submit.prevent="sendReply()"><textarea class="textarea" rows="2" x-model="replyDraft" @keydown.enter="if(!$event.shiftKey){$event.preventDefault();sendReply()}" placeholder="<?= e(t('js.reply_placeholder')) ?>" maxlength="4000"></textarea><div class="mt-2 flex justify-end"><button class="btn btn-primary btn-sm" :disabled="!replyDraft.trim()"><i class="bx bx-send"></i><?= e(t('js.reply')) ?></button></div></form>
  </aside>

  <!-- Profil -->
  <div x-show="profile" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" @keydown.escape.window="profile=null">
    <div class="backdrop absolute inset-0" @click="profile=null"></div>
    <template x-if="profile"><div class="modal relative max-w-sm animate-pop-in" role="dialog" aria-modal="true"><div class="modal-body text-center"><span class="avatar mx-auto h-16 w-16 text-xl" :style="'background:'+profile.color" x-html="VT.avatar(profile)"></span><h2 class="mt-3 text-lg" x-text="profile.name"></h2><p class="text-mute" x-text="profile.job_title"></p><p class="mt-1 flex items-center justify-center gap-1.5 text-xs"><span class="dot" :class="profile.online?'bg-emerald-500':'bg-slate-400'"></span><span x-text="profile.online?VT.t('online_now'):(profile.last_seen?VT.t('last_seen')+' '+VT.relTime(profile.last_seen):VT.t('offline'))"></span></p>
      <a :href="'mailto:'+profile.email" class="mt-3 block text-primary-ink hover:underline" x-text="profile.email"></a><div class="mt-3 flex flex-wrap justify-center gap-1.5"><template x-for="w in profile.shared_workspaces" :key="w.id"><a :href="VT.url('w/'+w.id)" class="chip" x-text="w.name"></a></template></div></div><div class="modal-foot"><button class="btn btn-secondary" @click="profile=null"><?= e(t('js.close')) ?></button></div></div></template>
  </div>
</div>
