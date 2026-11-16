// Child-facing screens: who is learning, my lessons, how I like to read.
import { h, show, page, button, link, announce, busy } from './ui.js';
import { api } from './api.js';
import { device, idb, pinMatches, forgetEverything, placeKey } from './store.js';
import { loadCatalog, flush, waitingCount, downloadAll, savedLessonIds } from './sync.js';
import { avatar } from './visuals.js';
import { canSpeak, speak } from './speech.js';
import { playLesson } from './lesson.js';

const SUBJECT = { reading: 'Reading', maths: 'Maths' };
const STATUS = {
  not_started: { text: 'New', cls: '' },
  in_progress: { text: 'Started', cls: '' },
  completed: { text: 'Done', cls: 'tag--done' },
  more_practice: { text: 'Practise again', cls: 'tag--again' },
};

export function applySettings(settings) {
  const root = document.documentElement;
  const s = settings || {};
  root.dataset.text = String(s.text_size || 1);
  root.dataset.spacing = s.spacing || 'normal';
  root.dataset.contrast = s.contrast || 'standard';
  root.dataset.font = s.font || 'standard';
  root.dataset.motion = s.reduce_motion ? 'reduce' : 'ok';
  root.dataset.calm = s.calm ? 'true' : 'false';
}

// ── Who is learning? (shared device) ─────────────────────────────────────────
export function whoScreen(go, note) {
  const d = device.get();
  applySettings(null);
  if (d.learners.length === 0) {
    show(page('Archie Learn Primary',
      h('p', { class: 'lede measure' }, 'Reading and maths practice for primary school. This is a Grade 3 pilot.'),
      h('div', { class: 'card stack measure' }, h('h2', null, 'A grown-up starts here'),
        h('p', null, 'A parent or guardian signs in, sets up a child, and then hands this device over.'),
        link('I am a grown-up', '#/adult', 'btn btn--main btn--big'))));
    return;
  }
  const list = h('ul', { class: 'list' }, d.learners.map((l) => h('li', null,
    h('button', { type: 'button', class: 'tile', onclick: () => choose(l, go) },
      h('span', { class: 'row' }, avatar(l.avatar), h('span', { class: 'tile__title' }, l.display_name)),
      h('span', { class: 'tile__state' }, l.pin ? h('span', { class: 'tag' }, 'Has a PIN') : null),
      h('span', { class: 'tile__sub' }, `Grade ${l.grade}${l.token ? '' : '. A grown-up needs to sign in again.'}`)))));
  show(page('Who is learning?', note ? h('p', { class: 'banner banner--info' }, note) : null, list,
    h('div', { class: 'row' }, link('Grown-ups', '#/adult'), link('Remove everyone from this device', '#/clear', 'btn btn--quiet'))));
}

function choose(learner, go) {
  if (!learner.pin) { device.setActive(learner.id); go('#/learn'); return; }
  const input = h('input', { type: 'password', inputmode: 'numeric', maxlength: 4, autocomplete: 'off', id: 'pin', class: 'num', 'aria-describedby': 'pin-msg' });
  const msg = h('p', { id: 'pin-msg', role: 'status' });
  const form = h('form', { class: 'stack', onsubmit: async (e) => {
    e.preventDefault();
    if (await pinMatches(input.value, learner.pin)) { device.setActive(learner.id); go('#/learn'); return; }
    input.value = '';
    msg.textContent = 'That is not the PIN. Try again, or ask a grown-up.';
    input.focus();
  } }, h('label', { for: 'pin' }, `${learner.display_name}, type your 4 numbers`), input, msg,
  h('div', { class: 'row' }, button('Go', null, { type: 'submit', class: 'btn--main btn--big' }), button('Back', () => go('#/'))));
  show(page(`Hello ${learner.display_name}`, form));
  input.focus();
}

// ── My lessons ───────────────────────────────────────────────────────────────
export async function homeScreen(go, note) {
  const learner = device.active();
  if (!learner) { go('#/'); return; }
  applySettings(learner.settings);
  await flush(learner.id);
  const { catalog, fresh, reason } = await loadCatalog(learner.id);
  const waiting = await waitingCount(learner.id);
  const saved = await savedLessonIds();
  const current = device.learner(learner.id) || learner;

  const blocks = [];
  if (note) blocks.push(h('p', { class: 'banner banner--info', role: 'status' }, note));
  if (reason === 'consent') blocks.push(h('p', { class: 'banner banner--warn' }, 'A grown-up needs to give permission again before you can carry on. Please ask them.'));
  else if (!current.token) blocks.push(h('p', { class: 'banner' }, 'A grown-up needs to sign in again on this device. You can still do lessons saved here.'));
  else if (reason === 'offline') blocks.push(h('p', { class: 'banner' }, 'No internet right now. You can do the lessons saved on this device.'));

  if (!catalog) {
    blocks.push(h('p', { class: 'lede' }, 'Your lessons could not be loaded yet. Connect to the internet once and open this page again.'));
  } else if (catalog.content_status === 'none') {
    blocks.push(h('div', { class: 'card' }, h('h2', null, `No lessons for Grade ${learner.grade} yet`), h('p', null, 'This pilot only has Grade 3 lessons. More grades are not written yet.')));
  } else if (catalog.content_status === 'unreviewed') {
    blocks.push(h('div', { class: 'card' }, h('h2', null, 'Lessons are still being checked'), h('p', null, 'A teacher has not checked these lessons yet, so they are not shown.')));
  } else {
    const progress = new Map((catalog.progress || []).map((p) => [p.lesson_id, p]));
    if (catalog.lessons.some((l) => !l.reviewed)) blocks.push(h('p', { class: 'note calm-hide' }, 'For grown-ups: these are draft pilot lessons that a teacher has not checked yet.'));
    for (const subject of ['reading', 'maths']) {
      const lessons = catalog.lessons.filter((l) => l.subject === subject).sort((a, b) => a.order - b.order);
      if (lessons.length === 0) continue;
      blocks.push(h('h2', null, SUBJECT[subject]), h('ul', { class: 'list' }, await Promise.all(lessons.map(async (l) => {
        const p = progress.get(l.id) || { status: 'not_started' };
        const place = await idb.get('place', placeKey(learner.id, l.id)).catch(() => null);
        const st = STATUS[place && p.status !== 'more_practice' ? 'in_progress' : p.status] || STATUS.not_started;
        const offline = saved.get(l.id) === l.version;
        return h('li', null, h('a', { class: 'tile', href: `#/lesson/${l.id}` },
          h('span', { class: 'tile__title' }, l.title),
          h('span', { class: 'tile__state' }, h('span', { class: `tag ${st.cls}` }, st.text)),
          h('span', { class: 'tile__sub' }, `${l.learner_goal} About ${l.estimated_minutes} minutes.${offline ? ' Saved on this device.' : ''}`)));
      }))));
    }
  }

  const status = h('p', { class: 'note', id: 'save-status', role: 'status' }, waiting > 0
    ? `${waiting} answer${waiting === 1 ? ' is' : 's are'} saved on this device and will be sent when there is internet.`
    : fresh ? 'All your work is saved.' : '');
  const err = h('div');
  const offlineBtn = catalog && catalog.lessons && catalog.lessons.length ? button('Save all lessons on this device', (e) => busy(e.currentTarget, async () => {
    const r = await downloadAll(learner.id, catalog.lessons);
    const text = `${r.saved} lesson${r.saved === 1 ? '' : 's'} saved on this device (about ${Math.max(1, Math.round(r.bytes / 1024))} KB).${r.failed ? ` ${r.failed} could not be saved; try again with internet.` : ''}`;
    status.textContent = text; announce(text);
  }, err)) : null;

  document.title = 'My lessons - Archie Learn Primary';
  show(h('div', { class: 'wrap stack' },
    h('div', { class: 'row' }, avatar(current.avatar, 'avatar avatar--big'), h('h1', null, `Hello ${current.display_name}`)),
    blocks, status, err,
    h('div', { class: 'row calm-hide' }, offlineBtn, waiting > 0 ? button('Send my work now', async () => { await flush(learner.id); homeScreen(go); }) : null)));
}

export async function lessonScreen(lessonId, go) {
  const learner = device.active();
  if (!learner) { go('#/'); return; }
  applySettings(learner.settings);
  const { catalog } = await loadCatalog(learner.id);
  const meta = catalog && catalog.lessons ? catalog.lessons.find((l) => l.id === lessonId) : null;
  if (!meta) { go('#/learn', 'That lesson is not available.'); return; }
  const progress = (catalog.progress || []).find((p) => p.lesson_id === lessonId);
  await playLesson(device.learner(learner.id), meta, progress, go);
}

// ── How I like to read (comfort settings the child controls) ────────────────
const CHOICES = [
  ['text_size', 'Size of the words', [[1, 'Normal'], [2, 'Bigger'], [3, 'Biggest']]],
  ['spacing', 'Space between lines and letters', [['normal', 'Normal'], ['wide', 'More space']]],
  ['font', 'Shape of the letters', [['standard', 'Plain'], ['serif', 'With little feet'], ['wide', 'Wide']]],
  ['contrast', 'Colours', [['standard', 'Soft'], ['high', 'Strong black and white']]],
  ['calm', 'Things on the screen', [[false, 'Show everything'], [true, 'Show less']]],
  ['reduce_motion', 'Movement', [[false, 'Normal'], [true, 'Keep things still']]],
];

export function settingsScreen(go) {
  const learner = device.active();
  if (!learner) { go('#/'); return; }
  applySettings(learner.settings);
  const status = h('p', { class: 'note', role: 'status' });
  const change = async (key, value) => {
    const settings = { ...device.learner(learner.id).settings, [key]: value };
    device.patch(learner.id, { settings });
    applySettings(settings);
    status.textContent = 'Changed.';
    const entry = device.learner(learner.id);
    if (!entry.token) return;
    try { await api('PUT', 'primary/learner/settings', { body: { settings: { [key]: value } }, token: entry.token }); } catch { /* kept on this device; sent next time it is changed online */ }
  };
  const groups = CHOICES.map(([key, label, options]) => h('fieldset', null, h('legend', null, label),
    h('div', { class: 'options options--row' }, options.map(([value, text], i) => {
      const id = `s-${key}-${i}`;
      const input = h('input', { type: 'radio', name: key, id, checked: (learner.settings[key] ?? options[0][0]) === value, onchange: () => change(key, value) });
      return h('label', { class: 'option', for: id }, input, h('span', null, text));
    }))));
  show(page('How I like to read', h('p', { class: 'lede measure' }, 'Choose what feels good for you. You can change it any time.'),
    h('p', { class: 'story' }, 'Sipho looked behind the rocks. He looked under the thorn tree.'),
    groups, status,
    canSpeak() ? button('Hear the voice', () => speak('Hello. I can read the instructions to you.')) : h('p', { class: 'note' }, 'This device cannot read aloud. All the words are on the screen.'),
    h('div', { class: 'row' }, link('Back to my lessons', '#/learn', 'btn btn--main'))));
}

// ── Leaving ──────────────────────────────────────────────────────────────────
export function switchLearner(go) {
  device.setActive(null);
  applySettings(null);
  go('#/');
}

export async function signOutDevice(go) {
  const d = device.get();
  let waiting = 0;
  for (const l of d.learners) { await flush(l.id); waiting += await waitingCount(l.id); }
  const err = h('div');
  const wipe = async () => {
    for (const l of device.get().learners) {
      if (l.token) { try { await api('POST', 'primary/learner/signout', { token: l.token }); } catch { /* server session expires on its own; guardian can also end it */ } }
    }
    await forgetEverything();
    go('#/', 'This device has been cleared.');
  };
  show(page('Remove everyone from this device',
    h('p', { class: 'lede measure' }, 'This signs out every child on this device and deletes the lessons and answers saved here. Work already sent to the server stays in the account.'),
    waiting > 0 ? h('p', { class: 'banner banner--warn' }, `${waiting} answer${waiting === 1 ? ' has' : 's have'} not been sent yet and will be lost. Connect to the internet first if you want to keep them.`) : null,
    err, h('div', { class: 'row' }, button('Remove everyone and clear this device', (e) => busy(e.currentTarget, wipe, err), { class: 'btn--danger' }), link('Cancel', '#/'))));
}
