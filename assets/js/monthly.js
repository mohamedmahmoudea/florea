/* «كود الخصم الشهري» (docs/MONTHLY-CODE.md): the window when the store opens, the switch in the bag, and «خصوماتي ومكافآتي» in the account.
   Loaded by common.js after the page itself, and only while the dashboard has it on (catalog settings.monthly, which comes from the live
   API alone). What an account has left comes with it from the server (FL.monthlyState, kept by account.js). The numbers here are for
   showing: the server works the discount out again with the order, and refuses the order when they are not the same (order.js). */
(() => {
  const FL = window.FL, { $, $$, esc, L, num, money, moneyText, lsGet, lsSet, toast } = FL;
  const MEMORY = "fl-monthly", USE = "fl-monthly-use", DAY = 864e5, OPEN_AFTER = 2500, TRY_AGAIN = 4000;
  const T = {
    ar: {
      title: "كل شهر هدية صغيرة من فلوريا", join: a => `سجّل وخد خصم ${a} كل شهر`, joinText: "حساب واحد، وكود جديد بيستناك أول كل شهر. بيتخصم من قيمة المنتجات، مرة في الشهر.", go: "سجّل دلوقتي", have: "عندي حساب", later: "بعدين",
      yours: m => `خصم شهر ${m} لسه مستنيك`, off: a => `خصم ${a} على طلبك`, until: d => `لحد ${d}`, copy: "انسخ الكود", copied: "الكود اتنسخ", shop: "اتسوّق دلوقتي", where: "هتلاقيه في الشنطة، وتفعّله بضغطة واحدة.",
      left: n => n === 0 ? "النهارده آخر يوم" : n === 1 ? "باقي يوم واحد" : n === 2 ? "باقي يومين" : `باقي ${num(n)} ${n <= 10 ? "أيام" : "يوم"}`, min: a => `على الطلبات من ${a}`,
      turnOn: "تفعيل كود الخصم الشهري", save: (a, m) => `وفّر ${a} بخصم شهر ${m}`, short: a => `باقي ${a} في الشنطة وتقدر تفعّله`, spent: (m, n) => `استخدمت خصم شهر ${m}. الكود الجديد أول ${n}.`, guest: "اشترك وخد كود خصم كل شهر", guestIn: "عندي حساب",
      items: "قيمة المنتجات", line: m => `خصم شهر ${m}`, thanks: (a, m) => `اتخصم ${a}: خصم شهر ${m}`,
      askTitle: "كود واحد لكل طلب", askTake: "ينفع كود خصم واحد بس لكل طلب. تحب تبدّل الكود اللي في الشنطة بالخصم الشهري؟", askGive: "ينفع كود خصم واحد بس لكل طلب. تحب تبدّل الخصم الشهري بالكود التاني؟", takeMonth: "أيوه، الخصم الشهري", takeOther: "أيوه، الكود التاني", keepIt: "لأ، سيبه زي ما هو",
      refused: "الخصم الشهري مش متاح للطلب ده، وماتبعتش حاجة. الإجمالي دلوقتي من غيره. راجعه وابعت الطلب تاني.", changed: "الخصم أو السعر اتغيّر وإنت بتطلب. راجع الإجمالي الجديد وابعت الطلب تاني.",
      netEnd: "ماقدرناش نسجّل الطلب بالخصم دلوقتي، وماتبعتش حاجة. دوس «ابعت» تاني، أو اقفل الخصم واطلب بالسعر العادي.", signIn: "الكود ده لأصحاب الحسابات. ادخل حسابك أو سجّل وهيتفعّل.",
      acct: "خصوماتي ومكافآتي", ok: "متاح ليك", done: "استخدمته", closed: "مفيش خصم الشهر ده. الكود الجديد أول الشهر الجاي.", inOrder: c => `في الطلب ${c}`, next: n => `الكود الجديد أول ${n}.`, ready: "كود الشهر", history: "اللي استخدمته قبل كده", saved: a => `وفّرت لحد دلوقتي ${a}`,
      mailL: "إيميلك للتذكير (اختياري)", mailHint: "هنفكّرك بالكود قبل ما الشهر يخلص، ومش هنستخدمه في حاجة تانية.", mailLast: "ده الإيميل اللي كتبته في آخر طلب. دوس «احفظ» لو عايز التذكير عليه.", mailSave: "احفظ", mailOk: "الإيميل اتحفظ", mailGone: "الإيميل اتشال", mailBad: "الإيميل ده مش مظبوط. راجعه.", mailNet: "ماقدرناش نحفظ دلوقتي. جرّب كمان شوية.",
      remind: "ابعتولي تذكير بالكود على الإيميل", remindOn: "التذكير شغّال", remindOff: "التذكير مقفول، وخصمك زي ما هو", newMail: "الإيميل (اختياري)", newMailHint: "علشان نفكّرك بكود الخصم قبل ما الشهر يخلص."
    },
    en: {
      title: "A small gift from Floréa, every month", join: a => `Sign up and get ${a} off every month`, joinText: "One account, and a new code waiting on the first of each month. It comes off the products, once a month.", go: "Sign up now", have: "I have an account", later: "Maybe later",
      yours: m => `Your ${m} discount is still waiting`, off: a => `${a} off your order`, until: d => `Until ${d}`, copy: "Copy the code", copied: "Code copied", shop: "Shop now", where: "You'll find it in your bag: one tap turns it on.",
      left: n => n === 0 ? "Today is the last day" : n === 1 ? "1 day left" : `${num(n)} days left`, min: a => `On orders from ${a}`,
      turnOn: "Use my monthly discount code", save: (a, m) => `Save ${a} with your ${m} discount`, short: a => `Add ${a} more to your bag to use it`, spent: (m, n) => `You've used your ${m} discount. The new code comes on the first of ${n}.`, guest: "Sign up for a discount code every month", guestIn: "I have an account",
      items: "Products", line: m => `${m} discount`, thanks: (a, m) => `${a} off: your ${m} discount`,
      askTitle: "One code per order", askTake: "Only one discount code can be used on an order. Replace the code in your bag with your monthly discount?", askGive: "Only one discount code can be used on an order. Replace your monthly discount with the other code?", takeMonth: "Yes, my monthly discount", takeOther: "Yes, the other code", keepIt: "No, leave it as it is",
      refused: "The monthly discount isn't available for this order, and nothing was sent. The total is now without it. Please check it and send the order again.", changed: "The discount or the price changed while you were ordering. Please check the new total and send the order again.",
      netEnd: "We couldn't register the order with the discount, and nothing was sent. Press send again, or turn the discount off and order at the usual price.", signIn: "This code is for account holders. Sign in or sign up to use it.",
      acct: "My discounts and rewards", ok: "Yours to use", done: "Used", closed: "No discount this month. The new code comes on the first of next month.", inOrder: c => `On order ${c}`, next: n => `The new code comes on the first of ${n}.`, ready: "This month's code", history: "What you've used so far", saved: a => `You've saved ${a} so far`,
      mailL: "Your email for the reminder (optional)", mailHint: "We'll remind you before the month ends, and use it for nothing else.", mailLast: "This is the email from your last order. Press “Save” if you'd like the reminder there.", mailSave: "Save", mailOk: "Email saved", mailGone: "Email removed", mailBad: "That email doesn't look right. Please check it.", mailNet: "We couldn't save it right now. Please try again in a little while.",
      remind: "Email me a reminder of the code", remindOn: "Reminder on", remindOff: "Reminder off. Your discount is unchanged", newMail: "Email (optional)", newMailHint: "So we can remind you of your code before the month ends."
    }
  };
  const t = () => T[L()], where = () => (L() === "ar" ? "ar-EG" : "en-GB");
  const shop = () => FL.catalog.settings.monthly || null;
  /* undefined: signed in and not told yet. null: a guest, or no answer. Otherwise what the server said of this account */
  const mine = () => (signedIn() ? FL.monthlyState : null);
  const signedIn = () => !!(FL.account && FL.account()); /* without a state: the server has not said, and nothing is offered */
  const parts = m => m.split("-").map(Number);
  const monthName = (m, plus = 0) => { const [y, n] = parts(m); return new Date(y, n - 1 + plus, 1).toLocaleDateString(where(), { month: "long" }); };
  const dayName = d => { const [y, m, n] = parts(d); return new Date(y, m - 1, n).toLocaleDateString(where(), { weekday: "long", day: "numeric", month: "long" }); };
  const make = (tag, cls, html) => { const e = document.createElement(tag); e.className = cls; e.innerHTML = html; return e; };

  /* the sums of the bag, in one place. free: this account has the code and has not used it. off: what it takes away, 0 below the minimum */
  function sums(state, total) {
    const free = !!state && state.open && !state.used, short = free && state.min ? Math.max(0, state.min - total) : 0;
    return { free, short, off: free && !short && total > 0 ? Math.min(state.amount, total) : 0 };
  }

  /* ---------- the bag ---------- */
  let note = "", incoming = "family", asking = null;
  const wanted = () => !!mine() && lsGet(USE) === mine().month;
  const set = on => { lsSet(USE, on ? mine().month : ""); note = ""; };
  const now = () => sums(mine(), FL.itemsTotal());
  /* a sister shop's code is not counted while this is true (family.js) */
  const on = () => wanted() && now().off > 0;
  const clash = () => on() && !!FL.family && !!FL.family.holds && FL.family.holds();
  const inBag = () => document.body.classList.contains("cart-open");

  function cart() {
    const form = $("#cart-form"), totals = $(".totals", form), panel = $(".order-done"), s = mine();
    $$(".mon-row", form).forEach(e => e.remove());
    let box = $("#mon-code");
    if (panel && FL.state.doneMonthly && !$(".mon-thanks", panel)) $("p", panel).after(make("p", "mon-thanks", esc(t().thanks(moneyText(FL.state.doneMonthly.amount), monthName(FL.state.doneMonthly.month)))));
    const total = form.hidden ? 0 : FL.itemsTotal();
    if (!total || !shop() || (s ? !s.open : signedIn() || !shop().open)) { if (box) box.hidden = true; return; }
    if (!box) { box = make("div", "mon-code", ""); box.id = "mon-code"; totals.after(box); }
    const held = document.activeElement && box.contains(document.activeElement) ? document.activeElement.id : "";
    box.hidden = false;
    if (!s) {
      box.innerHTML = `<p class="mon-line"><b>${esc(t().guest)}</b><span><button type="button" class="mon-link" data-acct-open="new">${esc(t().go)}</button><button type="button" class="mon-link" data-acct-open="in">${esc(t().guestIn)}</button></span></p>`;
    } else if (s.used) {
      box.innerHTML = `<p class="mon-quiet muted">${esc(t().spent(monthName(s.month), monthName(s.month, 1)))}</p>`;
    } else {
      const { short, off } = sums(s, total), active = off > 0 && wanted();
      box.innerHTML = `<label class="mon-switch${short ? " is-off" : ""}"><span><b>${esc(t().turnOn)}</b><small id="mon-use-h">${esc(short ? t().short(moneyText(short)) : t().save(moneyText(off), monthName(s.month)))}</small></span><input type="checkbox" role="switch" id="mon-use" aria-describedby="mon-use-h"${active ? " checked" : ""}${short ? " disabled" : ""}><i aria-hidden="true"></i></label>`;
      $("#mon-use", box).onchange = e => { incoming = "monthly"; set(e.target.checked); FL.renderCart(); };
      if (active) {
        const row = (a, b, cls = "") => make("div", `mon-row ${cls}`, `<span>${esc(a)}</span><b>${b}</b>`), custom = FL.state.cart.some(FL.isPending || FL.isCustom);
        totals.prepend(row(t().items, money(total)), row(t().line(monthName(s.month)), `<bdi>− ${moneyText(off)}</bdi>`, "mon-off"));
        $("#c-total").innerHTML = money(total - off) + (custom ? ` <small>+ ${FL.u().pricePending}</small>` : "");
        $("#c-dep").innerHTML = money(FL.deposit(total - off, FL.catalog.settings.depositPercent));
      }
    }
    if (note) box.append(make("small", "mon-msg", esc(t()[note]))), $(".mon-msg", box).setAttribute("role", "alert");
    if (held && $("#" + held, box)) $("#" + held, box).focus({ preventScroll: true });
    if (inBag() && clash()) question();
  }

  /* one code in an order. Whichever came last asks for the other's place, and neither takes it by itself */
  function question() {
    if (asking || !("HTMLDialogElement" in window)) return;
    const mineIn = incoming === "monthly", d = asking = make("dialog", "offer mon-ask", `<h2 id="mon-ask-t">${esc(t().askTitle)}</h2><p id="mon-ask-p">${esc(mineIn ? t().askTake : t().askGive)}</p>
      <div><button class="btn btn-dark" type="button" value="yes">${esc(mineIn ? t().takeMonth : t().takeOther)}</button><button class="btn btn-outline" type="button" value="no">${esc(t().keepIt)}</button></div>`);
    d.setAttribute("aria-labelledby", "mon-ask-t"); d.setAttribute("aria-describedby", "mon-ask-p");
    $$("button", d).forEach(b => b.onclick = () => d.close(b.value));
    d.addEventListener("keydown", e => e.stopPropagation()); /* Escape answers this, and leaves the bag open */
    d.addEventListener("close", () => {
      asking = null; d.remove();
      const month = (d.returnValue === "yes") === mineIn; /* closed without an answer: as it was */
      incoming = "family";
      if (month) FL.family.drop(); else set(false);
      FL.renderCart();
      const back = $("#mon-use"); if (back) back.focus({ preventScroll: true });
    });
    document.body.append(d);
    d.showModal();
  }
  const opened = () => { if (clash()) question(); };

  /* the month's name typed where a sister shop's code goes (family.js). undefined: not this month's code. "": it is on now. Otherwise what to say */
  function typed(v) {
    if (!shop() || !shop().open || v.trim().toUpperCase() !== shop().code) return undefined;
    const s = mine();
    if (!s) return signedIn() ? undefined : t().signIn;
    if (s.used) return t().spent(monthName(s.month), monthName(s.month, 1));
    const { short, off } = now();
    if (short) return t().short(moneyText(short));
    if (!off) return undefined;
    incoming = "monthly"; set(true);
    return "";
  }

  /* ---------- what order.js asks ---------- */
  const benefit = () => (on() && !clash() ? { code: mine().code, items_total: FL.itemsTotal(), discount: now().off } : null);
  const ready = () => { if (!clash()) return true; question(); return false; };
  const say = n => { note = n; FL.renderCart(); const b = $("#mon-code"); if (b && !b.hidden) b.scrollIntoView({ block: "center" }); toast(t()[n]); };
  /* prices or the discount changed on the server: this page's catalog is brought up to date, so the total she checks is the one the server has */
  async function fresh() {
    try {
      const r = await fetch(window.FLOREA.apiUrl + "/catalog", { cache: "reload" }), c = r.ok ? await r.json() : null;
      if (c && Array.isArray(c.products) && c.products.length) { FL.catalog.settings.monthly = c.settings.monthly; FL.catalog.settings.depositPercent = c.settings.depositPercent; FL.setProducts(c.products); }
    } catch { /* the next try says it again */ }
    await FL.monthlyRefresh();
  }
  /* the order was not saved: say why. r: the server's answer, or null when there was none */
  async function refused(r) {
    const e = (r && r.status === 422 && r.json && r.json.errors) || {};
    if (!e.monthly_code && !e.monthly_total) return say("netEnd");
    if (e.monthly_code) set(false);
    await fresh();
    say(e.monthly_code ? "refused" : "changed");
  }
  /* the saved order's own numbers, for the WhatsApp message */
  function told(o) {
    if (!o || !o.monthly_discount) return undefined;
    const m = mine() ? mine().month : shop().month;
    return { total: o.total, deposit: o.deposit_due, lines: [`${t().items}: ${moneyText(o.total + o.monthly_discount)}`, `${t().line(monthName(m))}: − ${moneyText(o.monthly_discount)}`] };
  }
  function used(o) {
    FL.state.doneMonthly = o && o.monthly_discount ? { amount: o.monthly_discount, month: (mine() || shop()).month } : null;
    lsSet(USE, "");
    if (FL.state.doneMonthly && mine()) mine().used = true; /* until the account answers with the order's number */
  }

  /* ---------- the window when the store opens ---------- */
  const memory = () => { try { const m = JSON.parse(lsGet(MEMORY)); return m && typeof m.t === "number" ? m : null; } catch { return null; } };
  /* closed once: not again for `days`, unless a new month has started or the visitor has signed in since */
  const quiet = (m, month, who, days, at = Date.now()) => !!m && m.month === month && !(m.who === "guest" && who === "member") && at - m.t < days * DAY;
  /* blocked storage could not remember that it was closed, and it would come back on every page */
  const remembers = () => { try { localStorage.setItem(MEMORY + "-t", "1"); localStorage.removeItem(MEMORY + "-t"); return true; } catch { return false; } };
  const busy = () => document.hidden || document.querySelector("dialog[open]") || inBag() || document.querySelector("#drawer-nav.open") || /^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName || "");
  const allowed = () => !["track-page", "fam-page", "guide-page"].some(c => document.body.classList.contains(c)) && shop().popup[matchMedia("(max-width:759px)").matches ? "mobile" : "desktop"];
  /* one window a visit, this one or the offers (offer.js) */
  const VISIT = "fl-popup-visit", visited = () => { try { return !!window.sessionStorage.getItem(VISIT); } catch { return true; } };
  let timer = 0, popped = false;
  /* offers wait for this one (offer.js): until it is clear that it has nothing to show on this page, or for the whole page once it has */
  const rest = () => { FL.monthlyTurn = false; };

  function popup(delay) {
    clearTimeout(timer);
    const p = shop() && shop().popup, s = mine(), who = signedIn() ? "member" : "guest";
    if (popped || !p || !p.on || !shop().open || !("HTMLDialogElement" in window) || !allowed() || !remembers() || visited()) return rest();
    if (s === undefined) return undefined; /* the account's answer calls again (changed) */
    if (who === "member" && (!s || !p.members || !sums(s, 0).free)) return rest();
    if (quiet(memory(), who === "member" ? s.month : shop().month, who, p.repeat_days)) return rest();
    FL.monthlyTurn = true;
    timer = setTimeout(() => { if (busy()) popup(TRY_AGAIN); else show(who, s); }, delay);
    return undefined;
  }
  function show(who, s) {
    const u = t(), x = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>', a = s || shop();
    const d = make("dialog", "offer offer-list mon-pop", `<div class="ol-head"><img class="ol-logo logo-ar" src="assets/img/logo/ar.svg" width="1255" height="802" alt="${esc(FL.BRAND.ar)}"><img class="ol-logo logo-en" src="assets/img/logo/en.svg" width="685" height="191" alt="${esc(FL.BRAND.en)}">
        <h2 id="mon-title">${esc(who === "guest" ? u.title : u.yours(monthName(a.month)))}</h2></div>
      <div class="mon-body">${who === "guest" ? `<p class="mon-big">${esc(u.join(moneyText(a.amount)))}</p><p>${esc(u.joinText)}${a.min ? ` ${esc(u.min(moneyText(a.min)))}.` : ""}</p>
        <button class="btn btn-dark" type="button" data-acct-open="new">${esc(u.go)}</button><button class="btn btn-outline" type="button" data-acct-open="in">${esc(u.have)}</button><button class="mon-link" type="button" data-shut>${esc(u.later)}</button>`
      : `${ticket(s)}<p>${esc(u.where)}</p><a class="btn btn-dark" href="${esc(FL.home("#shop"))}" data-shut>${esc(u.shop)}</a><button class="btn btn-outline" type="button" data-copy>${esc(u.copy)}</button>`}</div>
      <button class="icon-btn offer-close" type="button" data-shut aria-label="${esc(FL.u().close)}">${x}</button>`);
    d.setAttribute("aria-labelledby", "mon-title");
    copies(d, s);
    d.addEventListener("click", e => { if (e.target === d || e.target.closest("[data-shut]")) d.close(); });
    d.addEventListener("close", () => d.remove());
    document.body.append(d);
    d.showModal();
    popped = FL.monthlyShown = true; rest();
    try { window.sessionStorage.setItem(VISIT, "1"); } catch { /* visited() already said no */ }
    lsSet(MEMORY, JSON.stringify({ t: Date.now(), month: a.month, who }));
  }
  /* the code as a ticket: its name, what it takes off, its last day and how long is left */
  const ticket = s => `<div class="mon-ticket"><code dir="ltr">${esc(s.code)}</code><b>${esc(t().off(moneyText(s.amount)))}</b><small>${esc(t().until(dayName(s.last_day)))} · ${esc(t().left(s.days_left))}</small>${s.min ? `<small>${esc(t().min(moneyText(s.min)))}</small>` : ""}</div>`;
  const copies = (root, s) => $$("[data-copy]", root).forEach(b => b.onclick = async () => {
    try { await navigator.clipboard.writeText(s.code); toast(t().copied); b.textContent = t().copied; setTimeout(() => { b.textContent = t().copy; }, 2500); }
    catch { const sel = getSelection(), r = document.createRange(); r.selectNodeContents($("code", root)); sel.removeAllRanges(); sel.addRange(r); }
  });

  /* ---------- the account: «خصوماتي ومكافآتي». said: a message that outlives a redraw of the section ---------- */
  let said = null;
  const section = () => (shop() && mine() ? '<section class="mon-acct" id="a-monthly" aria-labelledby="a-mon-h"></section>' : "");
  function account(root) {
    const box = root && $("#a-monthly", root), s = mine();
    if (!box) return;
    if (!s) { box.remove(); return; }
    const u = t(), was = $("#a-mon-mail", box), kept = was && was.value !== was.defaultValue ? was.value : null, held = document.activeElement && box.contains(document.activeElement) ? document.activeElement.id : "";
    const state = !s.open ? `<p class="muted">${esc(u.closed)}</p>`
      : s.used ? `<div class="mon-ticket is-used"><code dir="ltr">${esc(s.code)}</code><b>${esc(u.done)}${s.order ? ` ${esc(u.inOrder(""))}<bdi dir="ltr">${esc(s.order)}</bdi>` : ""}</b><small>${esc(u.next(monthName(s.month, 1)))}</small></div>`
      : `${ticket(s)}<button class="btn btn-outline" type="button" data-copy>${esc(u.copy)}</button>`;
    box.innerHTML = `<h3 class="a-h" id="a-mon-h">${esc(u.acct)}</h3><p class="mon-status"><span>${esc(u.ready)}</span>${s.open ? `<span class="chip${s.used ? "" : " mon-ok"}">${esc(s.used ? u.done : u.ok)}</span>` : ""}</p>${state}
      ${s.history.length ? `<h4>${esc(u.history)}</h4><ul class="mon-log">${s.history.map(h => `<li><span>${esc(monthName(h.month))} ${esc(parts(h.month)[0].toLocaleString(L() === "ar" ? "ar-EG" : "en-US", { useGrouping: false }))}</span><bdi dir="ltr">${esc(h.order)}</bdi><b>${money(h.amount)}</b></li>`).join("")}</ul><p class="mon-saved">${esc(u.saved(moneyText(s.saved)))}</p>` : ""}
      <form class="a-form a-inline" id="a-mon-form" novalidate><label class="field"><span>${esc(u.mailL)}</span><input id="a-mon-mail" type="email" inputmode="email" autocomplete="email" dir="ltr" maxlength="190" aria-describedby="a-mon-h2" value="${esc(s.email || s.suggested || "")}"><small class="muted" id="a-mon-h2">${esc(!s.email && s.suggested ? u.mailLast : u.mailHint)}</small></label>
        <button class="btn btn-outline" type="submit">${esc(u.mailSave)}</button><p class="a-msg${said && said.bad ? " bad" : ""}" id="a-mon-msg" role="status">${said ? esc(u[said.key]) : ""}</p></form>
      ${s.email ? `<label class="mon-switch"><span><b>${esc(u.remind)}</b></span><input type="checkbox" role="switch" id="a-mon-on"${s.reminder ? " checked" : ""}><i aria-hidden="true"></i></label>` : ""}`;
    said = null;
    copies(box, s);
    const mail = $("#a-mon-mail", box), form = $("#a-mon-form", box), toggle = $("#a-mon-on", box);
    if (kept !== null) mail.value = kept;
    if (held && $("#" + held, box)) $("#" + held, box).focus({ preventScroll: true });
    const answer = (key, bad) => { said = { key, bad }; account(root); };
    form.addEventListener("submit", async e => {
      e.preventDefault(); e.stopPropagation();
      const v = mail.value.trim(), b = $("button", form);
      if (v && !FL.emailOk(v)) { answer("mailBad", true); $("#a-mon-mail", box).focus(); return; }
      b.disabled = true;
      const r = await FL.monthlyReminder({ email: v });
      if (r === "ok") { mail.value = mail.defaultValue; answer(v ? "mailOk" : "mailGone"); } else if (r) answer(r === "invalid" ? "mailBad" : "mailNet", true);
    });
    if (toggle) toggle.onchange = async () => {
      const want = toggle.checked, r = await FL.monthlyReminder({ reminder: want });
      if (r) answer(r === "ok" ? (want ? "remindOn" : "remindOff") : "mailNet", r !== "ok");
    };
  }

  /* account.js: someone signed in or out, or the server answered. The language changed: the same */
  function changed() {
    if (!signedIn()) lsSet(USE, "");
    FL.renderCart();
    popup(OPEN_AFTER);
  }
  function start() {
    FL.renderCart();
    if (FL.syncAccount) FL.syncAccount(); /* an account window opened before this arrived */
    popup(OPEN_AFTER);
  }
  const signUp = () => (shop() ? { label: t().newMail, hint: t().newMailHint } : null);

  FL.monthly = { start, cart, on, opened, typed, benefit, ready, refused, told, used, changed, section, account, signUp, sums, quiet };
})();
