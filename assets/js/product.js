/* Floréa product page: [en/]products/<id>.html (already has its text; this makes it live) or [en/]product.html?id=<id> */
(() => {
  const FL = window.FL;
  const { $, $$, toast, small, esc, state, L, u, tx, pName, catOf, money, priceBoth, brandName, imgsOf, altOf, srcset, home, cardHTML, bindCards,
    sizesOf, sizeOf, sName, dimsText, dimsRows, areaPrice, csFits, priceHTML, applyI18n, addToCart, renderCart, renderPromo, renderGov, initCommon } = FL;

  /* as StorePages::days() */
  const days = n => L() === "en" ? (n === 1 ? "1 day" : `${n} days`) : n === 1 ? "يوم" : n === 2 ? "يومين" : `${n.toLocaleString("ar-EG")} ${n <= 10 ? "أيام" : "يوم"}`;
  const T = {
    ar: { home: "المتجر", related: "قد يعجبك كمان", relEye: "كمّل التسوق", colors: "الألوان اللي تحبها (اختياري)", colorsPh: "مثلاً: بينك وأبيض", month: "شهر الميلاد", monthPh: "اختار الشهر",
      card: "كلام الكارت (اختياري)", photo: "صورة البرواز (اختياري)", photo1: "أول صورة للبوكيه (اختياري)", photoMore: "باقي الصور ابعتهالنا على واتساب بعد الطلب، وإحنا نطبعها.", add: "أضف للشنطة", wa: "اطلبها دلوقتي", share: "شارك المنتج", copied: "اتنسخ اللينك", prev: "الصورة السابقة", next: "الصورة التالية",
      gallery: "معرض صور المنتج", thumbs: "اختيار الصورة", of: (a, b) => `صورة ${a} من ${b}`, qty: "الكمية",
      notes: dep => ["معمولة بالإيد مخصوص ليك", `عربون ${Number(dep).toLocaleString("ar-EG")}٪ لتأكيد الطلب والباقي عند الاستلام`, "الشحن حسب المحافظة وبنأكده على واتساب"],
      accOrder: "الطلب والعربون", accShip: "الشحن ومدة التنفيذ", accCare: "العناية بالقطعة",
      ship: "الشحن غالبًا من ٧٠ لـ ١٢٠ جنيه حسب المحافظة وحجم القطعة. بنأكدلك المبلغ على واتساب قبل ما تدفع العربون.",
      time: n => `تجهيز القطعة دي بياخد حوالي ${days(n)} بعد العربون، وبعدها التوصيل من ٣ لـ ١٠ أيام حسب المحافظة. لو عندك ميعاد قريب قولنا الأول.`,
      care: "للحفاظ على القطعة، خليها بعيد عن المية والشمس المباشرة.",
      nfTitle: "المنتج ده مش موجود", nfText: "يمكن اللينك اتغيّر أو المنتج اتشال. تعالى نشوف باقي هدايانا.", nfCta: "ارجع للمتجر", made: n => `بيتنفذ بالطلب، وبيجهز في حوالي ${days(n)}`,
      sizeNeed: "اختار المقاس الأول.", off: n => `خصم ${n.toLocaleString("ar-EG")}٪`, out: "غير متوفر", allOut: "مش متوفر دلوقتي", left: n => n === 1 ? "باقي واحدة بس" : `باقي ${n.toLocaleString("ar-EG")} بس`,
      dimsTitle: "الأبعاد", dimsOf: n => `أبعاد المقاس: ${n}`, say: (n, p, d) => `${n}، السعر ${p}، ${d}`,
      csTitle: "اطلب مقاس خاص", csLead: "اكتب المقاس اللي محتاجه، ونعملهولك مخصوص.", csL: "الطول بالسم", csW: "العرض بالسم", csColor: "اللون اللي تحبه (اختياري)", csNotes: "ملاحظات (اختياري)", csAdd: "أضف المقاس الخاص للشنطة",
      csQuote: "هنبعتلك سعر المقاس ده على واتساب بعد الطلب، ومش بنبدأ غير لما توافق عليه.", csWait: "اكتب الطول والعرض وهيظهرلك السعر.", csPrice: "سعر المقاس الخاص",
      between: (a, b) => a && b ? `من ${a} لـ ${b} سم` : a ? `من ${a} سم` : b ? `لحد ${b} سم` : "", csBad: (side, r) => r ? `${side}: ${r}.` : `${side}: اكتب رقم صحيح.`,
      pageTitle: n => `${n}${n.includes("هاند ميد") ? "" : " هاند ميد"} | ${window.FLOREA.brand.ar}` /* as StorePages::title() */ },
    en: { home: "Shop", related: "You may also like", relEye: "Keep browsing", colors: "Colours you'd like (optional)", colorsPh: "e.g. pink and white", month: "Birth month", monthPh: "Choose the month",
      card: "Card message (optional)", photo: "Frame photo (optional)", photo1: "First photo for the bouquet (optional)", photoMore: "Send us the other photos on WhatsApp after you order and we will print them.", add: "Add to bag", wa: "Order it now", share: "Share", copied: "Link copied", prev: "Previous image", next: "Next image",
      gallery: "Product photos", thumbs: "Choose image", of: (a, b) => `Image ${a} of ${b}`, qty: "Quantity",
      notes: dep => ["Handmade to order, just for you", `${dep}% deposit confirms your order, the rest on delivery`, "Shipping by governorate, confirmed on WhatsApp"],
      accOrder: "Ordering and deposit", accShip: "Shipping and making time", accCare: "Looking after it",
      ship: "Shipping is usually EGP 70 to 120, depending on the governorate and the size of the piece, and we confirm the amount on WhatsApp before you pay the deposit.",
      time: n => `This piece takes about ${days(n)} to make after the deposit. Delivery then takes 3 to 10 days, depending on the governorate. If your date is close, tell us first.`,
      care: "To look after your piece, keep it away from water and direct sun.",
      nfTitle: "We couldn't find that gift", nfText: "The link may have changed or the piece is no longer listed. Have a look at the rest of our work.", nfCta: "Back to the shop", made: n => `Made to order, ready in about ${days(n)}`,
      sizeNeed: "Choose the size first.", off: n => `${n}% off`, out: "Not available", allOut: "Not available right now", left: n => `Only ${n} left`,
      dimsTitle: "Dimensions", dimsOf: n => `Dimensions, ${n}`, say: (n, p, d) => `${n}, ${p}. ${d}`,
      csTitle: "Ask for a custom size", csLead: "Tell us the size you need and we'll make it for you.", csL: "Length in cm", csW: "Width in cm", csColor: "Colour you'd like (optional)", csNotes: "Notes (optional)", csAdd: "Add the custom size to the bag",
      csQuote: "We send you the price of this size on WhatsApp after you order, and we only start once you agree to it.", csWait: "Type the length and the width to see the price.", csPrice: "Price of your custom size",
      between: (a, b) => a && b ? `${a} to ${b} cm` : a ? `From ${a} cm` : b ? `Up to ${b} cm` : "", csBad: (side, r) => r ? `${side}: ${r}.` : `${side}: enter a number.`,
      pageTitle: n => `${n}${/handmade/i.test(n) ? "" : ", handmade"} | ${window.FLOREA.brand.en}` }
  };
  const t = () => T[L()];
  const id = document.body.dataset.product || new URLSearchParams(location.search).get("id");
  /* the birth month bouquet asks for a month; the choice travels with the colours line of the order */
  const MONTH_PID = "bouquet-month";
  let month = Math.min(12, Math.max(0, parseInt(new URLSearchParams(location.search).get("month"), 10) || 0));
  const monthText = m => { const x = FL.MONTHS[m - 1], o = L() === "ar" ? 0 : 1; return `${x[o]}: ${x[2 + o]}`; };
  let product;
  let idx = 0, qty = 1;
  /* frame photo: null | {busy} | {path} | {failed}; survives a language switch re-render */
  let photo = null;
  /* the chosen size (its id), when the product comes in sizes; showPhoto brings its photo up in the gallery */
  let size = 0, showPhoto = () => {};
  /* what each photo shows, as the server wrote it in this page (data/alts.json is never downloaded) */
  let given = { lang: "", alts: {} };
  const photoAlt = (p, src, i) => given.lang === L() && given.alts[src] || altOf(p, i);
  /* categories whose pieces hold the customer's own picture */
  const FRAME_CATS = ["frames", "photo-bouquets"];
  const chev = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';

  function related() {
    const same = FL.catalog.products.filter(p => p.cat === product.cat && p.id !== product.id);
    const rest = FL.catalog.products.filter(p => p.cat !== product.cat).sort((a, b) => (b.best | 0) - (a.best | 0));
    return [...same, ...rest].slice(0, 4);
  }

  /* ---------- SEO: title, description, canonical, OG/Twitter, JSON-LD Product ---------- */
  const absUrl = path => new URL(path, window.FLOREA.siteUrl + "/").href;
  const setMeta = (sel, v) => document.querySelector(sel)?.setAttribute("content", v);

  const pageUrl = p => absUrl(`${L() === "en" ? "en/" : ""}products/${encodeURIComponent(p.id)}.html`);

  /* what search results and shared links show of a long description: same rule as StorePages::summary() */
  function summary(text) {
    text = text.trim().replace(/\s+/g, " ");
    if (text.length <= 165) return text;
    let fits = "";
    for (const s of text.match(/.+?(?:[.!?؟](?=\s)|$)/g) || []) {
      if (`${fits} ${s.trim()}`.length > 161) break;
      fits = `${fits} ${s.trim()}`.trim();
    }
    return fits.length >= 70 ? fits : `${text.slice(0, 159).replace(/\s\S*$/, "").replace(/[ ،,;:]+$/, "")}…`;
  }

  function setSeo(p, name, desc, imgs) {
    setMeta('meta[name="robots"]', "index, follow, max-image-preview:large"); /* product.html itself is noindex */
    const ar = L() === "ar", title = t().pageTitle(name);
    const url = pageUrl(p);
    const written = document.querySelector('link[rel="canonical"]')?.getAttribute("href") === url; /* the product's own page: its share image is already right */
    const image = written ? document.querySelector('meta[property="og:image"]').content : /^https?:/.test(imgs[0]) ? imgs[0] : absUrl(`assets/img/og/${p.id}.jpg`);
    const short = summary(desc);
    document.title = title;
    setMeta('meta[name="description"]', short);
    document.querySelector('link[rel="canonical"]')?.setAttribute("href", url);
    setMeta('meta[property="og:site_name"]', window.FLOREA.brand[L()]);
    setMeta('meta[property="og:title"]', title);
    setMeta('meta[property="og:description"]', short);
    setMeta('meta[property="og:image:alt"]', title);
    setMeta('meta[property="og:url"]', url);
    setMeta('meta[property="og:image"]', image);
    setMeta('meta[property="og:locale"]', ar ? "ar_EG" : "en_US");
    setMeta('meta[property="og:locale:alternate"]', ar ? "en_US" : "ar_EG");
    setMeta('meta[name="twitter:title"]', title);
    setMeta('meta[name="twitter:description"]', short);
    setMeta('meta[name="twitter:image"]', image);
    const ld = {
      "@context": "https://schema.org", "@type": "Product",
      name, alternateName: ar ? p.en : p.ar, description: desc, url, image: imgs.map(absUrl), productID: p.id, sku: p.id, /* as StorePages::productLd() */
      brand: { "@type": "Brand", name: window.FLOREA.brand[L()] }
    };
    if (typeof p.price === "number" && p.price > 0)
      ld.offers = { "@type": "Offer", url, price: p.price, priceCurrency: "EGP", availability: `https://schema.org/${sizesOf(p) && !p.customSize && !p.sizes.some(s => s.ok) ? "OutOfStock" : "InStock"}`, deliveryLeadTime: { "@type": "QuantitativeValue", value: p.leadDays, unitCode: "DAY" }, itemCondition: "https://schema.org/NewCondition", seller: { "@id": absUrl("#store") } };
    let s = document.getElementById("ld-product");
    if (!s) { s = document.createElement("script"); s.type = "application/ld+json"; s.id = "ld-product"; document.head.appendChild(s); }
    s.textContent = JSON.stringify(ld).replace(/</g, "\\u003c");
  }

  /* frames only: pick a photo, it is shrunk and uploaded right away; a failed upload tells the customer to send it on WhatsApp */
  function photoStatus() {
    const st = $("#p-photo-status"); if (!st) return;
    st.textContent = !photo ? "" : photo.busy ? u().photoWait : photo.path ? u().photoOk : u().photoLater;
    ["#p-add", "#bb-add", "#p-wa"].forEach(s => { const b = $(s); if (b) b.disabled = !!(photo && photo.busy) || !!(sizesOf(product) && !product.sizes.some(x => x.ok)); });
  }
  function bindPhoto() {
    const inp = $("#p-photo"); if (!inp) return;
    photoStatus();
    inp.onchange = async () => {
      const f = inp.files && inp.files[0];
      if (!f) { photo = null; photoStatus(); return; }
      photo = { busy: true }; photoStatus();
      const path = await FL.uploadPhoto(f);
      photo = path ? { path } : { failed: true };
      photoStatus();
    };
  }

  /* ---------- sizes («المقاسات والأسعار»). Nothing here is on the page of a product without sizes, measures or a special size ---------- */
  const dimsHTML = (d, title) => { const rows = dimsRows(d); return rows.length ? `<div class="dims"><b>${esc(title)}</b><dl>${rows.map(([k, v]) => `<div><dt>${esc(k)}</dt><dd><bdi>${esc(v)}</bdi></dd></div>`).join("")}</dl></div>` : ""; };
  const handHTML = p => p.hand ? `<p class="hand-note">${esc(tx(p.hand) || p.hand.ar)}</p>` : "";
  const measuresHTML = p => sizesOf(p) ? "" : dimsHTML(p.dims, t().dimsTitle) + handHTML(p);
  /* native radios: the arrow keys, the group's name and "3 of 4" come with them. A size that can't be ordered stays in sight, switched off */
  const sizesHTML = p => sizesOf(p) ? `<fieldset class="sizes" id="p-sizes" tabindex="-1" aria-describedby="p-size-err"><legend>${u().size}</legend>
              <div class="size-list">${p.sizes.map(s => `<label class="size"><input type="radio" name="p-size" value="${s.id}"${s.id === size ? " checked" : ""}${s.ok ? "" : " disabled"}><span class="size-box"><b>${esc(sName(s))}</b>${dimsText(s.dims) ? `<small><bdi>${esc(dimsText(s.dims))}</bdi></small>` : ""}${s.ok ? "" : `<em>${t().out}</em>`}</span></label>`).join("")}</div>
              <p class="size-err" id="p-size-err" role="alert"></p></fieldset>
            <div id="p-size-more"></div><p class="sr" id="p-size-say" role="status"></p>` : "";
  const csHTML = p => { const c = p.customSize, tt = t(); if (!c) return "";
    const side = (id, label, min, max) => `<label class="field"><span>${label}</span><input id="${id}" type="text" inputmode="decimal" autocomplete="off" maxlength="7" dir="ltr" aria-describedby="${id}-h"><small class="muted" id="${id}-h">${tt.between(min, max)}</small></label>`;
    return `
          <details class="cs" id="p-cs"><summary>${tt.csTitle}<i></i></summary><div class="cs-in">
            <p class="muted">${tt.csLead}</p>
            <div class="cs-sides">${side("cs-l", tt.csL, c.minL, c.maxL)}${side("cs-w", tt.csW, c.minW, c.maxW)}</div>
            <label class="field"><span>${tt.csColor}</span><input id="cs-color" type="text" maxlength="100"></label>
            <label class="field"><span>${tt.csNotes}</span><textarea id="cs-notes" rows="2" maxlength="300"></textarea></label>
            <p class="cs-price" id="cs-price" role="status"></p>${c.lead ? `<p class="pdp-made">${tt.made(c.lead)}</p>` : ""}
            <p class="size-err" id="cs-err" role="alert"></p>
            <button class="btn btn-dark wide" type="button" id="cs-add">${tt.csAdd}</button></div></details>`; };

  const chosen = () => size ? sizeOf(product, size) : null;
  /* everything on the page that a size changes. picked: she has just chosen it, so its photo comes up and a screen reader is told */
  function showSize(picked) {
    const p = product, s = chosen(), tt = t(), lead = s ? s.lead ?? p.leadDays : p.leadDays, none = !p.sizes.some(x => x.ok);
    const off = s && s.old > s.price ? Math.round(100 - s.price * 100 / s.old) : 0;
    $(".pdp-price").innerHTML = s ? `${priceBoth(s.price)}${s.old ? `<s>${money(s.old)}</s>` : ""}${off ? ` <span class="off">${tt.off(off)}</span>` : ""}` : priceHTML(p, { both: true });
    $(".buybar-txt .price").innerHTML = s ? money(s.price) : priceHTML(p, { old: false });
    $(".pdp-info > .pdp-made").textContent = tt.made(lead);
    $("#p-time").textContent = tt.time(lead);
    const note = s ? (L() === "ar" ? s.nAr : s.nEn || s.nAr) : "", left = s && Number.isFinite(s.stock) && s.stock <= 3 ? tt.left(s.stock) : "";
    $("#p-size-more").innerHTML = (left ? `<p class="size-left">${left}</p>` : "") + (note ? `<p class="size-note">${esc(note)}</p>` : "")
      + (s ? dimsHTML(s.dims, tt.dimsOf(sName(s))) : dimsHTML(p.dims, tt.dimsTitle)) + handHTML(p);
    ["#p-add", "#bb-add", "#p-wa"].forEach(b => { $(b).disabled = none || !!(photo && photo.busy); });
    if (none) $("#p-add").textContent = $("#bb-add").textContent = tt.allOut;
    showQty();
    if (!picked) return;
    $("#p-size-err").textContent = "";
    $("#p-size-say").textContent = [tt.say(sName(s), FL.moneyText(s.price), tt.made(lead)), left].filter(Boolean).join(". ");
    const at = s.images ? imgsOf(p).indexOf(s.images[0]) : -1;
    if (at > -1) showPhoto(at);
  }
  /* no more pieces than are ready of this size */
  function showQty() {
    const s = chosen(), most = s && Number.isFinite(s.stock) ? s.stock : Infinity;
    qty = Math.max(1, Math.min(qty, most));
    $("#p-qty").textContent = FL.num(qty);
    $("#p-plus").disabled = qty >= most;
  }
  /* the size is asked for by name, and the choice comes into view with the keyboard on it */
  function needSize(quiet) {
    const first = $("#p-sizes input:not(:disabled)");
    if (!quiet) $("#p-size-err").textContent = t().sizeNeed;
    $("#p-sizes").scrollIntoView({ block: "center" });
    (first || $("#p-sizes")).focus({ preventScroll: true });
  }
  /* another part of the page (a scene, a family look) wants this very product in the bag */
  FL.askSize = pid => {
    if (!product || pid !== product.id || !$("#p-sizes")) return false;
    const over = $$("dialog[open]"), last = over[over.length - 1];
    /* asked from a card over the page: on a phone the page behind it can't be reached. After its own "close", which takes the focus back */
    if (last) last.addEventListener("close", () => needSize(), { once: true }); else needSize();
    over.forEach(d => d.close());
    return true;
  };
  /* what is chosen here counts wherever this product is added from */
  FL.pickedSize = pid => product && pid === product.id ? size : 0;

  /* the catalogue was read again (FL.setProducts): the page is drawn from today's product, with what she typed. A size that is gone is asked for again */
  const TYPED = ["#p-colors", "#p-card", "#cs-l", "#cs-w", "#cs-color", "#cs-notes"];
  function follow() {
    const typed = TYPED.map(s => $(s) ? $(s).value : ""), open = $("#p-cs") && $("#p-cs").open;
    product = FL.prodOf(id);
    if (!(sizeOf(product, size) || {}).ok) size = 0;
    if (!product) { renderNotFound(); return; }
    renderProduct();
    TYPED.forEach((s, i) => { if (typed[i] && $(s)) $(s).value = typed[i]; });
    if (open && $("#p-cs")) { $("#p-cs").open = true; $("#cs-l").oninput(); }
  }

  function bindSizes() {
    if (!sizesOf(product)) return;
    $$("#p-sizes input").forEach(r => r.onchange = () => { size = +r.value; showSize(true); });
    showSize();
  }

  /* the digits of any keyboard: ١٢٠٫٥ and 120,5 are 120.5; what is not a number is NaN */
  const sideOf = el => { const v = el.value.trim().replace(/[٠-٩]/g, d => d.charCodeAt(0) - 0x660).replace(/[٫,]/, "."); return /^\d+(\.\d+)?$/.test(v) ? Math.round(v * 100) / 100 : NaN; };
  /* a special size: its price as she types when the shop sells it by area, otherwise a word on how the price comes. extra(): the colours, card and photo above */
  function bindCustomSize(extra) {
    const c = product.customSize, box = $("#p-cs"); if (!box) return;
    const l = $("#cs-l"), w = $("#cs-w"), tt = t(), sides = [[l, tt.csL, "l", c.minL, c.maxL], [w, tt.csW, "w", c.minW, c.maxW]];
    const good = ([el, , k]) => csFits({}, { l: 1, w: 1, [k]: sideOf(el) }) && csFits(c, Object.assign({ l: c.minL || 1, w: c.minW || 1 }, { [k]: sideOf(el) }));
    const price = () => { const n = sides.every(good) ? areaPrice(c, sideOf(l), sideOf(w)) : null; $("#cs-price").innerHTML = c.mode !== "area" ? tt.csQuote : n === null ? tt.csWait : `${tt.csPrice}: <span class="price">${priceBoth(n)}</span>`; };
    const add = () => {
      const bad = sides.find(s => !good(s));
      sides.forEach(s => { const no = !good(s); s[0].closest(".field").classList.toggle("invalid", no); s[0].setAttribute("aria-invalid", no); });
      $("#cs-err").textContent = bad ? tt.csBad(bad[1], tt.between(bad[3], bad[4] || (bad[3] || sideOf(bad[0]) > 1000 ? 1000 : 0))) : "";
      if (bad) { bad[0].focus(); return; }
      const [colors, card, more] = extra();
      if (addToCart(product.id, qty, colors, card, Object.assign(more, { cs: { l: sideOf(l), w: sideOf(w), color: $("#cs-color").value.trim(), notes: $("#cs-notes").value.trim() } }))) FL.openCart();
    };
    sides.forEach(([el]) => { el.oninput = () => { el.closest(".field").classList.remove("invalid"); el.removeAttribute("aria-invalid"); $("#cs-err").textContent = ""; price(); }; el.onkeydown = e => { if (e.key === "Enter") { e.preventDefault(); add(); } }; });
    $("#cs-add").onclick = add;
    price();
  }

  function renderNotFound() {
    document.title = t().nfTitle + " | " + brandName();
    setMeta('meta[name="robots"]', "noindex");
    document.getElementById("ld-product")?.remove();
    $("#pdp").innerHTML = `<div class="pdp-nf"><img src="assets/img/deco/gift-box.svg" alt="" width="90" height="90">
      <h1>${t().nfTitle}</h1><p class="muted">${t().nfText}</p><a class="btn btn-dark" href="${home("#shop")}">${t().nfCta}</a></div>`;
    $("#related").hidden = true; barIO?.disconnect(); document.body.classList.remove("has-buybar");
  }

  function renderProduct() {
    const p = product, imgs = imgsOf(p), tt = t(), many = imgs.length > 1, name = pName(p);
    idx = Math.min(idx, imgs.length - 1);
    const desc = L() === "ar" ? p.dAr : p.dEn;
    setSeo(p, name, desc, imgs);
    const acc = (title, body, open) => `<details${open ? " open" : ""}><summary>${title}<i></i></summary><div class="faq-a">${body}</div></details>`;
    const notes = tt.notes(FL.catalog.settings.depositPercent);
    $("#pdp").innerHTML = `
      <nav class="crumbs" aria-label="${L() === "ar" ? "مسار الصفحة" : "Breadcrumb"}"><ol>
        <li><a href="${home("#shop")}">${tt.home}</a></li>
        <li><a href="${FL.catUrl(p.cat)}">${esc(tx(catOf(p.cat)))}</a></li>
        <li aria-current="page">${esc(name)}</li></ol></nav>
      <div class="pdp">
        <div class="pdp-gallery" role="group" aria-roledescription="carousel" aria-label="${tt.gallery}" tabindex="0" id="g">
          <div class="g-main">
            <div class="g-track" id="g-track">${imgs.map((src, i) => `<div class="g-slide" role="group" aria-roledescription="slide" aria-label="${tt.of(i + 1, imgs.length)}" data-i="${i}">
              <img src="${src}" ${srcset(src) ? `srcset="${srcset(src)}" sizes="(max-width:767px) 100vw, 560px"` : ""} alt="${esc(photoAlt(p, src, i))}" ${i ? 'loading="lazy"' : 'fetchpriority="high"'} width="800" height="1000" draggable="false" onerror="window.FL&&FL.imgFallback(this)"></div>`).join("")}</div>
            ${many ? `<button class="g-btn g-prev" type="button" aria-label="${tt.prev}">${chev}</button><button class="g-btn g-next" type="button" aria-label="${tt.next}">${chev}</button>
            <span class="g-count" aria-hidden="true" id="g-count"></span>
            <span class="g-dots" aria-hidden="true" id="g-dots">${imgs.map(() => "<i></i>").join("")}</span>` : ""}
            ${p.best ? `<span class="badge">${u().best}</span>` : ""}
          </div>
          ${many ? `<ul class="g-thumbs" aria-label="${tt.thumbs}">${imgs.map((src, i) => `<li><button type="button" data-t="${i}" aria-label="${tt.of(i + 1, imgs.length)}" aria-current="${i === idx}"><img src="${small(src)}" alt="" loading="lazy" width="120" height="150" onerror="window.FL&&FL.imgFallback(this)"></button></li>`).join("")}</ul>` : ""}
        </div>
        <div class="pdp-info">
          <p class="eyebrow dark">${esc(tx(catOf(p.cat)))}</p>
          <div class="pdp-title"><h1>${esc(name)}</h1>${FL.heartHTML(p.id, name)}</div>
          <p class="price pdp-price">${priceHTML(p, { both: true })}</p>
          <p class="pdp-made">${tt.made(p.leadDays)}</p>
          <p class="muted pdp-desc">${esc(desc)}</p>${measuresHTML(p)}
          <div class="pdp-form">
            ${sizesHTML(p)}${p.id === MONTH_PID ? `<label class="field"><span>${tt.month}</span><select id="p-month"><option value="0">${tt.monthPh}</option>${FL.MONTHS.map((_, i) => `<option value="${i + 1}"${month === i + 1 ? " selected" : ""}>${esc(monthText(i + 1))}</option>`).join("")}</select></label>` : ""}
            <label class="field"><span>${tt.colors}</span><input id="p-colors" type="text" placeholder="${tt.colorsPh}"></label>
            <label class="field"><span>${tt.card}</span><input id="p-card" type="text" maxlength="160"></label>
            ${FRAME_CATS.includes(p.cat) ? `<label class="field"><span>${p.cat === "frames" ? tt.photo : tt.photo1}</span><input id="p-photo" type="file" accept="image/*"></label><small class="muted" id="p-photo-status" role="status" aria-live="polite"></small>${p.cat === "frames" ? "" : `<small class="muted">${tt.photoMore}</small>`}` : ""}
            <div class="qty-row">
              <div class="qty" role="group" aria-label="${tt.qty}"><button type="button" id="p-minus" aria-label="${u().dec}">−</button><output id="p-qty" aria-live="polite">${FL.num(qty)}</output><button type="button" id="p-plus" aria-label="${u().inc}">+</button></div>
              <button class="btn btn-dark grow" type="button" id="p-add">${tt.add}</button>
            </div>
            <button class="btn btn-outline wide" type="button" id="p-wa"><svg class="wa" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12a8 8 0 0 1-11.8 7L4 20l1.1-4A8 8 0 1 1 20 12Z"/><path d="M9 9.5c.3 1.6 1.9 3.6 4 4.5l1.2-1.1 1.8.8c-.2 1-1 1.6-2 1.5-3-.3-6-3.4-6.2-6.2 0-1 .6-1.7 1.5-1.9l.8 1.8Z"/></svg>${tt.wa}</button>
          </div>${csHTML(p)}
          <button class="btn-text" type="button" id="p-share"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V3m0 0L8 7m4-4 4 4M5 12v8h14v-8"/></svg>${tt.share}</button>
          <div class="faq-list pdp-acc">
            ${acc(tt.accOrder, `<ul class="pdp-notes"><li>${notes[0]}</li><li>${notes[1]}</li></ul>`, true)}
            ${acc(tt.accShip, `<p>${tt.ship}</p><p${sizesOf(p) ? ' id="p-time"' : ""}>${tt.time(p.leadDays)}</p>`)}
            ${acc(tt.accCare, `<p>${tt.care}</p>`)}
          </div>
        </div>
      </div>
      <div class="buybar" id="buybar" hidden>
        <div class="buybar-txt"><b>${esc(name)}</b><span class="price">${priceHTML(p, { old: false })}</span></div>
        <button class="btn btn-dark" type="button" id="bb-add">${tt.add}</button>
      </div>`;
    bindGallery(imgs.length);
    FL.$$("#pdp [data-fav]").forEach(b => b.onclick = () => FL.toggleFav(b.dataset.fav));
    $("#p-plus").onclick = () => $("#p-qty").textContent = FL.num(++qty);
    $("#p-minus").onclick = () => $("#p-qty").textContent = FL.num(qty = Math.max(1, qty - 1));
    const mo = $("#p-month"); if (mo) mo.onchange = () => { month = +mo.value; };
    const colorsLine = () => [mo && month ? monthText(month) : "", $("#p-colors").value.trim()].filter(Boolean).join(" · ");
    const photoOf = () => photo && photo.path ? { photo: photo.path } : photo && photo.failed ? { photoLater: true } : {};
    const add = () => {
      if (sizesOf(p) && !size) { needSize(); return false; }
      return addToCart(p.id, qty, colorsLine(), $("#p-card").value.trim(), Object.assign(photoOf(), size ? { size } : {}));
    };
    $("#p-add").onclick = $("#bb-add").onclick = add;
    if (sizesOf(p)) { $("#p-plus").onclick = () => { qty++; showQty(); }; $("#p-minus").onclick = () => { qty--; showQty(); }; }
    bindSizes();
    bindCustomSize(() => [colorsLine(), $("#p-card").value.trim(), photoOf()]);
    watchBuyBar();
    /* "order it now" puts the piece in the bag and opens it: the bag form is the one way to order, so every order is registered */
    $("#p-wa").onclick = () => { if (add()) FL.openCart(); };
    bindPhoto();
    $("#p-share").onclick = async () => {
      const url = pageUrl(p), title = `${pName(p)} | ${brandName()}`;
      try {
        if (navigator.share) await navigator.share({ title, url });
        else { await navigator.clipboard.writeText(url); toast(t().copied); }
      } catch (e) { if (e?.name !== "AbortError") { try { await navigator.clipboard.writeText(url); toast(t().copied); } catch {} } }
    };
    renderRelated();
  }

  /* ---------- gallery: native scroll-snap track (swipe), thumbs, arrows, keys ---------- */
  function bindGallery(n) {
    showPhoto = () => {};
    if (n < 2) return;
    const g = $("#g"), track = $("#g-track"), slides = $$(".g-slide", track);
    const setActive = i => {
      idx = i;
      $$(".g-thumbs button", g).forEach((b, j) => b.setAttribute("aria-current", j === i));
      $("#g-count").textContent = `${i + 1} / ${n}`;
      $$("#g-dots i", g).forEach((d, j) => d.classList.toggle("on", j === i));
      $(".g-prev", g).disabled = i === 0; $(".g-next", g).disabled = i === n - 1;
      slides.forEach((s, j) => s.toggleAttribute("aria-hidden", j !== i));
    };
    const go = (i, smooth = true) => {
      i = Math.max(0, Math.min(n - 1, i));
      track.scrollTo({ left: (L() === "ar" ? -1 : 1) * i * track.clientWidth, behavior: smooth && !matchMedia("(prefers-reduced-motion: reduce)").matches ? "smooth" : "instant" });
      setActive(i);
    };
    let tm;
    track.addEventListener("scroll", () => { clearTimeout(tm); tm = setTimeout(() => {
      const i = Math.round(Math.abs(track.scrollLeft) / track.clientWidth);
      if (i !== idx && i < n) setActive(i);
    }, 60); }, { passive: true });
    $(".g-prev", g).onclick = () => go(idx - 1);
    $(".g-next", g).onclick = () => go(idx + 1);
    $$(".g-thumbs button", g).forEach(b => b.onclick = () => go(+b.dataset.t));
    // logical direction: "next" is toward the inline end (left in RTL)
    g.addEventListener("keydown", e => {
      const rtl = L() === "ar", k = e.key;
      if (k === "ArrowRight") go(idx + (rtl ? -1 : 1)); else if (k === "ArrowLeft") go(idx + (rtl ? 1 : -1));
      else if (k === "Home") go(0); else if (k === "End") go(n - 1); else return;
      e.preventDefault();
    });
    showPhoto = go;
    go(idx, false);
  }

  /* small screens: once the main add button scrolls out of view, a slim bar keeps price and add-to-bag in reach */
  let barIO;
  function watchBuyBar() {
    barIO?.disconnect();
    const bar = $("#buybar"), btn = $("#p-add");
    if (!bar || !btn || !("IntersectionObserver" in window)) return;
    barIO = new IntersectionObserver(([e]) => {
      const show = !e.isIntersecting && e.boundingClientRect.top < 0;
      bar.hidden = !show; document.body.classList.toggle("has-buybar", show);
    });
    barIO.observe(btn);
  }

  function renderRelated() {
    const list = related();
    $("#related").hidden = !list.length;
    $("#rel-eyebrow").textContent = t().relEye;
    $("#rel-title").textContent = t().related;
    $("#rel-grid").innerHTML = list.map((p, i) => cardHTML(p, i)).join("");
    bindCards($("#rel-grid"));
  }

  function render() {
    applyI18n(); renderPromo(); renderGov(); renderCart();
    product ? renderProduct() : renderNotFound();
  }

  function start() {
    product = FL.prodOf(id);
    size = ((sizesOf(product) || []).find(s => s.def && s.ok) || {}).id || 0;
    if (document.body.dataset.product) given = { lang: document.documentElement.lang, alts: Object.fromEntries($$("#pdp .g-slide img").map(x => [x.getAttribute("src"), x.alt])) };
    initCommon(render);
    if (product) FL.tell("product", product.id);
    FL.initSearch(); FL.initAccount();
    render();
    FL.onCatalog = follow;
    /* sent here by a card's add button, to choose the size */
    if (location.hash === "#sizes" && $("#p-sizes")) needSize(true);
  }

  Promise.all([FL.loadCatalog(), FL.domReady()]).then(start, FL.showLoadError);
})();
