/* VylarisTasks – Aufgabenansichten: Liste, Gruppiert, Board, Zeitleiste, Struktur, Abhängigkeiten */
(function () {
  'use strict';
  const LS = {
    get(k) { try { return JSON.parse(localStorage.getItem(k)); } catch (e) { return null; } },
    set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* Speicher nicht verfügbar */ } },
  };
  const VIEWS = [
    { k: 'list', label: 'Liste', icon: 'bx-list-ul' },
    { k: 'board', label: 'Board', icon: 'bx-columns' },
    { k: 'timeline', label: 'Zeitleiste', icon: 'bx-bar-chart-alt' },
    { k: 'structure', label: 'Struktur', icon: 'bx-sitemap' },
    { k: 'deps', label: 'Abhängigkeiten', icon: 'bx-git-merge' },
  ];

  document.addEventListener('alpine:init', () => {
    Alpine.data('taskViews', (cfg) => ({
      cfg, VIEWS, tasks: [], metas: {}, projects: {}, loading: true, error: false,
      view: 'list', group: 'none', sortBy: 'manual', sortDir: 'asc', showDone: true, showSub: false,
      f: { q: '', status_id: '', assignee_id: '', priority: '', label_id: '', project_id: '' },
      collapsed: {}, sel: {}, savedViews: [], zoom: 'week', menu: { show: false, x: 0, y: 0, items: [] },
      quick: '', quickProject: '', edit: null, dragId: null, drop: null, _reload: null, gantt: null, filtersOpen: false,

      get key() { return 'vt-view-' + cfg.scope + '-' + (cfg.id || 0); },
      get single() { return cfg.scope !== 'mine'; },
      get statuses() { const m = this.metas[cfg.wid]; return m ? m.statuses : []; },
      get members() { const m = this.metas[cfg.wid]; return m ? m.members : this.allMembers; },
      get labels() { const m = this.metas[cfg.wid]; return m ? m.labels : []; },
      get allMembers() { const o = {}; Object.values(this.metas).forEach((m) => m.members.forEach((u) => (o[u.id] = u))); return Object.values(o); },
      statusOf(id) { for (const w in this.metas) { const s = this.metas[w].statuses.find((x) => x.id === id); if (s) return s; } return { id, name: '–', color: '#94a3b8', kind: 'open' }; },
      mem(id) { return this.allMembers.find((m) => m.id === id); },
      lab(id) { for (const w in this.metas) { const l = this.metas[w].labels.find((x) => x.id === id); if (l) return l; } return null; },
      proj(id) { return this.projects[id] || { name: '–', color: '#94a3b8' }; },
      isDone(t) { return !!t.completed_at || this.statusOf(t.status_id).kind === 'done'; },
      isArchived(t) { return t.archived || this.statusOf(t.status_id).kind === 'archived'; },

      async init() {
        const saved = LS.get(this.key); if (saved) { ['view', 'group', 'sortBy', 'sortDir', 'showDone', 'showSub', 'zoom'].forEach((k) => { if (saved[k] !== undefined) this[k] = saved[k]; }); if (saved.f) Object.assign(this.f, saved.f); }
        if (!this.single && ['board'].includes(this.view)) this.view = 'list';
        ['view', 'group', 'sortBy', 'sortDir', 'showDone', 'showSub', 'zoom', 'f'].forEach((k) => this.$watch(k, () => this.persist()));
        window.addEventListener('task-changed', (e) => this.onChanged(e.detail));
        window.addEventListener('task-created', () => this.reloadSoon());
        window.addEventListener('task-removed', (e) => { this.tasks = this.tasks.filter((t) => t.id !== e.detail); this.reloadSoon(); });
        window.addEventListener('quick-add', () => { const el = this.$root.querySelector('[data-quick]'); if (el) el.focus(); });
        document.addEventListener('click', () => (this.menu.show = false));
        await this.load();
      },
      persist() { LS.set(this.key, { view: this.view, group: this.group, sortBy: this.sortBy, sortDir: this.sortDir, showDone: this.showDone, showSub: this.showSub, zoom: this.zoom, f: this.f }); },
      async load() {
        try {
          const path = cfg.scope === 'project' ? '/projects/' + cfg.id + '/tasks' : cfg.scope === 'workspace' ? '/workspaces/' + cfg.id + '/tasks' : '/tasks?open=0';
          const [tasks, ws] = await Promise.all([VT.get(path), cfg.scope === 'mine' ? Promise.resolve(VT.boot.workspaces) : Promise.resolve([{ id: cfg.wid }])]);
          for (const w of ws) { if (!this.metas[w.id]) this.metas[w.id] = await VT.meta(w.id); const ps = await VT.get('/workspaces/' + w.id + '/projects'); ps.forEach((p) => (this.projects[p.id] = p)); }
          this.tasks = tasks; this.error = false;
          if (this.single) this.savedViews = (this.metas[cfg.wid].views || []).filter((v) => !cfg.pid || v.project_id === cfg.pid || !v.project_id);
          if (!this.quickProject) { const ids = Object.keys(this.projects); this.quickProject = cfg.pid || (ids[0] || ''); }
        } catch (e) { this.error = true; } finally { this.loading = false; }
      },
      reloadSoon() { clearTimeout(this._reload); this._reload = setTimeout(() => this.load(), 350); },
      onChanged(t) { const i = this.tasks.findIndex((x) => x.id === t.id); if (i >= 0) this.tasks[i] = Object.assign({}, this.tasks[i], t); this.reloadSoon(); },

      // ---------- Filter / Sortierung / Gruppierung
      get activeFilters() { return Object.entries(this.f).filter(([k, v]) => v !== '' && v !== null).length + (this.showDone ? 0 : 1); },
      resetFilters() { Object.keys(this.f).forEach((k) => (this.f[k] = '')); this.showDone = true; },
      matches(t) {
        const f = this.f; if (this.isArchived(t)) return false; if (!this.showDone && this.isDone(t)) return false;
        if (f.status_id !== '' && t.status_id !== +f.status_id) return false;
        if (f.assignee_id !== '') { if (f.assignee_id === '0' ? t.assignee_id !== null : t.assignee_id !== +f.assignee_id) return false; }
        if (f.priority !== '' && t.priority !== +f.priority) return false;
        if (f.label_id !== '' && !t.label_ids.includes(+f.label_id)) return false;
        if (f.project_id !== '' && t.project_id !== +f.project_id) return false;
        if (f.q && !t.title.toLowerCase().includes(f.q.toLowerCase())) return false;
        return true;
      },
      cmp(a, b) {
        const d = this.sortDir === 'desc' ? -1 : 1; let r = 0;
        switch (this.sortBy) {
          case 'due': r = (a.due_date || '9999') < (b.due_date || '9999') ? -1 : (a.due_date || '9999') > (b.due_date || '9999') ? 1 : 0; break;
          case 'priority': r = b.priority - a.priority; break;
          case 'title': r = a.title.localeCompare(b.title, 'de'); break;
          case 'status': r = this.statusOf(a.status_id).position - this.statusOf(b.status_id).position; break;
          case 'created': r = a.created_at < b.created_at ? -1 : 1; break;
          case 'updated': r = a.updated_at < b.updated_at ? -1 : 1; break;
          default: r = a.position - b.position;
        }
        return r * d || a.id - b.id;
      },
      get visible() { return this.tasks.filter((t) => this.matches(t)); },
      get childrenMap() { const m = {}; const ids = new Set(this.visible.map((t) => t.id)); this.visible.forEach((t) => { const p = t.parent_id && ids.has(t.parent_id) ? t.parent_id : 0; (m[p] = m[p] || []).push(t); }); Object.values(m).forEach((a) => a.sort((x, y) => this.cmp(x, y))); return m; },
      treeRows(list) {
        const ids = new Set(list.map((t) => t.id)); const m = {}; list.forEach((t) => { const p = t.parent_id && ids.has(t.parent_id) ? t.parent_id : 0; (m[p] = m[p] || []).push(t); });
        Object.values(m).forEach((a) => a.sort((x, y) => this.cmp(x, y))); const out = [];
        const walk = (pid, depth) => (m[pid] || []).forEach((t) => { const kids = m[t.id] || []; out.push({ t, depth, kids: kids.length, open: !this.collapsed[t.id] }); if (kids.length && !this.collapsed[t.id]) walk(t.id, depth + 1); });
        walk(0, 0); return out;
      },
      get groups() {
        const vis = this.visible; const g = this.group;
        if (g === 'none') return [{ key: 'all', label: '', rows: this.treeRows(vis), count: vis.length }];
        const defs = [];
        if (g === 'status') this.allStatuses().forEach((s) => defs.push({ key: 's' + s.id, label: s.name, color: s.color, f: (t) => t.status_id === s.id }));
        else if (g === 'assignee') { this.members.forEach((u) => defs.push({ key: 'u' + u.id, label: u.name, user: u, f: (t) => t.assignee_id === u.id })); defs.push({ key: 'u0', label: 'Nicht zugewiesen', f: (t) => t.assignee_id === null }); }
        else if (g === 'priority') [4, 3, 2, 1, 0].forEach((p) => defs.push({ key: 'p' + p, label: VT.prio(p).label, color: VT.prio(p).color, f: (t) => t.priority === p }));
        else if (g === 'due') { const td = VT.today(), wk = VT.addDays(td, 7); defs.push({ key: 'd1', label: 'Überfällig', color: '#ef4444', f: (t) => t.due_date && t.due_date < td && !this.isDone(t) }, { key: 'd2', label: 'Heute', color: '#f59e0b', f: (t) => t.due_date === td }, { key: 'd3', label: 'Diese Woche', color: '#6366f1', f: (t) => t.due_date > td && t.due_date <= wk }, { key: 'd4', label: 'Später', color: '#0ea5e9', f: (t) => t.due_date > wk }, { key: 'd5', label: 'Ohne Datum', color: '#94a3b8', f: (t) => !t.due_date }, { key: 'd6', label: 'Überfällig (erledigt)', color: '#94a3b8', f: (t) => t.due_date && t.due_date < td && this.isDone(t) }); }
        else if (g === 'label') { this.labelsAll().forEach((l) => defs.push({ key: 'l' + l.id, label: l.name, color: l.color, f: (t) => t.label_ids.includes(l.id) })); defs.push({ key: 'l0', label: 'Ohne Label', f: (t) => !t.label_ids.length }); }
        else if (g === 'project') Object.values(this.projects).forEach((p) => defs.push({ key: 'pr' + p.id, label: p.name, color: p.color, f: (t) => t.project_id === p.id }));
        const used = new Set(); const out = [];
        defs.forEach((d) => { let ts = vis.filter(d.f); if (g === 'due' || g === 'label') ts = ts.filter((t) => !used.has(t.id)); ts.forEach((t) => used.add(t.id)); ts.sort((a, b) => this.cmp(a, b)); if (ts.length || ['status', 'priority'].includes(g)) out.push({ key: d.key, label: d.label, color: d.color, user: d.user, rows: ts.map((t) => ({ t, depth: 0, kids: 0, open: true })), count: ts.length }); });
        return out;
      },
      allStatuses() { if (this.single) return this.statuses; const seen = {}; const out = []; Object.values(this.metas).forEach((m) => m.statuses.forEach((s) => { const k = s.name; if (!seen[k]) { seen[k] = 1; out.push(s); } })); return out; },
      labelsAll() { const o = []; Object.values(this.metas).forEach((m) => m.labels.forEach((l) => o.push(l))); return o; },
      toggleCollapse(id) { this.collapsed[id] = !this.collapsed[id]; },
      toggleGroup(k) { this.collapsed['g' + k] = !this.collapsed['g' + k]; },

      // ---------- Aktionen
      async patchTask(t, changes) {
        const old = Object.assign({}, t); Object.assign(t, changes);
        try { const r = await VT.patch('/tasks/' + t.id, changes); Object.assign(t, r); this.reloadSoon(); } catch (e) { Object.assign(t, old); }
      },
      toggleDone(t) { const sts = this.metas[t.workspace_id].statuses; const done = sts.find((s) => s.kind === 'done'), open = sts.find((s) => s.kind === 'open'); this.patchTask(t, { status_id: (this.isDone(t) ? open : done).id }); },
      async addQuick(parentId) {
        const title = (this.quick || '').trim(); if (!title) return; const pid = cfg.pid || +this.quickProject; if (!pid) return VT.toast(VT.t('choose_project'), 'error');
        const body = { title }; if (parentId) body.parent_id = parentId; if (this.f.status_id !== '') body.status_id = +this.f.status_id; if (cfg.scope === 'mine') body.assignee_id = VT.me.id;
        try { const t = await VT.post('/projects/' + pid + '/tasks', body); this.quick = ''; await this.load(); VT.toast(VT.t('task_created')); } catch (e) { /* Hinweis */ }
      },
      async addToColumn(status, text, lane) {
        text = (text || '').trim(); if (!text) return; const pid = cfg.pid || +this.quickProject; if (!pid) return VT.toast(VT.t('choose_project'), 'error');
        const body = { title: text, status_id: status.id }; if (lane && lane.assignee !== undefined && lane.assignee !== null) body.assignee_id = lane.assignee; if (lane && lane.priority !== undefined) body.priority = lane.priority;
        await VT.post('/projects/' + pid + '/tasks', body); await this.load();
      },
      startEdit(t) { this.edit = { id: t.id, title: t.title }; this.$nextTick(() => { const el = this.$root.querySelector('[data-edit]'); el && el.focus() && el.select(); }); },
      async saveEdit() { const e = this.edit; if (!e) return; this.edit = null; const t = this.tasks.find((x) => x.id === e.id); if (!t || !e.title.trim() || e.title.trim() === t.title) return; this.patchTask(t, { title: e.title.trim() }); },
      popup(ev, items) {
        ev.preventDefault(); ev.stopPropagation(); const x = ev.clientX || (ev.target.getBoundingClientRect().left), y = ev.clientY || (ev.target.getBoundingClientRect().bottom);
        this.menu = { show: true, x: Math.min(x, innerWidth - 230), y: Math.min(y, innerHeight - 40 - items.length * 34), items };
      },
      statusMenu(ev, t) { this.popup(ev, this.metas[t.workspace_id].statuses.map((s) => ({ label: s.name, color: s.color, active: s.id === t.status_id, fn: () => this.patchTask(t, { status_id: s.id }) }))); },
      prioMenu(ev, t) { this.popup(ev, VT.PRIO.map((p) => ({ label: p.label, icon: p.icon, color: p.color, active: p.v === t.priority, fn: () => this.patchTask(t, { priority: p.v }) }))); },
      assigneeMenu(ev, t) { this.popup(ev, [{ label: 'Nicht zugewiesen', icon: 'bx-user-x', active: t.assignee_id === null, fn: () => this.patchTask(t, { assignee_id: null }) }, ...this.metas[t.workspace_id].members.map((m) => ({ label: m.name, user: m, active: m.id === t.assignee_id, fn: () => this.patchTask(t, { assignee_id: m.id }) }))]); },
      rowMenu(ev, t) {
        const sts = this.metas[t.workspace_id].statuses;
        this.popup(ev, [
          { label: 'Öffnen', icon: 'bx-expand-alt', fn: () => VT.openTask(t.id) },
          { label: this.isDone(t) ? 'Wieder öffnen' : 'Als erledigt markieren', icon: 'bx-check', fn: () => this.toggleDone(t) },
          { sep: true }, { head: 'Status' }, ...sts.map((s) => ({ label: s.name, color: s.color, active: s.id === t.status_id, fn: () => this.patchTask(t, { status_id: s.id }) })),
          { sep: true }, { head: 'Priorität' }, ...VT.PRIO.map((p) => ({ label: p.label, icon: p.icon, color: p.color, active: p.v === t.priority, fn: () => this.patchTask(t, { priority: p.v }) })),
          { sep: true }, { label: 'Unteraufgabe hinzufügen', icon: 'bx-subdirectory-right', fn: async () => { const n = await VT.prompt('Unteraufgabe', '', { ok: 'Erstellen', danger: false, placeholder: 'Titel' }); if (n && n.trim()) { await VT.post('/projects/' + t.project_id + '/tasks', { title: n.trim(), parent_id: t.id }); this.load(); } } },
          { label: 'Link kopieren', icon: 'bx-link', fn: () => VT.copy(location.origin + VT.url('w/' + t.workspace_id + '/p/' + t.project_id + '?task=' + t.id)).then(() => VT.toast(VT.t('link_copied'))) },
          { sep: true }, { label: 'Löschen', icon: 'bx-trash', danger: true, fn: async () => { if (await VT.confirm('Aufgabe löschen?', 'Unteraufgaben werden ebenfalls gelöscht.', 'Löschen')) { await VT.del('/tasks/' + t.id); this.load(); } } },
        ]);
      },

      // ---------- Mehrfachauswahl
      get selIds() { return Object.keys(this.sel).filter((k) => this.sel[k]).map(Number); },
      clearSel() { this.sel = {}; },
      async bulk(changes) { try { await VT.post('/tasks/bulk', { ids: this.selIds, changes }); this.clearSel(); await this.load(); VT.toast(VT.t('saved')); } catch (e) { /* Hinweis */ } },
      async bulkDelete() { if (!(await VT.confirm(this.selIds.length + ' Aufgaben löschen?', null, 'Löschen'))) return; await VT.post('/tasks/bulk', { ids: this.selIds, delete: true }); this.clearSel(); await this.load(); },

      // ---------- Drag & Drop (Liste)
      dragStart(ev, t) { this.dragId = t.id; ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData('text/plain', String(t.id)); },
      dragEnd() { this.dragId = null; this.drop = null; },
      dragOverRow(ev, t) {
        if (!this.dragId || this.dragId === t.id) return; ev.preventDefault(); const r = ev.currentTarget.getBoundingClientRect(); const y = (ev.clientY - r.top) / r.height;
        this.drop = { id: t.id, pos: y < 0.28 ? 'before' : y > 0.72 ? 'after' : 'into' };
      },
      async dropRow(ev, t) {
        ev.preventDefault(); const id = this.dragId, d = this.drop; this.dragEnd(); if (!id || !d || id === t.id) return;
        const dragged = this.tasks.find((x) => x.id === id); if (!dragged || dragged.project_id !== t.project_id) return VT.toast(VT.t('same_project_only'), 'error');
        const body = {};
        if (d.pos === 'into') body.parent_id = t.id;
        else {
          body.parent_id = t.parent_id;
          const sibs = this.tasks.filter((x) => x.parent_id === t.parent_id && x.project_id === t.project_id && x.id !== id).sort((a, b) => a.position - b.position); const i = sibs.findIndex((x) => x.id === t.id);
          if (d.pos === 'before') { body.after_id = t.id; if (sibs[i - 1]) body.before_id = sibs[i - 1].id; } else { body.before_id = t.id; if (sibs[i + 1]) body.after_id = sibs[i + 1].id; }
          if (this.group === 'status') body.status_id = t.status_id;
          if (this.group === 'priority') body.priority = t.priority;
          if (this.group === 'assignee') body.assignee_id = t.assignee_id;
        }
        try { await VT.post('/tasks/' + id + '/move', body); if (this.sortBy !== 'manual') { this.sortBy = 'manual'; this.sortDir = 'asc'; } await this.load(); } catch (e) { /* Hinweis */ }
      },

      // ---------- Board
      get lanes() {
        const g = this.group; const vis = this.boardTasks;
        if (g === 'assignee') return [...this.members.map((u) => ({ key: 'u' + u.id, label: u.name, user: u, assignee: u.id, f: (t) => t.assignee_id === u.id })), { key: 'u0', label: 'Nicht zugewiesen', assignee: null, f: (t) => t.assignee_id === null }].filter((l) => vis.some(l.f));
        if (g === 'priority') return [4, 3, 2, 1, 0].map((p) => ({ key: 'p' + p, label: VT.prio(p).label, color: VT.prio(p).color, priority: p, f: (t) => t.priority === p })).filter((l) => vis.some(l.f));
        return [{ key: 'all', label: '', f: () => true }];
      },
      get boardTasks() { return this.visible.filter((t) => this.showSub || !t.parent_id || !this.tasks.some((x) => x.id === t.parent_id)); },
      get columns() { return this.statuses.filter((s) => s.kind !== 'archived'); },
      cellTasks(st, lane) { return this.boardTasks.filter((t) => t.status_id === st.id && lane.f(t)).sort((a, b) => this.cmp(a, b)); },
      cardDrag(ev, t) { this.dragId = t.id; ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData('text/plain', String(t.id)); ev.currentTarget.classList.add('dragging'); },
      cardEnd(ev) { ev.currentTarget && ev.currentTarget.classList.remove('dragging'); this.dragId = null; this.drop = null; },
      cellOver(ev, st, lane, before) { if (!this.dragId) return; ev.preventDefault(); ev.stopPropagation(); this.drop = { col: st.id + ':' + lane.key, before: before ? before.id : null }; },
      async cellDrop(ev, st, lane, list) {
        ev.preventDefault(); const id = this.dragId, d = this.drop; this.dragEnd(); if (!id) return; const t = this.tasks.find((x) => x.id === id); if (!t) return;
        const body = { status_id: st.id }; if (lane.assignee !== undefined) body.assignee_id = lane.assignee; if (lane.priority !== undefined) body.priority = lane.priority;
        const others = list.filter((x) => x.id !== id); let idx = others.length; if (d && d.before) { idx = others.findIndex((x) => x.id === d.before); if (idx < 0) idx = others.length; }
        const prev = others[idx - 1], next = others[idx]; if (prev) body.before_id = prev.id; if (next) body.after_id = next.id; body.parent_id = t.parent_id;
        const old = Object.assign({}, t); t.status_id = st.id;
        try { await VT.post('/tasks/' + id + '/move', body); await this.load(); } catch (e) { Object.assign(t, old); await this.load(); }
      },

      // ---------- Zeitleiste
      get dayW() { return { day: 38, week: 16, month: 6 }[this.zoom]; },
      get ganttRows() { return this.treeRows(this.visible).filter((r) => r.t.start_date || r.t.due_date); },
      get ganttRange() {
        const dates = this.ganttRows.flatMap((r) => [r.t.start_date, r.t.due_date]).filter(Boolean); const td = VT.today(); dates.push(td);
        let min = dates.reduce((a, b) => (a < b ? a : b)), max = dates.reduce((a, b) => (a > b ? a : b)); min = VT.addDays(min, -5); max = VT.addDays(max, 14); return { min, max, days: VT.daysBetween(min, max) + 1 };
      },
      barOf(t) { const s = t.start_date || t.due_date, e = t.due_date || t.start_date; const r = this.ganttRange; const x = VT.daysBetween(r.min, s) * this.dayW; const w = (VT.daysBetween(s, e) + 1) * this.dayW; return { x, w: Math.max(w, this.dayW * 0.6) }; },
      get ganttHeader() {
        const r = this.ganttRange; const months = [], days = []; let cur = null;
        for (let i = 0; i < r.days; i++) { const d = VT.parseDate(VT.addDays(r.min, i)); const mk = d.getFullYear() + '-' + d.getMonth(); if (!cur || cur.k !== mk) { cur = { k: mk, label: d.toLocaleDateString('de-CH', { month: 'long', year: 'numeric' }), w: 0 }; months.push(cur); } cur.w += this.dayW; if (this.zoom !== 'month' || d.getDay() === 1) days.push({ x: i * this.dayW, label: this.zoom === 'month' ? d.getDate() : d.getDate(), we: d.getDay() === 0 || d.getDay() === 6, wd: d.toLocaleDateString('de-CH', { weekday: 'short' }).slice(0, 2) }); }
        return { months, days };
      },
      get todayX() { return VT.daysBetween(this.ganttRange.min, VT.today()) * this.dayW + this.dayW / 2; },
      ganttArrows() {
        const rows = this.ganttRows; const idx = {}; rows.forEach((r, i) => (idx[r.t.id] = i)); const H = 36; let s = '';
        rows.forEach((r, i) => (r.t.depends_on || []).forEach((d) => { if (idx[d] === undefined) return; const from = rows[idx[d]].t, to = r.t; const fb = this.barOf(from), tb = this.barOf(to); const x1 = fb.x + fb.w, y1 = idx[d] * H + H / 2, x2 = tb.x, y2 = i * H + H / 2; const mx = Math.max(x1 + 10, x2 - 10); const late = x2 < x1; s += '<path d="M' + x1 + ' ' + y1 + ' H' + mx + ' V' + y2 + ' H' + (x2 - 2) + '" fill="none" stroke="' + (late ? '#ef4444' : 'rgb(var(--mute))') + '" stroke-width="1.4" marker-end="url(#ar)"/>'; }));
        return '<svg width="' + this.ganttRange.days * this.dayW + '" height="' + rows.length * H + '" class="pointer-events-none absolute left-0 top-0"><defs><marker id="ar" markerWidth="7" markerHeight="7" refX="6" refY="3.5" orient="auto"><path d="M0 0 L7 3.5 L0 7 z" fill="rgb(var(--mute))"/></marker></defs>' + s + '</svg>';
      },
      ganttDown(ev, t, mode) {
        ev.preventDefault(); ev.stopPropagation(); const startX = ev.clientX; const s0 = t.start_date || t.due_date, e0 = t.due_date || t.start_date; let delta = 0; const bar = ev.currentTarget.closest('[data-bar]');
        const move = (e) => { delta = Math.round((e.clientX - startX) / this.dayW); const b = this.barOf(t); if (mode === 'move') bar.style.transform = 'translateX(' + delta * this.dayW + 'px)'; else bar.style.width = Math.max(this.dayW * 0.6, b.w + delta * this.dayW) + 'px'; };
        const up = async () => { window.removeEventListener('mousemove', move); window.removeEventListener('mouseup', up); bar.style.transform = ''; if (!delta) return; let ns = s0, ne = e0; if (mode === 'move') { ns = VT.addDays(s0, delta); ne = VT.addDays(e0, delta); } else { ne = VT.addDays(e0, delta); if (ne < s0) ne = s0; } this.patchTask(t, { start_date: t.start_date || mode === 'move' ? ns : t.start_date, due_date: ne }); };
        window.addEventListener('mousemove', move); window.addEventListener('mouseup', up);
      },
      scrollToToday() { const el = this.$root.querySelector('[data-gantt-scroll]'); if (el) el.scrollLeft = Math.max(0, this.todayX - el.clientWidth / 3); },

      // ---------- Struktur-Graph (SVG)
      structureSvg() {
        const vis = this.visible; const ids = new Set(vis.map((t) => t.id)); const kids = {}; vis.forEach((t) => { const p = t.parent_id && ids.has(t.parent_id) ? t.parent_id : 0; (kids[p] = kids[p] || []).push(t); }); Object.values(kids).forEach((a) => a.sort((x, y) => x.position - y.position));
        const W = 230, H = 46, GX = 54, GY = 14; let y = 0; const pos = {}; let maxX = 0;
        const layout = (t, depth) => { const ch = this.collapsed['s' + t.id] ? [] : kids[t.id] || []; let top; if (!ch.length) { top = y; y += H + GY; } else { const ys = ch.map((c) => layout(c, depth + 1)); top = (ys[0] + ys[ys.length - 1]) / 2; } pos[t.id] = { x: depth * (W + GX), y: top, t, kids: (kids[t.id] || []).length }; maxX = Math.max(maxX, depth * (W + GX) + W); return top; };
        (kids[0] || []).forEach((t) => layout(t, 0)); if (!Object.keys(pos).length) return '';
        let edges = '', nodes = '';
        Object.values(pos).forEach((p) => { const t = p.t; if (t.parent_id && pos[t.parent_id]) { const a = pos[t.parent_id]; const x1 = a.x + W, y1 = a.y + H / 2, x2 = p.x, y2 = p.y + H / 2, mx = (x1 + x2) / 2; edges += '<path d="M' + x1 + ' ' + y1 + ' C' + mx + ' ' + y1 + ' ' + mx + ' ' + y2 + ' ' + x2 + ' ' + y2 + '" fill="none" stroke="rgb(var(--line))" stroke-width="1.6"/>'; } });
        Object.values(pos).forEach((p) => {
          const t = p.t, st = this.statusOf(t.status_id), done = this.isDone(t); const title = t.title.length > 26 ? t.title.slice(0, 25) + '…' : t.title;
          nodes += '<g data-id="' + t.id + '" class="cursor-pointer" transform="translate(' + p.x + ',' + p.y + ')"><rect width="' + W + '" height="' + H + '" rx="10" fill="rgb(var(--surface))" stroke="rgb(var(--line))"/><rect x="0" y="0" width="5" height="' + H + '" rx="2" fill="' + st.color + '"/><text x="16" y="19" font-size="13" font-weight="600" fill="rgb(var(--ink))"' + (done ? ' text-decoration="line-through" opacity=".6"' : '') + '>' + VT.esc(title) + '</text><rect x="16" y="30" width="' + (W - 60) + '" height="5" rx="2.5" fill="rgb(var(--sunken))"/><rect x="16" y="30" width="' + Math.max(0, (W - 60) * t.progress / 100) + '" height="5" rx="2.5" fill="' + st.color + '"/><text x="' + (W - 36) + '" y="36" font-size="10" fill="rgb(var(--mute))">' + t.progress + '%</text>' + (p.kids ? '<g data-toggle="' + t.id + '"><circle cx="' + W + '" cy="' + H / 2 + '" r="9" fill="rgb(var(--surface))" stroke="rgb(var(--line))"/><text x="' + W + '" y="' + (H / 2 + 4) + '" font-size="11" text-anchor="middle" fill="rgb(var(--mute))">' + (this.collapsed['s' + t.id] ? '+' + p.kids : '–') + '</text></g>' : '') + '</g>';
        });
        return '<svg width="' + (maxX + 40) + '" height="' + (y + 20) + '" xmlns="http://www.w3.org/2000/svg" font-family="Inter Variable, sans-serif">' + edges + nodes + '</svg>';
      },
      svgClick(ev) { const tg = ev.target.closest('[data-toggle]'); if (tg) { const id = tg.dataset.toggle; this.collapsed['s' + id] = !this.collapsed['s' + id]; return; } const g = ev.target.closest('[data-id]'); if (g) VT.openTask(+g.dataset.id); },

      // ---------- Abhängigkeits-Graph (SVG)
      depsSvg() {
        const vis = this.visible.filter((t) => this.tasks.some((x) => (x.depends_on || []).includes(t.id)) || (t.depends_on || []).length);
        if (!vis.length) return ''; const byId = {}; vis.forEach((t) => (byId[t.id] = t));
        const layer = {}; const calc = (t, seen) => { if (layer[t.id] !== undefined) return layer[t.id]; if (seen.has(t.id)) return 0; seen.add(t.id); let l = 0; (t.depends_on || []).forEach((d) => { if (byId[d]) l = Math.max(l, calc(byId[d], seen) + 1); }); layer[t.id] = l; return l; };
        vis.forEach((t) => calc(t, new Set())); const cols = {}; vis.forEach((t) => (cols[layer[t.id]] = cols[layer[t.id]] || []).push(t)); const W = 220, H = 52, GX = 70, GY = 18; const pos = {}; let maxY = 0, maxL = 0;
        Object.keys(cols).forEach((l) => { cols[l].sort((a, b) => a.position - b.position).forEach((t, i) => { pos[t.id] = { x: l * (W + GX), y: i * (H + GY) }; maxY = Math.max(maxY, i * (H + GY) + H); }); maxL = Math.max(maxL, +l); });
        let edges = '', nodes = '';
        vis.forEach((t) => (t.depends_on || []).forEach((d) => { if (!pos[d]) return; const a = pos[d], b = pos[t.id]; const x1 = a.x + W, y1 = a.y + H / 2, x2 = b.x, y2 = b.y + H / 2, mx = (x1 + x2) / 2; const open = !this.isDone(byId[d]); edges += '<path d="M' + x1 + ' ' + y1 + ' C' + mx + ' ' + y1 + ' ' + mx + ' ' + y2 + ' ' + (x2 - 3) + ' ' + y2 + '" fill="none" stroke="' + (open ? '#f59e0b' : '#10b981') + '" stroke-width="1.8" marker-end="url(#da' + (open ? 'o' : 'd') + ')"/>'; }));
        vis.forEach((t) => { const p = pos[t.id], st = this.statusOf(t.status_id), done = this.isDone(t); const title = t.title.length > 24 ? t.title.slice(0, 23) + '…' : t.title; nodes += '<g data-id="' + t.id + '" class="cursor-pointer" transform="translate(' + p.x + ',' + p.y + ')"><rect width="' + W + '" height="' + H + '" rx="10" fill="rgb(var(--surface))" stroke="' + (t.blocked ? '#f59e0b' : 'rgb(var(--line))') + '" stroke-width="' + (t.blocked ? 1.6 : 1) + '"/><circle cx="18" cy="20" r="5" fill="' + st.color + '"/><text x="32" y="24" font-size="13" font-weight="600" fill="rgb(var(--ink))"' + (done ? ' opacity=".6" text-decoration="line-through"' : '') + '>' + VT.esc(title) + '</text><text x="18" y="42" font-size="11" fill="rgb(var(--mute))">' + VT.esc(st.name) + (t.blocked ? ' · blockiert' : '') + (t.due_date ? ' · ' + VT.esc(VT.fmtDate(t.due_date)) : '') + '</text></g>'; });
        return '<svg width="' + ((maxL + 1) * (W + GX)) + '" height="' + (maxY + 20) + '" xmlns="http://www.w3.org/2000/svg" font-family="Inter Variable, sans-serif"><defs><marker id="dao" markerWidth="8" markerHeight="8" refX="7" refY="4" orient="auto"><path d="M0 0 L8 4 L0 8 z" fill="#f59e0b"/></marker><marker id="dad" markerWidth="8" markerHeight="8" refX="7" refY="4" orient="auto"><path d="M0 0 L8 4 L0 8 z" fill="#10b981"/></marker></defs>' + edges + nodes + '</svg>';
      },

      // ---------- Gespeicherte Ansichten
      applyView(v) { const c = v.config || {}; ['view', 'group', 'sortBy', 'sortDir', 'showDone', 'showSub'].forEach((k) => { if (c[k] !== undefined) this[k] = c[k]; }); Object.keys(this.f).forEach((k) => (this.f[k] = (c.f && c.f[k]) || '')); VT.toast('Ansicht „' + v.name + '“ geladen'); },
      async saveView() {
        const name = await VT.prompt('Ansicht speichern', '', { placeholder: 'Name der Ansicht', ok: 'Speichern', danger: false }); if (!name || !name.trim()) return;
        const config = { view: this.view, group: this.group, sortBy: this.sortBy, sortDir: this.sortDir, showDone: this.showDone, showSub: this.showSub, f: { ...this.f } };
        const v = await VT.post('/workspaces/' + cfg.wid + '/views', { name: name.trim(), project_id: cfg.pid || null, config }); this.metas[cfg.wid] = await VT.meta(cfg.wid, true); this.savedViews = this.metas[cfg.wid].views.filter((x) => !cfg.pid || x.project_id === cfg.pid || !x.project_id); VT.toast(VT.t('saved'));
      },
      async deleteView(v) { if (!(await VT.confirm('Ansicht löschen?', v.name, 'Löschen'))) return; await VT.del('/views/' + v.id); this.metas[cfg.wid] = await VT.meta(cfg.wid, true); this.savedViews = this.metas[cfg.wid].views.filter((x) => !cfg.pid || x.project_id === cfg.pid || !x.project_id); },
      exportCsv() {
        const rows = [['ID', 'Titel', 'Status', 'Priorität', 'Zuständig', 'Start', 'Fällig', 'Fortschritt %']]; this.visible.forEach((t) => rows.push([t.id, t.title, this.statusOf(t.status_id).name, VT.prio(t.priority).label, (this.mem(t.assignee_id) || {}).name || '', t.start_date || '', t.due_date || '', t.progress]));
        VT.download('aufgaben.csv', '﻿' + rows.map((r) => r.map((c) => '"' + String(c).replace(/"/g, '""') + '"').join(';')).join('\r\n'), 'text/csv;charset=utf-8');
      },
    }));
  });
})();
