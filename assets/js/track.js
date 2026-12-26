/* Floréa order tracking: track.html?code=FL-0001. POST /track with code + phone; the API answers
   with a first name, items, status and dates only. */
(() => {
  const FL = window.FL;
  const { $, esc, L, num, waLink, applyI18n, renderCart, renderPromo, renderGov, initCommon, money, moneyText } = FL;

  const FLOW = ["new", "deposit_paid", "in_progress", "ready", "shipped", "delivered"];
  const T = {
    ar: {
      title: "تتبّع طلبك", lead: "اكتب كود الطلب ورقم الموبايل اللي طلبت بيه، وهنوريك وصل لفين.",
      mine: "طلباتك من الجهاز ده",
      code: "كود الطلب", phone: "رقم الموبايل", go: "تتبّع الطلب", going: "ثانية واحدة...",
      pageTitle: "تتبّع طلبك | فلوريا", fill: "اكتب كود الطلب ورقم الموبايل الأول.",
      notFound: "مش لاقيين طلب بالكود والرقم دول، اتأكد منهم أو كلّمنا واتساب",
      net: "مش قادرين نوصل دلوقتي، جرّب كمان شوية", wa: "كلّمنا على واتساب",
      waText: c => c ? `أهلاً فلوريا، عندي سؤال عن طلبي كود ${c}` : "أهلاً فلوريا، عندي سؤال عن طلبي",
      hello: n => n ? `أهلاً يا ${n}` : "أهلاً", order: "طلب", status: "الحالة", due: "ميعاد التسليم المتوقع", items: "الطلب",
      pending: "السعر لسه هيتحدد وهنكلمك نأكده", monthly: m => `خصم شهر ${m}`, left: "المتبقي", zero: "مفيش متبقي، الطلب مدفوع", over: "مدفوع زيادة",
      done: "تم", now: "دلوقتي", todo: "لسه", steps: "مراحل الطلب", st: {
        new: "جديد", deposit_paid: "العربون اتدفع", in_progress: "بيتعمل", ready: "جاهز", shipped: "اتشحن", delivered: "اتسلّم", cancelled: "اتلغى",
        returned: "الطلب رجع لشركة الشحن", return_received: "المرتجع وصلنا" },
      cancelled: "الطلب ده اتلغى. لو ده مش مقصود كلّمنا على واتساب.",
      returned: "الطلب ده رجع. لو عندك أي سؤال كلّمنا على واتساب."
    },
    en: {
      title: "Track your order", lead: "Enter your order code and the mobile number you ordered with, and we'll show you where it is.",
      mine: "Your orders from this device",
      code: "Order code", phone: "Mobile number", go: "Track order", going: "One moment...",
      pageTitle: "Track your order | Floréa", fill: "Please enter your order code and mobile number first.",
      notFound: "We couldn't find an order with that code and number. Please check them, or message us on WhatsApp.",
      net: "We can't reach the server right now. Please try again in a little while.", wa: "Message us on WhatsApp",
      waText: c => c ? `Hello Floréa, I'd like to ask about my order ${c}` : "Hello Floréa, I'd like to ask about my order",
      hello: n => n ? `Hello ${n}` : "Hello", order: "Order", status: "Status", due: "Expected delivery", items: "Your order",
      pending: "The price is still being set and we'll get in touch to confirm it", monthly: m => `${m} discount`, left: "Balance due", zero: "Nothing left to pay", over: "Paid in excess",
      done: "Done", now: "Now", todo: "Next", steps: "Order progress", st: {
        new: "New", deposit_paid: "Deposit paid", in_progress: "Being made", ready: "Ready", shipped: "Shipped", delivered: "Delivered", cancelled: "Cancelled",
        returned: "Returned to the courier", return_received: "Return received" },
      cancelled: "This order was cancelled. If that wasn't expected, message us on WhatsApp.",
      returned: "This order was returned. If you have a question, message us on WhatsApp."
    }
  };
  const ENDED = ["cancelled", "returned", "return_received"];   /* nothing comes after these, and nothing is left to pay */
  const t = () => T[L()];

  let result = null;   /* last successful API answer */
  let problem = null;  /* "notFound" | "net" | "fill" | null */
  let busy = false;

  const fmtDate = (iso, utc) => {
    if (!iso) return "";
    const d = new Date(utc ? iso + "T12:00:00Z" : iso);
    if (isNaN(d)) return "";
    return d.toLocaleDateString(L() === "ar" ? "ar-EG" : "en-GB", { day: "numeric", month: "long", timeZone: utc ? "UTC" : "Africa/Cairo" });
  };

  function timeline(r) {
    const last = new Map();
    r.events.forEach(e => last.set(e.status, e.at));   /* the latest time each status was set */
    let steps = FLOW.slice();
    if (ENDED.includes(r.status)) steps = FLOW.filter(s => last.has(s)).concat(r.status === "return_received" && last.has("returned") ? "returned" : [], r.status);
    const cur = steps.indexOf(r.status);
    const tt = t();
    return `<ol class="tl" aria-label="${esc(tt.steps)}">` + steps.map((s, i) => {
      const state = s === r.status && ENDED.includes(s) ? "cancel" : i < cur ? "done" : i === cur ? "now" : "todo";
      const word = state === "done" ? tt.done : state === "now" || state === "cancel" ? tt.now : tt.todo;
      const date = last.has(s) && state !== "todo" ? fmtDate(last.get(s)) : "";
      return `<li class="tl-${state}"${state === "now" || state === "cancel" ? ' aria-current="step"' : ""}>
        <span class="tl-dot" aria-hidden="true"></span>
        <span class="tl-body"><b>${esc(tt.st[s])}</b><span class="tl-word">${esc(word)}</span>${date ? `<small class="tl-date">${esc(date)}</small>` : ""}</span>
      </li>`;
    }).join("") + `</ol>`;
  }

  /* the month's discount, when the order has it */
  const monthlyLine = m => m && /^\d{4}-\d{2}$/.test(m.month) ? `<p class="track-bal">${esc(t().monthly(new Date(m.month + "-15T12:00:00Z").toLocaleDateString(L() === "ar" ? "ar-EG" : "en-GB", { month: "long", timeZone: "UTC" })))}: <b><bdi>− ${moneyText(m.amount)}</bdi></b></p>` : "";

  function balanceLine(r) {
    const tt = t();
    if (r.price_pending || r.balance === null) return `<p class="track-note">${esc(tt.pending)}</p>`;
    if (r.balance < 0) return `<p class="track-bal over">${esc(tt.over)}: <b>${money(-r.balance)}</b></p>`;
    if (r.balance === 0) return `<p class="track-bal">${esc(tt.zero)}</p>`;
    return `<p class="track-bal">${esc(tt.left)}: <b>${money(r.balance)}</b></p>`;
  }

  /* the size as it was when the order was placed */
  const sizeHTML = s => {
    if (!s) return "";
    const name = L() === "en" ? s.en || s.ar : s.ar, dims = L() === "en" ? s.dimsEn : s.dimsAr;
    return `<small class="muted">${s.ar === FL.UI.ar.special ? "" : `${esc(FL.u().size)}: `}${esc(name)}${dims ? ` <bdi>(${esc(dims)})</bdi>` : ""}</small>`;
  };

  function renderResult() {
    const box = $("#t-result");
    box.hidden = !result;
    if (!result) { box.innerHTML = ""; return; }
    const r = result, tt = t();
    const status = tt.st[r.status] || r.status_label;
    box.innerHTML = `
      <div class="track-head">
        <h2>${esc(tt.hello(r.first_name))}</h2>
        <p class="muted">${esc(tt.order)} <bdi dir="ltr">${esc(r.code)}</bdi></p>
      </div>
      <dl class="track-facts">
        <div><dt>${esc(tt.status)}</dt><dd><span class="chip chip-${esc(r.status)}">${esc(status)}</span></dd></div>
        ${ENDED.includes(r.status) ? "" : `<div><dt>${esc(tt.due)}</dt><dd>${esc(fmtDate(r.due_date, true))}</dd></div>`}
      </dl>
      ${ENDED.includes(r.status) ? `<p class="track-note">${esc(r.status === "cancelled" ? tt.cancelled : tt.returned)}</p>` : ""}
      ${timeline(r)}
      <h3>${esc(tt.items)}</h3>
      <ul class="track-items">${r.items.map(i => `<li>${esc(L() === "en" && i.name_en ? i.name_en : i.name)}${i.qty > 1 ? ` <bdi>× ${esc(num(i.qty))}</bdi>` : ""}${sizeHTML(i.size)}</li>`).join("")}</ul>
      ${monthlyLine(r.monthly)}${ENDED.includes(r.status) ? "" : balanceLine(r)}`;
    if (r.family) FL.loadFamily().then(f => { if (result === r) f.codes(box, r.family); }).catch(() => { /* the order itself is on the page */ });
  }

  function renderMsg() {
    const box = $("#t-msg"), tt = t();
    box.hidden = !problem;
    if (!problem) { box.innerHTML = ""; return; }
    box.className = "track-msg " + (problem === "fill" ? "info" : "bad");
    const code = $("#t-code").value.trim();
    box.innerHTML = `<p>${esc(tt[problem])}</p>` + (problem === "fill" ? "" :
      `<a class="btn btn-outline" href="${esc(waLink(tt.waText(code)))}" target="_blank" rel="noopener">${esc(tt.wa)}</a>`);
  }

  function renderStatic() {
    const tt = t();
    document.title = tt.pageTitle;
    $("#t-title").textContent = tt.title;
    $("#t-lead").textContent = tt.lead;
    $("#t-code-l").textContent = tt.code;
    $("#t-phone-l").textContent = tt.phone;
    $("#t-go").textContent = busy ? tt.going : tt.go;
  }

  /* the orders placed from this device open with one press, nothing to type */
  function renderMine() {
    const box = $("#t-mine"), list = FL.myOrders(), open = result && result.code;
    box.hidden = !list.length;
    box.innerHTML = list.length ? `<h2>${esc(t().mine)}</h2><div class="track-mine-list">${list.map((o, i) => `<button type="button" data-mine="${i}"${o.code === open ? ' aria-pressed="true"' : ""}><bdi dir="ltr">${esc(o.code)}</bdi></button>`).join("")}</div>` : "";
    FL.$$("[data-mine]").forEach(b => b.onclick = () => openMine(list[b.dataset.mine]));
  }
  function openMine(o) { $("#t-code").value = o.code; $("#t-phone").value = o.phone; submit(); }

  function render() {
    applyI18n(); renderPromo(); renderGov(); renderCart();
    renderStatic(); renderMsg(); renderResult(); renderMine();
  }

  async function submit(e) {
    if (e) e.preventDefault();
    if (busy) return;
    const code = $("#t-code").value.trim(), phone = $("#t-phone").value.trim();
    result = null;
    if (!code || !phone) { problem = "fill"; renderMsg(); renderResult(); (code ? $("#t-phone") : $("#t-code")).focus(); return; }
    problem = null; busy = true; $("#t-go").disabled = true; renderStatic(); renderMsg(); renderResult();
    try {
      const { status, json } = await FL.api("/track", { code, phone }, 8000);
      if (status === 200 && json && Array.isArray(json.events) && Array.isArray(json.items)) result = json;
      else problem = status === 404 || status === 422 ? "notFound" : "net";
    } catch { problem = "net"; }
    busy = false; $("#t-go").disabled = false;
    renderStatic(); renderMsg(); renderResult(); renderMine();
    if (result && e) $("#t-result").scrollIntoView({ block: "start", behavior: "smooth" });
  }

  /* the track page must work even when the catalog can't load: it only needs the WhatsApp number, so fall back to a bare shell */
  const bareCatalog = () => ({ settings: { whatsapp: "201012314240", instagram: "", governorates: [], promo: null, depositPercent: 50 }, categories: [], products: [], occasions: [] });

  function start() {
    if (!FL.catalog) FL.catalog = bareCatalog();
    initCommon(render);
    FL.initSearch(); FL.initAccount();
    const pre = new URLSearchParams(location.search).get("code");
    if (pre) $("#t-code").value = pre.trim().slice(0, 20);
    $("#t-form").addEventListener("submit", submit);
    $("#t-code").addEventListener("input", () => { if (problem === "fill") { problem = null; renderMsg(); } });
    render();
    const mine = FL.myOrders(), known = pre ? mine.find(o => o.code === pre.trim().toUpperCase()) : mine[0];
    if (known) openMine(known);
  }

  Promise.all([FL.loadCatalog().catch(() => null), FL.domReady()]).then(start);
})();
