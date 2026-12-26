/* Floréa admin: the size of a product in an order, for the new order's form (admin.js) and the order's window (order-items.js).
   FA.sizePicker(box) runs the fields of orders/partials/size-fields; the server prices the line again (App\Services\SizeLine). */
(function () {
  "use strict";
  var FA = (window.FA = window.FA || {});
  var num = function (el) { var v = el.value.trim().replace(/[٠-٩]/g, function (d) { return d.charCodeAt(0) - 0x660; }).replace("٫", "."); return /^\d*\.?\d+$/.test(v) && +v > 0 ? +v : null; };

  FA.sizePicker = function (root) {
    var box = root.querySelector("[data-size-fields]"), pick = box.querySelector("[data-size-pick]"), special = box.querySelector("[data-size-special]");
    var L = box.querySelector("[data-special-l]"), W = box.querySelector("[data-special-w]"), of = null;

    function sync() {
      var on = !!of && !box.closest("[hidden]:not([data-size-fields])");
      box.hidden = !of;
      pick.disabled = !on;
      special.hidden = !on || pick.value !== "special";
      special.querySelectorAll("input").forEach(function (i) { i.disabled = special.hidden; });
    }
    /* the choices of a product (SizeChoices), or null; `keep`: the value a draft had */
    function fill(choices, keep) {
      if (choices !== of || keep !== undefined) {
        of = choices;
        pick.textContent = "";
        if (of) {
          // a product sold as it is may still be made in a special size: the empty choice is the product itself
          pick.add(new Option(of.sizes.length ? "اختار المقاس" : "المقاس العادي", ""));
          of.sizes.forEach(function (z) { var o = new Option(z.name + " — " + z.price + " جنيه" + z.note, z.id); o.disabled = !z.ok; pick.add(o); });
          if (of.special) pick.add(new Option("مقاس خاص", "special"));
          if (keep) pick.value = keep;
        }
      }
      sync();
    }
    /* null = the product's own price; else {price: number or null, was, lead, ready, missing: no size yet, waits: priced by the owner later} */
    function now() {
      if (!of || (pick.value === "" && !of.sizes.length)) return null;
      if (pick.value === "") return { price: null, missing: true };
      if (pick.value !== "special") return of.sizes.filter(function (z) { return String(z.id) === pick.value; })[0] || { price: null, missing: true };
      var s = of.special, l = num(L), w = num(W), out = { price: null, lead: s.days, ready: s.ready, waits: s.mode === "quote", missing: !l || !w };
      if (s.mode === "area" && l && w) out.price = Math.max(1, Math.max(s.min || 0, Math.ceil(Math.round(l * w / 10000 * s.per * 1e6) / 1e6)) + (s.extra || 0));
      return out;
    }
    return { fill: fill, sync: sync, now: now, value: function () { return pick.value; } };
  };
})();
