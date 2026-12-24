// Writes every page that is not edited by hand, from index.html, product.html, data/catalog.json and the texts in assets/js/common.js:
// - the marked parts of index.html and product.html that readers without JavaScript need (most AI crawlers and link previews):
//   the links to every product, the first questions, and the structured data (store, most loved list)
// - faq/, about/ and how-to-order/: the full version of what the home page sums up (texts below)
// - en/: the same pages in English, and en/product.html, the template of the server's English product pages (backend StorePages)
// Run: node scripts/build-pages.mjs   (after changing any of those files; then node scripts/build-sitemap.mjs if a page was added)
// No prices here: the dashboard owns them, and these files are not rebuilt when one changes (products/<id>.html pages are).
import { mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const read = f => readFileSync(join(root, f), "utf8");
const esc = s => String(s).replace(/[&<>"]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]);

/* the store's own settings, dictionary and questions, as the browser reads them */
const win = {};
new Function("window", "location", read("assets/js/config.js"))(win, { hostname: "" });
const { siteUrl, brand } = win.FLOREA;
new Function("window", "document", "location", read("assets/js/common.js"))(Object.assign(win, { FL: {} }), {}, { hostname: "" });
const { EN, UI } = win.FL;
const { categories, products, settings, occasions } = JSON.parse(read("data/catalog.json"));
/* the category and occasion pages the server writes (backend StoreCollections): their texts, and which ones exist */
const COLLECTIONS = JSON.parse(read("data/collections.json"));
const shelfSlug = id => Object.keys(COLLECTIONS.families).find(slug => COLLECTIONS.families[slug].shelf === id) || id;
export const collectionPath = id => `collections/${shelfSlug(id)}/`;
/* Arabic without its marks, so «تخرّج» and «تخرج» are the same word. Same rule as StoreCollections::plain() */
const plain = s => s.replace(/[\u064B-\u0652\u0640]/g, "");
/** The occasions that get a page: enough products name them in their own Arabic text. Same rule as StoreCollections::all(). */
const named = rule => products.filter(p => rule.match.some(m => plain(`${p.ar} ${p.dAr}`).includes(plain(m))));
export const occasionPages = () => occasions.filter(o => COLLECTIONS.occasions[o.id] && named(COLLECTIONS.occasions[o.id]).length >= COLLECTIONS.minOccasionProducts)
  .map(o => ({ id: o.id, path: `occasions/${o.id}/`, ...COLLECTIONS.occasions[o.id] }));
/** Every category and occasion page with its first product, in the order of StoreCollections::all(). */
export const listingPages = () => {
  const own = ids => categories.filter(c => ids.includes(c.id)).flatMap(c => products.filter(p => p.cat === c.id));
  return [...categories.map(c => [`collections/${c.id}/`, own([c.id])[0]]),
    ...Object.entries(COLLECTIONS.families).map(([slug, f]) => [`collections/${slug}/`, own(f.cats)[0]]),
    ...occasionPages().map(o => [o.path, named(o)[0]])].filter(([, first]) => first).map(([path, first]) => ({ path, first }));
};
/** The guides the server writes (backend StoreGuides), with the product that stands for each: data/guides/index.json gives their order. */
const guideFile = slug => JSON.parse(read(`data/guides/${slug}.json`));
export const guidePages = () => guideFile("index").order.map(slug => ({ slug, path: `guides/${slug}/`, ...guideFile(slug) }))
  .map(g => ({ ...g, first: g.cover.map(id => products.find(p => p.id === id)).find(Boolean) || products[0] }));
const PHONE = `+${settings.whatsapp}`; // the store's WhatsApp and phone; also in the dashboard settings

/** The full name, the same everywhere: it tells this store from others called فلوريا. Also in the footer and StorePages::llms(). */
const FULL_NAME = { ar: "فلوريا للورد والهدايا هاند ميد", en: "Floréa Handmade Flowers & Gifts" };
const RAFEEQ = { ar: "https://rafeeqbooks.com/", en: "https://rafeeqbooks.com/en" };

/** Pages with an address of their own in both languages, "" = home. */
export const PATHS = ["", "faq/", "about/", "how-to-order/", "privacy/"];
export const pageUrl = (lang, path) => `${siteUrl}/${lang === "en" ? "en/" : ""}${path}`;

/* ---------- structured data ---------- */
const ld = (data, id) => `<script type="application/ld+json"${id ? ` id="${id}"` : ""}>${JSON.stringify(data, null, 1).replace(/</g, "\\u003c")}</script>`;
const STORE = { "@id": `${siteUrl}/#store` };
const names = lang => [FULL_NAME[lang], FULL_NAME[lang === "ar" ? "en" : "ar"], brand[lang === "ar" ? "en" : "ar"],
  "Florea", "Florea Handmade", "فلوريا هاند ميد", "فلوريا ورد", "فلوريه", "فلورية", "فلورييا", "فلورا هاند ميد", "Floria Handmade", "ورد يزهر للأبد"];
/* no address or sameAs: the store has not published any yet (docs/HOSTING.md lists what is missing) */
const storeLd = lang => ({
  "@context": "https://schema.org", "@type": "OnlineStore", ...STORE, name: brand[lang], alternateName: names(lang),
  slogan: lang === "ar" ? "ورد يزهر للأبد" : "Forever in Bloom", url: `${siteUrl}/`,
  logo: `${siteUrl}/assets/icons/app-regular-512.png`, image: `${siteUrl}/assets/img/og.jpg`,
  description: lang === "ar" ? "ورد يزهر للأبد. ورد شنيل وإكسسوارات وميداليات تكريم وكروشيه هاند ميد بتتعمل بالطلب في مصر."
    : "Forever in Bloom. Handmade chenille flowers, accessories, award medals and crochet, made to order in Egypt.",
  telephone: PHONE, currenciesAccepted: "EGP", areaServed: { "@type": "Country", name: lang === "ar" ? "مصر" : "Egypt" }
});
const homeLd = lang => [
  ld({ "@context": "https://schema.org", "@type": "WebSite", "@id": `${siteUrl}/#website`, name: brand[lang], alternateName: names(lang), url: `${siteUrl}/`, inLanguage: ["ar", "en"], publisher: STORE,
    creator: { "@type": "Person", name: "Mohamed Mahmoud", url: "https://mohamedmahmoudea.github.io/portfolio/" } }),
  ld({ "@context": "https://schema.org", "@type": "ItemList", name: lang === "ar" ? "الأكثر طلباً" : EN.shop_title, /* kept in step with the dashboard by renderLoved() in app.js */
    itemListElement: products.filter(p => p.best).map((p, i) => ({ "@type": "ListItem", position: i + 1, name: p[lang], url: pageUrl(lang, `products/${p.id}.html`) })) }, "ld-loved")
].join("\n");
const faqLd = lang => ({ "@context": "https://schema.org", "@type": "FAQPage", inLanguage: lang,
  mainEntity: UI[lang].faq.map(([q, a]) => ({ "@type": "Question", name: q, acceptedAnswer: { "@type": "Answer", text: a } })) });

/* ---------- the menu: the same seven entries in the header and the phone drawer of every page ---------- */
const { GROUPS, FAMILIES } = win.FL;
const AR_MENU = { m_bouquets: "بوكيهات ورد", m_accessories: "إكسسوارات", m_medals: "ميداليات تكريم", "m_crochet-all": "كروشيه", "m_gifts-all": "هدايا وبوكسات", m_all: "الكل",
  g_small: "صغير", g_medium: "وسط", g_large: "كبير", g_box: "في بوكس وسلة", g_mix: "ميكس جوري وتوليب", g_hair: "إكسسوارات شعر", g_keys: "ميداليات مفاتيح", g_brooches: "بروشات وأساور", g_favors: "فواصل وتوزيعات",
  g_graduation: "تخرج", g_quran: "حفظ القرآن", g_sports: "بطولات رياضية", g_named: "بالاسم والتاريخ",
  "c_photo-bouquets": "بوكيهات بالصور", c_winter: "سكارفات وجوانتيات", c_bags: "شنط وجرابات", c_books: "أغلفة وفواصل كتب", c_shawls: "شالات", c_plush: "دباديب", c_crochet: "ورد كروشيه", "c_gift-boxes": "علب هدايا", c_frames: "براويز بتفاصيلك", c_pots: "ورد في أصيص", c_lamps: "أباجورات" };
const EXTRA = { bouquets: ["photo-bouquets"] }; // categories listed under another one
/* a shelf's own page; data-cat lets the home page open the shelf in place instead (bindLang() in common.js) */
const shelfLink = (key, cat, sub = "") => `<a href="./${collectionPath(cat)}${sub && `#${sub}`}" data-cat="${cat}"${sub && ` data-sub="${sub}"`} data-i18n="${key}">${AR_MENU[key]}</a>`;
const SHELVES = ["bouquets", "accessories", "medals", "crochet-all", "gifts-all"].map(id => [id, [...(GROUPS[id] || []).map(s => shelfLink(`g_${s}`, id, s)), ...(FAMILIES[id] || EXTRA[id] || []).map(c => shelfLink(`c_${c}`, c))]]);
const menuTail = at => `<a href="${at}#occasions" data-i18n="nav_occasions">المناسبات</a>`, customLink = at => `<a href="${at}#custom" data-i18n="nav_custom">صمّم هديتك</a>`;
const list = links => `<ul>${links.map(l => `<li>${l}</li>`).join("")}</ul>`;
const fillMenu = (html, at) => fill(fill(html, "menu", `\n<ul class="menu">${[...SHELVES.map(([id, links]) => `\n<li>${shelfLink(`m_${id}`, id)}${list(links)}</li>`), `\n<li>${menuTail(at)}</li>`, `\n<li>${customLink(at)}</li>`].join("")}\n</ul>`),
  "drawer", `${SHELVES.map(([id, links]) => `\n<details name="drawer"><summary><span data-i18n="m_${id}">${AR_MENU[`m_${id}`]}</span></summary>${list([shelfLink("m_all", id), ...links])}</details>`).join("")}\n${menuTail(at)}\n${customLink(at)}\n`);

/* ---------- marked parts ---------- */
const fill = (html, name, content) => {
  const re = new RegExp(`(<!-- ${name}:begin -->)[\\s\\S]*?(<!-- ${name}:end -->)`);
  if (!re.test(html)) throw new Error(`${name} markers missing`);
  return html.replace(re, (_, a, b) => a + content + b);
};
const faqList = faq => faq.map(([q, a], i) => `\n<details${i ? "" : " open"}><summary>${esc(q)}<i></i></summary><div class="faq-a">${esc(a)}</div></details>`).join("") + "\n";
const staticGrid = lang => `<div class="static-list">${categories.map(c => {
  const own = products.filter(p => p.cat === c.id);
  return own.length ? `\n<h4><a href="${collectionPath(c.id)}">${esc(c[lang])}</a></h4>\n<ul>${own.map(p => `\n<li><a href="products/${p.id}.html">${esc(p[lang])}</a>: ${esc(lang === "ar" ? p.dAr : p.dEn)}</li>`).join("")}\n</ul>` : "";
}).join("")}\n</div>`;
/* the home page shows the first three questions (renderFaq() in app.js); all of them, and the FAQPage data, are on /faq/ */
/* the occasions that have a page of their own, under the occasions rail */
const occasionLinks = lang => occasionPages().length ? `<p class="occ-links"><span>${lang === "ar" ? "هدايا حسب المناسبة:" : "Gifts by occasion:"}</span> ${occasionPages().map(o => `<a href="${o.path}">${esc(o[lang].h1)}</a>`).join(" ")}</p>` : "";
/* the guides, under the questions */
const guideLinks = lang => `<nav class="col-more" aria-label="${lang === "ar" ? "الدليل" : "Guides"}"><h3>${lang === "ar" ? "اقرا قبل ما تختار الهدية" : "Read before you choose a gift"}</h3><ul>${guidePages().map(g => `<li><a href="${g.path}">${esc(g[lang].name)}</a></li>`).join("")}</ul></nav>`;
const fillHome = (html, lang) => fill(fill(fill(fill(fill(fill(html, "store-data", ld(storeLd(lang), "ld-store")), "home-data", homeLd(lang)), "static-grid", staticGrid(lang)), "occasion-links", occasionLinks(lang)), "guide-links", guideLinks(lang)), "static-faq", faqList(UI[lang].faq.slice(0, 3)));
const fillTemplate = (html, lang) => fill(html, "store-data", ld(storeLd(lang), "ld-store"));

/* ---------- head ---------- */
const swap = (html, re, to) => {
  if (!re.test(html)) throw new Error(`nothing matches ${re}`);
  return html.replace(re, typeof to === "function" ? to : () => to);
};
const alternates = path => [["ar", "ar"], ["en", "en"], ["x-default", "ar"]].map(([code, lang]) => `<link rel="alternate" hreflang="${code}" href="${pageUrl(lang, path)}">`).join("\n");
/** m: title, desc (the same two for search results and for shares) */
function setHead(html, lang, path, m) {
  const url = pageUrl(lang, path);
  const meta = { 'name="description"': m.desc, 'property="og:site_name"': brand[lang], 'property="og:title"': m.title, 'property="og:image:alt"': m.title, 'property="og:description"': m.desc, 'property="og:url"': url,
    'property="og:locale"': lang === "ar" ? "ar_EG" : "en_US", 'property="og:locale:alternate"': lang === "ar" ? "en_US" : "ar_EG", 'name="twitter:title"': m.title, 'name="twitter:description"': m.desc };
  for (const [k, v] of Object.entries(meta)) html = swap(html, new RegExp(`<meta ${k} content="[^"]*">`), `<meta ${k} content="${esc(v)}">`);
  html = swap(html, /<title>[^<]*<\/title>/, `<title>${esc(m.title)}</title>`);
  return swap(html, /<link rel="canonical" href="[^"]*">/, `<link rel="canonical" href="${url}">`);
}

/* ---------- English ---------- */
/** One Arabic page -> its English twin under en/. Texts come from the same keys the browser would use. */
function toEnglish(html, path, m) {
  const t = k => { if (EN[k] === undefined) throw new Error(`common.js: EN.${k} missing`); return EN[k]; };
  const at = path.replace(/[^/]*$/, ""); // folder of the page
  html = swap(html, /<html lang="ar" dir="rtl"/, '<html lang="en" dir="ltr"');
  html = swap(html, /<meta charset="utf-8">(?:\s*<base [^>]*>)?/, `<meta charset="utf-8">\n<base href="../${at.replace(/[^/]+\//g, "../")}">`);
  html = setHead(html, "en", path, m);
  html = html.replace(/(<(\w+)\b[^>]*\bdata-i18n="([\w-]+)"[^>]*>)[\s\S]*?(<\/\2>)/g, (_, open, tag, k, close) => open + t(k) + close)
    .replace(/<[^>]*\bdata-i18n-aria="(\w+)"[^>]*>/g, (tag, k) => tag.replace(/aria-label="[^"]*"/, `aria-label="${esc(t(k))}"`))
    .replace(/<[^>]*\bdata-i18n-ph="(\w+)"[^>]*>/g, (tag, k) => tag.replace(/placeholder="[^"]*"/, `placeholder="${esc(t(k))}"`))
    .replace(/alt="[^"]*" data-en-alt="([^"]*)"/g, 'alt="$1"');
  // the hero photo with its empty side on the left
  html = html.replaceAll("flower-box-rtl-", "flower-box-ltr-").replace('<picture class="on" data-d="rtl">', '<picture class="on" data-d="ltr">');
  // with a <base>, "#shop" alone would point at the Arabic home page
  html = html.replace(/href="#([\w-]+)"/g, `href="en/${path}#$1"`)
    .replace(/href="\.\/([^"]*)"/g, 'href="en/$1"')
    .replace(/href="((?:faq|about|how-to-order|privacy|guides|products|collections|occasions)\/[^"]*)"/g, 'href="en/$1"')
    .replaceAll(`href="${RAFEEQ.ar}"`, `href="${RAFEEQ.en}"`);
  return swap(html, /<a class="lang-btn"[^>]*>[^<]*<\/a>/, `<a class="lang-btn" id="lang-btn" href="./${path}" hreflang="ar" lang="ar">عربي</a>`);
}

/* ---------- faq/, about/, how-to-order/, privacy/ ---------- */
const CRUMB = { ar: { nav: "مسار الصفحة", home: "الرئيسية" }, en: { nav: "Breadcrumb", home: "Home" } };
const dir = lang => lang === "en" ? "en/" : "./";
const crumbs = (lang, h1) => `<nav class="crumbs" aria-label="${CRUMB[lang].nav}"><ol><li><a href="${dir(lang)}">${CRUMB[lang].home}</a></li><li aria-current="page">${h1}</li></ol></nav>`;
const crumbsLd = (lang, path, h1) => ({ "@context": "https://schema.org", "@type": "BreadcrumbList", itemListElement: [[brand[lang], pageUrl(lang, "")], [h1, pageUrl(lang, path)]].map(([name, item], i) => ({ "@type": "ListItem", position: i + 1, name, item })) });

const PAGE = {
  "faq/": {
    ar: { h1: "أسئلة شائعة عن ورد الشنيل والكروشيه", title: "أسئلة عن ورد الشنيل والكروشيه والطلب | فلوريا", desc: "ورد الشنيل بيدبل؟ وإيه الفرق بينه وبين الكروشيه؟ إجابات فلوريا عن العناية بالورد، تغيير الألوان، مدة التنفيذ، الشحن، والدفع بعربون ٥٠٪." },
    en: { h1: "Questions about chenille and crochet flowers", title: "Chenille & crochet flowers: your questions | Floréa", desc: "Do chenille flowers wilt? How do they differ from crochet? Floréa's answers on care, colours, making time, shipping by governorate and the 50% deposit." },
    data: lang => [ld(faqLd(lang), "ld-faq")],
    body: lang => `<h2>${lang === "ar" ? "الورد والتصميم" : "The flowers and the design"}</h2>
<div class="faq-list">${faqList(UI[lang].faq.filter(q => q[2]))}</div>
<h2>${lang === "ar" ? "الطلب والشحن والدفع" : "Ordering, shipping and payment"}</h2>
<div class="faq-list">${faqList(UI[lang].faq.filter(q => !q[2]))}</div>
<div class="doc-next">${lang === "ar" ? `<a class="btn btn-dark" href="./#shop">شوف الهدايا</a><a class="btn btn-outline" href="how-to-order/">إزاي تطلب</a><a class="btn btn-outline" href="track.html">تتبّع طلبك</a>`
    : `<a class="btn btn-dark" href="en/#shop">See the gifts</a><a class="btn btn-outline" href="en/how-to-order/">How to order</a><a class="btn btn-outline" href="track.html">Track your order</a>`}</div>`
  },
  "how-to-order/": {
    ar: { h1: "إزاي تطلب بوكيه أو هدية من فلوريا", title: "إزاي تطلب بوكيه أو هدية هاند ميد أونلاين | فلوريا", desc: "خطوات طلب بوكيه ورد أو هدية هاند ميد من فلوريا: اختارها أو صمّمها، ابعت الطلب على واتساب، أكّد بعربون ٥٠٪ والباقي عند الاستلام، والشحن حسب المحافظة." },
    en: { h1: "How to order a bouquet or gift from Floréa", title: "How to order a handmade bouquet or gift | Floréa", desc: "Ordering a handmade bouquet or gift from Floréa: choose or design it, send the order on WhatsApp, confirm with a 50% deposit and pay the rest on delivery." },
    body: (lang, home) => {
      const steps = home.match(/<ol class="steps reveal">[\s\S]*?<\/ol>/)[0].replace(" reveal", "");
      return lang === "ar" ? `<p>كل قطعة في فلوريا بتتعمل لما تطلبها. الطلب بيبدأ من الموقع ويتأكد معاك على واتساب.</p>
<h2>الخطوات</h2>
${steps}
<h2>العربون والدفع</h2>
<p>الطلب بيتأكد بعربون ٥٠٪ عشان نبدأ الشغل، والباقي عند الاستلام. بنقولك طرق الدفع المتاحة وقت التأكيد.</p>
<h2>الشحن وتكلفته</h2>
<p>الشحن غالبًا من ٧٠ لـ ١٢٠ جنيه حسب المحافظة وحجم القطعة. بنأكدلك المبلغ على واتساب قبل ما تدفع العربون.</p>
<h2>مدة التنفيذ والتوصيل</h2>
<p>التجهيز من يومين لـ ١٠ أيام بعد العربون، والمدة مكتوبة في صفحة كل منتج. الهدية اللي من تصميمك بتاخد حوالي ٧ أيام.</p>
<p>التوصيل بعد التجهيز من ٣ لـ ١٠ أيام حسب المحافظة. لو عندك ميعاد قريب قولنا الأول.</p>
<h2>الإلغاء والاستبدال</h2>
<p>لو لغيت قبل ما نبدأ الشغل، العربون بيرجعلك كامل. بعد ما نبدأ مش بيرجع، لأن القطعة بتتعمل مخصوص ليك.</p>
<p>كل قطعة بتتعمل مخصوص بألوانك، فمش بترجع لو غيّرت رأيك. لكن لو وصلتك مكسورة أو فيها عيب أو مختلفة عن اللي اتفقنا عليه، ابعتلنا صورتها على واتساب أول ما تستلم، وبحد أقصى ٣٠ يوم. هنصلّحها أو نعملها من جديد أو نرجّعلك فلوسك، والشحن علينا.</p>
<h2>لو الهدية من تصميمك</h2>
<p>من قسم <a href="./#custom">صمّم هديتك</a> اختار نوع الهدية ولحد ٣ ألوان والمناسبة، واكتب كلام الكارت (لحد ١٦٠ حرف). السعر بنبعته لك على واتساب بعد ما نشوف التفاصيل، ومعاه صورة التصميم قبل ما نبدأ.</p>
<h2>بعد الطلب</h2>
<p>كل طلب بيتسجّل بكود. تقدر تعرف وصل لفين من صفحة <a href="track.html">تتبّع طلبك</a> بالكود ورقم الموبايل.</p>
<div class="doc-next"><a class="btn btn-dark" href="./#shop">اختار هديتك</a><a class="btn btn-outline" href="faq/">أسئلة شائعة</a></div>`
        : `<p>Every Floréa piece is made when you order it. You start on this site and we confirm the order with you on WhatsApp.</p>
<h2>The steps</h2>
${steps}
<h2>Deposit and payment</h2>
<p>Orders are confirmed with a 50% deposit so we can start, and the rest is paid on delivery. We tell you the available payment methods when we confirm.</p>
<h2>Shipping</h2>
<p>Shipping is usually EGP 70 to 120, depending on the governorate and the size of the piece, and we confirm the amount on WhatsApp before you pay the deposit.</p>
<h2>Making and delivery time</h2>
<p>We need 2 to 10 days to make a piece after the deposit, and each product page gives its own time. A gift of your own design takes about 7 days.</p>
<p>Delivery after that takes 3 to 10 days, depending on the governorate. If your date is close, tell us first.</p>
<h2>Cancelling and exchanges</h2>
<p>If you cancel before we start, you get the whole deposit back. Once we have started it is not refundable, because the piece is being made just for you.</p>
<p>Every piece is made in your colours, so it cannot be returned for a change of mind. If it arrives broken, faulty or different from what we agreed, send us a photo on WhatsApp as soon as you get it, and within 30 days at most. We repair it, make it again or refund you, and we pay the shipping.</p>
<h2>If you design the gift yourself</h2>
<p>In <a href="en/#custom">Design yours</a>, pick the kind of gift, up to 3 colours and the occasion, and write the card (up to 160 characters). We send the price on WhatsApp once we see the details, with a picture of the design before we start.</p>
<h2>After you order</h2>
<p>Every registered order has a code. The <a href="track.html">order tracking page</a> shows where it is, with the code and your mobile number.</p>
<div class="doc-next"><a class="btn btn-dark" href="en/#shop">Choose your gift</a><a class="btn btn-outline" href="en/faq/">Questions</a></div>`;
    }
  },
  /* what the shop really collects: change it with the forms (docs/UNFINISHED-AND-NOTICES.md) */
  "privacy/": {
    ar: { h1: "الخصوصية: بياناتك عندنا", title: "الخصوصية وبياناتك عند فلوريا | فلوريا", desc: "فلوريا بتحفظ إيه من بياناتك لما تطلب أو تعمل حساب أو تكتب بياناتك وما تكمّلش، وبتستخدمها في إيه، ومين بيشوفها، وإزاي تطلب تعديلها أو مسحها." },
    en: { h1: "Privacy: your details with us", title: "Privacy and your details at Floréa | Floréa", desc: "What Floréa keeps when you order, open an account or type your details without finishing, what we use it for, who sees it, and how to have it deleted." },
    body: lang => lang === "ar" ? `<p>بنحتاج شوية بيانات عشان نعمل طلبك ونوصّله ونكلمك بخصوصه. هنا بنقولك بنحفظ إيه، وليه، وإزاي يتمسح.</p>
<h2>بنحفظ إيه؟</h2>
<ul class="doc-list">
<li>في الطلب: اسمك وموبايلك ومحافظتك، والقطع اللي طلبتها وألوانها وكلام الكارت. ولو كتبتهم: إيميلك، والميعاد، وملاحظاتك، ومكان التوصيل على الخريطة. وبنسجّل معاه عنوان التوصيل والمدفوع اللي بنتفق عليهم معاك.</li>
<li>لو طلبت برواز بصورتك: الصورة اللي رفعتها، عشان نشتغل عليها.</li>
<li>في الحساب: اسمك وموبايلك، ومفضّلتك وشنطتك وطلباتك، وكلمة سر مشفّرة محدش عندنا يقدر يقراها. ولو كتبت إيميلك في الحساب: بنبعتلك عليه تذكير بكود الخصم الشهري، وتقدر توقّفه في أي وقت.</li>
<li>على جهازك إنت: شنطتك ومفضّلتك، وبيانات آخر طلب عشان ماتكتبهاش تاني، وأكواد طلباتك، ورقم عشوائي بيميّز المتصفح ده.</li>
</ul>
<h2>كتبت بياناتك وما كمّلتش؟</h2>
<p>أول ما تكتب موبايل أو إيميل صحيح في الطلب أو الحساب الجديد، بنحفظ الاسم والموبايل والإيميل والمحافظة والقطع اللي في شنطتك، حتى لو ما ضغطتش على زرار الإرسال. ده عشان نقدر نكلمك ونساعدك لو حاجة وقفت معاك.</p>
<ul class="doc-list">
<li>كلمة السر والملاحظات ومكانك على الخريطة مش بنحفظهم قبل ما تضغط.</li>
<li>لو اخترت صورة لبرواز، بتترفع أول ما تختارها، وبنمسحها بعد كام يوم لو ما طلبتش. ولو ليك حساب، شنطتك بتتحفظ فيه بكلام الكارت.</li>
<li>البيانات دي بتتمسح لوحدها أول ما تكمّل طلبك أو حسابك، أو بعد ٣٠ يوم.</li>
<li>عايزها تتمسح قبل كده؟ ابعتلنا وهنمسحها.</li>
</ul>
<h2>بنستخدمها في إيه؟</h2>
<p>في تأكيد الطلب وتجهيزه وتوصيله، ومتابعته معاك بالتليفون أو واتساب أو الإيميل، وفي الرد على أسئلتك ومساعدتك تكمّل طلبك.</p>
<h2>مين بيشوفها؟</h2>
<p>فريق فلوريا المسؤول عن الطلبات، واللي بيوصّل الطلب بالقدر اللي يوصّله بس. مش بنبيع بياناتك لحد.</p>
<p>لو معاك كود من عائلة متاجرنا، الكود بيقول إن العرض ليك وبس. مفيهوش اسمك ولا موبايلك.</p>
<h2>القياس والإعلانات</h2>
<p>ممكن الموقع يستخدم أدوات من ميتا وجوجل عشان نعرف الصفحات والإعلانات اللي بتفيد. اسمك وموبايلك وإيميلك مش بيتبعتوا ليهم.</p>
<h2>عايز تعدّل بياناتك أو تمسحها؟</h2>
<p>كلّمنا على واتساب أو بالتليفون: <a href="https://wa.me/${settings.whatsapp}" dir="ltr">${PHONE}</a></p>
<div class="doc-next"><a class="btn btn-dark" href="./#shop">شوف الهدايا</a><a class="btn btn-outline" href="how-to-order/">إزاي تطلب</a></div>`
      : `<p>We need a few details to make your order, deliver it and contact you about it. This page says what we keep, why, and how to have it deleted.</p>
<h2>What do we keep?</h2>
<ul class="doc-list">
<li>With an order: your name, mobile number and governorate, the pieces you ordered, their colours and the card's words. If you wrote them: your email, the date, your notes and the delivery place on the map. We add the delivery address and the payments we agree on with you.</li>
<li>If you ordered a frame with your photo: the photo you uploaded, so we can work on it.</li>
<li>With an account: your name and mobile number, your favourites, bag and orders, and an encrypted password that nobody here can read. If you add your email to the account, we send your monthly discount reminder there, and you can stop it at any time.</li>
<li>On your own device: your bag and favourites, and the details of your last order so you do not type them again, your order codes, and a random number that marks this browser.</li>
</ul>
<h2>Typed your details and did not finish?</h2>
<p>As soon as you type a valid mobile number or email in the order or new-account form, we keep the name, mobile number, email, governorate and the pieces in your bag, even if you do not press send. This lets us contact you and help if something stopped you.</p>
<ul class="doc-list">
<li>Your password, notes and place on the map are not kept before you press.</li>
<li>If you choose a photo for a frame, it is uploaded as soon as you choose it, and we delete it after a few days if you do not order. If you have an account, your bag is kept in it with the card's words.</li>
<li>These details are deleted on their own as soon as you finish your order or account, or after 30 days.</li>
<li>Want them deleted sooner? Message us and we will delete them.</li>
</ul>
<h2>What do we use them for?</h2>
<p>To confirm, make and deliver your order, to follow it with you by phone, WhatsApp or email, and to answer your questions and help you finish your order.</p>
<h2>Who sees them?</h2>
<p>The Floréa team that handles orders, and whoever delivers the order, only as much as delivery needs. We do not sell your details to anyone.</p>
<p>If you have a code from our family of shops, the code only says that the offer is yours. It does not hold your name or mobile number.</p>
<h2>Measurement and ads</h2>
<p>The website may use tools from Meta and Google to learn which pages and ads are useful. Your name, mobile number and email are not sent to them.</p>
<h2>Want to correct or delete your details?</h2>
<p>Talk to us on WhatsApp or by phone: <a href="https://wa.me/${settings.whatsapp}">${PHONE}</a></p>
<div class="doc-next"><a class="btn btn-dark" href="en/#shop">See the gifts</a><a class="btn btn-outline" href="en/how-to-order/">How to order</a></div>`
  },
  "about/": {
    type: "AboutPage",
    ar: { h1: "عن فلوريا: ورد شنيل وهدايا هاند ميد", title: "عن فلوريا: متجر ورد شنيل وكروشيه وهدايا هاند ميد", desc: "فلوريا متجر أونلاين في مصر لبوكيهات ورد الشنيل والكروشيه والإكسسوارات وميداليات التكريم. اعرف إزاي بنعمل الورد بالإيد، وكل قطعة بتتعمل حسب الطلب." },
    en: { h1: "About Floréa: handmade flowers and gifts", title: "About Floréa: handmade chenille flowers and gifts in Egypt", desc: "Floréa is an online store in Egypt for chenille and crochet flower bouquets, accessories and award medals. See how we make each flower by hand, to order." },
    body: (lang, home) => {
      const imgs = [...home.matchAll(/<img src="assets\/img\/scenes\/make-\d\.webp"[^>]*>/g)].map(m => m[0]).join("\n");
      const kinds = categories.filter(c => products.some(p => p.cat === c.id)).map(c => `<li><a href="${lang === "en" ? "en/" : ""}${collectionPath(c.id)}">${esc(c[lang])}</a></li>`).join("\n");
      return lang === "ar" ? `<p>فلوريا بدأت بفكرة بسيطة: إن تفصيلة صغيرة تقدر تخلّي الهدية أقرب للقلب. بنبدأ بفكرتك، ونحوّلها بإيدينا لبوكيه أو ميدالية أو برواز أو هدية شبه الشخص اللي اخترته.</p>
<p>كل قطعة بتتعمل مخصوص: بنسمعك الأول، نختار الألوان سوا، ونكون صريحين معاك في الخامات والمواعيد.</p>
<h2>إزاي بنعمل ورد الشنيل بالإيد</h2>
<p>الشنيل سلك ملفوف بوبر ناعم. بنختار اللون، بنتني البتلات واحدة واحدة بالإيد، بنجمّع القلب والساق والورق، وبعدها نلفّ البوكيه بالورق والشريط وكارت بكلامك. عشان كده مفيش وردتين زي بعض بالظبط.</p>
<div class="story-pics">${imgs}</div>
<h2>بنعمل إيه: بوكيهات وكروشيه وهدايا</h2>
<ul class="doc-list">
${kinds}
</ul>
<h2>كلّمنا</h2>
<p>واتساب وتليفون: <a href="https://wa.me/${settings.whatsapp}" dir="ltr">${PHONE}</a></p>
<h2>الاسم والعنوان</h2>
<p>الاسم الكامل: ${FULL_NAME.ar}.</p>
<p>بالإنجليزي: <span lang="en" dir="ltr">${esc(FULL_NAME.en)}</span>.</p>
<p>فلوريا متجر أونلاين في مصر لورد الشنيل والكروشيه، مش محل ورد طبيعي. موقعنا الرسمي: <bdi dir="ltr">${new URL(siteUrl).hostname}</bdi></p>
<p>وعندنا متجر شقيق للكتب: <a href="${RAFEEQ.ar}">مكتبة رفيق</a>.</p>
<div class="doc-next"><a class="btn btn-dark" href="./#shop">شوف الهدايا</a><a class="btn btn-outline" href="how-to-order/">إزاي تطلب</a></div>`
        : `<p>${EN.st_p1}</p>
<p>Every piece is made to order: we listen first, choose the colours together, and stay honest about materials and timing.</p>
<h2>How we make chenille flowers by hand</h2>
<p>Chenille is wire wrapped in a soft pile. We choose the colour, bend the petals by hand one at a time, build the heart, stem and leaves, then wrap the bouquet in paper and ribbon with a card in your words. That is why no two flowers are exactly alike.</p>
<div class="story-pics">${imgs}</div>
<h2>What we make: bouquets, crochet and gifts</h2>
<ul class="doc-list">
${kinds}
</ul>
<h2>Talk to us</h2>
<p>WhatsApp and phone: <a href="https://wa.me/${settings.whatsapp}">${PHONE}</a></p>
<h2>Our name and address</h2>
<p>Full name: ${esc(FULL_NAME.en)}.</p>
<p>In Arabic: <span lang="ar" dir="rtl">${FULL_NAME.ar}</span>.</p>
<p>Floréa is an online store in Egypt for chenille and crochet flowers, not a fresh flower shop. Our official website: ${new URL(siteUrl).hostname}</p>
<p>We also have a sister bookshop: <a href="${RAFEEQ.en}">Rafeeq</a>.</p>
<div class="doc-next"><a class="btn btn-dark" href="en/#shop">See the gifts</a><a class="btn btn-outline" href="en/how-to-order/">How to order</a></div>`;
    }
  }
};

/** A content page: product.html's header, footer and bag around the page's own text. */
function docPage(shell, home, lang, path) {
  const p = PAGE[path], m = p[lang];
  if (lang === "ar") {
    shell = swap(shell, /<meta charset="utf-8">/, '<meta charset="utf-8">\n<base href="../">').replace('data-path="product.html"', `data-path="${path}"`)
      .replace('href="#main"', `href="${path}#main"`).replace('href="en/product.html" hreflang', `href="en/${path}" hreflang`);
    shell = setHead(shell, lang, path, m);
  } else shell = toEnglish(shell.replace('data-path="product.html"', `data-path="${path}"`), path, m);
  shell = fillTemplate(shell, lang);
  shell = swap(shell, /<meta name="robots" content="noindex">/, '<meta name="robots" content="index, follow, max-image-preview:large">');
  shell = swap(shell, /<meta property="og:type" content="product">/, '<meta property="og:type" content="website">');
  shell = swap(shell, /(<link rel="canonical"[^>]*>)/, (_, c) => `${c}\n${alternates(path)}`);
  const data = [ld({ "@context": "https://schema.org", "@type": p.type || "WebPage", name: m.h1, description: m.desc, url: pageUrl(lang, path), inLanguage: lang, isPartOf: { "@type": "WebSite", name: brand[lang], url: `${siteUrl}/` }, about: STORE }),
    ld(crumbsLd(lang, path, m.h1)), ...(p.data ? p.data(lang) : [])];
  shell = swap(shell, /<!-- store-data:end -->/, `<!-- store-data:end -->\n${data.join("\n")}`);
  shell = swap(shell, /assets\/js\/product\.js/, "assets/js/page.js").replace('<body class="pdp-page">', "<body>");
  return swap(shell, /<main id="main">[\s\S]*<\/main>/, `<main id="main">\n<div class="wrap doc">\n${crumbs(lang, m.h1)}\n<h1>${m.h1}</h1>\n${p.body(lang, home)}\n</div>\n</main>`);
}

const EN_HEAD = {
  home: { title: "Handmade Gifts, Chenille Flowers & Crochet in Egypt | Floréa", desc: "Handmade gifts made to order in Egypt: chenille flower bouquets and crochet for graduations, engagements, birthdays and new babies. Choose your colours." },
  product: { title: "Floréa | Handmade flowers & gifts", desc: "Floréa: handmade flowers and gifts, made to order in Egypt." }
};

/** Every written page: { "index.html": html, "en/index.html": html, … } with \n line ends. */
export function buildPages() {
  const src = f => read(f).replace(/\r\n/g, "\n");
  const home = fillMenu(src("index.html"), ""), template = fillMenu(src("product.html"), "./");
  const enHome = toEnglish(home, "", EN_HEAD.home);
  const out = {
    "index.html": fillHome(home, "ar"),
    "product.html": fillTemplate(template, "ar"),
    "track.html": fillMenu(src("track.html"), "./"),
    "en/index.html": fillHome(enHome, "en").replace(/(<a href=")(products|collections|occasions|guides)\//g, "$1en/$2/"),
    "en/product.html": fillTemplate(toEnglish(template, "product.html", EN_HEAD.product), "en")
  };
  for (const path of PATHS.slice(1)) {
    out[`${path}index.html`] = docPage(template, home, "ar", path);
    out[`en/${path}index.html`] = docPage(template, enHome, "en", path);
  }
  return out;
}

if (import.meta.url === pathToFileURL(process.argv[1]).href) {
  const eol = read("index.html").includes("\r\n") ? "\r\n" : "\n", pages = buildPages();
  for (const [f, html] of Object.entries(pages)) {
    mkdirSync(dirname(join(root, f)), { recursive: true });
    writeFileSync(join(root, f), html.replace(/\n/g, eol));
  }
  console.log(`${Object.keys(pages).length} pages written: ${Object.keys(pages).join(", ")}`);
}
