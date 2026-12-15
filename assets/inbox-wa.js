/* Inbox → WhatsApp chat screen (WhatsApp Web-like). Talks only to modules/inbox/index.php of this site:
   ?wa=chats / ?wa=thread / ?wa=tpls / ?wa=quick / ?fp=1, and POSTs (CSRF) wa_send / wa_tpl / wa_quick_save / wa_quick_off.
   Everything is drawn with textContent; media opens through ?wa=media (fetched from Meta, never kept). */
(function () {
  "use strict";
  var app = document.getElementById("waApp"); if (!app) return;
  var CSRF = app.dataset.csrf, ON = app.dataset.on === "1", STAGE = app.dataset.stage === "1";
  var listEl = document.getElementById("waList"), mainEl = document.getElementById("waMain"), findEl = document.getElementById("waFind");
  var S = { chats: [], peer: app.dataset.open || "", thread: null, fp: null, quick: null, tpls: null, busy: false };
  document.getElementById("waMe").textContent = app.dataset.me || "";

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function get(q) { return fetch("index.php?" + q, { credentials: "same-origin" }).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || "Not loaded"); return j; }); }); }
  function post(data) {
    var f = new FormData(); f.append("csrf", CSRF); Object.keys(data).forEach(function (k) { var v = data[k]; if (Array.isArray(v)) v.forEach(function (x) { f.append(k + "[]", x); }); else f.append(k, v); });
    return fetch("index.php", { method: "POST", body: f, credentials: "same-origin", headers: { "X-WN-Ajax": "1" } }).then(function (r) { return r.json().then(function (j) { if (!r.ok || j.error) throw new Error(j.error || "Not sent"); return j; }); });
  }
  function hm(ts) { var d = new Date(ts * 1000), n = new Date(); return d.toDateString() === n.toDateString() ? d.toTimeString().slice(0, 5) : d.toLocaleDateString(undefined, { day: "numeric", month: "short" }); }
  function day(ts) { var d = new Date(ts * 1000), n = new Date(), y = new Date(Date.now() - 864e5); return d.toDateString() === n.toDateString() ? "Today" : d.toDateString() === y.toDateString() ? "Yesterday" : d.toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short", year: "numeric" }); }
  function initials(s) { var w = String(s || "").replace(/[^A-Za-zÀ-ɏऀ-෿ ]/g, " ").trim().split(/\s+/); return ((w[0] || "#")[0] + (w[1] ? w[1][0] : "")).toUpperCase(); }
  function tickEl(t) { if (!t) return null; var s = el("span", "wa-tick wa-" + t, t === "failed" ? "!" : t === "sent" ? "✓" : "✓✓"); s.title = { sent: "Sent", delivered: "Delivered", read: "Read", failed: "Not delivered" }[t]; return s; }
  function label(c) { return c.name ? c.name : "+" + c.peer; }
  function toast(msg, bad) { var t = el("div", "wa-toast" + (bad ? " bad" : ""), msg); document.body.appendChild(t); setTimeout(function () { t.remove(); }, 4000); }

  /* ---------------- chat list ---------------- */
  function drawList() {
    var q = findEl.value.trim().toLowerCase(), digits = q.replace(/\D/g, ""), n = 0;
    listEl.innerHTML = "";
    S.chats.forEach(function (c) {
      if (q && label(c).toLowerCase().indexOf(q) < 0 && (!digits || c.peer.indexOf(digits) < 0)) return;
      n++;
      var a = el("button", "wa-row" + (c.peer === S.peer ? " on" : "") + (c.unread ? " unread" : "")); a.type = "button"; a.setAttribute("role", "listitem");
      a.appendChild(el("span", "wa-av", initials(c.name || "")));
      var mid = el("span", "wa-rmid"), top = el("span", "wa-rtop"); top.appendChild(el("b", "", label(c))); top.appendChild(el("time", "", hm(c.last)));
      var bot = el("span", "wa-rbot"), tk = tickEl(c.tick); if (tk) bot.appendChild(tk); bot.appendChild(el("span", "wa-prev", c.body));
      if (c.unread) bot.appendChild(el("span", "wa-badge", String(c.unread)));
      mid.appendChild(top); mid.appendChild(bot); a.appendChild(mid);
      a.onclick = function () { open(c.peer); }; listEl.appendChild(a);
    });
    if (digits.length >= 8 && !S.chats.some(function (c) { return c.peer.indexOf(digits) >= 0; })) {
      var nb = el("button", "wa-row wa-new"); nb.type = "button"; nb.appendChild(el("span", "wa-av", "+")); nb.appendChild(el("span", "wa-rmid", "Start a chat with +" + digits));
      nb.onclick = function () { open(digits); }; listEl.appendChild(nb); n++;
    }
    if (!n) listEl.appendChild(el("div", "wa-empty", q ? "No chat matches." : "No messages yet. New ones arrive here as customers write."));
  }
  function loadChats() { return get("wa=chats").then(function (j) { S.chats = j.chats; S.fp = j.fp; drawList(); }).catch(function (e) { listEl.innerHTML = ""; listEl.appendChild(el("div", "wa-empty", e.message)); }); }

  /* ---------------- conversation ---------------- */
  function open(peer) {
    S.peer = peer; app.classList.add("has-open");
    try { history.replaceState(null, "", "index.php?v=wa&p=" + encodeURIComponent(peer)); } catch (e) {}
    drawList(); loadThread(true);
  }
  function loadThread(scrollEnd) {
    if (!S.peer) return Promise.resolve();
    return get("wa=thread&p=" + encodeURIComponent(S.peer)).then(function (j) { S.thread = j; drawThread(scrollEnd); var c = S.chats.filter(function (x) { return x.peer === j.peer; })[0]; if (c && c.unread) { c.unread = 0; drawList(); } })
      .catch(function (e) { toast(e.message, true); });
  }
  function media(m) {
    var url = "index.php?wa=media&id=" + m.id, box = el("div", "wa-media"), mime = m.mime || "";
    if (m.type === "image" || m.type === "sticker") { var b = el("button", "wa-mbtn", "Show photo"); b.type = "button"; b.onclick = function () { var i = el("img"); i.alt = m.body || "photo"; i.src = url; i.onerror = function () { box.textContent = "The photo could not be fetched (it may have expired on WhatsApp)."; }; box.innerHTML = ""; var a = el("a"); a.href = url; a.target = "_blank"; a.rel = "noopener"; a.appendChild(i); box.appendChild(a); }; box.appendChild(b); }
    else if (m.type === "audio") { var au = el("audio"); au.controls = true; au.preload = "none"; au.src = url; box.appendChild(au); }
    else { var l = el("a", "wa-file", (m.type === "video" ? "▶ Video" : "📄 ") + (m.fname || (m.type === "video" ? "" : "File"))); l.href = url + (/^(application\/pdf|video\/mp4)$/.test(mime) ? "" : "&dl=1"); l.target = "_blank"; l.rel = "noopener"; box.appendChild(l); }
    return box;
  }
  function drawThread(scrollEnd) {
    var T = S.thread, keep = document.getElementById("waText"), draft = keep ? keep.value : "", list0 = document.getElementById("waMsgs");
    var atEnd = !list0 || list0.scrollHeight - list0.scrollTop - list0.clientHeight < 60;
    mainEl.innerHTML = "";
    var head = el("header", "wa-head"), back = el("button", "wa-back", "‹"); back.type = "button"; back.title = "Chats"; back.onclick = function () { app.classList.remove("has-open"); };
    head.appendChild(back); head.appendChild(el("span", "wa-av", initials(T.name)));
    var hn = el("div", "wa-hn"); hn.appendChild(el("b", "", T.name || "+" + T.peer)); hn.appendChild(el("small", "", "+" + T.peer)); head.appendChild(hn);
    var info = el("button", "wa-ic", "Contact"); info.type = "button"; info.onclick = function () { mainEl.classList.toggle("show-who"); }; head.appendChild(info);
    mainEl.appendChild(head);
    var who = el("div", "wa-who");
    who.appendChild(el("h3", "", "Who is this?"));
    if (T.who && T.who.length) T.who.forEach(function (w) { var a = el("a", "wa-whoi"); a.href = "../../" + w.url; a.appendChild(el("small", "", w.kind)); a.appendChild(el("b", "", w.name)); if (w.note) a.appendChild(el("span", "", w.note)); who.appendChild(a); });
    else who.appendChild(el("p", "wa-small", "Not found among the employees, candidates or customers you can open."));
    mainEl.appendChild(who);
    var msgs = el("div", "wa-msgs"); msgs.id = "waMsgs"; var lastDay = "";
    T.msgs.forEach(function (m) {
      var d = day(m.ts); if (d !== lastDay) { msgs.appendChild(el("div", "wa-day", d)); lastDay = d; }
      var b = el("div", "wa-b " + (m.dir === "out" ? "out" : "in") + (m.type === "template" ? " tpl" : ""));
      if (m.media) b.appendChild(media(m));
      var body = m.media ? String(m.body).replace(/^\[[a-z]+\]\s*/, "") : m.body; if (body && body !== m.fname) b.appendChild(el("div", "wa-txt", body));
      var meta = el("div", "wa-meta"); if (m.src === "app" && m.dir === "out") meta.appendChild(el("span", "wa-from", "phone · ")); if (m.type === "template") meta.appendChild(el("span", "wa-from", "template · "));
      meta.appendChild(el("span", "", hm(m.ts).length === 5 ? hm(m.ts) : new Date(m.ts * 1000).toTimeString().slice(0, 5))); var tk = tickEl(m.tick); if (tk) meta.appendChild(tk);
      b.appendChild(meta); msgs.appendChild(b);
    });
    if (!T.msgs.length) msgs.appendChild(el("div", "wa-empty", "No messages with this number yet. Start with an approved message."));
    mainEl.appendChild(msgs);
    mainEl.appendChild(composer(T, draft));
    if (scrollEnd || atEnd) msgs.scrollTop = msgs.scrollHeight; else if (list0) msgs.scrollTop = list0.scrollTop;
  }
  function left(sec) { var h = Math.floor(sec / 3600), m = Math.floor(sec % 3600 / 60); return h ? h + " h " + m + " min" : m + " min"; }
  function composer(T, draft) {
    var wrap = el("div", "wa-comp");
    if (!ON) { wrap.appendChild(el("div", "wa-note", "WhatsApp is not connected — replies are off.")); return wrap; }
    if (STAGE) wrap.appendChild(el("div", "wa-note", "Staging copy: nothing is sent from here."));
    var bar = el("div", "wa-cbar"), tb = el("button", "wa-ic", "Approved message"); tb.type = "button"; tb.title = "Send an approved template"; tb.onclick = function () { tplPicker(T.peer); }; bar.appendChild(tb);
    if (T.left > 0) {
      bar.appendChild(el("span", "wa-small", "Free replies for " + left(T.left)));
      var sug = el("div", "wa-sug"); sug.hidden = true;
      var ta = el("textarea"); ta.id = "waText"; ta.rows = 1; ta.maxLength = 4096; ta.placeholder = "Type a message — / for quick replies"; ta.value = draft; ta.setAttribute("aria-label", "Message");
      var send = el("button", "wa-send", "Send"); send.type = "button";
      function grow() { ta.style.height = "auto"; ta.style.height = Math.min(160, ta.scrollHeight) + "px"; }
      function doSend() { var t = ta.value.trim(); if (!t || S.busy) return; S.busy = true; send.disabled = true;
        post({ a: "wa_send", peer: T.peer, text: t }).then(function () { ta.value = ""; return Promise.all([loadThread(true), loadChats()]); }).catch(function (e) { toast(e.message, true); }).then(function () { S.busy = false; send.disabled = false; var x = document.getElementById("waText"); if (x) x.focus(); }); }
      var pick = -1;
      function showSug() {
        var v = ta.value; if (v.charAt(0) !== "/" || v.indexOf("\n") >= 0) { sug.hidden = true; return; }
        quick().then(function (Q) { var k = v.slice(1).toLowerCase(), hits = Q.filter(function (x) { return x.shortcut.indexOf(k) === 0 || x.text.toLowerCase().indexOf(k) >= 0; }).slice(0, 8);
          sug.innerHTML = ""; pick = hits.length ? 0 : -1;
          hits.forEach(function (x, i) { var o = el("button", "wa-sugi" + (i === 0 ? " on" : "")); o.type = "button"; o.appendChild(el("b", "", "/" + x.shortcut)); o.appendChild(el("span", "", x.text)); o.onmousedown = function (e) { e.preventDefault(); ta.value = x.text; sug.hidden = true; grow(); ta.focus(); }; sug.appendChild(o); });
          if (!hits.length) sug.appendChild(el("div", "wa-small", Q.length ? "No quick reply starts with that." : "No quick replies yet — add them with “/ Quick replies”."));
          sug.hidden = false; });
      }
      ta.addEventListener("input", function () { grow(); showSug(); });
      ta.addEventListener("keydown", function (e) {
        var items = sug.hidden ? [] : sug.querySelectorAll(".wa-sugi");
        if (items.length && (e.key === "ArrowDown" || e.key === "ArrowUp")) { e.preventDefault(); items[pick] && items[pick].classList.remove("on"); pick = (pick + (e.key === "ArrowDown" ? 1 : items.length - 1)) % items.length; items[pick].classList.add("on"); return; }
        if (items.length && (e.key === "Enter" || e.key === "Tab") && pick >= 0) { e.preventDefault(); items[pick].onmousedown({ preventDefault: function () {} }); return; }
        if (e.key === "Escape") { sug.hidden = true; return; }
        if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); doSend(); }
      });
      send.onclick = doSend;
      var row = el("div", "wa-crow"); row.appendChild(ta); row.appendChild(send);
      wrap.appendChild(sug); wrap.appendChild(bar); wrap.appendChild(row); setTimeout(grow, 0);
    } else {
      wrap.appendChild(el("div", "wa-note", "More than 24 hours since this customer last wrote (or they have not written yet). WhatsApp allows only an approved message now — or reply from the WhatsApp Business app."));
      wrap.appendChild(bar);
    }
    return wrap;
  }

  /* ---------------- dialogs: templates, quick replies ---------------- */
  function dialog(title) {
    var d = el("dialog", "wa-dlg"), h = el("div", "wa-dh"); h.appendChild(el("b", "", title)); var x = el("button", "wa-ic", "Close"); x.type = "button"; x.onclick = function () { d.close(); }; h.appendChild(x);
    d.appendChild(h); var body = el("div", "wa-db"); d.appendChild(body); document.body.appendChild(d); d.addEventListener("close", function () { d.remove(); }); d.showModal(); return body;
  }
  function tplPicker(peer) {
    var body = dialog("Send an approved message"); body.appendChild(el("p", "wa-small", "Loading the approved templates…"));
    get("wa=tpls").then(function (j) {
      body.innerHTML = "";
      if (!j.tpls.length) { body.appendChild(el("p", "", "No approved templates without pictures or links with variables. Make and get one approved in WhatsApp Manager first.")); return; }
      j.tpls.forEach(function (t) {
        var c = el("details", "wa-tpl"); var s = el("summary"); s.appendChild(el("b", "", t.name)); s.appendChild(el("small", "", " " + t.lang + " · " + t.category.toLowerCase())); c.appendChild(s);
        var prev = el("div", "wa-tprev"), ins = [];
        function fill() { var txt = t.body.replace(/\{\{(\d+)\}\}/g, function (m, n) { var v = ins[n - 1] && ins[n - 1].value.trim(); return v || "[" + n + "]"; }); prev.textContent = (t.head ? t.head + "\n" : "") + txt; }
        for (var i = 1; i <= t.vars; i++) { var inp = el("input"); inp.placeholder = "Value " + i; inp.maxLength = 1000; inp.oninput = fill; ins.push(inp); c.appendChild(inp); }
        c.appendChild(prev); fill();
        var go = el("button", "wa-send", "Send"); go.type = "button";
        go.onclick = function () { go.disabled = true; post({ a: "wa_tpl", peer: peer, name: t.name, lang: t.lang, vals: ins.map(function (x) { return x.value; }) })
          .then(function () { body.closest("dialog").close(); toast("Sent."); if (S.peer !== peer) open(peer); else { loadThread(true); loadChats(); } }).catch(function (e) { toast(e.message, true); go.disabled = false; }); };
        c.appendChild(go); body.appendChild(c);
      });
    }).catch(function (e) { body.innerHTML = ""; body.appendChild(el("p", "wa-err", e.message)); });
  }
  function quick(fresh) { if (S.quick && !fresh) return Promise.resolve(S.quick); return get("wa=quick").then(function (j) { S.quick = j.quick; return S.quick; }); }
  function quickManager() {
    var body = dialog("Quick replies");
    function draw(Q) {
      body.innerHTML = ""; body.appendChild(el("p", "wa-small", "Type / and the shortcut in a chat to insert one. Only you see your quick replies."));
      Q.forEach(function (x) { var r = el("div", "wa-qrow"); r.appendChild(el("b", "", "/" + x.shortcut)); r.appendChild(el("span", "", x.text));
        var ed = el("button", "wa-ic", "Edit"); ed.type = "button"; ed.onclick = function () { sc.value = x.shortcut; tx.value = x.text; id.value = x.id; sc.focus(); };
        var rm = el("button", "wa-ic", "Remove"); rm.type = "button"; rm.onclick = function () { post({ a: "wa_quick_off", id: x.id }).then(function (j) { S.quick = j.quick; draw(j.quick); }).catch(function (e) { toast(e.message, true); }); };
        r.appendChild(ed); r.appendChild(rm); body.appendChild(r); });
      var f = el("div", "wa-qform"), id = el("input"); id.type = "hidden"; id.value = "0";
      var sc = el("input"); sc.placeholder = "shortcut, e.g. thanks"; sc.maxLength = 30; var tx = el("textarea"); tx.placeholder = "The reply"; tx.maxLength = 1000; tx.rows = 3;
      var sv = el("button", "wa-send", "Save"); sv.type = "button"; sv.onclick = function () { post({ a: "wa_quick_save", id: id.value, shortcut: sc.value, text: tx.value }).then(function (j) { S.quick = j.quick; draw(j.quick); }).catch(function (e) { toast(e.message, true); }); };
      f.appendChild(id); f.appendChild(sc); f.appendChild(tx); f.appendChild(sv); body.appendChild(f);
    }
    quick(true).then(draw).catch(function (e) { body.appendChild(el("p", "wa-err", e.message)); });
  }
  document.getElementById("waQuickBtn").onclick = quickManager;

  /* ---------------- live ---------------- */
  findEl.addEventListener("input", drawList);
  function tick() {
    if (document.hidden) return;
    get("fp=1").then(function (j) { if (S.fp !== null && j.fp !== S.fp) { loadChats(); if (S.peer) loadThread(false); } S.fp = j.fp; }).catch(function () {});
  }
  loadChats().then(function () { if (S.peer) open(S.peer); });
  setInterval(tick, 4000); document.addEventListener("visibilitychange", tick);
})();
