/* Floréa visits and sales for Meta's pixel and Google Analytics 4 (docs/HOSTING.md «قياس الزيارات والمبيعات»).
   common.js asks for this file only when the dashboard has one of the two numbers (catalog settings.tracking), after the page
   has loaded, and never on track.html. Until then what happened waits in FL.told; from here on every event goes out at once, to both.
   Product ids are the g:id of /feeds/products.xml. No name, phone, e-mail, address or order link is ever sent. */
(() => {
  const FL = window.FL, w = window, d = document, ids = FL.catalog.settings.tracking || {};
  const pixel = /^\d{10,20}$/.test(ids.pixel || "") ? ids.pixel : "", ga = /^G-[A-Z0-9]{4,20}$/.test(ids.ga4 || "") ? ids.ga4 : "";
  const script = src => { const s = d.createElement("script"); s.async = true; s.src = src; d.head.append(s); };

  /* both files read the last page's address by themselves, and track.html carries the order's code in its own */
  const from = (() => { try { return d.referrer ? new URL(d.referrer).origin + "/" : ""; } catch { return ""; } })();
  if (from === location.origin + "/") Object.defineProperty(d, "referrer", { configurable: true, value: from });

  /* ---------- Meta ---------- */
  if (pixel && !w.fbq) {
    const q = w.fbq = function () { q.callMethod ? q.callMethod.apply(q, arguments) : q.queue.push(arguments); };
    if (!w._fbq) w._fbq = q;
    q.push = q; q.loaded = true; q.version = "2.0"; q.queue = [];
    q.disablePushState = true; /* one page view a page, ours */
    q("set", "autoConfig", false, pixel); /* no guesses from button texts */
    q("init", pixel);
    script("https://connect.facebook.net/en_US/fbevents.js");
  }
  const meta = (name, data, eventID) => { if (pixel) w.fbq("track", name, data || {}, ...(eventID ? [{ eventID }] : [])); };

  /* ---------- Google ---------- */
  /* the address without anything but where the visit came from */
  const KEEP = /^(utm_\w+|gclid|gbraid|wbraid|dclid|fbclid|srsltid)$/;
  const here = () => { const kept = new URLSearchParams([...new URLSearchParams(location.search)].filter(([k]) => KEEP.test(k))).toString(); return location.origin + location.pathname + (kept && "?" + kept); };
  if (ga) {
    /* Google's «enhanced measurement» counts a page again when its address changes (a filter, a guide's step): it is not told */
    const off = "ga-disable-" + ga;
    ["pushState", "replaceState"].forEach(name => {
      const own = history[name], mine = function () { own.apply(history, arguments); };
      Object.defineProperty(history, name, { configurable: true, get: () => mine, set() {} });
    });
    ["popstate", "hashchange"].forEach(name => addEventListener(name, () => { w[off] = true; setTimeout(() => { w[off] = false; }, 0); }, true));
    w.dataLayer = w.dataLayer || [];
    w.gtag = function () { w.dataLayer.push(arguments); };
    w.gtag("js", new Date());
    w.gtag("config", ga, { send_page_view: false });
    w.gtag("set", { page_location: here(), page_referrer: from, page_title: d.title });
    script("https://www.googletagmanager.com/gtag/js?id=" + encodeURIComponent(ga));
  }
  const google = (name, data) => { if (ga) w.gtag("event", name, Object.assign({ page_location: here(), page_referrer: from }, data)); };

  /* ---------- what is told ---------- */
  /* lines: [{ id, qty }] of the shop's own products, with {price, size} when the piece was chosen in a size (price null: a special size
     priced on WhatsApp, counted without a price); a custom design has no price and no id, so it is only counted */
  const of = lines => lines.map(l => ({ p: FL.prodOf(l.id), qty: l.qty, size: l.size, price: l.price })).filter(l => l.p);
  const priceOf = l => l.price === undefined ? l.p.price : l.price || 0;
  const toMeta = lines => ({ content_type: "product", content_ids: lines.map(l => l.p.id), contents: lines.map(l => ({ id: l.p.id, quantity: l.qty, item_price: priceOf(l) })) });
  const toGoogle = lines => lines.map(l => Object.assign({ item_id: l.p.id, item_name: l.p.ar, item_category: (FL.catOf(l.p.cat) || {}).ar, price: priceOf(l), quantity: l.qty }, l.size ? { item_variant: l.size } : {}));
  const worth = lines => lines.reduce((a, l) => a + priceOf(l) * l.qty, 0);

  const TELL = {
    page() { meta("PageView"); google("page_view"); },
    product(id) {
      const l = of([{ id, qty: 1 }]); if (!l.length) return;
      meta("ViewContent", Object.assign(toMeta(l), { content_name: l[0].p.ar, value: worth(l), currency: "EGP" }));
      google("view_item", { currency: "EGP", value: worth(l), items: toGoogle(l) });
    },
    added(id, qty, line) {
      const l = of([line || { id, qty }]); if (!l.length) return;
      meta("AddToCart", Object.assign(toMeta(l), { content_name: l[0].p.ar, value: worth(l), currency: "EGP" }));
      google("add_to_cart", { currency: "EGP", value: worth(l), items: toGoogle(l) });
    },
    checkout(lines) {
      const l = of(lines);
      meta("InitiateCheckout", Object.assign(toMeta(l), { value: worth(l), currency: "EGP", num_items: lines.reduce((a, x) => a + x.qty, 0) }));
      google("begin_checkout", { currency: "EGP", value: worth(l), items: toGoogle(l) });
    },
    /* value: what the server says the pieces cost, after a sister shop's gift. The shipping is agreed on WhatsApp later, so it is in neither */
    bought(code, lines, value) {
      let sent = [];
      try { sent = JSON.parse(localStorage.getItem("fl-bought") || "[]"); if (!Array.isArray(sent)) sent = []; } catch { sent = []; }
      if (sent.includes(code)) return;
      try { localStorage.setItem("fl-bought", JSON.stringify([...sent, code].slice(-20))); } catch { /* the order's code below still joins two of them */ }
      const l = of(lines);
      meta("Purchase", Object.assign(toMeta(l), { value, currency: "EGP" }), "order-" + code);
      google("purchase", { transaction_id: code, currency: "EGP", value, items: toGoogle(l) });
    }
  };
  /* a fault here is never the customer's problem */
  const tell = e => { try { TELL[e[0]](...e.slice(1)); } catch (x) { console.error("measure", x); } };

  const waiting = FL.told;
  FL.told = { push: tell };
  waiting.forEach(tell);
})();
