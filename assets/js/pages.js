/* VylarisTasks – Seitenlogik: Dashboard, Workspace, Projekt, Einstellungen, Postfach, Benachrichtigungen */
(function () {
  'use strict';
  const COLORS = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6', '#64748b', '#f97316'];
  const ICONS = ['folder', 'briefcase', 'rocket', 'bulb', 'target-lock', 'code-alt', 'palette', 'bar-chart-alt-2', 'wrench', 'shield-quarter', 'mobile-alt', 'globe', 'cart', 'book', 'camera', 'heart'];
  const PSTATUS = [['planned', 'Geplant'], ['active', 'Aktiv'], ['on_hold', 'Pausiert'], ['completed', 'Abgeschlossen'], ['archived', 'Archiviert']];
  const ALLW = [
    { k: 'stats', label: 'Überblick', icon: 'bx-pulse', span: 'lg:col-span-3' },
    { k: 'overdue', label: 'Überfällig', icon: 'bx-error-circle', span: '' },
    { k: 'today', label: 'Heute fällig', icon: 'bx-calendar-check', span: '' },
    { k: 'week', label: 'Nächste 7 Tage', icon: 'bx-calendar', span: '' },
    { k: 'projects', label: 'Projekte', icon: 'bx-folder', span: 'lg:col-span-3' },
    { k: 'activity', label: 'Aktivität', icon: 'bx-history', span: 'lg:col-span-2' },
    { k: 'notifications', label: 'Benachrichtigungen', icon: 'bx-bell', span: '' },
    { k: 'drafts', label: 'KI-Entwürfe', icon: 'bx-bot', span: '' },
  ];

  document.addEventListener('alpine:init', () => {

    // ---------------- Team: Auslastung und Aufgabenverteilung
    Alpine.data('teamPage', (wid) => ({
      PRIO: VT.PRIO, wid, loading: true, projectId: '', projects: [], members: [], people: [], tasks: [], over: null, drag: null, today: VT.today(),
      sug: { open: false, loading: false, applying: false, rebalance: false, items: [], load: [] },
      async init() {
        try { this.projects = (await VT.get('/workspaces/' + wid + '/projects')).filter((p) => !['archived', 'completed'].includes(p.status)); await this.load_(); } finally { this.loading = false; }
        window.addEventListener('task-changed', () => this.load_(true)); window.addEventListener('task-created', () => this.load_(true));
      },
      load() { return this.load_(); },
      async load_(quiet) {
        const q = this.projectId ? '?project_id=' + this.projectId : '';
        const [load, tasks] = await Promise.all([VT.get('/workspaces/' + wid + '/workload' + q, { silent: !!quiet }), VT.get('/workspaces/' + wid + '/tasks?open=1', { silent: !!quiet })]);
        this.people = load; this.members = load; this.tasks = tasks.filter((t) => !t.parent_id && (!this.projectId || t.project_id === +this.projectId));
      },
      get columns() {
        const byU = {}; this.tasks.forEach((t) => { (byU[t.assignee_id || 0] = byU[t.assignee_id || 0] || []).push(t); });
        const rank = (t) => [-t.priority, t.due_date || '9999'];
        const sort = (a) => a.sort((x, y) => { const p = rank(x), q = rank(y); return p[0] - q[0] || (p[1] < q[1] ? -1 : p[1] > q[1] ? 1 : 0); });
        const cols = this.people.map((u) => ({ key: 'u' + u.id, id: u.id, user: u, label: u.name, sub: (u.job_title ? u.job_title + ' · ' : '') + u.open + ' ' + VT.t('team_open'), tasks: sort(byU[u.id] || []) }));
        cols.unshift({ key: 'u0', id: null, user: null, label: VT.t('team_unassigned'), sub: (byU[0] || []).length + ' ' + VT.t('team_open'), tasks: sort(byU[0] || []) });
        return cols;
      },
      levelClass(l) { return { over: 'bg-red-500/15 text-red-600', high: 'bg-amber-500/15 text-amber-600', ok: 'bg-emerald-500/15 text-emerald-600', free: 'bg-sky-500/15 text-sky-600' }[l] || ''; },
      levelColor(l) { return { over: '#ef4444', high: '#f59e0b', ok: '#10b981', free: '#0ea5e9' }[l] || '#94a3b8'; },
      projectName(id) { const p = this.projects.find((x) => x.id === id); return p ? p.name : ''; },
      nameOf(id) { const u = this.members.find((x) => x.id === id); return u ? u.name : ''; },
      async drop(c) {
        const t = this.drag; this.over = null; this.drag = null; if (!t || (t.assignee_id || null) === c.id) return;
        const prev = t.assignee_id; t.assignee_id = c.id;
        try { await VT.post('/tasks/' + t.id + '/move', { assignee_id: c.id }); VT.toast(c.id ? VT.t('team_assigned', { name: c.label }) : VT.t('team_unassigned_done')); await this.load_(true); }
        catch (e) { t.assignee_id = prev; }
      },
      async openSuggest(rebalance) {
        Object.assign(this.sug, { open: true, loading: true, rebalance, items: [], load: [] });
        try { const r = await VT.get('/workspaces/' + wid + '/distribution/suggest?rebalance=' + (rebalance ? 1 : 0) + (this.projectId ? '&project_id=' + this.projectId : '')); this.sug.items = r.suggestions.map((s) => Object.assign(s, { take: true })); this.sug.load = r.load; }
        finally { this.sug.loading = false; }
      },
      async applySuggestions() {
        const by = {}; this.sug.items.filter((s) => s.take).forEach((s) => { (by[s.assignee_id] = by[s.assignee_id] || []).push(s.task_id); });
        this.sug.applying = true;
        try { for (const uid of Object.keys(by)) await VT.post('/tasks/bulk', { ids: by[uid], changes: { assignee_id: +uid } }); VT.toast(VT.t('team_applied')); this.sug.open = false; await this.load_(true); }
        finally { this.sug.applying = false; }
      },
    }));
    // ---------------- Dashboard
    Alpine.data('dashboard', () => ({
      ALL: ALLW, loading: true, data: { open: 0, overdue: [], today: [], week: [], projects: [], activities: [], stats: { done_by_day: {}, minutes_week: 0, done_total: 0, drafts: 0 }, hasWorkspaces: true }, notifs: [],
      order: ALLW.map((w) => w.k), hidden: [], customize: false, drag: null, over: null,
      get today() { return new Date().toLocaleDateString('de-CH', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }); },
      get greeting() { const h = new Date().getHours(); const g = h < 5 ? 'Gute Nacht' : h < 11 ? 'Guten Morgen' : h < 17 ? 'Guten Tag' : 'Guten Abend'; return g + ', ' + VT.me.name.split(' ')[0]; },
      get bars() { const d = this.data.stats.done_by_day || {}; const max = Math.max(1, ...Object.values(d)); return Object.keys(d).map((k) => ({ day: k, n: d[k], h: (d[k] / max) * 100, label: VT.parseDate(k).toLocaleDateString('de-CH', { weekday: 'short' }).slice(0, 2) })); },
      def(k) { return ALLW.find((w) => w.k === k) || {}; },
      count(k) { return ['overdue', 'today', 'week'].includes(k) ? this.data[k].length : k === 'notifications' ? this.notifs.filter((n) => !n.read_at).length || null : null; },
      emptyText(k) { return { overdue: 'Nichts überfällig – stark!', today: 'Heute ist nichts fällig.', week: 'In den nächsten 7 Tagen ist nichts fällig.' }[k]; },
      async init() {
        const lay = (VT.me.prefs || {}).dashboard; if (lay) { if (Array.isArray(lay.order)) this.order = lay.order.filter((k) => ALLW.some((w) => w.k === k)).concat(ALLW.map((w) => w.k).filter((k) => !lay.order.includes(k))); if (Array.isArray(lay.hidden)) this.hidden = lay.hidden; }
        try { const [d, n] = await Promise.all([VT.get('/dashboard'), VT.get('/notifications?limit=6')]); this.data = Object.assign(d, { hasWorkspaces: (VT.boot.workspaces || []).length > 0 }); this.notifs = n; } catch (e) { /* Hinweis */ } finally { this.loading = false; }
        window.addEventListener('task-changed', () => this.refresh()); window.addEventListener('task-created', () => this.refresh()); window.addEventListener('task-removed', () => this.refresh());
        window.addEventListener('quick-add', () => this.quickTask()); window.addEventListener('new-ws', () => Alpine.$data(document.body).newWorkspace());
      },
      async refresh() { try { const d = await VT.get('/dashboard', { silent: true }); this.data = Object.assign(d, { hasWorkspaces: this.data.hasWorkspaces }); } catch (e) { /* ignorieren */ } },
      saveLayout() { const dashboard = { order: this.order, hidden: this.hidden }; VT.me.prefs = Object.assign({}, VT.me.prefs, { dashboard }); VT.patch('/me', { prefs: { dashboard } }, { silent: true }).catch(() => {}); },
      toggle(k) { this.hidden = this.hidden.includes(k) ? this.hidden.filter((x) => x !== k) : [...this.hidden, k]; this.saveLayout(); },
      resetLayout() { this.order = ALLW.map((w) => w.k); this.hidden = []; this.saveLayout(); },
      dropOn(k) { if (!this.drag || this.drag === k) return; const o = this.order.filter((x) => x !== this.drag); o.splice(o.indexOf(k), 0, this.drag); this.order = o; this.drag = null; this.over = null; this.saveLayout(); },
      async markRead(n) { if (!n.read_at) { n.read_at = 'x'; VT.post('/notifications/' + n.id + '/read', {}, { silent: true }).catch(() => {}); window.dispatchEvent(new CustomEvent('counts-changed')); } },
      async quickTask() {
        const items = []; for (const w of VT.boot.workspaces) (await VT.get('/workspaces/' + w.id + '/projects')).forEach((p) => items.push({ id: p.id, label: p.name, hint: w.name }));
        if (!items.length) return VT.toast(VT.t('no_projects'), 'error');
        const p = items.length === 1 ? items[0] : await VT.choose(VT.t('choose_project'), items); if (!p) return;
        const title = await VT.prompt(VT.t('new_task'), '', { placeholder: VT.t('task_title'), ok: VT.t('create'), danger: false }); if (!title || !title.trim()) return;
        const t = await VT.post('/projects/' + p.id + '/tasks', { title: title.trim(), assignee_id: VT.me.id }); VT.toast(VT.t('task_created')); VT.openTask(t.id); this.refresh();
      },
    }));

    // ---------------- Benachrichtigungen
    Alpine.data('notificationsPage', () => ({
      items: [], loading: true, more: false, unreadOnly: false,
      async init() { await this.load(true); },
      async load(reset) { if (reset) { this.items = []; } const before = !reset && this.items.length ? '&before=' + this.items[this.items.length - 1].id : ''; try { const r = await VT.get('/notifications?limit=30' + (this.unreadOnly ? '&unread=1' : '') + before); this.items = this.items.concat(r); this.more = r.length === 30; } finally { this.loading = false; } },
      async markRead(n) { if (!n.read_at) { n.read_at = 'x'; VT.post('/notifications/' + n.id + '/read', {}, { silent: true }).catch(() => {}); window.dispatchEvent(new CustomEvent('counts-changed')); } },
      async readAll() { await VT.post('/notifications/read', {}); this.items.forEach((n) => (n.read_at = n.read_at || 'x')); window.dispatchEvent(new CustomEvent('counts-changed')); },
    }));

    // ---------------- Abwesenheiten
    Alpine.data('absencesPage', () => ({
      TYPES: { vacation: { label: 'Urlaub', icon: 'bx-sun', cls: 'bg-sky-500/20 text-sky-600' }, sick: { label: 'Krank', icon: 'bx-plus-medical', cls: 'bg-rose-500/20 text-rose-600' }, training: { label: 'Weiterbildung', icon: 'bx-book-open', cls: 'bg-violet-500/20 text-violet-600' }, other: { label: 'Sonstiges', icon: 'bx-calendar-x', cls: 'bg-slate-500/20 text-slate-600' } },
      me: VT.me, loading: true, busy: false, form: null, items: [], users: [], from: '', showPast: false, weeks: [], days: [],
      get people() { const ids = [...new Set(this.items.map((a) => a.user_id))]; return ids.map((id) => { const a = this.items.find((x) => x.user_id === id); return { id, name: a.user_name, color: a.user_color }; }).sort((x, y) => (x.id === this.me.id ? -1 : y.id === this.me.id ? 1 : x.name.localeCompare(y.name))); },
      get mine() { const t = VT.today(); return this.items.filter((a) => a.editable && (this.showPast || a.end_date >= t)).sort((x, y) => x.start_date.localeCompare(y.start_date)); },
      monday(d) { const x = VT.parseDate(d); x.setDate(x.getDate() - ((x.getDay() + 6) % 7)); return VT.ymd(x); },
      async init() {
        this.from = this.monday(VT.today()); this.build();
        try { this.users = (await VT.get('/users' + (this.me.is_admin ? '' : '?shared=1'))).filter((u) => !u.is_assistant); await this.load(); } finally { this.loading = false; }
      },
      build() {
        const days = [], weeks = [], today = VT.today();
        for (let w = 0; w < 6; w++) {
          const start = VT.addDays(this.from, w * 7); weeks.push({ start, n: this.isoWeek(start) });
          for (let i = 0; i < 5; i++) { const ymd = VT.addDays(start, i); days.push({ ymd, mon: i === 0, today: ymd === today, label: ['Mo', 'Di', 'Mi', 'Do', 'Fr'][i] + ' ' + (+ymd.slice(8)) }); }
        }
        this.days = days; this.weeks = weeks;
      },
      isoWeek(s) { const d = VT.parseDate(s); d.setDate(d.getDate() + 3 - ((d.getDay() + 6) % 7)); const w1 = new Date(d.getFullYear(), 0, 4); return 1 + Math.round(((d - w1) / 86400000 - 3 + ((w1.getDay() + 6) % 7)) / 7); },
      async shift(n) { this.from = n === 0 ? this.monday(VT.today()) : VT.addDays(this.from, n * 7); this.build(); await this.load(); },
      async load(quiet) {
        const to = VT.addDays(this.from, 41);
        const rows = await VT.get('/absences?from=' + this.from + '&to=' + to, { silent: !!quiet });
        // eigene Liste: auch kommende ausserhalb des Kalenders
        const mineAll = await VT.get('/absences?from=' + (this.showPast ? '2000-01-01' : VT.today()) + '&to=' + VT.addDays(VT.today(), 365), { silent: true });
        const seen = new Set(rows.map((a) => a.id)); this.items = rows.concat(mineAll.filter((a) => !seen.has(a.id)));
      },
      cell(uid, ymd) { return this.items.find((a) => a.user_id === uid && a.start_date <= ymd && a.end_date >= ymd); },
      cellTitle(a) { return this.TYPES[a.type].label + ': ' + this.range(a) + (a.substitute_name ? ' · ' + VT.t('abs_sub') + ': ' + a.substitute_name : '') + (a.note ? ' · ' + a.note : ''); },
      range(a) { return a.start_date === a.end_date ? VT.fmtDate(a.start_date) : VT.fmtDate(a.start_date) + ' – ' + VT.fmtDate(a.end_date); },
      openForm(a) { const t = VT.today(); this.form = a ? { id: a.id, user_id: a.user_id, type: a.type, start_date: a.start_date, end_date: a.end_date, note: a.note || '', substitute_id: a.substitute_id || 0 } : { id: null, user_id: this.me.id, type: 'vacation', start_date: t, end_date: t, note: '', substitute_id: 0 }; },
      async save() {
        const f = this.form; this.busy = true;
        try {
          const body = { type: f.type, start_date: f.start_date, end_date: f.end_date, note: f.note, substitute_id: f.substitute_id || 0 };
          if (f.id) await VT.patch('/absences/' + f.id, body); else await VT.post('/absences', Object.assign(body, { user_id: f.user_id }));
          this.form = null; VT.toast(VT.t('abs_saved')); await this.load(true);
        } finally { this.busy = false; }
      },
      async remove(a) { if (!(await VT.confirm(VT.t('abs_del_q'), this.range(a), VT.t('delete')))) return; await VT.del('/absences/' + a.id); await this.load(true); },
    }));

    // ---------------- Workspace-Übersicht
    Alpine.data('workspacePage', (wid) => ({
      COLORS, ICONS, ws: null, meta: { members: [], templates: [] }, projects: [], activities: [], filter: 'active', loading: true, modal: false, form: { name: '', start_date: '', end_date: '', template_id: '', color: COLORS[0], icon: 'folder' },
      get shown() { const f = this.filter; return this.projects.filter((p) => (f === 'active' ? ['active', 'on_hold'].includes(p.status) : p.status === f)); },
      statusLabel(s) { return (PSTATUS.find((x) => x[0] === s) || [0, s])[1]; },
      async init() {
        try { this.meta = await VT.meta(wid); this.ws = this.meta.workspace; this.projects = await VT.get('/workspaces/' + wid + '/projects'); this.activities = await VT.get('/workspaces/' + wid + '/activities'); if (!this.shown.length && this.projects.length) this.filter = this.projects.some((p) => p.status === 'planned') ? 'planned' : 'done'; } catch (e) { /* Hinweis */ } finally { this.loading = false; }
        window.addEventListener('quick-add', () => this.openNew());
      },
      openNew() { this.form = { name: '', start_date: '', end_date: '', template_id: '', color: COLORS[this.projects.length % COLORS.length], icon: 'folder' }; this.modal = true; this.$nextTick(() => this.$refs.pname && this.$refs.pname.focus()); },
      async create() {
        const b = { name: this.form.name.trim(), color: this.form.color, icon: this.form.icon }; if (this.form.start_date) b.start_date = this.form.start_date; if (this.form.end_date) b.end_date = this.form.end_date; if (this.form.template_id) b.template_id = +this.form.template_id;
        try { const p = await VT.post('/workspaces/' + wid + '/projects', b); location.href = VT.url('w/' + wid + '/p/' + p.id); } catch (e) { /* Hinweis */ }
      },
    }));

    // ---------------- Projektseite
    Alpine.data('projectPage', (cfg) => ({
      COLORS, ICONS, STATUS: PSTATUS, wid: cfg.wid, pid: cfg.pid, tab: ['tasks', 'overview', 'chat', 'files'].includes(cfg.tab) ? cfg.tab : 'tasks', p: null, meta: { members: [], labels: [] }, stat: { task_done: 0, task_total: 0, progress: 0, task_overdue: 0 }, activity: [], files: [], comments: [], newComment: '', commentReset: 0, descDraft: null, chatLoaded: false,
      get TABS() { return [['tasks', 'Aufgaben', 'bx-list-check'], ['overview', 'Übersicht', 'bx-info-circle'], ['chat', 'Chat', 'bx-message-square-dots'], ['files', 'Dateien & Kommentare', 'bx-paperclip']]; },
      async init() {
        try { this.meta = await VT.meta(this.wid); this.p = await VT.get('/projects/' + this.pid); this.descDraft = this.p.description; await Promise.all([this.loadStat(), this.loadSide()]); } catch (e) { return; }
        this.$watch('tab', (v) => { if (v === 'chat') this.chatLoaded = true; const u = new URL(location.href); u.searchParams.set('tab', v); history.replaceState({}, '', u); if (v === 'overview') this.loadSide(); });
        if (this.tab === 'chat') this.chatLoaded = true;
        window.addEventListener('task-changed', () => this.loadStat()); window.addEventListener('task-created', () => this.loadStat()); window.addEventListener('task-removed', () => this.loadStat());
      },
      setTab(k) { this.tab = k; },
      async loadStat() { try { const l = await VT.get('/workspaces/' + this.wid + '/projects', { silent: true }); const s = l.find((x) => x.id === this.pid); if (s) this.stat = s; } catch (e) { /* ignorieren */ } },
      async loadSide() { try { [this.activity, this.files, this.comments] = await Promise.all([VT.get('/projects/' + this.pid + '/activities'), VT.get('/projects/' + this.pid + '/attachments'), VT.get('/projects/' + this.pid + '/comments')]); } catch (e) { /* ignorieren */ } },
      async save(ch) { try { const r = await VT.patch('/projects/' + this.pid, ch); const keep = this.p.description; this.p = r; this.p.description = r.description !== undefined ? r.description : keep; } catch (e) { this.p = await VT.get('/projects/' + this.pid); } },
      saveDesc() { if (this.descDraft !== null && this.descDraft !== this.p.description) { const v = this.descDraft; this.save({ description: v }); } },
      toggleLabel(id) { const ids = this.p.label_ids.includes(id) ? this.p.label_ids.filter((x) => x !== id) : [...this.p.label_ids, id]; this.save({ label_ids: ids }); },
      toggleMember(id) { const ids = this.p.member_ids.includes(id) ? this.p.member_ids.filter((x) => x !== id) : [...this.p.member_ids, id]; this.save({ member_ids: ids }); },
      async addMilestone() { const t = await VT.prompt(VT.t('new_milestone'), '', { placeholder: VT.t('title'), ok: VT.t('create'), danger: false }); if (!t || !t.trim()) return; await VT.post('/projects/' + this.pid + '/milestones', { title: t.trim() }); this.p = await VT.get('/projects/' + this.pid); },
      async patchMs(m, ch) { Object.assign(m, ch); await VT.patch('/milestones/' + m.id, ch); },
      async delMs(m) { if (!(await VT.confirm(VT.t('delete_milestone') + '?', m.title, VT.t('delete')))) return; await VT.del('/milestones/' + m.id); this.p.milestones = this.p.milestones.filter((x) => x.id !== m.id); },
      async addGoal() { const t = await VT.prompt(VT.t('new_goal'), '', { placeholder: VT.t('title'), ok: VT.t('create'), danger: false }); if (!t || !t.trim()) return; await VT.post('/projects/' + this.pid + '/goals', { title: t.trim() }); this.p = await VT.get('/projects/' + this.pid); },
      async patchGoal(g, ch) { Object.assign(g, ch); await VT.patch('/goals/' + g.id, ch); },
      async delGoal(g) { await VT.del('/goals/' + g.id); this.p.goals = this.p.goals.filter((x) => x.id !== g.id); },
      async upload(files) { if (!files || !files.length) return; const fd = new FormData(); Array.from(files).forEach((f) => fd.append('files[]', f)); await VT.api('POST', '/projects/' + this.pid + '/attachments', fd); this.files = await VT.get('/projects/' + this.pid + '/attachments'); VT.toast(VT.t('uploaded')); },
      async delFile(a) { if (!(await VT.confirm(VT.t('delete_file') + '?', a.filename, VT.t('delete')))) return; await VT.del('/attachments/' + a.id); this.files = this.files.filter((x) => x.id !== a.id); },
      async sendComment() { if (!VT.hasText(this.newComment)) return; const c = await VT.post('/projects/' + this.pid + '/comments', { body: this.newComment }); this.comments.push(c); this.newComment = ''; this.commentReset++; },
      async delComment(c) { await VT.del('/comments/' + c.id); this.comments = this.comments.filter((x) => x.id !== c.id); },
      async saveTemplate() { const n = await VT.prompt(VT.t('save_as_template'), this.p.name, { ok: VT.t('save'), danger: false }); if (!n || !n.trim()) return; await VT.post('/projects/' + this.pid + '/save-as-template', { name: n.trim() }); VT.meta(this.wid, true); VT.toast(VT.t('template_saved')); },
      async remove() { if (!(await VT.confirm(VT.t('delete_project') + '?', VT.t('delete_project_hint'), VT.t('delete')))) return; await VT.del('/projects/' + this.pid); location.href = VT.url('w/' + this.wid); },
    }));

    // ---------------- Workspace-Einstellungen
    Alpine.data('wsSettingsPage', (wid) => ({
      COLORS, KINDS: [['open', 'Offen'], ['active', 'In Arbeit'], ['done', 'Erledigt'], ['archived', 'Archiviert']], FTYPES: { text: 'Text', number: 'Zahl', date: 'Datum', select: 'Auswahl', checkbox: 'Kontrollkästchen', url: 'Link' },
      ws: null, meta: { members: [], statuses: [], labels: [], fields: [], templates: [] }, newMember: '', newStatus: '', newLabel: '', nf: { name: '', type: 'text', options: '' }, sDrag: null,
      async init() { await this.reload(); },
      async reload() { this.meta = await VT.meta(wid, true); this.ws = Object.assign({}, this.meta.workspace); },
      async saveWs(ch) { const r = await VT.patch('/workspaces/' + wid, ch); Object.assign(this.ws, r); VT.toast(VT.t('saved')); window.dispatchEvent(new CustomEvent('workspaces-changed')); },
      async addMember() { const r = await VT.post('/workspaces/' + wid + '/members', { email: this.newMember }); this.newMember = ''; VT.toast(r.status === 'added' ? VT.t('member_added') : VT.t('invitation_sent')); await this.reload(); },
      async removeMember(m) { if (!(await VT.confirm(m.name + ' ' + VT.t('remove_from_ws') + '?', VT.t('remove_member_hint'), VT.t('remove')))) return; await VT.del('/workspaces/' + wid + '/members/' + m.id); await this.reload(); },
      async saveStatus(s, ch) { Object.assign(s, ch); await VT.patch('/statuses/' + s.id, ch); VT.toast(VT.t('saved')); },
      async addStatus() { const n = this.newStatus.trim(); if (!n) return; await VT.post('/workspaces/' + wid + '/statuses', { name: n, color: COLORS[this.meta.statuses.length % COLORS.length], kind: 'active' }); this.newStatus = ''; await this.reload(); },
      async delStatus(s) { const others = this.meta.statuses.filter((x) => x.id !== s.id); if (!others.length) return VT.toast(VT.t('last_status'), 'error'); if (!(await VT.confirm(VT.t('delete_status') + '?', VT.t('delete_status_hint'), VT.t('delete')))) return; try { await VT.api('DELETE', '/statuses/' + s.id); await this.reload(); } catch (e) { /* Hinweis */ } },
      async sDrop(i) { if (this.sDrag === null || this.sDrag === i) return; const a = [...this.meta.statuses]; const [m] = a.splice(this.sDrag, 1); a.splice(i, 0, m); this.meta.statuses = a; this.sDrag = null; await VT.post('/workspaces/' + wid + '/statuses/reorder', { order: a.map((s) => s.id) }); },
      async addLabel() { const n = this.newLabel.trim(); if (!n) return; await VT.post('/workspaces/' + wid + '/labels', { name: n, color: COLORS[this.meta.labels.length % COLORS.length] }); this.newLabel = ''; await this.reload(); },
      async saveLabel(l, ch) { Object.assign(l, ch); await VT.patch('/labels/' + l.id, ch); },
      async delLabel(l) { if (!(await VT.confirm(VT.t('delete_label') + '?', l.name, VT.t('delete')))) return; await VT.del('/labels/' + l.id); await this.reload(); },
      async addField() { const o = this.nf.type === 'select' ? this.nf.options.split(',').map((x) => x.trim()).filter(Boolean) : []; if (this.nf.type === 'select' && !o.length) return VT.toast(VT.t('field_options_required'), 'error'); await VT.post('/workspaces/' + wid + '/fields', { name: this.nf.name.trim(), type: this.nf.type, options: o }); this.nf = { name: '', type: 'text', options: '' }; await this.reload(); },
      async delField(f) { if (!(await VT.confirm(VT.t('delete_field') + '?', f.name, VT.t('delete')))) return; await VT.del('/fields/' + f.id); await this.reload(); },
      async saveTpl(tp, ch) { Object.assign(tp, ch); await VT.patch('/templates/' + tp.id, ch); VT.toast(VT.t('saved')); },
      async dupTpl(tp) { await VT.post('/templates/' + tp.id + '/duplicate'); await this.reload(); },
      async delTpl(tp) { if (!(await VT.confirm(VT.t('delete_template') + '?', tp.name, VT.t('delete')))) return; await VT.del('/templates/' + tp.id); await this.reload(); },
      async deleteWs() { const n = await VT.prompt(VT.t('delete_workspace') + '?', '', { placeholder: this.ws.name, ok: VT.t('delete'), danger: true, text: VT.t('type_name_confirm') + ' „' + this.ws.name + '“' }); if (n === null) return; if (n.trim() !== this.ws.name) return VT.toast(VT.t('name_mismatch'), 'error'); await VT.del('/workspaces/' + wid); location.href = VT.url(''); },
    }));

    // ---------------- KI-Postfach
    Alpine.data('inboxPage', () => ({
      tab: 'drafts', status: 'pending', drafts: [], accounts: [], plan: [], formProjects: [], aiConfigured: false, projs: {}, mems: {}, loading: true, busy: false, form: null, testing: false, testMsg: { ok: false, text: '' },
      async init() { await Promise.all([this.loadDrafts(), this.loadAccounts()]); this.loading = false; },
      async loadDrafts() { const l = await VT.get('/drafts?status=' + this.status); l.forEach((d) => { d._show = false; d.priority = +d.priority; if (d.workspace_id) d.workspace_id = +d.workspace_id; this.ensure(d.workspace_id); }); this.drafts = l; },
      async ensure(wid) { if (!wid || this.projs[wid]) return; this.projs[wid] = []; const [p, m] = await Promise.all([VT.get('/workspaces/' + wid + '/projects'), VT.get('/workspaces/' + wid + '/members')]); this.projs[wid] = p; this.mems[wid] = m; },
      async loadPlan() { this.plan = await VT.get('/mail-plan-log', { silent: true }); },
      async loadFormProjects() { const w = this.form && this.form.default_workspace_id; this.formProjects = w ? (await VT.get('/workspaces/' + w + '/projects')).filter((p) => !['archived', 'completed'].includes(p.status)) : []; },
      async loadAccounts() { const r = await VT.get('/mail-accounts'); this.accounts = r.accounts; this.aiConfigured = r.ai_configured; },
      async saveDraft(d) { if (d.status !== 'pending') return; try { await VT.patch('/drafts/' + d.id, { title: d.title, description: d.description, priority: d.priority, due_date: d.due_date || null, workspace_id: d.workspace_id || null, project_id: d.project_id || null, assignee_id: d.assignee_id || null }); } catch (e) { /* Hinweis */ } },
      async setWs(d, v) { d.workspace_id = v ? +v : null; d.project_id = null; d.assignee_id = null; await this.ensure(d.workspace_id); await VT.patch('/drafts/' + d.id, { workspace_id: d.workspace_id }); },
      async setProject(d, v) { d.project_id = v ? +v : null; await this.saveDraft(d); },
      async approve(d) { try { await this.saveDraft(d); const r = await VT.post('/drafts/' + d.id + '/approve', {}); VT.toast(VT.t('task_created')); this.drafts = this.drafts.filter((x) => x.id !== d.id); VT.openTask(r.task_id); } catch (e) { /* Hinweis */ } },
      async reject(d) { if (!(await VT.confirm(VT.t('reject_draft') + '?', null, VT.t('reject')))) return; await VT.post('/drafts/' + d.id + '/reject'); this.drafts = this.drafts.filter((x) => x.id !== d.id); },
      async checkAll() { this.busy = true; try { for (const a of this.accounts.filter((x) => x.active)) await VT.post('/mail-accounts/' + a.id + '/check'); await this.loadAccounts(); await this.loadDrafts(); if (this.tab === 'plan') await this.loadPlan(); VT.toast(VT.t('check_done')); } catch (e) { /* Hinweis */ } finally { this.busy = false; } },
      async checkAccount(a) { try { const r = await VT.post('/mail-accounts/' + a.id + '/check'); VT.toast(r.new_mails + ' ' + VT.t('new_mails') + '. ' + (r.note || '')); await this.loadAccounts(); } catch (e) { await this.loadAccounts(); } },
      edit(a) { this.testMsg = { ok: false, text: '' }; this.form = a ? { ...a, password: '', address: a.address || '', default_workspace_id: a.default_workspace_id || '', default_project_id: a.default_project_id || '' } : { name: '', host: '', port: 993, encryption: 'ssl', username: '', address: '', password: '', folder: 'INBOX', mode: 'drafts', default_workspace_id: '', default_project_id: '', active: true }; this.formProjects = []; this.loadFormProjects(); },
      async saveAccount() { const f = this.form; const body = { name: f.name, host: f.host, port: f.port, encryption: f.encryption, username: f.username, folder: f.folder, default_workspace_id: f.default_workspace_id ? +f.default_workspace_id : null, default_project_id: f.mode === 'cc' && f.default_project_id ? +f.default_project_id : null, mode: f.mode, address: f.mode === 'cc' ? f.address : '', active: f.active }; if (f.password) body.password = f.password; try { if (f.id) await VT.patch('/mail-accounts/' + f.id, body); else await VT.post('/mail-accounts', body); this.form = null; await this.loadAccounts(); VT.toast(VT.t('saved')); } catch (e) { /* Hinweis */ } },
      async testAccount() { const f = this.form; this.testing = true; this.testMsg = { ok: false, text: '' }; try { const r = await VT.post('/mail-accounts/test', { host: f.host, port: f.port, encryption: f.encryption, username: f.username, password: f.password, folder: f.folder, id: f.id }, { silent: true }); this.testMsg = { ok: true, text: VT.t('connection_ok') + ' (' + r.exists + ' ' + VT.t('messages') + ')' }; } catch (e) { this.testMsg = { ok: false, text: e.message }; } finally { this.testing = false; } },
      async delAccount(a) { if (!(await VT.confirm(VT.t('delete_account') + '?', a.name, VT.t('delete')))) return; await VT.del('/mail-accounts/' + a.id); await this.loadAccounts(); },
    }));

    // ---------------- Einstellungen
    Alpine.data('settingsPage', (tab, isAdmin) => ({
      COLORS, tab: tab || 'profile', me: VT.me, isAdmin, profile: { name: VT.me.name, job_title: VT.me.job_title || '', color: VT.me.color, theme: (VT.me.prefs || {}).theme || 'default', email_notifications: (VT.me.prefs || {}).email !== false, email_mode: (VT.me.prefs || {}).email_mode || 'bundle', capacity_hours: (VT.me.prefs || {}).capacity_hours || 40 },
      invites: [], inv: { email: '', workspace_id: '' }, keys: [], newKey: '', createdKey: '', log: null, logRows: [], adm: null, users: [], audit: [], upd: null, hist: null, busy: false, smtpMsg: { ok: false, text: '', log: '' }, aiMsg: { ok: false, text: '' },
      get sections() { const s = [{ k: 'profile', label: 'Profil', icon: 'bx-user' }, { k: 'invites', label: 'Einladungen', icon: 'bx-user-plus' }, { k: 'api', label: 'API-Schlüssel', icon: 'bx-key' }, { k: 'memory', label: 'Assistent-Gedächtnis', icon: 'bx-brain' }]; if (this.isAdmin) s.push({ k: 'branding', label: 'Branding', icon: 'bx-palette' }, { k: 'smtp', label: 'E-Mail (SMTP)', icon: 'bx-mail-send' }, { k: 'ai', label: 'KI-Assistent', icon: 'bx-bot' }, { k: 'cron', label: 'Cron & System', icon: 'bx-time-five' }, { k: 'users', label: 'Benutzer', icon: 'bx-group' }, { k: 'audit', label: 'Audit-Log', icon: 'bx-shield-quarter' }, { k: 'update', label: 'Updates', icon: 'bx-cloud-download' }); return s; },
      async init() { this.$watch('tab', (v) => this.enter(v)); await this.enter(this.tab); },
      mem: [], rem: [], newMem: '', newRem: { remind_at: '', text: '', instruction: '', repeat: 'none' },
      async loadMemory() { [this.mem, this.rem] = await Promise.all([VT.get('/assistant/memories'), VT.get('/assistant/reminders')]); },
      async addMem() { if (!this.newMem.trim()) return; await VT.post('/assistant/memories', { body: this.newMem }); this.newMem = ''; await this.loadMemory(); },
      async delMem(m) { if (!(await VT.confirm(VT.t('mem_del_q'), m.body, VT.t('delete')))) return; await VT.del('/assistant/memories/' + m.id); await this.loadMemory(); },
      async addRem() { const r = this.newRem; if (!r.remind_at || !(r.text.trim() || r.instruction.trim())) return; await VT.post('/assistant/reminders', { remind_at: r.remind_at.replace('T', ' '), text: r.text, instruction: r.instruction, repeat: r.repeat }); this.newRem = { remind_at: '', text: '', instruction: '', repeat: 'none' }; await this.loadMemory(); },
      async delRem(r) { if (!(await VT.confirm(VT.t('rem_del_q'), r.text, VT.t('delete')))) return; await VT.del('/assistant/reminders/' + r.id); await this.loadMemory(); },
      repeatLabel(k) { return ({ none: VT.t('rem_once'), daily: VT.t('rem_daily'), weekdays: VT.t('rem_weekdays'), weekly: VT.t('rem_weekly'), monthly: VT.t('rem_monthly') })[k]; },
      go(k) { this.tab = k; const u = new URL(location.href); u.searchParams.set('tab', k); history.replaceState({}, '', u); },
      async enter(v) {
        try {
          if (v === 'invites') this.invites = await VT.get('/invitations');
          if (v === 'api') this.keys = await VT.get('/api-keys');
          if (v === 'memory') await this.loadMemory();
          if (this.isAdmin && ['branding', 'smtp', 'ai', 'cron', 'update'].includes(v) && !this.adm) this.adm = await VT.get('/admin/settings');
          if (this.isAdmin && v === 'users') this.users = await VT.get('/admin/users');
          if (this.isAdmin && v === 'audit') this.audit = await VT.get('/admin/audit?limit=150');
          if (this.isAdmin && v === 'update') { this.upd = await VT.get('/admin/update/check'); this.loadHistory(false); }
        } catch (e) { /* Hinweis */ }
      },
      async saveProfile() { const prefs = { theme: this.profile.theme, email: this.profile.email_notifications, email_mode: this.profile.email_mode, capacity_hours: this.profile.capacity_hours || 40 }; const r = await VT.patch('/me', { name: this.profile.name, job_title: this.profile.job_title, color: this.profile.color, prefs }); Object.assign(VT.me, r); this.me = VT.me; const mode = this.profile.theme === 'default' ? (VT.boot.brand_theme || 'system') : this.profile.theme; if (this.profile.theme !== 'default') document.documentElement.classList.toggle('dark', mode === 'dark' || (mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)); VT.toast(VT.t('saved')); },
      async uploadAvatar(file) { if (!file) return; const fd = new FormData(); fd.append('avatar', file); try { const r = await VT.api('POST', '/me/avatar', fd); VT.me.avatar = r.avatar + '?v=' + Date.now(); this.me = { ...VT.me }; VT.toast(VT.t('saved')); } catch (e) { /* Hinweis */ } },
      async invite() { try { await VT.post('/invitations', { email: this.inv.email, workspace_id: this.inv.workspace_id ? +this.inv.workspace_id : undefined }); VT.toast(VT.t('invitation_sent')); this.inv.email = ''; this.invites = await VT.get('/invitations'); } catch (e) { /* Hinweis */ } },
      async revokeInvite(i) { await VT.del('/invitations/' + i.id); this.invites = this.invites.filter((x) => x.id !== i.id); },
      async createKey() { const r = await VT.post('/api-keys', { name: this.newKey.trim() }); this.createdKey = r.key; this.newKey = ''; this.keys = await VT.get('/api-keys'); },
      async revokeKey(k) { if (!(await VT.confirm(VT.t('revoke_key') + '?', k.name, VT.t('revoke')))) return; await VT.del('/api-keys/' + k.id); this.keys = await VT.get('/api-keys'); },
      async showLog(k) { this.log = k; this.logRows = await VT.get('/api-keys/' + k.id + '/log'); },
      async saveAdmin(part) { this.busy = true; try { const body = {}; body[part] = part === 'branding' ? this.pickBranding() : this.adm[part]; if (part === 'smtp') { body.smtp = { ...this.adm.smtp }; delete body.smtp.has_pass; } if (part === 'ai') { body.ai = { ...this.adm.ai }; delete body.ai.has_key; } this.adm = await VT.patch('/admin/settings', body); VT.toast(VT.t('saved')); } catch (e) { /* Hinweis */ } finally { this.busy = false; } },
      pickBranding() { const o = {}; ['brand_name', 'brand_primary', 'brand_secondary', 'brand_accent', 'brand_bg_light', 'brand_bg_dark', 'brand_theme', 'brand_radius', 'brand_footer', 'brand_mail_sender', 'brand_mail_footer'].forEach((k) => (o[k] = this.adm.branding[k])); return o; },
      async brandUpload(kind, file) { if (!file) return; const fd = new FormData(); fd.append('file', file); try { this.adm = await VT.api('POST', '/admin/branding/' + kind, fd); VT.toast(VT.t('saved')); } catch (e) { /* Hinweis */ } },
      async brandRemove(kind) { this.adm = await VT.post('/admin/branding/' + kind, { remove: true }); },
      async smtpTest() { this.busy = true; this.smtpMsg = { ok: false, text: '', log: '' }; try { await this.saveAdmin('smtp'); const r = await VT.post('/admin/smtp-test', { to: VT.me.email }, { silent: true }); this.smtpMsg = { ok: true, text: VT.t('test_mail_sent') + ' ' + r.to, log: '' }; } catch (e) { this.smtpMsg = { ok: false, text: e.message, log: (e.data && e.data.log) ? [].concat(e.data.log).join('\n') : '' }; } finally { this.busy = false; } },
      addModel() { const id = Array.from(crypto.getRandomValues(new Uint8Array(4))).map((b) => b.toString(16).padStart(2, '0')).join(''); this.adm.ai.models.push({ id, name: '', model: '', endpoint: '', key: '', has_key: false }); },
      removeModel(i) { const m = this.adm.ai.models[i]; Object.keys(this.adm.ai.purposes).forEach((k) => { if (this.adm.ai.purposes[k] === m.id) this.adm.ai.purposes[k] = ''; }); this.adm.ai.models.splice(i, 1); },
      async testModel(m) { this.busy = true; this.aiMsg = { ok: false, text: '' }; try { await this.saveAdmin('ai'); const r = await VT.post('/admin/ai-test', { model_id: m.id }, { silent: true }); this.aiMsg = { ok: true, text: (m.name || m.model) + ': ' + VT.t('connection_ok') + ': ' + r.reply }; } catch (e) { this.aiMsg = { ok: false, text: e.message }; } finally { this.busy = false; } },
      async aiTest() { this.busy = true; this.aiMsg = { ok: false, text: '' }; try { await this.saveAdmin('ai'); const r = await VT.post('/admin/ai-test', {}, { silent: true }); this.aiMsg = { ok: true, text: VT.t('connection_ok') + ': ' + r.reply }; } catch (e) { this.aiMsg = { ok: false, text: e.message }; } finally { this.busy = false; } },
      async rotateCron() { if (!(await VT.confirm(VT.t('rotate_secret') + '?', VT.t('rotate_hint'), VT.t('rotate'), false))) return; this.adm.cron = await VT.post('/admin/cron-secret'); },
      async userSet(u, ch) { await VT.patch('/admin/users/' + u.id, ch); Object.assign(u, ch); },
      async loadHistory(force) { try { this.hist = await VT.get('/admin/update/history' + (force ? '?force=1' : ''), { silent: true }); } catch (e) { this.hist = { releases: [], source: 'local' }; } },
      async checkUpdate(force) { this.busy = true; try { this.upd = await VT.get('/admin/update/check' + (force ? '?force=1' : '')); this.loadHistory(force); } catch (e) { /* Hinweis */ } finally { this.busy = false; } },
      async setChannel(c) { this.busy = true; try { this.upd = await VT.post('/admin/update/channel', { channel: c }); this.hist = null; this.loadHistory(false); VT.toast(VT.t('channel_changed')); } catch (e) { await this.checkUpdate(false); } finally { this.busy = false; } },
      async runUpdate() { if (!(await VT.confirm(VT.t('start_update') + '?', VT.t('update_confirm'), VT.t('start_update'), false))) return; this.busy = true; try { const r = await VT.post('/admin/update/run', {}); VT.toast(VT.t('update_done') + ' ' + (r.version || '')); setTimeout(() => location.reload(), 1500); } catch (e) { this.busy = false; } },
      async rollback() { if (!(await VT.confirm(VT.t('rollback') + '?', VT.t('rollback_hint'), VT.t('rollback')))) return; this.busy = true; try { await VT.post('/admin/update/rollback', {}); VT.toast(VT.t('rollback_done')); setTimeout(() => location.reload(), 1500); } catch (e) { this.busy = false; } },
    }));
  });
})();
