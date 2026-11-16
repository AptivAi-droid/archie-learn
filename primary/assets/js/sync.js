// Sends waiting answers to the server and keeps each child's lesson list up to date.
//
// Rules: an answer is written to this device first and only removed after the server has
// confirmed it (accepted, already-had-it, or refused as invalid). Events carry their own id,
// so sending the same one twice is harmless. Nothing is ever sent for a child other than
// the one whose token is used.
import { api } from './api.js';
import { device, idb } from './store.js';

const BATCH = 100;
const listeners = new Set();
let running = null;

export function onSyncChange(fn) { listeners.add(fn); return () => listeners.delete(fn); }
function emit(state) { listeners.forEach((fn) => { try { fn(state); } catch { /* ignore */ } }); }

export async function waitingCount(learnerId) {
  try { return (await idb.byLearner(learnerId)).length; } catch { return 0; }
}

export async function queueEvent(learnerId, event) {
  await idb.put('queue', { id: event.id, learnerId, event });
  emit({ learnerId });
}

// Returns { ok, waiting, reason }. reason: 'offline' | 'signin' | 'consent' | 'paused' | null
export function flush(learnerId) {
  if (running) return running;
  running = doFlush(learnerId).finally(() => { running = null; emit({ learnerId }); });
  return running;
}

async function doFlush(learnerId) {
  const entry = device.learner(learnerId);
  if (!entry || !entry.token) return { ok: false, waiting: await waitingCount(learnerId), reason: 'signin' };
  try {
    for (;;) {
      const queued = (await idb.byLearner(learnerId)).sort((a, b) => (a.event.at < b.event.at ? -1 : 1)).slice(0, BATCH);
      if (queued.length === 0) break;
      const result = await api('POST', 'primary/learner/sync', { body: { events: queued.map((q) => q.event) }, token: entry.token });
      await Promise.all(queued.map((q) => idb.del('queue', q.id)));
      await saveProgress(learnerId, result.progress);
    }
    return { ok: true, waiting: 0, reason: null };
  } catch (err) {
    const reason = err.offline ? 'offline' : err.status === 401 ? 'signin' : err.code === 'CONSENT_REQUIRED' ? 'consent' : 'paused';
    if (reason === 'signin') device.patch(learnerId, { token: null });
    return { ok: false, waiting: await waitingCount(learnerId), reason };
  }
}

async function saveProgress(learnerId, progress) {
  const cached = (await idb.get('catalog', learnerId)) || { learnerId, lessons: [], content_status: 'available' };
  await idb.put('catalog', { ...cached, progress, savedAt: new Date().toISOString() });
}

// Lesson list for a child: fresh from the server when possible, otherwise the saved copy.
export async function loadCatalog(learnerId) {
  const entry = device.learner(learnerId);
  const cached = await idb.get('catalog', learnerId).catch(() => null);
  if (!entry || !entry.token) return { catalog: cached, fresh: false, reason: 'signin' };
  try {
    const data = await api('GET', 'primary/learner/catalog', { token: entry.token });
    const catalog = { learnerId, ...data, savedAt: new Date().toISOString() };
    await idb.put('catalog', catalog).catch(() => {});
    return { catalog, fresh: true, reason: null };
  } catch (err) {
    const reason = err.offline ? 'offline' : err.status === 401 ? 'signin' : err.code === 'CONSENT_REQUIRED' ? 'consent' : 'paused';
    if (reason === 'signin') device.patch(learnerId, { token: null });
    return { catalog: cached, fresh: false, reason };
  }
}

// A lesson: the saved copy if it is the current version, otherwise downloaded and saved.
export async function loadLesson(learnerId, lessonId, version) {
  const saved = await idb.get('lessons', lessonId).catch(() => null);
  if (saved && (!version || saved.version === version)) return saved;
  const entry = device.learner(learnerId);
  if (!entry || !entry.token) { if (saved) return saved; throw new Error('This lesson is not saved on this device yet.'); }
  try {
    const lesson = await api('GET', `primary/learner/lessons/${encodeURIComponent(lessonId)}`, { token: entry.token });
    await idb.put('lessons', lesson).catch(() => {});
    return lesson;
  } catch (err) {
    if (saved) return saved;   // older version is better than nothing when offline
    throw new Error(err.offline ? 'This lesson is not saved on this device yet. Connect to the internet once to get it.' : err.message);
  }
}

// Saves every lesson in the child's list for offline use. Returns { saved, failed, bytes }.
export async function downloadAll(learnerId, lessons) {
  let saved = 0; let failed = 0; let bytes = 0;
  for (const meta of lessons) {
    try {
      const lesson = await loadLesson(learnerId, meta.id, meta.version);
      bytes += JSON.stringify(lesson).length;
      saved += 1;
    } catch { failed += 1; }
  }
  return { saved, failed, bytes };
}

export async function savedLessonIds() {
  try { return new Map((await idb.all('lessons')).map((l) => [l.id, l.version])); } catch { return new Map(); }
}
