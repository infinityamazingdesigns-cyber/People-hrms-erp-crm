/* Uniform shell: menu open / close on phones, icon rail on computers (remembered), find in menu, groups remember
   whether they are open, light / dark / as the device (remembered), menus close on a click outside or Esc.
   Reads the page only; sends nothing. */
(function () {
  var d = document, ls = function (k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { return null; } };
  d.addEventListener('click', function (e) {
    var t = e.target;
    if (t.closest('[data-side-open]')) { d.body.classList.toggle('side-open'); return; }
    if (t.closest('[data-side-close]')) { d.body.classList.remove('side-open'); return; }
    if (t.closest('[data-rail]')) { var on = d.documentElement.classList.toggle('rail'); ls('wn-rail', on ? '1' : null); return; }
    if (t.closest('[data-theme]')) {
      var cur = d.documentElement.dataset.theme || '', nx = cur === '' ? 'dark' : cur === 'dark' ? 'light' : '';
      if (nx) d.documentElement.dataset.theme = nx; else delete d.documentElement.dataset.theme;
      ls('wn-theme', nx || null); return;
    }
    d.querySelectorAll('details.who[open],details.tt-pop[open]').forEach(function (x) { if (!x.contains(t)) x.open = false; });
  });
  d.addEventListener('keydown', function (e) { if (e.key === 'Escape') { d.body.classList.remove('side-open'); d.querySelectorAll('details.who[open],details.tt-pop[open]').forEach(function (x) { x.open = false; }); } });
  var key = 'wn-grp', saved = {};
  try { saved = JSON.parse(ls(key) || '{}') || {}; } catch (e) {}
  d.querySelectorAll('.side details.grp-d').forEach(function (g) {
    var k = g.dataset.g; if (k in saved && !g.querySelector('.item.on')) g.open = !!saved[k];
    g.addEventListener('toggle', function () { saved[k] = g.open ? 1 : 0; ls(key, JSON.stringify(saved)); });
  });
  var f = d.querySelector('[data-side-find]');
  if (f) f.addEventListener('input', function () {
    var q = f.value.trim().toLowerCase();
    d.querySelectorAll('.side details.grp-d').forEach(function (g) {
      var any = 0; g.querySelectorAll('.item').forEach(function (a) { var m = !q || a.textContent.toLowerCase().indexOf(q) >= 0 || (a.title || '').toLowerCase().indexOf(q) >= 0; a.classList.toggle('hide', !m); if (m) any++; });
      g.hidden = !any; if (q && any) g.open = true;
    });
  });
  var on = d.querySelector('.side .item.on'); if (on && on.scrollIntoView) on.scrollIntoView({ block: 'nearest' });
})();
