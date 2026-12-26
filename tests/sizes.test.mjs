// sizes («المقاسات والأسعار»): the price of a size, the bag, the words on the measures and the special size. node --test tests/
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const src = f => readFileSync(resolve(ROOT, 'assets/js', f), 'utf8');
const plain = o => JSON.parse(JSON.stringify(o));
const text = s => s.replace(/<[^>]*>/g, '').replace(/[\u200e\u200f\u2066-\u2069]/g, '').replace(/\u00a0/g, ' ');

const SIZES = [
  { id: 11, ar: 'صغير', en: 'Small', dims: { unit: 'cm', l: [25, 30], w: [15] }, price: 150, old: 180, ok: true, lead: 3 },
  { id: 12, ar: 'متوسط', en: 'Medium', dims: { unit: 'cm', l: [40], w: [22.5] }, price: 260, old: null, ok: true, stock: 2, lead: 5, images: ['m.webp'] },
  { id: 13, ar: 'كبير', en: 'Large', price: 90, old: null, ok: false, stock: 0, lead: 7 }];
const AREA = { mode: 'area', per: 600, min: 450, extra: 20, minL: 50, maxL: 200 };
const products = () => plain([
  { id: 'plain', cat: 'b', ar: 'سادة', en: 'Plain', price: 590, old: 650, images: ['p.webp'] },
  { id: 'sized', cat: 'b', ar: 'بوكيه', en: 'Bouquet', price: 150, old: 180, images: ['a.webp'], sizes: SIZES, customSize: AREA },
  { id: 'ready', cat: 'b', ar: 'مفرش', en: 'Cover', price: 200, images: ['r.webp'], sizes: [{ id: 21, ar: 'S', en: 'S', price: 200, old: null, ok: true, lead: 2 }, { id: 22, ar: 'M', en: 'M', price: 350, old: null, ok: true, lead: 2, def: true }] },
  { id: 'quote', cat: 'b', ar: 'لوحة', en: 'Panel', price: 300, images: ['q.webp'], customSize: { mode: 'quote' } }]);

function setup({ lang = 'ar', cart, answer, after } = {}) {
  const els = {}, store = { 'fl-lang': lang }, calls = [];
  if (cart) store['fl-cart'] = JSON.stringify(cart);
  const make = (value = '') => { const e = { value, hidden: false, textContent: '', innerHTML: '', dataset: {}, disabled: false, offsetWidth: 0, classList: { add() {}, remove() {}, toggle() {}, contains: () => false }, closest: () => e, setAttribute() {}, removeAttribute() {}, append() {}, focus() {}, scrollIntoView() {}, addEventListener() {}, insertAdjacentHTML(_, h) { e.innerHTML = h + e.innerHTML; }, querySelector: () => make(), querySelectorAll: () => [] }; return e; };
  const el = (s, v) => (els[s] = make(v));
  el('#c-name', 'سلمى'); el('#c-phone', '01012345678'); el('#c-gov', 'القاهرة');
  const doc = { readyState: 'complete', body: make(), head: { append() {} }, documentElement: { lang, dataset: {} }, querySelector: s => els[s] || el(s), querySelectorAll: () => [], createElement: () => make(), getElementById: () => null };
  const popup = { location: { href: '' }, close() { this.closed = true; } }, ls = { getItem: k => (k in store ? store[k] : null), setItem: (k, v) => { store[k] = String(v); }, removeItem: k => { delete store[k]; } };
  const win = { FLOREA: { siteUrl: 'https://florea.test', brand: { ar: 'فلوريا', en: 'Floréa' }, catalogUrl: 'x', apiUrl: 'https://api.test/api', apiTimeoutMs: 50, orderTimeoutMs: 50 }, localStorage: ls, open: () => popup, location: { href: '', search: '' }, FL: {} };
  const fetch = async (url, o = {}) => { calls.push({ url, body: o.body ? JSON.parse(o.body) : null }); const [status, body] = url.endsWith('/catalog') ? [200, { products: after || products() }] : answer || [201, { code: 'FL-0009' }]; return { ok: status < 300, status, json: async () => body }; };
  const ctx = vm.createContext({ window: win, document: doc, fetch, AbortController, URLSearchParams, URL, setTimeout, clearTimeout, console, Date, location: win.location, localStorage: ls, navigator: {}, matchMedia: () => ({ matches: false }), addEventListener() {} });
  for (const f of ['data.js', 'common.js', 'order.js']) vm.runInContext(src(f), ctx, { filename: f });
  const FL = win.FL;
  FL.catalog = { settings: { whatsapp: '201000000000', instagram: '', depositPercent: 50, governorates: ['القاهرة'] }, categories: [{ id: 'b', ar: 'ب', en: 'B' }], occasions: [], products: products() };
  FL.state.lang = lang;
  if (!cart) FL.state.cart.length = 0;
  return { FL, els, store, calls, popup, win };
}
const lines = FL => plain(FL.state.cart).map(l => [l.id, l.size || (l.cs ? 'cs' : 0), l.qty]);

test('the measures in words, in both languages', () => {
  const ar = setup().FL, en = setup({ lang: 'en' }).FL, d = { unit: 'cm', l: [25, 30], w: [15] };
  assert.equal(ar.dimsText(d), '25–30 × 15 سم');
  assert.equal(en.dimsText(d), '25–30 × 15 cm');
  assert.equal(ar.dimsText({ unit: 'cm', d: [20] }), 'قطر 20 سم');
  assert.equal(en.dimsText({ unit: 'cm', d: [20] }), 'diameter 20 cm');
  assert.equal(ar.dimsText({ unit: 'mm', h: [7.5] }), '7.5 مم');
  assert.equal(ar.dimsText(undefined), '');
  assert.deepEqual(plain(ar.dimsRows(d)), [['الطول', 'من 25 إلى 30 سم'], ['العرض', '15 سم']]);
});

test('a card says the cheapest size that can be ordered, the range, or the plain price', () => {
  const { FL } = setup(), P = FL.catalog.products;
  assert.equal(text(FL.priceHTML(P[1], { old: false })), 'يبدأ من ١٥٠ ج.م.');
  assert.equal(text(FL.priceHTML({ ...P[1], priceView: 'range' })), '١٥٠ – ٢٦٠ ج.م.');
  assert.equal(text(FL.priceHTML({ ...P[1], sizes: SIZES.slice(0, 1) }, { old: false })), '١٥٠ ج.م.');
  assert.equal(FL.priceHTML(P[0]), `${FL.money(590)}<s>${FL.money(650)}</s>`);
  assert.equal(text(setup({ lang: 'en' }).FL.priceHTML({ ...P[1], priceView: 'range' })), 'EGP 150 – 260');
});

test('the area price is the server\'s: the square metre, the least price, then the extra', () => {
  const { FL } = setup();
  assert.equal(FL.areaPrice(AREA, 120, 150), 1100);
  assert.equal(FL.areaPrice(AREA, 50, 50), 470);
  assert.equal(FL.areaPrice(AREA, 101, 100.5), 630); // 609.03 up to 610, and 20
  assert.equal(FL.areaPrice({ mode: 'area', per: 0.0001, min: 0, extra: 0 }, 1, 1), 1);
  assert.equal(FL.areaPrice({ mode: 'quote' }, 120, 150), null);
  assert.equal(FL.csFits(AREA, { l: 49, w: 10 }), false);
  assert.equal(FL.csFits(AREA, { l: 200, w: 1000 }), true);
  assert.equal(FL.csFits(AREA, { l: 200, w: 1001 }), false);
});

test('two sizes are two lines, the same size is one, and each has its own price', () => {
  const { FL } = setup();
  assert.equal(FL.addToCart('sized', 1, '', '', { size: 11 }), true);
  FL.addToCart('sized', 1, '', '', { size: 12 });
  FL.addToCart('sized', 2, '', '', { size: 11 });
  FL.addToCart('sized', 1, '', '', { cs: { l: 120, w: 150, color: 'أبيض', notes: '' } });
  assert.deepEqual(lines(FL), [['sized', 11, 3], ['sized', 12, 1], ['sized', 'cs', 1]]);
  assert.equal(FL.itemsTotal(), 450 + 260 + 1100);
});

test('no size, no bag: the page is opened to choose, unless a size is the default', () => {
  const { FL, win } = setup();
  assert.equal(FL.addToCart('sized', 1), false);
  assert.deepEqual(lines(FL), []);
  assert.match(win.location.href, /sized.*#sizes$/);
  FL.addToCart('ready', 1);
  FL.addToCart('plain', 1);
  assert.deepEqual(lines(FL), [['ready', 22, 1], ['plain', 0, 1]]);
});

test('no more than the ready pieces of a size', () => {
  const { FL, els } = setup();
  FL.addToCart('sized', 2, '', '', { size: 12 });
  assert.equal(FL.addToCart('sized', 1, 'أحمر', '', { size: 12 }), false);
  assert.match(els['#toast'].textContent, /٢/);
  FL.state.cart[0].qty = 3;
  assert.equal(FL.validCart(), false);
});

test('a saved bag: old lines stay, a size that is gone or was never chosen is dropped', () => {
  const { FL, store } = setup({ cart: [{ id: 'plain', qty: 2, colors: '', card: '' }, { id: 'sized', qty: 1, colors: '', card: '' }, { id: 'sized', qty: 1, colors: '', card: '', size: 99 }, { id: 'sized', qty: 1, colors: '', card: '', size: 11 }, { id: 'plain', qty: 1, colors: '', card: '', size: 11 }, { id: 'plain', qty: 1, colors: '', card: '', cs: { l: 60, w: 60, color: '', notes: '' } }, { id: 'quote', qty: 1, colors: '', card: '', cs: { l: 60, w: 60, color: '', notes: '' } }] });
  FL.sanitizeCart();
  assert.deepEqual(lines(FL), [['plain', 0, 2], ['sized', 11, 1], ['quote', 'cs', 1]]);
  assert.equal(JSON.parse(store['fl-cart']).length, 3);
  assert.deepEqual(plain(FL.state.cart[0]), { id: 'plain', qty: 2, colors: '', card: '' });
});

test('the order carries the size, never a price, and a plain line is as it was', () => {
  const { FL } = setup();
  FL.addToCart('plain', 1);
  FL.addToCart('sized', 1, '', '', { size: 12 });
  FL.addToCart('quote', 1, '', '', { cs: { l: 100, w: 80.5, color: '', notes: 'سميك' } });
  assert.deepEqual(plain(FL.orderPayload().items), [{ kind: 'product', product_id: 'plain', qty: 1 }, { kind: 'product', product_id: 'sized', qty: 1, size_id: 12 }, { kind: 'product', product_id: 'quote', qty: 1, custom_size: { length: 100, width: 80.5, notes: 'سميك' } }]);
});

test('the WhatsApp message names the size, and a size still to be priced is not in the total', () => {
  const { FL } = setup();
  FL.addToCart('sized', 1, '', '', { size: 12 });
  FL.addToCart('quote', 1, '', '', { cs: { l: 100, w: 80.5, color: 'أبيض', notes: '' } });
  const m = text(FL.orderText({ code: 'FL-1' }));
  assert.match(m, /• بوكيه × 1 — ٢٦٠ ج\.م\.\n {3}المقاس: متوسط \(40 × 22\.5 سم\)/);
  assert.match(m, /• لوحة × 1 — السعر هيتحدد على واتساب\n {3}مقاس خاص: 100 × 80\.5 سم\n {3}اللون: أبيض/);
  assert.match(m, /الإجمالي: ٢٦٠ ج\.م\./);
});

test('a size the server refuses: nothing is sent, and the bag says why with today\'s sizes', async () => {
  const after = products(); after[1].sizes = after[1].sizes.filter(s => s.id !== 12);
  const { FL, els, popup, calls } = setup({ answer: [422, { message: 'x', errors: { 'items.1.size_id': ['المقاس اللي اخترته من «بوكيه» مابقاش موجود.'] } }], after });
  FL.addToCart('plain', 1);
  FL.addToCart('sized', 1, '', '', { size: 12 });
  await FL.submitOrder('wa');
  assert.equal(popup.closed, true);
  assert.equal(popup.location.href, '');
  assert.deepEqual(lines(FL), [['plain', 0, 1]]);
  assert.match(els['#cart-lines'].innerHTML, /role="alert">المقاس اللي اخترته من «بوكيه» مابقاش موجود\. ماتبعتش حاجة/);
  assert.equal(calls.filter(c => c.url.endsWith('/orders')).length, 1);
  FL.renderCart();
  assert.doesNotMatch(els['#cart-lines'].innerHTML, /bag-msg/);
});
