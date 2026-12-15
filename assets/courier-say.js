/* "Courier received" said aloud with the browser's own voice (nothing is sent anywhere). Asks
   modules/courier/mine.php?waiting=1 while the page is on screen — count and newest id of the login's own parcels at
   reception — and speaks once per new parcel across tabs. Switched per device on My couriers (localStorage wn-cour-voice). */
(function () {
  "use strict";
  var me = document.currentScript, base = me.getAttribute("data-base") || "", pending = null;
  if (!("speechSynthesis" in window)) return;
  function on() { try { return localStorage.getItem("wn-cour-voice") !== "off"; } catch (e) { return true; } }
  function said() { try { return +(localStorage.getItem("wn-cour-said") || 0); } catch (e) { return 0; } }
  function mark(id) { try { localStorage.setItem("wn-cour-said", String(id)); } catch (e) {} }
  function say(n) {
    var u = new SpeechSynthesisUtterance(n > 1 ? n + " couriers are waiting for you" : "Courier received");
    u.lang = document.documentElement.lang || "en"; window.speechSynthesis.speak(u);
  }
  function check() {
    if (document.hidden || !on()) return;
    fetch(base + "modules/courier/mine.php?waiting=1", { credentials: "same-origin", cache: "no-store" }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d || !d.n || d.last <= said()) return;
      mark(d.last);
      try { say(d.n); } catch (e) { pending = d.n; }
    }).catch(function () {});
  }
  document.addEventListener("click", function () { if (pending) { var n = pending; pending = null; say(n); } }, { once: false });
  document.addEventListener("visibilitychange", check);
  setTimeout(check, 2500); setInterval(check, 60000);
})();
