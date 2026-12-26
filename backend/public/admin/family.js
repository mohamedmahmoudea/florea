/* «عائلة المتاجر» in the dashboard (views/admin/family.blade.php, docs/FAMILY.md). One card for each part of the hub's settings, with its
   own switch and save button. Everything is built as nodes, never as HTML text: names and titles come from three shops. */
(function () {
  "use strict";
  var FA = window.FA, root = document.getElementById("family-app"), data = document.getElementById("family-data");
  if (!root || !data) return;
  var boot = JSON.parse(data.textContent), state = boot.state, SHOPS = boot.shops, ME = boot.me, DRAFT = "fa-family";
  var work = {}, dirty = {}, cards = {};

  /* ---------- small builders ---------- */
  function h(tag, attrs) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      var v = attrs[k];
      if (v === null || v === undefined || v === false) return;
      if (k.slice(0, 2) === "on") e.addEventListener(k.slice(2), v);
      else if (k in { value: 1, checked: 1, disabled: 1, hidden: 1, open: 1, selected: 1 }) e[k] = v;
      else e.setAttribute(k, v === true ? "" : v);
    });
    Array.prototype.slice.call(arguments, 2).flat().forEach(function (c) { if (c !== null && c !== undefined && c !== false) e.append(c); });
    return e;
  }
  var uid = 0;
  var clone = function (x) { return JSON.parse(JSON.stringify(x)); };
  var num = function (n) { return Number(n).toLocaleString("ar-EG"); };
  var both = function (v) { return { ar: (v && v.ar) || "", en: (v && v.en) || "" }; };
  var day = function (iso) { var d = iso ? new Date(iso) : null; return d && !isNaN(d) ? new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Cairo", year: "numeric", month: "2-digit", day: "2-digit" }).format(d) : ""; };
  var dayText = function (v) { return new Date(v + "T12:00:00Z").toLocaleDateString("ar-EG", { day: "numeric", month: "long", timeZone: "UTC" }); };
  var today = function () { return day(new Date().toISOString()); };
  var price = function (p) { return p.price === null || p.price === undefined ? "السعر عند الطلب" : num(p.price) + " ج"; };

  /* ---------- fields. path: where the hub says the mistake is ---------- */
  function field(part, path, label, control, hint) {
    var id = control.id || (control.id = "f" + ++uid);
    return h("div", { class: "field", "data-path": path }, h("label", { for: id }, label), control, hint ? h("p", { class: "hint" }, hint) : null);
  }
  function touch(part) { dirty[part] = true; var c = cards[part]; if (c) c.querySelector(".fam-unsaved").hidden = false; }
  function input(part, path, label, obj, key, o) {
    o = o || {};
    var el = h(o.area ? "textarea" : "input", { type: o.area ? null : o.type || "text", value: obj[key] === null || obj[key] === undefined ? "" : obj[key], maxlength: o.max || null, dir: o.dir || null, placeholder: o.ph || null, min: o.min, inputmode: o.type === "number" ? "numeric" : null,
      oninput: function () { obj[key] = o.type === "number" ? (el.value === "" ? null : Number(el.value)) : el.value; touch(part); if (o.on) o.on(); } });
    return field(part, path, label, el, o.hint);
  }
  function pair(part, path, label, obj, key, o) {
    o = o || {};
    return h("div", { class: "row row--2" },
      input(part, path + ".ar", label + " بالعربي", obj[key], "ar", { max: o.max || 80, ph: o.ar, area: o.area, hint: o.hint }),
      input(part, path + ".en", label + " بالإنجليزي", obj[key], "en", { max: o.max || 80, ph: o.en, dir: "ltr", area: o.area, hint: o.hint ? "لو فاضي هيظهر العربي." : null }));
  }
  function check(part, label, get, set, strong) {
    var el = h("input", { type: "checkbox", checked: get(), onchange: function () { set(el.checked); touch(part); } });
    return h("label", { class: "check" }, el, h("span", {}, strong ? h("strong", {}, strong) : null, label));
  }
  function choose(part, path, label, obj, key, options, o) {
    o = o || {};
    var el = h("select", { disabled: o.locked, onchange: function () { obj[key] = o.number ? (el.value === "" ? null : Number(el.value)) : el.value; touch(part); if (o.on) o.on(); } },
      options.map(function (x) { return h("option", { value: x[0] === null ? "" : x[0], selected: x[0] === obj[key] }, x[1]); }));
    return field(part, path, label, el, o.hint);
  }
  function shopChecks(part, path, label, list, skip) {
    return h("fieldset", { class: "field fam-set", "data-path": path }, h("legend", { class: "label" }, label), h("div", { class: "fam-checks" }, Object.keys(SHOPS).filter(function (s) { return s !== skip; }).map(function (s) {
      return check(part, SHOPS[s], function () { return list.indexOf(s) >= 0; }, function (on) { var i = list.indexOf(s); if (on && i < 0) list.push(s); if (!on && i >= 0) list.splice(i, 1); });
    })));
  }
  function dates(part, path, obj) {
    return h("div", {}, h("div", { class: "row row--2" },
      input(part, path + "starts_at", "أول يوم", obj, "starts_at", { type: "date" }), input(part, path + "ends_at", "آخر يوم", obj, "ends_at", { type: "date" })),
      h("p", { class: "hint muted" }, "بتوقيت القاهرة، وآخر يوم محسوب كله. فاضيين = من غير ميعاد."));
  }

  /* ---------- choosing a product: pick a shop, write a word, press the photo ---------- */
  function productRow(p) {
    return [h("span", { class: "ph" }, p.image ? h("img", { src: p.image, alt: "", loading: "lazy", referrerpolicy: "no-referrer" }) : null),
      h("span", {}, h("strong", {}, (p.title && p.title.ar) || p.id), h("small", { class: "muted" }, SHOPS[p.shop] + " · " + price(p) + (p.available === false ? " · مش متاح دلوقتي" : "")))];
  }
  function picker(part, path, label, get, set, o) {
    o = o || {};
    var box = h("div", { class: "field fam-pick", "data-path": path });
    function closed() {
      var p = get();
      box.replaceChildren(h("span", { class: "label" }, label), p ? h("div", { class: "fam-chosen" }, o.text ? h("strong", {}, o.text(p)) : productRow(p), h("button", { type: "button", class: "btn btn--sm", onclick: opened }, "غيّره"))
        : h("button", { type: "button", class: "btn btn--block", onclick: opened }, o.cta || "اختار منتج"));
    }
    function opened() {
      var shop = o.shop ? o.shop() : (get() || {}).shop || ME, seq = 0, timer, list = h("div", { class: "fam-results", role: "list", "aria-live": "polite" });
      var q = h("input", { type: "search", placeholder: "اكتب اسم المنتج", "aria-label": "دوّر في المنتجات", oninput: function () { clearTimeout(timer); timer = setTimeout(load, 350); }, onkeydown: function (e) { if (e.key === "Enter") { e.preventDefault(); clearTimeout(timer); load(); } if (e.key === "Escape") closed(); } });
      var sel = o.shop ? h("p", { class: "hint" }, "منتجات " + SHOPS[shop]) : h("select", { "aria-label": "من متجر إيه؟", onchange: function () { shop = sel.value; load(); } }, Object.keys(SHOPS).filter(function (s) { return s !== o.skip; }).map(function (s) { return h("option", { value: s, selected: s === shop }, "من " + SHOPS[s]); }));
      if (!o.shop && sel.value) shop = sel.value;
      function load() {
        var me = ++seq;
        list.replaceChildren(h("p", { class: "hint" }, "بندوّر…"));
        FA.request(boot.url + "/products?shop=" + encodeURIComponent(shop) + "&q=" + encodeURIComponent(q.value.trim()), { method: "GET" }).then(function (r) {
          if (me !== seq) return;
          if (!r.ok || !r.data) { list.replaceChildren(h("p", { class: "field-error", role: "alert" }, (r.data && r.data.message) || "مش قادرين نجيب المنتجات دلوقتي. جرّب تاني."), h("button", { type: "button", class: "btn btn--sm", onclick: load }, "جرّب تاني")); return; }
          list.replaceChildren.apply(list, r.data.products.length ? r.data.products.map(function (p) {
            return h("button", { type: "button", role: "listitem", onclick: function () { set(p); touch(part); closed(); picked(box); var b = box.querySelector("button"); if (b) b.focus(); } }, productRow(p), o.note ? h("small", { class: "muted" }, o.note(p)) : null);
          }) : [h("p", { class: "hint" }, "مفيش منتج بالاسم ده في " + SHOPS[shop] + ". جرّب كلمة تانية.")]);
        }).catch(function () { if (me === seq) list.replaceChildren(h("p", { class: "field-error", role: "alert" }, "النت فصل. جرّب تاني.")); });
      }
      box.replaceChildren(h("span", { class: "label" }, label), h("div", { class: "fam-search" }, sel, q, h("button", { type: "button", class: "btn btn--sm", onclick: closed }, "إلغاء")), list);
      q.focus();
      load();
    }
    closed();
    return box;
  }

  /* the photos of what is chosen so far, side by side and in sight while choosing: pieces shown together should suit each other */
  function picked(el) { el.dispatchEvent(new CustomEvent("picked", { bubbles: true })); }
  function beside(get, kids) {
    var photos = h("div", {}), strip = h("div", { class: "fam-beside" }, photos, h("p", { class: "hint" }, "اختار قطع ألوانها قريبة من بعض."));
    function draw() { photos.replaceChildren.apply(photos, get().filter(function (p) { return p && p.image; }).map(function (p) { return h("img", { src: p.image, alt: (p.title && p.title.ar) || "", referrerpolicy: "no-referrer" }); })); photos.hidden = !photos.children.length; }
    draw();
    return h("div", { class: "stack", onpicked: draw }, strip, kids);
  }

  /* ---------- rows that open: one card, bundle or offer ---------- */
  function badge(on, row) {
    var t = today();
    if (!on) return h("span", { class: "badge badge--muted" }, "مقفول");
    if (row && row.ends_at && row.ends_at < t) return h("span", { class: "badge badge--cream" }, "خلص يوم " + dayText(row.ends_at));
    if (row && row.starts_at && row.starts_at > t) return h("span", { class: "badge badge--lilac" }, "يبدأ يوم " + dayText(row.starts_at));
    return h("span", { class: "badge badge--success" }, "شغّال");
  }
  function rows(part, list, o) {
    var box = h("div", { class: "stack", "data-path": "items" });
    function draw(open) {
      box.replaceChildren.apply(box, list.map(function (row, i) {
        return h("details", { class: "irow", open: i === open },
          h("summary", { class: "between" }, h("strong", {}, o.name(row) || o.fresh), row.enabled === undefined ? null : badge(row.enabled, row)),
          h("div", { class: "stack" }, o.form(row, "items." + i + ".", function () { draw(i); }),
            h("button", { type: "button", class: "btn btn--danger btn--sm", onclick: function () { if (confirm("تشيل «" + (o.name(row) || o.fresh) + "»؟ مش هيتشال من المتاجر غير لما تدوس حفظ.")) { list.splice(i, 1); touch(part); draw(-1); } } }, "شيله")));
      }).concat(list.length ? [] : [h("p", { class: "hint" }, o.empty)], [h("button", { type: "button", class: "btn", onclick: function () { list.push(o.make()); touch(part); draw(list.length - 1); } }, "+ " + o.add)]));
    }
    draw(-1);
    return box;
  }

  /* ---------- the parts: how the hub's shape is opened for the form, and the form itself ---------- */
  var ref = function (p) { return p ? { shop: p.shop, id: p.id, title: p.title, image: p.image, price: p.price, available: p.available } : null; };
  var PARTS = {
    home: {
      title: "السكشن المشترك في الرئيسية", lead: "آخر حاجة في الصفحة الرئيسية: المشهد (أو الحملة لو شغّالة) وتحته شريط المتاجر. لو قفلته بيختفي كله من الرئيسية، وصفحات المنتجات وصفحة العائلة زي ما هي.",
      open: function (s) { return { enabled: !!(s && s.enabled), shops_shown_on: ((s && s.shops_shown_on) || []).slice() }; },
      form: function (w) { return [shopChecks("home", "shops_shown_on", "يظهر في", w.shops_shown_on)]; }
    },
    strip: {
      title: "شريط «عائلة متاجرنا»", lead: "سطر في آخر الصفحة الرئيسية فيه لوجو المتجرين التانيين وزرار يزورهم. الزائر يقدر يقفله.",
      open: function (s) { return { enabled: s.enabled, shops_shown_on: (s.shops_shown_on || []).slice(), title: both(s.title) }; },
      form: function (w) { return [pair("strip", "title", "العنوان", w, "title", { ar: "عائلة متاجرنا", en: "Our family of shops" }), shopChecks("strip", "shops_shown_on", "يظهر في", w.shops_shown_on)]; }
    },
    matches: {
      title: "كارت «يكمّل اختيارك»", lead: "منتج من متجر شقيق بيظهر في صفحة المنتج. كارت واحد بس في الصفحة: الأولوية للي متربوط بالمنتج نفسه، وبعده القسم، وبعده «أي منتج».",
      open: function (s) { return { enabled: s.enabled, items: (s.items || []).map(function (m) { return { id: m.id, on_shop: m.on_shop, on_type: m.on_type, on_ref: m.on_ref, label: both(m.label), note: both(m.note), product: ref(m.product) }; }) }; },
      form: function (w) {
        var where = function (m) { var n = m.on_type === "any" ? "أي منتج" : m.on_title || (m.on_shop === ME && (m.on_type === "product" ? boot.products : boot.categories)[m.on_ref]) || m.on_ref; return n ? (m.on_type === "category" ? "قسم " : "") + n + " في " + SHOPS[m.on_shop] : ""; };
        return [rows("matches", w.items, {
          add: "ضيف كارت", fresh: "كارت جديد", empty: "لسه مفيش كروت. ضيف واحد واختار يظهر فين ويعرض إيه.",
          make: function () { return { on_shop: ME, on_type: "any", on_ref: null, label: both({ ar: "يكمّل اختيارك", en: "Goes well with it" }), note: both(), product: null }; },
          name: function (m) { return m.product ? ((m.product.title && m.product.title.ar) || m.product.id) + " ← " + (where(m) || "؟") : ""; },
          form: function (m, at, again) {
            var reset = function () { m.on_ref = m.on_type === "any" ? null : ""; m.on_title = m.on_image = null; if (m.product && m.product.shop === m.on_shop) m.product = null; again(); };
            return [h("div", { class: "row row--2" }, choose("matches", at + "on_shop", "يظهر في متجر", m, "on_shop", Object.keys(SHOPS).map(function (s) { return [s, SHOPS[s]]; }), { on: reset }),
              choose("matches", at + "on_type", "في صفحة", m, "on_type", [["any", "أي منتج"], ["category", "منتجات قسم معيّن"], ["product", "منتج معيّن"]], { on: reset })),
            beside(function () { return [m.on_type === "any" ? null : { image: m.on_image || (m.on_shop === ME && boot.photos[m.on_type][m.on_ref]) }, m.product]; }, [m.on_type === "any" ? null : picker("matches", at + "on_ref", m.on_type === "product" ? "المنتج اللي الكارت هيظهر في صفحته" : "القسم", function () { return m.on_ref ? m : null; }, function (p) {
              m.on_ref = m.on_type === "product" ? p.id : p.category.id; m.on_image = p.image; m.on_title = m.on_type === "product" ? p.title.ar : p.category.title.ar; }, { shop: function () { return m.on_shop; }, text: where, cta: m.on_type === "product" ? "اختار المنتج" : "اختار أي منتج من القسم", note: m.on_type === "category" ? function (p) { return "قسم: " + p.category.title.ar; } : null }),
            picker("matches", at + "product", "المنتج اللي يظهر في الكارت", function () { return m.product; }, function (p) { m.product = p; }, { skip: m.on_shop })]),
            pair("matches", at + "label", "العنوان", m, "label", { ar: "يكمّل اختيارك", en: "Goes well with it" }), pair("matches", at + "note", "جملة صغيرة (اختياري)", m, "note", { max: 160, ar: "كتاب صغير مع البوكيه" })];
          }
        })];
      }
    },
    campaign: {
      title: "الحملة", lead: "مجموعة هدايا من المتاجر التلاتة لمناسبة، زي عيد الأم. بتظهر في الرئيسية وفي صفحة العائلة، وبتختفي لوحدها بعد آخر يوم.", dated: true,
      open: function (s) { return { enabled: s.enabled, slug: s.slug, title: both(s.title), blurb: both(s.blurb), starts_at: day(s.starts_at), ends_at: day(s.ends_at), picks: (s.picks || []).map(function (p) { return { product: ref(Object.assign({ shop: p.shop }, p.product)) }; }) }; },
      form: function (w) {
        var box = h("div", { class: "stack", "data-path": "picks" });
        (function draw() {
          box.replaceChildren.apply(box, w.picks.map(function (p, i) {
            return h("div", { class: "fam-line" }, picker("campaign", "picks." + i + ".product", "منتج " + num(i + 1), function () { return p.product; }, function (x) { p.product = x; }),
              h("button", { type: "button", class: "btn btn--danger btn--sm", "aria-label": "شيل منتج " + num(i + 1), onclick: function () { w.picks.splice(i, 1); touch("campaign"); draw(); picked(box); } }, "شيله"));
          }).concat([h("button", { type: "button", class: "btn", onclick: function () { w.picks.push({ product: null }); touch("campaign"); draw(); var b = box.querySelectorAll(".fam-pick"); b[b.length - 1].querySelector("button").click(); } }, "+ ضيف منتج")]));
        })();
        return [pair("campaign", "title", "اسم الحملة", w, "title", { ar: "هدايا عيد الأم من عائلتنا", en: "Mother's Day gifts from our family" }), pair("campaign", "blurb", "سطر تعريف", w, "blurb", { max: 200 }), dates("campaign", "", w),
          h("h3", {}, "المنتجات"), h("p", { class: "hint" }, "كل متجر بيعرض منتجاته الأول وبعدها منتجات المتجرين التانيين."), beside(function () { return w.picks.map(function (p) { return p.product; }); }, box)];
      }
    },
    bundles: {
      title: "الهدايا الكاملة (باكدجات)", lead: "هدية متجمّعة من كذا متجر في صفحة واحدة. العميل بيطلب كل قطعة من متجرها، فكل متجر بطلب ودفع وشحن منفصل.",
      open: function (s) { return { enabled: s.enabled, items: (s.items || []).map(function (b) { return { id: b.id, slug: b.slug, enabled: b.enabled !== false, title: both(b.title), blurb: both(b.blurb), starts_at: day(b.starts_at), ends_at: day(b.ends_at), offer_id: b.offer_id || null, parts: (b.parts || []).map(function (p) { return { qty: p.qty || 1, product: ref(Object.assign({ shop: p.shop }, p.product)) }; }) }; }) }; },
      form: function (w) {
        return [rows("bundles", w.items, {
          add: "ضيف هدية", fresh: "هدية جديدة", empty: "لسه مفيش هدايا كاملة.",
          make: function () { return { enabled: true, title: both(), blurb: both(), starts_at: "", ends_at: "", offer_id: null, parts: [{ qty: 1, product: null }] }; },
          name: function (b) { return b.title.ar; },
          form: function (b, at, again) {
            return [check("bundles", "", function () { return b.enabled; }, function (on) { b.enabled = on; }, "الهدية دي شغّالة"), pair("bundles", at + "title", "اسم الهدية", b, "title", { ar: "هدية كاملة" }), pair("bundles", at + "blurb", "سطر تعريف", b, "blurb", { max: 200 }),
              beside(function () { return b.parts.map(function (p) { return p.product; }); }, h("div", { class: "stack", "data-path": at + "parts" }, b.parts.map(function (p, i) {
                return h("div", { class: "fam-line" }, picker("bundles", at + "parts." + i + ".product", "قطعة " + num(i + 1), function () { return p.product; }, function (x) { p.product = x; }), input("bundles", at + "parts." + i + ".qty", "العدد", p, "qty", { type: "number", min: 1 }),
                  b.parts.length > 1 ? h("button", { type: "button", class: "btn btn--danger btn--sm", "aria-label": "شيل قطعة " + num(i + 1), onclick: function () { b.parts.splice(i, 1); touch("bundles"); again(); } }, "شيلها") : null);
              }), b.parts.length < 3 ? h("button", { type: "button", class: "btn btn--sm", onclick: function () { b.parts.push({ qty: 1, product: null }); touch("bundles"); again(); } }, "+ قطعة من متجر تاني") : h("p", { class: "hint" }, "قطعة واحدة من كل متجر، لحد ٣."))),
              choose("bundles", at + "offer_id", "مربوطة بعرض؟ (اختياري)", b, "offer_id", [[null, "لأ"]].concat(((state.offers || {}).items || []).map(function (o) { return [o.id, (o.title && o.title.ar) || "عرض " + o.id]; })), { number: true, hint: "لو اخترت عرض، شروطه بتتكتب تحت الهدية." }), dates("bundles", at, b)];
          }
        })];
      }
    },
    looks: {
      title: "تسوّق المشهد", lead: "صورة واحدة فيها منتجات من المتاجر التلاتة، والزائر بيضغط على أي قطعة يشوفها ويشتريها. بيظهر في صفحات المنتجات اللي في الصورة، وفي صفحة العائلة، وفي آخر الرئيسية لو السكشن المشترك مفتوح.",
      open: function (s) { return { enabled: !!(s && s.enabled), items: ((s && s.items) || []).map(function (l) { return { slug: l.slug, enabled: l.enabled === true, title: both(l.title), starts_at: day(l.starts_at), ends_at: day(l.ends_at), layers: (l.layers || []).map(function (x) { return { key: x.key, enabled: x.enabled === true }; }) }; }) }; },
      form: function (w) {
        if (!w.items.length) return [h("p", { class: "hint" }, "لسه مفيش مشاهد جاهزة. الصور بتتجهز برّه اللوحة وبتيجي مع التحديث.")];
        var products = {};
        state.looks.items.forEach(function (l) { l.layers.forEach(function (x) { products[l.slug + "/" + x.key] = x.product; }); });
        return [h("div", { class: "stack", "data-path": "items" }, w.items.map(function (l, i) {
          var at = "items." + i + ".", files = boot.looks[l.slug], flag = h("span", {}, badge(l.enabled, l));
          return h("details", { class: "irow", open: w.items.length === 1 }, h("summary", { class: "between" }, h("strong", {}, l.title.ar || l.slug), flag), h("div", { class: "stack" },
            files ? h("img", { class: "fam-shot", src: files.image, alt: "صورة المشهد", loading: "lazy", width: 800, height: 1000 }) : h("p", { class: "field-error" }, "صور المشهد ده لسه مش موجودة في فلوريا، فمش هيظهر هنا."),
            check("looks", "", function () { return l.enabled; }, function (on) { l.enabled = on; flag.replaceChildren(badge(on, l)); }, "المشهد ده شغّال"), pair("looks", at + "title", "اسم المشهد", l, "title"), dates("looks", at, l),
            h("div", { class: "stack", "data-path": at + "layers" }, h("h3", {}, "القطع"), h("p", { class: "hint" }, "القطعة المقفولة بتفضل في الصورة بس مبتتضغطش. كل قطعة مربوطة بمنتجها، ومبتتغيرش من هنا."), l.layers.map(function (x) {
              var p = products[l.slug + "/" + x.key], name = (files && files.labels[x.key]) || x.key;
              return check("looks", p ? (p.title.ar === name ? "" : " — " + p.title.ar) + (p.available === false ? " (مش متاح دلوقتي، فمش هيتضغط)" : "") : " — منتجها مش موجود دلوقتي، فمش هتتضغط", function () { return x.enabled; }, function (on) { x.enabled = on; }, name);
            }))));
        }))];
      }
    },
    offers: {
      title: "أكواد الهدايا بين المتاجر", lead: "اللي يطلب من متجر ياخد كود هدية يستخدمه مرة واحدة في متجر تاني. الخصم بيتخصم من المتجر اللي الكود بيتصرف فيه.",
      open: function (s) { return { enabled: s.enabled, items: (s.items || []).map(function (o) { var b = o.benefit || {}; return { id: o.id, enabled: o.enabled !== false, issuer_shops: (o.issuer_shops || []).slice(), redeem_shop: o.redeem_shop, issue_on: o.issue_on, source_min_spend: o.source_min_spend, redeem_min_spend: o.redeem_min_spend, token_ttl_days: o.token_ttl_days, starts_at: day(o.starts_at), ends_at: day(o.ends_at), title: both(o.title), terms: both(o.terms), benefit: { type: b.type, value: b.value, max_discount: b.max_discount, gift_label: both(b.gift_label) } }; }) }; },
      form: function (w) {
        return [rows("offers", w.items, {
          add: "ضيف عرض", fresh: "عرض جديد", empty: "لسه مفيش عروض بين المتاجر.",
          make: function () { return { enabled: false, issuer_shops: Object.keys(SHOPS).filter(function (s) { return s !== ME; }), redeem_shop: ME, issue_on: "delivered", source_min_spend: 300, redeem_min_spend: 500, token_ttl_days: 14, starts_at: "", ends_at: "", title: both({ ar: "هديتك من عائلتنا", en: "A gift from our family" }), terms: both(), benefit: { type: "fixed", value: 50, max_discount: null, gift_label: both() } }; },
          name: function (o) { return o.title.ar; },
          form: function (o, at, again) {
            var b = o.benefit, shop = SHOPS[o.redeem_shop];
            function write() {
              var min = Number(o.redeem_min_spend) || 0, sumAr = min ? " على طلب من " + min + " جنيه" : "", sumEn = min ? " an order of EGP " + min : " any order";
              o.terms.ar = (b.type === "gift" ? (b.gift_label.ar || "هدية") + " مع طلبك" + (min ? " لو الطلب من " + min + " جنيه" : "") : b.type === "percent" ? "خصم " + (b.value || "؟") + "%" + (b.max_discount ? " لحد " + b.max_discount + " جنيه" : "") + sumAr : "خصم " + (b.value || "؟") + " جنيه" + sumAr) + " في " + shop + ". طلب وشحن منفصل.";
              var en = { rafeeq: "Rafeeq", sumu: "Sumu", florea: "Floréa" }[o.redeem_shop];
              o.terms.en = (b.type === "gift" ? (b.gift_label.en || b.gift_label.ar || "A gift") + " with" + sumEn : b.type === "percent" ? (b.value || "?") + "% off" + (b.max_discount ? ", up to EGP " + b.max_discount + "," : "") + sumEn : "EGP " + (b.value || "?") + " off" + sumEn) + " at " + en + ". Separate order and delivery.";
              touch("offers"); again();
            }
            return [check("offers", "", function () { return o.enabled; }, function (on) { o.enabled = on; }, "العرض ده شغّال"), pair("offers", at + "title", "اسم العرض", o, "title"),
              h("div", { class: "row row--2" }, choose("offers", at + "redeem_shop", "الكود بيتصرف في", o, "redeem_shop", Object.keys(SHOPS).map(function (s) { return [s, SHOPS[s]]; }), { locked: !!o.id, on: function () { o.issuer_shops = o.issuer_shops.filter(function (s) { return s !== o.redeem_shop; }); again(); }, hint: o.id ? "مبيتغيرش بعد ما العرض اتنشر. لو عايز متجر تاني اعمل عرض جديد." : "المتجر ده هو اللي بيتحمّل الخصم أو الهدية." }),
                shopChecks("offers", at + "issuer_shops", "وبياخده اللي يطلب من", o.issuer_shops, o.redeem_shop)),
              h("div", { class: "row row--2" }, choose("offers", at + "issue_on", "الكود يظهر للعميل", o, "issue_on", [["delivered", "بعد ما الطلب يتأكد (الأضمن)"], ["placed", "أول ما يطلب"]], { hint: "«بعد ما يتأكد»: في رفيق وسُمو بعد التسليم، وفي فلوريا بعد تأكيد العربون." }),
                input("offers", at + "source_min_spend", "أقل طلب ياخد عليه كود (جنيه)", o, "source_min_spend", { type: "number", min: 0 })),
              h("div", { class: "row row--2" }, choose("offers", at + "benefit.type", "الهدية", b, "type", [["fixed", "خصم بالجنيه"], ["percent", "خصم بالنسبة"], ["gift", "هدية مع الطلب"]], { on: again }),
                b.type === "gift" ? null : input("offers", at + "benefit.value", b.type === "percent" ? "النسبة %" : "الخصم بالجنيه", b, "value", { type: "number", min: 1 }), b.type === "percent" ? input("offers", at + "benefit.max_discount", "أقصى خصم بالجنيه (اختياري)", b, "max_discount", { type: "number", min: 1 }) : null),
              b.type === "gift" ? pair("offers", at + "benefit.gift_label", "الهدية إيه", b, "gift_label", { ar: "فاصل كتاب كروشيه", en: "A crochet bookmark" }) : null,
              h("div", { class: "row row--2" }, input("offers", at + "redeem_min_spend", "أقل طلب يستخدم فيه الكود (جنيه)", o, "redeem_min_spend", { type: "number", min: 0 }), input("offers", at + "token_ttl_days", "الكود ساري كام يوم؟", o, "token_ttl_days", { type: "number", min: 1 })),
              dates("offers", at, o), pair("offers", at + "terms", "الشروط", o, "terms", { max: 300, area: true }), h("button", { type: "button", class: "btn btn--sm", onclick: write }, "اكتب الشروط بدالي من الأرقام اللي فوق"),
              o.id ? h("p", { class: "hint" }, "لو غيّرت قيمة الهدية أو أقل طلب، الأكواد اللي مع العملاء بتفضل بالشروط القديمة اللي اتوعدوا بيها.") : null];
          }
        })];
      }
    }
  };

  /* ---------- a part's card ---------- */
  function draw(part, open) {
    var P = PARTS[part], w = work[part], old = cards[part];
    var status = h("span", {}, badge(w.enabled, P.dated ? w : null));
    var card = h("details", { class: "card fam-part", open: open }, h("summary", {}, h("span", { class: "between" }, h("h2", {}, P.title), status), h("small", { class: "muted" }, P.lead)),
      h("form", { class: "stack", novalidate: true, onsubmit: function (e) { e.preventDefault(); save(part); } },
        check(part, " — في المتاجر التلاتة", function () { return w.enabled; }, function (on) { w.enabled = on; status.replaceChildren(badge(on, P.dated ? w : null)); }, "شغّال"), P.form(w),
        h("p", { class: "hint fam-unsaved", hidden: !dirty[part] }, "فيه تعديل لسه ماتحفظش."), h("button", { type: "submit", class: "btn btn--primary btn--block" }, "احفظ «" + P.title.replace(/[«»]/g, "") + "»")));
    cards[part] = card;
    if (old) old.replaceWith(card); else root.append(card);
  }

  function clear(form) { form.querySelectorAll(".field-error, .form-error").forEach(function (n) { n.remove(); }); form.querySelectorAll('[aria-invalid="true"]').forEach(function (n) { n.removeAttribute("aria-invalid"); }); }
  function top(form, message, buttons) { var b = h("div", { class: "form-error", role: "alert" }, h("span", {}, message), buttons || []); form.prepend(b); b.scrollIntoView({ block: "center", behavior: "smooth" }); }
  function show(form, data) {
    var items = [], rest = [];
    Object.keys(data.errors || {}).forEach(function (key) {
      /* the hub may name a deeper or a shallower place than the field has */
      var path = key, el = null;
      while (path && !(el = form.querySelector('[data-path="' + path.replace(/"/g, "") + '"]'))) path = path.indexOf(".") < 0 ? "" : path.replace(/\.[^.]*$/, "");
      if (!el || path === "items") { rest.push(data.errors[key]); return; }
      el.append(h("p", { class: "field-error", role: "alert" }, data.errors[key]));
      var c = el.querySelector("input, select, textarea, button");
      if (c) c.setAttribute("aria-invalid", "true");
      items.push({ el: c || el, text: data.errors[key] });
    });
    top(form, [data.message].concat(rest).join(" "), items.length > 1 ? [FA.errorList(form, items)] : []);
    if (items.length === 1) FA.goTo(items[0].el);
  }

  function save(part, again) {
    var form = cards[part].querySelector("form"), btn = form.querySelector('button[type="submit"]');
    if (btn.disabled) return;
    clear(form); btn.disabled = true;
    FA.request(boot.url, { method: "PUT", body: { part: part, base_version: state.version, data: work[part] } }).then(function (r) {
      btn.disabled = false;
      if (r.status === 401 || r.status === 419) {
        try { sessionStorage.setItem(DRAFT, JSON.stringify({ version: state.version, work: work, dirty: dirty })); } catch (e) { /* the sign-in still comes first */ }
        location.href = (r.data && r.data.login) || "/admin/login?next=" + encodeURIComponent(location.pathname);
        return;
      }
      if (r.status === 409 && r.data && r.data.state) {
        var before = JSON.stringify(PARTS[part].open(state[part])), now = JSON.stringify(PARTS[part].open(r.data.state[part]));
        adopt(r.data.state, part);
        /* someone saved another part: this one is as it was, so the save can go on */
        if (before === now && !again) { save(part, true); return; }
        top(form, r.data.message, [h("button", { type: "button", class: "btn btn--sm", onclick: function () { delete dirty[part]; work[part] = PARTS[part].open(state[part]); draw(part, true); } }, "سيب تعديلي وهات الجديد"), h("button", { type: "button", class: "btn btn--sm", onclick: function () { save(part, true); } }, "احفظ تعديلي مكانه")]);
        return;
      }
      if (r.status === 422 && r.data) { show(form, r.data); return; }
      if (!r.ok || !r.data || !r.data.state) { top(form, (r.data && r.data.message) || "ماتحفظش. جرّب تاني بعد شوية.", [h("button", { type: "button", class: "btn btn--sm", onclick: function () { save(part); } }, "حاول تاني")]); return; }
      delete dirty[part];
      adopt(r.data.state, null);
      draw(part, true);
      FA.toast(r.data.message);
    }).catch(function () { btn.disabled = false; top(form, "ماقدرناش نحفظ، النت ممكن يكون فصل.", [h("button", { type: "button", class: "btn btn--sm", onclick: function () { save(part); } }, "حاول تاني")]); });
  }

  /* takes the hub's newer settings, and keeps what is being written here */
  function adopt(next, keep) {
    if (!next.audit) next.audit = state.audit;
    state = next;
    Object.keys(PARTS).forEach(function (p) { if (p !== keep && !dirty[p]) { work[p] = PARTS[p].open(state[p]); draw(p, cards[p] ? cards[p].open : false); } });
  }

  adopt(state, null);
  try {
    var d = JSON.parse(sessionStorage.getItem(DRAFT) || "null");
    sessionStorage.removeItem(DRAFT);
    if (d && d.version === state.version) { dirty = d.dirty; Object.keys(dirty).forEach(function (p) { work[p] = d.work[p]; draw(p, true); }); FA.toast("رجّعنالك اللي كنت كاتبه"); }
  } catch (e) { /* no draft */ }
  addEventListener("beforeunload", function (e) { if (Object.keys(dirty).length && !sessionStorage.getItem(DRAFT)) e.preventDefault(); });

  if ((state.audit || []).length) {
    root.append(h("details", { class: "card fam-part" }, h("summary", {}, h("h2", {}, "آخر التعديلات")), h("ul", { class: "timeline" }, state.audit.slice(0, 20).map(function (a) {
      var at = new Date(a.at);
      return h("li", {}, h("strong", {}, String(a.summary || "")), h("small", { class: "muted" }, [a.actor, SHOPS[a.shop] ? "من لوحة " + SHOPS[a.shop] : "", isNaN(at) ? "" : at.toLocaleString("ar-EG", { timeZone: "Africa/Cairo", day: "numeric", month: "long", hour: "numeric", minute: "2-digit" })].filter(Boolean).join(" · ")));
    }))));
  }
})();
