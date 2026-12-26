/* Floréa shared code: data helpers, i18n strings, cart, header. Used by every page.
   Loaded after data.js; the catalog arrives asynchronously (FL.loadCatalog), so nothing here reads FL.catalog at load time. */
(() => {
  const FL = window.FL;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const IMG = id => `assets/img/products/${id}-800.webp`;
  const small = src => src.replace(/-800\.webp$/, "-400.webp");
  const srcset = src => /-800\.webp$/.test(src) ? `${small(src)} 400w, ${src} 800w` : "";
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

  /* ---------- family of shops (docs/FAMILY.md) ----------
     family.js and its styles are asked for only when the dashboard has something to show (catalog settings.family), after the page has loaded.
     A code from a sister shop arrives as #family=F1.x.y: it is kept here at once, whatever the page, and leaves the address bar */
  const FAMILY_CODE = /^F1\.[\w-]+\.[\w-]+$/, VER = (/\?v=\d+/.exec((document.currentScript || {}).src || "") || [""])[0];
  const arrived = /^#family=(.+)$/.exec(location.hash);
  if (arrived) {
    let code = ""; try { code = decodeURIComponent(arrived[1]); } catch { /* not a code */ }
    if (code.length <= 400 && FAMILY_CODE.test(code)) { try { window.localStorage.setItem("fl-family", code); } catch { /* storage blocked */ } FL.familyArrived = true; }
    history.replaceState(null, "", location.pathname + location.search);
  }
  let family = null;
  const loadFamily = () => family = family || new Promise((ok, no) => {
    const css = document.createElement("link"), js = document.createElement("script");
    css.rel = "stylesheet"; css.href = "assets/css/family.css" + VER;
    js.src = "assets/js/family.js" + VER;
    css.onload = css.onerror = () => { js.onload = () => ok(FL.family); js.onerror = no; document.head.append(js); };
    if (document.querySelector('link[href^="assets/css/family.css"]')) css.onload(); else document.head.append(css);
  });
  const startFamily = () => {
    if (!FL.catalog.settings.family) return;
    /* a phone that is busy with the page's motion may never be idle: no longer than a second and a half */
    const go = () => (window.requestIdleCallback || setTimeout)(() => loadFamily().then(f => f.start()).catch(() => { /* the store is whole without it */ }), window.requestIdleCallback ? { timeout: 1500 } : 1);
    if (document.readyState === "complete") go(); else addEventListener("load", go, { once: true });
  };

  /* ---------- «كود الخصم الشهري» (docs/MONTHLY-CODE.md) ----------
     monthly.js and its styles are asked for only while the dashboard has it on (catalog settings.monthly: the live API alone sends it), after the
     page has loaded. An older cached order.js or account.js does not know the code, and then the page goes on without it. FL.monthlyTurn: offers wait (offer.js) */
  const startMonthly = () => {
    const m = FL.catalog.settings.monthly;
    if (!m || !FL.ordersKnowMonthly || !FL.accountKnowsMonthly) return;
    FL.monthlyTurn = !!(m.popup && m.popup.on && m.open);
    const load = () => {
      const css = document.createElement("link"), js = document.createElement("script");
      css.rel = "stylesheet"; css.href = "assets/css/monthly.css" + VER;
      js.src = "assets/js/monthly.js" + VER;
      js.onload = () => { if (FL.monthly) FL.monthly.start(); else FL.monthlyTurn = false; };
      css.onload = () => document.head.append(js);
      css.onerror = js.onerror = () => { FL.monthlyTurn = false; }; /* the store is whole without it */
      document.head.append(css);
    };
    const go = () => (window.requestIdleCallback || setTimeout)(load, window.requestIdleCallback ? { timeout: 1500 } : 1);
    if (document.readyState === "complete") go(); else addEventListener("load", go, { once: true });
  };

  /* ---------- visits and sales (docs/HOSTING.md) ----------
     measure.js is asked for only when the dashboard has a Meta or a Google number (catalog settings.tracking), after the page has
     loaded, and never on track.html, whose address carries an order's code. What happens before it arrives waits in FL.told */
  FL.told = [];
  const measured = () => !!(FL.catalog && FL.catalog.settings.tracking) && !document.body.classList.contains("track-page");
  const tell = (...e) => { if (measured()) FL.told.push(e); };
  const startMeasure = () => {
    if (!measured()) return;
    tell("page");
    const go = () => setTimeout(() => { const js = document.createElement("script"); js.async = true; js.src = "assets/js/measure.js" + VER; document.head.append(js); }, 0);
    if (document.readyState === "complete") go(); else addEventListener("load", go, { once: true });
  };
  /* the bag and the order form are one drawer: the checkout begins when the form is first touched, once a page until that bag is ordered */
  let checkingOut = false;
  /* a line with a size says its own price (null: priced on WhatsApp); every other line is the product at its price, as before */
  const told = l => Object.assign({ id: l.id, qty: l.qty }, l.size || l.cs ? { price: linePrice(l), size: l.cs ? u().special : sName(sizeOf(prodOf(l.id), l.size)) } : {});
  const tellCheckout = () => { if (checkingOut || !state.cart.length) return; checkingOut = true; tell("checkout", state.cart.map(told)); };
  /* order.js: the server has registered it. Called before the bag is emptied and before the page may leave for WhatsApp */
  const tellOrder = (code, json) => { checkingOut = false; tell("bought", code, state.cart.map(told), (json.items_total || 0) - (json.family_discount || 0) - (json.monthly_discount || 0)); };

  /* ---------- i18n ---------- */
  const BRAND = window.FLOREA.brand;
  const SLOGAN = { ar: "ورد يزهر للأبد", en: "Forever in Bloom" };
  const EN = {
    skip: "Skip to content", menu: "Menu", cart: "Gift bag", search: "Search", favs: "Favourites", scheme: "Dark mode",
    promo: "Offers", mainnav: "Main navigation", logo: "Floréa", dots: "Hero slides", down: "Scroll down", prev: "Previous", next: "Next",
    workshop: "From the workshop", links: "Links", wa: "WhatsApp", ig: "Instagram", close: "Close",
    nav_shop: "Shop", nav_occasions: "Occasions", nav_custom: "Design yours", nav_story: "Our story", nav_faq: "FAQ", nav_guides: "Guides", nav_how: "How to order", nav_track: "Track your order", nav_privacy: "Privacy",
    m_bouquets: "Bouquets", m_accessories: "Accessories", m_medals: "Award medals", "m_crochet-all": "Crochet", "m_gifts-all": "Gifts & boxes", m_all: "See all", subs: "Groups",
    g_small: "Small", g_medium: "Medium", g_large: "Large", g_box: "Box & basket", g_mix: "Roses & tulips",
    g_hair: "Hair accessories", g_keys: "Keyrings", g_brooches: "Brooches & wristbands", g_favors: "Bookmarks & favours",
    g_graduation: "Graduation", g_quran: "Quran completion", g_sports: "Sports days", g_named: "Name & date",
    "c_photo-bouquets": "Photo bouquets", c_winter: "Scarves & mitts", c_bags: "Bags & pouches", c_books: "Book covers & marks", c_shawls: "Shawls", c_plush: "Plushies", c_crochet: "Crochet flowers", "c_gift-boxes": "Gift boxes", c_frames: "Frames", c_pots: "Potted flowers", c_lamps: "Lamps",
    hero_eyebrow: "Handmade flowers, crochet & gifts in Egypt",
    hero_title: "Forever <em>in Bloom</em>",
    hero_sub: "Flowers that never wilt, shaped by hand, and accessories, medals and crochet shawls in your colours.",
    hero_cta: "Explore the gifts", hero_cta2: "Choose your details",
    t1: "Handmade", t1s: "Each piece is made when you order", t2: "Your colours, your words", t2s: "Pick the palette, write the card",
    t3: "Chenille & crochet", t3s: "They don't wilt like fresh flowers", t4: "Shipping by governorate", t4s: "Choose yours at checkout; we confirm details on WhatsApp",
    cats_eyebrow: "Shop by kind", cats_title: "Handmade bouquets and gifts that feel like them",
    cats: "Shop by kind", shop_title: "Most loved", shop_note: "Prices in Egyptian pounds. Every piece can be made in your colours.",
    new_eyebrow: "Just in", new_title: "Roses, accessories and medals", new_sub: "Bouquets in every size, hair clips and letter keyrings, and medals for graduations, Quran completion and sports days. All in your colours.", sort: "Sort gifts",
    lamp_eyebrow: "Flower lamps", lamp_title: "Switch it on", lamp_sub: "A flower on the bedside table by day, a warm, quiet light by night.", lamp_cta: "See all the lamps", lamp_switch: "Lamp light", lamp_pick: "Choose a lamp",
    ph_eyebrow: "Photo bouquets", ph_title: "A flower bouquet with your photos", ph_sub: "Send us your pictures. We print them and set them between chenille flowers in one bouquet.", ph_all: "All photo bouquets",
    bloom: "Watch the flower open", mk_eyebrow: "From wire to flower", mk_title: "How we make chenille flowers", mk_sub: "Every petal is a chenille stem we bend by hand, so no two flowers are exactly alike.",
    mk1: "Choose the colour", mk1p: "Chenille stems in the shades you love.", mk2: "Bend the petals", mk2p: "One at a time, by hand.",
    mk3: "Build the flower", mk3p: "Heart, stem and leaves.", mk4: "Wrap the bouquet", mk4p: "Paper, ribbon and a card in your words.",
    da_eyebrow: "Everyday crochet", da_title: "Crochet to wear and carry", da_sub: "Scarves, mitts, bags and book covers, stitch by stitch, in the colours you love.",
    mo_eyebrow: "Birth month flowers", mo_title: "Every month has its flower", mo_sub: "Pick their birth month to see the flower and what it stands for.", mo_pick: "Choose a month", mo_cta: "Order it as a bouquet",
    occ_eyebrow: "Tell us the moment. We'll do the rest.", occ_title: "Gifts for graduations, engagements and birthdays",
    cu_eyebrow: "Your idea, made by hand", cu_title: "Design a gift in your colours and words", cu_sub: "Pick the kind, the colours and the words on the card. We'll send you a design preview before we start.",
    cu_type: "Kind of gift", cu_colors: "Colours (up to 3)", cu_occ: "Occasion", cu_msg: "Card message",
    cu_msg_ph: "e.g. Happy birthday to my favourite person 🤍", cu_send: "Add my design to the bag", cu_pv_default: "A few words make it yours…",
    how_eyebrow: "How to order", how_title: "Four steps to their door",
    s1: "Choose your gift", s1p: "From the shop, or design one in your colours.", s2: "Send us the order", s2p: "One tap sends every detail to us on WhatsApp.",
    s3: "Confirm with a deposit", s3p: "50% now, the rest on delivery. We confirm the other details with you on WhatsApp.", s4: "Receive and smile", s4p: "We confirm the delivery date and method with you on WhatsApp.",
    how_more: "Ordering, deposit and shipping in full",
    st_eyebrow: "Our story", st_title: "Someone in every fold",
    st_p1: `${BRAND.en} started with a simple idea: the right little detail can make a gift mean something. You bring the idea and we shape it by hand into a bouquet, a medal, a frame or a keepsake that fits one person.`,
    st_more: "More about us",
    st_cta: "See our work on Instagram",
    faq_eyebrow: "Before you ask", faq_title: "Questions about chenille and crochet flowers", faq_sub: "Can't find your question? Message us on WhatsApp.", faq_more: "All questions and answers",
    cta_title: "Someone on your mind right now?", cta_sub: "Tell us who and what for, and we'll suggest a gift that feels like them.", cta_wa: "Chat on WhatsApp", cta_ig: "Instagram",
    f_about: "Forever in Bloom. Handmade flowers & personalized gifts in Egypt, made to order.", f_sister: "Our sister bookshop: Rafeeq", f_made: "Designed & developed by", f_maker: "Mohamed Mahmoud",
    m_colors: "Colours you'd like (optional)", m_colors_ph: "e.g. pink and white", m_card: "Card message (optional)",
    add: "Add to bag", order_now: "Order it now on WhatsApp",
    cart_title: "Gift bag", subtotal: "Total", ship_note: "Shipping depends on the governorate and is confirmed with you.",
    f_name: "Name", f_phone: "Mobile number", kept: "We keep what you type here so we can help if you do not finish.", f_email: "Email (optional)", f_email_h: "So we can send you the order confirmation.", f_gov: "Governorate", f_date: "Needed by (optional)", f_notes: "Notes",
    send_wa: "Send order on WhatsApp", copy_ig: "Copy order for Instagram",
    account: "My account", f_pass: "Save my details and create an account (optional)",
    f_pass_h: "Choose a password of 8 or more characters and we'll create an account to follow your orders and favourites on any device."
  };
  /* birth month flowers: [month ar, month en, flower ar, flower en, meaning ar, meaning en] */
  const MONTHS = [
    ["يناير", "January", "قرنفل", "Carnation", "حب وتقدير", "Love and admiration"],
    ["فبراير", "February", "بنفسج", "Violet", "وفاء وإخلاص", "Faithfulness"],
    ["مارس", "March", "نرجس أصفر", "Daffodil", "بداية جديدة", "New beginnings"],
    ["أبريل", "April", "ديزي", "Daisy", "براءة وصفا", "Innocence and joy"],
    ["مايو", "May", "زنبق الوادي", "Lily of the valley", "سعادة راجعة", "Happiness returning"],
    ["يونيو", "June", "ورد", "Rose", "حب", "Love"],
    ["يوليو", "July", "دلفينيوم", "Larkspur", "قلب مفتوح", "An open heart"],
    ["أغسطس", "August", "جلاديولس", "Gladiolus", "قوة شخصية", "Strength of character"],
    ["سبتمبر", "September", "أستر", "Aster", "حكمة ورقة", "Wisdom and grace"],
    ["أكتوبر", "October", "قطيفة", "Marigold", "دفا وإبداع", "Warmth and creativity"],
    ["نوفمبر", "November", "كرايزنتم", "Chrysanthemum", "صحوبية وفرحة", "Friendship and cheer"],
    ["ديسمبر", "December", "نرجس أبيض", "Narcissus", "أمل", "Hope"]
  ];
  /* the shop's shelves: groups inside a category (product `sub`, same ids as config florea.product_groups) and several categories under one name.
     The menu (scripts/build-pages.mjs) and the buttons above the grid (app.js) both follow this; the words are m_, g_ and c_ above and in the menu */
  const GROUPS = { bouquets: ["small", "medium", "large", "box", "mix"], accessories: ["hair", "keys", "brooches", "favors"], medals: ["graduation", "quran", "sports", "named"] };
  const FAMILIES = { "crochet-all": ["winter", "bags", "books", "shawls", "plush", "crochet"], "gifts-all": ["gift-boxes", "frames", "pots", "lamps"] };
  const AR = {}; // filled from the HTML on load
  const UI = {
    ar: { size: "المقاس", sizeRefused: why => `${why} ماتبعتش حاجة. راجع الشنطة وابعت الطلب تاني.`, special: "مقاس خاص", csColor: "اللون", csNotes: "ملاحظات", from: "يبدأ من", pickSize: "اختار المقاس", sizeOut: "المقاس ده مش متوفر دلوقتي. شيله أو اختار مقاس تاني.",
      few: n => n < 1 ? "المقاس ده مش متوفر دلوقتي." : n === 1 ? "باقي واحدة بس من المقاس ده." : `باقي ${Number(n).toLocaleString("ar-EG")} بس من المقاس ده.`, csPriceNote: "سعر المقاس الخاص هنبعته لك على واتساب بعد ما نشوف التفاصيل.",
      dims: { units: { cm: "سم", mm: "مم", m: "متر" }, long: { l: "الطول", w: "العرض", h: "الارتفاع", d: "القطر" }, d: "قطر", row: (a, b, unit) => b === null ? `${a} ${unit}` : `من ${a} إلى ${b} ${unit}` },
      all: "الكل", allGifts: "كل الهدايا", sortBest: "ترشيحاتنا", sortNew: "الجديد الأول", sortLow: "السعر من الأقل", sortHigh: "السعر من الأعلى", more: n => `اعرض هدايا كمان (فاضل ${Number(n).toLocaleString("ar-EG")})`, best: "الأكثر طلباً", isNew: "جديد", quick: "أضف للشنطة", added: "اتضافت للشنطة 🤍", empty: "الشنطة لسه فاضية", emptyCta: "اختار هدية",
      deposit: p => `العربون (${Number(p).toLocaleString("ar-EG")}٪)`, colors: "الألوان", card: "الكارت", remove: "شيل", copied: "اتنسخ الطلب، ابعته لنا على انستجرام", copyFail: "ماقدرناش ننسخ الطلب تلقائي. انسخ النص اللي تحت بإيدك وابعته لنا على انستجرام.",
      searchTitle: "دوّر على هديتك", favTitle: "مفضّلتك", close: "اقفل", promoClose: "اقفل شريط الإعلانات", favItem: "المفضّلة",
      searchPh: "اكتب اسم هدية أو وصفها", searchHint: "اكتب كلمة أو اتنين، زي «توليب» أو «ميدالية»، وهنوريك الهدايا المناسبة.",
      noResults: "مالقيناش حاجة بالاسم ده. جرّب كلمة تانية، أو اتفرّج على كل الهدايا.", favEmpty: "لسه مفيش هدية في مفضّلتك. دوس على القلب جنب أي هدية تعجبك وهتلاقيها هنا.",
      count: n => n === 1 ? "نتيجة واحدة" : n === 2 ? "نتيجتين" : n <= 10 ? `${n.toLocaleString("ar-EG")} نتايج` : `${n.toLocaleString("ar-EG")} نتيجة`,
      pick: "اختار نوع الهدية الأول", dec: "قلّل", inc: "زوّد", pauseMotion: "إيقاف الحركة", playMotion: "تشغيل الحركة", stopAmbience: "وقّف أجواء الموسم", playAmbience: "شغّل أجواء الموسم", slide: (a, b) => `الصورة ${a.toLocaleString("ar-EG")} من ${b.toLocaleString("ar-EG")}`, phone: "اكتب رقم موبايل مصري صحيح", email: "الإيميل مش مكتوب صح. صلّحه أو سيبه فاضي.", custom: "هدية مخصوصة", occ: "المناسبة", pricePending: "السعر هيتحدد على واتساب", priceNote: "سعر التصميم المخصوص هنبعته لك على واتساب بعد ما نشوف التفاصيل.", sending: "بنبعت طلبك…", mapL: "مكانك على خرائط جوجل (اختياري)", mapGo: "حدد مكاني دلوقتي", mapGoing: "بنحدد مكانك…", mapPaste: "أو الصق لينك المكان هنا", mapOk: "مكانك اتحدد", mapOpen: "افتحه", mapChange: "غيّره", mapNo: "المتصفح مانع تحديد المكان. اسمح بيه، أو انسخ لينك المكان من خرائط جوجل.", mapFail: "ماقدرناش نحدد مكانك. جرّب تاني، أو انسخ لينك المكان من خرائط جوجل.", mapBad: "ده مش لينك من خرائط جوجل. انسخه من زرار «مشاركة» في الخرائط.", mapHint: "الهدية رايحة لحد تاني؟ انسخ لينك المكان من", mapName: "خرائط جوجل", mapLine: "المكان على الخريطة", doneTitle: n => `طلبك اتسجّل برقم ${n}`, doneText: "بعتنا لك الرسالة على واتساب. تقدر تتابع طلبك من هنا في أي وقت.", track: "تابع طلبك", orderNo: n => `طلب رقم ${n}`, trackLine: "تابع طلبك", unregistered: "اتبعت من غير تسجيل", photoLater: "ابعت الصورة على واتساب بعد الطلب", photoLabel: "صورة البرواز", photoWait: "بنرفع الصورة…", photoOk: "الصورة اتحفظت مع الطلب", photoLine: "صورة البرواز", fill: "كمّل الاسم والموبايل والمحافظة", gov: "اختار المحافظة", items: n => n === 1 ? "قطعة واحدة" : n === 2 ? "قطعتين" : n <= 10 ? `${n.toLocaleString("ar-EG")} قطع` : `${n.toLocaleString("ar-EG")} قطعة`,
      /* store accounts (account.js) */
      aTitle: "حسابك", aIn: "دخول", aNew: "حساب جديد", aTabs: "دخول أو حساب جديد", aLead: "ادخل بحسابك علشان تلاقي مفضّلتك وشنطتك وطلباتك على أي جهاز.",
      aName: "الاسم", aPhone: "رقم الموبايل", kept: "بنحفظ اللي بتكتبه هنا عشان نقدر نساعدك لو ما كمّلتش.", keptGo: "الخصوصية", aPass: "كلمة السر", aPassNew: "كلمة سر جديدة", aPassHint: "٨ حروف أو أرقام على الأقل.", aPassShow: "إظهار كلمة السر", aPassHide: "إخفاء كلمة السر", aGo: "ادخل", aCreate: "اعمل حسابي", aWait: "ثانية واحدة…",
      aForgot: "نسيت كلمة السر؟ كلّمنا على واتساب", aForgotWa: "أهلاً فلوريا، نسيت كلمة السر بتاعة حسابي على الموقع.",
      aBad: "الرقم أو كلمة السر مش مظبوطين. جرّب تاني.", aTaken: "الرقم ده عليه حساب قبل كده. ادخل بيه، ولو نسيت كلمة السر كلّمنا واتساب.", aMany: "محاولات كتير ورا بعض. استنى شوية وجرّب تاني.",
      aNet: "مش قادرين نوصل للحساب دلوقتي. شنطتك ومفضّلتك محفوظين على الجهاز ده، وتقدر تطلب عادي.", aFillIn: "اكتب رقم الموبايل وكلمة السر.", aFillName: "اكتب اسمك (حرفين على الأقل).", aShort: "كلمة السر لازم تكون ٨ حروف أو أرقام على الأقل.",
      aHello: n => `أهلاً يا ${n} 🤍`, aWelcome: n => `أهلاً يا ${n} 🤍 دخلت حسابك`, aOrders: "طلباتي", aNoOrders: "لسه مفيش طلبات على حسابك. أي طلب تبعته وإنت داخل هيظهر هنا.",
      aOrdersWait: "بنجيب طلباتك…", aOrdersNet: "مش قادرين نجيب طلباتك دلوقتي. جرّب كمان شوية.", aTrack: "تابعه", aPlaced: d => `اتطلب ${d}`,
      aOld: "طلب قديم مش ظاهر هنا؟", aOldHint: "اكتب كوده، ولو كان متسجّل بنفس رقم حسابك هنضيفه لطلباتك.", aOldCode: "كود الطلب", aOldGo: "ضيفه", aOldOk: "اتضاف لطلباتك 🤍", aOldNo: "مالقيناش طلب بالكود ده على رقم حسابك.",
      aFavs: "مفضّلتي", aBag: "الشنطة", aPassChange: "غيّر كلمة السر", aPassCur: "كلمة السر الحالية", aPassSave: "احفظ كلمة السر", aPassOk: "كلمة السر اتغيّرت، وأي جهاز تاني كان داخل خرج.", aPassBadCur: "كلمة السر الحالية مش مظبوطة.",
      aOut: "اخرج من حسابي", aOutDone: "خرجت من حسابك. مفضّلتك وشنطتك محفوظين فيه.", aGone: "خرجت من حسابك على الجهاز ده. ادخل تاني.",
      aNudge: "سجّل علشان تلاقيها على أي جهاز.", aNudgeGo: "اعمل حساب", aNudgeIn: "عندي حساب", aBtnIn: n => `حسابي: ${n}`,
      aOrderAcct: n => `الطلب هيتسجّل في حسابك باسم ${n}.`, aOrderMade: "عملنالك حساب، وطلبك هيظهر في «طلباتي» 🤍", aOrderTaken: "الرقم ده عليه حساب قبل كده، فالطلب اتبعت من غير ما يدخل فيه. ادخل حسابك وضيفه بكوده.", aOrderNoAcct: "ماقدرناش نعمل حسابك دلوقتي، بس طلبك اتبعت عادي.",
      aSt: { new: "جديد", deposit_paid: "العربون اتدفع", in_progress: "بيتعمل", ready: "جاهز", shipped: "اتشحن", delivered: "اتسلّم", cancelled: "اتلغى", returned: "رجع", return_received: "المرتجع وصلنا" },
      faq: [
        ["الورد بيدبل؟", "الشنيل والكروشيه مش بيدبلوا زي الورد الطبيعي. وللحفاظ عليهم، خليهم بعيد عن المية والشمس المباشرة.", "flowers"],
        ["أقدر أغيّر الألوان؟", "أيوه، كل منتج بيتعمل بالطلب فتقدر تختار الألوان وكلام الكارت، وبنأكد التفاصيل معاك على واتساب.", "flowers"],
        ["الطلب بياخد قد إيه؟", "التجهيز من يومين لـ ١٠ أيام بعد العربون، والمدة مكتوبة في صفحة كل منتج. وبعدها التوصيل من ٣ لـ ١٠ أيام حسب المحافظة. لو عندك ميعاد قريب قولنا الأول."],
        ["إيه الفرق بين ورد الشنيل وورد الكروشيه؟", "ورد الشنيل سلك ملفوف بوبر ناعم بنتني بتلاته بالإيد، فشكله مليان وبتلاته واقفة. وورد الكروشيه خيط معمول غرزة غرزة، وملمسه قريب من التريكو. الاتنين هاند ميد ومش بيدبلوا.", "flowers"],
        ["بوكيه الورد بكام؟", "السعر مكتوب بالجنيه المصري على كل منتج، وبيختلف حسب الحجم وعدد الوردات. ولو الهدية من تصميمك، بنبعتلك سعرها على واتساب بعد ما نشوف التفاصيل."],
        ["الشحن بكام؟", "الشحن غالبًا من ٧٠ لـ ١٢٠ جنيه حسب المحافظة وحجم القطعة. بنأكدلك المبلغ على واتساب قبل ما تدفع العربون."],
        ["إزاي أدفع؟", "بنأكد الطلب بعربون ٥٠٪ والباقي عند الاستلام، وبنقولك طرق الدفع المتاحة وقت التأكيد."],
        ["لو لغيت الطلب العربون بيرجع؟", "لو لغيت قبل ما نبدأ الشغل، العربون بيرجعلك كامل. بعد ما نبدأ مش بيرجع، لأن القطعة بتتعمل مخصوص ليك."],
        ["ينفع أرجّع أو أستبدل؟", "كل قطعة بتتعمل مخصوص بألوانك، فمش بترجع لو غيّرت رأيك. لكن لو وصلتك مكسورة أو فيها عيب أو مختلفة عن اللي اتفقنا عليه، ابعتلنا صورتها على واتساب أول ما تستلم، وبحد أقصى ٣٠ يوم. هنصلّحها أو نعملها من جديد أو نرجّعلك فلوسك، والشحن علينا."],
        ["ممكن أطلب حاجة مش موجودة؟", "أكيد. ابعتلنا صورة أو فكرة من قسم «صمّم هديتك» وهنقولك نقدر نعملها إزاي.", "flowers"],
        ["هشوف التصميم قبل ما تبدأوا؟", "أيوه، في الهدايا اللي بتصمّمها بنفسك بنبعتلك صورة التصميم على واتساب قبل ما نبدأ.", "flowers"],
        ["أقدر أحط صوري في الهدية؟", "أيوه، في البراويز وبوكيهات الصور. ارفع الصورة من صفحة المنتج أو ابعتها على واتساب بعد الطلب.", "flowers"],
        ["إزاي أتابع طلبي؟", "من صفحة «تتبّع طلبك» بكود الطلب ورقم الموبايل اللي طلبت بيه."]
      ] },
    en: { size: "Size", sizeRefused: () => "One of the sizes in your bag can't be ordered right now, and nothing was sent. Please check your bag and send the order again.", special: "Custom size", csColor: "Colour", csNotes: "Notes", from: "From", pickSize: "Choose the size", sizeOut: "This size isn't available right now. Remove it or choose another one.",
      few: n => n < 1 ? "This size isn't available right now." : `Only ${n} left in this size.`, csPriceNote: "We send the price of the custom size on WhatsApp once we see the details.",
      dims: { units: { cm: "cm", mm: "mm", m: "m" }, long: { l: "Length", w: "Width", h: "Height", d: "Diameter" }, d: "diameter", row: (a, b, unit) => b === null ? `${a} ${unit}` : `${a} to ${b} ${unit}` },
      all: "All", allGifts: "All gifts", more: n => `Show more gifts (${n} left)`, sortBest: "Featured", sortNew: "Newest first", sortLow: "Price: low to high", sortHigh: "Price: high to low", best: "Most loved", isNew: "New", quick: "Add to bag", added: "Added to your bag 🤍", empty: "Your bag is empty", emptyCta: "Find a gift",
      deposit: p => `Deposit (${p}%)`, colors: "Colours", card: "Card", remove: "Remove", copied: "Order copied. Send it to us on Instagram", copyFail: "We couldn't copy your order automatically. Copy the text below yourself and send it to us on Instagram.",
      searchTitle: "Find your gift", favTitle: "Your favourites", close: "Close", promoClose: "Close the announcement bar", favItem: "Favourite",
      searchPh: "Type a gift name or description", searchHint: "Type a word or two, like “tulip” or “medal”, and we'll show matching gifts.",
      noResults: "We couldn't find anything with that name. Try another word, or browse all the gifts.", favEmpty: "No favourites yet. Tap the heart on any gift you like and it will be waiting here.",
      count: n => n === 1 ? "1 result" : `${n} results`,
      pick: "Pick a kind of gift first", dec: "Decrease quantity", inc: "Increase quantity", pauseMotion: "Pause motion", playMotion: "Play motion", stopAmbience: "Stop the seasonal effect", playAmbience: "Play the seasonal effect", slide: (a, b) => `Slide ${a} of ${b}`, phone: "Enter a valid Egyptian mobile number", email: "That email doesn't look right. Fix it or leave it empty.", custom: "Custom gift", occ: "Occasion", pricePending: "Price confirmed on WhatsApp", priceNote: "We send the price of the custom design on WhatsApp once we see the details.", sending: "Sending your order…", mapL: "Your place on Google Maps (optional)", mapGo: "Use my current location", mapGoing: "Finding your location…", mapPaste: "Or paste the place's link here", mapOk: "Location set", mapOpen: "Open", mapChange: "Change", mapNo: "Your browser blocks location. Allow it, or paste the place's link from Google Maps.", mapFail: "We couldn't find your location. Try again, or paste the place's link from Google Maps.", mapBad: "This isn't a Google Maps link. Copy it from the Share button in Maps.", mapHint: "Sending the gift to someone else? Copy the place's link from", mapName: "Google Maps", mapLine: "Place on the map", doneTitle: n => `Your order is registered: ${n}`, doneText: "We opened WhatsApp with your message. You can follow your order from here at any time.", track: "Track your order", orderNo: n => `Order ${n}`, trackLine: "Track your order", unregistered: "Sent without registration", photoLater: "Send the photo on WhatsApp after ordering", photoLabel: "Frame photo", photoWait: "Uploading the photo…", photoOk: "Photo saved with your order", photoLine: "Frame photo", fill: "Please add your name, mobile and governorate", gov: "Choose governorate", items: n => n === 1 ? "1 item" : `${n} items`,
      aTitle: "Your account", aIn: "Sign in", aNew: "New account", aTabs: "Sign in or create an account", aLead: "Sign in to find your favourites, your bag and your orders on any device.",
      aName: "Name", aPhone: "Mobile number", kept: "We keep what you type here so we can help if you do not finish.", keptGo: "Privacy", aPass: "Password", aPassNew: "New password", aPassHint: "At least 8 characters.", aPassShow: "Show password", aPassHide: "Hide password", aGo: "Sign in", aCreate: "Create my account", aWait: "One moment…",
      aForgot: "Forgot your password? Message us on WhatsApp", aForgotWa: "Hello Floréa, I forgot the password of my account on the website.",
      aBad: "That mobile number or password isn't right. Please try again.", aTaken: "This number already has an account. Sign in with it, or message us on WhatsApp if you forgot the password.", aMany: "Too many tries in a row. Please wait a little and try again.",
      aNet: "We can't reach your account right now. Your bag and favourites are kept on this device, and you can still order.", aFillIn: "Enter your mobile number and password.", aFillName: "Enter your name (2 letters or more).", aShort: "The password needs at least 8 characters.",
      aHello: n => `Hello ${n} 🤍`, aWelcome: n => `Hello ${n} 🤍 You're signed in`, aOrders: "My orders", aNoOrders: "No orders on your account yet. Anything you order while signed in will show here.",
      aOrdersWait: "Getting your orders…", aOrdersNet: "We can't get your orders right now. Please try again in a little while.", aTrack: "Track", aPlaced: d => `Ordered ${d}`,
      aOld: "An older order isn't here?", aOldHint: "Enter its code. If it was placed with your account's mobile number, we'll add it to your orders.", aOldCode: "Order code", aOldGo: "Add it", aOldOk: "Added to your orders 🤍", aOldNo: "We couldn't find an order with that code on your account's number.",
      aFavs: "My favourites", aBag: "Bag", aPassChange: "Change password", aPassCur: "Current password", aPassSave: "Save password", aPassOk: "Password changed. Any other device that was signed in has been signed out.", aPassBadCur: "The current password isn't right.",
      aOut: "Sign out", aOutDone: "You're signed out. Your favourites and bag are kept in your account.", aGone: "You were signed out on this device. Please sign in again.",
      aNudge: "Sign up to find them on any device.", aNudgeGo: "Create an account", aNudgeIn: "I have an account", aBtnIn: n => `My account: ${n}`,
      aOrderAcct: n => `This order will be saved to your account (${n}).`, aOrderMade: "We created your account, and your order is under “My orders” 🤍", aOrderTaken: "This number already has an account, so the order went without joining it. Sign in and add it with its code.", aOrderNoAcct: "We couldn't create your account right now, but your order went through.",
      aSt: { new: "New", deposit_paid: "Deposit paid", in_progress: "Being made", ready: "Ready", shipped: "Shipped", delivered: "Delivered", cancelled: "Cancelled", returned: "Returned", return_received: "Return received" },
      faq: [
        ["Do the flowers wilt?", "Chenille and crochet don't wilt like fresh flowers. To look after them, keep them away from water and direct sun.", "flowers"],
        ["Can I change the colours?", "Yes. Everything is made to order, so you choose the colours and the card, and we confirm the details with you on WhatsApp.", "flowers"],
        ["How long does it take?", "We need 2 to 10 days to make it after the deposit, and each product page gives its own time. Delivery then takes 3 to 10 days, depending on the governorate. If your date is close, tell us first."],
        ["What is the difference between chenille and crochet flowers?", "Chenille is wire wrapped in a soft pile, and we bend each petal by hand, so the flower looks full and holds its shape. Crochet flowers are yarn worked stitch by stitch, closer to knitwear to the touch. Both are handmade and neither wilts.", "flowers"],
        ["How much is a bouquet?", "Every product shows its price in Egyptian pounds. It depends on the size and the number of flowers. If the design is your own, we send you the price on WhatsApp once we see the details."],
        ["How much is shipping?", "Shipping is usually EGP 70 to 120, depending on the governorate and the size of the piece, and we confirm the amount on WhatsApp before you pay the deposit."],
        ["How do I pay?", "A 50% deposit confirms the order and the rest is paid on delivery. We tell you the available payment methods when we confirm."],
        ["Do I get the deposit back if I cancel?", "If you cancel before we start, you get the whole deposit back. Once we have started it is not refundable, because the piece is being made just for you."],
        ["Can I return or exchange?", "Every piece is made in your colours, so it cannot be returned for a change of mind. If it arrives broken, faulty or different from what we agreed, send us a photo on WhatsApp as soon as you get it, and within 30 days at most. We repair it, make it again or refund you, and we pay the shipping."],
        ["Can I order something that's not listed?", "Of course. Send us a photo or idea from “Design yours” and we'll tell you how we can make it.", "flowers"],
        ["Will I see the design before you start?", "Yes. For gifts you design yourself, we send you a picture of the design on WhatsApp before we start.", "flowers"],
        ["Can I add my own photos?", "Yes, to frames and photo bouquets. Upload the photo on the product page, or send it on WhatsApp after you order.", "flowers"],
        ["How do I follow my order?", "On the order tracking page, with your order code and the mobile number you ordered with."]
      ] }
  };
  const COLORS = [
    { c: "#E8A9B5", ar: "بينك", en: "Pink" }, { c: "#F7EFE5", ar: "أوف وايت", en: "Ivory", tick: "#341D2E" },
    { c: "#B9A2CF", ar: "ليلك", en: "Lilac" }, { c: "#7A1F35", ar: "بورجندي", en: "Burgundy" },
    { c: "#C8323C", ar: "أحمر", en: "Red" }, { c: "#F1D36B", ar: "أصفر", en: "Yellow" },
    { c: "#9FB8D8", ar: "بيبي بلو", en: "Baby blue" }, { c: "#7F9A6A", ar: "أخضر زيتي", en: "Sage" },
    { c: "#FFFFFF", ar: "أبيض", en: "White", tick: "#341D2E" }, { c: "#2B2B2B", ar: "أسود", en: "Black" }
  ];

  /* storage can throw (blocked cookies, some webviews): every read and write goes through these so the store never blanks */
  const lsGet = k => { try { return window.localStorage.getItem(k); } catch { return null; } };
  const lsSet = (k, v) => { try { window.localStorage.setItem(k, v); } catch { /* keep working in memory */ } };
  function readCart() {
    try { const c = JSON.parse(lsGet("fl-cart") || "[]"); return Array.isArray(c) ? c : []; } catch { return []; }
  }
  const state = {
    lang: document.documentElement && document.documentElement.lang === "en" ? "en" : "ar", /* the head script settles it: a page in its own language keeps it, the others follow fl-lang */
    filter: "all", sub: "",
    cart: readCart(),
    build: { type: null, colors: [], occ: null },
    modal: null, qty: 1
  };
  const L = () => state.lang;
  /* one number format for the whole UI: Arabic-Indic digits in Arabic, Latin in English (prices already follow the same rule) */
  const num = n => L() === "ar" ? Number(n).toLocaleString("ar-EG") : String(n);
  const u = () => UI[L()];
  const tx = o => o[L()];
  const pName = p => L() === "ar" ? p.ar : p.en;
  const catOf = id => FL.catalog.categories.find(c => c.id === id);
  const prodOf = id => FL.catalog.products.find(p => p.id === id);
  /* moneyText: plain text (WhatsApp messages). money: same inside <bdi> so a price keeps its digit/symbol order in RTL; insert it with innerHTML only */
  const moneyText = n => new Intl.NumberFormat(L() === "ar" ? "ar-EG" : "en-EG", { style: "currency", currency: "EGP", maximumFractionDigits: 0 }).format(n);
  const money = n => `<bdi>${moneyText(n)}</bdi>`;
  /* product page price: Latin digits first, so a copied or quoted price reads the same everywhere, then the Arabic ones. Same text as StorePages::price() */
  const priceBoth = n => L() === "ar" ? `<bdi>${Number(n).toLocaleString("en-US")} ج.م. <small aria-hidden="true">(${num(n)})</small></bdi>` : money(n);
  const brandName = () => BRAND[L()];
  const waLink = text => `https://wa.me/${FL.catalog.settings.whatsapp}${text ? "?text=" + encodeURIComponent(text) : ""}`;
  /* empty handle -> "" and every Instagram link/button hides itself (see initCommon); fill settings.instagram to bring them back */
  const igLink = () => { const h = String(FL.catalog.settings.instagram || "").trim().replace(/^@/, ""); return h ? `https://instagram.com/${h}` : ""; };
  /* every bag change ends here; a signed-in account (account.js) keeps its copy in step through FL.onCartSave */
  const save = () => { lsSet("fl-cart", JSON.stringify(state.cart)); if (FL.onCartSave) FL.onCartSave(); };
  /* drops cart lines whose product no longer exists in the catalog (old cart, or edited storage), silently */
  function sanitizeCart() {
    if (!FL.catalog.products.length) return; /* the bare catalog of track.html knows no products: never empty the bag from it */
    const before = state.cart.length;
    state.cart = state.cart.filter(l => l && typeof l === "object" && Number.isFinite(l.qty) && l.qty >= 1 &&
      (l.kind === "custom" ? l.spec && typeof l.spec === "object" && catOf(l.spec.type) : prodOf(l.id) && sizeFits(l)));
    if (state.cart.length !== before) save();
  }
  /* the catalogue was read again while the page is open: the bag is checked against it, and an open product page (product.js) follows it */
  function setProducts(list) {
    FL.catalog.products = list;
    sanitizeCart();
    if (FL.onCatalog) FL.onCatalog();
  }
  /* ---------- sizes («المقاسات والأسعار») ----------
     A product that comes in sizes carries `sizes` (each with its price, measures and whether it can be ordered); one that can be made to
     measure carries `customSize`. Both are absent otherwise, and then everything below answers as if sizes did not exist.
     A bag line keeps `size` (the size's id) or `cs` {l, w, color, notes}, a special size in centimetres */
  const sizesOf = p => p && Array.isArray(p.sizes) && p.sizes.length ? p.sizes : null;
  const sizeOf = (p, id) => (sizesOf(p) || []).find(s => s.id === id);
  const sName = s => s ? (L() === "ar" ? s.ar : s.en || s.ar) : "";
  const readySize = p => (sizesOf(p) || []).find(s => s.def && s.ok);
  const DIMS = ["l", "w", "h", "d"], span = v => v.length > 1 && v[1] !== v[0] ? `${v[0]}–${v[1]}` : String(v[0]);
  const dimsIn = d => DIMS.filter(k => d && Array.isArray(d[k]) && d[k].length);
  /* "25–30 × 15 سم، قطر 20 سم". Same words as App\Support\Dimensions::text() and rows(), which write them on the order */
  const dimsText = d => {
    const t = u().dims, unit = t.units[(d && d.unit) || "cm"], flat = dimsIn(d).filter(k => k !== "d"), out = [];
    if (flat.length) out.push(`${flat.map(k => span(d[k])).join(" × ")} ${unit}`);
    if (dimsIn(d).includes("d")) out.push(`${t.d} ${span(d.d)} ${unit}`);
    return out.join(L() === "ar" ? "، " : ", ");
  };
  /* the labelled rows of the product page: [["الطول", "من 25 إلى 30 سم"], …] */
  const dimsRows = d => dimsIn(d).map(k => [u().dims.long[k], u().dims.row(d[k][0], d[k].length > 1 && d[k][1] !== d[k][0] ? d[k][1] : null, u().dims.units[d.unit || "cm"])]);
  /* the price of a special size, the same sum as App\Support\CustomSize::price(); null when the shop prices it on WhatsApp */
  const areaPrice = (c, l, w) => c && c.mode === "area" ? Math.max(1, Math.max(c.min || 0, Math.ceil(+(l * w * (c.per || 0) / 10000).toFixed(6))) + (c.extra || 0)) : null;
  const csFits = (c, cs) => !!c && !!cs && [["l", "minL", "maxL"], ["w", "minW", "maxW"]].every(([k, min, max]) => Number.isFinite(cs[k]) && cs[k] > 0 && cs[k] >= (c[min] || 0) && cs[k] <= (c[max] || 1000));
  /* a saved line that no longer says which piece it is (its size is gone, or the product has sizes since) leaves the bag, like a missing product */
  const sizeFits = l => { const p = prodOf(l.id); return l.cs ? csFits(p.customSize, l.cs) : sizesOf(p) ? !!sizeOf(p, l.size) : !l.size; };
  const linePrice = l => { if (l.kind === "custom") return null; const p = prodOf(l.id); return l.cs ? areaPrice(p.customSize, l.cs.l, l.cs.w) : l.size ? sizeOf(p, l.size).price : p.price; };
  /* what the line says about its size, in the bag and in the message: [] for a product without sizes */
  const sizeLines = l => {
    if (l.cs) return [`${u().special}: ${dimsText({ l: [l.cs.l], w: [l.cs.w] })}`, l.cs.color && l.cs.color !== l.colors ? `${u().csColor}: ${l.cs.color}` : "", l.cs.notes ? `${u().csNotes}: ${l.cs.notes}` : ""].filter(Boolean);
    const s = l.size && sizeOf(prodOf(l.id), l.size), d = s && dimsText(s.dims);
    return s ? [`${u().size}: ${sName(s)}${d ? ` (${d})` : ""}`] : [];
  };
  /* one size can be in several lines (other colours): together they can't pass what is ready */
  const bagged = (id, size) => state.cart.reduce((a, l) => a + (l.id === id && l.size === size ? l.qty : 0), 0);
  const sizeLeft = l => { const s = l.size && sizeOf(prodOf(l.id), l.size); return s && Number.isFinite(s.stock) ? s.stock - bagged(l.id, l.size) : Infinity; };
  const sizeTrouble = l => { const s = l.size && sizeOf(prodOf(l.id), l.size); return !s ? "" : !s.ok ? u().sizeOut : sizeLeft(l) < 0 ? u().few(s.stock) : ""; };
  /* what a card says: the price, or «يبدأ من …» / the range when the sizes differ. both: the product page's Latin and Arabic digits */
  const priceHTML = (p, { old = true, both = false } = {}) => {
    const one = both ? priceBoth : money, was = old && p.old ? `<s>${money(p.old)}</s>` : "", all = sizesOf(p);
    if (!all) return one(p.price) + was;
    const open = all.filter(s => s.ok), prices = (open.length ? open : all).map(s => s.price), low = Math.min(...prices), high = Math.max(...prices);
    if (low === high) return one(p.price) + was;
    if (p.priceView !== "range") return `<small class="from">${u().from}</small> ${one(p.price)}${was}`;
    const n = x => Number(x).toLocaleString("en-US");
    if (L() === "en") return `<bdi class="range">${moneyText(low)} – ${n(high)}</bdi>`;
    return both ? `<bdi class="range">${n(low)} – ${n(high)} ج.م. <small aria-hidden="true">(${num(low)} – ${num(high)})</small></bdi>` : `<bdi class="range">${num(low)} – ${moneyText(high)}</bdi>`;
  };

  /* a missing product photo falls back to the placeholder, once */
  const imgFallback = img => {
    if (img.dataset.fb) return;
    img.dataset.fb = "1"; img.removeAttribute("srcset"); img.src = "assets/img/placeholder.svg";
  };

  /* ---------- toast ---------- */
  let tt;
  const toast = msg => { const t = $("#toast"); t.textContent = msg; t.classList.add("show"); clearTimeout(tt); tt = setTimeout(() => t.classList.remove("show"), 2600); };

  /* product images: config `images` array, falling back to the single legacy image */
  /* every product has its own page, products/<id>.html, written from the dashboard's catalog (backend StorePages). Copies of the store
     without the dashboard behind them (localhost, GitHub Pages) use the one generic page instead */
  const LIVE = location.hostname === new URL(window.FLOREA.siteUrl).hostname;
  const root = () => L() === "en" ? "en/" : "./"; /* English pages live under en/ with the same names */
  const productUrl = (id, query = "") => root() + (LIVE ? `products/${encodeURIComponent(id)}.html${query && "?" + query}` : `product.html?id=${encodeURIComponent(id)}${query && "&" + query}`);
  /* a place on the home page: home("#shop"), home("?cat=frames#shop"). Already there, "#shop" keeps the address, so nothing reloads */
  /* a category's own page (written by the server, like the product pages); elsewhere the home page's shelf */
  const catUrl = id => LIVE ? `${root()}collections/${encodeURIComponent(id)}/` : `${root()}?cat=${encodeURIComponent(id)}#shop`;
  const home = to => to[0] === "#" && $("#shop") ? location.pathname + location.search + to : root() + to;
  const imgsOf = p => (p.images && p.images.length ? p.images : [IMG(p.id)]);
  /* a second, different photo (the "-square" file is only a crop of the first one) */
  const altImg = p => imgsOf(p).slice(1).find(s => !/-square\.webp$/.test(s)) || "";

  /* what a product photo shows: its name and the opening sentence of its description (materials, colours). Same rule as StorePages::alt() */
  const altOf = (p, i = 0) => {
    if (i) return /-square\.webp$/.test(imgsOf(p)[i]) ? `${pName(p)}: ${L() === "ar" ? "لقطة أقرب" : "a closer view"}` : `${pName(p)} · ${num(i + 1)}`;
    return `${pName(p)}: ${(L() === "ar" ? p.dAr : p.dEn).trim().split(/[.\n](?:\s|$)/)[0].trimEnd()}`;
  };

  /* favourite toggle (state lives in search.js: FL.favs); same markup on cards and inside the search dialog */
  const heartHTML = (id, name) => `<button class="fav" type="button" data-fav="${esc(id)}" aria-pressed="${FL.isFav ? FL.isFav(id) : false}" aria-label="${esc(u().favItem + ": " + name)}"><svg viewBox="0 0 24 24"><path d="M12 20 4.7 13C-1 7 6 2 12 8c6-6 13-1 7.3 5Z"/></svg></button>`;

  /* the add-to-bag button of a card */
  const quickWord = p => sizesOf(p) && !readySize(p) ? u().pickSize : u().quick;
  const quickHTML = p => `<button class="quick" type="button" data-add="${p.id}" aria-label="${esc(quickWord(p) + ": " + pName(p))}" title="${esc(quickWord(p))}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l1.6 13H3.4ZM8.5 8V6.5a3.5 3.5 0 0 1 7 0V8M12 12v5m-2.5-2.5h5"/></svg></button>`;

  /* product card. variant: "" (grid, related), "big" (most-loved rail, arch photo), "feat" (wide desktop tile).
     The add button sits in the text row so it never covers the photo; the heart is on the photo's inline-end corner. */
  /* new and big are 57 to 65vw wide on a phone. They ask for a little less, so a phone of up to about 800 real pixels takes the 400px file (28 KB) instead of the 800px one (110 KB); a wider or sharper one still takes the big file */
  const CARD_SIZES = { new: "(max-width:999px) 55vw, 240px", lead: "(max-width:999px) 62vw, 480px", "": "(max-width:767px) 46vw, (max-width:1099px) 31vw, 290px", big: "(max-width:999px) 55vw, 290px", feat: "(max-width:1099px) 46vw, 600px" };
  const cardHTML = (p, i = 0, variant = "") => `
      <article class="card${variant ? " card-" + variant : ""} enter" style="--i:${Math.min(i, 8)}">
        <div class="card-media"><a class="card-img" href="${productUrl(p.id)}" tabindex="-1" aria-hidden="true"${altImg(p) ? ` data-alt="${esc(altImg(p))}"` : ""}>
          <img src="${small(imgsOf(p)[0])}" ${srcset(imgsOf(p)[0]) ? `srcset="${srcset(imgsOf(p)[0])}" sizes="${CARD_SIZES[variant] || CARD_SIZES[""]}"` : ""} alt="${esc(altOf(p))}" loading="lazy" width="800" height="1000" onerror="window.FL&&FL.imgFallback(this)">
        </a>
        ${p.new ? `<span class="badge">${u().isNew}</span>` : p.best && variant !== "big" ? `<span class="badge">${u().best}</span>` : ""}
        ${heartHTML(p.id, pName(p))}</div>
        <div class="card-body">
          <span class="card-cat">${esc(tx(catOf(p.cat)))}</span>
          <h3><a href="${productUrl(p.id)}">${esc(pName(p))}</a></h3>
          <div class="card-buy"><span class="price">${priceHTML(p)}</span>
            ${quickHTML(p)}</div>
        </div>
      </article>`;
  const bindCards = root => {
    $$("[data-add]", root).forEach(b => b.onclick = () => addToCart(b.dataset.add, 1));
    $$("[data-fav]", root).forEach(b => b.onclick = () => FL.toggleFav(b.dataset.fav));
    /* second photo on hover: downloaded only when the pointer first reaches the card */
    if (matchMedia("(hover:hover)").matches) $$(".card-img[data-alt]", root).forEach(a => a.closest(".card").addEventListener("pointerenter", () => addAlt(a), { once: true }));
  };
  const addAlt = a => {
    if ($(".alt", a)) return;
    const im = new Image(), s = a.dataset.alt;
    im.className = "alt"; im.alt = ""; im.sizes = $("img", a).sizes;
    if (srcset(s)) im.srcset = srcset(s);
    im.onload = () => requestAnimationFrame(() => im.classList.add("ready"));
    im.onerror = () => { im.hidden = true; };
    im.src = small(s);
    a.append(im);
  };

  /* ---------- language (shared part) ---------- */
  function applyI18n() {
    const lang = L();
    document.documentElement.lang = lang;
    document.documentElement.dir = lang === "ar" ? "rtl" : "ltr";
    /* a page written in this language already says it: touching every text again would lay the whole page out twice */
    $$("[data-i18n]").forEach(el => { const k = el.dataset.i18n, t = lang === "ar" ? AR[k] : (EN[k] ?? AR[k]); if (el.innerHTML !== t) el.innerHTML = t; });
    $$("[data-i18n-ph]").forEach(el => { const k = el.dataset.i18nPh; el.placeholder = lang === "ar" ? AR["ph_" + k] : EN[k]; });
    $$("[data-i18n-aria]").forEach(el => { const k = el.dataset.i18nAria; el.setAttribute("aria-label", lang === "ar" ? AR["aria_" + k] : EN[k]); });
    document.documentElement.classList.remove("i18n-pending");
    const lb = $("#lang-btn"); lb.textContent = lang === "ar" ? "EN" : "عربي"; lb.lang = lb.hreflang = lang === "ar" ? "en" : "ar";
    if (FL.syncFavs) FL.syncFavs(); /* the favourites button label carries a count that was just reset */
    if (FL.syncAccount) FL.syncAccount(); /* so does the account button (the signed-in name) */
    hideEmptyShelves();
  }

  /* a menu link whose shelf is empty in this catalog (a category switched off in the dashboard, like the lamps) is hidden,
     and shown again when the catalog has it. The bare catalog of the tracking page has no products: leave the menu alone. */
  function hideEmptyShelves() {
    const prods = (FL.catalog && FL.catalog.products) || [];
    if (!prods.length) return;
    $$("#header a[data-cat], #drawer-nav a[data-cat]").forEach(a => {
      const cats = FAMILIES[a.dataset.cat] || [a.dataset.cat], sub = a.dataset.sub;
      const li = a.closest("li");
      if (li) li.hidden = !prods.some(p => cats.includes(p.cat) && (!sub || p.sub === sub));
    });
  }

  /* the language link. A page with a twin in the other language (<html data-path>) goes there, like any link; the rest (track.html) redraw in place */
  function bindLang(redraw) {
    const a = $("#lang-btn"), path = document.documentElement.dataset.path;
    if (a) a.onclick = e => {
      const to = L() === "ar" ? "en" : "ar";
      lsSet("fl-lang", to);
      if (path !== undefined) { a.href = (to === "en" ? "en/" : "./") + path + location.search + location.hash; return; }
      e.preventDefault(); state.lang = to; redraw();
    };
  }

  /* ---------- what this device remembers: her details for the next order, and her last orders for track.html ---------- */
  const lsJson = (k, fallback) => { try { return JSON.parse(localStorage.getItem(k)) || fallback; } catch { return fallback; } };
  const myOrders = () => { const o = lsJson("fl-orders", []); return Array.isArray(o) ? o.filter(x => x && /^FL-\d+$/.test(x.code) && typeof x.phone === "string") : []; };
  function rememberOrder(code) {
    const phone = normPhone($("#c-phone").value);
    lsSet("fl-orders", JSON.stringify([{ code, phone }, ...myOrders().filter(o => o.code !== code)].slice(0, 5)));
    lsSet("fl-me", JSON.stringify({ name: $("#c-name").value.trim(), phone, gov: $("#c-gov").value, email: emailOf() }));
  }

  /* ---------- cart ---------- */
  /* extra: {photo, photoLater, size, cs}. A product in sizes added without one takes the size chosen on its own page when that is
     open, else its default size, or opens its page to choose. What the catalogue no longer has is refused: a page left open can still hold it.
     true when it went in the bag */
  function addToCart(id, qty, colors = "", card = "", extra = {}) {
    const p = prodOf(id), cs = extra.cs, size = cs ? undefined : extra.size || (sizesOf(p) ? (FL.pickedSize && FL.pickedSize(id)) || (readySize(p) || {}).id : undefined);
    if (!p || (cs && !csFits(p.customSize, cs)) || (size && !(sizeOf(p, size) || {}).ok)) { toast(u().sizeOut); return false; }
    if (sizesOf(p) && !cs && !size) { if (!FL.askSize || !FL.askSize(id)) location.href = productUrl(id) + "#sizes"; return false; }
    if (size && sizeLeft({ id, size }) < qty) { toast(u().few(sizeOf(p, size).stock)); return false; }
    const same = x => JSON.stringify(x ? [x.l, x.w, x.color, x.notes] : 0);
    const ex = state.cart.find(l => l.kind !== "custom" && l.id === id && l.colors === colors && l.card === card && l.photo === extra.photo && !!l.photoLater === !!extra.photoLater && l.size === size && same(l.cs) === same(cs));
    const line = Object.assign({ id, qty, colors, card }, extra.photo ? { photo: extra.photo } : {}, extra.photoLater ? { photoLater: true } : {}, size ? { size } : {}, cs ? { cs } : {});
    state.done = null; state.note = "";
    if (ex) ex.qty += qty; else state.cart.push(line);
    save(); renderCart(); toast(u().added); tell("added", id, qty, ...(size || cs ? [told(line)] : []));
    const c = $("#cart-count"); c.classList.remove("bump"); void c.offsetWidth; c.classList.add("bump");
    return true;
  }
  /* a custom design joins the bag as one line with no price (it is quoted on WhatsApp) */
  function addCustom(spec) {
    state.done = null; state.note = "";
    state.cart.push({ kind: "custom", qty: 1, spec });
    save(); renderCart(); toast(u().added);
  }
  const isCustom = l => l.kind === "custom";
  /* no price yet: a custom design, or a special size the shop prices on WhatsApp */
  const isPending = l => linePrice(l) === null;
  /* spec stores Arabic colour/occasion names (the dashboard reads them); show them in the current language */
  const colorLabel = n => { const c = COLORS.find(x => x.ar === n); return c ? tx(c) : n; };
  const occLabel = n => { const o = FL.catalog.occasions.find(x => x.ar === n); return o ? tx(o) : n; };
  const itemsTotal = () => state.cart.reduce((a, l) => a + (linePrice(l) || 0) * l.qty, 0);
  function renderCart() {
    sanitizeCart(); /* a line that can't be priced must never stop the bag from being drawn */
    const n = state.cart.reduce((a, l) => a + l.qty, 0);
    const cc = $("#cart-count"); cc.hidden = !n; cc.textContent = num(n);
    const lines = $("#cart-lines");
    if (!state.cart.length && state.done) {
      lines.innerHTML = `<div class="empty-cart order-done" role="status"><img src="assets/img/deco/gift-box.svg" alt=""><h3>${u().doneTitle(esc(state.done))}</h3><p>${u().doneText}</p><br>
        <a class="btn btn-dark" href="track.html?code=${encodeURIComponent(state.done)}">${u().track}</a></div>`;
      if (state.doneFamily) loadFamily().then(f => f.codes($(".order-done"), state.doneFamily)).catch(() => {});
      $("#cart-form").hidden = true;
    } else if (!state.cart.length) {
      lines.innerHTML = `<div class="empty-cart"><img src="assets/img/deco/gift-box.svg" alt=""><p>${u().empty}</p><br><a class="btn btn-dark" href="${home("#shop")}" data-close-cart>${u().emptyCta}</a>${myOrders().length ? `<br><br><a class="btn btn-outline" href="track.html">${u().track}</a>` : ""}</div>`;
      $("#cart-form").hidden = true;
    } else {
      lines.innerHTML = state.cart.map((l, i) => {
        if (isCustom(l)) {
          const sp = l.spec, bits = [sp.colors && sp.colors.length ? `${u().colors}: ${esc(sp.colors.map(colorLabel).join(L() === "ar" ? "، " : ", "))}` : "", sp.occ ? `${u().occ}: ${esc(occLabel(sp.occ))}` : "", sp.card ? `${u().card}: «${esc(sp.card)}»` : ""].filter(Boolean);
          return `<div class="line"><img src="${small(IMG((FL.catalog.products.find(x => x.cat === sp.type) || FL.catalog.products[0]).id))}" alt="" width="76" height="92" onerror="window.FL&&FL.imgFallback(this)">
          <div><h3>${u().custom}: ${esc(tx(catOf(sp.type)))}</h3>${bits.map(b => `<small>${b}</small>`).join("")}</div>
          <div style="text-align:end"><span class="price pending">${u().pricePending}</span><br><button class="rm" type="button" data-rm="${i}">${u().remove}</button></div></div>`;
        }
        const p = prodOf(l.id), s = sizeOf(p, l.size), trouble = sizeTrouble(l);
        return `<div class="line"><img src="${small((s && s.images && s.images[0]) || imgsOf(p)[0])}" alt="" width="76" height="92" onerror="window.FL&&FL.imgFallback(this)">
          <div><h3>${esc(pName(p))}</h3>${sizeLines(l).map(x => `<small><bdi>${esc(x)}</bdi></small>`).join("")}${trouble ? `<small class="line-bad">${esc(trouble)}</small>` : ""}
            ${l.colors ? `<small>${u().colors}: ${esc(l.colors)}</small>` : ""}${l.card ? `<small>${u().card}: «${esc(l.card)}»</small>` : ""}${l.photo ? `<small>${u().photoLine} ✓</small>` : l.photoLater ? `<small>${u().photoLater}</small>` : ""}
            <div class="qty"><button type="button" data-dec="${i}" aria-label="${u().dec}">−</button><output>${num(l.qty)}</output><button type="button" data-inc="${i}" aria-label="${u().inc}"${sizeLeft(l) < 1 ? " disabled" : ""}>+</button></div></div>
          <div style="text-align:end">${isPending(l) ? `<span class="price pending">${u().pricePending}</span>` : `<span class="price">${money(linePrice(l) * l.qty)}</span>`}<br><button class="rm" type="button" data-rm="${i}">${u().remove}</button></div></div>`;
      }).join("");
      $("#cart-form").hidden = false;
      const total = itemsTotal(), pct = FL.catalog.settings.depositPercent, hasCustom = state.cart.some(isPending);
      $("#c-total").innerHTML = total || !hasCustom ? money(total) + (hasCustom ? ` <small>+ ${u().pricePending}</small>` : "") : u().pricePending;
      $("#c-dep-label").textContent = u().deposit(pct);
      $("#c-dep").innerHTML = total || !hasCustom ? money(FL.deposit(total, pct)) : "—";
    }
    if (state.note) lines.insertAdjacentHTML("afterbegin", `<p class="bag-msg" role="alert">${esc(state.note)}</p>`); /* why the last order did not go: there until she changes the bag or sends again, however often it is drawn */
    if (FL.family) FL.family.cart(); /* a sister shop's code: its line and the total after it */
    if (FL.monthly) FL.monthly.cart(); /* the month's discount: the same, and never with the other */
    const changed = () => { state.note = ""; save(); renderCart(); };
    $$("[data-inc]").forEach(b => b.onclick = () => { state.cart[b.dataset.inc].qty++; changed(); });
    $$("[data-dec]").forEach(b => b.onclick = () => { const l = state.cart[b.dataset.dec]; if (--l.qty < 1) state.cart.splice(b.dataset.dec, 1); changed(); });
    $$("[data-rm]").forEach(b => b.onclick = () => { state.cart.splice(b.dataset.rm, 1); changed(); });
    $$("#cart-lines [data-close-cart]").forEach(b => b.onclick = closeCart);
  }
  /* "2026-12-24" -> "الخميس ٢٤ ديسمبر" / "Thursday 24 December" (parsed as a local date, no timezone shift) */
  const dateText = v => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v), d = m && new Date(+m[1], +m[2] - 1, +m[3]);
    return d && !isNaN(d) ? d.toLocaleDateString(L() === "ar" ? "ar-EG" : "en-GB", { weekday: "long", day: "numeric", month: "long" }) : v;
  };
  /* opts: {code} for a registered order, {unregistered:true} when the order could not be registered and is sent anyway.
     family: {lines, total, deposit} of an order registered with a sister shop's code or the month's discount, from the server's answer */
  function orderText(opts = {}) {
    const ar = L() === "ar", total = itemsTotal(), hasCustom = state.cart.some(isPending), pct = FL.catalog.settings.depositPercent;
    const out = [];
    if (opts.code) out.push(`${u().orderNo(opts.code)} 🤍`);
    out.push(ar ? `أهلاً ${brandName()} 🤍 عايز/ة أطلب:` : `Hi ${brandName()} 🤍 I'd like to order:`, "");
    state.cart.forEach(l => {
      if (isCustom(l)) {
        const sp = l.spec;
        out.push(`• ${u().custom}: ${tx(catOf(sp.type))} — ${u().pricePending}`);
        if (sp.colors && sp.colors.length) out.push(`   ${u().colors}: ${sp.colors.map(colorLabel).join(ar ? "، " : ", ")}`);
        if (sp.occ) out.push(`   ${u().occ}: ${occLabel(sp.occ)}`);
        if (sp.card) out.push(`   ${u().card}: «${sp.card}»`);
        return;
      }
      const p = prodOf(l.id);
      out.push(`• ${pName(p)} × ${l.qty} — ${isPending(l) ? u().pricePending : moneyText(linePrice(l) * l.qty)}`, ...sizeLines(l).map(x => `   ${x}`));
      if (l.colors) out.push(`   ${u().colors}: ${l.colors}`);
      if (l.card) out.push(`   ${u().card}: «${l.card}»`);
      if (l.photoLater || (opts.unregistered && l.photo)) out.push(`   ${u().photoLine}: ${u().photoLater}`);
    });
    if (total || !hasCustom) out.push("", ...(opts.family ? opts.family.lines : []), `${ar ? "الإجمالي" : "Total"}: ${moneyText(opts.family ? opts.family.total : total)}`, `${u().deposit(pct)}: ${moneyText(opts.family ? opts.family.deposit : FL.deposit(total, pct))}`);
    if (state.cart.some(isCustom)) out.push("", u().priceNote);
    if (state.cart.some(l => l.cs && isPending(l))) out.push("", u().csPriceNote);
    out.push("");
    out.push(`${ar ? "الاسم" : "Name"}: ${$("#c-name").value.trim()}`);
    out.push(`${ar ? "الموبايل" : "Mobile"}: ${normPhone($("#c-phone").value)}`); /* Latin digits so WhatsApp turns it into a link */
    out.push(`${ar ? "المحافظة" : "Governorate"}: ${$("#c-gov").value}`);
    if (opts.unregistered && emailOf()) out.push(`${ar ? "الإيميل" : "Email"}: ${emailOf()}`); /* registered: the shop has it already */
    if (FL.orderMap && FL.orderMap()) out.push(`${u().mapLine}: ${FL.orderMap()}`);
    if ($("#c-date").value) out.push(`${ar ? "محتاجها يوم" : "Needed by"}: ${dateText($("#c-date").value)}`);
    if ($("#c-notes").value.trim()) out.push(`${ar ? "ملاحظات" : "Notes"}: ${$("#c-notes").value.trim()}`);
    if (opts.code) out.push("", `${u().trackLine}: ${window.FLOREA.siteUrl}/track.html?code=${opts.code}`);
    if (opts.unregistered) out.push("", u().unregistered);
    return out.join("\n");
  }
  /* Egyptian mobile: 01[0125]xxxxxxxx, optionally with +20 / 0020 / 20 prefix; Arabic-Indic digits allowed */
  const normPhone = v => v.replace(/[\u0660-\u0669]/g, d => d.charCodeAt(0) - 0x660).replace(/[\s\-().]/g, "");
  /* optional, for the confirmation email: "" when left empty. The server does the real check and never refuses an order over it */
  const emailOf = () => { const el = $("#c-email"); return el ? el.value.trim() : ""; };
  const emailOk = v => v.length <= 190 && /^[^\s@<>()[\],;:"\\]+@[a-z0-9-]+(?:\.[a-z0-9-]+)+$/i.test(v);
  const phoneOk = v => /^(?:\+?20|0020|0)?1[0125]\d{8}$/.test(normPhone(v));
  function validCart() {
    /* a size that ran out since it was put in the bag: said here, before the server has to refuse the order */
    const short = state.cart.find(l => !isCustom(l) && sizeTrouble(l));
    if (short) { renderCart(); toast(`${pName(prodOf(short.id))}: ${sizeTrouble(short)}`); $(".line-bad")?.scrollIntoView({ block: "center" }); return false; }
    let first = null, phoneBad = false;
    ["#c-name", "#c-phone", "#c-gov"].forEach(s => {
      const el = $(s), empty = !el.value.trim(), bad = empty || (s === "#c-phone" && !phoneOk(el.value));
      if (bad && !empty) phoneBad = true;
      el.closest(".field").classList.toggle("invalid", bad);
      el.setAttribute("aria-invalid", bad);
      if (bad && !first) first = el;
    });
    if (first) { toast(first.id === "c-phone" && phoneBad ? u().phone : u().fill); first.focus(); return false; }
    const mail = $("#c-email");
    if (mail) {
      const bad = !!emailOf() && !emailOk(emailOf());
      mail.closest(".field").classList.toggle("invalid", bad); mail.setAttribute("aria-invalid", bad);
      if (bad) { toast(u().email); mail.focus(); return false; }
    }
    /* the optional "create an account" password: empty is fine, too short is said before the order goes */
    const pass = $("#c-pass");
    if (pass && !pass.closest("[hidden]") && pass.value && pass.value.length < 8) {
      pass.closest(".field").classList.add("invalid"); pass.setAttribute("aria-invalid", "true"); toast(u().aShort); pass.focus(); return false;
    }
    if (FL.family && !FL.family.ready()) return false; /* the total is being worked out with the code */
    if (FL.monthly && !FL.monthly.ready()) return false; /* two codes in the bag: she is asked which */
    return !FL.mapOk || FL.mapOk();
  }
  /* modal handling: page behind the drawer is inert, focus moves in, Tab wraps, focus returns on close */
  const BEHIND = ".skip, .promo, #header, main, .footer, .wa-float";
  const openCart = () => {
    const c = $("#cart"); if (c.classList.contains("open")) return;
    c.classList.add("open"); c.setAttribute("aria-hidden", "false"); document.body.classList.add("cart-open"); document.body.style.overflow = "hidden";
    $("#cart-btn").setAttribute("aria-expanded", "true");
    $$(BEHIND).forEach(e => e.inert = true);
    setTimeout(() => { $(".cart-head [data-close-cart]").focus({ preventScroll: true }); if (FL.monthly) FL.monthly.opened(); }, 30);
  };
  const closeCart = () => {
    const c = $("#cart"); if (!c.classList.contains("open")) return;
    c.classList.remove("open"); c.setAttribute("aria-hidden", "true"); document.body.classList.remove("cart-open"); document.body.style.overflow = "";
    $("#cart-btn").setAttribute("aria-expanded", "false");
    $$(BEHIND).forEach(e => e.inert = false);
    $("#cart-btn").focus({ preventScroll: true });
  };
  const trapTab = e => {
    if (e.key !== "Tab" || !$("#cart").classList.contains("open")) return;
    const f = $$("button, a[href], input, select, textarea", $(".cart-panel")).filter(x => !x.disabled && x.offsetParent !== null);
    if (!f.length) return;
    const a = f[0], z = f[f.length - 1];
    if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
    else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
  };

  /* what the visitor closes in one visit stays closed for that visit only; blocked storage: until the page is left */
  const visit = {}, ssGet = k => { try { return window.sessionStorage.getItem(k); } catch { return visit[k] || null; } };
  const ssSet = (k, v) => { visit[k] = v; try { window.sessionStorage.setItem(k, v); } catch { /* kept above */ } };
  /* one window a visit, the month's code (monthly.js) or the offers (offer.js). A tab opened from one of our own pages is the same visit,
     though its session starts empty; closing the site and coming back is a new one. Storage blocked: never, it would open on every page */
  const WINDOW = "fl-popup-visit";
  FL.visitWindow = {
    shown() {
      try {
        return !!window.sessionStorage.getItem(WINDOW)
          || (document.referrer.startsWith(`${location.origin}/`) && Date.now() - lsGet(WINDOW) < 18e5);
      } catch { return true; }
    },
    mark() { ssSet(WINDOW, "1"); lsSet(WINDOW, String(Date.now())); }
  };
  /* the moving bar: the dashboard turns it off (on: false) and says whether the visitor may close it (closable: true). Closed, it is
     back on the next visit, or at once when its line changes; the key is the same in both languages */
  function renderPromo() {
    /* an active season (theme.js) brings its own line; otherwise the catalog promo */
    const p = FL.catalog.settings.promo || {}, season = FL.seasonPromo && FL.seasonPromo();
    const t = p.on === false ? "" : season || (FL.catalog.settings.promo && tx(p)), key = season ? `season:${FL.theme.season}` : `${p.ar}|${p.en}`;
    const box = $("#promo"), can = p.closable === true;
    box.hidden = !t || (can && ssGet("fl-promo-closed") === key);
    let x = $(".promo-x", box);
    if (t && can && !x) {
      x = document.createElement("button");
      x.type = "button"; x.className = "promo-x";
      x.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
      box.append(x);
    }
    if (x) { x.hidden = !can; x.setAttribute("aria-label", u().promoClose); x.onclick = () => { ssSet("fl-promo-closed", key); box.hidden = true; }; }
    if (t) $("#promo-track").innerHTML = Array.from({ length: 6 }, (_, i) => `<span${i ? ' aria-hidden="true"' : ""}>${esc(t)}</span>`).join("");
  }
  function renderGov() {
    /* a signed-in account fills its own name and mobile; otherwise the details of the last order from this device */
    const last = lsJson("fl-me", {}), acct = (FL.accountMe && FL.accountMe()) || {}, sel = $("#c-gov"), me = Object.assign({}, last, acct), keep = sel.value || me.gov || "";
    [["#c-name", me.name], ["#c-phone", me.phone]].forEach(([s, v]) => { if (v && !$(s).value) $(s).value = v; });
    /* the remembered email is the last order's: not for an account with another mobile */
    const mail = $("#c-email"), end = v => normPhone(String(v || "")).slice(-10);
    if (mail && !mail.value && typeof last.email === "string" && (!acct.phone || end(acct.phone) === end(last.phone))) mail.value = last.email;
    sel.innerHTML = `<option value="">${u().gov}</option>` + FL.catalog.settings.governorates.map(g => `<option>${esc(g)}</option>`).join("");
    if (FL.catalog.settings.governorates.includes(keep)) sel.value = keep;
    if (FL.renderMap) FL.renderMap();
  }

  /* copy failed (blocked clipboard, in-app browsers): show the order in a selectable box with a clear message. null hides the box. */
  function showCopyFallback(text) {
    let box = $("#copy-fallback");
    if (text == null) { if (box) box.hidden = true; return; }
    if (!box) {
      box = document.createElement("div"); box.id = "copy-fallback"; box.className = "copy-fallback"; box.setAttribute("role", "alert");
      box.innerHTML = `<p></p><textarea readonly rows="9" dir="auto"></textarea>`;
      $("#copy-order").after(box);
    }
    box.hidden = false;
    $("p", box).textContent = u().copyFail;
    const ta = $("textarea", box); ta.value = text; ta.setAttribute("aria-label", u().copyFail);
    ta.focus(); ta.select();
  }

  /* wires header, language toggle and cart drawer. onLang() re-renders the page. */
  function initCommon(onLang) {
    sanitizeCart();
    $$("[data-i18n]").forEach(el => AR[el.dataset.i18n] = el.innerHTML);
    $$("[data-i18n-ph]").forEach(el => AR["ph_" + el.dataset.i18nPh] = el.placeholder);
    $$("[data-i18n-aria]").forEach(el => AR["aria_" + el.dataset.i18nAria] = el.getAttribute("aria-label"));
    $$("[data-wa]").forEach(a => a.href = waLink(""));
    const ig = igLink();
    $$("[data-ig], [data-ig-only]").forEach(el => { el.hidden = !ig; if (ig && el.tagName === "A") el.href = ig; });
    const yr = new Date().getFullYear(); $$("[data-year]").forEach(y => y.textContent = yr.toLocaleString(y.closest(".logo-ar") ? "ar-EG" : "en-US", { useGrouping: false }));

    bindLang(onLang);
    /* written as en/#shop because of <base>: with ?cat= or a campaign tag in the address that would reload the page */
    $$("a[href*='#']").forEach(a => { if (a.hash && !a.search && a.pathname === location.pathname) a.href = location.pathname + location.search + a.hash; });
    $("#menu-btn").onclick = () => { const o = $("#drawer-nav").classList.toggle("open"); $("#menu-btn").setAttribute("aria-expanded", o); };
    const closeMenu = back => { const n = $("#drawer-nav"); if (!n.classList.contains("open")) return; n.classList.remove("open"); $("#menu-btn").setAttribute("aria-expanded", false); if (back) $("#menu-btn").focus(); };
    $$("#drawer-nav a").forEach(a => a.addEventListener("click", () => { $("#drawer-nav").classList.remove("open"); $("#menu-btn").setAttribute("aria-expanded", false); }));
    /* on the home page a shelf opens in place; elsewhere the link goes there */
    $$("#header a[data-cat]").forEach(a => a.addEventListener("click", e => {
      if (e.metaKey || e.ctrlKey || e.shiftKey || !FL.showCat || !FL.showCat(a.dataset.cat, a.dataset.sub)) return;
      e.preventDefault(); a.blur(); /* closes the dropdown */
    }));
    $("#cart-btn").onclick = openCart;
    $$("[data-close-cart]").forEach(b => b.onclick = closeCart);
    document.addEventListener("keydown", e => { if (e.key === "Escape") { if ($("#cart").classList.contains("open")) closeCart(); else { closeMenu(true); document.activeElement?.closest?.(".nav") && document.activeElement.blur(); } } trapTab(e); });
    /* every order goes through FL.submitOrder (order.js): it opens the WhatsApp window on this click, registers the order, then fills the window in */
    $("#cart-form").addEventListener("focusin", tellCheckout);
    $("#cart-form").addEventListener("submit", e => { e.preventDefault(); tellCheckout(); if (validCart()) FL.submitOrder("wa"); });
    $("#copy-order").onclick = () => { if (validCart()) FL.submitOrder("ig"); };
    $$("#cart-form input, #cart-form select").forEach(i => i.addEventListener("input", () => { i.closest(".field")?.classList.remove("invalid"); i.removeAttribute("aria-invalid"); }));
    startFamily();
    startMonthly();
    startMeasure();
    const hdr = $("#header");
    /* the WhatsApp bubble waits until the first screen (which has its own CTA) is scrolled away */
    const onScroll = () => { hdr.classList.toggle("scrolled", scrollY > 10); document.body.classList.toggle("past-top", scrollY > 360); };
    addEventListener("scroll", onScroll, { passive: true }); onScroll();
  }

  /* shown instead of the page when the catalog can't be loaded: friendly message plus a retry button */
  const LOAD_ERR = {
    ar: { msg: "مش قادرين نحمّل المنتجات دلوقتي.", retry: "حاول تاني", toggle: "EN" },
    en: { msg: "We couldn't load the gifts right now.", retry: "Try again", toggle: "عربي" }
  };
  function showLoadError() {
    console.error("catalog load failed");
    const main = $("#main"); if (!main) return;
    const render = () => {
      const t = LOAD_ERR[L()];
      document.documentElement.lang = L(); document.documentElement.dir = L() === "ar" ? "rtl" : "ltr";
      document.documentElement.classList.remove("i18n-pending");
      main.innerHTML = `<div class="pdp-nf" role="alert"><img src="assets/img/placeholder.svg" alt="" width="120" height="120"><p>${t.msg}</p><button class="btn btn-dark" type="button" id="load-retry">${t.retry}</button></div>`;
      $("#load-retry").onclick = () => location.reload();
      const lb = $("#lang-btn"); if (lb) lb.textContent = t.toggle;
      /* nothing works without the catalog, so don't leave dead buttons in the header */
      ["#cart-btn", "#search-btn", "#fav-btn", "#menu-btn", "#acct-btn"].forEach(s => { const b = $(s); if (b) b.hidden = true; });
    };
    bindLang(render);
    render();
  }

  Object.assign(window.FL, { loadFamily, tell, tellOrder, FAMILY_CODE, sanitizeCart, setProducts, itemsTotal, isCustom, isPending, linePrice, sizesOf, sizeOf, sName, dimsText, dimsRows, areaPrice, csFits, bagged, priceHTML, addCustom, showCopyFallback, normPhone, phoneOk, emailOk, lsGet, lsSet, BEHIND, num, $, $$, IMG, small, srcset, esc, EN, AR, UI, COLORS, state, L, u, tx, pName, catOf, prodOf, money, moneyText, priceBoth, brandName, BRAND, SLOGAN, GROUPS, FAMILIES, waLink, igLink, save, toast,
    MONTHS, productUrl, home, altOf, imgsOf, heartHTML, quickHTML, cardHTML, bindCards, catUrl, addAlt, applyI18n, addToCart, renderCart, orderText, validCart, openCart, closeCart, renderPromo, renderGov, myOrders, rememberOrder, initCommon, imgFallback, showLoadError });
})();
