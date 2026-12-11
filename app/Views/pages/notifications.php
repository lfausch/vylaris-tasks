<div class="mx-auto max-w-[760px] px-4 py-6 sm:px-8" x-data="notificationsPage">
  <div class="mb-4 flex items-center justify-between"><h1 class="text-2xl"><?= e(t('nav.notifications')) ?></h1>
    <div class="flex items-center gap-2"><label class="flex items-center gap-1.5 text-xs text-mute"><input type="checkbox" class="check" x-model="unreadOnly" @change="load(true)"><?= e(t('js.unread_only')) ?></label><button type="button" class="btn btn-secondary btn-sm" @click="readAll()"><i class="bx bx-check-double"></i><?= e(t('js.mark_all_read')) ?></button></div></div>
  <div class="card divide-y divide-line overflow-hidden">
    <template x-for="n in items" :key="n.id"><a :href="VT.url((n.url||'notifications').replace(/^\//,''))" class="flex items-start gap-3 px-4 py-3 transition-colors hover:bg-sunken" :class="{'bg-primary/5': !n.read_at}" @click="markRead(n)">
      <span class="avatar mt-0.5 h-8 w-8 shrink-0 text-xs" :style="'background:'+(n.actor_color||'#64748b')" x-html="VT.avatar({name:n.actor_name||'System'})"></span>
      <div class="min-w-0 flex-1"><p class="text-[13px]" :class="{'font-medium': !n.read_at}" x-text="n.title"></p><p class="mt-0.5 text-xs text-mute" x-show="n.body" x-text="n.body"></p><p class="mt-1 text-xs text-mute" x-text="VT.relTime(n.created_at)"></p></div>
      <span class="dot mt-2" x-show="!n.read_at" style="background:rgb(var(--c-primary))"></span></a></template>
    <div class="empty" x-show="!items.length && !loading"><i class="bx bx-bell-off"></i><p><?= e(t('js.no_notifications')) ?></p></div>
  </div>
  <div class="mt-4 text-center" x-show="more"><button type="button" class="btn btn-secondary" @click="load(false)"><?= e(t('js.load_more')) ?></button></div>
</div>
