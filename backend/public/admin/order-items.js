/* Floréa admin, an order's pieces: add one, put another in place of one, or take one out, with the money shown before it is saved.
   The server works all of it out again (app/Services/OrderItemEditor.php). */
(function () {
  "use strict";
  var data = document.getElementById("order-items"), dlg = document.getElementById("item-dlg");
  if (!data || !dlg) return;
  var boot = JSON.parse(data.textContent), form = dlg.querySelector("form"), f = form.elements;
  var part = function (k) { return dlg.querySelector("[data-" + k + "]"); };
  var AR = "٠١٢٣٤٥٦٧٨٩";
  var num = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, "٬").replace(/\d/g, function (d) { return AR[d]; }); };
  var money = function (n) { return num(n) + "\u00A0ج.م"; };
  var latin = function (s) { return s.replace(/[٠-٩]/g, function (d) { return AR.indexOf(d); }); };
  var whole = function (el) { var v = latin(el.value.trim()); return /^\d+$/.test(v) ? parseInt(v, 10) : null; };
  /* one shape for أ إ آ, ى and ة, and no marks: the same as prices.js and ProductSearch.php */
  var plain = function (s) { return latin(s.toLowerCase()).replace(/[ً-ْـ]/g, "").replace(/[أإآ]/g, "ا").replace(/ى/g, "ي").replace(/ة/g, "ه"); };
  var byId = function (list, id) { return list.filter(function (x) { return String(x.id) === String(id); })[0] || null; };
  var custom = function () { return f.kind.value === "custom"; };
  var mode = "add", old = null, sizes = window.FA.sizePicker(form); // the size of a product that has some (order-sizes.js)
  boot.products.forEach(function (p) { p.plain = plain(p.find); });

  function make(tag, text) { var el = document.createElement(tag); if (text !== undefined) el.textContent = text; return el; }

  /* ---------- the products ---------- */
  function price(p) {
    var box = make("span");
    if (p.was) { box.appendChild(make("s", num(p.was))); box.appendChild(document.createTextNode(" ")); }
    box.appendChild(make("strong", (p.choices && p.choices.sizes.length ? "من " : "") + money(p.price)));
    return box;
  }

  function list() {
    var words = plain(document.getElementById("oi-search").value).split(/\s+/).filter(Boolean), host = part("list");
    var found = boot.products.filter(function (p) {
      return !(old && old.product === p.id && !p.choices) && words.every(function (w) { return p.plain.indexOf(w) >= 0; });
    });
    host.textContent = "";
    found.forEach(function (p) {
      var li = make("li"), b = make("button");
      b.type = "button";
      b.appendChild(make("span", p.name + (p.hidden ? " (مخفي من الموقع)" : "")));
      b.appendChild(price(p));
      b.addEventListener("click", function () { pick(p); fillPrice(p); show(); dlg.querySelector("#oi-title").focus(); });
      li.appendChild(b);
      host.appendChild(li);
    });
    host.hidden = !found.length;
    part("none").hidden = !!found.length;
  }

  function pick(p) {
    f.product_id.value = p ? p.id : "";
    sizes.fill(p && p.choices || null, "");
    part("picked").hidden = !p;
    part("choose").hidden = !!p;
    if (p) part("picked").firstElementChild.textContent = p.name;
    form.querySelectorAll(".field-error").forEach(function (n) { n.remove(); });
  }

  /* the price the piece sells at now: the product's own, or its size's once one is picked */
  function fillPrice(p) {
    var z = sizes.now();
    f.unit_price.value = z === null ? p.price : z.price === null ? "" : z.price;
  }

  /* ---------- what it does to the money ---------- */
  function line(label, value, bad) {
    var p = make("p");
    p.className = "dlg-line" + (bad ? " dlg-line--bad" : "");
    p.appendChild(make("span", label));
    if (value !== undefined) p.appendChild(make("strong", value));
    part("money").appendChild(p);
  }

  function show() {
    var is = custom(), p = is ? null : byId(boot.products, f.product_id.value);
    form.querySelectorAll("[data-for]").forEach(function (box) {
      var on = (box.dataset["for"] === "custom") === is;
      box.hidden = !on;
      box.querySelectorAll("input,textarea").forEach(function (el) { el.disabled = !on; });
    });
    sizes.sync();
    var z = p ? sizes.now() : null, waits = !!z && z.waits; // a special size may be priced later, like a custom gift
    if (z && z.price !== null) p = Object.assign({}, p, { price: z.price, was: z.was });
    if (z && z.lead) p = Object.assign({}, p, { lead: z.lead, ready: z.ready });
    var hint = part("price-hint");
    hint.textContent = is || waits ? "سيبه فاضي لو لسه هيتحدد." : z && z.price === null ? "بيتملي لما تختار المقاس." : p ? "سعره على الموقع دلوقتي " + money(p.price) + (p.was ? " بدل " + num(p.was) : "") : "بيتملي بسعر الموقع لما تختار المنتج.";

    var late = part("late");
    late.hidden = !(p && p.ready > boot.due);
    if (!late.hidden) late.textContent = "المنتج ده بيحتاج " + (p.lead === 1 ? "يوم" : p.lead === 2 ? "يومين" : num(p.lead) + (p.lead <= 10 ? " أيام" : " يوم")) + " شغل، والتسليم " + boot.dueText + ". الميعاد مابيتغيّرش لوحده: لو هيتأخر غيّره من «عدّل بيانات الطلب».";

    var each = mode === "remove" ? 0 : whole(f.unit_price), qty = mode === "remove" ? 0 : whole(f.qty);
    var pending = boot.items.some(function (i) { return i.price === null && !(old && mode !== "add" && i.id === old.id); }) || ((is || waits) && mode !== "remove" && f.unit_price.value.trim() === "");
    part("money").textContent = "";
    var typed = f.unit_price.value.trim() !== ""; // a custom gift's price may stay empty, not be half a number
    if (mode !== "remove" && ((!is && !p) || (z && z.missing) || !qty || (each === null && (!(is || waits) || typed)))) { line("اختار المنتج واكتب السعر والكمية، وهنا هيظهر الإجمالي الجديد."); return; }
    var now = boot.money.items + boot.money.other;
    var next = now - (old && mode !== "add" && old.price !== null ? old.price * old.qty : 0) + (each || 0) * qty;
    var wasPending = boot.items.some(function (i) { return i.price === null; });
    if (!wasPending) line("الإجمالي دلوقتي", money(now));
    if (pending) {
      line("الإجمالي بعد الحفظ", "لسه هيتحدد");
      line("المدفوع", money(boot.money.paid));
      return;
    }
    line("الإجمالي بعد الحفظ", money(Math.max(0, next)), next < 0);
    if (next < 0) { line("الخصم اللي على الطلب أكبر من كده. قلّل الخصم الأول من «عدّل بيانات الطلب».", undefined, true); return; }
    line("المدفوع", money(boot.money.paid));
    var left = next - boot.money.paid;
    if (left < 0) line("المدفوع أكتر من الإجمالي بـ", money(-left), true);
    else line("الباقي على العميل", money(left));
  }

  /* ---------- the window ---------- */
  function open(how, id) {
    mode = how;
    old = how === "add" ? null : byId(boot.items, id);
    if (how !== "add" && !old) return false;
    f.mode.value = how;
    f.item_id.value = old ? old.id : "";
    f._method.value = how === "add" ? "POST" : how === "replace" ? "PUT" : "DELETE";
    form.action = boot.url + (old ? "/" + old.id : "");
    document.getElementById("oi-title").textContent = how === "add" ? "ضيف منتج للطلب" : how === "replace" ? "بدّل «" + old.name + "»" : "تشيل «" + old.name + "» من الطلب؟";
    part("save").textContent = how === "add" ? "ضيفه للطلب" : how === "replace" ? "احفظ التبديل" : "شيله من الطلب";
    part("fill").hidden = how === "remove";

    var lines = [];
    if (old) {
      if (old.colors) lines.push("الألوان: " + old.colors);
      if (old.occ) lines.push("المناسبة: " + old.occ);
      if (old.card && how === "remove") lines.push("كلام الكارت: «" + old.card + "»");
    }
    var warn = [];
    if (lines.length) warn.push((how === "remove" ? "مكتوب عليه " : "دي كانت للمنتج القديم ومش هتتنقل: ") + lines.join(" · ") + ". هتفضل محفوظة في «اللي حصل في الطلب»" + (how === "replace" ? "، ولو لسه ماشية اكتبها تحت." : "."));
    if (old && old.card && how === "replace") warn.push("كلام الكارت اتنقل للجديد، راجعه تحت.");
    if (old && old.photo) warn.push(how === "replace" ? "صورة العميل هتفضل مع المنتج الجديد." : "معاه صورة من العميل، وهتتمسح بعد فترة: افتحها ونزّلها الأول لو محتاجها.");
    part("warn").textContent = warn.join(" ");
    part("warn").hidden = !warn.length;
    part("photo").hidden = !(old && old.photo);
    if (old && old.photo) part("photo").href = old.photo;

    form.querySelectorAll(".field-error,.form-error").forEach(function (n) { n.remove(); });
    if (!dlg.open) dlg.showModal();
    return true;
  }

  function start(how, id) {
    if (!open(how, id)) return;
    f.kind.value = "product";
    pick(null);
    document.getElementById("oi-search").value = "";
    f.text.value = f.unit_price.value = f.colors.value = "";
    f.qty.value = old ? old.qty : 1;
    f.card_text.value = old ? old.card : "";
    list();
    show();
    dlg.scrollTop = 0;
    document.getElementById("oi-title").focus();
  }

  document.addEventListener("click", function (e) {
    var b = e.target.closest && e.target.closest("[data-item-add],[data-item-replace],[data-item-remove]");
    if (!b) return;
    if (b.dataset.itemReplace) start("replace", b.dataset.itemReplace);
    else if (b.dataset.itemRemove) start("remove", b.dataset.itemRemove);
    else start("add");
  });
  document.getElementById("oi-search").addEventListener("input", list);
  document.getElementById("oi-search").addEventListener("keydown", function (e) { if (e.key === "Enter") e.preventDefault(); }); // looking for a product is not saving
  part("repick").addEventListener("click", function () { pick(null); list(); show(); document.getElementById("oi-search").focus(); });
  part("close").addEventListener("click", function () { dlg.close(); });
  form.addEventListener("input", show);
  form.addEventListener("change", show);
  form.querySelector("[data-size-fields]").addEventListener("input", function (e) { // before the form's own: the price is there when the money is shown
    sizes.sync();
    if (!e.target.matches("[data-size-pick],[data-special-l],[data-special-w]")) return;
    fillPrice(byId(boot.products, f.product_id.value));
  });

  /* signed in again: the window opens as it was left */
  form.addEventListener("fa:restored", function (e) {
    if (!open(f.mode.value, f.item_id.value)) return;
    var p = byId(boot.products, f.product_id.value), had = (e.detail || []).filter(function (x) { return x.n === "size_id"; })[0];
    pick(p);
    if (had) sizes.fill(p && p.choices || null, had.v);
    list();
    show();
  });
})();
