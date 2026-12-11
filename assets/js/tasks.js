/* VylarisTasks – Aufgaben-Detail (Drawer) */
(function () {
  'use strict';

  document.addEventListener('alpine:init', () => {
    Alpine.data('taskDrawer', () => ({
      t: null, meta: { statuses: [], members: [], labels: [], fields: [] }, loading: false, comments: [], activity: [], tab: 'comments', ho: null,
      newSub: '', newComment: '', commentReset: 0, projectName: '', _desc: '', _saving: 0,
      init() {
        window.addEventListener('popstate', () => { const id = new URLSearchParams(location.search).get('task'); if (!id && this.$store.drawer.id) this.$store.drawer.id = null, this.t = null; });
      },
      async load(id) {
        id = +id; if (!id) return;
        this.$store.drawer.id = id; this.loading = true; this.tab = 'comments';
        if (this.t && this.t.id !== id) this.t = null;
        try {
          const t = await VT.get('/tasks/' + id);
          this.meta = await VT.meta(t.workspace_id);
          this.t = t; this._desc = t.description; this.commentReset++;
          this.projectName = (await this.projName(t)) || '';
          this.comments = await VT.get('/tasks/' + id + '/comments');
          this.activity = [];
          const u = new URL(location.href); u.searchParams.set('task', id); history.replaceState({}, '', u);
          if (location.pathname.indexOf('/p/') < 0 && false) {/* nur Info */}
        } catch (e) { this.close(); } finally { this.loading = false; }
      },
      async projName(t) { try { const p = await VT.get('/projects/' + t.project_id); return p.name; } catch (e) { return ''; } },
      close() {
        this.$store.drawer.id = null; this.t = null;
        const u = new URL(location.href); if (u.searchParams.has('task')) { u.searchParams.delete('task'); history.replaceState({}, '', u); }
      },
      onEsc() { if (this.$store.ui.dlg) return; if (document.activeElement && document.activeElement.isContentEditable) { document.activeElement.blur(); return; } if (this.$store.drawer.id) this.close(); },
      autosize(el) { el.style.height = 'auto'; el.style.height = el.scrollHeight + 'px'; },
      get isDone() { if (!this.t) return false; const s = this.meta.statuses.find((x) => x.id === this.t.status_id); return !!this.t.completed_at || (s && s.kind === 'done'); },
      member(id) { return this.meta.members.find((m) => m.id === id); },
      memberName(id) { const m = this.member(id); return m ? m.name : '–'; },
      copyLink() { VT.copy(location.origin + VT.url('w/' + this.t.workspace_id + '/p/' + this.t.project_id + '?task=' + this.t.id)).then(() => VT.toast(VT.t('link_copied'))).catch(() => {}); },

      async patch(changes) {
        try {
          const t = await VT.patch('/tasks/' + this.t.id, changes);
          const keep = this.t.description; this.t = t; if (!('description' in changes)) this.t.description = keep;
          this._reloadActivity(); VT.taskChanged(t);
        } catch (e) { if (e.status === 409 || e.status === 422) { const fresh = await VT.get('/tasks/' + this.t.id); this.t = fresh; } }
      },
      saveTitle() { const v = this.t.title.trim(); if (!v) { VT.get('/tasks/' + this.t.id).then((x) => (this.t.title = x.title)); return; } this.patch({ title: v }); },
      toggleDone() {
        const done = this.meta.statuses.find((s) => s.kind === 'done'); const open = this.meta.statuses.find((s) => s.kind === 'open');
        this.patch({ status_id: (this.isDone ? open : done).id });
      },
      toggleParticipant(id) { const ids = this.t.participant_ids.includes(id) ? this.t.participant_ids.filter((x) => x !== id) : [...this.t.participant_ids, id]; this.patch({ participant_ids: ids }); },
      toggleLabel(id) { const ids = this.t.label_ids.includes(id) ? this.t.label_ids.filter((x) => x !== id) : [...this.t.label_ids, id]; this.patch({ label_ids: ids }); },
      async createLabel(name) {
        name = (name || '').trim(); if (!name) return;
        const palette = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6'];
        const l = await VT.post('/workspaces/' + this.t.workspace_id + '/labels', { name, color: palette[this.meta.labels.length % palette.length] });
        this.meta = await VT.meta(this.t.workspace_id, true); await this.patch({ label_ids: [...this.t.label_ids, l.id] });
      },
      get recKey() { const r = this.t && this.t.recurrence; if (!r) return ''; if (r.interval === 1 && ['day', 'week', 'month', 'year'].includes(r.unit)) return r.unit; return 'custom'; },
      setRecurrence(k) {
        if (!k) return this.patch({ recurrence: null });
        const mode = (this.t.recurrence && this.t.recurrence.mode) || 'on_complete';
        if (!this.t.due_date && !this.t.start_date) { VT.toast(VT.t('rec_needs_date'), 'error'); return this.patch({}); }
        this.patch({ recurrence: { mode, unit: k === 'custom' ? 'week' : k, interval: k === 'custom' ? 2 : 1 } });
      },
      setRecCustom(interval, unit) { this.patch({ recurrence: { ...this.t.recurrence, interval: Math.max(1, +interval || 1), unit } }); },
      setField(fid, v) { this.t.fields[fid] = v; this.patch({ fields: { [fid]: v } }); },
      descChanged(html) { this._desc = html; },
      saveDesc() { if (this._desc !== this.t.description && this._desc !== undefined) { const v = this._desc; this.patch({ description: v }).then(() => { this.t.description = v; }); } },

      async addSub() {
        const title = this.newSub.trim(); if (!title) return;
        const s = await VT.post('/projects/' + this.t.project_id + '/tasks', { title, parent_id: this.t.id });
        this.newSub = ''; VT.taskCreated(s); this.t = await VT.get('/tasks/' + this.t.id);
      },
      async toggleSub(s) {
        const done = this.meta.statuses.find((x) => x.kind === 'done'), open = this.meta.statuses.find((x) => x.kind === 'open');
        try { await VT.patch('/tasks/' + s.id, { status_id: (s.completed_at ? open : done).id }); } catch (e) { /* Hinweis erfolgt */ }
        const keep = this.t.description; this.t = await VT.get('/tasks/' + this.t.id); this.t.description = keep; VT.taskChanged(this.t);
      },
      async refresh() { const keep = this.t.description; this.t = await VT.get('/tasks/' + this.t.id); this.t.description = keep; VT.taskChanged(this.t); },
      async addChecklist() { const n = await VT.prompt(VT.t('new_checklist'), VT.t('checklist'), { ok: VT.t('create'), danger: false }); if (!n) return; await VT.post('/tasks/' + this.t.id + '/checklists', { title: n.trim() }); this.refresh(); },
      async renameChecklist(c, v) { if (!v.trim()) return; await VT.patch('/checklists/' + c.id, { title: v.trim() }); c.title = v.trim(); },
      async delChecklist(c) { if (!(await VT.confirm(VT.t('delete_checklist') + '?', null, VT.t('delete')))) return; await VT.del('/checklists/' + c.id); this.refresh(); },
      async addItem(c, input) { const v = input.value.trim(); if (!v) return; await VT.post('/checklists/' + c.id + '/items', { text: v }); input.value = ''; await this.refresh(); this.$nextTick(() => { const f = this.$root.querySelectorAll('form input[placeholder]'); }); },
      async toggleItem(c, i, done) { i.done = done; await VT.patch('/checklist-items/' + i.id, { done }); this.refresh(); },
      async editItem(i, v) { if (!v.trim()) return; await VT.patch('/checklist-items/' + i.id, { text: v.trim() }); i.text = v.trim(); },
      async delItem(c, i) { await VT.del('/checklist-items/' + i.id); c.items = c.items.filter((x) => x.id !== i.id); this.refresh(); },

      async pickTask(kind) {
        const q = await VT.prompt(kind === 'dep' ? VT.t('add_dependency') : VT.t('add_link'), '', { placeholder: VT.t('search_task_hint'), ok: VT.t('search'), danger: false }); if (!q) return;
        const res = (await VT.get('/tasks/search?q=' + encodeURIComponent(q) + '&workspace_id=' + this.t.workspace_id)).filter((x) => x.id !== this.t.id);
        if (!res.length) return VT.toast(VT.t('nothing_found'), 'error');
        const x = res[0];
        const exact = res.length > 1 ? await this.chooseTask(res) : x; if (!exact) return;
        try { await VT.post('/tasks/' + this.t.id + (kind === 'dep' ? '/dependencies' : '/links'), kind === 'dep' ? { depends_on_id: exact.id } : { linked_id: exact.id }); this.refresh(); } catch (e) { /* Hinweis */ }
      },
      chooseTask(list) {
        return new Promise((resolve) => {
          const o = document.createElement('div'); o.className = 'fixed inset-0 z-[85] flex items-center justify-center p-4';
          o.innerHTML = '<div class="backdrop absolute inset-0"></div><div class="modal relative max-w-md animate-pop-in"><div class="modal-head"><h2 class="text-base">' + VT.esc(VT.t('choose_task')) + '</h2></div><div class="modal-body max-h-[50vh] space-y-0.5 overflow-y-auto"></div></div>';
          const body = o.querySelector('.modal-body');
          list.slice(0, 15).forEach((r) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'menu-item w-full'; b.innerHTML = '<i class="bx bx-check-circle"></i><span class="flex-1 truncate">' + VT.esc(r.title) + '</span><span class="text-xs text-mute">#' + r.id + '</span>'; b.onclick = () => { o.remove(); resolve(r); }; body.appendChild(b); });
          o.querySelector('.backdrop').onclick = () => { o.remove(); resolve(null); }; document.body.appendChild(o);
        });
      },
      async removeDep(id) { await VT.del('/tasks/' + this.t.id + '/dependencies/' + id); this.refresh(); },
      async removeLink(id) { await VT.del('/tasks/' + this.t.id + '/links/' + id); this.refresh(); },

      async toggleTimer() {
        if (this.t.timer_started) await VT.post('/time/stop'); else await VT.post('/tasks/' + this.t.id + '/time/start');
        window.dispatchEvent(new CustomEvent('counts-changed')); this.refresh();
      },
      async addTime() {
        const v = await VT.prompt(VT.t('add_time'), '30', { placeholder: VT.t('minutes'), ok: VT.t('add'), danger: false }); if (!v) return;
        let min = 0; const s = v.trim().replace(',', '.');
        if (/^\d+(\.\d+)?h$/i.test(s)) min = Math.round(parseFloat(s) * 60); else if (/^\d+:\d{2}$/.test(s)) { const [h, m] = s.split(':'); min = +h * 60 + +m; } else min = Math.round(parseFloat(s));
        if (!min || min < 1) return VT.toast(VT.t('invalid_time'), 'error');
        await VT.post('/tasks/' + this.t.id + '/time', { minutes: min }); this.refresh();
      },
      async delTime(e) { await VT.del('/time/' + e.id); this.refresh(); },

      async upload(files) {
        if (!files || !files.length) return; const fd = new FormData(); Array.from(files).forEach((f) => fd.append('files[]', f));
        try { await VT.api('POST', '/tasks/' + this.t.id + '/attachments', fd); this.refresh(); VT.toast(VT.t('uploaded')); } catch (e) { /* Hinweis */ }
      },
      async delAttachment(a) { if (!(await VT.confirm(VT.t('delete_file') + '?', a.filename, VT.t('delete')))) return; await VT.del('/attachments/' + a.id); this.refresh(); },

      async sendComment() {
        if (!VT.hasText(this.newComment)) return;
        try { const c = await VT.post('/tasks/' + this.t.id + '/comments', { body: this.newComment }); this.comments.push(c); this.newComment = ''; this.commentReset++; this.refresh(); } catch (e) { /* Hinweis */ }
      },
      async editComment(c) {
        const v = await VT.prompt(VT.t('edit_comment'), c.body.replace(/<[^>]+>/g, ''), { ok: VT.t('save'), danger: false }); if (v === null || !v.trim()) return;
        const r = await VT.patch('/comments/' + c.id, { body: '<p>' + VT.esc(v) + '</p>' }); Object.assign(c, r);
      },
      async delComment(c) { if (!(await VT.confirm(VT.t('delete_comment') + '?', null, VT.t('delete')))) return; await VT.del('/comments/' + c.id); this.comments = this.comments.filter((x) => x.id !== c.id); },
      async loadActivity() { this.activity = await VT.get('/tasks/' + this.t.id + '/activities'); },
      _reloadActivity() { if (this.tab === 'activity') this.loadActivity(); },

      hoAbsent() { const m = this.ho && this.ho.to ? this.meta.members.find((x) => x.id === +this.ho.to) : null; return m && m.absent_until ? m.absent_until : null; },
      openHandover() { this.ho = { to: 0, note: '', ai: true, sub: true, report: null, busy: false }; },
      _hoBody(extra) { const h = this.ho; return Object.assign({ to_user_id: h.to, note: h.note, use_ai: h.ai, with_subtasks: h.sub }, extra || {}); },
      async previewHandover() { const h = this.ho; h.busy = true; try { h.report = await VT.post('/tasks/' + this.t.id + '/handover', this._hoBody({ preview: 1 })); } catch (e) { /* Hinweis erfolgt */ } finally { h.busy = false; } },
      async doHandover() {
        const h = this.ho; h.busy = true;
        try {
          await VT.post('/tasks/' + this.t.id + '/handover', this._hoBody()); this.ho = null; VT.toast(VT.t('ho_done'));
          this.comments = await VT.get('/tasks/' + this.t.id + '/comments'); await this.refresh();
        } catch (e) { h.busy = false; }
      },
      async duplicate() {
        const t = this.t;
        const c = await VT.post('/projects/' + t.project_id + '/tasks', { title: t.title + ' ' + VT.t('copy_suffix'), description: t.description, priority: t.priority, status_id: t.status_id, assignee_id: t.assignee_id, parent_id: t.parent_id, start_date: t.start_date, due_date: t.due_date, label_ids: t.label_ids });
        VT.taskCreated(c); VT.toast(VT.t('duplicated')); VT.openTask(c.id);
      },
      async remove() {
        if (!(await VT.confirm(VT.t('delete_task') + '?', VT.t('delete_task_hint'), VT.t('delete')))) return;
        const id = this.t.id; await VT.del('/tasks/' + id); this.close(); VT.taskRemoved(id); VT.toast(VT.t('deleted'));
      },
    }));
  });
})();
