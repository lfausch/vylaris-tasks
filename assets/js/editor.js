/* VylarisTasks – Rich-Text-Editor (contenteditable) mit @-Erwähnungen */
(function () {
  'use strict';
  const ALLOWED = new Set(['P', 'BR', 'B', 'STRONG', 'I', 'EM', 'U', 'S', 'STRIKE', 'DEL', 'UL', 'OL', 'LI', 'A', 'H1', 'H2', 'H3', 'BLOCKQUOTE', 'CODE', 'PRE', 'HR', 'SPAN', 'DIV']);

  function cleanPaste(html) {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    (function walk(node) {
      Array.from(node.childNodes).forEach((c) => {
        if (c.nodeType === 8) return c.remove();
        if (c.nodeType !== 1) return;
        if (['SCRIPT', 'STYLE', 'META', 'LINK', 'IFRAME', 'OBJECT', 'EMBED'].includes(c.tagName)) return c.remove();
        walk(c);
        if (!ALLOWED.has(c.tagName)) { while (c.firstChild) c.parentNode.insertBefore(c.firstChild, c); return c.remove(); }
        Array.from(c.attributes).forEach((a) => { if (!(c.tagName === 'A' && a.name === 'href')) c.removeAttribute(a.name); });
        if (c.tagName === 'SPAN' || c.tagName === 'DIV') { while (c.firstChild) c.parentNode.insertBefore(c.firstChild, c); c.remove(); }
      });
    })(doc.body);
    return doc.body.innerHTML;
  }

  document.addEventListener('alpine:init', () => {
    Alpine.data('richEditor', (opts) => ({
      o: Object.assign({ placeholder: '', minHeight: 100, compact: false, users: () => [] }, opts || {}),
      key: null, ed: null, mention: { show: false, q: '', items: [], sel: 0, x: 0, y: 0 }, range: null,
      init() {
        const compact = this.o.compact;
        const bar = [
          ['bold', 'bx-bold', 'Fett (Strg+B)'], ['italic', 'bx-italic', 'Kursiv (Strg+I)'], ['underline', 'bx-underline', 'Unterstrichen'], ['strikeThrough', 'bx-strikethrough', 'Durchgestrichen'], '|',
          ['h2', 'bx-heading', 'Überschrift'], ['insertUnorderedList', 'bx-list-ul', 'Aufzählung'], ['insertOrderedList', 'bx-list-ol', 'Nummerierung'], ['quote', 'bx-chat', 'Zitat'], ['code', 'bx-code-alt', 'Code'], ['link', 'bx-link', 'Link'], ['mention', 'bx-at', 'Person erwähnen'],
        ];
        const wrap = document.createElement('div'); wrap.className = 'rich';
        const tb = document.createElement('div'); tb.className = 'rich-bar'; tb.setAttribute('role', 'toolbar');
        bar.forEach((b) => {
          if (b === '|') { const s = document.createElement('span'); s.className = 'mx-1 h-4 w-px bg-line'; tb.appendChild(s); return; }
          const btn = document.createElement('button'); btn.type = 'button'; btn.title = b[2]; btn.setAttribute('aria-label', b[2]); btn.innerHTML = '<i class="bx ' + b[1] + '"></i>';
          btn.addEventListener('mousedown', (e) => e.preventDefault());
          btn.addEventListener('click', () => this.cmd(b[0]));
          tb.appendChild(btn);
        });
        const ed = document.createElement('div'); ed.className = 'rich-ed prose-vt'; ed.contentEditable = 'true'; ed.setAttribute('role', 'textbox'); ed.setAttribute('aria-multiline', 'true'); ed.dataset.placeholder = this.o.placeholder; ed.style.minHeight = this.o.minHeight + 'px';
        wrap.appendChild(tb); wrap.appendChild(ed);
        const pop = document.createElement('div'); pop.className = 'menu fixed z-[95] hidden w-60'; pop.setAttribute('role', 'listbox'); document.body.appendChild(pop); this.pop = pop;
        this.$el.appendChild(wrap); this.ed = ed; this.$el.__rich = this;
        ed.addEventListener('input', () => { this.emit(); this.checkMention(); });
        ed.addEventListener('blur', () => { setTimeout(() => { this.hideMention(); }, 150); this.$dispatch('rich-blur'); });
        ed.addEventListener('keydown', (e) => this.onKey(e));
        ed.addEventListener('paste', (e) => {
          e.preventDefault(); const cd = e.clipboardData; const html = cd.getData('text/html'); const txt = cd.getData('text/plain');
          document.execCommand('insertHTML', false, html ? cleanPaste(html) : VT.esc(txt).replace(/\n/g, '<br>'));
        });
        ed.addEventListener('click', (e) => { const a = e.target.closest('a'); if (a && (e.ctrlKey || e.metaKey)) window.open(a.href, '_blank', 'noopener'); });
        this.$cleanup = () => pop.remove();
      },
      destroy() { if (this.pop) this.pop.remove(); },
      set(html, key) { if (!this.ed || (this.key === key && key !== null)) return; this.key = key; this.ed.innerHTML = html || ''; },
      clear() { if (this.ed) this.ed.innerHTML = ''; this.emit(); },
      html() { return this.ed ? this.ed.innerHTML : ''; },
      focus() { this.ed && this.ed.focus(); },
      emit() { this.$dispatch('rich-change', this.ed.innerHTML); },
      cmd(name) {
        this.ed.focus();
        if (name === 'h2') document.execCommand('formatBlock', false, document.queryCommandValue('formatBlock').toLowerCase() === 'h2' ? 'p' : 'h2');
        else if (name === 'quote') document.execCommand('formatBlock', false, document.queryCommandValue('formatBlock').toLowerCase() === 'blockquote' ? 'p' : 'blockquote');
        else if (name === 'code') { const sel = getSelection().toString(); document.execCommand('insertHTML', false, '<code>' + VT.esc(sel || 'code') + '</code>&nbsp;'); }
        else if (name === 'link') { const sel = getSelection(); const saved = sel.rangeCount ? sel.getRangeAt(0).cloneRange() : null; VT.prompt('Link einfügen', 'https://', { ok: 'Einfügen', danger: false }).then((u) => { if (!u) return; this.ed.focus(); if (saved) { sel.removeAllRanges(); sel.addRange(saved); } if (!/^(https?:|mailto:)/i.test(u)) u = 'https://' + u; if (sel.isCollapsed) document.execCommand('insertHTML', false, '<a href="' + VT.esc(u) + '">' + VT.esc(u) + '</a>&nbsp;'); else document.execCommand('createLink', false, u); this.emit(); }); return; }
        else if (name === 'mention') { document.execCommand('insertText', false, '@'); this.checkMention(); }
        else document.execCommand(name, false, null);
        this.emit();
      },
      onKey(e) {
        const m = this.mention;
        if (m.show) {
          if (e.key === 'ArrowDown') { e.preventDefault(); m.sel = (m.sel + 1) % m.items.length; this.renderMention(); return; }
          if (e.key === 'ArrowUp') { e.preventDefault(); m.sel = (m.sel - 1 + m.items.length) % m.items.length; this.renderMention(); return; }
          if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); this.pick(m.items[m.sel]); return; }
          if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); this.hideMention(); return; }
        }
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); this.$dispatch('rich-submit'); }
      },
      checkMention() {
        const sel = getSelection(); if (!sel.rangeCount || !sel.isCollapsed) return this.hideMention();
        const r = sel.getRangeAt(0); const n = r.startContainer; if (n.nodeType !== 3 || !this.ed.contains(n)) return this.hideMention();
        const before = n.textContent.slice(0, r.startOffset); const mm = before.match(/(?:^|\s)@([^\s@]{0,30})$/); if (!mm) return this.hideMention();
        const q = mm[1].toLowerCase(); const users = this.o.users() || [];
        const items = users.filter((u) => u.name.toLowerCase().includes(q)).slice(0, 6);
        if (!items.length) return this.hideMention();
        const m = this.mention; m.q = mm[1]; m.items = items; m.sel = 0; m.show = true; this.range = { node: n, start: r.startOffset - mm[1].length - 1, end: r.startOffset };
        const rect = r.getBoundingClientRect(); const box = rect.width || rect.height ? rect : this.ed.getBoundingClientRect();
        this.pop.style.left = Math.min(box.left, innerWidth - 250) + 'px'; this.pop.style.top = (box.bottom + 6) + 'px'; this.renderMention();
      },
      renderMention() {
        const m = this.mention; this.pop.classList.remove('hidden'); this.pop.innerHTML = '';
        m.items.forEach((u, i) => {
          const b = document.createElement('button'); b.type = 'button'; b.className = 'menu-item w-full' + (i === m.sel ? ' active' : ''); b.setAttribute('role', 'option');
          b.innerHTML = '<span class="avatar h-5 w-5 text-[9px]" style="background:' + VT.esc(u.color) + '">' + VT.avatar(u) + '</span><span class="truncate">' + VT.esc(u.name) + '</span>';
          b.addEventListener('mousedown', (e) => { e.preventDefault(); this.pick(u); }); this.pop.appendChild(b);
        });
      },
      hideMention() { this.mention.show = false; if (this.pop) this.pop.classList.add('hidden'); },
      pick(u) {
        if (!u || !this.range) return; const { node, start, end } = this.range;
        const r = document.createRange(); r.setStart(node, start); r.setEnd(node, end); const sel = getSelection(); sel.removeAllRanges(); sel.addRange(r);
        document.execCommand('insertHTML', false, '<span class="mention" data-mention="' + (+u.id) + '" contenteditable="false">@' + VT.esc(u.name) + '</span>&nbsp;');
        this.hideMention(); this.emit();
      },
    }));
  });
})();
