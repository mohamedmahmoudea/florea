/* Floréa admin: ajax forms, draft recovery after an expired session, toasts, polling. No dependencies. */
(function () {
  "use strict";
  var FA = (window.FA = window.FA || {});
  var DRAFT = "fa-draft:";
  var MSG_OFFLINE = "ماقدرناش نحفظ، النت ممكن يكون فصل";
  var MSG_RESTORED = "رجّعنالك اللي كنت كاتبه";

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.content : "";
  }

  function loginUrl(data) {
    if (data && typeof data.login === "string" && data.login.indexOf("/") === 0) return data.login;
    return "/admin/login?next=" + encodeURIComponent(location.pathname + location.search);
  }

  /* ---------- toast ---------- */
  FA.toast = function (msg, kind) {
    var host = document.getElementById("fa-toasts");
    if (!host) return;
    var t = document.createElement("div");
    t.className = "toast" + (kind === "error" ? " toast--err" : "");
    t.textContent = msg;
    host.appendChild(t);
    setTimeout(function () { t.remove(); }, kind === "error" ? 6000 : 3500);
  };

  /* What was saved is said on the page that opens after it; the same page comes back where it was. */
  var SAID = "fa-said";
  function say(msg, url) {
    try { sessionStorage.setItem(SAID, JSON.stringify({ m: msg, p: new URL(url, location.href).pathname, y: new URL(url, location.href).pathname === location.pathname ? window.scrollY : 0 })); } catch (e) { /* storage blocked: saved all the same */ }
  }
  function said() {
    var d;
    try { d = JSON.parse(sessionStorage.getItem(SAID)); sessionStorage.removeItem(SAID); } catch (e) { return; }
    if (!d || d.p !== location.pathname) return;
    if (d.y) window.scrollTo(0, d.y);
    FA.toast(d.m);
  }

  /* ---------- drafts ---------- */
  function draftFields(form) {
    var out = [];
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.name || el.disabled) return;
      var t = (el.type || "").toLowerCase();
      if (t === "file" || t === "password" || t === "submit" || t === "button") return;
      if (el.name === "_token" || el.name === "_method") return;
      out.push({ n: el.name, t: t, v: el.value, c: !!el.checked });
    });
    return out;
  }

  FA.saveDraft = function (form) {
    try {
      var forms = Array.prototype.slice.call(document.querySelectorAll("form[data-ajax]"));
      sessionStorage.setItem(DRAFT + location.pathname, JSON.stringify({ i: forms.indexOf(form), f: draftFields(form) }));
    } catch (e) { /* storage blocked: the login redirect still happens */ }
  };

  FA.restoreDraft = function () {
    var key = DRAFT + location.pathname, raw;
    try { raw = sessionStorage.getItem(key); sessionStorage.removeItem(key); } catch (e) { return false; }
    if (!raw) return false;
    var d;
    try { d = JSON.parse(raw); } catch (e) { return false; }
    var form = document.querySelectorAll("form[data-ajax]")[d.i];
    if (!form || !Array.isArray(d.f)) return false;
    form.dispatchEvent(new CustomEvent("fa:restore", { detail: { fields: d.f } }));
    var seen = {};
    d.f.forEach(function (f) {
      var all = form.querySelectorAll('[name="' + f.n.replace(/"/g, '\\"') + '"]');
      var idx = seen[f.n] = (seen[f.n] || 0);
      seen[f.n]++;
      var el = all[idx];
      if (!el) return;
      if (f.t === "checkbox" || f.t === "radio") {
        if (f.t === "radio") { if (f.c) el.checked = true; } else el.checked = f.c;
      } else {
        el.value = f.v;
      }
    });
    form.dispatchEvent(new CustomEvent("fa:restored", { detail: d.f })); // a list filled by a script takes its value from here
    FA.toast(MSG_RESTORED);
    return true;
  };

  /* ---------- errors ---------- */
  function clearErrors(form) {
    form.querySelectorAll(".field-error").forEach(function (n) { n.remove(); });
    form.querySelectorAll('[aria-invalid="true"]').forEach(function (n) { n.removeAttribute("aria-invalid"); });
    var fe = form.querySelector(".form-error");
    if (fe) fe.remove();
  }

  function fieldFor(form, key) {
    var parts = key.split(".");
    var name = parts[0] + (parts.length > 1 ? "[" + parts.slice(1).join("][") + "]" : "");
    return form.querySelector('[name="' + name + '"]') || form.querySelector('[name="' + parts[0] + '[]"]') || form.querySelector('[name="' + parts[0] + '"]');
  }

  /* What the page calls a field: its label, after the row it is in («بند 2: الكمية»، «يناير 2027: القيمة»). */
  function nameOf(form, el) {
    var field = el.closest(".field"), own = el.closest("label"), row = el.closest("[data-row]"), fold = el.closest("details");
    var label = (el.id && form.querySelector('label[for="' + el.id + '"]')) || (own && (own.querySelector("strong") || own)) || (field && field.querySelector("label, .label"));
    var group = row ? row.querySelector("[data-row-title]") : fold && form.contains(fold) ? fold.querySelector("summary b, summary") : null;
    return [group && group.firstChild, label].map(function (n) { return n ? n.textContent.replace("(اختياري)", "").replace(/\s+/g, " ").trim() : ""; }).filter(Boolean).join(": ");
  }

  FA.goTo = function (el) {
    for (var d = el.closest("details"); d; d = d.parentElement.closest("details")) d.open = true;
    if (!el.getClientRects().length) { // a hidden value: what the person sees for it is in the same field
      var field = el.closest(".field");
      el = (field && Array.prototype.filter.call(field.querySelectorAll("input,select,textarea,button"), function (c) { return c.getClientRects().length; })[0]) || field || el;
    }
    el.focus({ preventScroll: true });
    el.scrollIntoView({ block: "center", behavior: "smooth" });
  };

  /* Every refused field by its name and what is wrong in it; a tap leads to it. `items`: { el, text }, el null = no field here. */
  FA.errorList = function (form, items) {
    var ul = document.createElement("ul");
    ul.className = "form-error__list";
    items.forEach(function (it) {
      var li = document.createElement("li"), name = it.el ? nameOf(form, it.el) : "", line = document.createElement(it.el ? "button" : "p");
      if (name) { var b = document.createElement("strong"); b.textContent = name + ": "; line.appendChild(b); }
      line.appendChild(document.createTextNode(it.text));
      if (it.el) {
        line.type = "button";
        var go = document.createElement("span");
        go.textContent = "روح للخانة";
        line.appendChild(go);
        line.addEventListener("click", function () { FA.goTo(it.el); });
      }
      li.appendChild(line);
      ul.appendChild(li);
    });
    return ul;
  };

  function showErrors(form, errors) {
    var items = Object.keys(errors || {}).map(function (key) {
      var el = fieldFor(form, key), text = [].concat(errors[key])[0];
      if (el) {
        var p = document.createElement("p");
        p.className = "field-error";
        p.setAttribute("role", "alert");
        p.textContent = text;
        el.setAttribute("aria-invalid", "true");
        (el.closest(".field") || el.parentNode).appendChild(p);
      }
      return { el: el, text: text };
    });
    if (!items.length) return;
    items.sort(function (x, y) { return !x.el || !y.el ? (x.el ? 1 : 0) - (y.el ? 1 : 0) : x.el.compareDocumentPosition(y.el) & 4 ? -1 : 1; }); // as they stand on the page
    if (items.length === 1 && items[0].el) { FA.goTo(items[0].el); return; } // one field: straight to it
    var box = document.createElement("div"), n = items.length, count = document.createElement("p");
    box.className = "form-error";
    box.setAttribute("role", "alert");
    box.tabIndex = -1;
    count.textContent = n === 2 ? "فيه خانتين محتاجين يتصلّحوا:" : "فيه " + n + (n <= 10 ? " خانات" : " خانة") + " محتاجة تتصلّح:";
    if (n > 1) box.appendChild(count);
    box.appendChild(FA.errorList(form, items));
    form.insertBefore(box, form.firstChild);
    box.focus({ preventScroll: true });
    box.scrollIntoView({ block: "start", behavior: "smooth" });
  }

  function showOffline(form, retry) {
    var fe = form.querySelector(".form-error");
    if (fe) fe.remove();
    fe = document.createElement("div");
    fe.className = "form-error";
    fe.setAttribute("role", "alert");
    var s = document.createElement("span");
    s.textContent = MSG_OFFLINE;
    var b = document.createElement("button");
    b.type = "button";
    b.className = "btn btn--sm";
    b.textContent = "حاول تاني";
    b.addEventListener("click", retry);
    fe.appendChild(s);
    fe.appendChild(b);
    form.insertBefore(fe, form.firstChild);
    fe.scrollIntoView({ block: "center", behavior: "smooth" });
  }

  /* ---------- request helper (shared by forms and page scripts) ---------- */
  FA.request = function (url, opts) {
    opts = opts || {};
    var headers = { "X-CSRF-TOKEN": csrf(), Accept: "application/json", "X-Requested-With": "XMLHttpRequest" };
    var body = opts.body;
    if (body && !(body instanceof FormData)) {
      headers["Content-Type"] = "application/json";
      body = JSON.stringify(body);
    }
    return fetch(url, { method: opts.method || "POST", headers: headers, body: body, credentials: "same-origin" }).then(function (res) {
      return res.text().then(function (txt) {
        var data = null;
        try { data = txt ? JSON.parse(txt) : null; } catch (e) { data = null; }
        return { ok: res.ok, status: res.status, data: data };
      });
    });
  };

  /* ---------- ajax form ---------- */
  FA.ajaxForm = function (form) {
    if (form.__fa) return;
    form.__fa = true;
    var busy = false;

    function send() {
      if (busy) return;
      busy = true;
      clearErrors(form);
      var btns = form.querySelectorAll('button[type="submit"]');
      btns.forEach(function (b) { b.disabled = true; });
      var fd = new FormData(form);
      var method = (form.getAttribute("method") || "post").toUpperCase();
      FA.request(form.getAttribute("action") || location.href, { method: method, body: fd })
        .then(function (r) {
          if (r.status === 401 || r.status === 419) {
            FA.saveDraft(form);
            location.href = loginUrl(r.data);
            return;
          }
          if (r.status === 422) {
            showErrors(form, r.data && r.data.errors);
            return;
          }
          if (r.status >= 500 || (!r.ok && !r.data)) {
            showOffline(form, send);
            return;
          }
          if (!r.ok) {
            FA.toast((r.data && r.data.message) || MSG_OFFLINE, "error");
            return;
          }
          var d = r.data || {};
          form.dispatchEvent(new CustomEvent("fa:saved", { bubbles: true, detail: d }));
          if (d.redirect) { if (d.message) say(d.message, d.redirect); location.href = d.redirect; return; }
          FA.toast(d.message || "اتحفظ");
          if (d.reload) location.reload();
        })
        .catch(function () { showOffline(form, send); })
        .then(function () {
          busy = false;
          btns.forEach(function (b) { b.disabled = false; });
        });
    }

    form.addEventListener("submit", function (e) {
      e.preventDefault();
      send();
    });
  };

  /* ---------- poll (stops while the tab is hidden) ---------- */
  FA.poll = function (url, ms, cb) {
    var timer = null, stopped = false, busy = false; /* busy: one request at a time, whatever the tab does meanwhile */
    function tick() {
      if (stopped || busy) return;
      timer = null;
      if (document.hidden) return;
      busy = true;
      FA.request(url, { method: "GET" }).then(function (r) {
        if (r.status === 401 || r.status === 419) { location.href = loginUrl(r.data); return; }
        if (r.ok) cb(r.data);
      }).catch(function () { /* next tick retries */ }).then(function () {
        busy = false;
        if (!stopped && !document.hidden) timer = setTimeout(tick, ms);
      });
    }
    function onVis() {
      if (stopped) return;
      if (!document.hidden && timer === null) tick();
    }
    document.addEventListener("visibilitychange", onVis);
    tick();
    return function stop() {
      stopped = true;
      clearTimeout(timer);
      document.removeEventListener("visibilitychange", onVis);
    };
  };

  /* ---------- order items editor (manual order form) ---------- */
  var AR_DIGITS = "٠١٢٣٤٥٦٧٨٩";
  function arNum(n) {
    return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, "٬").replace(/\d/g, function (d) { return AR_DIGITS[d]; });
  }

  FA.itemsForm = function (form) {
    var host = form.querySelector("[data-rows]");
    var tpl = form.querySelector("[data-item-tpl]");
    var add = form.querySelector("[data-add-item]");
    var sum = form.querySelector("[data-sum]");
    if (!host || !tpl) return;
    var next = 0, choices = JSON.parse((form.querySelector("[data-size-choices]") || { textContent: "{}" }).textContent); // products in sizes (order-sizes.js)

    function rows() { return host.querySelectorAll("[data-row]"); }

    function recalc() {
      var total = 0, pending = false;
      rows().forEach(function (row, i) {
        var t = row.querySelector("[data-row-title]");
        if (t) t.textContent = "بند " + arNum(i + 1);
        var kind = row.querySelector("[data-kind]").value;
        var opt = row.querySelector("[data-product]").selectedOptions[0];
        var priceEl = row.querySelector("[data-price]");
        var qty = Math.max(1, parseInt(row.querySelector("[data-qty]").value, 10) || 1);
        var typed = priceEl.value.trim();
        var size = kind === "product" && row.sizes ? row.sizes.now() : null;
        var price = typed !== "" ? parseInt(typed, 10) : size ? size.price : (kind === "product" && opt && opt.dataset.base ? parseInt(opt.dataset.base, 10) : null);
        if (price === null || isNaN(price)) pending = true; else total += price * qty;
      });
      var ship = parseInt(form.querySelector("[data-ship]").value, 10) || 0;
      var disc = parseInt(form.querySelector("[data-disc]").value, 10) || 0;
      if (!sum) return;
      var pct = parseInt(form.dataset.deposit, 10) || 0;
      var dep = Math.min(total, Math.ceil(total * pct / 100 / 5) * 5);
      sum.textContent = "الإجمالي: " + arNum(Math.max(0, total + ship - disc)) + " ج.م" + (pending ? " + بنود سعرها لسه هيتحدد" : "");
      var small = document.createElement("small");
      small.textContent = "العربون المتوقع: " + (pending && total === 0 ? "لسه" : arNum(dep) + " ج.م") + " (للعرض بس، الحساب النهائي بيتم بعد الحفظ)";
      sum.appendChild(small);
    }

    function addRow(index) {
      var i = typeof index === "number" ? index : next;
      next = Math.max(next, i + 1);
      var frag = document.createElement("div");
      frag.innerHTML = tpl.innerHTML.replace(/__i__/g, i);
      var row = frag.firstElementChild;
      row.dataset.index = i;
      host.appendChild(row);
      row.sizes = FA.sizePicker ? FA.sizePicker(row) : null;
      syncKind(row);
      recalc();
      return row;
    }

    function syncKind(row) {
      var custom = row.querySelector("[data-kind]").value === "custom";
      row.querySelectorAll("[data-for]").forEach(function (box) {
        var on = box.dataset["for"] === (custom ? "custom" : "product");
        box.hidden = !on;
        box.querySelectorAll("select,textarea,input").forEach(function (el) { el.disabled = !on; });
      });
      if (row.sizes) row.sizes.fill(choices[row.querySelector("[data-product]").value] || null);
    }

    form.addEventListener("input", function (e) {
      var row = e.target.closest && e.target.closest("[data-row]");
      if (row && e.target.matches("[data-kind]")) syncKind(row);
      recalc();
    });
    form.addEventListener("change", function (e) {
      var row = e.target.closest && e.target.closest("[data-row]");
      if (row && e.target.matches("[data-kind],[data-product],[data-size-pick]")) syncKind(row);
      recalc();
    });
    if (add) add.addEventListener("click", function () { var r = addRow(); var f = r.querySelector("select"); if (f) f.focus(); });
    host.addEventListener("click", function (e) {
      var b = e.target.closest("[data-remove-item]");
      if (!b) return;
      if (rows().length <= 1) { FA.toast("لازم يفضل بند واحد على الأقل", "error"); return; }
      b.closest("[data-row]").remove();
      recalc();
    });

    // A saved draft may hold more (or different) rows than a fresh page: rebuild them before values are restored.
    form.addEventListener("fa:restore", function (e) {
      var want = [];
      (e.detail.fields || []).forEach(function (f) {
        var m = /^items\[(\d+)\]\[kind\]$/.exec(f.n);
        if (m) want.push(parseInt(m[1], 10));
      });
      if (!want.length) return;
      rows().forEach(function (r) { if (want.indexOf(parseInt(r.dataset.index, 10)) < 0) r.remove(); });
      want.forEach(function (i) { if (!host.querySelector('[data-row][data-index="' + i + '"]')) addRow(i); });
    });
    form.addEventListener("fa:restored", function (e) {
      rows().forEach(function (row) {
        syncKind(row);
        var had = (e.detail || []).filter(function (f) { return f.n === "items[" + row.dataset.index + "][size_id]"; })[0];
        if (had && row.sizes) row.sizes.fill(choices[row.querySelector("[data-product]").value] || null, had.v);
      });
      recalc();
    });

    addRow();
  };

  /* ---------- the bell (partials/bell): its count comes with the badges, its list when it is opened ---------- */
  function bellCount(n) {
    document.querySelectorAll("[data-bell-open]").forEach(function (b) { b.setAttribute("aria-label", n ? "الإشعارات: " + arNum(n) + " جديد" : "الإشعارات"); });
  }

  function bellBadges(n) {
    document.querySelectorAll('[data-badge="notices"]').forEach(function (el) { el.hidden = !n; el.textContent = n > 99 ? "99+" : n; });
    bellCount(n);
  }

  function bellLine(n, base) {
    // a form, so opening one marks it read on the way without waiting for a script
    var f = document.createElement("form"), b = document.createElement("button"), t = document.createElement("input");
    f.method = "post";
    f.action = base + "/" + n.id;
    t.type = "hidden"; t.name = "_token"; t.value = csrf();
    b.type = "submit";
    b.className = "bell__line" + (n.read ? "" : " is-new");
    [["strong", n.title], ["span", n.text], ["small", n.ago + (n.read ? "" : " · جديد")]].forEach(function (p) {
      var el = document.createElement(p[0]);
      el.textContent = p[1];
      el.dir = "auto";
      b.appendChild(el);
    });
    f.appendChild(t);
    f.appendChild(b);
    return f;
  }

  function bell(box) {
    var open = box.querySelector("[data-bell-open]"), pop = box.querySelector(".bell__pop"), list = box.querySelector("[data-bell-list]"), all = box.querySelector("[data-bell-read]"), url = box.dataset.url;

    function say(text) {
      var p = document.createElement("p");
      p.className = "muted bell__empty";
      p.textContent = text;
      list.replaceChildren(p);
    }
    function show(r) {
      if (r.status === 401 || r.status === 419) { location.href = loginUrl(r.data); return; }
      if (!r.ok || !r.data) throw new Error("notices");
      bellBadges(r.data.count);
      all.hidden = !r.data.count;
      if (!r.data.items.length) { say("مفيش إشعارات لسه."); return; }
      list.replaceChildren.apply(list, r.data.items.map(function (n) { return bellLine(n, url); }));
    }
    function failed() { say("ماقدرناش نجيب الإشعارات. اقفلها وافتحها تاني."); }
    function toggle(on) {
      pop.hidden = !on;
      open.setAttribute("aria-expanded", on ? "true" : "false");
      if (!on) return;
      if (!list.firstChild) say("ثواني…");
      FA.request(url, { method: "GET" }).then(show).catch(failed);
    }

    open.addEventListener("click", function () { toggle(pop.hidden); });
    all.addEventListener("click", function () {
      all.disabled = true;
      FA.request(url + "/read").then(show).catch(failed).then(function () { all.disabled = false; open.focus(); });
    });
    document.addEventListener("click", function (e) { if (!pop.hidden && !box.contains(e.target)) toggle(false); });
    // the keyboard has gone past the last line: the list does not stay open over the page
    box.addEventListener("focusout", function (e) { if (!pop.hidden && e.relatedTarget && !box.contains(e.relatedTarget)) toggle(false); });
    box.addEventListener("keydown", function (e) { if (e.key === "Escape" && !pop.hidden) { toggle(false); open.focus(); } });
  }

  /* ---------- boot ---------- */
  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("form[data-ajax]").forEach(FA.ajaxForm);
    document.querySelectorAll("form[data-items]").forEach(FA.itemsForm);
    document.addEventListener("click", function (e) {
      var b = e.target.closest && e.target.closest("[data-confirm]");
      if (b && !window.confirm(b.getAttribute("data-confirm"))) { e.preventDefault(); e.stopPropagation(); }
    }, true);
    // a page's plain window: [data-open-dlg="its id"] opens it, [data-close] inside it closes it
    document.querySelectorAll("[data-open-dlg]").forEach(function (b) {
      var dlg = document.getElementById(b.dataset.openDlg);
      b.addEventListener("click", function () { dlg.showModal(); var h = dlg.querySelector("h2[tabindex]"); if (h) h.focus(); });
      dlg.addEventListener("click", function (e) { if (e.target.closest("[data-close]")) dlg.close(); });
    });
    var more = document.querySelector("[data-needs-more]"); // «محتاج منك» on a phone: the rest of the list
    if (more) more.addEventListener("click", function () { document.querySelector("[data-needs]").classList.add("is-open"); more.remove(); });
    document.querySelectorAll("[data-bell]").forEach(bell);
    FA.restoreDraft();
    said();
    var badge = document.querySelectorAll("[data-badge]");
    if (badge.length && document.body.dataset.badgeUrl) {
      FA.poll(document.body.dataset.badgeUrl, 60000, function (d) {
        badge.forEach(function (el) {
          var n = (d && d[el.dataset.badge]) || 0; // "urgent" on «النهارده», "new" on «الطلبات», "unfinished" on «ما كمّلوش», "notices" on the bell
          el.hidden = !n;
          el.textContent = n > 99 ? "99+" : n;
        });
        bellCount((d && d.notices) || 0);
      });
    }
  });
})();
