<div class="mx-auto max-w-[1400px] px-4 py-6 sm:px-8" x-data="absencesPage">
  <div class="mb-4 flex flex-wrap items-center gap-2">
    <h1 class="mr-auto text-2xl"><?= e(t('nav.absences')) ?></h1>
    <button type="button" class="btn btn-primary btn-sm" @click="openForm()"><i class="bx bx-calendar-plus"></i><?= e(t('js.abs_new')) ?></button>
  </div>
  <p class="mb-5 max-w-3xl text-xs text-mute"><?= e(t('js.abs_help')) ?></p>

  <section class="card mb-6 overflow-hidden">
    <div class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
      <h2 class="mr-auto text-sm"><?= e(t('js.abs_team')) ?></h2>
      <div class="flex items-center gap-1">
        <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="shift(-4)" aria-label="<?= e(t('js.abs_prev')) ?>"><i class="bx bx-chevron-left"></i></button>
        <button type="button" class="btn btn-secondary btn-sm" @click="shift(0)"><?= e(t('js.abs_today')) ?></button>
        <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="shift(4)" aria-label="<?= e(t('js.abs_next')) ?>"><i class="bx bx-chevron-right"></i></button>
      </div>
    </div>
    <div class="scroll-x overflow-x-auto" tabindex="0">
      <div x-show="loading" class="skeleton m-4 h-24"></div>
      <table class="w-full text-[11px]" x-show="!loading" x-cloak>
        <thead><tr class="border-b border-line text-mute">
          <th class="sticky left-0 z-10 w-[170px] min-w-[170px] bg-surface px-3 py-2 text-left font-medium"><?= e(t('js.abs_person')) ?></th>
          <template x-for="w in weeks" :key="w.start"><th class="border-l border-line px-1 py-2 text-left font-medium" :colspan="5" x-text="VT.t('abs_week', {n: w.n, date: VT.fmtDate(w.start)})"></th></template>
        </tr><tr class="border-b border-line text-mute">
          <th class="sticky left-0 z-10 bg-surface"><span class="sr-only"><?= e(t('js.abs_person')) ?></span></th>
          <template x-for="d in days" :key="d.ymd"><th class="min-w-[26px] px-0.5 py-1 text-center font-normal" :class="[d.mon ? 'border-l border-line' : '', d.today ? 'text-primary-ink font-semibold' : '']" x-text="d.label"></th></template>
        </tr></thead>
        <tbody>
          <template x-for="p in people" :key="p.id">
            <tr class="border-b border-line/70">
              <td class="sticky left-0 z-10 bg-surface px-3 py-1.5"><div class="flex items-center gap-2"><span class="avatar h-6 w-6" :style="'background:'+(p.color||'#64748b')" x-html="VT.avatar(p)"></span><span class="truncate text-[12px]" x-text="p.name"></span></div></td>
              <template x-for="d in days" :key="d.ymd">
                <td class="h-8 p-0.5" :class="d.mon ? 'border-l border-line' : ''">
                  <template x-if="cell(p.id, d.ymd)"><div class="flex h-full items-center justify-center rounded" :class="TYPES[cell(p.id, d.ymd).type].cls" :title="cellTitle(cell(p.id, d.ymd))"><i class="bx text-[13px]" :class="TYPES[cell(p.id, d.ymd).type].icon"></i></div></template>
                </td>
              </template>
            </tr>
          </template>
        </tbody>
      </table>
      <p class="px-4 py-6 text-center text-xs text-mute" x-show="!loading && !people.length"><?= e(t('js.abs_none_team')) ?></p>
    </div>
    <div class="flex flex-wrap gap-3 border-t border-line px-4 py-2 text-[11px] text-mute">
      <template x-for="(v,k) in TYPES" :key="k"><span class="inline-flex items-center gap-1"><span class="inline-flex h-4 w-4 items-center justify-center rounded" :class="v.cls"><i class="bx text-[11px]" :class="v.icon"></i></span><span x-text="v.label"></span></span></template>
    </div>
  </section>

  <section>
    <div class="mb-2 flex items-center gap-3"><h2 class="mr-auto text-sm"><?= e(t('js.abs_mine')) ?></h2><label class="flex items-center gap-1.5 text-xs text-mute"><input type="checkbox" class="check" x-model="showPast"><?= e(t('js.abs_past')) ?></label></div>
    <div class="card divide-y divide-line overflow-hidden">
      <template x-for="a in mine" :key="a.id">
        <div class="flex flex-wrap items-center gap-3 px-4 py-3">
          <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg" :class="TYPES[a.type].cls"><i class="bx text-base" :class="TYPES[a.type].icon"></i></span>
          <div class="min-w-0 flex-1">
            <div class="text-[13px] font-medium"><span x-text="TYPES[a.type].label"></span> <span class="font-normal text-mute" x-text="range(a)"></span><span class="font-normal text-mute" x-show="a.user_id !== me.id"> · <span x-text="a.user_name"></span></span></div>
            <div class="mt-0.5 text-xs text-mute"><span x-show="a.substitute_name"><?= e(t('js.abs_sub')) ?>: <span x-text="a.substitute_name"></span></span><span x-show="a.substitute_name && a.note"> · </span><span x-text="a.note"></span></div>
          </div>
          <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="openForm(a)" aria-label="<?= e(t('js.edit')) ?>"><i class="bx bx-edit"></i></button>
          <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="remove(a)" aria-label="<?= e(t('js.delete')) ?>"><i class="bx bx-trash"></i></button>
        </div>
      </template>
      <div class="empty" x-show="!mine.length && !loading"><i class="bx bx-calendar-x"></i><p><?= e(t('js.abs_none_mine')) ?></p></div>
    </div>
  </section>

  <div x-show="form" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-4" @keydown.escape.window="form=null">
    <div class="backdrop absolute inset-0" @click="form=null"></div>
    <template x-if="form"><form class="modal relative max-w-lg" role="dialog" aria-modal="true" @submit.prevent="save()">
      <div class="modal-head"><h2 class="text-base" x-text="form.id ? VT.t('abs_edit') : VT.t('abs_new')"></h2></div>
      <div class="modal-body space-y-3">
        <div x-show="me.is_admin && !form.id"><label class="label"><?= e(t('js.abs_person')) ?></label><select class="select" x-model.number="form.user_id"><template x-for="u in users" :key="u.id"><option :value="u.id" x-text="u.name"></option></template></select></div>
        <div><label class="label"><?= e(t('js.abs_type')) ?></label><div class="seg"><template x-for="(v,k) in TYPES" :key="k"><button type="button" :class="{active: form.type===k}" @click="form.type=k"><i class="bx" :class="v.icon"></i><span x-text="v.label"></span></button></template></div></div>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="label"><?= e(t('js.abs_from')) ?></label><input type="date" class="input" x-model="form.start_date" @change="if (form.end_date < form.start_date) form.end_date = form.start_date" required></div>
          <div><label class="label"><?= e(t('js.abs_to')) ?></label><input type="date" class="input" x-model="form.end_date" :min="form.start_date" required></div>
        </div>
        <div><label class="label"><?= e(t('js.abs_sub')) ?></label><select class="select" x-model.number="form.substitute_id"><option value="0"><?= e(t('js.abs_no_sub')) ?></option><template x-for="u in users.filter(x => x.id !== form.user_id)" :key="u.id"><option :value="u.id" x-text="u.name"></option></template></select></div>
        <div><label class="label"><?= e(t('js.abs_note')) ?></label><textarea class="textarea" rows="2" maxlength="500" x-model="form.note"></textarea></div>
        <p class="text-xs text-mute"><?= e(t('js.abs_privacy')) ?></p>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" @click="form=null"><?= e(t('js.cancel')) ?></button><button type="submit" class="btn btn-primary" :disabled="busy" :aria-busy="busy"><?= e(t('js.save')) ?></button></div>
    </form></template>
  </div>
</div>
