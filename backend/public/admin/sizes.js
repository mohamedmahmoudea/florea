/* Floréa admin, the sizes of a product (resources/views/admin/products/sizes.blade.php): rows added, copied, moved and removed, what is
   not in use folded away, and what each size sells at. The server checks and works out all of it again (App\Services\SizesForm). */
(function () {
  "use strict";
  var FA = (window.FA = window.FA || {}), root = document.querySelector("[data-sizes]");
  if (!root) return;
  var form = root.closest("form"), host = root.querySelector("[data-size-rows]"), tpl = root.querySelector("[data-size-tpl]");
  var $ = function (s, el) { return (el || root).querySelector(s); };
  var rows = function () { return Array.prototype.slice.call(host.children); };
  var num = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ","); };
  var whole = function (el) { var v = el ? el.value.trim() : ""; return /^\d+$/.test(v) ? parseInt(v, 10) : null; };
  var field = function (row, key) { return row.querySelector('[name="sizes[' + row.dataset.index + "][" + key + ']"]'); };
  var next = rows().reduce(function (n, r) { return Math.max(n, +r.dataset.index + 1); }, 0), photos = [];
  /* the same sums as Product::less() and struck() */
  var less = function (price, pct) { return pct > 0 ? Math.max(1, price - Math.floor((price * pct + 99) / 100)) : price; };
  var struck = function (price, old, pct) { var o = pct > 0 ? Math.max(old || 0, price) : old || 0; return o > less(price, pct) ? o : null; };

  function percentOf(row, product) {
    var mode = field(row, "discount").value;
    return mode === "none" ? 0 : mode === "own" ? whole(field(row, "discount_percent")) || 0 : product || 0;
  }
  function productPercent() { return form.elements.discount_on.value === "1" ? whole(form.elements.discount_percent) : null; }

  /* For «سعر البيع على الموقع» (prices.js): null while the product is not in sizes, else the cheapest that can be ordered, or false */
  FA.sizesFrom = function () {
    if (!$("[data-sizes-on]").checked) return null;
    var all = rows().map(function (r) {
      var price = whole(field(r, "price")), pct = percentOf(r, productPercent()), stock = whole(field(r, "stock"));
      return price && { now: less(price, pct), was: struck(price, whole(field(r, "old_price")), pct), pct: pct, ok: field(r, "available").checked && stock !== 0 };
    }).filter(Boolean);
    var ok = all.filter(function (z) { return z.ok; });
    return (ok.length ? ok : all).sort(function (a, b) { return a.now - b.now; })[0] || false;
  };

  /* ---------- photos: a tick on the product's own ---------- */
  function picks(row) {
    var box = $("[data-size-photos]", row), list = $(".zphotos", box), picked = JSON.parse(box.dataset.picked || "[]");
    list.textContent = "";
    box.hidden = !photos.length;
    photos.forEach(function (url, i) {
      var l = document.createElement("label"), c = document.createElement("input"), img = document.createElement("img");
      c.type = "checkbox"; c.name = box.dataset.name; c.value = url; c.checked = picked.indexOf(url) >= 0;
      img.src = url; img.alt = "صورة " + (i + 1); img.width = 64; img.height = 80; img.loading = "lazy";
      l.append(c, img);
      list.appendChild(l);
    });
  }
  function keepPicks(row) {
    var box = $("[data-size-photos]", row);
    box.dataset.picked = JSON.stringify(Array.prototype.filter.call(box.querySelectorAll("input"), function (c) { return c.checked; }).map(function (c) { return c.value; }));
  }
  document.addEventListener("fa:photos", function (e) { // the gallery under the form: a photo changed in its place stays picked
    var was = photos;
    photos = e.detail;
    rows().forEach(function (row) {
      var box = $("[data-size-photos]", row), picked = JSON.parse(box.dataset.picked || "[]");
      box.dataset.picked = JSON.stringify(picked.map(function (u) { return photos.indexOf(u) < 0 && was.length === photos.length ? photos[was.indexOf(u)] || u : u; }));
      picks(row);
    });
  });

  /* ---------- what shows ---------- */
  function show() {
    var on = $("[data-sizes-on]").checked, price = form.elements.price, pct = productPercent(), list = rows();
    $("[data-sizes-list]").hidden = !on;
    $("[data-dims]").hidden = on;
    price.required = !on;
    price.placeholder = on ? "أقل سعر في المقاسات" : "";
    $("[data-custom]").hidden = !$("[data-custom-on]").checked;
    $("[data-hand]").hidden = !$("[data-hand-on]").checked;
    var area = form.elements["custom[mode]"].value === "area", per = whole(form.elements["custom[per]"]);
    $("[data-area]").hidden = !area;
    $("[data-area-example]").textContent = per ? "مثال: 120 × 150 سم بـ " + num(Math.max(1, Math.max(whole(form.elements["custom[min]"]) || 0, Math.ceil(Math.round(120 * 150 / 10000 * per * 1e6) / 1e6)) + (whole(form.elements["custom[extra]"]) || 0))) + " ج.م" : "";
    list.forEach(function (row, i) {
      var name = field(row, "name_ar").value.trim(), p = whole(field(row, "price")), off = percentOf(row, pct), site = $("[data-size-site]", row);
      $("[data-row-title]", row).textContent = "مقاس " + (i + 1) + (name ? ": " + name : "");
      $("[data-size-percent]", row).hidden = field(row, "discount").value !== "own";
      $("[data-size-up]", row).disabled = i === 0;
      $("[data-size-down]", row).disabled = i === list.length - 1;
      var old = p ? struck(p, whole(field(row, "old_price")), off) : null;
      site.hidden = !old;
      site.textContent = old ? "على الموقع: " + num(less(p, off)) + " ج.م بدل " + num(old) : "";
    });
    $("[data-size-add]").disabled = list.length >= 20;
  }

  /* ---------- rows ---------- */
  function add(index, after) {
    var i = typeof index === "number" ? index : next, box = document.createElement("div");
    next = Math.max(next, i + 1);
    box.innerHTML = tpl.innerHTML.replace(/__i__/g, i);
    var row = box.firstElementChild;
    host.insertBefore(row, after ? after.nextSibling : null);
    picks(row);
    return row;
  }
  function copy(from) {
    keepPicks(from);
    var row = add(null, from), a = "sizes[" + from.dataset.index + "]", b = "sizes[" + row.dataset.index + "]";
    from.querySelectorAll("[name]").forEach(function (el) {
      var to = el.name.indexOf(a) === 0 && el.type !== "checkbox" && row.querySelector('[name="' + b + el.name.slice(a.length) + '"]');
      if (to) to.value = el.value;
    });
    field(row, "available").checked = field(from, "available").checked;
    field(row, "id").value = field(row, "stock_was").value = "";
    field(row, "name_ar").value += " (نسخة)";
    field(row, "sku").value = "";
    $("[data-size-photos]", row).dataset.picked = $("[data-size-photos]", from).dataset.picked;
    picks(row);
    return row;
  }
  function focus(row) { var f = field(row, "name_ar"); f.focus(); f.select(); }

  root.addEventListener("click", function (e) {
    var b = e.target.closest("button"), row = b && b.closest("[data-size]");
    if (!b) return;
    if (b.matches("[data-size-add]")) focus(add());
    else if (b.matches("[data-size-copy]")) focus(copy(row));
    else if (b.matches("[data-size-up]")) { host.insertBefore(row, row.previousElementSibling); show(); (b.disabled ? $("[data-size-down]", row) : b).focus(); }
    else if (b.matches("[data-size-down]")) { host.insertBefore(row.nextElementSibling, row); show(); (b.disabled ? $("[data-size-up]", row) : b).focus(); }
    else if (b.matches("[data-size-remove]")) {
      if (field(row, "id").value && !window.confirm("تمسح المقاس ده؟ الطلبات القديمة بتفضل زي ما هي. المسح بيتم لما تحفظ.")) return;
      row.remove();
      $("[data-size-add]").focus();
    } else return;
    form.dispatchEvent(new Event("input"));
  });
  form.addEventListener("input", show);
  form.addEventListener("change", function (e) {
    if (e.target.matches("[data-sizes-on]") && e.target.checked && !rows().length) focus(add());
    if (e.target.closest("[data-size-photos]")) keepPicks(e.target.closest("[data-size]"));
    show();
    if (!e.target.matches("[data-number]")) form.dispatchEvent(new Event("input")); // a tick or a list changes the price on the site too
  });

  /* saved: the new sizes have a number now, and a second save must not add them again; the stock is as it stands after what was sold */
  form.addEventListener("fa:saved", function (e) {
    (e.detail.sizes || []).forEach(function (z, i) {
      var row = rows()[i];
      if (!row) return;
      field(row, "id").value = z.id;
      field(row, "stock").value = field(row, "stock_was").value = z.stock === null ? "" : z.stock;
    });
  });

  /* signed in again: the rows are built before their values are put back */
  form.addEventListener("fa:restore", function (e) {
    var want = [];
    e.detail.fields.forEach(function (f) { var m = /^sizes\[(\d+)\]\[id\]$/.exec(f.n); if (m) want.push(+m[1]); });
    rows().forEach(function (r) { if (want.indexOf(+r.dataset.index) < 0) r.remove(); });
    want.forEach(function (i) { var r = host.querySelector('[data-index="' + i + '"]'); if (r) host.appendChild(r); else add(i); });
  });
  form.addEventListener("fa:restored", function () { rows().forEach(keepPicks); show(); });

  show();
})();
