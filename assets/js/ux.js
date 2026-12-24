/* Übergreifende Bedienhilfen: Beschriftungen, Verbindungsstatus, Ladebalken, Formularschutz, Dialogfokus, Schmale Seitenleiste.
   Alles hier beruht auf tatsächlich gemessenen Zuständen (Netzwerkfehler, laufende Anfragen); nichts wird simuliert. */
(() => {
  const CTL = 'input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=button]):not([type=submit]),select,textarea';
  let uid = 0;

  /* ---------- 1. Beschriftungen: <label class="label"> automatisch mit dem folgenden Feld verbinden ---------- */
  function labelize(root) {
    if (!root || root.nodeType !== 1) return;
    const labels = root.matches && root.matches('label.label') ? [root] : [];
    root.querySelectorAll && root.querySelectorAll('label.label:not([for])').forEach((l) => labels.push(l));
    labels.forEach((l) => {
      if (l.htmlFor || l.querySelector(CTL)) return;
      const nx = l.nextElementSibling;
      let el = nx && (nx.matches(CTL) ? nx : nx.querySelector(CTL));
      if (!el && l.parentElement) el = [...l.parentElement.querySelectorAll(CTL)].find((x) => l.compareDocumentPosition(x) & Node.DOCUMENT_POSITION_FOLLOWING);
      if (!el || (el.labels && el.labels.length)) return;
      if (!el.id) el.id = 'vt-f' + (++uid);
      l.htmlFor = el.id;
    });
    const btns = root.matches && root.matches('button') ? [root] : [];
    root.querySelectorAll && root.querySelectorAll('button:not([aria-label]):not([aria-labelledby])').forEach((b) => btns.push(b));
    btns.forEach((b) => {   // Schaltfläche ohne sichtbaren Text (z. B. Beschriftung nur ab sm sichtbar): verborgenen Text oder Titel als Namen nehmen
      if (b.hasAttribute('aria-label')) return;
      const hidden = b.textContent.trim(); const shown = (b.innerText || '').trim();
      if (!shown && hidden) b.setAttribute('aria-label', hidden); else if (!shown && b.title) b.setAttribute('aria-label', b.title);
    });
    const fields = root.matches && root.matches(CTL) ? [root] : [];
    root.querySelectorAll && root.querySelectorAll(CTL).forEach((f) => fields.push(f));
    fields.forEach((f) => {   // Notnagel: Feld ohne Beschriftung nimmt Titel oder Platzhalter als Namen
      if ((f.labels && f.labels.length) || f.hasAttribute('aria-label') || f.hasAttribute('aria-labelledby')) return;
      const t = f.getAttribute('title') || f.getAttribute('placeholder'); if (t) f.setAttribute('aria-label', t);
    });
  }

  /* ---------- 2. Ladebalken: unbestimmt, erscheint erst nach 300 ms, damit schnelle Anfragen nicht flackern ---------- */
  let pending = 0, barTimer = null, navigating = false, bar;
  const barOn = () => { if (!bar) return; clearTimeout(barTimer); barTimer = setTimeout(() => bar.classList.add('on'), 300); };
  const barOff = () => { if (pending > 0 || navigating) return; clearTimeout(barTimer); bar && bar.classList.remove('on'); };
  window.addEventListener('vt:req', (e) => { if (e.detail && e.detail.silent) return; pending++; barOn(); });
  window.addEventListener('vt:done', () => { pending = Math.max(0, pending - 1); barOff(); });
  document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0 || a.target === '_blank' || a.hasAttribute('download')) return;
    const u = new URL(a.href, location.href);
    if (u.origin !== location.origin || (u.pathname === location.pathname && u.search === location.search)) return;
    navigating = true; barOn();
  });
  window.addEventListener('pageshow', () => { navigating = false; barOff(); });

  /* ---------- 3. Verbindungsstatus: echte Netzwerkfehler und Browser-Status; automatische Wiederverbindung mit Backoff ---------- */
  let offline = false, retryTimer = null, delay = 4000;
  const store = () => window.Alpine && Alpine.store('net');
  function setOffline(v) {
    if (v === offline) return; offline = v;
    const n = store(); if (n) n.offline = v;
    if (v) { delay = 4000; schedule(); }
    else { clearTimeout(retryTimer); if (window.VT) VT.toast(VT.t('reconnected'), 'ok'); }
  }
  function schedule() {
    clearTimeout(retryTimer);
    retryTimer = setTimeout(() => probe(), delay); delay = Math.min(delay * 2, 30000);
  }
  async function probe() {
    const n = store(); if (n) n.checking = true;
    try { await VT.get('/notifications/count', { silent: true }); setOffline(false); } catch (e) { if (e.network || e.status === 0) { if (offline) schedule(); } else setOffline(false); }
    if (n) n.checking = false;
  }
  window.addEventListener('vt:netfail', () => setOffline(true));
  window.addEventListener('vt:netok', () => { if (offline) setOffline(false); });
  window.addEventListener('offline', () => setOffline(true));
  window.addEventListener('online', () => { if (offline) probe(); });

  /* ---------- 4. Doppelte Formularabsendung verhindern (klassische POST-Formulare wie Anmeldung/Abmeldung) ---------- */
  document.addEventListener('submit', (e) => {
    const f = e.target; if (!(f instanceof HTMLFormElement) || (f.method || '').toLowerCase() !== 'post') return;
    if (f.dataset.sent) { e.preventDefault(); return; }
    setTimeout(() => {
      if (e.defaultPrevented) return;
      f.dataset.sent = '1';
      f.querySelectorAll('button:not([type=button]),input[type=submit]').forEach((b) => b.setAttribute('aria-busy', 'true'));
      setTimeout(() => { delete f.dataset.sent; f.querySelectorAll('[aria-busy]').forEach((b) => b.removeAttribute('aria-busy')); }, 10000);
    }, 0);
  });

  /* ---------- 5. Dialoge: Fokus hineinsetzen, einsperren, danach zurückgeben ---------- */
  const FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]):not([type=hidden]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';
  const visible = (el) => el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden';
  let topDlg = null, lastFocus = null, rafDlg = 0;
  function scanDialogs() {
    rafDlg = 0;
    const list = [...document.querySelectorAll('[role=dialog][aria-modal=true],[role=alertdialog]')].filter(visible);
    const top = list[list.length - 1] || null;
    if (top && top !== topDlg) {
      if (!topDlg) lastFocus = document.activeElement;
      topDlg = top;
      if (!top.contains(document.activeElement)) { const f = [...top.querySelectorAll(FOCUSABLE)].find(visible); (f || top).focus && (f || (top.setAttribute('tabindex', '-1'), top)).focus(); }
    } else if (!top && topDlg) {
      topDlg = null;
      if (lastFocus && document.contains(lastFocus) && visible(lastFocus)) lastFocus.focus();
      lastFocus = null;
    }
  }
  const queueScan = () => { if (!rafDlg) rafDlg = requestAnimationFrame(scanDialogs); };
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Tab' || !topDlg) return;
    const f = [...topDlg.querySelectorAll(FOCUSABLE)].filter(visible); if (!f.length) return;
    const first = f[0], last = f[f.length - 1];
    if (!topDlg.contains(document.activeElement)) { e.preventDefault(); first.focus(); }
    else if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  });

  /* ---------- 6. Schmale Seitenleiste ---------- */
  function applyMini(on) {
    const a = document.querySelector('aside[data-side]'); if (!a) return;
    a.classList.toggle('side-mini', on); a.classList.toggle('lg:w-[68px]', on); a.classList.toggle('lg:w-[260px]', !on);
    a.querySelectorAll('.nav-item').forEach((n) => { if (on) { n.title = n.textContent.trim().replace(/\s+\d+$/, ''); } else n.removeAttribute('title'); });
    const b = document.querySelector('[data-side-toggle]'); if (b) { b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.setAttribute('aria-label', VT.t(on ? 'side_expand' : 'side_collapse')); const i = b.querySelector('i'); if (i) i.className = 'bx ' + (on ? 'bx-chevrons-right' : 'bx-chevrons-left'); }
  }
  window.VTUX = {
    mini: false,
    toggleSide() { this.mini = !this.mini; try { localStorage.setItem('vt-side-mini', this.mini ? '1' : '0'); } catch (e) { /* privat */ } applyMini(this.mini); },
    retry() { probe(); },
  };

  /* ---------- Start ---------- */
  function start() {
    bar = document.getElementById('vt-topbar');
    labelize(document.body);
    try { VTUX.mini = localStorage.getItem('vt-side-mini') === '1'; } catch (e) { /* privat */ }
    applyMini(VTUX.mini);
    new MutationObserver((muts) => {
      for (const m of muts) m.addedNodes.forEach((n) => { labelize(n); if (VTUX.mini && n.nodeType === 1) (n.matches('.nav-item') ? [n] : [...n.querySelectorAll('.nav-item')]).forEach((x) => { x.title = x.textContent.trim().replace(/\s+\d+$/, ''); }); });
      queueScan();
    }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class', 'hidden'] });
    queueScan();
  }
  document.addEventListener('alpine:init', () => { Alpine.store('net', { offline: false, checking: false }); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
