// The lesson player: one small step per screen, no timers, any number of pauses.
import { h, show, announce, button } from './ui.js';
import { mark, worthAnotherGo } from './marker.js';
import { idb, placeKey, uuid } from './store.js';
import { queueEvent, flush, loadLesson } from './sync.js';
import { speakButton, stopSpeaking } from './speech.js';
import { visual } from './visuals.js';

const MAX_TRIES = 3;

function isExtra(step) { return step.type === 'question' && step.phase === 'extra'; }

function sequence(lesson, withExtras) {
  return lesson.steps.filter((s) => withExtras || !isExtra(s));
}

async function savePlace(place) {
  try { await idb.put('place', place); } catch { /* storage full: the lesson still works for this sitting */ }
}

async function setLocalStatus(learnerId, lessonId, status, answered) {
  try {
    const cat = await idb.get('catalog', learnerId);
    if (!cat) return;
    const progress = (cat.progress || []).filter((p) => p.lesson_id !== lessonId);
    progress.push({ lesson_id: lessonId, status, answered_items: answered });
    await idb.put('catalog', { ...cat, progress });
  } catch { /* ignore */ }
}

export async function playLesson(learner, meta, serverProgress, go) {
  let lesson;
  try {
    lesson = await loadLesson(learner.id, meta.id, meta.version);
  } catch (err) {
    show(h('div', { class: 'wrap stack' }, h('h1', null, 'This lesson is not on this device yet'), h('p', { class: 'lede' }, err.message),
      button('Back to my lessons', () => go('#/learn'), { class: 'btn--main' })));
    return;
  }

  const key = placeKey(learner.id, lesson.id);
  let place = await idb.get('place', key).catch(() => null);
  if (!place || place.version !== lesson.version) {
    place = { key, learnerId: learner.id, lessonId: lesson.id, version: lesson.version, index: 0, answers: {}, first: {}, extras: false };
    // Started on another device: skip ahead to the first question not answered yet.
    const done = new Set((serverProgress && serverProgress.answered_items) || []);
    if (done.size > 0) {
      const steps = sequence(lesson, false);
      const next = steps.findIndex((s) => s.type === 'question' && !done.has(s.id));
      place.index = next === -1 ? steps.length : next;
      steps.forEach((s) => { if (done.has(s.id)) place.answers[s.id] = { attempts: 1, hints: 0, done: true }; });
    }
  }

  const s = learner.settings || {};
  const readInstr = s.read_aloud === 'instructions';
  const readTargets = readInstr && (!lesson.accessibility.decoding_objective || s.decoding_support === true);
  const readPassage = readInstr && s.passage_support === true;
  const passage = lesson.steps.find((st) => st.type === 'passage');

  const leave = async (hash, note) => { stopSpeaking(); await savePlace(place); go(hash, note); };

  function frame(steps, body, nav) {
    const total = steps.length;
    const at = Math.min(place.index + 1, total);
    return h('div', { class: 'wrap stack' },
      h('div', { class: 'row row--end' },
        h('p', { class: 'step__where', id: 'where' }, `${lesson.title}. Step ${at} of ${total}.`),
        button('Take a break', () => leave('#/learn', 'Your place is saved. You can carry on any time.'))),
      h('svg', { class: 'meter-svg', viewBox: '0 0 100 4', preserveAspectRatio: 'none', role: 'img', 'aria-label': `Step ${at} of ${total}` },
        h('rect', { x: 0, y: 0, width: 100, height: 4, class: 'm-bg' }), h('rect', { x: 0, y: 0, width: Math.round((at / total) * 100), height: 4, class: 'm-fill' })),
      body, h('div', { class: 'row', id: 'nav' }, nav));
  }

  async function advance(delta) {
    stopSpeaking();
    place.index = Math.max(0, place.index + delta);
    await savePlace(place);
    render();
  }

  function backButton() {
    return place.index > 0 ? button('Back', () => advance(-1)) : null;
  }

  function renderInfo(steps, step) {
    let body; let speech;
    if (step.type === 'teach') {
      speech = [step.heading, ...step.text].join(' ');
      body = [h('h1', null, step.heading), h('div', { class: 'say measure' }, step.text.map((t) => h('p', null, t))),
        step.examples && step.examples.length ? h('ul', { class: 'examples' }, step.examples.map((e) => h('li', null, e))) : null,
        visual(step.visual), speakButton(speech, readInstr)];
    } else if (step.type === 'example') {
      speech = [step.heading, ...step.lines].join(' ');
      body = [h('h1', null, step.heading), visual(step.visual), h('ol', { class: 'steps-list measure' }, step.lines.map((l) => h('li', null, l))), speakButton(speech, readInstr)];
    } else {
      speech = [step.title, ...step.paragraphs].join(' ');
      body = [h('h1', null, step.title), h('p', { class: 'note' }, 'Read the story. Take as long as you like.'),
        h('div', { class: 'story' }, step.paragraphs.map((p) => h('p', null, p))), speakButton(speech, readPassage, 'Read the story to me')];
    }
    show(frame(steps, body, [backButton(), button('Next', () => advance(1), { class: 'btn--main btn--big' })]));
  }

  function renderQuestion(steps, step) {
    const item = step.item;
    const state = place.answers[step.id] || (place.answers[step.id] = { attempts: 0, hints: 0, done: false });
    const feedback = h('div', { id: 'feedback', role: 'status' });
    const hintBox = h('div', { id: 'hints', class: 'stack' });
    const navBox = [];
    let read = () => null;
    let lock = () => {};
    let input;

    if (item.kind === 'choice') {
      const name = `q-${step.id}`;
      const radios = item.options.map((opt, i) => h('input', { type: 'radio', name, value: opt, id: `${name}-${i}` }));
      input = h('fieldset', null, h('legend', { class: 'sr' }, 'Choose one answer'),
        h('div', { class: `options ${item.options.every((o) => o.length < 8) ? 'options--row' : ''}` }, item.options.map((opt, i) => h('label', { class: 'option', for: `${name}-${i}` }, radios[i], h('span', null, opt)))));
      read = () => { const c = radios.find((r) => r.checked); return c ? c.value : null; };
      lock = () => radios.forEach((r) => { r.disabled = true; });
    } else if (item.kind === 'build') {
      const chosen = [];
      const answerTray = h('div', { class: 'tray tray--answer', id: 'built', 'aria-live': 'polite' });
      const pool = h('div', { class: 'tray' });
      const poolButtons = item.tiles.map((tile, i) => h('button', { type: 'button', class: 'chip', onclick: () => { chosen.push(i); paint(); } }, tile));
      const paint = () => {
        answerTray.replaceChildren(...(chosen.length === 0 ? [h('span', { class: 'tray__empty' }, 'Your answer will show here.')]
          : chosen.map((i, pos) => h('button', { type: 'button', class: 'chip', 'aria-label': `${item.tiles[i]}. Take away.`, onclick: () => { chosen.splice(pos, 1); paint(); } }, item.tiles[i]))));
        poolButtons.forEach((b, i) => { b.disabled = chosen.includes(i) || state.done; });
      };
      pool.append(...poolButtons);
      paint();
      input = h('div', { class: 'stack' }, h('p', { class: 'note', id: 'build-help' }, 'Tap the pieces in order. Tap a piece in your answer to take it away.'), pool, h('p', { class: 'note' }, 'Your answer:'), answerTray);
      read = () => (chosen.length === 0 ? null : chosen.map((i) => item.tiles[i]));
      lock = () => { state.done = true; paint(); answerTray.querySelectorAll('button').forEach((b) => { b.disabled = true; }); };
    } else if (item.kind === 'equation') {
      const a = h('input', { type: 'text', inputmode: 'numeric', class: 'num', autocomplete: 'off', id: 'eq-a', 'aria-label': 'First number' });
      const b = h('input', { type: 'text', inputmode: 'numeric', class: 'num', autocomplete: 'off', id: 'eq-b', 'aria-label': 'Second number' });
      const op = h('select', { id: 'eq-op', 'aria-label': 'Add, take away or times' }, h('option', { value: '' }, '?'), h('option', { value: '+' }, '+ add'), h('option', { value: '-' }, '− take away'), h('option', { value: 'x' }, '× times'));
      input = h('div', { class: 'sum' }, a, op, b);
      read = () => (a.value.trim() === '' || b.value.trim() === '' || op.value === '' ? null : { a: a.value, op: op.value, b: b.value });
      lock = () => { a.disabled = b.disabled = op.disabled = true; };
    } else {
      const numeric = item.kind === 'number';
      const box = h('input', { type: 'text', inputmode: numeric ? 'numeric' : 'text', class: numeric ? 'num' : '', autocomplete: 'off', autocapitalize: 'off', spellcheck: 'false', id: 'answer', 'aria-label': numeric ? 'Your answer, a number' : 'Your answer' });
      input = h('div', null, box);
      read = () => (box.value.trim() === '' ? null : box.value);
      lock = () => { box.disabled = true; };
    }

    const showHint = (auto) => {
      const text = item.hints[state.hints];
      if (!text) return false;
      state.hints += 1;
      hintBox.append(h('div', { class: 'banner banner--info' }, h('strong', null, `Clue ${state.hints}: `), text, ' ', speakButton(text, readInstr, 'Read the clue')));
      if (!auto) announce(`Clue ${state.hints}. ${text}`);
      hintButton.hidden = state.hints >= item.hints.length;
      return true;
    };
    const hintButton = button('Give me a clue', () => { showHint(false); savePlace(place); });
    const checkButton = button('Check my answer', () => check(), { class: 'btn--main btn--big' });

    const finish = (cls, title, text) => {
      state.done = true;
      lock();
      hintButton.hidden = true;
      checkButton.hidden = true;
      const next = button(place.index + 1 >= steps.length ? 'Finish' : 'Next', () => advance(1), { class: 'btn--main btn--big' });
      feedback.replaceChildren(h('div', { class: `feedback ${cls}` }, h('strong', null, title), h('p', null, text)));
      document.getElementById('nav').append(next);
      announce(`${title} ${text}`);
      next.focus();
    };

    let checking = false;
    async function check() {
      // A double tap must not count as two tries.
      if (checking || state.done) return;
      checking = true;
      try { await checkOnce(); } finally { checking = false; }
    }
    async function checkOnce() {
      const response = read();
      if (response === null) {
        feedback.replaceChildren(h('div', { class: 'feedback' }, h('p', null, item.kind === 'choice' ? 'Choose an answer first.' : item.kind === 'build' ? 'Tap the pieces to build your answer first.' : 'Type your answer first.')));
        announce('Give an answer first.');
        return;
      }
      state.attempts += 1;
      const correct = mark(item, response);
      if (state.attempts === 1 && step.phase !== 'guided') place.first[step.id] = correct;
      await queueEvent(learner.id, { id: uuid(), kind: 'answer', lesson_id: lesson.id, item_id: step.id, response, attempt_no: state.attempts, hints_used: state.hints, at: new Date().toISOString() });
      await setLocalStatus(learner.id, lesson.id, 'in_progress', Object.keys(place.answers));
      if (correct) {
        finish('feedback--good', state.attempts === 1 ? 'Yes, that is right.' : 'Yes, you got it.', item.feedback.correct);
      } else if (state.attempts >= MAX_TRIES) {
        finish('feedback--try', 'Let us look at it together.', item.feedback.reveal);
      } else {
        const more = showHint(true);
        feedback.replaceChildren(h('div', { class: 'feedback feedback--try' }, h('strong', null, 'Not yet.'), h('p', null, more ? 'Read the new clue and have another go.' : 'Have another go.')));
        announce(more ? `Not yet. Here is a clue. ${item.hints[state.hints - 1]}` : 'Not yet. Have another go.');
      }
      await savePlace(place);
      flush(learner.id);
    }

    const context = item.context ? h('div', { class: 'story' }, h('p', null, item.context)) : null;
    const again = item.passage && passage ? h('details', null, h('summary', null, 'Look at the story again'), passage.paragraphs.map((p) => h('p', null, p))) : null;
    const spoken = [item.context, item.prompt].filter(Boolean).join(' ');
    const choices = item.options || item.tiles;
    const body = [
      h('h1', { class: 'prompt' }, item.prompt), context, again, visual(item.visual),
      h('div', { class: 'row' }, speakButton(spoken, readInstr, 'Read the question to me'), choices ? speakButton(choices.join('. '), readTargets, 'Read the choices to me') : null),
      input, hintBox, feedback,
    ];
    show(frame(steps, body, [backButton(), hintButton, checkButton]));

    if (state.done) {
      // Coming back to a question already finished: do not ask again, just let them move on.
      lock(); hintButton.hidden = true; checkButton.hidden = true;
      feedback.replaceChildren(h('div', { class: 'feedback' }, h('p', null, 'You have done this one.')));
      document.getElementById('nav').append(button('Next', () => advance(1), { class: 'btn--main btn--big' }));
    } else {
      for (let i = 0, n = state.hints; i < n; i += 1) { state.hints = i; showHint(true); }
    }
  }

  function renderEnd(steps) {
    const extras = lesson.steps.filter(isExtra);
    const tricky = worthAnotherGo(place.first);
    const finishLesson = async () => {
      await queueEvent(learner.id, { id: uuid(), kind: 'lesson_complete', lesson_id: lesson.id, at: new Date().toISOString() });
      await setLocalStatus(learner.id, lesson.id, tricky ? 'more_practice' : 'completed', []);
      await idb.del('place', key).catch(() => {});
      flush(learner.id);
      go('#/learn', tricky ? `You finished "${lesson.title}". It will be there to practise again.` : `You finished "${lesson.title}".`);
    };
    const moreButton = button(tricky ? 'Do a few more' : 'I want a few more', async () => { place.extras = true; await savePlace(place); render(); }, { class: tricky ? 'btn--main btn--big' : '' });
    const doneButton = button(tricky && !place.extras && extras.length ? 'Finish for now' : 'Finish', finishLesson, { class: tricky && !place.extras && extras.length ? '' : 'btn--main btn--big' });
    const offerMore = !place.extras && extras.length > 0;
    const message = tricky
      ? 'Some of these were tricky. That happens to everyone when something is new. A little more practice helps it stick.'
      : 'You worked through the whole lesson.';
    document.title = 'Lesson done - Archie Learn Primary';
    show(h('div', { class: 'wrap stack' }, h('h1', null, 'You reached the end'), h('p', { class: 'lede measure' }, message),
      h('p', { class: 'measure' }, lesson.learner_goal), h('div', { class: 'row' }, offerMore ? moreButton : null, doneButton)));
  }

  function render() {
    const steps = sequence(lesson, place.extras);
    if (place.index >= steps.length) { renderEnd(steps); return; }
    const step = steps[place.index];
    document.title = `${lesson.title} - Archie Learn Primary`;
    if (step.type === 'question') renderQuestion(steps, step); else renderInfo(steps, step);
  }

  await savePlace(place);
  render();
}
