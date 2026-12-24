<?php use VT\Core\{Branding, Lang}; $title = $title ?? ''; ?>
<!DOCTYPE html>
<html lang="de">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body x-data="shell" x-on:keydown.window="onKey($event)" class="h-screen overflow-hidden">
<script>window.VT_BOOT = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>; window.VT_T = <?= json_encode(Lang::prefix('js.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>

<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded-lg focus:bg-surface focus:px-3 focus:py-2"><?= e(t('js.skip_to_content')) ?></a>

<div id="vt-topbar" class="topbar" aria-hidden="true"><span></span></div>
<div x-data x-show="$store.net && $store.net.offline" x-cloak class="fixed inset-x-0 top-0 z-[95] flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-amber-100 px-4 py-2 text-center text-[13px] text-amber-950" role="alert">
  <i class="bx bx-wifi-off text-lg" aria-hidden="true"></i><span><strong class="font-semibold"><?= e(t('js.offline_title')) ?>.</strong> <?= e(t('js.offline_text')) ?></span>
  <button type="button" class="btn btn-xs border-amber-900/30 bg-white/70 text-amber-950 hover:bg-white" @click="VTUX.retry()" :aria-busy="$store.net.checking"><i class="bx bx-refresh" aria-hidden="true"></i><?= e(t('js.retry_now')) ?></button>
</div>

<div class="flex h-full">
  <!-- Seitenleiste -->
  <div x-show="sidebar" x-cloak class="fixed inset-0 z-30 bg-black/40 lg:hidden" @click="sidebar=false"></div>
  <aside data-side class="fixed inset-y-0 left-0 z-40 flex w-[260px] -translate-x-full flex-col border-r border-line bg-surface transition-[transform,width] duration-200 lg:static lg:w-[260px] lg:translate-x-0" :class="{'translate-x-0': sidebar}" aria-label="<?= e(t('js.main_nav')) ?>">
    <div class="flex h-14 shrink-0 items-center gap-2.5 px-4">
      <?php $logo = Branding::fileUrl('brand_logo'); $logoDark = Branding::fileUrl('brand_logo_dark'); ?>
      <?php if ($logo): ?>
        <img src="<?= e($logo) ?>" alt="<?= e(Branding::name()) ?>" class="max-h-8 max-w-[170px] object-contain <?= $logoDark ? 'dark:hidden' : '' ?>">
        <?php if ($logoDark): ?><img src="<?= e($logoDark) ?>" alt="<?= e(Branding::name()) ?>" class="hidden max-h-8 max-w-[170px] object-contain dark:block"><?php endif; ?>
      <?php else: ?>
        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-primary-strong text-lg text-white"><i class="bx bx-check-double"></i></span>
        <span class="side-hide truncate text-[15px] font-semibold tracking-tight"><?= e(Branding::name()) ?></span>
      <?php endif; ?>
      <button type="button" data-side-toggle class="btn btn-ghost btn-icon btn-sm ml-auto hidden lg:inline-flex" aria-pressed="false" aria-label="<?= e(t('js.side_collapse')) ?>" @click="VTUX.toggleSide()"><i class="bx bx-chevrons-left text-lg" aria-hidden="true"></i></button>
    </div>
    <div class="side-hide px-3 pb-2">
      <button type="button" class="flex h-9 w-full items-center gap-2 rounded-lg border border-line bg-sunken px-3 text-left text-[13px] text-mute transition-colors hover:border-primary/40" @click="palette.open()">
        <i class="bx bx-search text-base"></i><span class="flex-1"><?= e(t('js.search_placeholder')) ?></span><span class="kbd">Strg K</span>
      </button>
    </div>
    <nav tabindex="0" class="scroll-y flex-1 space-y-0.5 px-3 pb-3">
      <a href="<?= e(url('')) ?>" class="nav-item <?= ($nav ?? '') === 'dashboard' ? 'active' : '' ?>"><i class="bx bx-home-alt-2"></i><?= e(t('nav.dashboard')) ?></a>
      <a href="<?= e(url('my-tasks')) ?>" class="nav-item <?= ($nav ?? '') === 'mytasks' ? 'active' : '' ?>"><i class="bx bx-task"></i><?= e(t('nav.my_tasks')) ?></a>
      <a href="<?= e(url('chat')) ?>" class="nav-item <?= ($nav ?? '') === 'chat' ? 'active' : '' ?>"><i class="bx bx-message-square-dots"></i><?= e(t('nav.chat')) ?><span class="nav-count" x-show="unreadChat>0" x-cloak x-text="unreadChat"></span></a>
      <?php if (\VT\Services\AssistantService::enabled()): ?><a href="<?= e(url('assistant')) ?>" class="nav-item <?= ($nav ?? '') === 'assistant' ? 'active' : '' ?>"><i class="bx bx-bot"></i><?= e(\VT\Services\AssistantService::name()) ?></a><?php endif; ?>
      <a href="<?= e(url('notifications')) ?>" class="nav-item <?= ($nav ?? '') === 'notifications' ? 'active' : '' ?>"><i class="bx bx-bell"></i><?= e(t('nav.notifications')) ?><span class="nav-count" x-show="unreadNotif>0" x-cloak x-text="unreadNotif"></span></a>
      <a href="<?= e(url('absences')) ?>" class="nav-item <?= ($nav ?? '') === 'absences' ? 'active' : '' ?>"><i class="bx bx-calendar-x"></i><?= e(t('nav.absences')) ?></a>
      <a href="<?= e(url('inbox')) ?>" class="nav-item <?= ($nav ?? '') === 'inbox' ? 'active' : '' ?>"><i class="bx bx-envelope"></i><?= e(t('nav.inbox')) ?></a>

      <div class="side-hide flex items-center justify-between px-2.5 pb-1 pt-5">
        <span class="section-title"><?= e(t('js.workspaces')) ?></span>
        <button type="button" class="btn btn-ghost btn-icon btn-xs" title="<?= e(t('js.new_workspace')) ?>" aria-label="<?= e(t('js.new_workspace')) ?>" @click="newWorkspace()"><i class="bx bx-plus text-base"></i></button>
      </div>
      <template x-for="w in workspaces" :key="w.id">
        <div>
          <a :href="VT.url('w/'+w.id)" class="nav-item" :class="{active: nav==='ws'+w.id}">
            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md text-[11px] font-semibold text-white" :style="'background:'+w.color" x-text="VT.initials(w.name).slice(0,1)"></span>
            <span class="truncate" x-text="w.name"></span>
          </a>
        </div>
      </template>
      <p x-show="!workspaces.length" class="side-hide px-2.5 text-xs text-mute"><?= e(t('js.no_workspaces')) ?></p>
    </nav>
    <div class="shrink-0 border-t border-line p-3">
      <div class="relative" x-data="{open:false}" @keydown.escape="open=false" @click.outside="open=false">
        <button type="button" class="flex w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left transition-colors hover:bg-sunken" @click="open=!open" aria-haspopup="menu" :aria-expanded="open">
          <span class="avatar h-8 w-8" :style="'background:'+me.color" x-html="VT.avatar(me)"></span>
          <span class="side-hide min-w-0 flex-1"><span class="block truncate text-[13px] font-medium" x-text="me.name"></span><span class="block truncate text-xs text-mute" x-text="me.job_title||me.email"></span></span>
          <i class="side-hide bx bx-chevron-up text-mute"></i>
        </button>
        <div x-show="open" x-cloak x-transition.opacity class="menu absolute bottom-full left-0 mb-2 w-full" role="menu">
          <a href="<?= e(url('settings')) ?>" class="menu-item" role="menuitem"><i class="bx bx-cog"></i><?= e(t('nav.settings')) ?></a>
          <button type="button" class="menu-item" role="menuitem" @click="toggleTheme()"><i class="bx" :class="dark?'bx-sun':'bx-moon'"></i><span x-text="dark ? VT.t('light_mode') : VT.t('dark_mode')"></span></button>
          <button type="button" class="menu-item" role="menuitem" @click="showKeys=true;open=false"><i class="bx bx-command"></i><?= e(t('js.shortcuts')) ?></button>
          <div class="menu-sep"></div>
          <form method="post" action="<?= e(url('logout')) ?>"><input type="hidden" name="_csrf" value="<?= e(\VT\Core\Auth::csrf()) ?>"><button class="menu-item danger w-full" role="menuitem"><i class="bx bx-log-out"></i><?= e(t('js.logout')) ?></button></form>
        </div>
      </div>
      <?php if (Branding::get('brand_footer') !== ''): ?><p class="side-hide mt-2 px-2 text-[11px] leading-4 text-mute"><?= e(Branding::get('brand_footer')) ?></p><?php endif; ?>
    </div>
  </aside>

  <!-- Hauptbereich -->
  <div class="relative flex min-w-0 flex-1 flex-col">
    <header class="flex h-14 shrink-0 items-center gap-2 border-b border-line bg-surface/80 px-3 backdrop-blur lg:hidden">
      <button type="button" class="btn btn-ghost btn-icon" @click="sidebar=true" aria-label="<?= e(t('js.open_menu')) ?>"><i class="bx bx-menu text-xl"></i></button>
      <span class="flex-1 truncate font-semibold"><?= e($title) ?></span>
      <button type="button" class="btn btn-ghost btn-icon" @click="palette.open()" aria-label="<?= e(t('js.search_placeholder')) ?>"><i class="bx bx-search text-xl"></i></button>
    </header>
    <main id="main" class="min-h-0 flex-1 overflow-y-auto" tabindex="-1"><?= $content ?></main>
    <div x-data="{show:false, el:null}" x-init="el=document.getElementById('main'); el.addEventListener('scroll', () => { show = el.scrollTop > 700 }, {passive:true})" class="pointer-events-none absolute bottom-4 left-1/2 z-20 -translate-x-1/2" x-show="show" x-cloak x-transition.opacity>
      <button type="button" class="btn btn-secondary btn-sm pointer-events-auto shadow-pop" @click="el.scrollTo({top:0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'})"><i class="bx bx-up-arrow-alt text-base" aria-hidden="true"></i><?= e(t('js.back_to_top')) ?></button>
    </div>
  </div>
</div>

<!-- Befehlspalette -->
<div x-show="palette.show" x-cloak class="fixed inset-0 z-[70] flex items-start justify-center px-4 pt-[12vh]" @keydown.escape.window="palette.close()">
  <div class="backdrop absolute inset-0" @click="palette.close()"></div>
  <div class="menu relative w-full max-w-xl animate-pop-in !p-0" role="dialog" aria-modal="true" aria-label="<?= e(t('js.search_placeholder')) ?>">
    <div class="flex items-center gap-2 border-b border-line px-4"><i class="bx bx-search text-lg text-mute"></i>
      <input x-ref="paletteInput" x-model="palette.q" @input.debounce.200ms="palette.search()" @keydown.arrow-down.prevent="palette.move(1)" @keydown.arrow-up.prevent="palette.move(-1)" @keydown.enter.prevent="palette.go()" class="h-12 flex-1 bg-transparent outline-none placeholder:text-mute" placeholder="<?= e(t('js.palette_placeholder')) ?>" autocomplete="off"></div>
    <div tabindex="0" class="scroll-y max-h-[50vh] p-2">
      <template x-for="(it,i) in palette.items" :key="it.key">
        <button type="button" class="menu-item w-full" :class="{active: i===palette.sel}" @mouseenter="palette.sel=i" @click="palette.sel=i;palette.go()"><i class="bx" :class="it.icon"></i><span class="flex-1 truncate" x-text="it.label"></span><span class="text-xs text-mute" x-text="it.hint"></span></button>
      </template>
      <p x-show="!palette.items.length" class="px-3 py-6 text-center text-mute"><?= e(t('js.nothing_found')) ?></p>
    </div>
  </div>
</div>

<!-- Tastenkürzel -->
<div x-show="showKeys" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" @keydown.escape.window="showKeys=false">
  <div class="backdrop absolute inset-0" @click="showKeys=false"></div>
  <div class="modal relative animate-pop-in" role="dialog" aria-modal="true"><div class="modal-head"><h2 class="text-base"><?= e(t('js.shortcuts')) ?></h2><button class="btn btn-ghost btn-icon btn-sm" @click="showKeys=false" aria-label="<?= e(t('js.close')) ?>"><i class="bx bx-x text-lg"></i></button></div>
    <div class="modal-body space-y-2">
      <?php foreach (['Strg K' => 'js.sc_palette', 'N' => 'js.sc_new_task', 'G D' => 'js.sc_go_dashboard', 'G T' => 'js.sc_go_tasks', 'G C' => 'js.sc_go_chat', '/' => 'js.sc_search', 'Esc' => 'js.sc_close', '?' => 'js.sc_help'] as $k => $l): ?>
        <div class="flex items-center justify-between"><span><?= e(t($l)) ?></span><span class="kbd"><?= e($k) ?></span></div>
      <?php endforeach; ?>
    </div></div>
</div>

<!-- Aufgaben-Detail (global) -->
<?php include __DIR__ . '/../partials/task_drawer.php'; ?>

<!-- Dialoge & Hinweise -->
<?php include __DIR__ . '/../partials/dialogs.php'; ?>

<script src="<?= e(asset('js/core.js')) ?>"></script>
<script src="<?= e(asset('js/editor.js')) ?>"></script>
<script src="<?= e(asset('js/tasks.js')) ?>"></script>
<script src="<?= e(asset('js/views.js')) ?>"></script>
<script src="<?= e(asset('js/chat.js')) ?>"></script>
<script src="<?= e(asset('js/pages.js')) ?>"></script>
<script src="<?= e(asset('js/ux.js')) ?>"></script>
<script defer src="<?= e(asset('vendor/alpine.min.js')) ?>"></script>
</body></html>
