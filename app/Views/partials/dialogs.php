<!-- Hinweise (Toasts): Statusmeldungen höflich, Fehler als Alert vorgelesen; Hover pausiert den Ablauf -->
<div class="pointer-events-none fixed inset-x-3 bottom-3 z-[90] flex flex-col items-end gap-2 sm:inset-x-auto sm:bottom-4 sm:right-4 sm:w-[360px]" x-data>
  <template x-for="t in $store.ui.toasts" :key="t.id">
    <div class="toast pointer-events-auto relative flex w-full animate-pop-in items-start gap-2.5 overflow-hidden rounded-xl border bg-surface px-3.5 py-3 shadow-pop" :class="{'border-red-500/40 text-red-600': t.type==='error', 'border-amber-500/40 text-amber-600': t.type==='warn', 'border-sky-500/40 text-sky-600': t.type==='info', 'border-line text-emerald-600': t.type==='ok' || t.type==='loading'}" :role="t.type==='error' || t.type==='warn' ? 'alert' : 'status'" @mouseenter="$store.ui.hold(t)" @mouseleave="$store.ui.release(t)" @focusin="$store.ui.hold(t)" @focusout="$store.ui.release(t)">
      <i class="bx mt-0.5 text-lg" :class="{'bx-error-circle': t.type==='error', 'bx-error': t.type==='warn', 'bx-info-circle': t.type==='info', 'bx-check-circle': t.type==='ok', 'bx-loader-alt animate-spin': t.type==='loading'}" aria-hidden="true"></i>
      <p class="min-w-0 flex-1 break-words text-[13px] text-ink" x-text="t.text"></p>
      <button type="button" class="btn btn-soft btn-xs shrink-0" x-show="t.action" @click="$store.ui.act(t)" x-text="t.action && t.action.label"></button>
      <button type="button" class="shrink-0 text-mute hover:text-ink" @click="$store.ui.dismiss(t.id)" :aria-label="VT.t('close')"><i class="bx bx-x" aria-hidden="true"></i></button>
      <template x-if="t.ms"><template x-for="k in [t.run]" :key="k"><span class="toast-bar" :style="'--toast-ms:'+t.ms+'ms'" aria-hidden="true"></span></template></template>
    </div>
  </template>
</div>

<!-- Bestätigen / Eingabe -->
<div x-data x-show="$store.ui.dlg" x-cloak class="fixed inset-0 z-[80] flex items-center justify-center p-4" @keydown.escape.window="$store.ui.answer(false)">
  <div class="backdrop absolute inset-0" @click="$store.ui.answer(false)"></div>
  <template x-if="$store.ui.dlg">
    <form class="modal relative max-w-md animate-pop-in" role="dialog" aria-modal="true" @submit.prevent="$store.ui.answer(true)">
      <div class="modal-body">
        <h2 class="text-base" x-text="$store.ui.dlg.title"></h2>
        <p class="mt-1.5 text-mute" x-show="$store.ui.dlg.text" x-text="$store.ui.dlg.text"></p>
        <template x-if="$store.ui.dlg.input"><input class="input mt-3" x-model="$store.ui.dlg.value" :placeholder="$store.ui.dlg.placeholder||''" x-init="$nextTick(()=>$el.focus())" maxlength="200"></template>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-secondary" @click="$store.ui.answer(false)" x-text="VT.t('cancel')"></button>
        <button class="btn" :class="$store.ui.dlg.danger ? 'btn-danger' : 'btn-primary'" x-text="$store.ui.dlg.ok || VT.t('ok')"></button>
      </div>
    </form>
  </template>
</div>
