/* Floréa admin, prices: the percent-off window, search and ticks of the products list, and the «سعر البيع على الموقع» box of the product form
   (the same window, words and order in Rafeeq, Sumu and Floréa). The sums are Product::salePrice() and struckPrice(); the server works them out again on every save. */
(function () {
  "use strict";
  var num = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ","); };
  var sale = function (price, pct) { return pct > 0 ? Math.max(1, price - Math.floor((price * pct + 99) / 100)) : price; };
  var struck = function (price, old, pct) { var o = pct > 0 ? Math.max(old || 0, price) : old || 0; return o > sale(price, pct) ? o : null; };
  var count = function (n) { return n === 1 ? "منتج واحد" : n === 2 ? "منتجين" : num(n) + (n % 100 >= 3 && n % 100 <= 10 ? " منتجات" : " منتج"); };
  var money = function (n) { return num(n) + "\u00A0ج.م"; }; // the number and its unit stay on one line
  var whole = function (el) { var v = el.value.trim(); return /^\d+$/.test(v) ? parseInt(v, 10) : null; };

  /* ---------- product form ---------- */
  function form() {
    var root = document.querySelector("[data-prices-form]");
    if (!root) return;
    var f = root.closest("form"), price = f.elements.price, pct = f.elements.discount_percent, old = f.elements.old_price;
    var box = root.querySelector("[data-site-price]"), part = function (k) { return box.querySelector("[data-" + k + "]"); };
    var on = function () { return f.elements.discount_on.value === "1"; };
    function show() {
      root.querySelector("[data-percent]").hidden = !on();
      var z = typeof FA !== "undefined" && FA.sizesFrom ? FA.sizesFrom() : null; // sold in sizes: the price on the site is the cheapest of them (sizes.js)
      var p = whole(price), d = on() ? whole(pct) : null, bad = d !== null && (d < 1 || d > +pct.dataset.max);
      box.hidden = (z === null ? !p : !z) || bad;
      if (box.hidden) return;
      var now = z ? z.now : sale(p, d), was = z ? z.was : struck(p, whole(old), d);
      part("now").textContent = (z ? "يبدأ من " : "") + money(now);
      part("was").hidden = !was;
      part("was").textContent = was ? num(was) : "";
      part("off").hidden = part("note").hidden = part("keep").hidden = !d;
      part("off").textContent = "خصم " + d + "%";
      part("note").textContent = "السعر الأساسي قبل الخصم، والزبون هيدفع " + money(now) + ".";
      part("keep").textContent = "خلّي السعر على الموقع " + money(p);
      if (z) { // each size has its own price; the percent is the ones' that have none of their own
        part("off").hidden = !z.pct;
        part("off").textContent = "خصم " + z.pct + "%";
        part("note").hidden = false;
        part("note").textContent = "أقل مقاس متاح. كل مقاس بسعره من «المقاسات والأسعار».";
        part("keep").hidden = true;
      }
      box.classList.toggle("site-price--off", z ? z.pct > 0 : !!d);
    }
    part("keep").addEventListener("click", function () { f.elements.discount_on.value = "0"; show(); price.focus(); });
    f.addEventListener("input", show);
    f.addEventListener("change", function (e) { if (e.target.name === "discount_on") { show(); if (on() && !pct.value) pct.focus(); } });
    f.addEventListener("fa:restored", show); // a draft put back after signing in again
    show();
  }

  /* Product::fromSize(): the cheapest size that can be ordered, at the product's percent unless a size has its own */
  var from = function (sizes, pct) {
    var ok = sizes.filter(function (z) { return z.ok; });
    return Math.min.apply(null, (ok.length ? ok : sizes).map(function (z) { return sale(z.price, z.percent === null ? pct : z.percent); }));
  };

  /* ---------- products list ---------- */
  function list() {
    var data = document.getElementById("p-prices"), dlg = document.getElementById("discount");
    if (!data || !dlg) return;
    var all = JSON.parse(data.textContent), byId = {};
    all.forEach(function (p) { byId[p.id] = p; });
    var cards = Array.prototype.slice.call(document.querySelectorAll(".pcard"));
    var box = function (c) { return c.querySelector("[data-pick]"); };
    var picked = function () { return cards.filter(function (c) { return box(c).checked; }); };
    var shown = function () { return cards.filter(function (c) { return !c.hidden; }); };

    var bar = document.querySelector("[data-bar]"), pickAll = document.getElementById("pick-all");
    function sync() {
      if (!bar) return;
      var n = picked().length, s = shown(), on = s.filter(function (c) { return box(c).checked; }).length;
      bar.hidden = n === 0;
      document.body.classList.toggle("has-pbar", n > 0);
      bar.querySelector("[data-bar-count]").textContent = "اتحدد " + count(n);
      pickAll.checked = s.length > 0 && on === s.length;
      pickAll.indeterminate = on > 0 && on < s.length;
      pickAll.disabled = s.length === 0;
      document.querySelector("[data-shown]").textContent = s.length;
      cards.forEach(function (c) { c.classList.toggle("is-picked", box(c).checked); });
    }
    document.addEventListener("change", function (e) { if (e.target.matches("[data-pick]")) sync(); });
    if (bar) {
      pickAll.addEventListener("change", function () { shown().forEach(function (c) { box(c).checked = pickAll.checked; }); sync(); });
      bar.querySelector("[data-bar-clear]").addEventListener("click", function () { picked().forEach(function (c) { box(c).checked = false; }); sync(); });
    }

    /* Arabic is typed many ways: one shape for أ إ آ, ى and ة, and no marks */
    var plain = function (s) { return s.toLowerCase().replace(/[ً-ْـ]/g, "").replace(/[أإآ]/g, "ا").replace(/ى/g, "ي").replace(/ة/g, "ه"); };
    var search = document.getElementById("p-search");
    if (search) {
      cards.forEach(function (c) { c._find = plain(c.dataset.find); });
      var find = function () {
        var words = plain(search.value).split(/\s+/).filter(Boolean);
        cards.forEach(function (c) { c.hidden = !words.every(function (w) { return c._find.indexOf(w) >= 0; }); });
        document.querySelector("[data-no-match]").hidden = shown().length > 0;
        sync();
      };
      search.addEventListener("input", find);
      if (search.value) find(); // the browser put the words back
    }

    var filter = document.getElementById("p-discount");
    if (filter) filter.addEventListener("change", function () { location.href = filter.value; });

    /* the window */
    var pct = document.getElementById("d-percent"), err = dlg.querySelector("[data-err]"), view = dlg.querySelector("[data-preview]");
    var apply = dlg.querySelector("[data-apply]"), remove = dlg.querySelector("[data-remove]"), target = [], whole_shop = false, busy = false;
    var valid = function () { var n = whole(pct); return n !== null && n >= 1 && n <= +dlg.dataset.max ? n : null; };

    function preview() {
      var n = valid();
      dlg.querySelectorAll("[data-pct]").forEach(function (b) { b.setAttribute("aria-pressed", String(+b.dataset.pct === n)); });
      err.hidden = pct.value === "" || n !== null;
      err.textContent = "اكتب رقم من 1 لـ " + dlg.dataset.max + ".";
      apply.disabled = busy || n === null;
      view.textContent = "";
      target.slice(0, 3).forEach(function (p) {
        var r = document.createElement("p"), name = document.createElement("span"), was = document.createElement(n === null ? "b" : "s"), now = document.createElement("strong");
        name.textContent = p.name;
        was.textContent = (p.sizes ? "من " : "") + money(p.sizes ? from(p.sizes, 0) : p.typed);
        r.className = "dlg-line";
        r.append(name, was);
        if (n !== null) { now.textContent = money(p.sizes ? from(p.sizes, n) : sale(p.typed, n)); r.append(" ← ", now); }
        view.appendChild(r);
      });
    }

    function open(everything) {
      whole_shop = everything;
      target = everything ? all : picked().map(function (c) { return byId[c.dataset.id]; });
      if (!target.length) return;
      var hidden = target.filter(function (p) { return p.hidden; }).length, off = target.filter(function (p) { return p.percent; });
      var scope = dlg.querySelector("[data-scope]"), replaces = dlg.querySelector("[data-replaces]");
      document.getElementById("d-title").textContent = "خصم على " + (everything ? "كل المنتجات" : count(target.length));
      scope.hidden = !everything && !hidden;
      scope.textContent = count(target.length) + (hidden ? "، منهم " + num(hidden) + " مخفي" : "") + ".";
      replaces.hidden = remove.hidden = !off.length;
      replaces.textContent = "الخصم ده هيحل محل الخصم الحالي على " + count(off.length) + ".";
      pct.value = off.length === target.length && off.every(function (p) { return p.percent === off[0].percent; }) ? off[0].percent : "";
      preview();
      dlg.showModal();
    }

    function paint(items) {
      Object.keys(items).forEach(function (id) {
        Object.assign(byId[id] || {}, items[id]);
        var c = cards.filter(function (x) { return x.dataset.id === id; })[0], p = items[id];
        if (!c) return;
        var was = c.querySelector("[data-was]"), off = c.querySelector("[data-off]");
        c.querySelector("[data-now]").textContent = num(p.price);
        was.hidden = p.struck === null;
        was.firstElementChild.textContent = p.struck === null ? "" : num(p.struck);
        off.hidden = !p.percent;
        off.textContent = "خصم " + p.percent + "%";
        var base = c.querySelector("[data-base]");
        base.hidden = !p.percent;
        base.textContent = "السعر الأساسي " + money(p.typed);
      });
    }

    function send(percent) {
      if (busy) return;
      var ids = (percent === null ? target.filter(function (p) { return p.percent; }) : target).map(function (p) { return p.id; });
      busy = apply.disabled = remove.disabled = true;
      apply.textContent = "بنحفظ…";
      FA.request(dlg.dataset.url, { body: whole_shop ? { all: true, percent: percent } : { ids: ids, percent: percent } }).then(function (r) {
        if (r.status === 401 || r.status === 419) { location.href = "/admin/login?next=" + encodeURIComponent(location.pathname + location.search); return; }
        if (!r.ok) {
          err.textContent = r.status < 500 && r.data && r.data.message ? r.data.message : "ماقدرناش نحفظ، النت ممكن يكون فصل. جرّب تاني.";
          err.hidden = false;
          return;
        }
        paint(r.data.items);
        cards.forEach(function (c) { box(c).checked = false; });
        sync();
        dlg.close();
        FA.toast(r.data.message);
      }).catch(function () {
        err.textContent = "ماقدرناش نحفظ، النت ممكن يكون فصل. جرّب تاني.";
        err.hidden = false;
      }).then(function () { busy = remove.disabled = false; apply.disabled = valid() === null; apply.textContent = "تطبيق الخصم"; });
    }

    dlg.addEventListener("click", function (e) {
      if (e.target === dlg || e.target.closest("[data-close]")) { dlg.close(); return; } // the backdrop is the dialog itself
      var b = e.target.closest("[data-pct]");
      if (b) { pct.value = b.dataset.pct; preview(); }
    });
    pct.addEventListener("input", preview);
    dlg.querySelector("form").addEventListener("submit", function (e) { e.preventDefault(); if (valid() !== null) send(valid()); });
    remove.addEventListener("click", function () { send(null); });
    document.querySelector("[data-discount-all]").addEventListener("click", function () { open(true); });
    if (bar) bar.querySelector("[data-bar-discount]").addEventListener("click", function () { open(false); });
    sync(); // ticks the browser kept after «back»
  }

  /* number fields take the Arabic digits a phone may type; capture: before any reader of the field */
  document.addEventListener("input", function (e) {
    if (!e.target.matches("[data-number]")) return;
    var v = e.target.value, clean = v.replace(/[٠-٩]/g, function (d) { return d.charCodeAt(0) - 0x660; }).replace(/\D/g, "");
    if (clean !== v) e.target.value = clean;
  }, true);

  document.addEventListener("DOMContentLoaded", function () { form(); list(); });
})();
