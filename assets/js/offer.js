/* The first-visit popup, set from the dashboard («المزيد ← نافذة العروض», catalog settings.popup, backend App\Support\Popup):
   - "photo" (the default, and the popup the store had before the setting existed): one product with its photo, its price and its
     old price, read from the product itself, so the bag charges exactly what the popup says. Hide the product, or take its old
     price away, and the popup goes with it.
   - "list": the logo, a title and 1 to 6 offers, with an optional button. Each offer is a product the admin ticked, and its line is
     written here from the product (name, price, old price) and links to it: nothing in the list is free text, so the bag charges
     what the list says. A product without an old price (the offer ended) or hidden drops out; an empty list is not shown.
   How often the same visitor sees it is set there too (repeat): every `days` days (7 when nothing is said), on every visit, or once;
   and again as soon as its content changes (version). Whatever the setting, one window a visit: this one or the monthly code's.
   on:false, or a day outside start/end, shows nothing. The static catalog (no popup setting) behaves like the default.
   Not loaded on the tracking page, never shown on the family-of-shops pages (body.fam-page: the visitor is busy with a picture that
   opens cards of its own) nor on a guide (body.guide-page: people land there from a search), and it waits while any other dialog is open.
   The monthly code's window comes first (monthly.js): this one waits while that has its turn, and leaves the page alone once it was shown. */
(() => {
  const FL = window.FL, KEY = "fl-offer", SEEN = "fl-offer-seen", VISIT = "fl-popup-visit", DAY = 864e5, WAIT = 9000;
  const DEFAULTS = { on: true, style: "photo", product: "set-rose-letter", title: { ar: "", en: "" }, items: [], cta: { ar: "", en: "" }, link: "", start: null, end: null, repeat: "days", days: 7, version: "" };
  const T = {
    ar: { title: "بوكيه ومعاه حرفها", text: (p, o, s) => `بوكيه وسط وميدالية بأول حرف من اسمها ${s ? "يبدأ من " : "بـ"}${p} جنيه بدل ${o}.`, cta: "شوف الباكدج", text2: (p, o, s) => `${s ? "يبدأ من " : "بـ"}${p} جنيه بدل ${o}.`, see: "شوفه", line: (p, o, s) => `${s ? "من " : ""}${p} ج بدل ${o}` },
    en: { title: "A bouquet with her letter", text: (p, o, s) => `A medium bouquet and a keyring with the first letter of her name, ${s ? "from " : ""}EGP ${p} instead of EGP ${o}.`, cta: "See the set", text2: (p, o, s) => `${s ? "From " : ""}EGP ${p} instead of EGP ${o}.`, see: "See it", line: (p, o, s) => `${s ? "from " : ""}EGP ${p} instead of ${o}` }
  };
  /* its sizes have other prices: the one said here is where it starts */
  const sized = p => !!p.sizes && p.sizes.some(s => s.ok && s.price > p.price);
  const get = k => { try { return window.localStorage.getItem(k); } catch { return null; } };
  const put = (k, v) => { try { window.localStorage.setItem(k, v); } catch { /* seen() already said no */ } };
  const popup = () => Object.assign({}, DEFAULTS, (FL.catalog && FL.catalog.settings && FL.catalog.settings.popup) || {});
  /* private mode or blocked storage: no memory of the last time, so stay quiet instead of showing it on every page */
  const seen = p => {
    try { window.localStorage.getItem(KEY); } catch { return true; }
    try { if (window.sessionStorage.getItem(VISIT)) return true; } catch { return true; }
    const last = get(SEEN), at = +get(KEY) || 0;
    /* a visitor from before versions existed (no SEEN yet) is not shown it again early */
    if (!at || (last !== null && last !== p.version) || p.repeat === "visit") return false;
    return p.repeat === "once" || Date.now() - at < (p.days || 7) * DAY;
  };
  /* "YYYY-MM-DD" of today in Cairo, compared with the dashboard's days (both inclusive) */
  const today = () => new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Cairo", year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date());
  const inWindow = p => { const d = today(); return (!p.start || d >= p.start) && (!p.end || d <= p.end); };
  const busy = () => document.hidden || document.querySelector("dialog[open]") || document.body.classList.contains("cart-open")
    || document.querySelector("#drawer-nav.open") || /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName || "");
  const tr = pair => (pair && (pair[FL.L()] || pair.ar)) || "";
  /* a page of the store (#…, ?… go through FL.home so they work from any page), or a full https address */
  const href = link => /^[#?]/.test(link) ? FL.home(link) : link;
  const closeBtn = () => `<button class="icon-btn offer-close" type="button" aria-label="${FL.esc(FL.u().close)}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>`;

  function photoDialog(p, d) {
    const prod = FL.catalog.products.find(x => x.id === p.product);
    if (!prod || !prod.old) return false;
    /* everything here comes from the product: its name, photo, price and old price */
    const t = T[FL.L()], img = FL.imgsOf(prod)[0], isSet = p.product === DEFAULTS.product;
    const title = isSet ? t.title : FL.pName(prod);
    const text = (isSet ? t.text : t.text2)(FL.num(prod.price), FL.num(prod.old), sized(prod));
    d.className = "offer";
    d.innerHTML = `<div class="offer-ph"><img src="${img}" alt="${FL.esc(FL.altOf(prod))}" width="800" height="1000" onerror="window.FL&&FL.imgFallback(this)"></div>
      <div class="offer-body"><h2 id="offer-title">${FL.esc(title)}</h2><p>${FL.esc(text)}</p><a class="btn btn-dark" href="${FL.productUrl(prod.id)}">${FL.esc(isSet ? t.cta : t.see)}</a></div>${closeBtn()}`;
    return true;
  }

  function listDialog(p, d) {
    /* only products that carry a real discount right now: the line shows the two prices the product itself has */
    const t = T[FL.L()], title = tr(p.title), cta = tr(p.cta);
    const offers = (Array.isArray(p.items) ? p.items : []).map(id => FL.catalog.products.find(x => x.id === id)).filter(x => x && x.old > x.price).slice(0, 6);
    if (!title || !offers.length) return false;
    d.className = "offer offer-list";
    d.innerHTML = `<div class="ol-head"><img class="ol-logo logo-ar" src="assets/img/logo/ar.svg" width="1255" height="802" alt="${FL.esc(FL.BRAND.ar)}"><img class="ol-logo logo-en" src="assets/img/logo/en.svg" width="685" height="191" alt="${FL.esc(FL.BRAND.en)}">
        <h2 id="offer-title">${FL.esc(title)}</h2></div>
      <ul class="ol-lines">${offers.map(x => `<li><a href="${FL.productUrl(x.id)}"><b>${FL.esc(FL.pName(x))}</b><span>${FL.esc(t.line(FL.num(x.price), FL.num(x.old), sized(x)))}</span></a></li>`).join("")}</ul>
      ${p.link && cta ? `<div class="ol-cta"><a class="btn btn-dark" href="${FL.esc(href(p.link))}">${FL.esc(cta)}</a></div>` : ""}${closeBtn()}`;
    return true;
  }

  function show() {
    if (["fam-page", "guide-page"].some(c => document.body.classList.contains(c))) return;
    if (FL.monthlyShown) return;
    if (FL.monthlyTurn) { setTimeout(show, 4000); return; }
    const p = popup();
    if (!p.on || !inWindow(p) || seen(p)) return;
    if (busy()) { setTimeout(show, 4000); return; }
    const here = document.body.dataset.product || new URLSearchParams(location.search).get("id");
    if (p.style === "photo" && here === p.product) return;
    const d = document.createElement("dialog");
    d.setAttribute("aria-labelledby", "offer-title");
    if (!(p.style === "list" ? listDialog(p, d) : photoDialog(p, d))) return;
    d.querySelector(".offer-close").onclick = () => d.close();
    d.addEventListener("click", e => { if (e.target === d || e.target.closest(".ol-cta a, .ol-lines a, .offer-body a")) d.close(); });
    d.addEventListener("close", () => d.remove());
    document.body.append(d);
    d.showModal();
    put(KEY, String(Date.now()));
    put(SEEN, p.version);
    try { window.sessionStorage.setItem(VISIT, "1"); } catch { /* seen() already said no */ }
  }
  if ("HTMLDialogElement" in window) setTimeout(show, WAIT);
})();
