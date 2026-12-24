/* VylarisTasks – Kern: API-Client, Hilfsfunktionen, Stores, Shell */
(function () {
  'use strict';
  const BOOT = window.VT_BOOT || {};
  const TXT = window.VT_T || {};
  const VT = (window.VT = {
    boot: BOOT,
    me: BOOT.me,
    csrf: BOOT.csrf,
    base: BOOT.base || '',
    version: BOOT.version,
    t(key, params) {
      let s = TXT[key] !== undefined ? TXT[key] : key;
      if (params) for (const k in params) s = s.split('{' + k + '}').join(params[k]);
      return s;
    },
    url(p) { return VT.base + '/' + String(p || '').replace(/^\//, ''); },
    PRIO: [
      { v: 0, label: 'Keine', icon: 'bx-minus', color: '#94a3b8' },
      { v: 1, label: 'Niedrig', icon: 'bx-chevrons-down', color: '#0ea5e9' },
      { v: 2, label: 'Normal', icon: 'bx-equalizer', color: '#10b981' },
      { v: 3, label: 'Hoch', icon: 'bx-chevrons-up', color: '#f59e0b' },
      { v: 4, label: 'Dringend', icon: 'bx-error', color: '#ef4444' },
    ],
    prio(v) { return VT.PRIO[v] || VT.PRIO[0]; },

    async api(method, path, body, opts) {
      const o = opts || {};
      const headers = { Accept: 'application/json', 'X-CSRF-Token': VT.csrf, 'X-Requested-With': 'fetch' };
      let payload;
      if (body instanceof FormData) payload = body;
      else if (body !== undefined && body !== null) { headers['Content-Type'] = 'application/json'; payload = JSON.stringify(body); }
      let res;
      window.dispatchEvent(new CustomEvent('vt:req', { detail: { silent: !!o.silent } }));
      try {
        res = await fetch(VT.url('api/v1' + path), { method, headers, body: payload, credentials: 'same-origin', signal: o.signal });
      } catch (e) {
        window.dispatchEvent(new CustomEvent('vt:done'));
        if (e.name === 'AbortError') throw e;
        window.dispatchEvent(new CustomEvent('vt:netfail'));
        const err = new Error(VT.t('network_error')); err.status = 0; err.network = true; throw err;
      }
      window.dispatchEvent(new CustomEvent('vt:done')); window.dispatchEvent(new CustomEvent('vt:netok'));
      let json = null;
      try { json = await res.json(); } catch (e) { /* leer */ }
      if (res.status === 401) { location.href = VT.url('login'); throw Object.assign(new Error('401'), { status: 401 }); }
      if (!res.ok) {
        const byStatus = { 403: 'error_403', 404: 'error_404', 409: 'error_409', 413: 'error_413', 429: 'error_429' }[res.status] || (res.status >= 500 ? 'error_5xx' : 'error_generic');
        const err = new Error((json && json.error && json.error.message) || VT.t(byStatus));
        err.status = res.status; err.code = json && json.error && json.error.code; err.data = json && json.error;
        if (!o.silent) VT.toast(err.message, 'error');
        throw err;
      }
      return json && 'data' in json ? json.data : json;
    },
    get(p, o) { return VT.api('GET', p, undefined, o); },
    post(p, b, o) { return VT.api('POST', p, b === undefined ? {} : b, o); },
    patch(p, b, o) { return VT.api('PATCH', p, b, o); },
    del(p, o) { return VT.api('DELETE', p, undefined, o); },

    /** Hinweis anzeigen. type: ok | error | warn | info | loading. opts: {action: {label, fn}, persist, ms}. Gibt eine ID zurück (VT.toastClose(id)). */
    toast(text, type, opts) { return Alpine.store('ui').toast(text, type, opts); },
    toastClose(id) { Alpine.store('ui').dismiss(id); },
    confirm(title, text, ok, danger) { return Alpine.store('ui').ask({ title, text, ok, danger: danger !== false }); },
    prompt(title, value, opts) { return Alpine.store('ui').ask(Object.assign({ title, input: true, value: value || '' }, opts || {})); },

    esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); },
    initials(name) { const p = String(name || '?').trim().split(/\s+/); return ((p[0] || '?')[0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase(); },
    avatar(u) { u = u || {}; return u.avatar ? '<img src="' + VT.esc(u.avatar) + '" alt="">' : VT.esc(VT.initials(u.name)); },
    /** Farbfläche in Nutzerfarbe; die Schriftfarbe wird per CSS (color-mix) kontrastsicher abgeleitet, siehe [style*="--chip"]. */
    chipStyle(color) { return '--chip:' + color + ';background:' + color + '1f;'; },
    hasText(html) { return /<img|<hr/.test(html || '') || String(html || '').replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim() !== ''; },
    debounce(fn, ms) { let t; return function () { const a = arguments, c = this; clearTimeout(t); t = setTimeout(() => fn.apply(c, a), ms); }; },
    /** Kleines, sicheres Markdown (Überschriften, Listen, fett, Code, Links); HTML wird zuvor maskiert. */
    md(src) {
      const esc = (t) => String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      const inline = (t) => esc(t)
        .replace(/`([^`]+)`/g, '<code class="rounded bg-sunken px-1 py-0.5 text-[0.85em]">$1</code>')
        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
        .replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/g, '<a class="text-brand underline" href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
      const out = []; let list = false; let table = null;
      const close = () => { if (list) { out.push('</ul>'); list = false; } };
      const flush = () => {
        if (!table) return;
        const rows = table.filter((r) => !r.every((c) => /^:?-{2,}:?$/.test(c.trim())));
        const head = rows.length && rows[0].every((c) => c.trim() === '') ? rows.shift() : null; // leere Kopfzeile weglassen
        out.push('<div class="my-2 overflow-x-auto" tabindex="0"><table class="w-full text-left text-[0.92em]"><tbody>' + rows.map((r) => '<tr class="border-b border-line">' + r.map((c, i) => '<td class="py-1.5 pr-3 align-top' + (i === 0 ? ' font-medium text-mute' : '') + '">' + inline(c.trim()) + '</td>').join('') + '</tr>').join('') + '</tbody></table></div>');
        table = null; void head;
      };
      String(src || '').split(/\r?\n/).forEach((raw) => {
        const l = raw.trimEnd(); let m;
        if (/^\s*\|.*\|\s*$/.test(l)) { close(); (table = table || []).push(l.trim().replace(/^\||\|$/g, '').split('|')); return; }
        flush();
        if ((m = l.match(/^\s*[-*]\s+(.*)$/))) { if (!list) { out.push('<ul class="my-1 list-disc space-y-1 pl-5">'); list = true; } out.push('<li>' + inline(m[1]) + '</li>'); return; }
        close();
        if ((m = l.match(/^>\s?(.*)$/))) out.push('<div class="my-2 border-l-2 border-line pl-3 text-mute">' + inline(m[1]) + '</div>');
        else if (/^\s*(-{3,}|\*{3,})\s*$/.test(l)) out.push('<hr class="my-3 border-line">');
        else if ((m = l.match(/^#{1,6}\s+(.*)$/))) out.push('<p class="mt-3 mb-1 font-semibold">' + inline(m[1]) + '</p>');
        else if (l.trim() !== '') out.push('<p class="my-1">' + inline(l) + '</p>');
      });
      flush(); close();
      return out.join('');
    },
    today() { const d = new Date(); return VT.ymd(d); },
    ymd(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); },
    parseDate(s) { if (!s) return null; const [y, m, d] = String(s).slice(0, 10).split('-').map(Number); return new Date(y, m - 1, d); },
    addDays(s, n) { const d = VT.parseDate(s); d.setDate(d.getDate() + n); return VT.ymd(d); },
    daysBetween(a, b) { return Math.round((VT.parseDate(b) - VT.parseDate(a)) / 86400000); },
    fmtDate(s) {
      if (!s) return '';
      const d = VT.parseDate(s), t = VT.today();
      if (s === t) return 'Heute';
      if (s === VT.addDays(t, 1)) return 'Morgen';
      if (s === VT.addDays(t, -1)) return 'Gestern';
      const opts = { day: 'numeric', month: 'short' };
      if (d.getFullYear() !== new Date().getFullYear()) opts.year = 'numeric';
      return d.toLocaleDateString('de-CH', opts);
    },
    fmtDateTime(s) { if (!s) return ''; const d = new Date(String(s).replace(' ', 'T')); return d.toLocaleString('de-CH', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }); },
    relTime(s) {
      if (!s) return '';
      const d = new Date(String(s).replace(' ', 'T')); const sec = Math.round((Date.now() - d.getTime()) / 1000);
      if (sec < 45) return 'gerade eben';
      if (sec < 3600) return 'vor ' + Math.round(sec / 60) + ' Min.';
      if (sec < 86400) return 'vor ' + Math.round(sec / 3600) + ' Std.';
      if (sec < 604800) return 'vor ' + Math.round(sec / 86400) + ' Tg.';
      return d.toLocaleDateString('de-CH', { day: 'numeric', month: 'short', year: 'numeric' });
    },
    fmtHours(m) { return (Math.round((+m || 0) / 6) / 10).toString().replace('.', ','); },
    fmtMinutes(m) { m = Math.round(+m || 0); if (m < 60) return m + ' Min.'; const h = Math.floor(m / 60), r = m % 60; return h + ' Std.' + (r ? ' ' + r + ' Min.' : ''); },
    fmtSize(b) { b = +b || 0; if (b < 1024) return b + ' B'; if (b < 1048576) return (b / 1024).toFixed(0) + ' KB'; return (b / 1048576).toFixed(1) + ' MB'; },
    dueClass(t, done) {
      if (!t || !t.due_date || done) return 'text-mute';
      const td = VT.today();
      if (t.due_date < td) return 'text-red-600 dark:text-red-400 font-medium';
      if (t.due_date === td) return 'text-amber-600 dark:text-amber-400 font-medium';
      return 'text-mute';
    },
    describeActivity(a) {
      const d = a.data || {};
      const map = { 'task.created': 'hat die Aufgabe erstellt', 'task.deleted': 'hat die Aufgabe gelöscht', 'comment.created': 'hat kommentiert', 'attachment.added': 'hat Dateien angehängt', 'task.dependency': 'hat eine Abhängigkeit hinzugefügt', 'task.recurred': 'Wiederholung wurde erzeugt', 'project.created': 'hat das Projekt erstellt', 'project.updated': 'hat das Projekt aktualisiert', 'milestone.created': 'hat einen Meilenstein angelegt', 'member.added': 'hat ein Mitglied hinzugefügt' };
      if (a.action === 'task.updated') {
        const parts = [];
        const c = d.changes || d;
        const L = { title: 'Titel', status: 'Status', priority: 'Priorität', assignee: 'Zuständigkeit', start_date: 'Start', due_date: 'Fälligkeit', description: 'Beschreibung', recurrence: 'Wiederholung', archived: 'Archiv', estimate_minutes: 'Schätzung', milestone_id: 'Meilenstein' };
        Object.keys(c).forEach((k) => { if (L[k]) parts.push(L[k]); });
        return 'hat geändert: ' + (parts.join(', ') || 'Details');
      }
      return map[a.action] || a.action;
    },
    _meta: {},
    meta(wid, force) {
      if (force || !VT._meta[wid]) VT._meta[wid] = VT.get('/workspaces/' + wid + '/meta').catch((e) => { delete VT._meta[wid]; throw e; });
      return VT._meta[wid];
    },
    openTask(id) { window.dispatchEvent(new CustomEvent('drawer-open', { detail: id })); },
    taskChanged(t) { window.dispatchEvent(new CustomEvent('task-changed', { detail: t })); },
    taskRemoved(id) { window.dispatchEvent(new CustomEvent('task-removed', { detail: id })); },
    taskCreated(t) { window.dispatchEvent(new CustomEvent('task-created', { detail: t })); },
    download(name, text, mime) { const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([text], { type: mime || 'text/plain' })); a.download = name; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 2000); },
    copy(text) { return navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject(); },
    /** Kopiert und bestätigt: Button zeigt kurz ein Häkchen, sonst ein Hinweis. */
    async copyWith(text, btn) {
      try { await VT.copy(text); VT.flash(btn); if (!btn) VT.toast(VT.t('copied')); } catch (e) { VT.toast(VT.t('copy_failed'), 'error'); }
    },
    /** Zeigt am Button kurz «erledigt» (Häkchen). */
    flash(btn, ms) { if (!btn || !btn.classList) return; btn.classList.add('is-done'); setTimeout(() => btn.classList.remove('is-done'), ms || 1200); },
  });

  document.addEventListener('alpine:init', () => {
    Alpine.store('ui', {
      toasts: [], dlg: null, _res: null, _id: 0,
      _timers: {},
      toast(text, type, opts) {
        const o = opts || {}; type = type || 'ok';
        const dup = this.toasts.find((t) => t.text === text && t.type === type && !o.action);   // gleiche Meldung nicht stapeln
        if (dup) { this._arm(dup); return dup.id; }
        const id = ++this._id;
        const ms = o.persist || type === 'loading' ? 0 : (o.ms || (o.action ? 8000 : (type === 'error' || type === 'warn' ? 6500 : 3600)));
        const t = { id, text, type, action: o.action || null, ms, run: 0 };
        this.toasts.push(t);
        if (this.toasts.length > 4) this.dismiss((this.toasts.find((x) => x.ms) || this.toasts[0]).id); // höchstens 4 gleichzeitig: der älteste weicht
        this._arm(t); return id;
      },
      _arm(t) { clearTimeout(this._timers[t.id]); t.run++; if (t.ms) this._timers[t.id] = setTimeout(() => this.dismiss(t.id), t.ms); },
      hold(t) { clearTimeout(this._timers[t.id]); },
      release(t) { this._arm(t); },
      act(t) { const f = t.action && t.action.fn; this.dismiss(t.id); if (f) f(); },
      dismiss(id) { clearTimeout(this._timers[id]); delete this._timers[id]; this.toasts = this.toasts.filter((t) => t.id !== id); },
      ask(opts) { return new Promise((res) => { this._res = res; this.dlg = Object.assign({ value: '' }, opts); }); },
      answer(ok) { const d = this.dlg, r = this._res; this.dlg = null; this._res = null; if (r) r(ok ? (d.input ? d.value : true) : (d.input ? null : false)); },
    });
    Alpine.store('drawer', { id: null });

    Alpine.data('shell', () => ({
      me: VT.me, workspaces: BOOT.workspaces || [], nav: '', sidebar: false, showKeys: false, dark: document.documentElement.classList.contains('dark'),
      unreadChat: 0, unreadNotif: 0, timer: null, _g: false,
      palette: {
        show: false, q: '', items: [], sel: 0, _static: [],
        open() { this.show = true; this.q = ''; this.sel = 0; this.build(); this.search(); setTimeout(() => document.querySelector('[x-ref=paletteInput]') && document.querySelector('[x-ref=paletteInput]').focus(), 30); },
        close() { this.show = false; },
        build() {
          const base = [
            { key: 'p-dash', icon: 'bx-home-alt-2', label: 'Dashboard', hint: 'Gehe zu', href: VT.url('') },
            { key: 'p-my', icon: 'bx-task', label: 'Meine Aufgaben', hint: 'Gehe zu', href: VT.url('my-tasks') },
            { key: 'p-chat', icon: 'bx-message-square-dots', label: 'Chat', hint: 'Gehe zu', href: VT.url('chat') },
            { key: 'p-not', icon: 'bx-bell', label: 'Benachrichtigungen', hint: 'Gehe zu', href: VT.url('notifications') },
            { key: 'p-inbox', icon: 'bx-envelope', label: 'KI-Postfach', hint: 'Gehe zu', href: VT.url('inbox') },
            { key: 'p-set', icon: 'bx-cog', label: 'Einstellungen', hint: 'Gehe zu', href: VT.url('settings') },
          ];
          (BOOT.workspaces || []).forEach((w) => { base.push({ key: 'w' + w.id, icon: 'bx-folder', label: w.name, hint: 'Workspace', href: VT.url('w/' + w.id) }); base.push({ key: 'wt' + w.id, icon: 'bx-list-check', label: w.name + ' · Aufgaben', hint: 'Workspace', href: VT.url('w/' + w.id + '/tasks') }); });
          this._static = base;
        },
        async search() {
          const q = this.q.trim().toLowerCase();
          let items = this._static.filter((i) => !q || i.label.toLowerCase().includes(q));
          this.items = items; this.sel = 0;
          if (q.length >= 2) {
            try {
              const r = await VT.get('/tasks/search?q=' + encodeURIComponent(q), { silent: true });
              if (q !== this.q.trim().toLowerCase()) return;
              items = items.concat(r.slice(0, 12).map((t) => ({ key: 't' + t.id, icon: 'bx-check-circle', label: t.title, hint: t.project_name || 'Aufgabe', task: t.id })));
              this.items = items;
            } catch (e) { /* ignorieren */ }
          }
        },
        move(d) { if (!this.items.length) return; this.sel = (this.sel + d + this.items.length) % this.items.length; },
        go() { const it = this.items[this.sel]; if (!it) return; this.close(); if (it.task) VT.openTask(it.task); else location.href = it.href; },
      },
      init() {
        const nav = document.body.dataset.nav; this.nav = nav || ((document.querySelector('.nav-item.active') || {}).dataset || {}).nav || '';
        const m = location.pathname.match(/\/w\/(\d+)/); if (m) this.nav = 'ws' + m[1];
        this.pollCounts(); setInterval(() => { if (!document.hidden) this.pollCounts(); }, 25000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) this.pollCounts(); });
        window.addEventListener('counts-changed', () => this.pollCounts());
        window.addEventListener('workspaces-changed', async () => { this.workspaces = await VT.get('/workspaces'); BOOT.workspaces = this.workspaces; });
        // Task im Link öffnen (?task=ID)
        const tid = BOOT.task || new URLSearchParams(location.search).get('task'); if (tid) setTimeout(() => VT.openTask(+tid), 50);
      },
      async pollCounts() {
        try { const c = await VT.get('/notifications/count', { silent: true }); this.unreadNotif = c.notifications; this.unreadChat = c.chat; window.dispatchEvent(new CustomEvent('timer-state', { detail: c.timer })); } catch (e) { /* offline */ }
      },
      toggleTheme() {
        this.dark = !this.dark; document.documentElement.classList.toggle('dark', this.dark);
        const prefs = Object.assign({}, VT.me.prefs, { theme: this.dark ? 'dark' : 'light' }); VT.me.prefs = prefs;
        VT.patch('/me', { prefs }, { silent: true }).catch(() => {});
      },
      async newWorkspace() {
        const name = await VT.prompt(VT.t('new_workspace'), '', { placeholder: VT.t('workspace_name'), ok: VT.t('create'), danger: false });
        if (!name || !name.trim()) return;
        const w = await VT.post('/workspaces', { name: name.trim() }); location.href = VT.url('w/' + w.id);
      },
      onKey(e) {
        const tag = (e.target.tagName || '').toLowerCase(); const typing = ['input', 'textarea', 'select'].includes(tag) || e.target.isContentEditable;
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); this.palette.show ? this.palette.close() : this.palette.open(); return; }
        if (e.key === 'Escape') { this.sidebar = false; this.showKeys = false; }
        if (typing || e.ctrlKey || e.metaKey || e.altKey) return;
        if (this._g) { this._g = false; const k = e.key.toLowerCase(); const go = { d: '', t: 'my-tasks', c: 'chat', n: 'notifications', s: 'settings' }[k]; if (go !== undefined) { e.preventDefault(); location.href = VT.url(go); } return; }
        if (e.key === 'g') { this._g = true; setTimeout(() => (this._g = false), 900); return; }
        if (e.key === '?') { this.showKeys = true; e.preventDefault(); }
        if (e.key === '/') { e.preventDefault(); this.palette.open(); }
        if (e.key === 'n') { e.preventDefault(); window.dispatchEvent(new CustomEvent('quick-add')); }
      },
    }));
  });
})();
