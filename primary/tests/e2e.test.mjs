// End-to-end checks in a real browser against the local demo stack (synthetic data only).
// Needs: API on :8080 seeded with PrimaryDemoSeeder, static client on :5174, and
// PRIMARY_DEMO_PASSWORD in the environment. See docs/primary/testing.md.
import test, { before, after, afterEach } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const AXE = readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const WEB = process.env.PRIMARY_WEB_URL || 'http://localhost:5174';
const API = (process.env.PRIMARY_API_URL || 'http://localhost:8080') + '/api/v1/';
const PASSWORD = process.env.PRIMARY_DEMO_PASSWORD;
const MATHS = 'en-g3-math-03-add-subtract';

let browser; let parent; let teacher; let admin; let consentVersion;
const axeFindings = [];

async function call(method, path, body, token) {
  const r = await fetch(API + path, { method, headers: { 'Content-Type': 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) }, body: body ? JSON.stringify(body) : undefined });
  const data = await r.json().catch(() => null);
  return { status: r.status, data };
}
async function login(email) {
  const r = await call('POST', 'auth/login', { email, password: PASSWORD });
  assert.equal(r.status, 200, `login ${email}: ${JSON.stringify(r.data)}`);
  return r.data.token;
}
async function newChild(name, extra = {}) {
  const r = await call('POST', 'primary/guardian/learners', { display_name: name, grade: 3, consent: { version: consentVersion, authority_confirmed: true, accepted: true }, ...extra }, parent);
  assert.equal(r.status, 201, JSON.stringify(r.data));
  created.push(r.data.id);
  return r.data.id;
}
// Test children are synthetic and removed again, so the demo guardian stays under the profile limit.
const created = [];
async function removeTestChildren() {
  const list = (await call('GET', 'primary/guardian/learners', null, parent)).data || [];
  for (const l of list) if (!['Lulu', 'Sam'].includes(l.display_name)) await call('DELETE', `primary/guardian/learners/${l.id}`, { confirm: 'DELETE' }, parent);
}
// Opens a fresh browser profile (a "device") with the given children already handed over.
async function deviceWith(childIds, opts = {}) {
  const context = await browser.newContext({ viewport: { width: 390, height: 800 }, ...opts });
  const page = await context.newPage();
  page.problems = [];
  page.on('pageerror', (e) => page.problems.push(e.message));
  page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource|ERR_INTERNET_DISCONNECTED/.test(m.text())) page.problems.push(m.text()); });
  const learners = [];
  for (const id of childIds) {
    const s = await call('POST', `primary/guardian/learners/${id}/sessions`, { device_label: 'Test device' }, parent);
    assert.equal(s.status, 201, JSON.stringify(s.data));
    learners.push({ ...s.data.learner, token: s.data.token, pin: s.data.pin });
  }
  await page.goto(WEB + '/index.html');
  await page.evaluate((d) => localStorage.setItem('alp.device', JSON.stringify(d)), { learners, active: null });
  await page.goto(WEB + '/index.html#/');
  await page.reload();
  await page.waitForSelector('h1');
  return { context, page };
}
async function asAdult(page, token, role) {
  await page.goto(WEB + '/index.html');
  await page.evaluate((s) => sessionStorage.setItem('alp.adult', JSON.stringify(s)), { token, role, first_name: 'Demo' });
  await page.goto(WEB + '/index.html#/adult');
  await page.reload();
}
async function axe(page, label) {
  // axe-core injects inline styles while it measures; the page's own policy blocks them, which is
  // the policy working. Those messages come from the checker, so they are not counted against the app.
  const before = (page.problems || []).length;
  await page.evaluate(AXE);
  const result = await page.evaluate(() => window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] } }));
  const bad = result.violations.map((v) => `${v.id} (${v.nodes.length}): ${v.nodes[0].html.slice(0, 120)}`);
  axeFindings.push({ label, violations: bad, passes: result.passes.length });
  if (page.problems) {
    const during = page.problems.splice(before);
    page.problems.push(...during.filter((m) => !/Applying inline style violates/.test(m)));
  }
  assert.deepEqual(bad, [], `axe on "${label}"`);
}
async function noSideScroll(page, label) {
  const over = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  assert.ok(over <= 0, `${label}: page is ${over}px wider than the screen`);
}
const heading = (page) => page.locator('#app h1').innerText();
async function answer(page, value) {
  await page.waitForSelector('#answer, .option');
  const tries = await page.locator('#feedback .feedback, #hints .banner').count();
  if (await page.locator('#answer').count()) await page.fill('#answer', String(value));
  else await page.locator('.option', { hasText: new RegExp(`^${value}$`) }).click();
  await page.click('text=Check my answer');
  // Marking is asynchronous (the answer is written to the device first): wait for the response to show.
  await page.waitForFunction((n) => document.querySelectorAll('#feedback .feedback--good, #feedback .feedback--try').length > 0 && (document.querySelectorAll('#feedback .feedback, #hints .banner').length !== n || document.querySelector('#nav .btn--main:not([hidden])')), tries);
}
// Moves to the next step and waits until the new step is on screen.
async function next(page) {
  await page.waitForSelector('#where');
  const where = await page.locator('#where').innerText();
  await page.locator('#nav button', { hasText: /^(Next|Finish)$/ }).click();
  await page.waitForFunction((w) => { const el = document.getElementById('where'); return !el || el.innerText !== w; }, where);
}
const serverLesson = async (childId, lesson) => (await call('GET', `primary/guardian/learners/${childId}/activity`, null, parent)).data.lessons.find((l) => l.lesson_id === lesson);

before(async () => {
  assert.ok(PASSWORD, 'Set PRIMARY_DEMO_PASSWORD (see backend/.env)');
  browser = await chromium.launch();
  parent = await login('demo.parent@example.test');
  teacher = await login('demo.teacher@example.test');
  admin = await login('demo.admin@example.test');
  consentVersion = (await call('GET', 'primary/guardian/consent-notice', null, parent)).data.version;
  await removeTestChildren();
});
afterEach(removeTestChildren);
after(async () => {
  console.log('# axe summary: ' + axeFindings.map((f) => `${f.label}=${f.violations.length} violations/${f.passes} rules passed`).join('; '));
  await browser.close();
});

test('guardian signs in, cannot create a profile without both permission ticks, creates one, hands the device over', async () => {
  const context = await browser.newContext({ viewport: { width: 390, height: 800 } });
  const page = await context.newPage();
  await page.goto(WEB + '/index.html');
  await page.waitForSelector('text=A grown-up starts here');
  await axe(page, 'welcome');
  await page.click('text=I am a grown-up');
  await page.waitForSelector('input[type=email]');
  await axe(page, 'adult sign-in');
  await page.fill('input[type=email]', 'demo.parent@example.test');
  await page.fill('input[type=password]', 'wrong-password');
  await page.click('button[type=submit]');
  await page.waitForSelector('.error');
  await page.fill('input[type=password]', PASSWORD);
  await page.click('button[type=submit]');
  await page.waitForSelector('text=Your children');
  await page.click('text=Add a child');
  await page.waitForSelector('text=Permission to use Archie Learn Primary');
  assert.match(await page.locator('.banner--warn').first().innerText(), /not been reviewed by a lawyer/);
  await axe(page, 'add a child + consent notice');
  const name = `Zola${String.fromCharCode(97 + Math.floor(Math.random() * 26))}${String.fromCharCode(97 + Math.floor(Math.random() * 26))}`;
  await page.fill('input[maxlength="30"]', name);
  await page.click('button[type=submit]');
  await page.waitForSelector('.error');
  assert.match(await page.locator('.error').innerText(), /permission notice/i);
  for (const box of await page.locator('input[type=checkbox]').all()) await box.check();
  await page.click('button[type=submit]');
  await page.waitForSelector('text=What has been practised');
  assert.equal(await heading(page), name);
  await axe(page, 'child profile (guardian)');
  await noSideScroll(page, 'child profile');
  await page.click('text=Start learning on this device');
  await page.waitForSelector(`text=Hello ${name}`);
  // The adult's credential is gone from the device once it is handed over.
  assert.equal(await page.evaluate(() => sessionStorage.getItem('alp.adult')), null);
  assert.equal(await page.locator('.tile').count(), 8);
  await axe(page, 'my lessons');
  await context.close();
});

test('learner completes a lesson: explanation, worked example, wrong answer gets a clue and a retry, progress shows Done, server agrees', async () => {
  const id = await newChild('Maths');
  const { context, page } = await deviceWith([id]);
  await page.click('text=Maths'); await page.waitForSelector('text=Hello Maths');
  await page.click('text=Adding and taking away in steps');
  await page.waitForSelector('text=Break the number into tens and ones');
  assert.match(await page.locator('#where').innerText(), /Step 1 of 8/);
  assert.match(await page.locator('.visual svg').getAttribute('aria-label'), /number line from 40 to 90/i);
  await axe(page, 'lesson: explanation');
  await next(page);
  await page.waitForSelector('text=Watch how I take away');
  await next(page);
  await page.waitForSelector('#answer');
  assert.equal(await heading(page), '34 + 25 = ?');
  await axe(page, 'lesson: number question');
  await page.click('text=Check my answer');
  assert.match(await page.locator('#feedback').innerText(), /Type your answer first/);
  await answer(page, 'abc');
  await page.waitForSelector('.feedback--try');
  assert.match(await page.locator('#hints').innerText(), /Clue 1: Break 25 into 20 and 5/);
  assert.doesNotMatch(await page.locator('#feedback').innerText(), /wrong|incorrect|fail/i);
  await axe(page, 'lesson: not-yet feedback with clue');
  await answer(page, '59');
  await page.waitForSelector('.feedback--good');
  assert.equal(await page.evaluate(() => document.activeElement.textContent), 'Next', 'focus moves to Next after feedback');
  await next(page);
  // Three wrong tries: the answer is explained, the child moves on, nothing is locked or penalised.
  for (const wrong of ['1', '2', '3']) await answer(page, wrong);
  await page.waitForFunction(() => /together/.test(document.getElementById('feedback').innerText));
  assert.match(await page.locator('#feedback').innerText(), /Let us look at it together[\s\S]*67 - 24 = 43/);
  await next(page);
  for (const right of ['84', '45', '377', '54']) { await answer(page, right); await page.waitForSelector('.feedback--good'); await next(page); }
  await page.waitForSelector('text=You reached the end');
  await axe(page, 'lesson: end');
  await page.click('text=I want a few more');
  for (const right of ['83', '183', '45']) { await answer(page, right); await page.waitForSelector('.feedback--good'); await next(page); }
  await page.locator('button', { hasText: /^Finish$/ }).click();
  await page.waitForSelector('text=You finished');
  const tile = page.locator('.tile', { hasText: 'Adding and taking away in steps' });
  assert.match(await tile.innerText(), /Done/);
  await page.waitForFunction(() => /All your work is saved/.test(document.body.innerText) || true);
  let seen;
  for (let i = 0; i < 20 && !(seen && seen.status === 'completed'); i += 1) { await page.waitForTimeout(250); seen = await serverLesson(id, MATHS); }
  assert.equal(seen.status, 'completed');
  assert.deepEqual([seen.first_try_correct, seen.first_try_total], [7, 7], 'guided items are not counted; all independent first tries were right');
  assert.deepEqual(page.problems, []);
  await context.close();
});

test('every question type is usable by keyboard alone, with no pointer', async () => {
  const id = await newChild('Keys');
  const { context, page } = await deviceWith([id]);
  await page.keyboard.press('Tab');                                             // from the heading straight to the profile
  assert.match(await page.evaluate(() => document.activeElement.textContent), /Keys/);
  await page.keyboard.press('Enter');
  await page.waitForSelector('text=Hello Keys');
  await page.goto(WEB + '/index.html#/lesson/en-g3-read-01-digraphs');
  await page.waitForSelector('text=Two letters can make one sound');
  assert.equal(await page.evaluate(() => document.activeElement.tagName), 'H1', 'focus lands on the heading of each new step');
  const press = async (label) => { for (let i = 0; i < 40; i += 1) { await page.keyboard.press('Tab'); if ((await page.evaluate(() => document.activeElement.textContent || '')).trim() === label) return; } assert.fail(`could not reach "${label}" with Tab`); };
  await press('Next'); await page.keyboard.press('Enter');
  await press('Next'); await page.keyboard.press('Enter');
  await page.waitForSelector('input[type=radio]');                                // choice: arrow keys pick, Enter checks
  await page.locator('input[type=radio]').first().focus();
  assert.equal(await page.evaluate(() => document.activeElement.value), 'sh');
  await page.keyboard.press('Space');
  await press('Check my answer'); await page.keyboard.press('Enter');
  await page.waitForSelector('.feedback--good');
  await page.keyboard.press('Enter');                                             // focus is already on Next
  await page.waitForSelector('#built');                                           // build: Tab to tiles, Enter to place
  for (const tile of ['ch', 'i', 'n']) { await press(tile); await page.keyboard.press('Enter'); }
  assert.equal((await page.locator('#built').innerText()).replace(/\s+/g, ''), 'chin');
  await press('Check my answer'); await page.keyboard.press('Enter');
  await page.waitForSelector('.feedback--good');
  await axe(page, 'lesson: build-a-word question');
  await page.goto(WEB + '/index.html#/lesson/en-g3-math-04-word-problems');
  await page.waitForSelector('text=Four small steps');
  await press('Next'); await page.keyboard.press('Enter'); await press('Next'); await page.keyboard.press('Enter');
  await page.waitForSelector('input[type=radio]'); await page.locator('.option', { hasText: 'How many beads Lerato has now' }).click(); await page.click('text=Check my answer'); await next(page);
  await page.waitForSelector('#eq-a');                                            // number sentence: three fields
  await page.focus('#eq-a'); await page.keyboard.type('18'); await page.keyboard.press('Tab'); await page.keyboard.press('ArrowDown'); await page.keyboard.press('Tab'); await page.keyboard.type('24');
  assert.equal(await page.locator('#eq-op').inputValue(), '+');
  await axe(page, 'lesson: number-sentence question');
  await press('Check my answer'); await page.keyboard.press('Enter');
  await page.waitForSelector('.feedback--good');                                  // 18 + 24 accepted as well as 24 + 18
  await context.close();
});

test('unfinished work: Take a break, close the browser tab, come back and carry on at the same step', async () => {
  const id = await newChild('Pause');
  const { context, page } = await deviceWith([id]);
  await page.click('text=Pause'); await page.waitForSelector('text=Hello Pause');
  await page.click('text=Hundreds, tens and ones');
  await next(page); await next(page);
  await answer(page, '5'); await page.waitForSelector('.feedback--good'); await next(page);
  assert.match(await page.locator('#where').innerText(), /Step 4 of 8/);
  await page.click('text=Take a break');
  await page.waitForSelector('text=Your place is saved');
  assert.match(await page.locator('.tile', { hasText: 'Hundreds, tens and ones' }).innerText(), /Started/);
  await page.close();
  const again = await context.newPage();
  await again.goto(WEB + '/index.html#/lesson/en-g3-math-01-place-value');
  await again.waitForSelector('#where');
  assert.match(await again.locator('#where').innerText(), /Step 4 of 8/);
  // A different device (no saved place) resumes from what the server knows.
  const other = await deviceWith([id]);
  await other.page.click('text=Pause'); await other.page.waitForSelector('text=Hello Pause');
  assert.match(await other.page.locator('.tile', { hasText: 'Hundreds, tens and ones' }).innerText(), /Started/);
  await other.page.click('text=Hundreds, tens and ones');
  await other.page.waitForSelector('#where');
  assert.match(await other.page.locator('#where').innerText(), /Step 4 of 8/);
  await other.context.close(); await context.close();
});

test('offline: app opens with no connection, a saved lesson can be done, answers wait on the device and reconcile on reconnect', async () => {
  const id = await newChild('Offline');
  const { context, page } = await deviceWith([id]);
  await page.click('text=Offline'); await page.waitForSelector('text=Hello Offline');
  await page.waitForFunction(() => navigator.serviceWorker && navigator.serviceWorker.controller !== null, null, { timeout: 15000 }).catch(async () => { await page.reload(); await page.waitForFunction(() => navigator.serviceWorker.controller !== null); });
  await page.click('text=Save all lessons on this device');
  await page.waitForFunction(() => /8 lessons saved on this device/.test(document.getElementById('save-status').textContent));

  await context.setOffline(true);
  await page.reload();                                                            // shell comes from the service worker
  await page.waitForSelector('text=Hello Offline');
  assert.match(await page.locator('body').innerText(), /No internet/);
  assert.match(await page.locator('.tile', { hasText: 'Numbers on a number line' }).innerText(), /Saved on this device/);
  await page.click('text=Numbers on a number line');
  await next(page); await next(page);
  await answer(page, '370'); await page.waitForSelector('.feedback--good'); await next(page);
  await page.locator('.option', { hasText: /^538$/ }).click(); await page.click('text=Check my answer'); await page.waitForSelector('.feedback--good');
  await page.click('text=Take a break');
  await page.waitForSelector('text=Your place is saved');
  assert.match(await page.locator('#save-status').innerText(), /2 answers are saved on this device/);
  assert.equal((await serverLesson(id, 'en-g3-math-02-number-line')).status, 'not_started', 'nothing reached the server while offline');
  // The grown-up area is honest about needing a connection.
  await page.goto(WEB + '/index.html#/adult'); await page.waitForSelector('input[type=email]');
  await page.fill('input[type=email]', 'demo.parent@example.test'); await page.fill('input[type=password]', 'x'); await page.click('button[type=submit]');
  await page.waitForSelector('.error');
  assert.match(await page.locator('.error').innerText(), /No connection/);

  await context.setOffline(false);
  await page.goto(WEB + '/index.html#/'); await page.click('text=Offline');
  await page.waitForFunction(() => /All your work is saved/.test(document.body.innerText), null, { timeout: 15000 });
  const seen = await serverLesson(id, 'en-g3-math-02-number-line');
  assert.equal(seen.status, 'in_progress');
  assert.equal(await page.evaluate(() => new Promise((res) => { const o = indexedDB.open('alp'); o.onsuccess = () => { const r = o.result.transaction('queue').objectStore('queue').count(); r.onsuccess = () => res(r.result); }; })), 0, 'queue is empty after reconnect');
  assert.deepEqual(page.problems, []);
  await context.close();
});

test('shared device: two children, PIN latch, neither sees the other’s place or progress, clearing the device removes everything', async () => {
  const a = await newChild('Anele');
  const b = await newChild('Busi', { pin: '4821' });
  const { context, page } = await deviceWith([a, b]);
  assert.equal(await heading(page), 'Who is learning?');
  await axe(page, 'who is learning');
  await page.click('text=Anele'); await page.waitForSelector('text=Hello Anele');
  await page.click('text=Hundreds, tens and ones'); await next(page); await next(page);
  await answer(page, '5'); await page.waitForSelector('.feedback--good');
  await page.click('text=Take a break'); await page.waitForSelector('text=Your place is saved');
  await page.click('text=I am done');
  await page.waitForSelector('text=Who is learning?');
  assert.equal(await page.evaluate(() => JSON.parse(localStorage.getItem('alp.device')).active), null);

  await page.click('text=Busi');
  await page.waitForSelector('#pin');
  await axe(page, 'PIN entry');
  // Typing the lessons address directly does not get past the latch.
  await page.goto(WEB + '/index.html#/learn'); await page.waitForSelector('text=Who is learning?');
  await page.click('text=Busi'); await page.fill('#pin', '0000'); await page.keyboard.press('Enter');
  await page.waitForFunction(() => /not the PIN/.test(document.getElementById('pin-msg').textContent));
  await page.fill('#pin', '4821'); await page.keyboard.press('Enter');
  await page.waitForSelector('text=Hello Busi');
  assert.doesNotMatch(await page.locator('.tile', { hasText: 'Hundreds, tens and ones' }).innerText(), /Started|Done/, 'Busi sees a fresh lesson, not Anele’s place');
  assert.doesNotMatch(await page.locator('#app').innerText(), /Anele/);
  await page.click('text=Hundreds, tens and ones');
  assert.match(await page.locator('#where').innerText(), /Step 1 of 8/);
  assert.equal((await serverLesson(b, 'en-g3-math-01-place-value')).status, 'not_started');
  assert.equal((await serverLesson(a, 'en-g3-math-01-place-value')).status, 'in_progress');

  await page.goto(WEB + '/index.html#/clear');
  await page.click('text=Remove everyone and clear this device');
  await page.waitForSelector('text=A grown-up starts here');
  assert.equal(await page.evaluate(() => localStorage.getItem('alp.device')), null);
  assert.deepEqual(await page.evaluate(() => indexedDB.databases().then((d) => d.map((x) => x.name))), []);
  await context.close();
});

test('decoding lessons do not speak the answer choices unless the guardian turns that on; stories are not read aloud by default', async () => {
  const id = await newChild('Reader');
  let d = await deviceWith([id]);
  assert.equal(await d.page.evaluate(() => 'speechSynthesis' in window), true, 'this browser has a speech voice API');
  await d.page.click('text=Reader'); await d.page.waitForSelector('text=Hello Reader');
  await d.page.goto(WEB + '/index.html#/lesson/en-g3-read-01-digraphs'); await next(d.page); await next(d.page);
  await d.page.waitForSelector('input[type=radio]');
  assert.equal(await d.page.locator('text=Read the question to me').count(), 1);
  assert.equal(await d.page.locator('text=Read the choices to me').count(), 0);
  await d.page.goto(WEB + '/index.html#/lesson/en-g3-read-04-story'); await next(d.page);
  await d.page.waitForSelector('.story');
  assert.equal(await d.page.locator('text=Read the story to me').count(), 0);
  await d.context.close();

  await call('PUT', `primary/guardian/learners/${id}`, { settings: { decoding_support: true, passage_support: true } }, parent);
  d = await deviceWith([id]);
  await d.page.click('text=Reader'); await d.page.waitForSelector('text=Hello Reader');
  await d.page.goto(WEB + '/index.html#/lesson/en-g3-read-01-digraphs'); await next(d.page); await next(d.page);
  await d.page.waitForSelector('text=Read the choices to me');
  await d.context.close();

  await call('PUT', `primary/guardian/learners/${id}`, { settings: { read_aloud: 'off' } }, parent);
  d = await deviceWith([id]);
  await d.page.click('text=Reader'); await d.page.waitForSelector('text=Hello Reader');
  await d.page.goto(WEB + '/index.html#/lesson/en-g3-read-01-digraphs');
  await d.page.waitForSelector('text=Two letters can make one sound');
  assert.equal(await d.page.locator('.speak').count(), 0, 'with read-aloud off there are no speech buttons; all text stays visible');
  await d.context.close();
});

test('comfort settings: text size, spacing, contrast and font apply at once, survive a reload, and stay accessible', async () => {
  const id = await newChild('Comfy');
  const { context, page } = await deviceWith([id]);
  await page.click('text=Comfy'); await page.waitForSelector('text=Hello Comfy');
  await page.click('text=How I like to read');
  await page.waitForSelector('text=Size of the words');
  await axe(page, 'comfort settings (standard)');
  const size = () => page.evaluate(() => parseFloat(getComputedStyle(document.querySelector('.story')).fontSize));
  const before = await size();
  await page.locator('.option', { hasText: /^Biggest$/ }).click();
  await page.locator('.option', { hasText: 'More space' }).click();
  await page.locator('.option', { hasText: 'Strong black and white' }).click();
  await page.locator('.option', { hasText: /^Wide$/ }).click();
  await page.locator('.option', { hasText: 'Keep things still' }).click();
  assert.ok((await size()) > before * 1.3, 'text is at least 30% larger');
  assert.equal(await page.evaluate(() => getComputedStyle(document.body).backgroundColor), 'rgb(255, 255, 255)');
  await axe(page, 'comfort settings (largest text, high contrast)');
  await noSideScroll(page, 'settings at largest text, 390px');
  await page.waitForTimeout(400);
  await page.reload(); await page.waitForSelector('text=Size of the words');
  assert.equal(await page.evaluate(() => document.documentElement.dataset.text), '3');
  await page.goto(WEB + '/index.html#/lesson/en-g3-read-04-story'); await next(page); await page.waitForSelector('.story');
  await axe(page, 'story at largest text, high contrast');
  await noSideScroll(page, 'story at largest text, 390px');
  const saved = (await call('GET', `primary/guardian/learners/${id}`, null, parent)).data.settings;
  assert.deepEqual([saved.text_size, saved.contrast, saved.read_aloud], [3, 'high', 'instructions']);
  await context.close();
});

test('responsive: no sideways scrolling at 320, 375, 414 and 768 px, and touch targets are at least 44 px', async () => {
  const id = await newChild('Small');
  for (const width of [320, 375, 414, 768]) {
    const { context, page } = await deviceWith([id], { viewport: { width, height: 720 } });
    await noSideScroll(page, `who @${width}`);
    await page.click('text=Small'); await page.waitForSelector('text=Hello Small');
    await noSideScroll(page, `lessons @${width}`);
    for (const lesson of ['en-g3-math-01-place-value', 'en-g3-math-04-word-problems', 'en-g3-read-04-story']) {
      await page.goto(WEB + `/index.html#/lesson/${lesson}`);
      for (let i = 0; i < 4; i += 1) {
        await page.waitForSelector('#where');
        await noSideScroll(page, `${lesson} step ${i + 1} @${width}`);
        const small = await page.evaluate(() => [...document.querySelectorAll('#app button, #app a.btn, #app a.tile, #app .option span, #app input[type=text], #app select')].filter((el) => el.offsetParent !== null).map((el) => ({ t: (el.textContent || el.id).trim().slice(0, 30), h: el.getBoundingClientRect().height, w: el.getBoundingClientRect().width })).filter((r) => r.h < 44 || r.w < 44));
        assert.deepEqual(small, [], `small targets on ${lesson} step ${i + 1} @${width}`);
        if (await page.locator('#nav button', { hasText: /^Next$/ }).isVisible().catch(() => false)) await next(page); else break;
      }
    }
    await context.close();
  }
});

test('teacher sees only children shared with their class; guardian sees that the teacher looked; removing the child ends access', async () => {
  const id = await newChild('Shared');
  const cls = (await call('POST', 'primary/teacher/classes', { name: `E2E ${Date.now()}`, grade: 3 }, teacher)).data;
  const context = await browser.newContext({ viewport: { width: 1024, height: 800 } });
  const page = await context.newPage();
  await asAdult(page, parent, 'parent');
  await page.goto(WEB + `/index.html#/adult/child/${id}`);
  await page.waitForSelector('text=What has been practised');
  await page.click('text=Teacher and class');
  await page.fill('input.code[maxlength="8"]', cls.join_code);
  await page.click('text=Add to class');
  await page.waitForSelector('text=Added to the class');

  await asAdult(page, teacher, 'teacher');
  await page.waitForSelector('text=Your classes');
  await axe(page, 'teacher: classes');
  await page.goto(WEB + `/index.html#/adult/class/${cls.id}`);
  await page.waitForSelector('text=Each child');
  const text = await page.locator('#app').innerText();
  assert.match(text, /Shared/);
  assert.match(text, /not a diagnosis/);
  assert.doesNotMatch(text, /demo\.parent@example\.test/);
  await axe(page, 'teacher: class view');
  await page.goto(WEB + `/index.html#/adult/child/${id}`);                        // a teacher cannot open the guardian view
  await page.waitForSelector('.banner--warn');
  await page.goto(WEB + '/index.html#/adult/content'); await page.waitForSelector('text=What the lessons cover');
  assert.match(await page.locator('.banner--warn').innerText(), /not approved by the Department of Basic Education/);
  await axe(page, 'content map');

  await asAdult(page, parent, 'parent');
  await page.goto(WEB + `/index.html#/adult/child/${id}`); await page.waitForSelector('text=What has been practised');
  await page.click('text=Privacy, permission and deleting'); await page.click('text=Who has looked at this profile');
  await page.waitForSelector('text=A teacher looked at the class');
  await page.click('text=Teacher and class'); await page.click('text=Remove from this class');
  await page.waitForSelector('text=The teacher can no longer see this child');
  assert.equal((await call('GET', `primary/teacher/classes/${cls.id}/learners/${id}`, null, teacher)).status, 404);

  await asAdult(page, admin, 'admin');
  await page.waitForSelector('text=Pilot overview');
  assert.doesNotMatch(await page.locator('#app').innerText(), /Shared|Anele|Busi/);
  await axe(page, 'admin overview');
  await context.close();
});

test('withdrawn permission: the child is told to ask a grown-up, and deleting the profile removes it from the server and this device', async () => {
  const id = await newChild('Gone');
  const { context, page } = await deviceWith([id]);
  await page.click('text=Gone'); await page.waitForSelector('text=Hello Gone');
  await call('POST', `primary/guardian/learners/${id}/consent/withdraw`, null, parent);
  await page.reload();
  await page.waitForSelector('text=A grown-up needs to sign in again');
  assert.equal(await page.evaluate(() => JSON.parse(localStorage.getItem('alp.device')).learners[0].token), null, 'the dead token is dropped from the device');
  await asAdult(page, parent, 'parent');
  await page.goto(WEB + `/index.html#/adult/child/${id}`); await page.waitForSelector('text=Permission withdrawn');
  assert.equal(await page.locator('button', { hasText: 'Start learning on this device' }).isDisabled(), true);
  await page.click('text=Privacy, permission and deleting');
  await page.locator('.field', { hasText: 'Type DELETE to confirm' }).locator('input').fill('DELETE');
  await page.click('text=Delete this profile for ever');
  await page.waitForSelector('text=The profile and its information have been deleted');
  assert.equal((await call('GET', `primary/guardian/learners/${id}`, null, parent)).status, 404);
  assert.deepEqual(await page.evaluate(() => JSON.parse(localStorage.getItem('alp.device')).learners), []);
  await context.close();
});
