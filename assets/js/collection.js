/* Floréa category, occasion and family pages ([en/]collections/<slug>/, [en/]occasions/<id>/, [en/]family/, written by backend StorePages):
   the products are already in the HTML. This adds the bag, search and favourites, and brings each card up to date
   with the catalog: today's price, the heart and the add button. */
(() => {
  const FL = window.FL, { $, $$, u, pName, priceHTML, heartHTML, quickHTML, bindCards, applyI18n, renderCart, renderPromo, renderGov, initCommon } = FL;
  const draw = () => { applyI18n(); renderPromo(); renderGov(); renderCart(); };

  function liveCards() {
    $$(".col-grid").forEach(grid => {
      const ids = grid.dataset.ids.split(",");
      $$(".card", grid).forEach((card, i) => {
        const p = FL.catalog.products.find(x => x.id === ids[i]);
        if (!p) { card.hidden = true; return; } /* taken off the shop since the page was written */
        $(".price", card).innerHTML = priceHTML(p);
        if ($(".fav", card)) return;
        $(".card-media", card).insertAdjacentHTML("beforeend", (p.new ? `<span class="badge">${u().isNew}</span>` : p.best ? `<span class="badge">${u().best}</span>` : "") + heartHTML(p.id, pName(p)));
        $(".card-buy", card).insertAdjacentHTML("beforeend", quickHTML(p));
      });
      bindCards(grid);
    });
    /* a family bundle's page: this store's own part goes in the bag */
    $$("[data-part]").forEach(b => { b.hidden = !FL.prodOf(b.dataset.part); b.onclick = () => FL.addToCart(b.dataset.part, +b.dataset.qty || 1); });
  }

  Promise.all([FL.loadCatalog(), FL.domReady()]).then(() => { initCommon(draw); FL.initSearch(); FL.initAccount(); draw(); liveCards(); },
    /* no catalog: the page stays as written, only the buttons that need it go (the language link is a plain link) */
    () => ["#cart-btn", "#search-btn", "#fav-btn", "#menu-btn", "#acct-btn", "#wa-float", "#wa-foot"].forEach(s => { const b = $(s); if (b) b.hidden = true; }));
})();
