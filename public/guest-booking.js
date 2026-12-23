/*
 * Naoero Airlines: shows a guest's booking on /return-main.
 *
 *   <div id="guest-booking"></div>
 *   <script src="https://api.napacificbridge.info/guest-booking.js" defer></script>
 *
 * Reads SearchType, ReferenceNumber and TravelerSurname from the page's
 * address, asks the Naoero backend (which holds the airline key) and prints
 * everything it answers into #guest-booking. In React, call
 * NaoeroGuestBooking.show(element) yourself, or find() for the data alone.
 */
(function () {
  "use strict";

  var script = document.currentScript;
  var API = script && script.src ? new URL(script.src).origin : "https://api.napacificbridge.info";

  /** The three values from the address, whatever their letter case. */
  function params(search) {
    var out = {};
    new URLSearchParams(search === undefined ? location.search : search).forEach(function (value, key) {
      var k = key.toLowerCase();
      if (k === "searchtype") out.searchType = value;
      if (k === "referencenumber") out.referenceNumber = value;
      if (k === "travelersurname") out.travelerSurname = value;
    });
    return out;
  }

  /** What the browser says about itself, for the airline's visit log. */
  function client() {
    var n = navigator, s = window.screen || {}, c = n.connection || {}, zone;
    try { zone = Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) { /* not known */ }
    var out = {
      page: location.origin + location.pathname,
      referrer: document.referrer, timeZone: zone, utcOffset: -new Date().getTimezoneOffset(),
      languages: (n.languages || []).join(","), screen: s.width + "x" + s.height, colorDepth: s.colorDepth,
      viewport: window.innerWidth + "x" + window.innerHeight, pixelRatio: window.devicePixelRatio,
      orientation: s.orientation && s.orientation.type, touchPoints: n.maxTouchPoints, platform: n.platform,
      cores: n.hardwareConcurrency, memory: n.deviceMemory, connection: c.effectiveType, saveData: c.saveData, cookies: n.cookieEnabled,
    };
    if (!n.userAgentData || !n.userAgentData.getHighEntropyValues) return Promise.resolve(out);
    var hints = n.userAgentData.getHighEntropyValues(["model", "platformVersion"]).then(function (h) {
      out.model = h.model; out.platformVersion = h.platformVersion;
      return out;
    }, function () { return out; });
    return Promise.race([hints, new Promise(function (done) { setTimeout(done, 500, out); })]);
  }

  /** The booking: {booking, sections, zenith}. Fails with an Error that has .code, .status and a message for the guest. */
  function find(query) {
    var q = query || params();
    function failure(status, code, message, retryAfter) {
      var e = new Error(message);
      e.status = status; e.code = code; e.retryAfter = retryAfter;
      return e;
    }
    return client().then(function (info) {
      return fetch(API + "/api/v1/guest/bookings/find", {
        method: "POST", credentials: "omit", cache: "no-store", referrerPolicy: "origin",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ searchType: q.searchType, referenceNumber: q.referenceNumber, travelerSurname: q.travelerSurname, client: info }),
      });
    }).then(function (res) {
      return res.json().catch(function () { return null; }).then(function (body) {
        if (res.ok && body && body.sections) return body;
        var err = (body && body.error) || {};
        throw failure(res.status, err.code || "error", err.message || "Something went wrong. Please try again.", Number(res.headers.get("Retry-After")) || null);
      });
    }, function () {
      throw failure(0, "network", "We can't reach Naoero Airlines right now. Check your connection and try again.");
    });
  }

  /* Everything is written as text, never as HTML. */
  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
  }

  /** Every remaining value of the airline's answer, whatever its shape. */
  function tree(value) {
    var list = el("ul", "ngb-tree");
    Object.keys(value).forEach(function (key) {
      var v = value[key];
      if (v === null || v === "" || (typeof v === "object" && !Object.keys(v).length)) return;
      var li = el("li");
      if (typeof v === "object") {
        var box = el("details");
        box.appendChild(el("summary", null, Array.isArray(value) ? "#" + (Number(key) + 1) : key));
        // Built when opened: seat maps are large.
        box.addEventListener("toggle", function () { if (box.open && box.children.length < 2) box.appendChild(tree(v)); });
        li.appendChild(box);
      } else {
        li.appendChild(el("b", null, key + ": "));
        li.appendChild(document.createTextNode(String(v)));
      }
      list.appendChild(li);
    });
    return list;
  }

  var CSS = ".ngb{font-family:inherit;color:#012169;max-width:960px;margin:0 auto;padding:16px}.ngb section{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px 20px;margin:0 0 16px}" +
    ".ngb h2{font-size:20px;font-weight:700;margin:0 0 12px}.ngb h3{font-size:16px;font-weight:600;margin:16px 0 4px}.ngb dl{margin:0}.ngb .ngb-row{display:flex;flex-wrap:wrap;gap:4px 16px;padding:6px 0;border-bottom:1px solid #f1f5f9}" +
    ".ngb dt{flex:0 0 190px;color:#64748b;margin:0}.ngb dd{flex:1 1 200px;margin:0;font-weight:600;overflow-wrap:anywhere}.ngb a.ngb-link{display:inline-block;margin:12px 12px 0 0;padding:10px 18px;border-radius:8px;background:#FFC631;color:#012169;font-weight:700;text-decoration:none}" +
    ".ngb .ngb-message{text-align:center;padding:40px 16px}.ngb .ngb-tree{list-style:none;margin:0;padding-left:16px;font-size:13px;overflow-wrap:anywhere}.ngb summary{cursor:pointer}";

  function style() {
    if (document.getElementById("ngb-style")) return;
    var s = el("style", null, CSS);
    s.id = "ngb-style";
    document.head.appendChild(s);
  }

  /** Prints the data from find() into the element. */
  function render(target, data) {
    style();
    var root = el("div", "ngb");
    data.sections.forEach(function (section) {
      var box = el("section");
      box.appendChild(el("h2", null, section.title));
      section.items.forEach(function (item) {
        if (item.title) box.appendChild(el("h3", null, item.title));
        var dl = el("dl");
        item.rows.forEach(function (r) {
          var row = el("div", "ngb-row");
          row.appendChild(el("dt", null, r.label));
          row.appendChild(el("dd", null, r.value));
          dl.appendChild(row);
        });
        box.appendChild(dl);
        item.links.forEach(function (link) {
          if (!/^https?:\/\//i.test(link.url)) return;
          var a = el("a", "ngb-link", link.label);
          a.href = link.url; a.target = "_blank"; a.rel = "noopener noreferrer";
          box.appendChild(a);
        });
      });
      root.appendChild(box);
    });
    var all = el("section"), more = el("details");
    more.appendChild(el("summary", null, "All booking data"));
    more.appendChild(tree(data.zenith));
    all.appendChild(more);
    root.appendChild(all);
    target.replaceChildren(root);
  }

  /** Reads the address, asks for the booking and prints it, or the reason it can't. */
  function show(target, query) {
    style();
    var box = typeof target === "string" ? document.querySelector(target) : target;
    function message(text) {
      var root = el("div", "ngb"), p = el("p", "ngb-message", text);
      p.setAttribute("role", "status");
      root.appendChild(p);
      box.replaceChildren(root);
    }
    message("Loading your booking…");
    return find(query).then(function (data) {
      render(box, data);
      return data;
    }, function (e) {
      message(e.message);
      return null;
    });
  }

  window.NaoeroGuestBooking = { params: params, find: find, render: render, show: show };

  function start() {
    var box = document.getElementById("guest-booking");
    if (box && !box.hasAttribute("data-manual")) show(box);
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
  else start();
})();
