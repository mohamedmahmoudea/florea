/* Floréa search + favourites.
   Logic (FL.normalize, FL.search, FL.favs, FL.toggleFav) has no DOM access at load time so tests can run it in a vm.
   UI (FL.initSearch) is called by each page after initCommon(); all visible strings live in common.js (UI / EN). */
(() => {
  const FL = window.FL = window.FL || {};
  const KEY = "fl-favs";

  /* ---------- text normalisation ---------- */
  /* strips tashkeel and tatweel, folds alef forms, alef maqsura and taa marbuta, lower-cases, collapses spaces,
     and drops a leading definite article (ال) from words longer than 3 letters, on the query and the products alike */
  const normalize = s => String(s == null ? "" : s)
    .replace(/[\u064B-\u065F\u0670\u0640]/g, "")
    .replace(/[\u0622\u0623\u0625\u0671]/g, "\u0627")
    .replace(/\u0649/g, "\u064A")
    .replace(/\u0629/g, "\u0647")
    .toLowerCase()
    .replace(/\s+/g, " ")
    .trim()
    .split(" ").map(w => w.length > 3 ? w.replace(/^\u0627\u0644/, "") : w).join(" ");

  /* a query word also matches these alternatives (normalised forms): colloquial words and category plurals -> the word used in product names */
  // synonyms:begin
  const SYN = {
    "لمبه": ["اباجوره"], "لمبات": ["اباجوره"], "اباجورات": ["اباجوره"],
    "هدايا": ["هديه"], "ورود": ["ورد"], "بوكيهات": ["بوكيه"], "براويز": ["برواز"], "شالات": ["شال"], "دباديب": ["دبدوب"], "ميداليات": ["ميداليه"], "زرع": ["اصيص"], "قصاري": ["اصيص"], "اوركيدا": ["اوركيد"], "لاڤندر": ["لافندر"],
    "كوفيه": ["سكارف"], "كوفيات": ["سكارف"], "سكارفات": ["سكارف"], "قفاز": ["جوانتي"], "جوانتيات": ["جوانتي"], "شنط": ["شنطه"], "جرابات": ["جراب"], "قران": ["مصحف"], "طاقيه": ["ايس"],
    "وسام": ["ميداليه"], "اوسمه": ["ميداليه"], "توكه": ["كليب", "فيونكه", "توك"], "كليبات": ["كليب"], "فواصل": ["فاصل"], "بروشات": ["بروش"], "توزيعات": ["توزيعه"], "حروف": ["حرف"], "فراشات": ["فراشه"], "بيبي": ["مولود"]
  };
  // synonyms:end
  const alternatives = w => {
    const alts = [w].concat(SYN[w] || []);
    if (/^[a-z]{4,}s$/.test(w)) alts.push(w.slice(0, -1), w.slice(0, -2)); /* frames -> frame, boxes -> box */
    return alts;
  };

  /* every word of the query must appear (or one of its alternatives) in the name, description or category (either language) */
  const haystacks = new WeakMap();
  const hay = p => {
    let h = haystacks.get(p);
    if (!h) {
      const c = FL.catalog && FL.catalog.categories ? FL.catalog.categories.find(x => x.id === p.cat) : null;
      haystacks.set(p, h = normalize([p.ar, p.en, p.dAr, p.dEn, c && c.ar, c && c.en].join(" ")));
    }
    return h;
  };
  function search(query) {
    const q = typeof query === "string" ? normalize(query) : "";
    if (!q || !FL.catalog) return [];
    const words = q.split(" ").map(alternatives);
    return FL.catalog.products.filter(p => { const h = hay(p); return words.every(alts => alts.some(a => h.includes(a))); });
  }

  /* ---------- favourites ---------- */
  const store = () => { try { return window.localStorage; } catch { return null; } };
  function readFavs() {
    try {
      const a = JSON.parse(store().getItem(KEY) || "[]");
      return new Set(Array.isArray(a) ? a.filter(x => typeof x === "string") : []);
    } catch { return new Set(); }
  }
  const favs = readFavs();
  /* a signed-in account (account.js) keeps its copy in step through FL.onFavsSave */
  const saveFavs = () => { try { store().setItem(KEY, JSON.stringify([...favs])); } catch { /* private mode: keep in memory */ } if (FL.onFavsSave) FL.onFavsSave(); };
  /* replaces the whole list (an account's copy arriving from another device), then redraws every heart */
  function setFavs(ids) {
    favs.clear();
    ids.forEach(id => { if (typeof id === "string") favs.add(id); });
    saveFavs();
    if (FL.syncFavs) FL.syncFavs();
  }
  function toggleFav(id) {
    const on = !favs.has(id);
    if (on) favs.add(id); else favs.delete(id);
    saveFavs();
    if (FL.onFavChange) FL.onFavChange(id, on);
    return on;
  }

  /* favourite products that still exist in the catalog (stored ids of discontinued products are ignored) */
  const favProducts = () => FL.catalog ? FL.catalog.products.filter(p => favs.has(p.id)) : [];

  Object.assign(FL, { normalize, search, favs, toggleFav, setFavs, favProducts, isFav: id => favs.has(id) });

  /* ---------- UI ---------- */
  function initSearch() {
    const { $, $$, esc, u, pName, tx, catOf, prodOf, small, imgsOf, heartHTML: heart } = FL;
    let dlg = null, mode = "search", opener = null, timer = 0;

    const item = p => `<li class="s-item"><a class="s-link" href="${FL.productUrl(p.id)}">
      <img src="${esc(small(imgsOf(p)[0]))}" alt="" width="64" height="80" loading="lazy" onerror="window.FL&&FL.imgFallback(this)">
      <span class="s-txt"><b>${esc(pName(p))}</b><small>${esc(tx(catOf(p.cat)))}</small><span class="price">${FL.priceHTML(p, { old: false })}</span></span></a>${heart(p.id, pName(p))}</li>`;

    const empty = (msg, cta) => `<div class="s-empty"><img src="assets/img/empty-wishlist.svg" alt="" width="160" height="160"><p aria-hidden="true">${esc(msg)}</p>${cta ? `<a class="btn btn-dark" href="${FL.home("#shop")}">${esc(u().emptyCta)}</a>` : ""}</div>`;

    function build() {
      dlg = document.createElement("dialog");
      dlg.className = "sdlg"; dlg.id = "search-dialog";
      dlg.innerHTML = `<div class="sdlg-head"><h2 id="s-title"></h2><button class="icon-btn" type="button" id="s-close"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>
        <div class="sdlg-field"><input id="s-input" type="search" autocomplete="off" enterkeyhint="search"></div>
        <p class="s-count muted" id="s-count" role="status" aria-live="polite"></p>
        <div class="s-body" id="s-body"></div>`;
      document.body.appendChild(dlg);
      $("#s-close", dlg).onclick = () => dlg.close();
      dlg.addEventListener("click", e => { if (e.target === dlg) dlg.close(); });
      dlg.addEventListener("close", () => { clearTimeout(timer); if (opener) opener.focus({ preventScroll: true }); opener = null; });
      $("#s-input", dlg).addEventListener("input", () => { clearTimeout(timer); timer = setTimeout(renderBody, 150); });
      /* a search field swallows the first Esc to clear itself; here Esc always closes the dialog */
      $("#s-input", dlg).addEventListener("keydown", e => {
        if (e.key === "Escape") { e.preventDefault(); dlg.close(); }
        else if (e.key === "Enter") { clearTimeout(timer); renderBody(); }
      });
      dlg.addEventListener("click", e => {
        const b = e.target.closest("[data-fav]");
        if (b) {
          const inList = mode === "favs" && $("#s-body", dlg).contains(b), idx = inList ? $$("#s-body [data-fav]", dlg).indexOf(b) : -1;
          toggleFav(b.dataset.fav); /* re-renders the list, which drops the focused heart */
          if (inList) {
            const hearts = $$("#s-body [data-fav]", dlg);
            (hearts[Math.min(idx, hearts.length - 1)] || $("#s-close", dlg)).focus();
          }
        }
        else if (e.target.closest("a")) dlg.close(); /* same-page links (#shop) must not leave the modal open */
      });
    }

    function renderChrome() {
      const inp = $("#s-input", dlg);
      $("#s-title", dlg).textContent = mode === "favs" ? u().favTitle : u().searchTitle;
      $("#s-close", dlg).setAttribute("aria-label", u().close);
      dlg.setAttribute("aria-labelledby", "s-title");
      inp.placeholder = u().searchPh; inp.setAttribute("aria-label", u().searchTitle);
      $(".sdlg-field", dlg).hidden = mode === "favs";
    }

    function renderBody() {
      const body = $("#s-body", dlg), count = $("#s-count", dlg);
      let list, msg = "";
      if (mode === "favs") {
        list = favProducts();
        if (!list.length) msg = empty(u().favEmpty, true);
      } else {
        const q = $("#s-input", dlg).value;
        if (!normalize(q)) { body.innerHTML = `<p class="s-hint muted">${esc(u().searchHint)}</p>`; count.textContent = ""; count.classList.remove("sr"); return; }
        list = search(q);
        if (!list.length) msg = empty(u().noResults, true);
      }
      /* the count line is the live region: it also carries the empty-state text so screen readers announce it */
      count.textContent = list.length ? u().count(list.length) : (mode === "favs" ? u().favEmpty : u().noResults);
      count.classList.toggle("sr", !list.length);
      /* favourites of a guest: offer an account so they follow her to any device (account.js) */
      body.innerHTML = msg || `<ul class="s-list">${list.map(item).join("")}</ul>${mode === "favs" && FL.accountNudge ? FL.accountNudge() : ""}`;
    }

    function open(m, btn) {
      if (!dlg) build();
      mode = m; opener = btn || document.activeElement;
      renderChrome();
      if (m === "search") $("#s-input", dlg).value = "";
      renderBody();
      if (!dlg.open) dlg.showModal();
      if (m === "search") $("#s-input", dlg).focus();
    }

    /* keeps every heart on the page, the header count and an open favourites list in step */
    function sync() {
      $$("[data-fav]").forEach(b => b.setAttribute("aria-pressed", favs.has(b.dataset.fav)));
      const n = favProducts().length, c = $("#fav-count");
      if (c) { c.hidden = !n; c.textContent = FL.num ? FL.num(n) : n; }
      const fb = $("#fav-btn"), ar = FL.L() === "ar", base = ar ? FL.AR.aria_favs : FL.EN.favs;
      if (fb && base) fb.setAttribute("aria-label", n ? `${base} (${ar ? n.toLocaleString("ar-EG") : n})` : base);
      if (dlg && dlg.open && mode === "favs") renderBody();
    }
    FL.onFavChange = sync; FL.syncFavs = sync;

    $("#search-btn").onclick = e => open("search", e.currentTarget);
    $("#fav-btn").onclick = e => open("favs", e.currentTarget);
    sync();
  }
  FL.initSearch = initSearch;
})();
