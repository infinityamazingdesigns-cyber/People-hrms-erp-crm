/* Celebration cards — draws a card on a canvas in the browser, plays its opening and effect, downloads it as a picture
   and plays the traditional birthday tune (public domain) with Web Audio on a click. Nothing is sent or kept.
   Use: <div class="cel-stage" data-cel='{view JSON}'></div> — or CEL.mount(el, view). */
(function () {
  "use strict";
  var W = 1080, H = 1350;
  var reduce = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  function wrap(ctx, text, maxW) {
    var out = [];
    String(text || "").split("\n").forEach(function (para) {
      var words = para.split(/\s+/), line = "";
      words.forEach(function (w) {
        var t = line ? line + " " + w : w;
        if (ctx.measureText(t).width > maxW && line) { out.push(line); line = w; } else line = t;
      });
      out.push(line);
    });
    return out;
  }
  function deco(ctx, v) {
    var a = v.design.accent, k = v.design.key;
    ctx.save();
    if (k === "navy" || k === "emerald") {
      ctx.strokeStyle = a; ctx.lineWidth = 3; ctx.globalAlpha = 0.9;
      ctx.strokeRect(46, 46, W - 92, H - 92); ctx.globalAlpha = 0.45; ctx.strokeRect(62, 62, W - 124, H - 124);
      [[46, 46], [W - 46, 46], [46, H - 46], [W - 46, H - 46]].forEach(function (p) { ctx.beginPath(); ctx.arc(p[0], p[1], 10, 0, 7); ctx.fillStyle = a; ctx.globalAlpha = 1; ctx.fill(); });
    } else if (k === "confetti") {
      var cols = ["#FF5C8A", "#FFC24B", "#3DD6B5", "#6C7BFF"], r = 7;
      for (var i = 0; i < 90; i++) { var x = (i * 137.5) % W, y = (i * 71.3) % 360 + (i % 2 ? 0 : H - 380); ctx.fillStyle = cols[i % 4]; ctx.globalAlpha = 0.85; ctx.save(); ctx.translate(x, y); ctx.rotate(i); ctx.fillRect(-r, -r / 2, r * 2, r); ctx.restore(); }
    } else if (k === "blush") {
      ctx.globalAlpha = 0.35; ctx.fillStyle = a;
      [[120, 150, 90], [W - 140, 190, 70], [150, H - 170, 80], [W - 110, H - 150, 100]].forEach(function (c) {
        for (var p = 0; p < 5; p++) { ctx.beginPath(); ctx.ellipse(c[0] + Math.cos(p * 1.257) * c[2] * 0.5, c[1] + Math.sin(p * 1.257) * c[2] * 0.5, c[2] * 0.45, c[2] * 0.25, p * 1.257, 0, 7); ctx.fill(); }
      });
    } else if (k === "sunset") {
      ctx.globalAlpha = 0.18; ctx.fillStyle = "#fff";
      for (var s = 0; s < 6; s++) { ctx.beginPath(); ctx.arc(W / 2, H + 120, 300 + s * 140, Math.PI, 2 * Math.PI); ctx.lineWidth = 2; ctx.strokeStyle = "#fff"; ctx.stroke(); }
    } else {
      ctx.fillStyle = a; ctx.globalAlpha = 1; ctx.fillRect(W / 2 - 60, 250, 120, 6);
    }
    ctx.restore();
  }
  function draw(canvas, v) {
    var ctx = canvas.getContext("2d"), g = ctx.createLinearGradient(0, 0, W, H);
    g.addColorStop(0, v.design.bg[0]); g.addColorStop(1, v.design.bg[1]);
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    deco(ctx, v);
    ctx.textAlign = "center"; ctx.fillStyle = v.design.accent;
    ctx.font = "600 34px system-ui, sans-serif"; ctx.fillText((v.org || "").toUpperCase(), W / 2, 170);
    ctx.fillStyle = v.design.ink; ctx.font = "700 92px Georgia, 'Times New Roman', serif";
    wrap(ctx, v.headline, W - 200).forEach(function (l, i) { ctx.fillText(l, W / 2, 360 + i * 104); });
    var y = 360 + wrap(ctx, v.headline, W - 200).length * 104 + 30;
    ctx.fillStyle = v.design.accent; ctx.font = "700 76px system-ui, sans-serif";
    wrap(ctx, v.name, W - 180).forEach(function (l) { ctx.fillText(l, W / 2, y); y += 88; });
    if (v.years) { ctx.font = "600 40px system-ui, sans-serif"; ctx.fillText(v.years + (v.years === 1 ? " year" : " years"), W / 2, y); y += 60; }
    y += 40; ctx.fillStyle = v.design.ink; ctx.font = "400 42px system-ui, sans-serif";
    wrap(ctx, v.message, W - 240).slice(0, 9).forEach(function (l) { ctx.fillText(l, W / 2, y); y += 58; });
    if (v.signed) { ctx.font = "italic 36px Georgia, serif"; ctx.globalAlpha = 0.9; wrap(ctx, v.signed, W - 240).slice(0, 3).forEach(function (l, i) { ctx.fillText(l, W / 2, H - 200 + i * 46); }); ctx.globalAlpha = 1; }
  }
  function effect(fx, v, kind, ms) {
    if (reduce || kind === "none") return;
    var c = fx.getContext("2d"), parts = [], t0 = performance.now(), cols = [v.design.accent, "#FF5C8A", "#FFC24B", "#3DD6B5", "#6C7BFF"];
    for (var i = 0; i < (kind === "balloons" ? 14 : 120); i++) parts.push({ x: Math.random() * W, y: kind === "balloons" ? H + Math.random() * 600 : -Math.random() * H, s: 0.6 + Math.random(), r: Math.random() * 6, c: cols[i % cols.length] });
    (function frame(now) {
      var t = now - t0; c.clearRect(0, 0, W, H);
      parts.forEach(function (p) {
        if (kind === "confetti") { p.y += 6 * p.s; p.r += 0.08; c.save(); c.translate(p.x + Math.sin(p.y / 60) * 20, p.y); c.rotate(p.r); c.fillStyle = p.c; c.fillRect(-8, -4, 16, 8); c.restore(); }
        else if (kind === "balloons") { p.y -= 3 * p.s; c.fillStyle = p.c; c.beginPath(); c.ellipse(p.x, p.y, 34, 44, 0, 0, 7); c.fill(); c.strokeStyle = "rgba(0,0,0,.25)"; c.beginPath(); c.moveTo(p.x, p.y + 44); c.lineTo(p.x + Math.sin(p.y / 40) * 8, p.y + 140); c.stroke(); }
        else { var a = (Math.sin(t / 200 + p.r * 10) + 1) / 2; c.globalAlpha = a; c.fillStyle = "#fff"; var x = p.x, y = (p.r * 220) % H; c.beginPath(); c.moveTo(x, y - 14); c.lineTo(x + 4, y); c.lineTo(x, y + 14); c.lineTo(x - 4, y); c.fill(); c.globalAlpha = 1; }
      });
      if (t < ms) requestAnimationFrame(frame); else c.clearRect(0, 0, W, H);
    })(t0);
  }
  var tune = [["G4", 0.75], ["G4", 0.25], ["A4", 1], ["G4", 1], ["C5", 1], ["B4", 2], ["G4", 0.75], ["G4", 0.25], ["A4", 1], ["G4", 1], ["D5", 1], ["C5", 2],
    ["G4", 0.75], ["G4", 0.25], ["G5", 1], ["E5", 1], ["C5", 1], ["B4", 1], ["A4", 2], ["F5", 0.75], ["F5", 0.25], ["E5", 1], ["C5", 1], ["D5", 1], ["C5", 2]];
  var NOTE = { C: 0, D: 2, E: 4, F: 5, G: 7, A: 9, B: 11 };
  function play() {
    var AC = window.AudioContext || window.webkitAudioContext; if (!AC) return;
    var ac = new AC(), t = ac.currentTime + 0.05, beat = 0.42;
    tune.forEach(function (n) {
      var m = n[0].match(/([A-G])(\d)/), midi = 12 * (+m[2] + 1) + NOTE[m[1]], f = 440 * Math.pow(2, (midi - 69) / 12);
      var o = ac.createOscillator(), g = ac.createGain(); o.type = "triangle"; o.frequency.value = f;
      g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.25, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + n[1] * beat * 0.95);
      o.connect(g); g.connect(ac.destination); o.start(t); o.stop(t + n[1] * beat); t += n[1] * beat;
    });
  }
  function mount(el, v) {
    el.innerHTML = "";
    var box = document.createElement("div"); box.className = "cel-card cel-o-" + (reduce ? "none" : v.opening);
    var cv = document.createElement("canvas"); cv.width = W; cv.height = H; cv.setAttribute("role", "img"); cv.setAttribute("aria-label", v.headline + " — " + v.name);
    var fx = document.createElement("canvas"); fx.width = W; fx.height = H; fx.className = "cel-fx"; fx.setAttribute("aria-hidden", "true");
    box.appendChild(cv); box.appendChild(fx); el.appendChild(box);
    draw(cv, v); setTimeout(function () { effect(fx, v, v.effect, 6000); }, reduce ? 0 : 700);
    var bar = document.createElement("div"); bar.className = "row cel-bar";
    function btn(label, fn) { var b = document.createElement("button"); b.type = "button"; b.className = "btn sm ghost"; b.textContent = label; b.onclick = fn; bar.appendChild(b); }
    btn("Play again", function () { mount(el, v); });
    btn("Download picture", function () { var a = document.createElement("a"); a.download = (v.name || "card").replace(/[^\w-]+/g, "-") + ".png"; a.href = cv.toDataURL("image/png"); a.click(); });
    if (v.occasion === "birthday") btn("Play the birthday tune", play);
    el.appendChild(bar);
    if (v.wishes && v.wishes.length) {
      var ul = document.createElement("div"); ul.className = "cel-wishes";
      v.wishes.forEach(function (w) { var d = document.createElement("div"); d.className = "cel-wish"; var b = document.createElement("b"); b.textContent = w.by; d.appendChild(b); d.appendChild(document.createTextNode(" — " + w.text)); ul.appendChild(d); });
      el.appendChild(ul);
    }
  }
  window.CEL = { mount: mount, draw: draw };
  document.querySelectorAll("[data-cel]").forEach(function (el) { try { mount(el, JSON.parse(el.getAttribute("data-cel"))); } catch (e) {} });
})();
