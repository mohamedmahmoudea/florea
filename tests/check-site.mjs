// فحوصات ثابتة من غير dependencies: node tests/check-site.mjs
import { readFileSync, readdirSync, existsSync, statSync } from 'node:fs';
import { join, dirname, resolve, extname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const checks = [];
const check = (name, fn) => checks.push({ name, fn });

const list = (dir, exts) => {
  const d = join(ROOT, dir);
  return existsSync(d) ? readdirSync(d).filter(f => statSync(join(d, f)).isFile() && !/^google[0-9a-f]{16}\.html$/.test(f) /* Search Console's ownership file, not a page */ && (!exts || exts.includes(extname(f)))).map(f => join(dir, f)) : [];
};
const read = rel => readFileSync(join(ROOT, rel), 'utf8');
/* written by scripts/build-pages.mjs, beside the pages at the root */
const CONTENT = ['faq', 'about', 'how-to-order', 'privacy'], SUBPAGES = [...CONTENT, 'en', ...CONTENT.map(d => `en/${d}`)].flatMap(d => list(d, ['.html'])).map(f => f.replaceAll('\\', '/'));
const htmlPages = () => [...list('', ['.html']), ...SUBPAGES];
const textFiles = () => [...htmlPages(), ...list('assets/js', ['.js']), ...list('assets/css', ['.css']), ...list('scripts'), 'manifest.webmanifest'].filter(f => existsSync(join(ROOT, f)));

check('no-laffora', () => {
  const re = /laffora|لافورا|lf-(cart|lang)/i, errors = [];
  for (const f of textFiles()) read(f).split(/\r?\n/).forEach((l, i) => { if (re.test(l)) errors.push(`${f}:${i + 1}: ${l.trim().slice(0, 80)}`); });
  return errors;
});

check('local-refs-exist', () => {
  const errors = [], skip = /^(https?:|\/\/|#|data:|mailto:|tel:|javascript:)/i, ids = new Set(['products/theme.js', ...catalog().products.map(x => `products/${x.id}.html`)]);
  const test = (file, ref, base) => {
    ref = ref.trim();
    if (!ref || skip.test(ref) || ref.includes('${')) return;
    const p = ref.split(/[?#]/)[0];
    if (ids.has(p.replace(/^en\//, '')) || /^(\.\/)?(en\/)?((collections|occasions|guides)\/[a-z0-9-]+|guides)\/$/.test(p)) return; // written on the server (backend StorePages)
    const target = p.startsWith('/') ? join(ROOT, p) : join(ROOT, dirname(file), base, p);
    if (!existsSync(target)) errors.push(`${file}: ${ref}`);
  };
  for (const f of [...htmlPages(), ...list('assets/css', ['.css'])]) {
    const base = (read(f).match(/<base href="(\.[^"]*)">/) || [, ''])[1];
    const s = read(f).replace(/url\(\s*"data:[^"]*"\s*\)|url\(\s*'data:[^']*'\s*\)/g, ''); /* inline SVGs reference their own ids (href='#g'), not files */
    for (const m of s.matchAll(/\b(?:src|href)\s*=\s*["']([^"']*)["']/g)) test(f, m[1], base);
    for (const m of s.matchAll(/\bsrcset\s*=\s*["']([^"']*)["']/g)) m[1].split(',').forEach(c => test(f, c.trim().split(/\s+/)[0], base));
    for (const m of s.matchAll(/url\(\s*["']?([^"')]*)["']?\s*\)/g)) test(f, m[1], base);
  }
  return errors;
});

const allFiles = () => [...textFiles(), ...list('assets/fonts', ['.css'])];

check('no-google-fonts', () => {
  const errors = [];
  for (const f of allFiles()) read(f).split(/\r?\n/).forEach((l, i) => { if (/fonts\.googleapis|fonts\.gstatic/i.test(l)) errors.push(`${f}:${i + 1}`); });
  return errors;
});

check('logo-per-language', () => {
  const errors = [];
  for (const f of htmlPages()) {
    const s = read(f);
    const logo = s.match(/<a\b[^>]*class="[^"]*\blogo\b[^"]*"[^>]*>([\s\S]*?)<\/a>/);
    if (!logo || !/<img\b[^>]*class="logo-ar"/.test(logo[1]) || !/<img\b[^>]*class="logo-en"/.test(logo[1])) errors.push(`${f}: a.logo must contain img.logo-ar and img.logo-en`);
    if (!/<img\b[^>]*class="[^"]*\blogo-ar\b/.test(s) || !/<img\b[^>]*class="[^"]*\blogo-en\b/.test(s)) errors.push(`${f}: missing logo-ar/logo-en`);
  }
  for (const f of allFiles()) if (/bilingual/i.test(read(f))) errors.push(`${f}: mentions bilingual`);
  const css = read('assets/css/style.css').replace(/\s+/g, ' ');
  if (!css.includes('html[lang="ar"] .logo-en, html[lang="en"] .logo-ar { display: none }') && !css.includes('html[lang="ar"] .logo-en,html[lang="en"] .logo-ar{display:none}')) errors.push('style.css: missing per-language logo rule');
  for (const n of ['ar', 'ar-white', 'en', 'en-white']) if (!existsSync(join(ROOT, `assets/img/logo/${n}.svg`))) errors.push(`missing assets/img/logo/${n}.svg`);
  for (const f of list('assets/img/logo', ['.svg'])) {
    const s = read(f);
    if (f.endsWith('-white.svg') && /#482d43|#2d202c/i.test(s)) errors.push(`${f}: dark colour in white logo`);
    if (/[\u0600-\u06FF]/.test(s.match(/<(title|desc)[\s\S]*?<\/(title|desc)>/g)?.join('') || '') && /Floréa/.test(s.match(/<(title|desc)[\s\S]*?<\/(title|desc)>/g)?.join('') || '')) errors.push(`${f}: mixed-language metadata`);
  }
  return errors;
});

check('tokens', () => {
  const css = read('assets/css/style.css'), root = (css.match(/:root\s*\{([\s\S]*?)\}/) || [, ''])[1];
  const want = { plum: '#482D43', ink: '#2D202C', ivory: '#F7EFE7', paper: '#FFF9F3', mauve: '#875369', rose: '#E4A6B2', lilac: '#C4A4D3', cream: '#F5DCB3', olive: '#52623A', line: '#DDD0CA', success: '#386449', error: '#9B3446', focus: '#704D86' };
  const errors = [];
  for (const [k, v] of Object.entries(want)) if (!new RegExp(`--${k}\\s*:\\s*${v}\\b`, 'i').test(root)) errors.push(`--${k} should be ${v}`);
  for (const [k, v] of [['display', '"Cormorant Garamond"'], ['body', '"DM Sans"'], ['arabic', '"Noto Naskh Arabic"']]) if (!new RegExp(`--${k}\\s*:\\s*${v}`).test(css)) errors.push(`--${k} should start with ${v}`);
  css.split(/\r?\n/).forEach((l, i) => { if (!/^\s*--[\w-]+\s*:/.test(l) && /#[0-9A-Fa-f]{6}\b/.test(l.replace(/^\s*--.*$/, ''))) errors.push(`style.css:${i + 1}: hardcoded hex`); });
  return errors;
});

check('lang-before-paint', () => {
  const errors = [];
  for (const f of htmlPages()) {
    const s = read(f), head = s.slice(0, s.indexOf('</head>'));
    const sc = head.indexOf('<script>'), ln = head.indexOf('<link rel="stylesheet"');
    if (sc < 0 || ln < 0 || sc > ln) errors.push(`${f}: the first inline <script> must come before first stylesheet link`);
    const first = head.slice(sc, head.indexOf('</script>', sc));
    if (!/fl-lang/.test(first) || !/\.lang\s*=/.test(first) || !/\.dir\s*=/.test(first)) errors.push(`${f}: the first inline script must set lang/dir from fl-lang`);
  }
  return errors;
});

check('storage-guarded', () => {
  const errors = [];
  for (const f of list('assets/js', ['.js'])) read(f).split(/\r?\n/).forEach((l, i) => {
    if (!/\blocalStorage\b/.test(l) || /^\s*(\/\*|\/\/)/.test(l)) return;
    if (!/\btry\s*\{/.test(l)) errors.push(`${f}:${i + 1}: localStorage used outside try/catch`);
  });
  return errors;
});

check('fl-storage-keys', () => {
  const errors = [];
  for (const f of list('assets/js', ['.js'])) read(f).split(/\r?\n/).forEach((l, i) => { if (/["']lf-/.test(l)) errors.push(`${f}:${i + 1}`); });
  return errors;
});

const catalog = () => JSON.parse(read('data/catalog.json'));

check('catalog-valid', () => {
  const errors = [];
  let c;
  try { c = catalog(); } catch (e) { return [`data/catalog.json: ${e.message}`]; }
  const kebab = /^[a-z0-9]+(-[a-z0-9]+)*$/;
  const ids = (arr, what) => {
    const seen = new Set();
    for (const x of arr || []) {
      if (!kebab.test(x.id || '')) errors.push(`${what} id not kebab-case: ${x.id}`);
      if (seen.has(x.id)) errors.push(`${what} id duplicated: ${x.id}`);
      seen.add(x.id);
    }
    return seen;
  };
  const catIds = ids(c.categories, 'category');
  ids(c.products, 'product');
  for (const p of c.products || []) {
    if (!catIds.has(p.cat)) errors.push(`${p.id}: unknown cat ${p.cat}`);
    if (typeof p.price !== 'number' || !(p.price > 0)) errors.push(`${p.id}: price must be a number > 0`);
    if (!Number.isInteger(p.leadDays) || p.leadDays < 1 || p.leadDays > 30) errors.push(`${p.id}: leadDays must be an integer 1-30`);
    for (const k of ['ar', 'en', 'dAr', 'dEn']) if (typeof p[k] !== 'string' || !p[k].trim()) errors.push(`${p.id}: ${k} is empty`);
    if (!Array.isArray(p.images) || !p.images.length) errors.push(`${p.id}: images missing`);
    for (const img of p.images || []) if (!/^https:\/\//.test(img) && !existsSync(join(ROOT, img))) errors.push(`${p.id}: image not on disk: ${img}`); // dashboard uploads are absolute https URLs on the admin host
  }
  for (const k of ['settings', 'occasions']) if (!c[k]) errors.push(`missing ${k}`);
  return errors;
});

check('catalog-size', () => {
  let c;
  try { c = catalog(); } catch (e) { return [e.message]; }
  const errors = [];
  if (c.products.length < 21) errors.push(`expected at least 21 products, got ${c.products.length}`);
  for (const cat of c.categories) {
    const n = c.products.filter(p => p.cat === cat.id).length;
    if (n < 3) errors.push(`category ${cat.id} has ${n} products (min 3)`);
  }
  if (c.categories.length !== 15) errors.push(`expected 15 categories, got ${c.categories.length}`);
  return errors;
});

/* the groups are named in three places: common.js (the shop), config florea.product_groups (the dashboard) and the menu. All must agree, and no menu link may open an empty shelf */
check('menu-shelves', () => {
  const errors = [], c = catalog(), win = { FL: {} };
  new Function('window', 'location', read('assets/js/config.js'))(win, { hostname: '' });
  new Function('window', 'document', 'location', read('assets/js/common.js'))(win, {}, { hostname: '' });
  const { GROUPS, FAMILIES } = win.FL, php = read('backend/config/florea.php').match(/'product_groups' => \[([\s\S]*?)\n    \],/)[1];
  const dash = Object.fromEntries([...php.matchAll(/'([\w-]+)' => \[(.*)\],/g)].map(m => [m[1], [...m[2].matchAll(/'(\w+)' =>/g)].map(x => x[1])]));
  if (JSON.stringify(dash) !== JSON.stringify(GROUPS)) errors.push('config florea.product_groups and GROUPS in common.js differ');
  for (const p of c.products) if (p.sub && !(GROUPS[p.cat] || []).includes(p.sub)) errors.push(`${p.id}: group ${p.sub} is not in ${p.cat}`);
  for (const f of ['index.html', 'product.html', 'track.html', 'en/index.html']) {
    const links = [...read(f).matchAll(/data-cat="([\w-]+)"(?: data-sub="(\w+)")? data-i18n/g)];
    if (links.length < 40) errors.push(`${f}: the menu has ${links.length} links`);
    for (const [, cat, sub] of links) if (!c.products.some(p => (FAMILIES[cat] || [cat]).includes(p.cat) && (!sub || p.sub === sub))) errors.push(`${f}: nothing on the shelf ${cat} ${sub || ''}`);
  }
  return errors;
});

/* the first popup: not while tracking an order, remembers its last time, and reads its prices from the catalog */
check('offer', () => {
  const s = read('assets/js/offer.js'), errors = [], id = s.match(/product: "([\w-]+)"/)[1], p = catalog().products.find(x => x.id === id);
  if (!p || !(p.old > p.price)) errors.push(`${id} must be in the catalog with an old price`);
  if (read('track.html').includes('offer.js')) errors.push('track.html must not load offer.js');
  for (const f of ['index.html', 'product.html']) if (!read(f).includes('offer.js')) errors.push(`${f} must load offer.js`);
  return errors;
});

check('no-config-data', () => {
  const s = read('assets/js/config.js');
  return ['products', 'categories'].filter(k => new RegExp(`\\b${k}\\b`).test(s)).map(k => `config.js still mentions ${k}`);
});

check('ls-prefix', () => {
  const errors = [];
  for (const f of [...list('assets/js', ['.js']), ...list('scripts', ['.js', '.mjs'])])
    read(f).split(/\r?\n/).forEach((l, i) => { if (l.includes('"lf-')) errors.push(`${f}:${i + 1}`); });
  return errors;
});

check('bdi-prices', () => {
  const errors = [], s = read('assets/js/common.js');
  const m = s.match(/const money\s*=[^\n]*/);
  if (!m || !/<bdi>/.test(m[0]) || !/<\/bdi>/.test(m[0])) errors.push('common.js: money() must return its text inside <bdi>');
  if (!/const moneyText\s*=/.test(s)) errors.push('common.js: moneyText() (plain text, for WhatsApp messages) is missing');
  for (const f of list('assets/js', ['.js'])) read(f).split(/\r?\n/).forEach((l, i) => { if (/textContent\s*=\s*money\(/.test(l)) errors.push(`${f}:${i + 1}: money() assigned to textContent`); });
  return errors;
});

check('no-unsupported-claims', () => {
  const errors = [], re = /توصيل لكل|لكل محافظات|لكل المحافظات|الدفع كامل|سنين|for years|across Egypt|All governorates|full payment|delivered to/i;
  for (const f of [...htmlPages(), ...list('assets/js', ['.js']), 'data/catalog.json']) read(f).split(/\r?\n/).forEach((l, i) => { if (re.test(l)) errors.push(`${f}:${i + 1}: ${l.trim().slice(0, 70)}`); });
  return errors;
});

/* each page speaks with one name: فلوريا in Arabic, Floréa in English, never both on a line. The sister shop (رفيق / Rafeeq) is
   named in the footer link and on /about/ only (and in llms.txt, backend StorePages), nowhere else */
check('no-mixed-brand', () => {
  const errors = [];
  for (const f of htmlPages()) read(f).split(/\r?\n/).forEach((l, i) => {
    if (/فلوريا/.test(l) && /Floréa/.test(l)) errors.push(`${f}:${i + 1}: both brand names on one line`);
    if (/فلوريا\s*[·|\-–—/]\s*Floréa|Floréa\s*[·|\-–—/]\s*فلوريا/.test(l)) errors.push(`${f}:${i + 1}: separator between brand names`);
    if (/رفيق|Rafeeq|\/\/rafeeqbooks\.com/.test(l) && !/data-i18n="f_sister"/.test(l) && !/(^|\/)about\//.test(f)) errors.push(`${f}:${i + 1}: the sister shop belongs in the footer link and /about/ only`);
  });
  for (const f of list('assets/js', ['.js'])) read(f).split(/\r?\n/).forEach((l, i) => { if (/رفيق|Rafeeq/.test(l) && !/f_sister:/.test(l)) errors.push(`${f}:${i + 1}: names the sister shop`); });
  for (const f of ['index.html', 'product.html', 'track.html', ...SUBPAGES]) if ((read(f).match(/href="https:\/\/rafeeqbooks\.com\/(?:en)?" data-i18n="f_sister"/g) || []).length !== 1) errors.push(`${f}: the footer needs one link to rafeeqbooks.com`);
  return errors;
});

/* the last line of every footer says who made the shop; only the home pages pass their rank on, and noreferrer would hide the visits from Analytics */
check('footer-credit', () => {
  const errors = [];
  for (const f of ['index.html', 'product.html', 'track.html', ...SUBPAGES]) {
    const rel = /^(en\/)?index\.html$/.test(f) ? 'noopener' : 'nofollow noopener', [label, name] = f.startsWith('en/') ? ['Designed & developed by', 'Mohamed Mahmoud'] : ['تصميم وتطوير:', 'محمد محمود'];
    const line = `<p class="made"><span data-i18n="f_made">${label}</span> <a href="https://mohamedmahmoudea.github.io/portfolio/" target="_blank" rel="${rel}" data-i18n="f_maker">${name}</a></p></div>\n</footer>`;
    if (!read(f).replace(/\r/g, '').includes(line)) errors.push(`${f}: the footer must end with the credit line, rel="${rel}"`);
  }
  return errors;
});

check('img-onerror-guarded', () => {
  const errors = [];
  for (const f of [...list('', ['.html']), ...list('assets/js', ['.js'])]) read(f).split(/\r?\n/).forEach((l, i) => {
    if (/onerror="FL\.imgFallback/.test(l)) errors.push(`${f}:${i + 1}: onerror must be window.FL&&FL.imgFallback(this)`);
  });
  return errors;
});

check('brand-emblem', () => {
  const errors = [], h = read('index.html');
  for (const n of ['bouquet-chenille', 'bouquet-chenille-sm']) if (!existsSync(join(ROOT, `assets/img/brand/${n}.webp`))) errors.push(`missing assets/img/brand/${n}.webp`);
  const tag = (h.match(/<img[^>]*brand-emblem[^>]*>/) || [''])[0];
  if (!tag) errors.push('index.html: .brand-emblem image missing');
  else {
    if (!/alt=""/.test(tag)) errors.push('emblem must be decorative (alt="")');
    if (!/srcset="[^"]*bouquet-chenille-sm\.webp 1x[^"]*bouquet-chenille\.webp 2x/.test(tag)) errors.push('emblem srcset must be sm 1x, full 2x');
  }
  return errors;
});

check('slogan', () => {
  const c = read('assets/js/common.js'), errors = [];
  for (const x of ['ورد يزهر للأبد', 'Forever in Bloom']) if (!c.includes(x)) errors.push(`common.js missing slogan: ${x}`);
  const en = (c.match(/const EN = \{[\s\S]*?\n  \};/) || [''])[0];
  if (!en) errors.push('EN dictionary not found');
  if (/[\u0600-\u06FF]/.test(en)) errors.push('EN dictionary contains Arabic text');
  if (en.includes('ورد يزهر للأبد')) errors.push('Arabic slogan inside EN dictionary');
  const ui = (c.match(/const UI = \{[\s\S]*?\n  \};/) || [''])[0], ar = (ui.match(/\n    ar: \{[\s\S]*?\n    en: \{/) || [''])[0], enUi = ui.slice(ui.indexOf('\n    en: {'));
  if (/Forever in Bloom/.test(ar)) errors.push('English slogan inside UI.ar');
  if (/ورد يزهر للأبد/.test(enUi)) errors.push('Arabic slogan inside UI.en');
  return errors;
});

check('search-favs', () => {
  const errors = [];
  for (const f of ['index.html', 'product.html']) {
    const s = read(f);
    const c = s.indexOf('assets/js/common.js'), q = s.indexOf('assets/js/search.js');
    if (q < 0) errors.push(`${f}: search.js not loaded`);
    else if (c < 0 || q < c) errors.push(`${f}: search.js must load after common.js`);
    for (const id of ['search-btn', 'fav-btn']) {
      const m = s.match(new RegExp(`<button\\b[^>]*id="${id}"[^>]*>[\\s\\S]*?</button>`));
      if (!m) errors.push(`${f}: #${id} missing`);
      else if (!/<svg\b/.test(m[0]) || !/data-i18n-aria=/.test(m[0]) || !/aria-label=/.test(m[0])) errors.push(`${f}: #${id} needs an inline svg and a translated aria-label`);
    }
  }
  if (!existsSync(join(ROOT, 'assets/img/empty-wishlist.svg'))) errors.push('missing assets/img/empty-wishlist.svg');
  if (!existsSync(join(ROOT, 'tests/search.test.mjs'))) errors.push('missing tests/search.test.mjs');
  if (existsSync(join(ROOT, 'assets/js/search.js'))) {
    const s = read('assets/js/search.js');
    if (!/"fl-favs"|'fl-favs'/.test(s)) errors.push('search.js must store favourites under fl-favs');
    if (/[\u0600-\u06FF]/.test(s.replace(/\/\/ synonyms:begin[\s\S]*?\/\/ synonyms:end/, '').replace(/\/\*[\s\S]*?\*\/|\/\/.*$/gm, '').replace(/\[[^\]]*\\u06[^\]]*\]/g, ''))) errors.push('search.js: Arabic literal outside the normalisation (UI strings belong in common.js UI/EN)');
  } else errors.push('missing assets/js/search.js');
  const c = read('assets/js/common.js');
  const heart = (c.match(/const heartHTML[^\n]*/) || [''])[0], card = c.slice(c.indexOf('const cardHTML'), c.indexOf('const bindCards'));
  if (!/data-fav=/.test(heart) || !/aria-pressed/.test(heart) || !/heartHTML\(/.test(card)) errors.push('common.js: cardHTML needs the heartHTML toggle (data-fav + aria-pressed)');
  return errors;
});

const SITE = 'https://floreahandmade.com';

check('share-pages', () => {
  const errors = [];
  let c;
  try { c = catalog(); } catch (e) { return [e.message]; }
  for (const p of c.products) {
    const f = `p/${p.id}.html`;
    if (!existsSync(join(ROOT, f))) { errors.push(`missing ${f}`); continue; }
    const s = read(f);
    const og = (s.match(/<meta property="og:image" content="([^"]*)"/) || [])[1];
    if (og !== `${SITE}/assets/img/og/${p.id}.jpg`) errors.push(`${f}: og:image should be .../assets/img/og/${p.id}.jpg (got ${og})`);
    else if (!existsSync(join(ROOT, `assets/img/og/${p.id}.jpg`))) errors.push(`${f}: og image file missing`);
    else if (statSync(join(ROOT, `assets/img/og/${p.id}.jpg`)).size >= 120 * 1024) errors.push(`${p.id}: og image >= 120 KB`);
    if (!/<meta property="og:site_name" content="فلوريا">/.test(s)) errors.push(`${f}: og:site_name must be فلوريا`);
    if (/Floréa/.test(s)) errors.push(`${f}: English brand name in Arabic share page`);
    if (!s.includes(`product.html?id=${p.id}`)) errors.push(`${f}: no redirect to product.html?id=${p.id}`);
    for (const tag of [`<link rel="canonical" href="`, `<meta property="og:url" content="`]) if (!s.includes(`${tag}${SITE}/products/${p.id}.html">`)) errors.push(`${f}: ${tag}… must be the product's own page: run node scripts/build-share-pages.mjs`);
  }
  for (const f of ['index.html', 'product.html']) {
    const s = read(f), og = (s.match(/<meta property="og:image" content="([^"]*)"/) || [])[1];
    if (og !== `${SITE}/assets/img/og.jpg`) errors.push(`${f}: og:image should be assets/img/og.jpg`);
  }
  if (!existsSync(join(ROOT, 'assets/img/og.jpg'))) errors.push('missing assets/img/og.jpg');
  return errors;
});

/* track page: labelled inputs, per-language logo, noindex, loads track.js, stays out of the sitemap */
check('track-page', () => {
  if (!existsSync(join(ROOT, 'track.html'))) return ['missing track.html'];
  const s = read('track.html'), errors = [];
  for (const id of ['t-code', 't-phone']) {
    if (!new RegExp(`<input\\b[^>]*\\bid="${id}"`).test(s)) errors.push(`track.html: missing #${id}`);
    if (!new RegExp(`<label\\b[^>]*\\bfor="${id}"`).test(s)) errors.push(`track.html: #${id} needs a <label for>`);
  }
  if (!/<img\b[^>]*class="logo-ar"/.test(s) || !/<img\b[^>]*class="logo-en"/.test(s)) errors.push('track.html: missing img.logo-ar / img.logo-en');
  if (!/<meta name="robots" content="[^"]*noindex/.test(s)) errors.push('track.html: missing noindex');
  if (!/<script defer src="assets\/js\/track\.js(\?v=\d+)?"><\/script>/.test(s)) errors.push('track.html: must load assets/js/track.js');
  const order = ['config.js', 'data.js', 'track.js'].map(n => s.indexOf(`assets/js/${n}`));
  if (order.some(i => i < 0) || order[0] > order[1] || order[1] > order[2]) errors.push('track.html: load config.js, data.js, track.js in that order');
  if (/track\.html/.test(read('sitemap.xml'))) errors.push('sitemap.xml must not list track.html');
  const cfg = read('assets/js/config.js');
  if (!/apiUrl:[^\n]*localhost:8150\/api[^\n]*admin\.floreahandmade\.com\/api/.test(cfg) || !/apiTimeoutMs:\s*3000/.test(cfg)) errors.push('config.js: apiUrl / apiTimeoutMs');
  if (!/FL\.api\s*=/.test(read('assets/js/data.js'))) errors.push('data.js: FL.api missing');
  return errors;
});

/* what readers without JavaScript get on the home page, and the cache stamp: both written by scripts */
const { buildPages, guidePages, listingPages, PATHS } = await import('../scripts/build-pages.mjs');
const { version, PAGES } = await import('../scripts/stamp-assets.mjs');
check('written-pages', () => Object.entries(buildPages()).filter(([f, html]) => !existsSync(join(ROOT, f)) || read(f).replace(/\r\n/g, '\n') !== html).map(([f]) => `${f} is behind its sources: run node scripts/build-pages.mjs`));

/* ar and en pages name each other, and both carry the same three hreflang links. Product pages: backend StorePagesTest */
check('english-twins', () => {
  const errors = [], url = (lang, p) => `${SITE}/${lang === 'en' ? 'en/' : ''}${p}`;
  for (const p of PATHS) for (const lang of ['ar', 'en']) {
    const f = `${lang === 'en' ? 'en/' : ''}${p}index.html`, s = read(f);
    if (!new RegExp(`<html lang="${lang}" dir="${lang === 'ar' ? 'rtl' : 'ltr'}" data-path="${p}"`).test(s)) errors.push(`${f}: <html> needs lang, dir and data-path="${p}"`);
    if (!s.includes(`<link rel="canonical" href="${url(lang, p)}">`)) errors.push(`${f}: canonical`);
    if (/name="robots" content="[^"]*noindex/.test(s)) errors.push(`${f}: noindex`);
    for (const [code, l] of [['ar', 'ar'], ['en', 'en'], ['x-default', 'ar']]) if (!s.includes(`<link rel="alternate" hreflang="${code}" href="${url(l, p)}">`)) errors.push(`${f}: hreflang ${code}`);
    if (!s.includes(`id="lang-btn" href="${lang === 'ar' ? 'en/' : './'}${p}"`)) errors.push(`${f}: the language link must point at its twin`);
    if ((s.match(/<h1\b/g) || []).length !== 1) errors.push(`${f}: one <h1>`);
  }
  /* no Arabic left in the text of an English page, besides the name and the link to the Arabic page */
  for (const f of SUBPAGES.filter(f => f.startsWith('en/'))) {
    const text = read(f).replace(/<script[\s\S]*?<\/script>|<!--[\s\S]*?-->/g, '').replace(/<img class="logo-ar[^>]*>|<span class="logo-ar">[\s\S]*?فلوريا[^<]*<\/span>|<a class="lang-btn"[^>]*>[^<]*<\/a>|<span lang="ar"[^>]*>[^<]*<\/span>/g, '');
    const m = text.match(/.{0,30}[\u0600-\u06FF].{0,30}/);
    if (m) errors.push(`${f}: Arabic text: ${m[0]}`);
    const bare = text.match(/<a\b[^>]*href="(?:#[\w-]+|\.\/#[^"]*|(?:products|faq|about|how-to-order|privacy|guides|collections|occasions)\/[^"]*)"/);
    if (bare) errors.push(`${f}: link leaves the English pages: ${bare[0].slice(0, 80)}`);
  }
  return errors;
});

/* every block parses, and an @id that is only mentioned is declared on the same page */
check('structured-data', () => {
  const errors = [];
  for (const f of ['index.html', 'product.html', ...SUBPAGES]) {
    const declared = new Set(), used = new Set(), types = [];
    const walk = o => {
      if (Array.isArray(o)) return o.forEach(walk);
      if (!o || typeof o !== 'object') return;
      if (o['@id']) (Object.keys(o).length > 1 ? declared : used).add(o['@id']);
      if (o['@type']) types.push(o['@type']);
      Object.values(o).forEach(walk);
    };
    for (const m of read(f).matchAll(/<script type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/g)) try { walk(JSON.parse(m[1])); } catch (e) { errors.push(`${f}: JSON-LD ${e.message}`); }
    for (const id of used) if (!declared.has(id)) errors.push(`${f}: ${id} is mentioned and not declared`);
    if (!declared.has(`${SITE}/#store`)) errors.push(`${f}: the OnlineStore block is missing`);
    if (types.includes('FAQPage') !== /(^|\/)faq\//.test(f)) errors.push(`${f}: FAQPage belongs on /faq/, where every question is shown`);
    if (types.includes('ItemList') !== /^(en\/)?index\.html$/.test(f)) errors.push(`${f}: ItemList belongs on the home page`);
    const phone = JSON.parse(read('data/catalog.json')).settings.whatsapp;
    if (!read(f).includes(`"telephone": "+${phone}"`)) errors.push(`${f}: telephone is not the store's WhatsApp number in data/catalog.json: run node scripts/build-pages.mjs`);
    for (const k of ['address', 'shippingDetails', 'hasMerchantReturnPolicy', 'aggregateRating']) if (read(f).includes(`"${k}"`)) errors.push(`${f}: ${k} needs a real, published value first (docs/HOSTING.md)`);
  }
  return errors;
});

/* a photo says what it shows; alt="" is for decoration: hidden from screen readers, or beside text that says the same */
check('image-alt', () => {
  const errors = [];
  for (const f of ['index.html', 'product.html', ...SUBPAGES]) for (const m of read(f).replace(/<script[\s\S]*?<\/script>/g, '').matchAll(/<img\b[^>]*>/g)) {
    if (!/\balt="/.test(m[0])) errors.push(`${f}: no alt: ${m[0].slice(0, 80)}`);
    else if (/\balt=""/.test(m[0]) && !/brand-emblem|aria-hidden="true"/.test(m[0])) errors.push(`${f}: empty alt: ${m[0].slice(0, 80)}`);
  }
  return errors;
});
check('asset-stamps', () => {
  const v = version(), errors = [];
  for (const f of PAGES) for (const m of read(f).matchAll(/"(assets\/[\w/-]+\.(?:css|js))(?:\?v=(\d+))?"/g)) if (m[2] !== v) errors.push(`${f}: ${m[1]} has an old ?v=: run node scripts/stamp-assets.mjs`);
  return errors;
});
check('viewport-before-scripts', () => ['index.html', 'product.html'].filter(f => read(f).indexOf('name="viewport"') > read(f).indexOf('<script>')).map(f => `${f}: the viewport tag must come before the head script (it picks the hero image to preload)`));
check('not-found-page', () => /ErrorDocument 404 \/404\.html/.test(read('.htaccess')) && /content="noindex"/.test(read('404.html')) ? [] : ['404.html must be the 404 page and carry noindex']);
check('product-links', () => /(?:href="|= `)product\.html\?id=\$\{/.test(['common.js', 'search.js', 'scenes.js'].map(f => read(`assets/js/${f}`)).join('\n')) ? ['link to a product with FL.productUrl(id)'] : []);
check('generated-pages-untracked', () => execFileSync('git', ['ls-files', 'products', 'en/products', 'collections', 'en/collections', 'occasions', 'en/occasions', 'guides', 'en/guides'], { cwd: ROOT, encoding: 'utf8' }).trim() ? ['products/ and en/products/ are generated on the server and must not be in git'] : []);

/* the menu, the home page and /about/ link to the category and occasion pages the server writes: every link must be one it will write */
check('collection-links', () => {
  const errors = [], c = catalog(), rules = JSON.parse(read('data/collections.json'));
  const win = { FL: {} };
  new Function('window', 'location', read('assets/js/config.js'))(win, { hostname: '' });
  new Function('window', 'document', 'location', read('assets/js/common.js'))(win, {}, { hostname: '' });
  const plain = t => t.replace(/[\u064B-\u0652\u0640]/g, '');
  const shown = new Set(c.products.map(p => p.cat));
  const pages = new Set([...c.categories.filter(x => shown.has(x.id)).map(x => `collections/${x.id}/`),
    ...Object.entries(rules.families).filter(([, f]) => f.cats.some(id => shown.has(id))).map(([slug]) => `collections/${slug}/`),
    ...c.occasions.filter(o => rules.occasions[o.id] && c.products.filter(p => rules.occasions[o.id].match.some(m => plain(`${p.ar} ${p.dAr}`).includes(plain(m)))).length >= rules.minOccasionProducts).map(o => `occasions/${o.id}/`)]);
  for (const f of htmlPages()) for (const m of read(f).matchAll(/href="(?:\.\/)?(?:en\/)?((?:collections|occasions)\/[a-z0-9-]+\/)(?:#[\w-]*)?"/g)) if (!pages.has(m[1])) errors.push(`${f}: ${m[1]} is not a page the server writes`);
  if (!/href="\.\/collections\/bouquets\/#small" data-cat="bouquets" data-sub="small"/.test(read('index.html'))) errors.push('index.html: the menu must link to the category pages and keep data-cat for the home filter');
  if (!/<a href="occasions\/graduation\/">/.test(read('index.html'))) errors.push('index.html: the occasion pages must be linked under the occasions rail');
  for (const [slug, f] of Object.entries(rules.families)) if (JSON.stringify(f.cats) !== JSON.stringify(win.FL.FAMILIES[f.shelf])) errors.push(`data/collections.json: ${slug} must list the same categories as FAMILIES["${f.shelf}"] in common.js`);
  for (const [id, x] of [...Object.entries(rules.collections), ...Object.entries(rules.occasions)]) for (const lang of ['ar', 'en']) {
    for (const k of ['title', 'description', 'h1', 'h2', 'intro']) if (!x[lang]?.[k]) errors.push(`data/collections.json: ${id}.${lang}.${k} is missing`);
    if ((x[lang]?.title || '').length > 65) errors.push(`data/collections.json: ${id}.${lang}.title is longer than 65 characters`);
    if ((x[lang]?.description || '').length > 175) errors.push(`data/collections.json: ${id}.${lang}.description is longer than 175 characters`);
  }
  const titles = Object.values({ ...rules.collections, ...rules.occasions }).flatMap(x => [x.ar.title, x.en.title]);
  if (new Set(titles).size !== titles.length) errors.push('data/collections.json: two pages share a title');
  if (!/RewriteRule \^\(en\/\)\?collections\//.test(read('.htaccess'))) errors.push('.htaccess: a category page that is not written must fall back to the home page');
  return errors;
});

/* the guides (backend StoreGuides): every file is in the order, in both languages, with a title and a description that fit. What they say, and
   the pages themselves, are tested in backend/tests/Feature/GuidesTest.php */
check('guides', () => {
  const errors = [], order = JSON.parse(read('data/guides/index.json')).order, guides = guidePages();
  for (const f of list('data/guides', ['.json'])) { const slug = f.replace(/^.*[\\/]|\.json$/g, ''); if (slug !== 'index' && !order.includes(slug)) errors.push(`${f}: not in the order of data/guides/index.json`); }
  for (const g of guides) for (const lang of ['ar', 'en']) {
    for (const k of ['name', 'title', 'description', 'h1', 'answer', 'faq']) if (!g[lang]?.[k]?.length) errors.push(`data/guides/${g.slug}.json: ${lang}.${k} is missing`);
    if (g[lang].title.length > 69) errors.push(`data/guides/${g.slug}.json: ${lang}.title is too long`);
    if (g[lang].description.length > 155) errors.push(`data/guides/${g.slug}.json: ${lang}.description is longer than 155 characters`);
  }
  for (const [f, at] of [['index.html', ''], ['en/index.html', 'en/']]) for (const g of guides) if (!read(f).includes(`<a href="${at}${g.path}">`)) errors.push(`${f}: no link to ${g.path}: run node scripts/build-pages.mjs`);
  for (const f of ['index.html', 'product.html', 'track.html', ...SUBPAGES]) if (!/href="(?:en\/)?guides\/" data-i18n="nav_guides"/.test(read(f))) errors.push(`${f}: the footer must link to the guides`);
  return errors;
});

check('sitemap', () => {
  if (!existsSync(join(ROOT, 'sitemap.xml'))) return ['missing sitemap.xml'];
  const locs = [...read('sitemap.xml').matchAll(/<loc>([^<]*)<\/loc>/g)].map(m => m[1]);
  const errors = [];
  const xml = read('sitemap.xml'), listings = [...listingPages().map(c => c.path), 'guides/', ...guidePages().map(g => g.path)], expected = (catalog().products.length + listings.length + PATHS.length) * 2;
  if (locs.length !== expected) errors.push(`expected ${expected} URLs (text pages, category and occasion pages, guides and products, in both languages), got ${locs.length}: run node scripts/build-sitemap.mjs`);
  if (xml.split('hreflang="en"').length - 1 !== expected) errors.push('every entry needs its hreflang links');
  for (const p of [...PATHS, ...listings]) for (const l of ['', 'en/']) if (!locs.includes(`${SITE}/${l}${p}`)) errors.push(`missing /${l}${p}`);
  for (const l of locs) if (!l.startsWith(SITE)) errors.push(`not under siteUrl: ${l}`);
  return errors;
});

check('robots', () => {
  const s = read('robots.txt'), errors = [];
  if (!/^Disallow: \/admin\/\s*$/m.test(s)) errors.push('robots.txt: missing Disallow: /admin/');
  if ([...s.matchAll(/^Sitemap: (\S+)/gm)].map(m => m[1]).join() !== `${SITE}/sitemap.xml`) errors.push('robots.txt: one Sitemap line, the store\'s own (the dashboard host is not for crawlers)');
  return errors;
});

/* nothing shipped may still say the old brand (docs/, scripts/, tests/ and README are not shipped) */
const shippedFiles = (dir = '') => {
  const out = [], skip = /^(\.git|\.superpowers|\.claude|\.playwright-mcp|node_modules|docs|scripts|tests|backend|vendor)$/;
  for (const n of readdirSync(join(ROOT, dir))) {
    const rel = dir ? `${dir}/${n}` : n, st = statSync(join(ROOT, rel));
    if (st.isDirectory()) { if (!skip.test(n)) out.push(...shippedFiles(rel)); }
    else if (/\.(html|css|js|mjs|json|svg|xml|txt|webmanifest)$/.test(n)) out.push(rel);
  }
  return out;
};
check('no-old-brand', () => {
  const re = /florida|فلوريدا/i, errors = [];
  for (const f of shippedFiles()) read(f).split(/\r?\n/).forEach((l, i) => { if (re.test(l)) errors.push(`${f}:${i + 1}: ${l.trim().slice(0, 80)}`); });
  return errors;
});

/* Instagram: no hard-coded instagram.com links in pages; every IG element is data-ig/data-ig-only and starts hidden; JS hides them when the handle is empty */
check('instagram-hidden-when-empty', () => {
  const errors = [];
  for (const f of [...list('', ['.html']), ...list('p', ['.html'])]) {
    const s = read(f);
    if (/instagram\.com/i.test(s)) errors.push(`${f}: hard-coded instagram.com link`);
    for (const m of s.matchAll(/<(?:a|button)\b[^>]*\bdata-(?:ig|ig-only)\b[^>]*>/g)) if (!/\shidden(\s|>|=)/.test(m[0])) errors.push(`${f}: Instagram element not hidden by default: ${m[0].slice(0, 70)}`);
  }
  const html = read('index.html') + read('product.html');
  if (/href="#"[^>]*data-i18n="(?:ig|cta_ig|st_cta)"/.test(html) && !/data-ig/.test(html)) errors.push('Instagram links without data-ig');
  const js = read('assets/js/common.js');
  if (!/return h \? `https:\/\/instagram\.com\/\$\{h\}` : ""/.test(js)) errors.push('common.js: igLink must return "" for an empty handle');
  if (!/\.hidden = !ig/.test(js)) errors.push('common.js: Instagram elements must be hidden when igLink() is empty');
  if (!/\bdata-ig-only\b/.test(read('index.html')) || !/id="copy-order"[^>]*data-ig-only/.test(read('product.html'))) errors.push('copy-order must be tied to Instagram (data-ig-only)');
  if (catalog().settings.instagram !== '' && !/^[A-Za-z0-9._]+$/.test(catalog().settings.instagram)) errors.push('catalog settings.instagram must be empty or a plain handle');
  return errors;
});

/* cross-page anchors: after start() renders, the hash target is scrolled into view (content is built async) */
check('hash-scroll-after-render', () => {
  const js = read('assets/js/app.js'), errors = [];
  if (!/location\.hash[\s\S]{0,200}getElementById[\s\S]{0,300}scrollIntoView/.test(js)) errors.push('app.js: start() must scrollIntoView the location.hash target after rendering');
  if (!/scroll-padding-top/.test(read('assets/css/style.css'))) errors.push('style.css: html needs scroll-padding-top for the sticky header');
  return errors;
});

/* backend/ lives inside this repo: Apache must never serve it from the store host, and no secrets may be tracked */
check('htaccess-blocks-backend', () => {
  const m = read('.htaccess').match(/RewriteRule \^\(([^)]*)\)[^\n]*R=404/);
  return m && m[1].split('|').includes('backend') ? [] : ['root .htaccess: the 404 RewriteRule must include backend'];
});

check('admin-address', () => /^RewriteRule \^admin\(\?:\/\(\.\*\)\)\?\$ https:\/\/admin\.floreahandmade\.com\/admin\/\$1 \[R=302,L\]/m.test(read('.htaccess')) ? [] : ['root .htaccess: /admin must lead to the dashboard host']);

check('old-admin-address', () => /RewriteCond %\{HTTP_HOST\} \^florea-admin\\\.rafeeqbooks\\\.com\$ \[NC\]\r?\n[^\n]*\(GET\|HEAD\)[^\n]*\n\s*RewriteRule \^\(admin\(\?:\/\.\*\)\?\)\?\$ https:\/\/admin\.floreahandmade\.com\/\$1 \[R=301,L\]/.test(read('backend/public/.htaccess')) ? [] : ['backend/public/.htaccess: the first dashboard address must move to the new one']);

check('no-secrets-tracked', () => {
  const files = execFileSync('git', ['ls-files'], { cwd: ROOT, encoding: 'utf8' }).split(/\r?\n/).filter(Boolean);
  const errors = [];
  for (const f of files) {
    const base = f.split('/').pop();
    if (/^\.env(\.|$)/.test(base) && !base.endsWith('.example')) errors.push(`${f}: tracked env file`);
    if (/^backend\/vendor\//.test(f)) errors.push(`${f}: vendor must not be tracked`);
  }
  return errors;
});


/* themes (docs/themes.md): data contract, attributes before first paint, guarded storage, size budget */
const MOODS = ['romantic', 'night', 'spring'], SEASONS = ['none', 'ramadan', 'valentine', 'mothers-day', 'graduation', 'winter'], SCHEMES = ['auto', 'light', 'dark'], HEROES = ['calm', 'bloom'];
const headScript = f => { const s = read(f), head = s.slice(0, s.indexOf('</head>')), i = head.indexOf('<script>'); return i < 0 ? '' : head.slice(i, head.indexOf('</script>', i)); };

check('theme-defaults', () => {
  let c;
  try { c = catalog(); } catch (e) { return [e.message]; }
  const t = c.settings && c.settings.theme, errors = [];
  if (!t || typeof t !== 'object') return ['catalog settings.theme missing'];
  if (!MOODS.includes(t.mood)) errors.push(`settings.theme.mood must be one of ${MOODS} (got ${t.mood})`);
  if (!SEASONS.includes(t.season)) errors.push(`settings.theme.season must be one of ${SEASONS} (got ${t.season})`);
  if (!SCHEMES.includes(t.scheme)) errors.push(`settings.theme.scheme must be one of ${SCHEMES} (got ${t.scheme})`);
  if (!HEROES.includes(t.hero)) errors.push(`settings.theme.hero must be one of ${HEROES} (got ${t.hero})`);
  const js = read('assets/js/theme.js'), occ = new Set(c.occasions.map(o => o.id));
  for (const s of SEASONS.slice(1)) {
    const m = js.match(new RegExp(`["']?${s}["']?\\s*:\\s*\\{\\s*occ:\\s*"([^"]+)"`));
    if (!m) { errors.push(`theme.js: season ${s} has no occasion`); continue; }
    if (!occ.has(m[1])) errors.push(`theme.js: season ${s} promotes unknown occasion ${m[1]}`);
    else if (!existsSync(join(ROOT, `assets/img/occ/${m[1]}-social-portrait.webp`))) errors.push(`missing assets/img/occ/${m[1]}-social-portrait.webp`);
    if (!new RegExp(`html\\[data-season=${s}\\]\\{`).test(read('assets/css/themes.css'))) errors.push(`themes.css: no rule for season ${s}`);
  }
  for (const m of MOODS.slice(1)) if (!new RegExp(`html\\[data-mood=${m}\\]\\{`).test(read('assets/css/themes.css'))) errors.push(`themes.css: no rule for mood ${m}`);
  return errors;
});

/* the moving hero: every piece of every colour is on disk, and the page knows which hero to open before it paints */
check('hero-bloom', () => {
  const errors = [], s = read('index.html'), js = read('assets/js/hero-bloom.js');
  const ids = [...js.matchAll(/\{ id: "([a-z]+)"/g)].map(m => m[1]);
  if (ids.length < 3) errors.push('hero-bloom.js: expected at least 3 colours');
  for (const id of ids) for (const n of [`room-${id}`, ...[1, 2, 3, 4, 5, 6, 'wrap', 'front'].map(x => `${id}-${x}`)]) if (!existsSync(join(ROOT, `assets/img/hero/bloom/${n}.webp`))) errors.push(`missing assets/img/hero/bloom/${n}.webp`);
  const live = s.indexOf('<script src="products/theme.js">');
  if (live < 0 || live > s.indexOf('window.flTheme=')) errors.push('index.html: products/theme.js must load before the head script');
  if (!/dataset\.hero\s*=/.test(headScript('index.html'))) errors.push('index.html: head script must set data-hero before paint');
  if (!/prefers-reduced-motion/.test(js)) errors.push('hero-bloom.js must respect prefers-reduced-motion');
  return errors;
});

check('theme-no-flash', () => {
  const errors = [];
  for (const f of ['index.html', 'product.html']) {
    const s = read(f), sc = headScript(f);
    if (!/<html\b[^>]*data-mood="romantic"[^>]*data-season="none"[^>]*data-scheme="light"/.test(s)) errors.push(`${f}: <html> needs data-mood/season/scheme defaults (no-JS)`);
    for (const a of ['mood', 'season', 'scheme']) if (!new RegExp(`dataset\\.${a}\\s*=`).test(sc)) errors.push(`${f}: head script must set data-${a} before paint`);
    if (!/URLSearchParams/.test(sc) || !/fl-scheme/.test(sc) || !/fl-theme/.test(sc) || !/prefers-color-scheme/.test(sc)) errors.push(`${f}: head script must read URL params, fl-scheme, fl-theme and prefers-color-scheme`);
    const st = s.indexOf('assets/css/style.css'), th = s.indexOf('assets/css/themes.css');
    if (th < 0 || th < st) errors.push(`${f}: themes.css must load after style.css`);
    const c = s.indexOf('assets/js/common.js'), t = s.indexOf('assets/js/theme.js'), pg = Math.max(s.indexOf('assets/js/app.js'), s.indexOf('assets/js/product.js'));
    if (t < 0 || t < c || t > pg) errors.push(`${f}: theme.js must load after common.js and before the page script`);
    const b = s.match(/<button\b[^>]*id="scheme-btn"[^>]*>/);
    if (!b || !/aria-pressed=/.test(b[0]) || !/data-i18n-aria="scheme"/.test(b[0])) errors.push(`${f}: #scheme-btn needs aria-pressed and a translated label`);
  }
  if (!/scheme: "Dark mode"/.test(read('assets/js/common.js'))) errors.push('common.js: EN.scheme label missing');
  return errors;
});

check('scheme-storage-guarded', () => {
  const errors = [];
  const lines = [...['index.html', 'product.html'].map(f => [f, headScript(f)]), ...list('assets/js', ['.js']).map(f => [f, read(f)])];
  for (const [f, s] of lines) s.split(/\r?\n/).forEach((l, i) => {
    if (/^\s*(\/\*|\/\/)/.test(l)) return;
    for (const m of l.matchAll(/localStorage\.(?:get|set)Item\(\s*["'](fl-scheme|fl-theme)["']/g)) {
      const before = l.slice(0, m.index);
      if (!/try\s*\{[^}]*$/.test(before)) errors.push(`${f}:${i + 1}: ${m[1]} storage outside try`);
    }
  });
  return errors;
});

check('theme-budget', () => {
  const kb = ['assets/css/themes.css', 'assets/js/theme.js'].reduce((a, f) => a + statSync(join(ROOT, f)).size, 0) + Buffer.byteLength(headScript('index.html').replace(/^[\s\S]*?\}\)\(\);/, ''));
  return kb < 25 * 1024 ? [] : [`themes add ${(kb / 1024).toFixed(1)} KB (limit 25 KB)`];
});

check('config-api', () => {
  const s = read('assets/js/config.js'), errors = [];
  if (/secret|token|api[_-]?key|bearer|password/i.test(s)) errors.push('config.js: must not contain a key, token or secret');
  if (!/apiUrl:[^\n]*https:\/\/admin\.floreahandmade\.com\/api/.test(s)) errors.push('config.js: apiUrl must point at https://admin.floreahandmade.com/api');
  if (!/apiTimeoutMs:\s*3000\b/.test(s)) errors.push('config.js: apiTimeoutMs must be 3000');
  return errors;
});

/* «تسوّق المشهد»: every look's pictures, and those of its later moments (family-looks/<slug>/<frame>/), are all here and say the same pieces */
check('family-looks', () => {
  const errors = [], at = 'family-looks', dirs = existsSync(join(ROOT, at)) ? readdirSync(join(ROOT, at)).filter(d => statSync(join(ROOT, at, d)).isDirectory()) : [];
  for (const slug of dirs) {
    const j = JSON.parse(read(`${at}/${slug}/look.json`)), keys = j.layers.map(l => l.key), frames = j.frames || [];
    if (j.slug !== slug) errors.push(`${slug}: look.json says "${j.slug}"`);
    if (new Set(frames.map(f => f.key)).size !== frames.length) errors.push(`${slug}: two moments with one key`);
    for (const [dir, layers] of [['', keys], ...frames.map(f => [`${f.key}/`, f.layers.map(l => l.key)])]) {
      layers.filter(k => !keys.includes(k)).forEach(k => errors.push(`${slug}/${dir}: "${k}" is not a piece of the look`));
      for (const name of ['base', ...layers]) for (const size of [800, 1120]) if (!existsSync(join(ROOT, at, slug, dir, `${name}-${size}.webp`))) errors.push(`${slug}/${dir}${name}-${size}.webp is missing`);
    }
    frames.forEach(f => { if (!/^[a-z0-9-]{1,40}$/.test(f.key) || !(f.label && f.label.ar)) errors.push(`${slug}: moment "${f.key}" needs a plain key and an Arabic label`); });
  }
  return errors;
});

/* a phone busy with motion may never be idle: what waits for idle needs a limit, or the picture of /family/ stays dead */
check('idle-has-a-limit', () => readdirSync(join(ROOT, 'assets/js')).filter(f => f.endsWith('.js')).flatMap(f => read(`assets/js/${f}`).split('\n').map((l, i) => [l, i + 1]).filter(([l]) => /requestIdleCallback/.test(l) && !/timeout: \d+/.test(l)).map(([, n]) => `${f}:${n} requestIdleCallback without a timeout`)));

let failed = 0;
for (const { name, fn } of checks) {
  let errs;
  try { errs = fn(); } catch (e) { errs = [e.message]; }
  if (errs.length) { failed++; errs.forEach(e => console.log(`FAIL ${name}: ${e}`)); }
}
if (failed) process.exit(1);
console.log('OK');
