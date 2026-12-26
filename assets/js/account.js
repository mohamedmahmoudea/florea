/* Floréa store accounts: sign in or sign up with a mobile and a password, then the favourites and the bag follow the customer
   to any device, and «طلباتي» lists the orders on the account (backend Api\AccountController, Api\AccountOrderController).
   - The token is kept in the browser storage (fl-account) like the rest of the store's state and sent as a bearer header; the password
     is never kept anywhere, and nothing personal goes into an address.
   - Sync: at sign-in the device copy and the account copy are merged (favourites: both; bag: the device's lines plus the account's
     missing ones). After that every change is sent (debounced); a page load takes the account copy unless this device has a change
     the account has not received yet (fl-account-dirty).
   - Guests and an unreachable API change nothing: the bag and ordering work exactly as without accounts, and account problems are
     one short message, never an error page.
   All visible strings live in common.js (UI / EN). FL.initAccount() is called by each page after FL.initSearch(). */
(() => {
  const FL = window.FL;
  FL.accountKnowsMonthly = true; /* common.js starts the monthly code only when this file keeps its state */
  const KEY = "fl-account", DIRTY = "fl-account-dirty";
  const lsDel = k => { try { window.localStorage.removeItem(k); } catch { /* nothing was kept */ } };
  const readJson = (k, fallback) => { try { return JSON.parse(FL.lsGet(k)) || fallback; } catch { return fallback; } };
  const validAcct = a => a && typeof a.token === "string" && a.token.length === 64 && typeof a.phone === "string" && typeof a.name === "string" ? a : null;

  let acct = validAcct(readJson(KEY, null));
  const dirtyList = readJson(DIRTY, []);
  const dirty = new Set(Array.isArray(dirtyList) ? dirtyList.filter(k => k === "favs" || k === "bag") : []);
  let applying = false, timer = 0, pushing = null;
  let orders = null; /* null: not loaded yet | "wait" | "net" | [] */
  let dlg = null, opener = null, tab = "in";

  const saveAcct = () => acct ? FL.lsSet(KEY, JSON.stringify(acct)) : lsDel(KEY);
  const saveDirty = () => dirty.size ? FL.lsSet(DIRTY, JSON.stringify([...dirty])) : lsDel(DIRTY);
  const call = (path, body, method, ms) => FL.api("/account" + path, body, ms || 6000, { method, token: acct ? acct.token : "" });
  const hasProducts = () => !!(FL.catalog && FL.catalog.products && FL.catalog.products.length); /* track.html may run on a bare catalog */

  FL.account = () => acct;
  FL.accountMe = () => acct ? { name: acct.name, phone: acct.phone } : null;

  /* ---------- what is kept in step ---------- */
  const bagNow = () => FL.state.cart.slice(0, 30).map(l => l.kind === "custom"
    ? { kind: "custom", qty: Math.min(l.qty, 20), spec: { type: l.spec.type, colors: l.spec.colors || [], occ: l.spec.occ || "", card: l.spec.card || "" } }
    : Object.assign({ id: l.id, qty: Math.min(l.qty, 20), colors: l.colors || "", card: l.card || "" }, l.photo ? { photo: l.photo } : {}, l.photoLater ? { photoLater: true } : {}, l.size ? { size: l.size } : {}, l.cs ? { cs: l.cs } : {}));
  const lineKey = l => JSON.stringify(l.kind === "custom"
    ? ["c", l.spec.type, l.spec.colors || [], l.spec.occ || "", l.spec.card || ""]
    : ["p", l.id, l.colors || "", l.card || "", l.photo || "", !!l.photoLater, l.size || 0, l.cs ? [l.cs.l, l.cs.w, l.cs.color || "", l.cs.notes || ""] : 0]);
  const copy = l => JSON.parse(JSON.stringify(l));

  const mark = kind => {
    if (!acct || applying || (kind === "bag" && !hasProducts())) return;
    dirty.add(kind); saveDirty();
    clearTimeout(timer); timer = setTimeout(push, 800);
  };
  FL.onCartSave = () => mark("bag");
  FL.onFavsSave = () => mark("favs");

  /* sends what changed; offline leaves it marked for the next change or the next page */
  function push() {
    clearTimeout(timer);
    if (pushing) return pushing.then(() => dirty.size ? push() : undefined);
    pushing = (async () => {
      for (const kind of [...dirty]) {
        if (!acct) return;
        if (kind === "bag" && !hasProducts()) continue;
        try {
          const r = kind === "favs"
            ? await call("/favourites", { favourites: [...FL.favs].slice(0, 300) }, "PUT")
            : await call("/bag", { bag: bagNow() }, "PUT");
          if (r.status === 401) { gone(); return; }
          if (r.status === 200 || r.status === 422) dirty.delete(kind); /* 422: this copy can't be kept; the device copy still works */
        } catch { return; }
      }
      saveDirty();
    })().finally(() => { pushing = null; });
    return pushing;
  }

  /* merge: at sign-in. Otherwise the account copy replaces the device copy, unless the device has unsent changes */
  function apply(server, merge) {
    const sFavs = Array.isArray(server.favourites) ? server.favourites : [], sBag = Array.isArray(server.bag) ? server.bag : [];
    const bagToo = hasProducts();
    applying = true;
    try {
      if (merge) {
        FL.setFavs([...new Set([...FL.favs, ...sFavs])]);
        if (bagToo) {
          const have = new Set(FL.state.cart.map(lineKey));
          sBag.forEach(l => { const k = lineKey(l); if (!have.has(k)) { FL.state.cart.push(copy(l)); have.add(k); } });
        }
      } else {
        if (!dirty.has("favs")) FL.setFavs(sFavs);
        if (bagToo && !dirty.has("bag")) FL.state.cart = sBag.map(copy);
      }
      if (bagToo) { FL.sanitizeCart(); FL.save(); FL.renderCart(); }
    } finally { applying = false; }
    if (merge) { dirty.add("favs"); if (bagToo) dirty.add("bag"); saveDirty(); }
    if (dirty.size) push();
  }

  /* ---------- the monthly code (monthly.js): what the server says of this account. undefined: not told yet, null: nothing to show ---------- */
  const setMonthly = m => { FL.monthlyState = m || null; if (FL.monthly) { FL.monthly.changed(); renderDialog(false, true); } };
  /* asked again after an order, or when the server refused the code */
  FL.monthlyRefresh = async () => {
    if (!acct || !(FL.catalog && FL.catalog.settings.monthly)) return;
    try {
      const r = await call("/monthly");
      if (r.status === 401) return gone();
      if (r.status === 200 && r.json) setMonthly(r.json.monthly);
    } catch { /* what is known stays */ }
  };
  /* {email} and/or {reminder} -> "ok" | "invalid" | "net", or nothing when the account is no longer signed in */
  FL.monthlyReminder = async change => {
    try {
      const r = await call("/reminder", change, "PUT");
      if (r.status === 401) { gone(); return undefined; }
      if (r.status !== 200 || !r.json) return r.status === 422 ? "invalid" : "net";
      FL.monthlyState = r.json.monthly || null;
      return "ok";
    } catch { return "net"; }
  };

  /* from order.js; an older cached copy of it must never stop a sign-in */
  const visitorKey = () => FL.visitor ? FL.visitor() : undefined;
  const holdTyped = on => { if (FL.holdTyped) FL.holdTyped(on); };
  const dropTyped = () => { if (FL.dropTyped) FL.dropTyped(); };

  function signIn(j) {
    acct = { token: j.token, name: j.customer.name, first: j.customer.first_name || j.customer.name, phone: j.customer.phone };
    saveAcct();
    FL.monthlyState = j.monthly || null;
    apply(j, true);
    dropTyped(); /* known by now, nothing more to keep */
    claimDevice();
    sync();
    if (FL.monthly) FL.monthly.changed();
  }

  /* the token stopped working (signed out elsewhere, password reset by the shop): back to a guest, the device copy stays */
  function gone() {
    dropTyped();
    acct = null; saveAcct(); dirty.clear(); saveDirty(); orders = null;
    sync();
    setMonthly(null);
    FL.toast(FL.u().aGone);
  }

  async function signOut() {
    if (dirty.size) await push();
    const keep = dirty.size > 0; /* not saved in the account: leave this device's copy alone rather than lose it */
    const token = acct.token;
    dropTyped(); /* typed while signed in: not a guest's to keep */
    FL.api("/account/logout", {}, 4000, { token }).catch(() => { /* the token lapses by itself */ });
    const me = acct;
    acct = null; saveAcct(); dirty.clear(); saveDirty(); orders = null;
    if (!keep) {
      applying = true;
      try { FL.setFavs([]); FL.state.cart = []; FL.save(); FL.renderCart(); } finally { applying = false; }
    }
    [["#c-name", me.name], ["#c-phone", me.phone]].forEach(([s, v]) => { const el = FL.$(s); if (el && FL.normPhone(el.value.trim()) === FL.normPhone(v)) el.value = ""; });
    const mail = FL.$("#c-email");
    if (mail) mail.value = ""; /* it came with her details */
    tab = "in";
    sync();
    setMonthly(null);
    if (dlg && dlg.open) FL.$("#a-in-phone", dlg).focus();
    FL.toast(FL.u().aOutDone);
  }

  /* ---------- «طلباتي» ---------- */
  async function loadOrders() {
    if (!acct) return;
    orders = "wait"; renderDialog(true);
    try {
      const r = await call("/orders");
      if (r.status === 401) return gone();
      orders = r.status === 200 && r.json && Array.isArray(r.json.orders) ? r.json.orders : "net";
    } catch { orders = "net"; }
    renderDialog(true);
  }
  /* orders sent from this device before signing in join the account when they carry its mobile (the server checks) */
  async function claimDevice() {
    const codes = FL.myOrders().map(o => o.code).slice(0, 10);
    if (!codes.length) return loadOrders();
    try {
      const r = await call("/orders/claim", { codes }, "POST");
      if (r.status === 200 && r.json && Array.isArray(r.json.orders)) { orders = r.json.orders; renderDialog(true); return; }
    } catch { /* fall through */ }
    loadOrders();
  }
  FL.onOrderDone = () => { if (acct) setTimeout(() => { loadOrders(); FL.monthlyRefresh(); }, 400); };

  /* ---------- the order form: "save my details and create an account" ---------- */
  FL.accountFromOrder = async () => {
    const pass = FL.$("#c-pass");
    if (acct || !pass || !pass.value) return null;
    const password = pass.value;
    pass.value = "";
    try {
      const r = await call("/register", { name: FL.$("#c-name").value.trim(), phone: FL.normPhone(FL.$("#c-phone").value), password, visitor: visitorKey() }, undefined, 5000);
      if (r.status === 201 && r.json && r.json.token) { signIn(r.json); return "made"; }
      return r.status === 422 && r.json && r.json.error === "phone_taken" ? "taken" : "failed";
    } catch { return "failed"; }
  };
  FL.accountOrderNote = made => setTimeout(() => FL.toast(FL.u()[made === "made" ? "aOrderMade" : made === "taken" ? "aOrderTaken" : "aOrderNoAcct"]), 900);

  /* favourites dialog (search.js): a guest with favourites is offered an account */
  FL.accountNudge = () => acct || !FL.favProducts().length ? "" : `<div class="s-nudge"><p>${FL.esc(FL.u().aNudge)}</p>
    <div class="s-nudge-acts"><button class="btn btn-dark" type="button" data-acct-open="new">${FL.esc(FL.u().aNudgeGo)}</button><button class="btn-text" type="button" data-acct-open="in">${FL.esc(FL.u().aNudgeIn)}</button></div></div>`;

  /* ---------- a show / hide button on every password field: a mistyped password is seen before it is sent ---------- */
  const EYE = '<svg class="eye" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-off" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/></svg>';
  const eyeLabel = b => b.setAttribute("aria-label", FL.u()[b.getAttribute("aria-pressed") === "true" ? "aPassHide" : "aPassShow"]);
  function passEyes(root) {
    FL.$$("input[type=password]", root).filter(el => !el.closest(".pw")).forEach(el => {
      const wrap = document.createElement("span"), b = document.createElement("button"), label = el.closest("label").querySelector("span");
      label.id = el.id + "-l"; el.setAttribute("aria-labelledby", label.id); /* the button sits inside the label: keep it out of the field's name */
      wrap.className = "pw"; wrap.dir = "ltr"; el.setAttribute("autocapitalize", "none"); el.spellcheck = false;
      b.type = "button"; b.innerHTML = EYE; b.setAttribute("aria-pressed", "false"); b.setAttribute("aria-controls", el.id);
      b.addEventListener("click", () => {
        const on = el.type === "password";
        el.type = on ? "text" : "password"; b.setAttribute("aria-pressed", String(on)); eyeLabel(b);
      });
      el.before(wrap); wrap.append(el, b);
    });
    FL.$$(".pw button", root).forEach(eyeLabel);
  }

  /* ---------- header, drawer and form in step with the account ---------- */
  function sync() {
    const u = FL.u(), $ = FL.$, b = $("#acct-btn");
    if (b) {
      const base = FL.L() === "ar" ? FL.AR.aria_account : FL.EN.account;
      b.classList.toggle("is-in", !!acct);
      if (base) b.setAttribute("aria-label", acct ? u.aBtnIn(acct.first) : base);
    }
    FL.$$(".drawer-acct").forEach(d => d.classList.toggle("is-in", !!acct));
    const f = $("#c-pass-f"), note = $("#c-acct-note");
    if (f) { f.hidden = !!acct; passEyes(f); }
    if ($("#c-kept")) $("#c-kept").hidden = !!acct; /* nothing is kept early for someone signed in */
    if (note) { note.hidden = !acct; note.textContent = acct ? u.aOrderAcct(acct.first) : ""; }
    if (acct) [["#c-name", acct.name], ["#c-phone", acct.phone]].forEach(([s, v]) => { const el = $(s); if (el && !el.value) el.value = v; });
    if (FL.syncFavs && !FL.syncingAccount) { FL.syncingAccount = true; try { FL.syncFavs(); } finally { FL.syncingAccount = false; } } /* the favourites dialog's nudge */
    renderDialog(false);
  }
  FL.syncAccount = () => sync();

  /* ---------- the dialog (same component as search and favourites) ---------- */
  const fieldHTML = (id, label, attrs, hint) => `<label class="field"><span>${FL.esc(label)}</span><input id="${id}" ${attrs}${hint ? ` aria-describedby="${id}-h"` : ""}>${hint ? `<small class="muted" id="${id}-h">${FL.esc(hint)}</small>` : ""}</label>`;
  const fmtDay = iso => { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || ""), d = m && new Date(+m[1], +m[2] - 1, +m[3]); return d && !isNaN(d) ? d.toLocaleDateString(FL.L() === "ar" ? "ar-EG" : "en-GB", { day: "numeric", month: "long" }) : ""; };

  function guestHTML() {
    const u = FL.u(), esc = FL.esc, isIn = tab === "in", mail = FL.monthly && FL.monthly.signUp();
    return `<p class="a-lead muted">${esc(u.aLead)}</p>
      <div class="a-tabs" role="tablist" aria-label="${esc(u.aTabs)}">
        <button type="button" role="tab" id="a-tab-in" aria-controls="a-in" aria-selected="${isIn}" tabindex="${isIn ? 0 : -1}">${esc(u.aIn)}</button>
        <button type="button" role="tab" id="a-tab-new" aria-controls="a-new" aria-selected="${!isIn}" tabindex="${isIn ? -1 : 0}">${esc(u.aNew)}</button>
      </div>
      <form class="a-form" id="a-in" role="tabpanel" aria-labelledby="a-tab-in" novalidate${isIn ? "" : " hidden"}>
        ${fieldHTML("a-in-phone", u.aPhone, 'type="tel" inputmode="tel" autocomplete="username" dir="ltr" required')}
        ${fieldHTML("a-in-pass", u.aPass, 'type="password" autocomplete="current-password" required')}
        <p class="a-msg" id="a-in-msg" role="alert"></p>
        <button class="btn btn-dark wide" type="submit">${esc(u.aGo)}</button>
        <a class="a-forgot" href="${esc(FL.waLink(u.aForgotWa))}" target="_blank" rel="noopener">${esc(u.aForgot)}</a>
      </form>
      <form class="a-form" id="a-new" role="tabpanel" aria-labelledby="a-tab-new" novalidate${isIn ? " hidden" : ""}>
        ${fieldHTML("a-new-name", u.aName, 'autocomplete="name" maxlength="80" required')}
        ${fieldHTML("a-new-phone", u.aPhone, 'type="tel" inputmode="tel" autocomplete="username" dir="ltr" required')}
        <p class="kept-note">${esc(u.kept)} <a href="${FL.L() === "en" ? "en/" : ""}privacy/" target="_blank" rel="noopener">${esc(u.keptGo)}</a></p>
        <label class="hp" aria-hidden="true">website<input name="website" tabindex="-1" autocomplete="off"></label>
        ${mail ? fieldHTML("a-new-email", mail.label, 'type="email" inputmode="email" autocomplete="email" dir="ltr" maxlength="190"', mail.hint) : ""}
        ${fieldHTML("a-new-pass", u.aPass, 'type="password" autocomplete="new-password" minlength="8" maxlength="72" required', u.aPassHint)}
        <p class="a-msg" id="a-new-msg" role="alert"></p>
        <button class="btn btn-dark wide" type="submit">${esc(u.aCreate)}</button>
      </form>`;
  }

  function ordersHTML() {
    const u = FL.u(), esc = FL.esc, ar = FL.L() === "ar";
    if (orders === null || orders === "wait") return `<p class="muted">${esc(u.aOrdersWait)}</p>`;
    if (orders === "net") return `<p class="muted">${esc(u.aOrdersNet)}</p>`;
    if (!orders.length) return `<p class="muted">${esc(u.aNoOrders)}</p>`;
    return `<ul class="a-orders">${orders.map((o, i) => {
      const names = o.items.map(it => (ar ? it.name : it.name_en || it.name) + (it.size ? ` (${ar ? it.size.ar : it.size.en || it.size.ar})` : "") + (it.qty > 1 ? ` × ${FL.num(it.qty)}` : ""));
      const what = names.slice(0, 2).join(ar ? "، " : ", ") + (names.length > 2 ? (ar ? "، …" : ", …") : "");
      return `<li class="a-order"><div class="a-order-top"><b><bdi dir="ltr">${esc(o.code)}</bdi></b><span class="chip chip-${esc(o.status)}">${esc(u.aSt[o.status] || o.status_label)}</span></div>
        <small class="muted">${esc(what)}${o.placed_at ? ` · ${esc(u.aPlaced(fmtDay(o.placed_at)))}` : ""}</small>
        <a class="a-track" href="track.html?code=${encodeURIComponent(o.code)}" data-a-track="${i}">${esc(u.aTrack)}<span class="sr"> ${esc(o.code)}</span></a></li>`;
    }).join("")}</ul>`;
  }

  function memberHTML() {
    const u = FL.u(), esc = FL.esc, nFav = FL.favProducts().length, nBag = FL.state.cart.reduce((a, l) => a + l.qty, 0);
    return `<p class="a-hello" id="a-hello" tabindex="-1">${esc(u.aHello(acct.first))}</p><p class="muted a-phone"><bdi dir="ltr">${esc(acct.phone)}</bdi></p>
      <div class="a-quick">
        <button type="button" class="a-chip" data-a-favs>${esc(u.aFavs)} <b>${FL.num(nFav)}</b></button>
        <button type="button" class="a-chip" data-a-bag>${esc(u.aBag)} <b>${FL.num(nBag)}</b></button>
      </div>
      ${FL.monthly ? FL.monthly.section() : ""}
      <h3 class="a-h">${esc(u.aOrders)}</h3>
      <div id="a-orders" aria-live="polite">${ordersHTML()}</div>
      <details class="a-more" id="a-old"><summary>${esc(u.aOld)}</summary>
        <form class="a-form a-inline" id="a-claim" novalidate>
          ${fieldHTML("a-claim-code", u.aOldCode, 'autocomplete="off" dir="ltr" maxlength="20" placeholder="FL-0000" required', u.aOldHint)}
          <button class="btn btn-outline" type="submit">${esc(u.aOldGo)}</button>
          <p class="a-msg" id="a-claim-msg" role="status"></p>
        </form></details>
      <details class="a-more" id="a-pw"><summary>${esc(u.aPassChange)}</summary>
        <form class="a-form" id="a-pass" novalidate>
          ${fieldHTML("a-pass-cur", u.aPassCur, 'type="password" autocomplete="current-password" required')}
          ${fieldHTML("a-pass-new", u.aPassNew, 'type="password" autocomplete="new-password" minlength="8" maxlength="72" required', u.aPassHint)}
          <p class="a-msg" id="a-pass-msg" role="alert"></p>
          <button class="btn btn-outline wide" type="submit">${esc(u.aPassSave)}</button>
        </form></details>
      <button class="btn btn-outline wide a-out" type="button" id="a-out">${esc(u.aOut)}</button>`;
  }

  /* ordersOnly: redraw just the list (keeps focus and half-typed forms in the rest of the dialog). monthlyOnly: just «خصوماتي ومكافآتي» */
  function renderDialog(ordersOnly, monthlyOnly) {
    if (!dlg) return;
    if (monthlyOnly && acct && FL.$("#a-monthly", dlg)) { FL.monthly.account(dlg); return; }
    const u = FL.u();
    FL.$("#a-title", dlg).textContent = u.aTitle;
    FL.$("#a-close", dlg).setAttribute("aria-label", u.close);
    const box = FL.$("#a-orders", dlg);
    if (ordersOnly && box && acct) { box.innerHTML = ordersHTML(); return; }
    const body = FL.$("#a-body", dlg), focusId = document.activeElement && dlg.contains(document.activeElement) ? document.activeElement.id : "";
    const opened = [...body.querySelectorAll("details[open]")].map(d => d.id);
    body.innerHTML = acct ? memberHTML() : guestHTML();
    if (FL.monthly) FL.monthly.account(body);
    passEyes(body);
    opened.forEach(id => { const d = FL.$("#" + id, body); if (d) d.open = true; });
    if (focusId && FL.$("#" + focusId, dlg)) FL.$("#" + focusId, dlg).focus();
  }

  const say = (id, text, bad) => { const p = FL.$("#" + id, dlg); if (p) { p.textContent = text || ""; p.classList.toggle("bad", !!bad); } };
  const flag = (el, bad) => { el.closest(".field").classList.toggle("invalid", bad); if (bad) el.setAttribute("aria-invalid", "true"); else el.removeAttribute("aria-invalid"); };
  const busy = (form, on) => { const b = FL.$("button[type=submit]", form); b.disabled = on; if (on) { b.dataset.label = b.textContent; b.textContent = FL.u().aWait; } else if (b.dataset.label) b.textContent = b.dataset.label; };
  const errText = (r, fallback) => { const u = FL.u(); return r.status === 429 ? u.aMany : r.status === 422 ? fallback : u.aNet; };

  async function submitIn(form) {
    const u = FL.u(), phone = FL.$("#a-in-phone", dlg), pass = FL.$("#a-in-pass", dlg);
    [phone, pass].forEach(el => flag(el, false));
    if (!phone.value.trim() || !pass.value) { const el = phone.value.trim() ? pass : phone; flag(el, true); say("a-in-msg", u.aFillIn, true); return el.focus(); }
    if (!FL.phoneOk(phone.value)) { flag(phone, true); say("a-in-msg", u.phone, true); return phone.focus(); }
    say("a-in-msg", ""); busy(form, true); holdTyped(true);
    let r;
    try { r = await call("/login", { phone: FL.normPhone(phone.value), password: pass.value, visitor: visitorKey() }); } catch { r = { status: 0 }; }
    busy(form, false); holdTyped(false);
    if (r.status === 200 && r.json && r.json.token) return welcome(r.json);
    pass.value = "";
    say("a-in-msg", errText(r, u.aBad), true);
    pass.focus();
  }

  async function submitNew(form) {
    const u = FL.u(), name = FL.$("#a-new-name", dlg), phone = FL.$("#a-new-phone", dlg), pass = FL.$("#a-new-pass", dlg);
    const mail = FL.$("#a-new-email", dlg), email = mail ? mail.value.trim() : ""; /* only while the monthly code is on */
    [name, phone, pass, ...(mail ? [mail] : [])].forEach(el => flag(el, false));
    const bad = name.value.trim().length < 2 ? [name, u.aFillName] : !FL.phoneOk(phone.value) ? [phone, u.phone] : email && !FL.emailOk(email) ? [mail, u.email] : pass.value.length < 8 ? [pass, u.aShort] : null;
    if (bad) { flag(bad[0], true); say("a-new-msg", bad[1], true); return bad[0].focus(); }
    say("a-new-msg", ""); busy(form, true); holdTyped(true);
    let r;
    try { r = await call("/register", { name: name.value.trim(), phone: FL.normPhone(phone.value), password: pass.value, visitor: visitorKey(), ...(email ? { email } : {}) }); } catch { r = { status: 0 }; }
    busy(form, false); holdTyped(false);
    if (r.status === 201 && r.json && r.json.token) return welcome(r.json);
    const j = r.json || {}, fields = Array.isArray(j.fields) ? j.fields : [];
    const msg = j.error === "phone_taken" ? u.aTaken : fields.includes("phone") ? u.phone : fields.includes("password") ? u.aShort : fields.includes("name") ? u.aFillName : fields.includes("email") ? u.email : u.aNet;
    if (j.error === "phone_taken" || fields.includes("phone")) flag(phone, true);
    if (mail && fields.includes("email")) flag(mail, true);
    say("a-new-msg", errText(r, msg), true);
  }

  function welcome(j) {
    signIn(j);
    FL.toast(FL.u().aWelcome(acct.first));
    const h = FL.$("#a-hello", dlg); if (h) h.focus();
  }

  async function submitClaim(form) {
    const u = FL.u(), code = FL.$("#a-claim-code", dlg), v = code.value.trim().toUpperCase();
    flag(code, false);
    if (!/^FL-?\d{1,8}$/.test(v)) { flag(code, true); say("a-claim-msg", u.aOldNo, true); return code.focus(); }
    busy(form, true);
    let r;
    try { r = await call("/orders/claim", { codes: [v.replace(/^FL-?/, "FL-")] }, "POST"); } catch { r = { status: 0 }; }
    busy(form, false);
    if (r.status === 401) return gone();
    if (r.status === 200 && r.json) {
      orders = Array.isArray(r.json.orders) ? r.json.orders : orders;
      renderDialog(true);
      if (r.json.claimed) { code.value = ""; say("a-claim-msg", u.aOldOk); } else { flag(code, true); say("a-claim-msg", u.aOldNo, true); }
      return;
    }
    say("a-claim-msg", r.status === 429 ? u.aMany : u.aOrdersNet, true);
  }

  async function submitPass(form) {
    const u = FL.u(), cur = FL.$("#a-pass-cur", dlg), next = FL.$("#a-pass-new", dlg);
    [cur, next].forEach(el => flag(el, false));
    if (!cur.value) { flag(cur, true); say("a-pass-msg", u.aPassBadCur, true); return cur.focus(); }
    if (next.value.length < 8) { flag(next, true); say("a-pass-msg", u.aShort, true); return next.focus(); }
    busy(form, true);
    let r;
    try { r = await call("/password", { current: cur.value, password: next.value }, "POST"); } catch { r = { status: 0 }; }
    busy(form, false);
    cur.value = ""; next.value = "";
    if (r.status === 401) return gone();
    if (r.status === 200) { say("a-pass-msg", u.aPassOk); return; }
    const j = r.json || {};
    say("a-pass-msg", errText(r, j.error === "bad_password" ? u.aPassBadCur : u.aShort), true);
  }

  function setTab(t, focus) {
    tab = t;
    const isIn = t === "in";
    [["a-tab-in", "a-in", isIn], ["a-tab-new", "a-new", !isIn]].forEach(([b, p, on]) => {
      const btn = FL.$("#" + b, dlg); btn.setAttribute("aria-selected", on); btn.tabIndex = on ? 0 : -1;
      FL.$("#" + p, dlg).hidden = !on;
    });
    if (focus) FL.$(isIn ? "#a-tab-in" : "#a-tab-new", dlg).focus();
  }

  function build() {
    dlg = document.createElement("dialog");
    dlg.className = "sdlg adlg"; dlg.id = "acct-dialog"; dlg.setAttribute("aria-labelledby", "a-title");
    dlg.innerHTML = `<div class="sdlg-head"><h2 id="a-title"></h2><button class="icon-btn" type="button" id="a-close"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>
      <div class="a-body" id="a-body"></div>`;
    document.body.appendChild(dlg);
    FL.$("#a-close", dlg).onclick = () => dlg.close();
    dlg.addEventListener("close", () => { if (opener && opener.isConnected) opener.focus({ preventScroll: true }); opener = null; });
    dlg.addEventListener("click", e => {
      if (e.target === dlg) return dlg.close();
      const t = e.target.closest("[role=tab]");
      if (t) return setTab(t.id === "a-tab-in" ? "in" : "new", false);
      if (e.target.closest("[data-a-favs]")) { dlg.close(); const f = FL.$("#fav-btn"); if (f) f.click(); return; }
      if (e.target.closest("[data-a-bag]")) { dlg.close(); FL.openCart(); return; }
      if (e.target.closest("#a-out")) { signOut(); return; }
      const tr = e.target.closest("[data-a-track]");
      if (tr && Array.isArray(orders)) {
        /* track.html opens a known order by itself: hand it this order's code and mobile through the device's order list */
        const o = orders[tr.dataset.aTrack];
        FL.lsSet("fl-orders", JSON.stringify([{ code: o.code, phone: o.phone }, ...FL.myOrders().filter(x => x.code !== o.code)].slice(0, 5)));
      }
    });
    dlg.addEventListener("keydown", e => {
      const t = e.target.closest && e.target.closest("[role=tab]");
      if (!t || !["ArrowLeft", "ArrowRight", "Home", "End"].includes(e.key)) return;
      e.preventDefault();
      setTab(e.key === "Home" ? "in" : e.key === "End" ? "new" : tab === "in" ? "new" : "in", true);
    });
    dlg.addEventListener("submit", e => {
      e.preventDefault();
      const f = e.target;
      ({ "a-in": submitIn, "a-new": submitNew, "a-claim": submitClaim, "a-pass": submitPass })[f.id]?.(f);
    });
    dlg.addEventListener("input", e => { if (e.target.matches(".field input")) flag(e.target, false); });
  }

  function open(which, btn) {
    if (!dlg) build();
    opener = btn || document.activeElement;
    if (which === "in" || which === "new") tab = which;
    renderDialog(false);
    if (!dlg.open) dlg.showModal();
    if (acct) { FL.$("#a-hello", dlg).focus(); if (orders === null || orders === "net") loadOrders(); }
    else FL.$(tab === "in" ? "#a-in-phone" : "#a-new-name", dlg).focus();
  }

  function initAccount() {
    const b = FL.$("#acct-btn");
    if (b) b.onclick = e => open("", e.currentTarget);
    document.addEventListener("click", e => {
      const t = e.target.closest("[data-acct-open]");
      if (!t) return;
      e.preventDefault();
      const other = t.closest("dialog[open]");
      if (other && other !== dlg) other.close(); /* the favourites dialog hands over to this one; focus goes back to its opener */
      const nav = t.closest("#drawer-nav");
      if (nav) { nav.classList.remove("open"); FL.$("#menu-btn").setAttribute("aria-expanded", false); }
      open(t.dataset.acctOpen, nav ? FL.$("#menu-btn") : other ? null : t);
    });
    sync();
    /* another device may have changed the favourites or the bag: take the account copy (or send this device's unsent change) */
    if (acct) call("/me").then(r => {
      if (r.status === 401) return gone();
      if (r.status !== 200 || !r.json || !r.json.customer) { setMonthly(null); return; }
      acct.name = r.json.customer.name; acct.first = r.json.customer.first_name || acct.name; saveAcct();
      FL.monthlyState = r.json.monthly || null;
      apply(r.json, false);
      sync();
      if (FL.monthly) FL.monthly.changed();
    }).catch(() => { setMonthly(null); /* offline: the device copy is used as it is */ });
  }
  FL.initAccount = initAccount;
})();
