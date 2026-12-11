<!-- Hinweise (Toasts) -->
<div class="pointer-events-none fixed bottom-4 right-4 z-[90] flex w-[min(92vw,360px)] flex-col gap-2" aria-live="polite" x-data>
  <template x-for="t in $store.ui.toasts" :key="t.id">
    <div class="pointer-events-auto flex animate-pop-in items-start gap-2.5 rounded-xl border bg-surface px-3.5 py-3 shadow-pop" :class="t.type==='error' ? 'border-red-500/40' : 'border-line'" role="status">
      <i class="bx mt-0.5 text-lg" :class="t.type==='error' ? 'bx-error-circle text-red-500' : 'bx-check-circle text-emerald-500'"></i>
      <p class="flex-1 text-[13px]" x-text="t.text"></p>
      <button type="button" class="text-mute hover:text-ink" @click="$store.ui.dismiss(t.id)" :aria-label="VT.t('close')"><i class="bx bx-x"></i></button>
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
