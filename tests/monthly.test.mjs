// monthly.js: the month's discount in the bag, on the order and in the window's memory. node --test tests/
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const src = f => readFileSync(resolve(ROOT, 'assets/js', f), 'utf8');
const TERM = { month: '2026-12', code: 'DECEMBER', amount: 20, min: null, open: true };
const POPUP = { on: true, repeat_days: 7, members: true, mobile: true, desktop: true };
const STATE = { ...TERM, last_day: '2026-12-31', days_left: 7, used: false, order: null, email: null, suggested: null, reminder: true, history: [], saved: 0 };
const reply = (status, body) => Promise.resolve({ ok: status < 300, status, json: () => Promise.resolve(body) });

function setup({ term = {}, state = {}, account = true, answer, files = ['data.js', 'common.js', 'order.js', 'monthly.js'] } = {}) {
  const els = {}, added = [], calls = [], store = {};
  const make = (value = '') => { const e = { value, hidden: false, textContent: '', innerHTML: '', dataset: {}, disabled: false, classList: { add() {}, remove() {}, toggle() {}, contains: () => false }, closest: () => e,
    setAttribute() {}, removeAttribute() {}, append() {}, prepend() {}, after() {}, remove() {}, contains: () => false, focus() {}, scrollIntoView() {}, addEventListener() {}, querySelector: () => make(), querySelectorAll: () => [], showModal() { e.open = true; } }; return e; };
  const el = (s, v) => (els[s] = make(v));
  el('#c-name', 'سلمى'); el('#c-phone', '01012345678'); el('#c-gov', 'القاهرة'); el('#c-date'); el('#c-notes');
  const doc = { readyState: 'complete', hidden: false, body: { ...make(), classList: { contains: () => false, add() {}, remove() {} } }, head: { append: e => { added.push(e.href || e.src); if (e.onload) e.onload(); } }, activeElement: null, documentElement: { lang: 'ar' },
    querySelector: s => (s === '.order-done' || s === 'dialog[open]' || s === '#drawer-nav.open' ? null : els[s] || el(s)), querySelectorAll: () => [], createElement: () => make(), getElementById: () => null };
  const popup = { location: { href: '' }, close() { this.closed = true; } };
  const win = { FLOREA: { siteUrl: 'https://florea.test', brand: { ar: 'فلوريا', en: 'Floréa' }, catalogUrl: 'x', apiUrl: 'https://api.test/api', apiTimeoutMs: 50, orderTimeoutMs: 50 },
    localStorage: { getItem: k => (k in store ? store[k] : null), setItem: (k, v) => { store[k] = String(v); }, removeItem: k => { delete store[k]; } }, open: () => popup, location: { href: '', search: '' }, FL: {} };
  const fetch = (url, opts = {}) => {
    calls.push({ url, body: opts.body ? JSON.parse(opts.body) : null });
    if (url.endsWith('/catalog')) return reply(200, { ...FL.catalog, settings: { ...FL.catalog.settings, monthly: { ...FL.catalog.settings.monthly, ...(answer && answer.next) } } });
    return answer && answer.hang ? Promise.reject(new Error('net')) : reply(answer ? answer.status : 201, answer ? answer.body : { code: 'FL-0009', items_total: 590, monthly_discount: 20, total: 570, deposit_due: 285 });
  };
  const ctx = vm.createContext({ window: win, document: doc, fetch, AbortController, URLSearchParams, URL, setTimeout, clearTimeout, console, Promise, Error, Date, location: win.location, localStorage: win.localStorage,
    navigator: { clipboard: { writeText: async () => {} } }, matchMedia: () => ({ matches: false }), addEventListener() {} });
  let FL = win.FL;
  vm.runInContext(src(files[0]), ctx);
  FL = win.FL;
  FL.catalog = { settings: { whatsapp: '201000000000', instagram: '', depositPercent: 50, governorates: ['القاهرة'], monthly: { ...TERM, ...term, popup: POPUP } }, categories: [{ id: 'b', ar: 'ب', en: 'B' }], occasions: [{ id: 'o', ar: 'ع', en: 'O' }],
    products: [{ id: 'tulip', cat: 'b', ar: 'توليب', en: 'Tulip', price: 590, images: [] }] };
  for (const f of files.slice(1)) vm.runInContext(src(f), ctx, { filename: f });
  FL.account = () => (account ? { token: 't'.repeat(64) } : null);
  FL.monthlyState = account ? { ...STATE, ...term, ...state } : null;
  FL.monthlyRefresh = async () => {};
  FL.state.cart.length = 0;
  FL.state.cart.push({ id: 'tulip', qty: 1, colors: '', card: '' });
  const use = () => { store['fl-monthly-use'] = '2026-12'; };
  return { FL, els, added, calls, popup, store, use, win, order: () => calls.find(c => c.url.endsWith('/orders')) };
}
const text = href => decodeURIComponent(href.split('?text=')[1] || '');
const plain = o => JSON.parse(JSON.stringify(o));

test('what it takes off: the amount, never above the products, nothing below the minimum', () => {
  const { sums } = setup().FL.monthly;
  assert.deepEqual(plain(sums(STATE, 590)), { free: true, short: 0, off: 20 });
  assert.equal(sums({ ...STATE, amount: 900 }, 590).off, 590);
  assert.deepEqual(plain(sums({ ...STATE, min: 700 }, 590)), { free: true, short: 110, off: 0 });
  assert.equal(sums({ ...STATE, min: 590 }, 590).off, 20);
  assert.equal(sums(STATE, 0).off, 0);
  for (const s of [null, undefined, { ...STATE, used: true }, { ...STATE, open: false }]) assert.equal(sums(s, 590).off, 0);
});

test('the window stays closed for its days, and comes back for a new month or once the visitor has an account', () => {
  const { quiet } = setup().FL.monthly, day = 864e5, m = { t: 1000, month: '2026-12', who: 'guest' };
  assert.equal(quiet(null, '2026-12', 'guest', 7, 1000), false);
  assert.equal(quiet(m, '2026-12', 'guest', 7, 1000 + 7 * day - 1), true);
  assert.equal(quiet(m, '2026-12', 'guest', 7, 1000 + 7 * day), false);
  assert.equal(quiet(m, '2027-01', 'guest', 7, 2000), false);
  assert.equal(quiet(m, '2026-12', 'member', 7, 2000), false);
  assert.equal(quiet({ ...m, who: 'member' }, '2026-12', 'guest', 7, 2000), true);
});

test('the order carries the code only when its owner turned it on, and the message has the server\'s numbers', async () => {
  const off = setup();
  await off.FL.submitOrder('wa');
  assert.equal('monthly' in off.order().body, false);

  const s = setup();
  s.use();
  s.FL.renderCart();
  assert.match(s.els['#c-total'].innerHTML, /٥٧٠/);
  assert.match(s.els['#c-dep'].innerHTML, /٢٨٥/);
  await s.FL.submitOrder('wa');
  assert.deepEqual(plain(s.order().body.monthly), { code: 'DECEMBER', items_total: 590, discount: 20 });
  const said = text(s.popup.location.href);
  assert.match(said, /خصم شهر ديسمبر/);
  assert.match(said, /٥٧٠/);
  assert.equal(s.FL.state.doneMonthly.amount, 20);
  assert.equal(s.FL.monthlyState.used, true);
  assert.equal(s.store['fl-monthly-use'], '');
});

test('a guest, a used code, a closed month, a switch from last month: none of them is sent', () => {
  for (const o of [{ account: false }, { state: { used: true } }, { state: { open: false } }, { state: { min: 700 } }, { state: { month: '2027-01', code: 'JANUARY' } }]) {
    const s = setup(o);
    s.use();
    assert.equal(s.FL.monthly.benefit(), null, JSON.stringify(o));
  }
});

test('the server refused the code, or it changed: nothing is sent and the bag keeps everything', async () => {
  const gone = setup({ answer: { status: 422, body: { errors: { monthly_code: ['x'] } } } });
  gone.use();
  await gone.FL.submitOrder('wa');
  assert.equal(gone.popup.closed, true);
  assert.equal(gone.popup.location.href, '');
  assert.equal(gone.FL.state.cart.length, 1);
  assert.equal(gone.store['fl-monthly-use'], '');

  const changed = setup({ answer: { status: 422, body: { errors: { monthly_total: ['x'] } }, next: { amount: 35 } } });
  changed.use();
  await changed.FL.submitOrder('wa');
  assert.equal(changed.popup.closed, true);
  assert.equal(changed.store['fl-monthly-use'], '2026-12'); // still on, with the new value to look at
  assert.equal(changed.FL.catalog.settings.monthly.amount, 35);

  const net = setup({ answer: { hang: true } });
  net.use();
  await net.FL.submitOrder('wa');
  assert.equal(net.popup.closed, true);
  assert.equal(net.FL.state.cart.length, 1);
});

test('one code in an order: with a sister shop\'s code too, nothing is sent until she says which', () => {
  const s = setup();
  s.use();
  let dropped = 0;
  s.FL.family = { cart() {}, holds: () => !dropped, drop: () => { dropped++; }, ready: () => true, benefit: () => null, told: () => undefined, used() {} };
  assert.equal(s.FL.monthly.on(), true);
  assert.equal(s.FL.monthly.benefit(), null);
  assert.equal(s.FL.monthly.ready(), false);
  assert.equal(dropped, 0); // never without asking
  s.FL.family.drop();
  assert.equal(s.FL.monthly.benefit().discount, 20);
});

test('the month\'s name typed by hand works for its owner, and a guest is told to sign in', () => {
  const s = setup();
  assert.equal(s.FL.monthly.typed('ANYTHING'), undefined);
  assert.equal(s.FL.monthly.typed(' december '), '');
  assert.equal(s.FL.monthly.on(), true);
  assert.match(setup({ account: false }).FL.monthly.typed('DECEMBER'), /ادخل حسابك/);
  assert.match(setup({ state: { used: true } }).FL.monthly.typed('DECEMBER'), /استخدمت/);
  assert.match(setup({ state: { min: 700 } }).FL.monthly.typed('DECEMBER'), /باقي/);
});

test('it is asked for only while it is on and only with files that know it', () => {
  for (const f of ['common.js', 'order.js', 'account.js']) assert.ok(src(f).includes(f === 'common.js' ? 'FL.ordersKnowMonthly' : f === 'order.js' ? 'FL.ordersKnowMonthly = true' : 'FL.accountKnowsMonthly = true'), f);
  assert.match(src('common.js'), /if \(!m \|\| !FL\.ordersKnowMonthly \|\| !FL\.accountKnowsMonthly\) return;/);
  assert.match(src('common.js'), /- \(json\.monthly_discount \|\| 0\)/);
});
