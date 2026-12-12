/* VylarisTasks – Chat (Long-Polling) */
(function () {
  'use strict';
  const RE = { like: 'bx-like', heart: 'bx-heart', party: 'bx-party', check: 'bx-check-circle', laugh: 'bx-happy-beaming', eyes: 'bx-show' };
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

  document.addEventListener('alpine:init', () => {
    Alpine.data('chatPanel', (opts) => ({
      RE, o: opts || {}, channels: [], ch: null, users: {}, messages: [], hasMore: false, reads: {}, online: [], typing: [], loadingMsgs: true,
      draft: '', files: [], sending: false, editing: null, searchQ: '', searchRes: [], listOpen: false, newBelow: false,
      thread: null, threadMsgs: [], replyDraft: '', profile: null, mention: { show: false, items: [], sel: 0, start: 0 }, picked: {},
      aiBusy: 0, prompts: [], lastId: 0, since: '', _abort: null, _alive: true, _typingAt: 0, _gen: 0,

      async init() {
        try {
          const [users, channels] = await Promise.all([VT.get('/users'), VT.get('/chat/channels')]);
          users.forEach((u) => (this.users[u.id] = u)); this.channels = channels;
          let c = channels.find((x) => x.id === this.o.channel) || channels[0];
          if (!c && this.o.channel) c = { id: this.o.channel, name: 'Chat', type: 'project', unread: 0 };
          if (c) await this.openChannel(c, true);
        } catch (e) { this.loadingMsgs = false; }
        document.addEventListener('visibilitychange', () => { if (!document.hidden && this._abort) this._abort.abort(); });
        window.addEventListener('beforeunload', () => { this._alive = false; });
      },
      destroy() { this._alive = false; if (this._abort) this._abort.abort(); },
      get channelGroups() {
        const g = [{ key: 'ai', label: VT.t('ai_assistant'), items: this.channels.filter((c) => c.type === 'assistant') }, { key: 'global', label: VT.t('company'), items: this.channels.filter((c) => c.type === 'global') }, { key: 'ws', label: VT.t('workspaces'), items: this.channels.filter((c) => c.type === 'workspace') }, { key: 'pr', label: VT.t('projects'), items: this.channels.filter((c) => c.type === 'project').map((c) => ({ ...c, name: (c.workspace_name ? c.workspace_name + ' / ' : '') + c.name })) }];
        return g.filter((x) => x.items.length);
      },
      icon(c) { c = c || {}; return c.type === 'assistant' ? 'bx-bot' : c.type === 'global' ? 'bx-globe' : c.type === 'workspace' ? 'bx-buildings' : 'bx-folder'; },
      avatarU(u) { return u && u.is_assistant ? '<i class="bx bx-bot text-lg"></i>' : VT.avatar(u); },
      avatarOf(id) { return this.avatarU(this.user(id)); },
      get isAi() { return !!(this.ch && this.ch.type === 'assistant'); },
      aiIcon(a) { return { done: 'bx-check-circle text-emerald-600', pending: 'bx-time-five text-amber-600', rejected: 'bx-x-circle text-mute', failed: 'bx-error text-red-600', undone: 'bx-undo text-mute' }[a.status] || 'bx-check-circle'; },
      aiStatus(a) { return a.status === 'pending' ? VT.t('ai_why_' + (a.why || 'delete')) : VT.t('ai_s_' + a.status); },
      async aiAct(a, kind) {
        try { const r = await VT.post('/assistant/actions/' + a.id + '/' + kind, {}); Object.assign(a, r); } catch (e) { /* Hinweis erfolgt */ }
      },
      async runJob(id) {
        this.aiBusy++;
        try { await VT.post('/assistant/jobs/' + id + '/run', {}, { silent: true }); } catch (e) { /* Antwort kommt sonst über den Cron-Rückfall */ }
        finally { this.aiBusy--; if (this._abort) this._abort.abort(); }
      },
      async loadPrompts() { if (this.prompts.length) return; try { this.prompts = (await VT.get('/assistant/channel', { silent: true })).prompts || []; } catch (e) { /* ohne Schnellaktionen */ } },
      askPrompt(p) { this.draft = p; this.send(); },
      user(id) { return this.users[id] || { id, name: id ? VT.t('former_user') : 'System', color: '#94a3b8' }; },
      uname(id) { return this.user(id).name; },
      ucolor(id) { return this.user(id).color; },

      async openChannel(c, first) {
        this._gen++; if (this._abort) this._abort.abort();
        this.ch = c; this.messages = []; this.thread = null; this.loadingMsgs = true; this.searchQ = ''; this.searchRes = []; this.listOpen = false; this.draft = ''; this.files = []; this.lastId = 0;
        if (this.o.standalone && !first) history.replaceState({}, '', VT.url(c.type === 'workspace' ? 'w/' + c.workspace_id + '/chat' : c.type === 'assistant' ? 'assistant' : 'chat'));
        try {
          const r = await VT.get('/chat/channels/' + c.id + '/messages?limit=40'); this.messages = r.messages; this.hasMore = r.has_more; this.reads = r.reads; this.online = r.online_ids; this.typing = r.typing; this.since = r.now;
          this.lastId = this.messages.reduce((a, m) => Math.max(a, m.id), 0);
        } catch (e) { /* Hinweis erfolgt */ } finally { this.loadingMsgs = false; }
        this.$nextTick(() => { this.toBottom(); if (this.$refs.input) this.$refs.input.focus({ preventScroll: true }); });
        this.markRead(); this.loop(this._gen); if (c.type === 'assistant') this.loadPrompts();
      },
      async loop(gen) {
        while (this._alive && gen === this._gen && this.ch) {
          const hidden = document.hidden; this._abort = new AbortController();
          try {
            const q = '?after=' + this.lastId + '&since=' + encodeURIComponent(this.since) + '&wait=' + (hidden ? 0 : 18);
            const r = await VT.get('/chat/channels/' + this.ch.id + '/poll' + q, { silent: true, signal: this._abort.signal });
            if (gen !== this._gen) return; this.merge(r);
            if (hidden) await sleep(6000);
          } catch (e) { if (gen !== this._gen) return; if (e.name !== 'AbortError') await sleep(4000); }
        }
      },
      merge(r) {
        this.since = r.now; this.reads = r.reads; this.typing = r.typing; this.online = r.online_ids || this.online; let added = false;
        const atBottom = this.nearBottom();
        r.messages.forEach((m) => {
          if (m.parent_id) {
            if (this.thread && this.thread.id === m.parent_id) this.upsert(this.threadMsgs, m);
            const p = this.messages.find((x) => x.id === m.parent_id); if (p) { const n = r.messages.filter((x) => x.parent_id === p.id && !x.deleted).length; if (n > p.reply_count) p.reply_count = n; }
            this.lastId = Math.max(this.lastId, m.id); return;
          }
          const i = this.messages.findIndex((x) => x.id === m.id); if (i >= 0) this.messages[i] = m; else { this.messages.push(m); added = true; }
          this.lastId = Math.max(this.lastId, m.id);
        });
        if (this.thread) { const rt = r.messages.find((x) => x.id === this.thread.id); if (rt) Object.assign(this.thread, rt); }
        if (added) { if (atBottom) this.$nextTick(() => this.toBottom()); else this.newBelow = true; if (!document.hidden) this.markRead(); }
      },
      upsert(list, m) { const i = list.findIndex((x) => x.id === m.id); if (i >= 0) list[i] = m; else list.push(m); },
      nearBottom() { const s = this.$refs.scroller; return !s || s.scrollHeight - s.scrollTop - s.clientHeight < 120; },
      onScroll() { if (this.nearBottom()) { this.newBelow = false; } },
      toBottom() { const s = this.$refs.scroller; if (s) s.scrollTop = s.scrollHeight; this.newBelow = false; },
      async markRead() { if (!this.ch) return; try { await VT.post('/chat/channels/' + this.ch.id + '/read', {}, { silent: true }); const c = this.channels.find((x) => x.id === this.ch.id); if (c) c.unread = 0; window.dispatchEvent(new CustomEvent('counts-changed')); } catch (e) { /* offline */ } },
      async loadOlder() { const first = this.messages[0]; if (!first) return; const s = this.$refs.scroller; const h = s.scrollHeight; const r = await VT.get('/chat/channels/' + this.ch.id + '/messages?limit=40&before=' + first.id); this.messages = r.messages.concat(this.messages); this.hasMore = r.has_more; this.$nextTick(() => (s.scrollTop = s.scrollHeight - h)); },

      // ---------- Darstellung
      body(m) {
        if (m.deleted) return '';
        let s = VT.esc(m.body);
        s = s.replace(/@\[(\d+)\|([^\]]*)\]/g, (x, id, name) => '<span class="mention' + (+id === VT.me.id ? ' !bg-amber-400/25' : '') + '" data-user="' + id + '">@' + name + '</span>');
        s = s.replace(/#\[(\d+)\|([^\]]*)\]/g, (x, id, title) => { const t = m.task_refs && m.task_refs[id]; return t ? '<a href="#" class="mention" data-task="' + id + '"><i class="bx bx-check-circle"></i> ' + VT.esc(t.title) + '</a>' : '<span class="mention opacity-60">' + title + '</span>'; });
        s = s.replace(/(https?:\/\/[^\s<]+[^\s<.,;:!?)"'])/g, '<a href="$1" target="_blank" rel="noopener noreferrer nofollow">$1</a>');
        return s;
      },
      bodyClick(e) { const t = e.target.closest('[data-task]'); if (t) { e.preventDefault(); VT.openTask(+t.dataset.task); return; } const u = e.target.closest('[data-user]'); if (u) this.showProfile(+u.dataset.user); },
      timeOf(s) { return new Date(String(s).replace(' ', 'T')).toLocaleTimeString('de-CH', { hour: '2-digit', minute: '2-digit' }); },
      dayLabel(s) { const d = String(s).slice(0, 10); if (d === VT.today()) return 'Heute'; if (d === VT.addDays(VT.today(), -1)) return 'Gestern'; return VT.parseDate(d).toLocaleDateString('de-CH', { weekday: 'long', day: 'numeric', month: 'long' }); },
      newDay(i) { return i === 0 || String(this.messages[i].created_at).slice(0, 10) !== String(this.messages[i - 1].created_at).slice(0, 10); },
      grouped(i) { if (i === 0 || this.newDay(i)) return false; const a = this.messages[i - 1], b = this.messages[i]; return a.user_id === b.user_id && !a.deleted && new Date(b.created_at.replace(' ', 'T')) - new Date(a.created_at.replace(' ', 'T')) < 300000; },
      readersOf(m) {
        if (m.user_id !== VT.me.id || m.deleted) return ''; const mine = this.messages.filter((x) => x.user_id === VT.me.id && !x.deleted); if (!mine.length || mine[mine.length - 1].id !== m.id) return '';
        const names = Object.keys(this.reads).filter((u) => +u !== VT.me.id && this.reads[u] >= m.id).map((u) => this.uname(+u)); if (!names.length) return '';
        return names.length > 3 ? 'Gelesen von ' + names.slice(0, 3).join(', ') + ' und ' + (names.length - 3) + ' weiteren' : 'Gelesen von ' + names.join(', ');
      },
      get typingText() { const n = this.typing.map((t) => t.name); if (!n.length && this.aiBusy) { const b = Object.values(this.users).find((u) => u.is_assistant); return (b ? b.name : VT.t('ai_assistant')) + ' ' + VT.t('ai_working'); } if (!n.length) return ''; return n.length === 1 ? n[0] + ' schreibt …' : n.slice(0, 2).join(' und ') + (n.length > 2 ? ' und weitere' : '') + ' schreiben …'; },

      // ---------- Eingabe
      onInput(e) {
        const el = e.target; el.style.height = 'auto'; el.style.height = Math.min(el.scrollHeight, 160) + 'px';
        if (Date.now() - this._typingAt > 3000 && this.draft.trim()) { this._typingAt = Date.now(); VT.post('/chat/channels/' + this.ch.id + '/typing', {}, { silent: true }).catch(() => {}); }
        const pos = el.selectionStart; const before = this.draft.slice(0, pos); const m = before.match(/(?:^|\s)@([^\s@]{0,30})$/);
        if (!m) { this.mention.show = false; return; }
        const q = m[1].toLowerCase(); const items = Object.values(this.users).filter((u) => u.name.toLowerCase().includes(q) && u.id !== VT.me.id && !(this.isAi && u.is_assistant)).slice(0, 6);
        this.mention = { show: items.length > 0, items, sel: 0, start: pos - m[1].length - 1 };
      },
      onKeydown(e) {
        const m = this.mention;
        if (m.show) { if (e.key === 'ArrowDown') { e.preventDefault(); m.sel = (m.sel + 1) % m.items.length; return; } if (e.key === 'ArrowUp') { e.preventDefault(); m.sel = (m.sel - 1 + m.items.length) % m.items.length; return; } if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); this.pickMention(m.items[m.sel]); return; } if (e.key === 'Escape') { e.preventDefault(); m.show = false; return; } }
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); this.send(); }
        if (e.key === 'ArrowUp' && !this.draft) { const mine = [...this.messages].reverse().find((x) => x.user_id === VT.me.id && !x.deleted); if (mine) { e.preventDefault(); this.editing = { id: mine.id, body: mine.body }; } }
      },
      pickMention(u) {
        const el = this.$refs.input; const end = el.selectionStart; this.draft = this.draft.slice(0, this.mention.start) + '@' + u.name + ' ' + this.draft.slice(end); this.picked[u.name] = u.id; this.mention.show = false;
        this.$nextTick(() => { el.focus(); const p = this.mention.start + u.name.length + 2; el.setSelectionRange(p, p); });
      },
      insertAt(ch) { const el = this.$refs.input; el.focus(); const p = el.selectionStart; this.draft = this.draft.slice(0, p) + ch + this.draft.slice(p); this.$nextTick(() => { el.setSelectionRange(p + 1, p + 1); el.dispatchEvent(new Event('input')); }); },
      addFiles(list) { Array.from(list).forEach((f) => { if (f.size > 25 * 1048576) VT.toast(f.name + ': ' + VT.t('file_too_big'), 'error'); else this.files.push(f); }); },
      onPaste(e) { const items = e.clipboardData && e.clipboardData.files; if (items && items.length) { e.preventDefault(); this.addFiles(items); } },
      encode(text) {
        let out = text; Object.keys(this.picked).sort((a, b) => b.length - a.length).forEach((n) => { out = out.split('@' + n).join('@[' + this.picked[n] + '|' + n + ']'); });
        return out;
      },
      async send() {
        if (this.sending || (!this.draft.trim() && !this.files.length)) return; this.sending = true; const body = this.encode(this.draft.trim());
        try {
          let m;
          if (this.files.length) { const fd = new FormData(); fd.append('body', body); this.files.forEach((f) => fd.append('files[]', f)); m = await VT.api('POST', '/chat/channels/' + this.ch.id + '/messages', fd); }
          else m = await VT.post('/chat/channels/' + this.ch.id + '/messages', { body });
          this.draft = ''; this.files = []; this.picked = {}; if (this.$refs.input) this.$refs.input.style.height = 'auto';
          if (!this.messages.some((x) => x.id === m.id)) this.messages.push(m); this.lastId = Math.max(this.lastId, m.id); this.$nextTick(() => this.toBottom());
          if (m.ai_job) this.runJob(m.ai_job);
        } catch (e) { /* Hinweis erfolgt */ } finally { this.sending = false; }
      },
      async saveEdit() { const e = this.editing; if (!e || !e.body.trim()) return; try { const m = await VT.patch('/chat/messages/' + e.id, { body: e.body }); this.upsert(this.messages, m); if (this.thread) this.upsert(this.threadMsgs, m); this.editing = null; } catch (er) { /* Hinweis */ } },
      async clearAi() { if (!this.isAi || !(await VT.confirm(VT.t('ai_clear_q'), VT.t('ai_clear_hint'), VT.t('delete')))) return; await VT.del('/assistant/channel/messages'); this.messages = []; this.thread = null; this.hasMore = false; },
      async del(m) { if (!(await VT.confirm(VT.t('delete_message') + '?', null, VT.t('delete')))) return; await VT.del('/chat/messages/' + m.id); m.deleted = true; m.body = ''; m.reactions = []; m.attachments = []; },
      async react(m, key) { try { const r = await VT.post('/chat/messages/' + m.id + '/reactions', { reaction: key }); Object.assign(m, { reactions: r.reactions }); } catch (e) { /* Hinweis */ } },
      async doSearch() { const q = this.searchQ.trim(); if (q.length < 2) { this.searchRes = []; return; } this.searchRes = await VT.get('/chat/channels/' + this.ch.id + '/search?q=' + encodeURIComponent(q)); },

      // ---------- Aufgaben
      async linkTask() {
        const q = await VT.prompt(VT.t('link_task'), '', { placeholder: VT.t('search_task_hint'), ok: VT.t('search'), danger: false }); if (!q) return;
        const res = await VT.get('/tasks/search?q=' + encodeURIComponent(q)); if (!res.length) return VT.toast(VT.t('nothing_found'), 'error');
        const t = await VT.choose(VT.t('choose_task'), res.slice(0, 15).map((r) => ({ id: r.id, label: r.title, hint: r.project_name }))); if (!t) return;
        const tok = '#[' + t.id + '|' + t.label.replace(/[\[\]|]/g, '') + '] '; this.draft += (this.draft && !this.draft.endsWith(' ') ? ' ' : '') + tok; this.$refs.input.focus();
      },
      async toTask(m) {
        let pid = this.ch.type === 'project' ? this.ch.project_id : null;
        if (!pid) {
          const wids = this.ch.type === 'workspace' ? [this.ch.workspace_id] : VT.boot.workspaces.map((w) => w.id); const items = [];
          for (const w of wids) { (await VT.get('/workspaces/' + w + '/projects')).forEach((p) => items.push({ id: p.id, label: p.name, hint: (VT.boot.workspaces.find((x) => x.id === w) || {}).name })); }
          if (!items.length) return VT.toast(VT.t('no_projects'), 'error'); const p = await VT.choose(VT.t('choose_project'), items); if (!p) return; pid = p.id;
        }
        try { const r = await VT.post('/chat/messages/' + m.id + '/task', { project_id: pid }); VT.toast(VT.t('task_created')); const fresh = await VT.get('/chat/channels/' + this.ch.id + '/search?q=' + encodeURIComponent(m.body.slice(0, 20))); const f = fresh.find((x) => x.id === m.id); if (f) this.upsert(this.messages, f); VT.openTask(r.task_id); } catch (e) { /* Hinweis */ }
      },

      // ---------- Threads / Profil
      async openThread(m) { this.thread = m; this.replyDraft = ''; const r = await VT.get('/chat/messages/' + m.id + '/thread'); this.threadMsgs = r.messages; this.$nextTick(() => { const s = this.$refs.threadScroll; if (s) s.scrollTop = s.scrollHeight; }); },
      closeThread() { this.thread = null; this.threadMsgs = []; },
      async sendReply() {
        const b = this.replyDraft.trim(); if (!b || !this.thread) return;
        try { const m = await VT.post('/chat/channels/' + this.ch.id + '/messages', { body: b, parent_id: this.thread.id }); this.replyDraft = ''; if (m.ai_job) this.runJob(m.ai_job); this.upsert(this.threadMsgs, m); this.lastId = Math.max(this.lastId, m.id); const p = this.messages.find((x) => x.id === this.thread.id); if (p) p.reply_count++; this.$nextTick(() => { const s = this.$refs.threadScroll; if (s) s.scrollTop = s.scrollHeight; }); } catch (e) { /* Hinweis */ }
      },
      async showProfile(id) { if (!id || this.user(id).is_assistant) return; try { this.profile = await VT.get('/chat/profile/' + id); } catch (e) { /* Hinweis */ } },
    }));
  });

  // Auswahl-Dialog (Liste von Einträgen)
  document.addEventListener('DOMContentLoaded', () => {
    window.VT.choose = function (title, items) {
      return new Promise((resolve) => {
        const o = document.createElement('div'); o.className = 'fixed inset-0 z-[85] flex items-center justify-center p-4'; o.setAttribute('role', 'dialog'); o.setAttribute('aria-modal', 'true');
        o.innerHTML = '<div class="backdrop absolute inset-0"></div><div class="modal relative max-w-md animate-pop-in"><div class="modal-head"><h2 class="text-base">' + VT.esc(title) + '</h2></div><div class="modal-body max-h-[50vh] space-y-0.5 overflow-y-auto"></div><div class="modal-foot"><button type="button" class="btn btn-secondary">' + VT.esc(VT.t('cancel')) + '</button></div></div>';
        const body = o.querySelector('.modal-body'); const done = (v) => { o.remove(); document.removeEventListener('keydown', esc); resolve(v); }; const esc = (e) => { if (e.key === 'Escape') done(null); };
        items.forEach((it) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'menu-item w-full'; b.innerHTML = '<span class="flex-1 truncate text-left">' + VT.esc(it.label) + '</span><span class="text-xs text-mute">' + VT.esc(it.hint || '') + '</span>'; b.onclick = () => done(it); body.appendChild(b); });
        o.querySelector('.backdrop').onclick = () => done(null); o.querySelector('.btn').onclick = () => done(null); document.addEventListener('keydown', esc); document.body.appendChild(o);
        const first = body.querySelector('button'); if (first) first.focus();
      });
    };
  });
})();
