/* Floréa orders: every order from the bag goes through FL.submitOrder.
   It opens the WhatsApp window on the click itself (iOS Safari and in-app browsers block window.open after a network wait),
   registers the order with the dashboard API, then points that window at WhatsApp. If registration fails or is slow the
   message goes out anyway, marked «اتبعت من غير تسجيل». The customer never sees a technical error and an order is never lost.
   The one exception is an order with a sister shop's code (family.js): only the server can give its price, so without its answer
   nothing is sent, and the bag says to try again or to take the code off. The same goes for the month's discount (monthly.js),
   and for a size the server says can't be ordered: it has run out, so a message sent anyway would promise what isn't there. */
(() => {
  const FL = window.FL;
  FL.ordersKnowMonthly = true; /* common.js starts the monthly code only when this file can send it */

  /* deposit = pct of the items total, rounded UP to the nearest 5, never above the total (same as the dashboard's Money::deposit) */
  FL.deposit = (itemsTotal, pct) => itemsTotal > 0 && pct > 0 ? Math.min(itemsTotal, Math.ceil(itemsTotal * pct / 500) * 5) : 0;

  const uuid = () => {
    if (window.crypto && typeof window.crypto.randomUUID === "function") return window.crypto.randomUUID();
    const h = n => Array.from({ length: n }, () => Math.floor(Math.random() * 16).toString(16)).join("");
    return `${h(8)}-${h(4)}-4${h(3)}-${"89ab"[Math.floor(Math.random() * 4)]}${h(3)}-${h(12)}`;
  };
  const store = (k, v) => { try { if (v === undefined) return window.localStorage.getItem(k); window.localStorage.setItem(k, v); } catch { return null; } };

  /* the same click (or a retry of it) keeps one client_ref until the order is registered or the bag/form changes */
  function refFor(sig) {
    let saved = null;
    try { saved = JSON.parse(store("fl-ref")); } catch { saved = null; }
    if (saved && saved.sig === sig && typeof saved.ref === "string") return saved.ref;
    const ref = uuid();
    store("fl-ref", JSON.stringify({ sig, ref }));
    return ref;
  }

  /* this browser's own key: the server keeps a hash of it, to know a half-filled form again and to drop it with the order */
  let visitor = "";
  FL.visitor = () => {
    if (!visitor) {
      visitor = store("fl-visitor") || "";
      if (!/^[A-Za-z0-9-]{20,64}$/.test(visitor)) { visitor = uuid(); store("fl-visitor", visitor); }
    }
    return visitor;
  };

  const val = id => { const el = FL.$("#" + id); return el ? el.value : ""; };

  /* the chosen size, or the special one in centimetres, as the API reads it: nothing for a product without sizes */
  FL.sizeItem = l => l.cs ? { custom_size: Object.assign({ length: l.cs.l, width: l.cs.w }, l.cs.color ? { color: l.cs.color } : {}, l.cs.notes ? { notes: l.cs.notes } : {}) } : l.size ? { size_id: l.size } : {};

  /* prices are never sent: the server prices every line itself */
  FL.orderPayload = () => {
    const items = FL.state.cart.map(l => l.kind === "custom"
      ? { kind: "custom", qty: 1, spec: { type: l.spec.type, colors: l.spec.colors || [], occ: l.spec.occ || "", card: l.spec.card || "" } }
      : Object.assign({ kind: "product", product_id: l.id, qty: l.qty }, l.colors ? { colors: l.colors } : {}, l.card ? { card_text: l.card } : {}, l.photo ? { photo: l.photo } : {}, FL.sizeItem(l)));
    const customer = { name: val("c-name").trim(), phone: FL.normPhone(val("c-phone")), governorate: val("c-gov") };
    if (val("c-email").trim()) customer.email = val("c-email").trim();
    if (FL.orderMap()) customer.map_url = FL.orderMap();
    if (val("c-date")) customer.wanted_date = val("c-date");
    if (val("c-notes").trim()) customer.notes = val("c-notes").trim();
    const body = { customer, items };
    /* the code is not part of the bag's signature: whatever happens to it, one bag makes one order */
    const f = FL.family && FL.family.benefit(), m = FL.monthly && FL.monthly.benefit();
    return Object.assign({ client_ref: refFor(JSON.stringify(body)), visitor: FL.visitor() }, body, f ? { family: { token: f.token, items_total: f.items_total, discount: f.discount } } : {}, m && !f ? { monthly: m } : {});
  };

  const busy = on => {
    const b = FL.$("#cart-form button[type=submit]");
    if (!b) return;
    b.disabled = on;
    if (on) { b.dataset.label = b.textContent; b.textContent = FL.u().sending; } else if (b.dataset.label) b.textContent = b.dataset.label;
  };

  /* the server's words on a size it refused (App\Services\SizeLine and SizeStock), or "" */
  const sizeRefusal = r => { const e = (r && r.status === 422 && r.json && r.json.errors) || {}, k = Object.keys(e).find(x => /(^|\.)(size_id|custom_size)(\.|$)/.test(x)); return k ? String([].concat(e[k])[0] || "") : ""; };
  /* the bag is read again against today's sizes, and says what happened above its lines */
  async function sizeRefused(why) {
    try {
      const r = await fetch(window.FLOREA.apiUrl + "/catalog", { cache: "reload" }), c = r.ok ? await r.json() : null;
      if (c && Array.isArray(c.products) && c.products.length) FL.setProducts(c.products);
    } catch { /* what we have stays */ }
    FL.state.note = FL.u().sizeRefused(why);
    FL.renderCart();
    const n = FL.$(".bag-msg"); if (n) n.scrollIntoView({ block: "center" });
  }

  let sending = false;

  /* kind: "wa" | "ig". Resolves when the message has been handed to WhatsApp / the clipboard. */
  FL.submitOrder = async kind => {
    if (sending) return;
    sending = true;
    const wa = kind === "wa", igUrl = FL.igLink();
    /* before any await: the click is still a user gesture */
    let w = null;
    if (wa || igUrl) { try { w = window.open("", "_blank"); } catch { w = null; } }
    busy(true);
    FL.holdTyped(true);
    if (FL.state.note) { FL.state.note = ""; FL.renderCart(); } /* what was said of the last try */
    try {
      let code = null, answer = null;
      const benefit = FL.family ? FL.family.benefit() : null, monthly = !benefit && FL.monthly ? FL.monthly.benefit() : null;
      /* "save my details": a guest who typed a password gets an account first, so this order joins it. Any failure there
         only means the order goes as a guest's (account.js says why); the order itself is never held back */
      const made = FL.accountFromOrder ? await FL.accountFromOrder() : null;
      try {
        const token = FL.account && FL.account() ? FL.account().token : "";
        const r = await FL.api("/orders", FL.orderPayload(), window.FLOREA.orderTimeoutMs || 8000, { token });
        if (r && (r.status === 200 || r.status === 201) && r.json && typeof r.json.code === "string") code = r.json.code;
        answer = r;
      } catch { code = null; }
      if (code) FL.tellOrder(code, answer.json);
      if (made && FL.accountOrderNote) FL.accountOrderNote(made, code);
      const noSize = code ? "" : sizeRefusal(answer);
      if (noSize) {
        if (w) { try { w.close(); } catch { /* nothing to close */ } }
        await sizeRefused(noSize);
        return;
      }
      if (benefit && !code) {
        if (w) { try { w.close(); } catch { /* nothing to close */ } }
        FL.family.refused(answer);
        return;
      }
      if (monthly && !code) {
        if (w) { try { w.close(); } catch { /* nothing to close */ } }
        await FL.monthly.refused(answer);
        return;
      }
      const text = FL.orderText(code ? { code, family: (FL.family && FL.family.told(answer.json, benefit)) || (FL.monthly && FL.monthly.told(answer.json)) || undefined } : { unregistered: true });
      if (wa) {
        const url = FL.waLink(text);
        if (w && !w.closed) w.location.href = url; else window.location.href = url;
        if (code) done(code, answer.json);
        return;
      }
      /* Instagram has no prefilled message: copy the text, then open the profile */
      try {
        await navigator.clipboard.writeText(text);
        FL.showCopyFallback(null);
        FL.toast(FL.u().copied);
        if (w) w.location.href = igUrl;
        if (code) done(code, answer.json);
      } catch {
        if (w) { try { w.close(); } catch { /* nothing to close */ } }
        FL.showCopyFallback(text); /* never say "copied" unless it really was */
      }
    } finally {
      busy(false);
      sending = false;
      FL.holdTyped(false);
    }
  };

  /* registered: empty the bag, remember the code for the "your order is registered" panel */
  function done(code, json) {
    FL.rememberOrder(code);
    FL.state.cart = [];
    FL.state.doneFamily = json && json.family; /* codes for the sister shops, earned with this order */
    if (FL.family) FL.family.used();
    if (FL.monthly) FL.monthly.used(json);
    FL.state.done = code;
    store("fl-ref", "");
    FL.dropTyped();
    FL.save();
    FL.renderCart();
    if (FL.onOrderDone) FL.onOrderDone(code);
  }

  /* ---- «ما كمّلوش» (docs/UNFINISHED-AND-NOTICES.md): once a real mobile or email is typed in the order form or the new-account
     form, the fields named here are kept, so the shop can help whoever stops half way. Never a password, a note, a card, a photo,
     a date or the place on the map. Nothing comes back, and a failure is silent. ---- */
  const FORMS = {
    checkout: { form: "#cart-form", name: "c-name", phone: "c-phone", email: "c-email", governorate: "c-gov" },
    register: { form: "#a-new", name: "a-new-name", phone: "a-new-phone" }
  };
  let next = "", last = "", wait = 0, held = false;
  /* its size in the dashboard's language, whatever the page is in */
  const typedSize = l => { const s = l.size && FL.sizeOf(FL.prodOf(l.id), l.size); return l.cs ? { size: `خاص ${l.cs.l} × ${l.cs.w} سم` } : s ? { size: s.ar } : {}; };
  function typed(stage) {
    const at = FORMS[stage], phone = val(at.phone), email = at.email ? val(at.email).trim() : "", trap = FL.$(`${at.form} [name=website]`);
    const out = { visitor: FL.visitor(), stage };
    if (FL.phoneOk(phone)) out.phone = FL.normPhone(phone);
    if (email && FL.emailOk(email)) out.email = email;
    if (!out.phone && !out.email) return "";
    if (val(at.name).trim()) out.name = val(at.name).trim();
    if (at.governorate && val(at.governorate)) out.governorate = val(at.governorate);
    if (trap && trap.value) out.website = trap.value; /* only a robot sees this field */
    out.items = FL.state.cart.slice(0, 20).map(l => l.kind === "custom"
      ? { type: l.spec.type, qty: 1, colors: (l.spec.colors || []).join("، ") }
      : Object.assign({ id: l.id, qty: l.qty, colors: l.colors || "" }, typedSize(l)));
    return JSON.stringify(out);
  }
  const later = () => { clearTimeout(wait); wait = next && !held ? setTimeout(sendTyped, 1500) : 0; };
  FL.dropTyped = () => { next = ""; later(); };
  /* on while the form itself is being sent, so the two never cross; off again, and what did not go in is kept after all */
  FL.holdTyped = on => { held = on; later(); };
  function sendTyped() {
    clearTimeout(wait); wait = 0;
    const body = next;
    if (held || !body || body === last || (FL.account && FL.account())) return;
    last = body;
    const again = () => { if (last === body) last = ""; }; /* not kept: the next key, or leaving, sends it again */
    try {
      /* keepalive: it still goes out while the page is closing */
      fetch(window.FLOREA.apiUrl + "/unfinished", { method: "POST", body, keepalive: true, headers: { Accept: "application/json", "Content-Type": "application/json" } })
        .then(r => { if (!r.ok && r.status !== 429) again(); }, again);
    } catch { again(); }
  }
  if (document.addEventListener && window.addEventListener) {
    document.addEventListener("input", e => {
      const stage = Object.keys(FORMS).find(k => e.target.closest && e.target.closest(FORMS[k].form));
      if (!stage) return;
      next = typed(stage);
      later();
    });
    document.addEventListener("visibilitychange", () => { if (document.visibilityState === "hidden") sendTyped(); });
    window.addEventListener("pagehide", sendTyped);
  }

  /* ---- the delivery place on Google Maps, optional: the phone's own place, or a link pasted from Google Maps
     (App\Support\MapLink on the server keeps Google's own map addresses only) ---- */
  const MAP_LINK = /https?:\/\/(?:(?:www\.|maps\.)?google\.[a-z.]+\/maps|maps\.google\.|maps\.app\.goo\.gl\/|goo\.gl\/maps)[^\s<>"'\\]*/i;
  let place = "", mapState = ""; /* mapState: "" | "going" | "mapNo" | "mapFail" | "mapBad" */
  FL.orderMap = () => (place.match(MAP_LINK) || [""])[0];
  FL.renderMap = () => {
    const box = FL.$("#c-map"), u = FL.u(), link = FL.orderMap(), esc = FL.esc;
    if (!box) return;
    const at = /[?&]q=(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/.exec(link);
    const label = `<span id="c-map-l">${esc(u.mapL)}</span>`;
    if (link) {
      box.innerHTML = `${label}<div class="map-set">${at ? `<iframe title="${esc(u.mapL)}" loading="lazy" referrerpolicy="no-referrer" src="https://maps.google.com/maps?q=${at[1]},${at[2]}&amp;z=16&amp;hl=${FL.L()}&amp;output=embed"></iframe>` : ""}
        <p><b>${esc(u.mapOk)}</b><a href="${esc(link)}" target="_blank" rel="noopener">${esc(u.mapOpen)}</a><button type="button" id="c-map-x">${esc(u.mapChange)}</button></p></div>`;
      FL.$("#c-map-x").onclick = () => { place = mapState = ""; FL.renderMap(); FL.$("#c-map-go").focus(); };
      return;
    }
    const bad = mapState && mapState !== "going";
    box.innerHTML = `${label}<button class="btn btn-outline" type="button" id="c-map-go"${mapState === "going" ? " disabled" : ""}>${esc(mapState === "going" ? u.mapGoing : u.mapGo)}</button>
      <input id="c-map-in" type="text" inputmode="url" dir="ltr" autocomplete="off" maxlength="2000" aria-labelledby="c-map-l" placeholder="${esc(u.mapPaste)}" value="${esc(place)}">
      ${bad ? `<small class="map-bad" role="alert">${esc(u[mapState])}</small>` : `<small class="muted">${esc(u.mapHint)} <a href="https://www.google.com/maps" target="_blank" rel="noopener">${esc(u.mapName)}</a></small>`}`;
    FL.$("#c-map-go").onclick = locate;
    FL.$("#c-map-in").oninput = e => { place = e.target.value.trim(); if (FL.orderMap()) { mapState = ""; FL.renderMap(); } };
  };
  function locate() {
    const end = s => { mapState = s; FL.renderMap(); };
    if (!navigator.geolocation) return end("mapFail");
    end("going");
    navigator.geolocation.getCurrentPosition(
      p => { place = `https://www.google.com/maps?q=${p.coords.latitude.toFixed(6)},${p.coords.longitude.toFixed(6)}`; end(""); },
      e => end(e.code === 1 ? "mapNo" : "mapFail"),
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
  }
  /* something was typed that is not a Google Maps link: say so before the order goes */
  FL.mapOk = () => {
    if (!place || FL.orderMap()) return true;
    mapState = "mapBad"; FL.renderMap(); FL.$("#c-map-in").focus();
    return false;
  };

  /* ---- frame photo: shrink in the browser (2000px WebP, JPEG where WebP can't be encoded), then POST /api/uploads ---- */
  const MAX_SIDE = 2000;
  function shrink(file) {
    return new Promise((resolve, reject) => {
      const img = new Image(), url = URL.createObjectURL(file);
      img.onload = () => {
        URL.revokeObjectURL(url);
        const k = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement("canvas");
        c.width = Math.max(1, Math.round(img.naturalWidth * k)); c.height = Math.max(1, Math.round(img.naturalHeight * k));
        c.getContext("2d").drawImage(img, 0, 0, c.width, c.height);
        c.toBlob(b => {
          if (b && b.type === "image/webp") return resolve(b);
          c.toBlob(j => j ? resolve(j) : reject(new Error("encode")), "image/jpeg", 0.85);
        }, "image/webp", 0.85);
      };
      img.onerror = () => { URL.revokeObjectURL(url); reject(new Error("decode")); };
      img.src = url;
    });
  }
  /* -> "pending/xxxx.webp" or null (the page then tells the customer to send the photo on WhatsApp) */
  FL.uploadPhoto = async file => {
    try {
      const blob = await shrink(file), fd = new FormData();
      fd.append("photo", blob, blob.type === "image/webp" ? "photo.webp" : "photo.jpg");
      const ctl = new AbortController(), timer = setTimeout(() => ctl.abort(), 30000);
      try {
        const r = await fetch(window.FLOREA.apiUrl + "/uploads", { method: "POST", body: fd, headers: { Accept: "application/json" }, signal: ctl.signal });
        const j = r.status === 201 ? await r.json() : null;
        return j && typeof j.photo === "string" ? j.photo : null;
      } finally { clearTimeout(timer); }
    } catch { return null; }
  };
})();
