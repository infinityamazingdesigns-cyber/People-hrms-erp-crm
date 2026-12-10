/* List tools on every list of the site (tables with 6+ rows): find, filters on columns that repeat values (several at
   once), sort by any column, choose columns, rows per page 5 / 15 / 20 / 50 / All, download the rows shown (CSV),
   and a scroll bar above wide lists. Each login's browser remembers page size, columns and order per list.
   Works on the page only: nothing is sent, and rows hidden by a filter still go with a form that is saved. Opt out: class "no-tools". */
(function () {
  var d = document, SIZES = [5, 15, 20, 50, 0], MIN = 6;
  function txt(c) { return (c.innerText || c.textContent || '').replace(/\s+/g, ' ').trim(); }
  function store(k, v) { try { if (v === undefined) return JSON.parse(localStorage.getItem(k) || 'null'); localStorage.setItem(k, JSON.stringify(v)); } catch (e) { return null; } }
  function num(s) { var t = s.replace(/[,\s₹$€£]|Dr|Cr/g, ''); if (/^[−-]?\d+(\.\d+)?%?$/.test(t)) return parseFloat(t.replace('−', '-')); var dt = Date.parse(s); return isNaN(dt) || !/\d{4}|\d{1,2} [A-Z][a-z]{2}/.test(s) ? null : dt; }
  function esc(s) { return '"' + String(s).replace(/"/g, '""') + '"'; }

  d.querySelectorAll('main table').forEach(function (tb, ti) {
    if (tb.classList.contains('no-tools') || tb.closest('.dash-card,.no-tools') || tb.dataset.tt) return;
    var head = tb.tHead ? tb.tHead.rows[tb.tHead.rows.length - 1] : null;
    var all = Array.prototype.slice.call(tb.rows);
    if (!head && all.length && Array.prototype.every.call(all[0].cells, function (c) { return c.tagName === 'TH'; })) head = all[0];
    if (!head) return;
    var rows = all.filter(function (r) { return r !== head && !(tb.tHead && tb.tHead.contains(r)) && !(tb.tFoot && tb.tFoot.contains(r)); });
    if (rows.some(function (r) { return Array.prototype.some.call(r.cells, function (c) { return c.colSpan > 1 && c.tagName === 'TH' || c.rowSpan > 1; }); })) return;   // grouped lists keep their own layout
    var data = rows.filter(function (r) { return r.cells.length === head.cells.length; });
    if (data.length < MIN) return;
    tb.dataset.tt = '1';
    var nc = head.cells.length, key = 'wn-tt:' + location.pathname + location.search.replace(/[?&](id|page)=\d+/g, '') + ':' + ti;
    var st = store(key) || {}; st.size = SIZES.indexOf(st.size) >= 0 ? st.size : 20; st.hide = st.hide || []; st.sort = st.sort || null;
    var state = { q: '', f: {}, page: 0 };
    var vals = data.map(function (r) { return Array.prototype.map.call(r.cells, txt); });

    var bar = d.createElement('div'); bar.className = 'tt-bar';
    var q = d.createElement('input'); q.type = 'search'; q.placeholder = 'Find in this list'; q.setAttribute('aria-label', 'Find in this list'); bar.appendChild(q);
    var filt = d.createElement('details'); filt.className = 'tt-pop'; filt.innerHTML = '<summary>Filters</summary><div></div>';
    var fb = filt.lastChild, nf = 0;
    for (var c = 0; c < nc; c++) {
      var cnt = {}; vals.forEach(function (v) { var x = (v[c] || '').slice(0, 60); if (x !== '') cnt[x] = (cnt[x] || 0) + 1; });
      var ks = Object.keys(cnt), name = txt(head.cells[c]);
      if (!name || ks.length < 2 || ks.length > 25 || ks.length === vals.length) continue;
      nf++; var h4 = d.createElement('h4'); h4.textContent = name; fb.appendChild(h4);
      ks.sort().forEach(function (k) { var l = d.createElement('label'), i = d.createElement('input'); i.type = 'checkbox'; i.value = k; i.dataset.c = c; l.appendChild(i); l.appendChild(d.createTextNode(' ' + k + ' (' + cnt[k] + ')')); fb.appendChild(l); });
    }
    if (nf) { var clr = d.createElement('button'); clr.type = 'button'; clr.className = 'btn sm ghost'; clr.textContent = 'Clear filters'; fb.appendChild(clr); bar.appendChild(filt);
      clr.onclick = function () { fb.querySelectorAll('input:checked').forEach(function (i) { i.checked = false; }); state.f = {}; filt.removeAttribute('data-on'); filt.firstChild.textContent = 'Filters'; state.page = 0; draw(); }; }
    var colp = d.createElement('details'); colp.className = 'tt-pop'; colp.innerHTML = '<summary>Columns</summary><div></div>';
    for (c = 0; c < nc; c++) { var nm = txt(head.cells[c]); if (!nm) continue; var l2 = d.createElement('label'), i2 = d.createElement('input'); i2.type = 'checkbox'; i2.dataset.col = c; i2.checked = st.hide.indexOf(c) < 0; l2.appendChild(i2); l2.appendChild(d.createTextNode(' ' + nm)); colp.lastChild.appendChild(l2); }
    bar.appendChild(colp);
    var sz = d.createElement('select'); sz.setAttribute('aria-label', 'Rows per page');
    SIZES.forEach(function (s) { var o = d.createElement('option'); o.value = s; o.textContent = s ? s + ' rows' : 'All rows'; if (s === st.size) o.selected = true; sz.appendChild(o); }); bar.appendChild(sz);
    var pg = d.createElement('span'); pg.className = 'tt-pg'; bar.appendChild(pg);
    var csv = d.createElement('button'); csv.type = 'button'; csv.className = 'btn sm ghost'; csv.textContent = 'CSV'; csv.title = 'Download the rows shown'; bar.appendChild(csv);
    var n = d.createElement('span'); n.className = 'tt-n'; bar.appendChild(n);
    var box = tb.closest('.tbl-wrap') || tb; box.parentNode.insertBefore(bar, box);

    for (c = 0; c < nc; c++) (function (c) { var th = head.cells[c]; if (!txt(th) || th.querySelector('input,select,button')) return; th.classList.add('tt-s'); th.tabIndex = 0; th.setAttribute('aria-sort', 'none');
      var go = function () { st.sort = st.sort && st.sort[0] === c && st.sort[1] === 1 ? [c, -1] : [c, 1]; store(key, st); sort(); draw(); };
      th.addEventListener('click', go); th.addEventListener('keydown', function (e) { if (e.key === 'Enter') go(); }); })(c);

    var order = data.slice(), parent = data[0].parentNode;
    function sort() {
      head.querySelectorAll('th').forEach(function (h) { if (h.classList.contains('tt-s')) h.setAttribute('aria-sort', 'none'); });
      if (!st.sort || st.sort[0] >= nc) { order = data.slice(); } else {
        var c = st.sort[0], dir = st.sort[1]; head.cells[c].setAttribute('aria-sort', dir > 0 ? 'ascending' : 'descending');
        order = data.slice().sort(function (a, b) { var x = txt(a.cells[c]), y = txt(b.cells[c]), nx = num(x), ny = num(y);
          return dir * (nx !== null && ny !== null ? nx - ny : x.localeCompare(y, undefined, { numeric: true, sensitivity: 'base' })); });
      }
      order.forEach(function (r) { parent.appendChild(r); });
    }
    function match(r) {
      var v = Array.prototype.map.call(r.cells, txt);
      if (state.q && v.join(' ').toLowerCase().indexOf(state.q) < 0) return false;
      for (var c in state.f) if (state.f[c].length && state.f[c].indexOf((v[c] || '').slice(0, 60)) < 0) return false;
      return true;
    }
    var shown = [];
    function draw() {
      shown = order.filter(match);
      var size = st.size || shown.length || 1, pages = Math.max(1, Math.ceil(shown.length / size)); if (state.page >= pages) state.page = pages - 1;
      var a = state.page * size, b = a + size;
      order.forEach(function (r) { r.hidden = true; }); shown.forEach(function (r, i) { r.hidden = i < a || i >= b; });
      for (var c = 0; c < nc; c++) { var hide = st.hide.indexOf(c) >= 0; head.cells[c].hidden = hide; all.forEach(function (r) { if (r.cells.length === nc) r.cells[c].hidden = hide; }); }
      n.textContent = shown.length === data.length ? data.length + ' rows' : shown.length + ' of ' + data.length + ' rows';
      pg.innerHTML = ''; if (pages > 1) {
        var btn = function (t, p, lab) { var x = d.createElement('button'); x.type = 'button'; x.textContent = t; x.setAttribute('aria-label', lab); x.disabled = p < 0 || p >= pages || p === state.page; x.onclick = function () { state.page = p; draw(); }; pg.appendChild(x); };
        btn('‹', state.page - 1, 'Previous page'); var s = d.createElement('span'); s.textContent = (state.page + 1) + ' / ' + pages; pg.appendChild(s); btn('›', state.page + 1, 'Next page');
      }
      if (window.__wnTop) window.__wnTop();
    }
    q.addEventListener('input', function () { state.q = q.value.trim().toLowerCase(); state.page = 0; draw(); });
    fb.addEventListener('change', function () { state.f = {}; fb.querySelectorAll('input:checked').forEach(function (i) { (state.f[i.dataset.c] = state.f[i.dataset.c] || []).push(i.value); });
      var k = fb.querySelectorAll('input:checked').length; if (k) filt.setAttribute('data-on', ''); else filt.removeAttribute('data-on'); filt.firstChild.textContent = 'Filters' + (k ? ' (' + k + ')' : ''); state.page = 0; draw(); });
    colp.addEventListener('change', function (e) { var c = +e.target.dataset.col; st.hide = st.hide.filter(function (x) { return x !== c; }); if (!e.target.checked) st.hide.push(c); store(key, st); draw(); });
    sz.addEventListener('change', function () { st.size = +sz.value; state.page = 0; store(key, st); draw(); });
    csv.addEventListener('click', function () {
      var cols = []; for (var c = 0; c < nc; c++) if (st.hide.indexOf(c) < 0 && txt(head.cells[c])) cols.push(c);
      var lines = [cols.map(function (c) { return esc(txt(head.cells[c])); }).join(',')].concat(shown.map(function (r) { return cols.map(function (c) { var v = txt(r.cells[c]); return esc(/^[=+\-@]/.test(v) ? "'" + v : v); }).join(','); }));
      var a = d.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv' }));
      a.download = (d.title.split('·')[0].trim() || 'list').replace(/[^\w-]+/g, '-') + '.csv'; d.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    });
    sort(); draw();
  });

  /* a scroll bar above every list wider than its box, moving with it */
  function tops() {
    d.querySelectorAll('.tbl-wrap').forEach(function (w) {
      var t = w.previousElementSibling && w.previousElementSibling.classList.contains('tt-top') ? w.previousElementSibling : null;
      var need = w.scrollWidth > w.clientWidth + 2;
      if (!need) { if (t) t.hidden = true; return; }
      if (!t) { t = d.createElement('div'); t.className = 'tt-top'; t.setAttribute('aria-hidden', 'true'); t.appendChild(d.createElement('div')); w.parentNode.insertBefore(t, w);
        var lock = 0; t.addEventListener('scroll', function () { if (lock) { lock = 0; return; } lock = 1; w.scrollLeft = t.scrollLeft; });
        w.addEventListener('scroll', function () { if (lock) { lock = 0; return; } lock = 1; t.scrollLeft = w.scrollLeft; }); }
      t.hidden = false; t.firstChild.style.width = w.scrollWidth + 'px';
    });
  }
  window.__wnTop = tops; tops(); addEventListener('resize', tops);
})();
