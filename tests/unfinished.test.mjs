// order.js «ما كمّلوش»: what is typed in the order and new-account forms is kept once it has a real mobile or email. node --test tests/
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const src = f => readFileSync(resolve(ROOT, 'assets/js', f), 'utf8');
const catalog = {
  settings: { whatsapp: '201000000000', instagram: '', depositPercent: 50, governorates: ['القاهرة'] },
  categories: [{ id: 'bouquets', ar: 'بوكيهات', en: 'Bouquets' }], occasions: [],
  products: [{ id: 'tulip', cat: 'bouquets', ar: 'توليب', en: 'Tulip', price: 590, images: ['x.webp'] }]
};
const SECRETS = { '#c-pass': 'my-secret-pass', '#a-new-pass': 'other-secret-pass', '#c-notes': 'a private note', '#c-date': '2030-01-02' };

function setup({ noStorage = false, status = 204, orderStatus = 201, onOrder = async () => {} } = {}) {
  const els = {};
  const el = (id, value = '') => (els[id] = { value, hidden: false, textContent: '', innerHTML: '', dataset: {}, disabled: false,
    classList: { add() {}, remove() {}, toggle() {}, contains: () => false }, closest: () => ({ classList: { toggle() {} } }), setAttribute() {}, removeAttribute() {}, focus() {}, offsetWidth: 0 });
  Object.entries(SECRETS).forEach(([id, v]) => el(id, v));
  const on = {}, listen = (name, f) => { (on[name] = on[name] || []).push(f); };
  const doc = { readyState: 'complete', visibilityState: 'visible', querySelector: s => els[s] || el(s), querySelectorAll: () => [], addEventListener: listen };
  const store = {}, timers = new Map(), sent = [], calls = [];
  let n = 0;
  const win = {
    FLOREA: { siteUrl: 'https://florea.test', brand: { ar: 'فلوريا', en: 'Floréa' }, catalogUrl: 'x', apiUrl: 'https://api.test/api', apiTimeoutMs: 50 },
    localStorage: noStorage ? { getItem() { throw new Error('blocked'); }, setItem() { throw new Error('blocked'); } } : { getItem: k => (k in store ? store[k] : null), setItem: (k, v) => { store[k] = String(v); } },
    open: () => ({ location: {}, close() {} }), location: { href: '', search: '' }, addEventListener: listen, FL: {}
  };
  const fetch = (url, opts = {}) => {
    const body = JSON.parse(opts.body);
    if (url.endsWith('/unfinished')) { sent.push({ body, opts }); return Promise.resolve({ ok: status < 300, status }); }
    calls.push({ url, body });
    return Promise.resolve(onOrder()).then(() => ({ ok: orderStatus < 300, status: orderStatus, json: async () => (orderStatus < 300 ? { code: 'FL-0001' } : {}) }));
  };
  const setT = (f, ms) => { timers.set(++n, { f, ms }); return n; };
  const ctx = vm.createContext({ window: win, document: doc, fetch, AbortController, URLSearchParams, URL, setTimeout: setT, clearTimeout: id => timers.delete(id), console, Promise, Error,
    location: win.location, localStorage: win.localStorage, navigator: {}, matchMedia: () => ({ matches: false }), addEventListener: listen });
  for (const f of ['data.js', 'common.js', 'order.js']) vm.runInContext(src(f), ctx, { filename: f });
  const FL = win.FL;
  FL.catalog = catalog;
  FL.state.cart.length = 0;
  FL.state.cart.push({ id: 'tulip', qty: 2, colors: 'وردي', card: 'a private card', photo: 'pending/a.webp' });
  const type = (form, values) => {
    Object.entries(values).forEach(([id, v]) => { (els['#' + id] || el('#' + id)).value = v; });
    on.input.forEach(f => f({ target: { closest: s => s === form } }));
  };
  const rest = () => { for (const [id, t] of [...timers]) if (t.ms === 1500) { timers.delete(id); t.f(); } };
  return { FL, type, rest, sent, calls, store, els, doc, fire: name => (on[name] || []).forEach(f => f({})) };
}

test('nothing goes out before a real mobile or email, then only the named fields', () => {
  const { type, rest, sent } = setup();
  type('#cart-form', { 'c-name': ' منى ', 'c-phone': '0100', 'c-email': 'mona@', 'c-gov': 'القاهرة' });
  rest();
  assert.equal(sent.length, 0);

  type('#cart-form', { 'c-phone': '٠١٠٠٠٠٠٠٠٠١' });
  assert.equal(sent.length, 0, 'it waits for the typing to stop');
  rest();
  assert.equal(sent.length, 1);
  const { visitor, ...body } = sent[0].body;
  assert.match(visitor, /^[A-Za-z0-9-]{20,64}$/);
  assert.deepEqual(body, { stage: 'checkout', phone: '01000000001', name: 'منى', governorate: 'القاهرة', items: [{ id: 'tulip', qty: 2, colors: 'وردي' }] });
  assert.equal(sent[0].opts.keepalive, true);
  assert.equal(sent[0].opts.credentials, undefined);

  type('#cart-form', {});
  rest();
  assert.equal(sent.length, 1, 'the same words are not sent twice');
});

test('never a password, a note, a card, a photo, a date or the map', () => {
  const { FL, type, rest, sent } = setup();
  FL.state.cart.push({ kind: 'custom', qty: 1, spec: { type: 'bouquets', colors: ['أحمر', 'أبيض'], occ: 'x', card: 'a private card' } });
  type('#cart-form', { 'c-email': 'mona@example.com' });
  rest();
  type('#a-new', { 'a-new-name': 'منى', 'a-new-phone': '01000000001' });
  rest();
  assert.deepEqual(sent.map(s => s.body.stage), ['checkout', 'register']);
  assert.deepEqual(sent[0].body.items[1], { type: 'bouquets', qty: 1, colors: 'أحمر، أبيض' });
  for (const s of sent) {
    const text = JSON.stringify(s.body);
    for (const secret of [...Object.values(SECRETS), 'a private card', 'pending/a.webp']) assert.ok(!text.includes(secret), secret);
  }
});

test('leaving the page sends what was waiting, once', () => {
  const { type, sent, doc, fire } = setup();
  type('#cart-form', { 'c-phone': '01000000001' });
  doc.visibilityState = 'hidden';
  fire('visibilitychange');
  fire('pagehide');
  assert.equal(sent.length, 1);
});

test('one key for this browser, and it works with storage blocked', () => {
  const a = setup();
  assert.equal(a.FL.visitor(), a.store['fl-visitor']);
  assert.equal(a.FL.orderPayload().visitor, a.FL.visitor());
  const b = setup({ noStorage: true });
  assert.match(b.FL.visitor(), /^[A-Za-z0-9-]{20,64}$/);
  assert.equal(b.FL.visitor(), b.FL.visitor());
  b.type('#cart-form', { 'c-phone': '01000000001' });
  b.rest();
  assert.equal(b.sent.length, 1);
});

test('nothing is sent for someone signed in, nor after the order went', async () => {
  const { FL, type, rest, sent, calls } = setup();
  FL.account = () => ({ token: 'x' });
  type('#cart-form', { 'c-phone': '01000000001' });
  rest();
  assert.equal(sent.length, 0);

  FL.account = () => null;
  type('#cart-form', { 'c-phone': '01000000002' });
  await FL.submitOrder('wa');
  rest();
  assert.equal(sent.length, 0);
  assert.equal(calls[0].body.visitor, FL.visitor());
});

test('a send that failed is tried again with the next key', async () => {
  const { type, rest, sent } = setup({ status: 500 });
  type('#cart-form', { 'c-phone': '01000000001' });
  rest();
  await new Promise(r => setTimeout(r, 0));
  type('#cart-form', {});
  rest();
  assert.equal(sent.length, 2);
});

test('nothing goes out while the order itself is on its way, and a refused order is kept after all', async () => {
  let during = 0;
  const h = {};
  const s = setup({ orderStatus: 500, onOrder: async () => {
    h.type('#cart-form', { 'c-phone': '01000000002' });
    h.rest();
    h.fire('pagehide');
    during = h.sent.length;
  } });
  Object.assign(h, s);
  s.type('#cart-form', { 'c-phone': '01000000001' });
  await s.FL.submitOrder('wa');
  assert.equal(during, 0);
  s.rest();
  assert.deepEqual(s.sent.map(x => x.body.phone), ['01000000002']);
});

test('too many sends are not sent again', async () => {
  const { type, rest, sent } = setup({ status: 429 });
  type('#cart-form', { 'c-phone': '01000000001' });
  rest();
  await new Promise(r => setTimeout(r, 0));
  type('#cart-form', {});
  rest();
  assert.equal(sent.length, 1);
});

test('a send that failed goes again when the page is left', async () => {
  const { type, rest, sent, fire } = setup({ status: 500 });
  type('#cart-form', { 'c-phone': '01000000001' });
  rest();
  await new Promise(r => setTimeout(r, 0));
  fire('pagehide');
  assert.equal(sent.length, 2);
});

test('a line in sizes says which one, in the shop\'s language; a line without sizes is as it was', () => {
  const { FL, type, rest, sent } = setup(), tulip = catalog.products[0];
  FL.catalog = { ...catalog, products: [tulip, { ...tulip, id: 'sized', sizes: [{ id: 5, ar: 'كبير', en: 'Large', price: 700, ok: true }], customSize: { mode: 'quote' } }] };
  FL.state.lang = 'en';
  FL.state.cart.push({ id: 'sized', qty: 1, colors: '', card: '', size: 5 }, { id: 'sized', qty: 1, colors: '', card: '', cs: { l: 120, w: 80.5, color: '', notes: 'a private note' } });
  type('#cart-form', { 'c-phone': '01000000001' });
  rest();
  assert.deepEqual(sent[0].body.items, [{ id: 'tulip', qty: 2, colors: 'وردي' }, { id: 'sized', qty: 1, colors: '', size: 'كبير' }, { id: 'sized', qty: 1, colors: '', size: 'خاص 120 × 80.5 سم' }]);
  assert.doesNotMatch(JSON.stringify(sent), /private/);
});
