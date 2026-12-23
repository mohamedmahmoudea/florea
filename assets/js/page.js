/* Floréa text pages (/faq/, /about/, /how-to-order/, /privacy/ and their English twins): the text is in the HTML, this adds the bag, search and favourites */
(() => {
  const FL = window.FL, { $, applyI18n, renderCart, renderPromo, renderGov, initCommon } = FL;
  const draw = () => { applyI18n(); renderPromo(); renderGov(); renderCart(); };
  Promise.all([FL.loadCatalog(), FL.domReady()]).then(() => { initCommon(draw); FL.initSearch(); FL.initAccount(); draw(); },
    /* no catalog: the text stays, only the buttons that need it go (the language link is a plain link) */
    () => ["#cart-btn", "#search-btn", "#fav-btn", "#menu-btn", "#acct-btn", "#wa-float", "#wa-foot"].forEach(s => { const b = $(s); if (b) b.hidden = true; }));
})();
