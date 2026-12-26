// node --test tests/offer.test.mjs
// The first-visit popup (assets/js/offer.js). The rule it keeps: an offer shown in the popup is a price the bag charges,
// so every line of the "list" style comes from a product that carries a real discount, never from free text.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const SRC = readFileSync(resolve(ROOT, 'assets/js/offer.js'), 'utf8');
const products = () => [
  { id: 'set', ar: 'بوكيه ومعاه حرفها', en: 'Bouquet with her letter', price: 580, old: 630 },
  { id: 'tulip', ar: 'بوكيه توليب', en: 'Tulip bouquet', price: 590, old: null },
  { id: 'rose', ar: 'بوكيه ورد', en: 'Rose bouquet', price: 500, old: 650 },
];

/* the visit's one window, as common.js keeps it */
const COMMON = readFileSync(new URL('../assets/js/common.js', import.meta.url), 'utf8');
const VISIT = COMMON.slice(COMMON.indexOf('  const visit = {}'), COMMON.indexOf('  /* the moving bar:'));
/* runs offer.js and its delayed show(); returns the dialog it opened, or null. page: the body's class. open(): is another dialog open now?
   tries: how many of its waits run out */
function run(popup, { lang = 'ar', list = products(), page = '', open = () => false, tries = 1, store = {}, visit = {}, referrer = '' } = {}) {
  const timers = [], shown = [];
  const dialog = () => ({ className: '', innerHTML: '', setAttribute() {}, addEventListener() {}, close() {}, remove() {},
    querySelector: () => ({}), showModal() { shown.push(this); } });
  const document = { hidden: false, referrer, body: { dataset: {}, classList: { contains: c => c === page }, append() {} }, activeElement: null,
    querySelector: s => (s === 'dialog[open]' && open() ? {} : null), createElement: dialog };
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const FL = { catalog: { settings: { popup }, products: list }, L: () => lang, esc, num: n => String(n), pName: p => p[lang], u: () => ({ close: 'x' }),
    productUrl: id => `products/${id}.html`, home: l => l, BRAND: { ar: 'فلوريا', en: 'Floréa' }, imgsOf: () => ['a.webp'], altOf: () => '' };
  const box = o => ({ getItem: k => (k in o ? o[k] : null), setItem: (k, v) => { o[k] = v; } });
  const window = { FL, HTMLDialogElement: function () {}, localStorage: box(store), sessionStorage: box(visit) };
  const location = { search: '', origin: 'https://shop.test' };
  new Function('window', 'document', 'location', 'FL', 'lsGet', 'lsSet', VISIT)(window, document, location, FL, window.localStorage.getItem, window.localStorage.setItem);
  new Function('window', 'document', 'location', 'setTimeout', 'URLSearchParams', SRC)(window, document, location, fn => timers.push(fn), URLSearchParams);
  while (tries-- && timers.length) timers.shift()();
  return shown[0] || null;
}
const listPopup = over => Object.assign({ on: true, style: 'list', product: 'set', title: { ar: 'وايت فرايداي', en: 'White Friday' }, items: ['set', 'rose'], cta: { ar: '', en: '' }, link: '', start: null, end: null, version: 'v1' }, over);

test('each list line is a discounted product with its own two prices and a link to it', () => {
  const d = run(listPopup());
  assert.ok(d);
  assert.equal((d.innerHTML.match(/<li>/g) || []).length, 2);
  assert.match(d.innerHTML, /href="products\/set\.html"><b>بوكيه ومعاه حرفها<\/b><span>580 ج بدل 630<\/span>/);
  assert.match(d.innerHTML, /href="products\/rose\.html"><b>بوكيه ورد<\/b><span>500 ج بدل 650<\/span>/);
  assert.match(run(listPopup(), { lang: 'en' }).innerHTML, /<b>Rose bouquet<\/b><span>EGP 500 instead of 650<\/span>/);
});

test('a product whose offer ended, or that is no longer in the catalog, drops out of the list', () => {
  const d = run(listPopup({ items: ['set', 'tulip', 'gone'] }));
  assert.equal((d.innerHTML.match(/<li>/g) || []).length, 1);
  assert.doesNotMatch(d.innerHTML, /توليب/);
});

test('no real offer left, no popup', () => {
  assert.equal(run(listPopup({ items: ['tulip'] })), null);
  assert.equal(run(listPopup({ items: [] })), null);
  const ended = products().map(p => ({ ...p, old: null }));
  assert.equal(run(listPopup(), { list: ended }), null);
});

test('free text written into the setting is never shown', () => {
  const d = run(listPopup({ lines: { ar: ['كل حاجة بنص التمن'], en: [] } }));
  assert.doesNotMatch(d.innerHTML, /بنص التمن/);
  assert.equal(run(listPopup({ items: [], lines: { ar: ['خصم ٥٠٪'], en: [] } })), null);
});

test('switched off in the dashboard, or outside its days: nothing is shown, in either style', () => {
  assert.equal(run(listPopup({ on: false })), null);
  assert.equal(run({ on: false, style: 'photo', product: 'set', version: 'v' }), null);
  assert.equal(run(listPopup({ end: '2020-01-01' })), null);
  assert.equal(run(listPopup({ start: '2999-01-01' })), null);
});

test('the photo style shows the product only while it has an old price', () => {
  assert.match(run({ on: true, style: 'photo', product: 'rose', version: 'v' }).innerHTML, /بـ500 جنيه بدل 650/);
  assert.equal(run({ on: true, style: 'photo', product: 'tulip', version: 'v' }), null);
});

test('never on the family-of-shops pages, in either style', () => {
  assert.ok(run(listPopup(), { page: 'pdp-page' }), 'other pages keep it');
  assert.equal(run(listPopup(), { page: 'fam-page', tries: 5 }), null);
  assert.equal(run({ on: true, style: 'photo', product: 'rose', version: 'v' }, { page: 'fam-page', tries: 5 }), null);
});

test('never on a guide: people land there from a search', () => {
  assert.equal(run(listPopup(), { page: 'guide-page', tries: 5 }), null);
  assert.equal(run({ on: true, style: 'photo', product: 'rose', version: 'v' }, { page: 'guide-page', tries: 5 }), null);
});

test('while another dialog is open it waits, and comes after that one is closed', () => {
  assert.equal(run(listPopup(), { open: () => true, tries: 5 }), null);
  let looks = 0;
  assert.ok(run(listPopup(), { open: () => ++looks < 3, tries: 3 }));
});

test('the shop\'s own bouquet and letter popup says where the price starts once it comes in sizes', () => {
  const set = sizes => [{ id: 'set-rose-letter', ar: 'بوكيه', en: 'Bouquet', price: 580, old: 630, ...(sizes ? { sizes } : {}) }];
  const more = [{ id: 1, ok: true, price: 580 }, { id: 2, ok: true, price: 700 }];
  assert.match(run(undefined, { list: set() }).innerHTML, /من اسمها بـ580 جنيه بدل 630\./);
  assert.match(run(undefined, { list: set(more) }).innerHTML, /من اسمها يبدأ من 580 جنيه بدل 630\./);
  assert.match(run(undefined, { list: set(), lang: 'en' }).innerHTML, /her name, EGP 580 instead/);
  assert.match(run(undefined, { list: set(more), lang: 'en' }).innerHTML, /her name, from EGP 580 instead/);
});

test('closed, it stays away for the whole visit, and comes back as often as the dashboard says', () => {
  const day = 864e5, ago = n => ({ 'fl-offer': String(Date.now() - n * day), 'fl-offer-seen': 'v1' });
  for (const p of [listPopup(), { on: true, style: 'photo', product: 'rose', version: 'v1' }]) {
    const store = {}, visit = {}, days = { ...p, repeat: 'days' };
    assert.ok(run(p, { store, visit }));
    assert.equal(run(p, { store, visit }), null, 'the same visit');
    assert.equal(run({ ...p, version: 'v2' }, { store, visit }), null, 'the same visit, whatever changed');
    assert.equal(run(p, { store, referrer: 'https://shop.test/faq/' }), null, 'a tab opened from our own page');
    assert.ok(run(p, { store: { ...store }, referrer: 'https://www.google.com/' }), 'back from a search');
    assert.ok(run(p, { store: { ...store } }), 'closed the site and came back: every visit when nothing is said');
    assert.equal(run(days, { store }), null);
    assert.ok(run({ ...days, version: 'v2' }, { store: { ...store } }), 'new content');
    assert.equal(run(days, { store: ago(6.9) }), null);
    assert.ok(run(days, { store: ago(7) }), 'a week when no number is said');
    assert.equal(run({ ...days, days: 20 }, { store: ago(19) }), null);
    assert.ok(run({ ...days, days: 2 }, { store: ago(2) }));
    assert.equal(run({ ...p, repeat: 'once' }, { store: ago(400) }), null);
  }
});

test('one window a visit: nothing after the monthly code\'s', () => {
  assert.equal(run(listPopup(), { visit: { 'fl-popup-visit': '1' } }), null);
});
