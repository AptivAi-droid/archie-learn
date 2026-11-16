// Adult area: guardians manage child profiles; teachers see their classes; admins see the pilot overview.
import { h, show, page, button, link, busy, field, checkbox, formatDate, announce } from './ui.js';
import { api } from './api.js';
import { adult, device, forgetLearner } from './store.js';
import { avatar, AVATAR_NAMES } from './visuals.js';
import { applySettings } from './learner.js';

const LESSON_STATE = {
  not_started: 'Not started',
  in_progress: 'Started, not finished',
  completed: 'Finished',
  more_practice: 'Finished. More practice may help with this skill.',
};
const ACTIONS = {
  'profile.create': 'created the profile', 'profile.update': 'changed the profile', 'profile.delete': 'deleted the profile',
  'consent.grant': 'gave permission', 'consent.withdraw': 'withdrew permission', 'session.start': 'handed a device to the child',
  'session.revoke_all': 'signed the child out of all devices', 'activity.view': 'looked at the activity', 'data.export': 'downloaded the information',
  'class.join': 'added the child to a class', 'class.leave': 'removed the child from a class', 'class.view': 'looked at the class',
  'learner.view': 'looked at the child’s practice', 'class.remove': 'removed the child from the class', 'admin.overview': 'opened the admin overview',
};
const who = (r) => (r.you ? 'You' : r.role === 'teacher' ? 'A teacher' : r.role === 'admin' ? 'An administrator' : 'A guardian');

function call(method, path, body) {
  const session = adult.get();
  return api(method, path, { body, token: session && session.token }).catch((err) => {
    if (err.status === 401) { adult.clear(); window.location.hash = '#/adult'; }
    throw err;
  });
}

function limits() {
  return h('p', { class: 'note measure' }, 'Archie Learn Primary is extra practice. It does not replace a teacher or a professional assessment, and it cannot tell whether a child has a learning difficulty.');
}

// ── Sign in / ask for an account ─────────────────────────────────────────────
export function adultScreen(go, note) {
  applySettings(null);
  const session = adult.get();
  if (!session) { loginScreen(go, note); return; }
  if (session.role === 'parent') guardianHome(go, note);
  else if (session.role === 'teacher') teacherHome(go, note);
  else if (session.role === 'admin') adminHome(go);
  else { adult.clear(); loginScreen(go, 'This account is for older learners. Primary profiles are managed by a parent or guardian.'); }
}

function loginScreen(go, note) {
  const email = h('input', { type: 'email', autocomplete: 'username', required: true });
  const password = h('input', { type: 'password', autocomplete: 'current-password', required: true });
  const err = h('div');
  const submit = button('Sign in', null, { type: 'submit', class: 'btn--main btn--big' });
  const form = h('form', { class: 'measure', novalidate: true, onsubmit: (e) => {
    e.preventDefault();
    busy(submit, async () => {
      const data = await api('POST', 'auth/login', { body: { email: email.value.trim(), password: password.value } });
      adult.set({ token: data.token, role: data.profile.role, first_name: data.profile.first_name });
      go('#/adult');
    }, err);
  } }, field('Email address', email), field('Password', password), err, h('div', { class: 'row' }, submit, link('Back', '#/')));
  show(page('Grown-ups: sign in', note ? h('p', { class: 'banner banner--info' }, note) : null,
    h('p', { class: 'lede measure' }, 'For parents, guardians and teachers. Children do not have passwords.'), form,
    h('div', { class: 'card measure' }, h('h2', null, 'No account yet?'), h('p', null, 'Adult accounts are checked by a person before they are switched on.'), link('Ask for an account', '#/adult/apply')), limits()));
}

export function applyScreen(go) {
  const role = h('select', null, h('option', { value: 'parent' }, 'Parent or guardian'), h('option', { value: 'teacher' }, 'Teacher'));
  const first = h('input', { type: 'text', autocomplete: 'given-name', required: true, maxlength: 60 });
  const email = h('input', { type: 'email', autocomplete: 'email', required: true });
  const password = h('input', { type: 'password', autocomplete: 'new-password', required: true, minlength: 8 });
  const dob = h('input', { type: 'date', required: true });
  const about = h('input', { type: 'text', maxlength: 200, required: true });
  const err = h('div');
  const submit = button('Send my request', null, { type: 'submit', class: 'btn--main' });
  const form = h('form', { class: 'measure', novalidate: true, onsubmit: (e) => {
    e.preventDefault();
    busy(submit, async () => {
      const result = await api('POST', 'applications', { body: { email: email.value.trim(), password: password.value, role: role.value, dob: dob.value,
        application_data: { product: 'Archie Learn Primary', first_name: first.value.trim(), about: about.value.trim() } } });
      show(page('Request received', h('p', { class: 'lede measure' }, result.message), link('Back to sign in', '#/adult', 'btn btn--main')));
    }, err);
  } },
  field('I am a', role), field('First name', first), field('Email address', email), field('Choose a password', password, 'At least 8 characters.'),
  field('Your date of birth', dob, 'Adult accounts are for people 18 and older.'),
  field('Your link to the child or school', about, 'For example: "Mother of a Grade 3 learner" or "Grade 3 teacher at a primary school". Do not include the child’s full name.'),
  h('p', { class: 'note' }, 'Your request is read by an administrator. The existing Archie Learn service may also use an automated check on this form as a recommendation to that person; the person makes the decision.'),
  err, h('div', { class: 'row' }, submit, link('Back', '#/adult')));
  show(page('Ask for an adult account', form));
}

export async function adultSignOut(go) {
  try { await call('POST', 'auth/logout'); } catch { /* token is dropped locally either way */ }
  adult.clear();
  go('#/', 'You are signed out of the grown-up area.');
}

// ── Guardian ─────────────────────────────────────────────────────────────────
async function guardianHome(go, note) {
  let learners;
  try { learners = await call('GET', 'primary/guardian/learners'); } catch (err) { return failed('Your children', err); }
  const list = learners.length === 0 ? h('p', { class: 'lede' }, 'No child profiles yet.') : h('ul', { class: 'list' }, learners.map((l) => h('li', null,
    h('a', { class: 'tile', href: `#/adult/child/${l.id}` },
      h('span', { class: 'row' }, avatar(l.avatar), h('span', { class: 'tile__title' }, l.display_name)),
      h('span', { class: 'tile__state' }, consentTag(l.consent.state)),
      h('span', { class: 'tile__sub' }, `Grade ${l.grade}.${l.has_content ? '' : ' No lessons for this grade yet.'}`)))));
  show(page('Your children', note ? h('p', { class: 'banner banner--info', role: 'status' }, note) : null, list,
    h('div', { class: 'row' }, link('Add a child', '#/adult/add', 'btn btn--main'), link('What the lessons cover', '#/adult/content')), limits()));
}

function consentTag(state) {
  return state === 'active' ? h('span', { class: 'tag tag--done' }, 'Permission given')
    : h('span', { class: 'tag tag--warn' }, state === 'needs_renewal' ? 'Permission needs renewing' : 'Permission withdrawn');
}

function consentBlock(notice) {
  const authority = checkbox(notice.authority_statement, { required: true });
  const accept = checkbox('I have read this notice and give permission for the purposes listed above.', { required: true });
  const node = h('div', { class: 'card stack' }, h('h2', null, notice.title),
    notice.status === 'draft' ? h('p', { class: 'banner banner--warn' }, 'Draft wording. This notice has not been reviewed by a lawyer and must not be used with real families yet.') : null,
    h('p', null, notice.intro), h('h3', null, 'What your permission covers'), h('ul', null, notice.purposes.map((p) => h('li', null, p.text))),
    h('h3', null, 'What is stored'), h('ul', null, notice.what_we_store.map((t) => h('li', null, t))),
    h('h3', null, 'What is not stored'), h('ul', null, notice.what_we_do_not_store.map((t) => h('li', null, t))),
    h('h3', null, 'Your choices'), h('ul', null, notice.your_choices.map((t) => h('li', null, t))),
    h('p', null, notice.limits), h('p', { class: 'note' }, `Notice version ${notice.version}.`), authority.node, accept.node);
  return { node, value: () => ({ version: notice.version, authority_confirmed: authority.input.checked, accepted: accept.input.checked }) };
}

export async function addChildScreen(go) {
  let notice;
  try { notice = await call('GET', 'primary/guardian/consent-notice'); } catch (err) { return failed('Add a child', err); }
  const name = h('input', { type: 'text', maxlength: 30, required: true, autocomplete: 'off' });
  const grade = h('select', null, [1, 2, 3, 4, 5, 6, 7].map((g) => h('option', { value: g, selected: g === 3 }, `Grade ${g}${g === 3 ? '' : ' (no lessons yet)'}`)));
  const pic = h('select', null, AVATAR_NAMES.map((a) => h('option', { value: a }, a[0].toUpperCase() + a.slice(1))));
  const pin = h('input', { type: 'text', inputmode: 'numeric', maxlength: 4, autocomplete: 'off', class: 'num' });
  const consent = consentBlock(notice);
  const err = h('div');
  const submit = button('Create the profile', null, { type: 'submit', class: 'btn--main btn--big' });
  const form = h('form', { class: 'stack measure', novalidate: true, onsubmit: (e) => {
    e.preventDefault();
    busy(submit, async () => {
      const created = await call('POST', 'primary/guardian/learners', { display_name: name.value, grade: Number(grade.value), avatar: pic.value, pin: pin.value || undefined, consent: consent.value() });
      go(`#/adult/child/${created.id}`, 'Profile created.');
    }, err);
  } },
  field('First name or nickname', name, 'Letters only. Please do not use a surname or full name.'),
  field('Grade', grade, 'This pilot only has lessons for Grade 3.'),
  field('Picture', pic, 'A simple drawing. No photos are used.'),
  field('PIN (optional)', pin, '4 numbers. Stops a brother or sister opening this profile by mistake on a shared device. It is not strong security.'),
  consent.node, err, h('div', { class: 'row' }, submit, link('Cancel', '#/adult')));
  show(page('Add a child', form));
}

function lessonRows(lessons, withTips) {
  return h('ul', { class: 'list' }, lessons.map((l) => h('li', { class: 'card' },
    h('h3', null, l.title), h('p', null, h('strong', null, 'Practises: '), l.objective),
    h('p', null, h('span', { class: `tag ${l.status === 'more_practice' ? 'tag--again' : l.status === 'completed' ? 'tag--done' : ''}` }, LESSON_STATE[l.status])),
    l.first_try_total > 0 ? h('p', null, `Right on the first try: ${l.first_try_correct} of ${l.first_try_total} practice questions. Clues opened: ${l.hints_opened}.`) : null,
    l.completed_at ? h('p', { class: 'note' }, `Last finished: ${formatDate(l.completed_at)}.`) : null,
    l.review_status !== 'approved' ? h('p', { class: 'note' }, 'Draft lesson: not yet checked by an educator.') : null,
    withTips ? h('details', { open: l.status === 'more_practice' }, h('summary', null, 'Ways you can help'), h('ul', null, l.adult_support.map((t) => h('li', null, t)))) : null)));
}

function worried() {
  return h('div', { class: 'card stack' }, h('h2', null, 'If something stays hard'),
    h('p', null, 'Every child finds some things hard at first. One tricky lesson tells you very little.'),
    h('p', null, 'If the same skill is still hard after a few weeks of regular, calm practice, the best next step is a conversation: start with your child’s teacher, and share what you have noticed at home.'),
    h('p', null, 'If English is not the language you speak at home, a child may know the idea but not yet the English words. That is a language step, not a sign of low ability.'),
    h('p', null, 'This app cannot say why something is hard and does not check for any condition. Only a qualified professional can assess a child, and a teacher can help you decide whether that is worth doing.'));
}

export async function childScreen(id, go, note) {
  let c; let activity;
  try { [c, activity] = await Promise.all([call('GET', `primary/guardian/learners/${id}`), call('GET', `primary/guardian/learners/${id}/activity`)]); } catch (err) { return failed('Child profile', err); }
  const base = `primary/guardian/learners/${id}`;
  const err = h('div');
  const reload = (msg) => childScreen(id, go, msg);
  const act = (fn, msg) => (e) => busy(e.currentTarget, async () => { await fn(); await reload(msg); }, err);
  const active = c.consent.state === 'active';

  // Hand the device over
  const label = h('input', { type: 'text', maxlength: 40, placeholder: 'For example: Home tablet' });
  const handOver = h('div', { class: 'card stack' }, h('h2', null, `Let ${c.display_name} learn on this device`),
    !active ? h('p', { class: 'banner banner--warn' }, 'Permission is not active, so this child cannot use the app right now.') : null,
    !c.has_content ? h('p', { class: 'banner' }, `There are no lessons for Grade ${c.grade} yet. Only Grade 3 has pilot lessons.`) : null,
    h('p', null, 'You will be signed out of the grown-up area on this device, and it will open on this child’s lessons.'),
    field('Name for this device (optional)', label),
    button('Start learning on this device', (e) => busy(e.currentTarget, async () => {
      const s = await call('POST', `${base}/sessions`, { device_label: label.value });
      device.upsert({ ...s.learner, token: s.token, pin: s.pin });
      device.setActive(s.learner.id);
      try { await call('POST', 'auth/logout'); } catch { /* dropped locally */ }
      adult.clear();
      go('#/learn');
    }, err), { class: 'btn--main btn--big', disabled: !active }));

  // Support settings (adult only)
  const s = c.settings;
  const support = [
    ['read_aloud', 'Read instructions and questions aloud', s.read_aloud === 'instructions', (on) => (on ? 'instructions' : 'off'), 'Uses this device’s own voice, if it has one. The words are always on screen too.'],
    ['decoding_support', 'Also read the answer choices aloud in sounding-out lessons', s.decoding_support, (on) => on, 'Leave this off if you want your child to practise reading the words themselves. Turn it on if that helps your child take part.'],
    ['passage_support', 'Also read stories aloud', s.passage_support, (on) => on, 'Leave this off to practise reading alone. Turn it on to practise understanding by listening.'],
  ].map(([key, text, checked, map, hint]) => {
    const box = checkbox(h('span', null, text, h('span', { class: 'field__hint' }, hint)), { checked });
    box.input.addEventListener('change', async () => {
      try { await call('PUT', base, { settings: { [key]: map(box.input.checked) } }); announce('Saved.'); } catch (e2) { box.input.checked = !box.input.checked; announce(e2.message); }
    });
    return box.node;
  });
  const newName = h('input', { type: 'text', maxlength: 30, value: c.display_name });
  const newPin = h('input', { type: 'text', inputmode: 'numeric', maxlength: 4, class: 'num', autocomplete: 'off' });
  const settings = h('details', null, h('summary', null, 'Reading help and profile settings'),
    h('fieldset', null, h('legend', null, 'Reading help (only you can change these)'), support),
    h('p', { class: 'note' }, `${c.display_name} can change text size, spacing, letter shape, colours and movement from their own screen. No setting here treats or cures any condition; they are comfort choices.`),
    field('First name or nickname', newName), button('Save name', act(() => call('PUT', base, { display_name: newName.value }), 'Name saved.')),
    field(c.has_pin ? 'New PIN (leave empty to remove the PIN)' : 'Set a PIN (optional, 4 numbers)', newPin), button('Save PIN', act(() => call('PUT', base, { pin: newPin.value }), 'PIN saved.')));

  // Class
  const code = h('input', { type: 'text', maxlength: 8, autocomplete: 'off', class: 'code' });
  const classes = h('details', null, h('summary', null, 'Teacher and class'),
    c.classes.length === 0 ? h('p', null, 'Not in a class. No teacher can see this child’s practice.')
      : h('ul', { class: 'list' }, c.classes.map((k) => h('li', { class: 'row row--end' }, h('span', null, `${k.name}${k.teacher_first_name ? ` (teacher: ${k.teacher_first_name})` : ''}. This teacher can see what ${c.display_name} practises.`),
        button('Remove from this class', act(() => call('DELETE', `${base}/classes/${k.id}`), 'Removed from the class. The teacher can no longer see this child.'))))),
    field('Class code from the teacher', code, 'Adding the code lets that teacher see this child’s practice. You can undo it at any time.'),
    button('Add to class', act(() => call('POST', `${base}/classes`, { code: code.value }), 'Added to the class.')));

  // Devices
  const devices = h('details', null, h('summary', null, `Devices (${c.devices.length})`),
    c.devices.length === 0 ? h('p', null, 'This child is not signed in on any device.')
      : h('ul', null, c.devices.map((d) => h('li', null, `${d.label || 'Unnamed device'}: started ${formatDate(d.started_at)}, signs out by itself on ${formatDate(d.expires_at)}.`))),
    h('p', { class: 'note' }, 'Lost or sold a device? Sign the child out everywhere. Lessons and unsent answers saved on that device stay there until the browser data is cleared, but nothing new can be sent or fetched.'),
    button('Sign out of all devices', act(async () => { await call('DELETE', `${base}/sessions`); device.patch(c.id, { token: null }); }, 'Signed out of all devices.'), { disabled: c.devices.length === 0 }));

  // Privacy
  const confirm = h('input', { type: 'text', maxlength: 6, autocomplete: 'off', class: 'code' });
  const logBox = h('div');
  const consentForm = async (e) => busy(e.currentTarget, async () => {
    const notice = await call('GET', 'primary/guardian/consent-notice');
    const block = consentBlock(notice);
    e.currentTarget.replaceWith(h('div', { class: 'stack' }, block.node, button('Give permission', act(() => call('POST', `${base}/consent/grant`, block.value()), 'Permission given.'), { class: 'btn--main' })));
  }, err);
  const privacy = h('details', null, h('summary', null, 'Privacy, permission and deleting'),
    h('p', null, `Permission: ${c.consent.state === 'active' ? `given on ${formatDate(c.consent.granted_at)} (notice version ${c.consent.version}).` : c.consent.state === 'needs_renewal' ? 'the notice has changed and needs your permission again.' : `withdrawn on ${formatDate(c.consent.withdrawn_at)}.`}`),
    active ? button('Withdraw permission', act(async () => { await call('POST', `${base}/consent/withdraw`); device.patch(c.id, { token: null }); }, 'Permission withdrawn. The child is signed out everywhere and teachers can no longer see their practice.'))
      : button('Read the notice and give permission again', consentForm),
    h('h3', null, 'See or keep the information'),
    h('div', { class: 'row' }, button('Who has looked at this profile', (e) => busy(e.currentTarget, async () => {
      const log = await call('GET', `${base}/access-log`);
      logBox.replaceChildren(h('ul', null, log.map((r) => h('li', null, `${formatDate(r.at)}: ${who(r)} ${ACTIONS[r.action] || r.action}.`))));
    }, err)), button('Download everything stored', (e) => busy(e.currentTarget, async () => {
      const data = await call('GET', `${base}/export`);
      const url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }));
      const a = h('a', { href: url, download: `archie-primary-${c.id}.json` });
      document.body.append(a); a.click(); a.remove(); URL.revokeObjectURL(url);
    }, err))), logBox,
    h('h3', null, 'Delete this profile'),
    h('p', null, 'This permanently deletes the profile, all practice answers, permissions and class links from the server. It cannot be undone. Backups are covered in the privacy notes for administrators.'),
    field('Type DELETE to confirm', confirm),
    button('Delete this profile for ever', (e) => busy(e.currentTarget, async () => {
      await call('DELETE', base, { confirm: confirm.value });
      await forgetLearner(c.id).catch(() => {});
      go('#/adult', 'The profile and its information have been deleted.');
    }, err), { class: 'btn--danger' }));

  document.title = `${c.display_name} - Archie Learn Primary`;
  show(h('div', { class: 'wrap stack' },
    h('div', { class: 'row' }, avatar(c.avatar, 'avatar avatar--big'), h('h1', null, c.display_name)),
    h('p', { class: 'lede' }, `Grade ${c.grade}. `, consentTag(c.consent.state)),
    note ? h('p', { class: 'banner banner--info', role: 'status' }, note) : null, err, handOver,
    h('h2', null, 'What has been practised'),
    h('p', { class: 'note' }, activity.last_practised_at ? `Last practice: ${formatDate(activity.last_practised_at)}. Time spent is not measured, and children are never compared with each other.` : 'No practice yet. Time spent is not measured, and children are never compared with each other.'),
    activity.lessons.length ? lessonRows(activity.lessons, true) : h('p', null, `No reviewed lessons are available for Grade ${c.grade} yet.`),
    worried(), settings, classes, devices, privacy, h('div', { class: 'row' }, link('Back to your children', '#/adult'))));
}

// ── Content map (parents, teachers, admins) ─────────────────────────────────
export async function contentScreen() {
  let data;
  try { data = await call('GET', 'primary/content'); } catch (err) { return failed('What the lessons cover', err); }
  show(h('div', { class: 'wrap wrap--wide stack' }, h('h1', null, 'What the lessons cover'),
    h('p', { class: 'banner banner--warn measure' }, 'Pilot content. These lessons are drafts written by the build team. They have not been reviewed by a Foundation Phase educator, and the curriculum references have not been checked against the official CAPS documents. They are not approved by the Department of Basic Education and do not cover the whole curriculum.'),
    h('ul', { class: 'list' }, data.lessons.map((l) => h('li', { class: 'card' },
      h('h2', null, l.title), h('p', null, `Grade ${l.grade}, ${l.subject}, language: English. Version ${l.version}. About ${l.estimated_minutes} minutes, ${l.question_count} questions.`),
      h('p', null, h('strong', null, 'Objective: '), l.objective),
      h('p', null, h('strong', null, 'Curriculum reference: '), `${l.caps.document}. ${l.caps.content_area}: ${l.caps.topic}.`),
      h('p', null, h('span', { class: `tag ${l.review.status === 'approved' ? 'tag--done' : 'tag--warn'}` }, `Review: ${l.review.status.replace('_', ' ')}`), ' ', h('span', { class: `tag ${l.caps.verification === 'verified' ? 'tag--done' : 'tag--warn'}` }, `Reference ${l.caps.verification}`)),
      h('p', { class: 'note' }, `Rights: ${l.rights.text} Images: ${l.rights.images} Audio: ${l.rights.audio}`)))),
    link('Back', '#/adult')));
}

// ── Teacher ──────────────────────────────────────────────────────────────────
async function teacherHome(go, note) {
  let classes;
  try { classes = await call('GET', 'primary/teacher/classes'); } catch (err) { return failed('Your classes', err); }
  const name = h('input', { type: 'text', maxlength: 60, required: true });
  const grade = h('select', null, [1, 2, 3, 4, 5, 6, 7].map((g) => h('option', { value: g, selected: g === 3 }, `Grade ${g}`)));
  const err = h('div');
  const submit = button('Create class', null, { type: 'submit', class: 'btn--main' });
  const form = h('form', { class: 'card measure', novalidate: true, onsubmit: (e) => { e.preventDefault(); busy(submit, async () => { await call('POST', 'primary/teacher/classes', { name: name.value, grade: Number(grade.value) }); teacherHome(go, 'Class created.'); }, err); } },
    h('h2', null, 'New class'), field('Class name', name, 'For example: Grade 3B.'), field('Grade', grade), err, submit);
  show(page('Your classes', note ? h('p', { class: 'banner banner--info', role: 'status' }, note) : null,
    classes.length === 0 ? h('p', { class: 'lede' }, 'No classes yet.') : h('ul', { class: 'list' }, classes.map((c) => h('li', null, h('a', { class: 'tile', href: `#/adult/class/${c.id}` },
      h('span', { class: 'tile__title' }, c.name), h('span', { class: 'tile__state' }, h('span', { class: 'tag' }, `${c.learner_count} shared`)), h('span', { class: 'tile__sub' }, `Grade ${c.grade}`))))),
    form, h('div', { class: 'row' }, link('What the lessons cover', '#/adult/content')), limits()));
}

export async function classScreen(id, go, note) {
  let data;
  try { data = await call('GET', `primary/teacher/classes/${id}`); } catch (err) { return failed('Class', err); }
  const err = h('div');
  const lessons = data.learners[0] ? data.learners[0].lessons : [];
  const needs = lessons.map((l) => ({ l, names: data.learners.filter((k) => (k.lessons.find((x) => x.lesson_id === l.lesson_id) || {}).status === 'more_practice').map((k) => k.display_name) })).filter((x) => x.names.length);
  show(h('div', { class: 'wrap wrap--wide stack' }, h('h1', null, data.class.name),
    note ? h('p', { class: 'banner banner--info', role: 'status' }, note) : null,
    h('p', null, 'Class code for parents and guardians: ', h('span', { class: 'code' }, data.class.join_code)),
    h('p', { class: 'note measure' }, 'A child appears here only after their parent or guardian adds the code, and only while that permission stands. You see a nickname, the lessons practised and first-try results. You do not see contact details or home settings.'),
    err,
    data.learners.length === 0 ? h('p', { class: 'lede' }, 'No children have been shared with this class yet.') : [
      h('h2', null, 'Skills where more practice may help'),
      needs.length === 0 ? h('p', null, 'None flagged at the moment.') : h('ul', null, needs.map((n) => h('li', null, h('strong', null, `${n.l.title}: `), n.names.join(', '), '. ', h('span', { class: 'note' }, n.l.objective)))),
      h('p', { class: 'note measure' }, 'A flag means a child got fewer than 6 in 10 practice questions right on the first try in that lesson. It is a prompt to look and listen, not a finding about the child. It can reflect a new topic, an off day, or the language of the lesson. It is not a diagnosis and must not be used on its own for any decision about a child.'),
      h('h2', null, 'Each child'),
      data.learners.map((k) => h('details', null, h('summary', null, `${k.display_name} (last practice: ${formatDate(k.last_practised_at)})`), lessonRows(k.lessons, false),
        button(`Remove ${k.display_name} from this class`, (e) => busy(e.currentTarget, async () => { await call('DELETE', `primary/teacher/classes/${id}/learners/${k.id}`); classScreen(id, go, 'Removed from the class.'); }, err)))),
    ],
    h('div', { class: 'row' }, link('Back to your classes', '#/adult'),
      button('Delete this class', (e) => busy(e.currentTarget, async () => { if (!window.confirm('Delete this class? Children are not deleted; you will just stop seeing them.')) return; await call('DELETE', `primary/teacher/classes/${id}`); go('#/adult', 'Class deleted.'); }, err), { class: 'btn--danger' }))));
}

// ── Admin ────────────────────────────────────────────────────────────────────
async function adminHome() {
  let d;
  try { d = await call('GET', 'primary/admin/overview'); } catch (err) { return failed('Pilot overview', err); }
  const labels = { child_profiles: 'Child profiles', consents_active: 'Active permissions', consents_withdrawn: 'Withdrawn permissions', classes: 'Classes', practice_events_30d: 'Practice events in the last 30 days', live_child_sessions: 'Children signed in on a device' };
  show(h('div', { class: 'wrap wrap--wide stack' }, h('h1', null, 'Pilot overview'),
    h('p', { class: 'note measure' }, 'Administrators see totals, lesson status and the access trail. Children’s names, answers and progress are not shown here. Opening this page is recorded.'),
    h('div', { class: 'scroll' }, h('table', null, h('tbody', null, Object.entries(d.counts).map(([k, v]) => h('tr', null, h('th', { scope: 'row' }, labels[k] || k), h('td', null, v)))))),
    h('h2', null, 'Safety settings'),
    h('ul', null, h('li', null, `Children only see educator-approved lessons: ${d.settings.require_reviewed_content ? 'yes' : 'NO (demo mode; must be yes for any real pilot)'}`), h('li', null, `Consent notice version: ${d.settings.consent_version}`), h('li', null, `AI help for children: ${d.settings.ai_help}`)),
    h('h2', null, 'Lessons'),
    Object.keys(d.content_problems).length ? h('p', { class: 'banner banner--warn' }, `Lesson files with problems (not served): ${Object.keys(d.content_problems).join(', ')}`) : null,
    h('div', { class: 'scroll' }, h('table', null, h('thead', null, h('tr', null, ['Lesson', 'Grade', 'Subject', 'Version', 'Review', 'Curriculum reference'].map((t) => h('th', { scope: 'col' }, t)))),
      h('tbody', null, d.content.map((l) => h('tr', null, h('td', null, l.title), h('td', null, l.grade), h('td', null, l.subject), h('td', null, l.version), h('td', null, l.review.status), h('td', null, l.caps.verification)))))),
    h('h2', null, 'Access trail (latest 100)'),
    h('div', { class: 'scroll' }, h('table', null, h('thead', null, h('tr', null, ['When', 'Who (account id)', 'Role', 'What', 'Child profile id'].map((t) => h('th', { scope: 'col' }, t)))),
      h('tbody', null, d.access_log.map((r) => h('tr', null, h('td', null, formatDate(r.at)), h('td', null, r.actor_id ?? ''), h('td', null, r.role), h('td', null, ACTIONS[r.action] || r.action), h('td', null, r.learner_id ?? '')))))),
    link('What the lessons cover', '#/adult/content')));
}

function failed(title, err) {
  show(page(title, h('p', { class: 'banner banner--warn', role: 'alert' }, err.offline ? 'There is no internet connection. The grown-up area needs a connection.' : err.message), link('Try again', window.location.hash || '#/adult'), ' ', link('Home', '#/')));
}
