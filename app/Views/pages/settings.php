<div class="mx-auto max-w-[980px] px-4 py-6 sm:px-8" x-data="settingsPage(<?= e(json_encode($boot['tab'] ?? 'profile')) ?>, <?= e(json_encode((bool)($boot['is_admin'] ?? false))) ?>)">
  <h1 class="mb-5 text-2xl"><?= e(t('nav.settings')) ?></h1>
  <div class="flex flex-col gap-6 md:flex-row">
    <nav class="flex shrink-0 gap-1 overflow-x-auto md:w-[200px] md:flex-col" aria-label="<?= e(t('nav.settings')) ?>">
      <template x-for="s in sections" :key="s.k"><button type="button" class="nav-item shrink-0 whitespace-nowrap" :class="{active:tab===s.k}" @click="go(s.k)"><i class="bx" :class="s.icon"></i><span x-text="s.label"></span></button></template>
    </nav>
    <div class="min-w-0 flex-1">
      <!-- Profil -->
      <section x-show="tab==='profile'" class="card card-pad space-y-4">
        <h2 class="text-base"><?= e(t('js.profile')) ?></h2>
        <div class="flex items-center gap-4"><span class="avatar h-16 w-16 text-xl" :style="'background:'+me.color" x-html="VT.avatar(me)"></span><div class="flex gap-2"><label class="btn btn-secondary btn-sm cursor-pointer"><i class="bx bx-upload"></i><?= e(t('js.upload_avatar')) ?><input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="uploadAvatar($event.target.files[0]);$event.target.value=''"></label></div></div>
        <div class="grid gap-3 sm:grid-cols-2"><div><label class="label"><?= e(t('js.name')) ?></label><input class="input" x-model="profile.name" maxlength="120"></div><div><label class="label"><?= e(t('js.job_title')) ?></label><input class="input" x-model="profile.job_title" maxlength="120"></div><div><label class="label"><?= e(t('js.capacity_hours')) ?></label><input type="number" min="4" max="80" class="input" x-model.number="profile.capacity_hours"><p class="hint"><?= e(t('js.capacity_hint')) ?></p></div><div><label class="label"><?= e(t('js.email')) ?></label><input class="input" :value="me.email" disabled></div>
          <div><label class="label"><?= e(t('js.appearance')) ?></label><select class="select" x-model="profile.theme"><option value="default"><?= e(t('js.theme_default')) ?></option><option value="light"><?= e(t('js.theme_light')) ?></option><option value="dark"><?= e(t('js.theme_dark')) ?></option><option value="system"><?= e(t('js.theme_system')) ?></option></select></div>
          <div><span class="label" id="lbl-avatar-color"><?= e(t('js.avatar_color')) ?></span><div class="flex flex-wrap gap-2" role="group" aria-labelledby="lbl-avatar-color"><template x-for="c in COLORS" :key="c"><button type="button" class="h-7 w-7 rounded-full ring-offset-2 ring-offset-surface" :class="profile.color===c?'ring-2 ring-primary':''" :style="'background:'+c" @click="profile.color=c" :aria-label="c"></button></template></div></div></div>
        <div class="border-t border-line pt-4 space-y-3"><div class="flex items-center justify-between"><label class="flex items-center gap-2"><input type="checkbox" class="check" x-model="profile.email_notifications"><?= e(t('js.email_notifications')) ?></label><button type="button" class="btn btn-primary" @click="saveProfile()"><?= e(t('js.save')) ?></button></div><div x-show="profile.email_notifications"><label class="label"><?= e(t('js.email_mode')) ?></label><select class="select" x-model="profile.email_mode"><option value="bundle"><?= e(t('js.email_mode_bundle')) ?></option><option value="daily"><?= e(t('js.email_mode_daily')) ?></option></select><p class="hint mt-1"><?= e(t('js.email_mode_hint')) ?></p></div></div>
      </section>

      <!-- Einladungen -->
      <section x-show="tab==='invites'" x-cloak class="card card-pad space-y-4">
        <h2 class="text-base"><?= e(t('js.invitations')) ?></h2><p class="text-mute"><?= e(t('js.invitations_text')) ?></p>
        <form class="flex flex-wrap gap-2" @submit.prevent="invite()"><input type="email" class="input min-w-[200px] flex-1" x-model="inv.email" placeholder="name@firma.ch" required><select class="select w-auto" x-model="inv.workspace_id"><option value=""><?= e(t('js.no_workspace')) ?></option><template x-for="w in VT.boot.workspaces" :key="w.id"><option :value="w.id" x-text="w.name"></option></template></select><button class="btn btn-primary"><i class="bx bx-send"></i><?= e(t('js.send_invite')) ?></button></form>
        <div class="divide-y divide-line"><template x-for="i in invites" :key="i.id"><div class="flex items-center gap-3 py-2"><i class="bx bx-envelope text-mute"></i><div class="min-w-0 flex-1"><p class="truncate" x-text="i.email"></p><p class="text-xs text-mute" x-text="VT.t('valid_until')+' '+VT.fmtDateTime(i.expires_at)+(i.workspace_name?' · '+i.workspace_name:'')"></p></div><button class="btn btn-ghost btn-sm" @click="revokeInvite(i)"><?= e(t('js.revoke')) ?></button></div></template><p class="py-3 text-xs text-mute" x-show="!invites.length"><?= e(t('js.no_invitations')) ?></p></div>
      </section>

      <!-- API-Schlüssel -->
      <section x-show="tab==='api'" x-cloak class="space-y-4">
        <div class="card card-pad space-y-4"><h2 class="text-base"><?= e(t('js.api_keys')) ?></h2><p class="text-mute"><?= e(t('js.api_text')) ?></p>
          <div class="rounded-lg bg-sunken px-3 py-2 text-xs"><span class="text-mute"><?= e(t('js.api_base')) ?></span> <code class="font-mono" x-text="location.origin+VT.url('api/v1')"></code> · <a :href="VT.url('api-docs')" target="_blank" class="text-primary-ink hover:underline"><?= e(t('js.api_docs')) ?></a></div>
          <form class="flex gap-2" @submit.prevent="createKey()"><input class="input" x-model="newKey" placeholder="<?= e(t('js.key_name')) ?>" required maxlength="80"><button class="btn btn-primary"><i class="bx bx-key"></i><?= e(t('js.create_key')) ?></button></form>
          <div class="rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-3" x-show="createdKey" x-cloak><p class="mb-1 text-xs font-medium"><?= e(t('js.key_once')) ?></p><div class="flex items-center gap-2"><code class="min-w-0 flex-1 break-all font-mono text-xs" x-text="createdKey"></code><button class="btn btn-secondary btn-sm" @click="VT.copy(createdKey).then(()=>VT.toast(VT.t('copied')))"><i class="bx bx-copy"></i></button></div></div>
          <div class="divide-y divide-line"><template x-for="k in keys" :key="k.id"><div class="flex flex-wrap items-center gap-3 py-2.5"><i class="bx bx-key text-mute"></i><div class="min-w-0 flex-1"><p class="truncate font-medium" :class="{'line-through text-mute':k.revoked_at}" x-text="k.name"></p><p class="text-xs text-mute"><code x-text="k.prefix+'…'"></code> · <span x-text="k.last_used_at?VT.t('last_used')+' '+VT.relTime(k.last_used_at):VT.t('never_used')"></span></p></div><button class="btn btn-ghost btn-sm" @click="showLog(k)"><i class="bx bx-list-ul"></i><?= e(t('js.log')) ?></button><button class="btn btn-ghost btn-sm text-red-600" x-show="!k.revoked_at" @click="revokeKey(k)"><?= e(t('js.revoke')) ?></button><span class="badge" x-show="k.revoked_at"><?= e(t('js.revoked')) ?></span></div></template><p class="py-3 text-xs text-mute" x-show="!keys.length"><?= e(t('js.no_keys')) ?></p></div></div>
        <div class="card card-pad" x-show="log" x-cloak><div class="mb-2 flex items-center justify-between"><h3 class="text-sm" x-text="VT.t('log_for')+' '+(log||{}).name"></h3><button class="btn btn-ghost btn-xs" @click="log=null"><?= e(t('js.close')) ?></button></div><div class="max-h-64 overflow-auto" tabindex="0"><template x-for="l in logRows" :key="l.id"><div class="flex gap-3 py-1 font-mono text-xs"><span class="w-32 shrink-0 text-mute" x-text="l.created_at"></span><span class="w-12 shrink-0 font-semibold" x-text="l.method"></span><span class="min-w-0 flex-1 truncate" x-text="l.path"></span><span class="w-10 shrink-0" :class="l.status>=400?'text-red-600':'text-emerald-600'" x-text="l.status"></span></div></template><p class="text-xs text-mute" x-show="!logRows.length"><?= e(t('js.no_log')) ?></p></div></div>
      </section>

      <section x-show="tab==='memory'" x-cloak class="space-y-4">
        <div class="card card-pad space-y-3"><h2 class="text-base"><?= e(t('js.mem_title')) ?></h2><p class="text-mute"><?= e(t('js.mem_intro')) ?></p>
          <h3 class="text-sm font-semibold"><?= e(t('js.mem_notes')) ?></h3>
          <p class="text-xs text-mute" x-show="!mem.length"><?= e(t('js.mem_empty')) ?></p>
          <div class="divide-y divide-line"><template x-for="m in mem" :key="m.id"><div class="flex items-start gap-3 py-2"><i class="bx bx-brain mt-0.5 text-mute"></i><p class="min-w-0 flex-1 break-words" x-text="m.body"></p><button class="btn btn-ghost btn-icon btn-sm" @click="delMem(m)" aria-label="<?= e(t('js.delete')) ?>"><i class="bx bx-trash"></i></button></div></template></div>
          <form class="flex gap-2" @submit.prevent="addMem()"><input class="input flex-1" maxlength="600" x-model="newMem" placeholder="<?= e(t('js.mem_add')) ?>"><button class="btn btn-primary" type="submit"><i class="bx bx-plus"></i><?= e(t('js.add')) ?></button></form>
        </div>
        <div class="card card-pad space-y-3"><h2 class="text-base"><?= e(t('js.rem_title')) ?></h2>
          <p class="text-xs text-mute" x-show="!rem.length"><?= e(t('js.rem_empty')) ?></p>
          <div class="divide-y divide-line"><template x-for="r in rem" :key="r.id"><div class="flex items-start gap-3 py-2"><i class="bx bx-bell mt-0.5 text-mute"></i><div class="min-w-0 flex-1"><p class="break-words" x-text="r.text"></p><p class="text-xs text-mute"><span x-text="r.remind_at"></span> · <span x-text="repeatLabel(r.repeat)"></span><span x-show="r.instruction"> · <?= e(t('js.rem_with_job')) ?></span></p></div><button class="btn btn-ghost btn-icon btn-sm" @click="delRem(r)" aria-label="<?= e(t('js.delete')) ?>"><i class="bx bx-trash"></i></button></div></template></div>
          <form class="grid gap-3 border-t border-line pt-3 sm:grid-cols-2" @submit.prevent="addRem()">
            <div><label class="label"><?= e(t('js.rem_when')) ?></label><input type="datetime-local" class="input" x-model="newRem.remind_at" required></div>
            <div><label class="label"><?= e(t('js.rem_repeat')) ?></label><select class="input" x-model="newRem.repeat"><template x-for="k in ['none','daily','weekdays','weekly','monthly']" :key="k"><option :value="k" x-text="repeatLabel(k)"></option></template></select></div>
            <div class="sm:col-span-2"><label class="label"><?= e(t('js.rem_text')) ?></label><input class="input" maxlength="600" x-model="newRem.text"></div>
            <div class="sm:col-span-2"><label class="label"><?= e(t('js.rem_instruction')) ?></label><textarea class="input" rows="2" maxlength="1500" x-model="newRem.instruction"></textarea></div>
            <div class="sm:col-span-2 flex justify-end"><button class="btn btn-primary" type="submit"><i class="bx bx-plus"></i><?= e(t('js.rem_add')) ?></button></div>
          </form>
        </div>
      </section>

      <?php if (!empty($boot['is_admin'])): ?>
      <!-- Branding -->
      <section x-show="tab==='branding'" x-cloak class="card card-pad space-y-4">
        <h2 class="text-base"><?= e(t('js.branding')) ?></h2>
        <template x-if="adm"><div class="space-y-4">
          <div class="grid gap-3 sm:grid-cols-2"><div><label class="label"><?= e(t('js.product_name')) ?></label><input class="input" x-model="adm.branding.brand_name" maxlength="120"></div>
            <div><label class="label"><?= e(t('js.default_theme')) ?></label><select class="select" x-model="adm.branding.brand_theme"><option value="light"><?= e(t('js.theme_light')) ?></option><option value="dark"><?= e(t('js.theme_dark')) ?></option><option value="system"><?= e(t('js.theme_system')) ?></option></select></div>
            <template x-for="c in [['brand_primary','js.color_primary'],['brand_secondary','js.color_secondary'],['brand_accent','js.color_accent'],['brand_bg_light','js.color_bg_light'],['brand_bg_dark','js.color_bg_dark']]" :key="c[0]"><div><label class="label" x-text="VT.t(c[1].slice(3))"></label><div class="flex gap-2"><input type="color" class="h-9 w-12 cursor-pointer rounded-lg border border-line bg-transparent p-1" x-model="adm.branding[c[0]]"><input class="input font-mono" x-model="adm.branding[c[0]]" maxlength="7" :aria-label="VT.t(c[1])"></div></div></template>
            <div><label class="label"><?= e(t('js.radius')) ?></label><select class="select" x-model="adm.branding.brand_radius"><option value="sm">Klein</option><option value="md">Mittel</option><option value="lg">Gross</option><option value="xl">Sehr gross</option></select></div>
            <div class="sm:col-span-2"><label class="label"><?= e(t('js.footer_text')) ?></label><input class="input" x-model="adm.branding.brand_footer" maxlength="300"></div>
            <div><label class="label"><?= e(t('js.mail_sender')) ?></label><input class="input" x-model="adm.branding.brand_mail_sender" maxlength="300"></div><div><label class="label"><?= e(t('js.mail_footer')) ?></label><input class="input" x-model="adm.branding.brand_mail_footer" maxlength="300"></div></div>
          <div class="grid gap-3 sm:grid-cols-2"><template x-for="u in [['logo','js.logo','logo_url'],['logo_dark','js.logo_dark','logo_dark_url'],['login_logo','js.login_logo','login_logo_url'],['favicon','js.favicon','favicon_url']]" :key="u[0]"><div class="rounded-xl border border-line p-3"><p class="label" x-text="VT.t(u[1].slice(3))"></p><div class="mb-2 flex h-14 items-center justify-center rounded-lg bg-sunken"><img x-show="adm.branding[u[2]]" :src="adm.branding[u[2]]" class="max-h-12 max-w-full object-contain" alt=""><span class="text-xs text-mute" x-show="!adm.branding[u[2]]"><?= e(t('js.not_set')) ?></span></div><div class="flex gap-2"><label class="btn btn-secondary btn-xs cursor-pointer"><i class="bx bx-upload"></i><?= e(t('js.upload')) ?><input type="file" accept="image/png,image/jpeg,image/webp,image/gif,.ico" class="sr-only" @change="brandUpload(u[0],$event.target.files[0]);$event.target.value=''"></label><button class="btn btn-ghost btn-xs" x-show="adm.branding[u[2]]" @click="brandRemove(u[0])"><?= e(t('js.remove')) ?></button></div></div></template></div>
          <div class="flex justify-end border-t border-line pt-4"><button class="btn btn-primary" @click="saveAdmin('branding')"><?= e(t('js.save')) ?></button></div></div></template>
      </section>
      <!-- Allgemein / SMTP / KI -->
      <section x-show="tab==='smtp'" x-cloak class="card card-pad space-y-4"><h2 class="text-base"><?= e(t('js.smtp')) ?></h2>
        <template x-if="adm"><div class="space-y-4"><div class="grid gap-3 sm:grid-cols-2"><div><label class="label"><?= e(t('js.smtp_host')) ?></label><input class="input" x-model="adm.smtp.host" placeholder="smtp.example.com"></div><div class="grid grid-cols-2 gap-3"><div><label class="label"><?= e(t('js.port')) ?></label><input type="number" class="input" x-model.number="adm.smtp.port"></div><div><label class="label"><?= e(t('js.encryption')) ?></label><select class="select" x-model="adm.smtp.enc"><option value="tls">STARTTLS</option><option value="ssl">SSL/TLS</option><option value="none"><?= e(t('js.none')) ?></option></select></div></div>
          <div><label class="label"><?= e(t('js.username')) ?></label><input class="input" x-model="adm.smtp.user" autocomplete="off"></div><div><label class="label"><?= e(t('js.password')) ?></label><input type="password" class="input" x-model="adm.smtp.pass" autocomplete="new-password" :placeholder="adm.smtp.has_pass?VT.t('keep_password'):''"></div><div><label class="label"><?= e(t('js.from_address')) ?></label><input type="email" class="input" x-model="adm.smtp.from"></div><div><label class="label"><?= e(t('js.from_name')) ?></label><input class="input" x-model="adm.smtp.from_name"></div></div>
          <p class="text-xs" :class="smtpMsg.ok?'text-emerald-600':'text-red-600'" x-show="smtpMsg.text" x-text="smtpMsg.text"></p>
          <pre class="max-h-40 overflow-auto rounded-lg bg-sunken p-3 text-xs" x-show="smtpMsg.log" x-text="smtpMsg.log"></pre>
          <div class="flex justify-between border-t border-line pt-4"><button class="btn btn-secondary" @click="smtpTest()" :disabled="busy" :aria-busy="busy"><i class="bx bx-mail-send"></i><?= e(t('js.send_test_mail')) ?></button><button class="btn btn-primary" @click="saveAdmin('smtp')"><?= e(t('js.save')) ?></button></div></div></template></section>
      <section x-show="tab==='ai'" x-cloak class="card card-pad space-y-4"><h2 class="text-base"><?= e(t('js.ai')) ?></h2>
        <template x-if="adm"><div class="space-y-4"><p class="text-mute"><?= e(t('js.ai_text')) ?></p><label class="flex items-center gap-2"><input type="checkbox" class="check" x-model="adm.ai.enabled"><?= e(t('js.ai_enabled')) ?></label>
          <div class="grid gap-3 sm:grid-cols-2"><div class="sm:col-span-2"><label class="label"><?= e(t('js.ai_endpoint')) ?></label><input class="input font-mono" x-model="adm.ai.endpoint" placeholder="https://api.openai.com/v1"></div><div><label class="label"><?= e(t('js.ai_model')) ?></label><input class="input" x-model="adm.ai.model" placeholder="gpt-4o-mini"></div><div><label class="label"><?= e(t('js.ai_key')) ?></label><input type="password" class="input" x-model="adm.ai.key" autocomplete="new-password" :placeholder="adm.ai.has_key?VT.t('keep_password'):''"></div></div>
          <div class="space-y-3 border-t border-line pt-4">
            <div><h3 class="font-semibold"><?= e(t('js.ai_models_title')) ?></h3><p class="hint"><?= e(t('js.ai_models_hint')) ?></p></div>
            <template x-for="(m, i) in adm.ai.models" :key="m.id">
              <div class="rounded-xl border border-line p-3 space-y-2">
                <div class="grid gap-2 sm:grid-cols-2">
                  <div><label class="label"><?= e(t('js.ai_model_name')) ?></label><input class="input" x-model="m.name" maxlength="60" placeholder="Schnell und günstig"></div>
                  <div><label class="label"><?= e(t('js.ai_model')) ?></label><input class="input" x-model="m.model" maxlength="120" placeholder="gpt-4o-mini"></div>
                  <div><label class="label"><?= e(t('js.ai_model_endpoint')) ?></label><input class="input font-mono" x-model="m.endpoint" placeholder="<?= e(t('js.ai_model_same')) ?>"></div>
                  <div><label class="label"><?= e(t('js.ai_key')) ?></label><input type="password" class="input" x-model="m.key" autocomplete="new-password" :disabled="!m.endpoint" :placeholder="m.has_key ? VT.t('keep_password') : (m.endpoint ? '' : VT.t('ai_model_same'))"></div>
                </div>
                <div class="flex justify-end gap-2"><button type="button" class="btn btn-secondary" @click="testModel(m)" :disabled="busy || !m.model"><i class="bx bx-bot"></i><?= e(t('js.test_connection')) ?></button><button type="button" class="btn btn-secondary" @click="removeModel(i)" :aria-label="VT.t('delete')"><i class="bx bx-trash"></i></button></div>
              </div>
            </template>
            <button type="button" class="btn btn-secondary" @click="addModel()" x-show="adm.ai.models.length < 12"><i class="bx bx-plus"></i><?= e(t('js.ai_model_add')) ?></button>
            <div x-show="adm.ai.models.length" class="grid gap-3 sm:grid-cols-2">
              <template x-for="pu in [['assistant', VT.t('ai_pu_assistant')], ['listen', VT.t('ai_pu_listen')], ['mail', VT.t('ai_pu_mail')], ['handover', VT.t('ai_pu_handover')]]" :key="pu[0]">
                <div><label class="label" x-text="pu[1]"></label><select class="select" x-model="adm.ai.purposes[pu[0]]"><option value=""><?= e(t('js.ai_pu_default')) ?></option><template x-for="m in adm.ai.models" :key="m.id"><option :value="m.id" x-text="m.name || m.model"></option></template></select></div>
              </template>
            </div>
          </div>
          <p class="text-xs" :class="aiMsg.ok?'text-emerald-600':'text-red-600'" x-show="aiMsg.text" x-text="aiMsg.text"></p>
          <div class="flex justify-between border-t border-line pt-4"><button class="btn btn-secondary" @click="aiTest()" :disabled="busy" :aria-busy="busy"><i class="bx bx-bot"></i><?= e(t('js.test_connection')) ?></button><button class="btn btn-primary" @click="saveAdmin('ai')"><?= e(t('js.save')) ?></button></div>
          <div class="space-y-4 border-t border-line pt-5"><h3 class="flex items-center gap-2 text-base"><i class="bx bx-bot"></i><?= e(t('js.ai_title')) ?></h3><p class="text-mute"><?= e(t('js.ai_text_assistant')) ?></p>
            <label class="flex items-center gap-2"><input type="checkbox" class="check" x-model="adm.assistant.enabled"><?= e(t('js.ai_enable_assistant')) ?></label>
            <div><label class="flex items-center gap-2"><input type="checkbox" class="check" x-model="adm.assistant.listen"><?= e(t('js.ai_listen')) ?></label><p class="mt-1 text-xs text-mute"><?= e(t('js.ai_listen_hint')) ?></p></div>
            <div class="grid gap-3 sm:grid-cols-2"><div><label class="label"><?= e(t('js.ai_name')) ?></label><input class="input" x-model="adm.assistant.name" maxlength="40" placeholder="Andrea"></div>
              <div><label class="label"><?= e(t('js.ai_gender')) ?></label><select class="select" x-model="adm.assistant.gender"><option value="m"><?= e(t('js.ai_gender_m')) ?></option><option value="f"><?= e(t('js.ai_gender_f')) ?></option><option value="d"><?= e(t('js.ai_gender_d')) ?></option></select></div>
              <p class="text-xs text-mute sm:col-span-2"><?= e(t('js.ai_persona_hint')) ?></p>
              <div><label class="label"><?= e(t('js.ai_mode')) ?></label><select class="select" x-model="adm.assistant.mode"><option value="direct"><?= e(t('js.ai_mode_direct')) ?></option><option value="confirm"><?= e(t('js.ai_mode_confirm')) ?></option></select></div></div>
            <div><label class="label"><?= e(t('js.ai_instructions')) ?></label><textarea class="textarea" rows="3" maxlength="2000" x-model="adm.assistant.instructions"></textarea><p class="mt-1 text-xs text-mute"><?= e(t('js.ai_instructions_hint')) ?></p></div>
            <div class="flex justify-end"><button class="btn btn-primary" @click="saveAdmin('assistant')"><?= e(t('js.save')) ?></button></div></div></div></template></section>
      <section x-show="tab==='cron'" x-cloak class="card card-pad space-y-4"><h2 class="text-base"><?= e(t('js.cron')) ?></h2>
        <template x-if="adm"><div class="space-y-4"><p class="text-mute"><?= e(t('js.cron_text')) ?></p>
          <div><label class="label"><?= e(t('js.cron_url_all')) ?></label><div class="flex gap-2"><input class="input font-mono text-xs" readonly :value="adm.cron.base+'all?key='+adm.cron.secret" @focus="$el.select()"><button class="btn btn-secondary btn-icon" @click="VT.copy(adm.cron.base+'all?key='+adm.cron.secret).then(()=>VT.toast(VT.t('copied')))" aria-label="<?= e(t('js.copy')) ?>"><i class="bx bx-copy"></i></button></div><p class="hint mt-1"><?= e(t('js.cron_hint')) ?></p></div>
          <div class="divide-y divide-line rounded-xl border border-line"><template x-for="j in adm.cron.jobs" :key="j.job"><div class="flex items-center gap-3 px-3 py-2"><code class="w-24 shrink-0 text-xs" x-text="j.job"></code><span class="min-w-0 flex-1 truncate text-xs text-mute" x-text="j.description"></span><span class="shrink-0 text-xs" x-text="j.last_run_at?VT.relTime(j.last_run_at):VT.t('never')"></span></div></template></div>
          <label class="flex items-center gap-2"><input type="checkbox" class="check" x-model="adm.system.lazy_cron" @change="saveAdmin('system')"><?= e(t('js.lazy_cron')) ?></label>
          <div class="border-t border-line pt-4"><button class="btn btn-secondary btn-sm" @click="rotateCron()"><i class="bx bx-refresh"></i><?= e(t('js.rotate_secret')) ?></button></div></div></template></section>
      <section x-show="tab==='users'" x-cloak class="card card-pad"><h2 class="mb-3 text-base"><?= e(t('js.users')) ?></h2>
        <div class="divide-y divide-line"><template x-for="u in users" :key="u.id"><div class="flex flex-wrap items-center gap-3 py-2.5"><div class="min-w-0 flex-1"><p class="truncate font-medium" :class="{'text-mute line-through':!u.active}" x-text="u.name"></p><p class="truncate text-xs text-mute" x-text="u.email+' · '+(u.last_seen?VT.t('last_seen')+' '+VT.relTime(u.last_seen):VT.t('never_logged_in'))"></p></div><span class="badge" x-show="u.is_admin"><?= e(t('js.admin')) ?></span><template x-if="u.id!==me.id"><div class="flex gap-1"><button class="btn btn-ghost btn-xs" @click="userSet(u,{is_admin:!u.is_admin})" x-text="u.is_admin?VT.t('remove_admin'):VT.t('make_admin')"></button><button class="btn btn-ghost btn-xs" :class="u.active?'text-red-600':''" @click="userSet(u,{active:!u.active})" x-text="u.active?VT.t('deactivate'):VT.t('activate')"></button></div></template></div></template></div></section>
      <section x-show="tab==='audit'" x-cloak class="card card-pad"><h2 class="mb-3 text-base"><?= e(t('js.audit')) ?></h2><div class="max-h-[60vh] overflow-auto"><template x-for="a in audit" :key="a.id"><div class="flex gap-3 border-b border-line/60 py-1.5 text-xs"><span class="w-32 shrink-0 text-mute" x-text="a.created_at"></span><span class="w-28 shrink-0 truncate font-medium" x-text="a.user_name||'–'"></span><span class="w-36 shrink-0 font-mono" x-text="a.action"></span><span class="min-w-0 flex-1 truncate text-mute" x-text="(a.target||'')+' '+(a.ip||'')"></span></div></template></div></section>
      <section x-show="tab==='update'" x-cloak class="card card-pad space-y-4"><h2 class="text-base"><?= e(t('js.updates')) ?></h2>
        <template x-if="upd"><div class="space-y-4">
          <div class="max-w-md"><label class="label" for="upd-channel"><?= e(t('js.update_channel')) ?></label><select id="upd-channel" class="select" :value="upd.channel" @change="setChannel($event.target.value)" :disabled="busy"><option value="stable"><?= e(t('js.channel_stable')) ?></option><option value="beta"><?= e(t('js.channel_beta')) ?></option></select><p class="mt-1 text-xs text-mute" x-text="upd.channel==='beta'?VT.t('channel_beta_hint'):VT.t('channel_stable_hint')"></p><p class="mt-1 text-xs text-amber-600" x-show="upd.channel==='stable' && /-beta\./.test(upd.current)"><i class="bx bx-info-circle mr-1 align-middle"></i><?= e(t('js.channel_on_beta')) ?></p></div>
          <div class="overflow-hidden rounded-2xl border border-line">
            <div class="flex flex-wrap items-center gap-4 p-5" :class="upd.available?'bg-emerald-500/10':'bg-sunken'">
              <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl text-2xl" :class="upd.error?'bg-red-500/15 text-red-600':(upd.available?'bg-emerald-500/20 text-emerald-600':'bg-surface text-emerald-600')"><i class="bx" :class="upd.error?'bx-error-circle':(upd.available?'bx-gift':'bx-check-shield')"></i></div>
              <div class="min-w-0 flex-1"><p class="text-xs text-mute"><?= e(t('js.installed_version')) ?></p><p class="flex flex-wrap items-center gap-2 text-2xl font-semibold"><span x-text="upd.current"></span><span class="badge" x-text="upd.channel==='beta'?VT.t('channel_beta_short'):VT.t('channel_stable_short')"></span><span class="badge" x-show="/-beta\./.test(upd.current)"><?= e(t('js.prerelease')) ?></span></p>
                <p class="mt-1 text-sm" x-show="!upd.error" :class="upd.available?'text-emerald-700 dark:text-emerald-400':'text-mute'" x-text="upd.available?(VT.t('update_available')+' '+upd.latest):VT.t('up_to_date')"></p></div>
              <div class="text-right"><p class="text-xs text-mute"><?= e(t('js.latest_version')) ?></p><p class="text-lg font-semibold" :class="upd.available?'text-emerald-700 dark:text-emerald-400':''" x-text="upd.latest||'–'"></p><p class="text-xs text-mute" x-show="upd.published_at" x-text="VT.fmtDate(upd.published_at)"></p></div>
              <button class="btn btn-secondary btn-sm" @click="checkUpdate(true)" :disabled="busy" :aria-busy="busy"><i class="bx bx-refresh"></i><?= e(t('js.check_updates')) ?></button>
            </div>
            <p class="border-t border-line px-5 py-3 text-xs text-red-600" x-show="upd.error" x-text="upd.error"></p>
            <div x-show="upd.available" class="space-y-3 border-t border-line p-5">
              <p class="section-title"><?= e(t('js.whats_new')) ?> <span class="badge ml-1" x-show="upd.prerelease"><?= e(t('js.prerelease')) ?></span></p>
              <div tabindex="0" class="max-h-64 overflow-auto rounded-xl bg-sunken p-4 text-sm leading-relaxed" x-html="VT.md(upd.notes) || VT.t('no_notes')"></div>
              <p class="text-xs text-mute"><?= e(t('js.update_hint')) ?></p>
              <div class="flex flex-wrap gap-2"><button class="btn btn-primary" @click="runUpdate()" :disabled="busy" :aria-busy="busy"><i class="bx bx-download"></i><?= e(t('js.start_update')) ?></button><a class="btn btn-ghost" x-show="upd.url" :href="upd.url" target="_blank" rel="noopener noreferrer"><i class="bx bxl-github"></i><?= e(t('js.on_github')) ?></a></div>
            </div>
          </div>
          <div>
            <div class="mb-2 flex items-center gap-2"><h3 class="section-title"><i class="bx bx-history mr-1 align-middle"></i><?= e(t('js.changelog')) ?></h3><span class="badge" x-show="hist && hist.source==='local'"><?= e(t('js.changelog_local')) ?></span></div>
            <p class="py-3 text-sm text-mute" x-show="!hist"><i class="bx bx-loader-alt mr-1 align-middle"></i><?= e(t('js.loading')) ?></p>
            <p class="py-3 text-sm text-mute" x-show="hist && !hist.releases.length"><?= e(t('js.changelog_empty')) ?></p>
            <div class="space-y-2" x-show="hist && hist.releases.length">
              <template x-for="(r, i) in (hist ? hist.releases : [])" :key="r.version">
                <details class="group rounded-xl border border-line" :open="r.newer || r.installed || i === 0">
                  <summary class="flex cursor-pointer list-none flex-wrap items-center gap-2 px-4 py-3">
                    <i class="bx bx-chevron-right text-lg text-mute transition-transform group-open:rotate-90"></i>
                    <span class="font-semibold" x-text="'v' + r.version"></span>
                    <span class="badge" x-show="r.installed"><?= e(t('js.installed')) ?></span>
                    <span class="badge" x-show="r.newer"><?= e(t('js.newer')) ?></span>
                    <span class="badge" x-show="r.prerelease"><?= e(t('js.prerelease')) ?></span>
                    <span class="ml-auto text-xs text-mute" x-text="r.published_at ? VT.fmtDate(r.published_at) : ''"></span>
                  </summary>
                  <div class="border-t border-line px-4 py-3 text-sm leading-relaxed">
                    <div x-html="VT.md(r.notes) || ('<p class=&quot;text-mute&quot;>' + VT.t('no_notes') + '</p>')"></div>
                    <a class="mt-2 inline-flex items-center gap-1 text-xs text-brand underline" x-show="r.url" :href="r.url" target="_blank" rel="noopener noreferrer"><i class="bx bxl-github"></i><?= e(t('js.on_github')) ?></a>
                  </div>
                </details>
              </template>
            </div>
          </div>
          <div x-show="upd.backups && upd.backups.length"><h3 class="section-title mb-2"><?= e(t('js.backups')) ?></h3><template x-for="b in upd.backups" :key="b.file"><div class="flex gap-3 py-1 text-xs"><span class="flex-1 font-mono" x-text="b.file"></span><span class="text-mute" x-text="VT.fmtSize(b.size)+' · '+VT.fmtDateTime(b.created_at)"></span></div></template><button class="btn btn-ghost btn-sm mt-2" @click="rollback()"><i class="bx bx-undo"></i><?= e(t('js.rollback')) ?></button></div>
          <div class="grid grid-cols-2 gap-3 border-t border-line pt-4 text-xs text-mute"><span><?= e(t('js.repo')) ?>: <code x-text="adm&&adm.system.repo"></code></span><span>PHP <span x-text="adm&&adm.system.php"></span></span></div></div></template></section>
      <?php endif; ?>
    </div>
  </div>
</div>
