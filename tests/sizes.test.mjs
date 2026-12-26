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
  { id: 'quote', cat: 'b', ar: 'لوحة', en: 'Panel', price: 300, images: ['q.webp'], customSize: { mode: 'quote' } }].map(p => ({ dAr: 'وصف', dEn: 'About', leadDays: 3, ...p })));

/* page: the id of the product whose page (product.js) is open too. many: what $$ finds, by selector */
function setup({ lang = 'ar', cart, answer, after, page } = {}) {
  const els = {}, many = {}, none = [], store = { 'fl-lang': lang }, calls = [];
  if (cart) store['fl-cart'] = JSON.stringify(cart);
  const make = (value = '') => { const e = { value, style: {}, hidden: false, textContent: '', innerHTML: '', dataset: {}, disabled: false, offsetWidth: 0, classList: { add() {}, remove() {}, toggle() {}, contains: () => false }, closest: () => e, getAttribute: () => null, setAttribute() {}, removeAttribute() {}, append() {}, focus() {}, scrollIntoView() {}, addEventListener() {}, insertAdjacentHTML(_, h) { e.innerHTML = h + e.innerHTML; }, querySelector: () => make(), querySelectorAll: () => [] }; return e; };
  const el = (s, v) => (els[s] = make(v));
  el('#c-name', 'سلمى'); el('#c-phone', '01012345678'); el('#c-gov', 'القاهرة');
  const doc = { readyState: 'complete', addEventListener() {}, body: make(), head: { append() {}, appendChild() {} }, documentElement: Object.assign(make(), { lang }), querySelector: s => none.includes(s) ? null : els[s] || el(s), querySelectorAll: s => many[s] || [], createElement: () => make(), getElementById: () => null };
  const popup = { location: { href: '' }, close() { this.closed = true; } }, ls = { getItem: k => (k in store ? store[k] : null), setItem: (k, v) => { store[k] = String(v); }, removeItem: k => { delete store[k]; } };
  const win = { FLOREA: { siteUrl: 'https://florea.test', brand: { ar: 'فلوريا', en: 'Floréa' }, catalogUrl: 'x', apiUrl: 'https://api.test/api', apiTimeoutMs: 50, orderTimeoutMs: 50 }, localStorage: ls, open: () => popup, location: { href: '', search: '' }, FL: {} };
  const fetch = async (url, o = {}) => { calls.push({ url, body: o.body ? JSON.parse(o.body) : null }); const [status, body] = url.endsWith('/catalog') ? [200, { products: after || products() }] : answer || [201, { code: 'FL-0009' }]; return { ok: status < 300, status, json: async () => body }; };
  const ctx = vm.createContext({ window: win, document: doc, fetch, AbortController, URLSearchParams, URL, setTimeout, clearTimeout, console, Date, location: win.location, localStorage: ls, navigator: {}, matchMedia: () => ({ matches: false }), addEventListener() {}, scrollY: 0, scrollTo() {} });
  for (const f of ['data.js', 'common.js', 'order.js']) vm.runInContext(src(f), ctx, { filename: f });
  const FL = win.FL;
  FL.catalog = { settings: { whatsapp: '201000000000', instagram: '', depositPercent: 50, governorates: ['القاهرة'] }, categories: [{ id: 'b', ar: 'ب', en: 'B' }], occasions: [], products: products() };
  FL.state.lang = lang;
  if (!cart) FL.state.cart.length = 0;
  if (page) {
    doc.body.dataset.product = page; doc.title = '';
    if (!products().find(p => p.id === page).customSize) none.push('#p-cs');
    FL.loadCatalog = async () => {}; FL.initSearch = FL.initAccount = () => {};
    many['#p-sizes input'] = products().find(p => p.id === page).sizes.map(z => Object.assign(make(String(z.id))));
    vm.runInContext(src('product.js'), ctx, { filename: 'product.js' });
  }
  return { FL, els, many, store, calls, popup, win, make, at: doc.querySelector };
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
  FL.renderCart(); // the answer about a family code draws the bag again on its own: the words stay
  assert.match(els['#cart-lines'].innerHTML, /bag-msg/);
});

const refused = [422, { message: 'x', errors: { 'items.0.size_id': ['المقاس اللي اخترته من «بوكيه» مابقاش موجود.'] } }];
const without = id => { const p = products(); p[1].sizes = p[1].sizes.filter(s => s.id !== id); return p; };
const pick = async (s, id) => { await new Promise(ok => setTimeout(ok, 5)); const r = s.many['#p-sizes input'].find(x => x.value === String(id)); r.onchange(); };

test('why the order did not go stays until she changes the bag or sends again', async () => {
  const note = /bag-msg/, html = s => s.els['#cart-lines'].innerHTML;
  for (const change of [
    s => s.many['[data-inc]'][0].onclick(), s => s.many['[data-dec]'][0].onclick(), s => s.many['[data-rm]'][0].onclick(),
    s => s.FL.addToCart('plain', 1), s => s.FL.addCustom({ type: 'b' }), s => { s.FL.fetching = s.FL.submitOrder('wa'); }]) {
    const s = setup({ answer: refused, after: without(12) });
    s.many['[data-inc]'] = [Object.assign(s.make(), { dataset: { inc: 0 } })]; s.many['[data-dec]'] = [Object.assign(s.make(), { dataset: { dec: 0 } })]; s.many['[data-rm]'] = [Object.assign(s.make(), { dataset: { rm: 0 } })];
    s.FL.addToCart('plain', 2); s.FL.addToCart('sized', 1, '', '', { size: 12 });
    await s.FL.submitOrder('wa');
    s.FL.renderCart(); s.FL.renderCart();
    assert.match(html(s), note);
    change(s);
    assert.doesNotMatch(html(s), note);
    await s.FL.fetching;
  }
});

test('a size or a special size that is not there is never put in the bag', () => {
  const { FL, els, store } = setup();
  for (const [id, extra] of [['sized', { size: 99 }], ['sized', { size: 13 }], ['plain', { size: 11 }], ['sized', { cs: { l: 10, w: 10, color: '', notes: '' } }], ['plain', { cs: { l: 60, w: 60, color: '', notes: '' } }], ['gone', {}]]) {
    els['#toast'] && (els['#toast'].textContent = '');
    assert.equal(FL.addToCart(id, 1, '', '', extra), false);
    assert.equal(els['#toast'].textContent, FL.u().sizeOut);
  }
  assert.deepEqual(lines(FL), []);
  assert.equal(store['fl-cart'], undefined);
});

test('a line whose size is gone never stops the bag from being drawn', () => {
  const { FL, els } = setup({ cart: [{ id: 'sized', qty: 1, colors: '', card: '', size: 99 }, { id: 'gone', qty: 1, colors: '', card: '' }, { id: 'plain', qty: 1, colors: '', card: '' }] });
  FL.renderCart();
  assert.deepEqual(lines(FL), [['plain', 0, 1]]);
  assert.match(els['#cart-lines'].innerHTML, /سادة/);
});

test('the product page follows a catalogue that was read again: a size that is gone is not chosen any more', async () => {
  const s = setup({ page: 'sized', answer: refused, after: without(12) });
  await pick(s, 12);
  s.at('#p-colors').value = 'بينك';
  s.at('#p-add').onclick();
  assert.deepEqual(lines(s.FL), [['sized', 12, 1]]);
  await s.FL.submitOrder('wa');
  assert.deepEqual(lines(s.FL), []);
  assert.doesNotMatch(s.els['#pdp'].innerHTML, /value="12"/);
  assert.match(s.els['#pdp'].innerHTML, /value="11"/);
  s.at('#p-add').onclick();
  assert.deepEqual(lines(s.FL), []);
  assert.equal(s.at('#p-size-err').textContent, 'اختار المقاس الأول.');
  assert.equal(s.at('#p-colors').value, 'بينك');
});

test('the same product added from another part of its page takes the size chosen there', async () => {
  const s = setup({ page: 'ready' });
  await pick(s, 21);
  s.FL.addToCart('ready', 1);
  s.FL.addToCart('plain', 1);
  assert.deepEqual(lines(s.FL), [['ready', 21, 1], ['plain', 0, 1]]);
});

test('asked for the size from a card over the page: the card closes first, then the choice comes into view', async () => {
  const s = setup({ page: 'sized' }), seen = [];
  await new Promise(ok => setTimeout(ok, 5));
  const card = { close() { seen.push('close'); this.closed(); }, addEventListener(_, f) { this.closed = f; } };
  s.many['dialog[open]'] = [card];
  s.at('#p-sizes').scrollIntoView = () => seen.push('sizes');
  assert.equal(s.FL.addToCart('sized', 1), false);
  assert.deepEqual(seen, ['close', 'sizes']);
});

test('a special size takes the colours typed above it, and says the same colour once', async () => {
  const s = setup({ page: 'sized' }), set = o => Object.entries(o).forEach(([k, v]) => { s.at(k).value = v; });
  await new Promise(ok => setTimeout(ok, 5));
  set({ '#p-colors': 'بينك', '#p-card': '', '#cs-l': '120', '#cs-w': '150', '#cs-color': 'أبيض', '#cs-notes': '' });
  s.at('#p-plus').onclick();
  s.at('#cs-add').onclick();
  assert.deepEqual(plain(s.FL.state.cart), [{ id: 'sized', qty: 2, colors: 'بينك', card: '', cs: { l: 120, w: 150, color: 'أبيض', notes: '' } }]);
  assert.match(s.FL.orderText({}), /اللون: أبيض[\s\S]*بينك/);
  s.FL.state.cart.length = 0;
  set({ '#cs-color': 'بينك' });
  s.at('#cs-add').onclick();
  assert.equal(s.FL.orderText({}).split('بينك').length, 2);
  assert.equal(s.els['#cart-lines'].innerHTML.split('بينك').length, 2);
});

test('a side past the largest we make is told both ends', async () => {
  const s = setup({ page: 'sized' });
  await new Promise(ok => setTimeout(ok, 5));
  s.at('#cs-l').value = '100'; s.at('#cs-w').value = '1200';
  s.at('#cs-add').onclick();
  assert.match(s.at('#cs-err').textContent, /لحد 1000 سم/);
  s.FL.catalog.products[1].customSize.minW = 50;
  s.at('#cs-add').onclick();
  s.FL.setProducts(s.FL.catalog.products);
  s.at('#cs-w').value = '1200';
  s.at('#cs-add').onclick();
  assert.match(s.at('#cs-err').textContent, /من 50 لـ 1000 سم/);
});
