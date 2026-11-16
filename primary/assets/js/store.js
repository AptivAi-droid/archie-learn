// What this device remembers.
//
// localStorage  "alp.device"  - the children handed this device: nickname, picture, settings,
//                               child session token, PIN check values. No adult credentials.
// sessionStorage "alp.adult"  - the adult's token while the adult area is open in this tab.
//                               Removed when the device is handed to a child or the tab closes.
// IndexedDB "alp"             - downloaded lessons, each child's saved place, and answers
//                               waiting to be sent. Child data is always keyed by child id.
//
// None of this is encrypted: anyone who can unlock the device and open the browser can read it.
// It holds a nickname and practice answers only. See docs/primary/offline-and-devices.md.
const DEVICE_KEY = 'alp.device';
const ADULT_KEY = 'alp.adult';
let memoryDevice = null;

function read(storage, key) {
  try { return JSON.parse(storage.getItem(key) || 'null'); } catch { return null; }
}
function write(storage, key, value) {
  try { if (value === null) storage.removeItem(key); else storage.setItem(key, JSON.stringify(value)); return true; } catch { return false; }
}

export const device = {
  get() {
    const d = read(window.localStorage, DEVICE_KEY) || memoryDevice || { learners: [], active: null };
    if (!Array.isArray(d.learners)) d.learners = [];
    return d;
  },
  save(d) { memoryDevice = d; write(window.localStorage, DEVICE_KEY, d); },
  learner(id) { return this.get().learners.find((l) => l.id === id) || null; },
  active() { const d = this.get(); return d.learners.find((l) => l.id === d.active) || null; },
  setActive(id) { const d = this.get(); d.active = id; this.save(d); },
  upsert(entry) {
    const d = this.get();
    d.learners = d.learners.filter((l) => l.id !== entry.id).concat([entry]);
    this.save(d);
  },
  patch(id, changes) {
    const d = this.get();
    d.learners = d.learners.map((l) => (l.id === id ? { ...l, ...changes } : l));
    this.save(d);
  },
  remove(id) {
    const d = this.get();
    d.learners = d.learners.filter((l) => l.id !== id);
    if (d.active === id) d.active = null;
    this.save(d);
  },
};

export const adult = {
  get() { return read(window.sessionStorage, ADULT_KEY); },
  set(value) { write(window.sessionStorage, ADULT_KEY, value); },
  clear() { write(window.sessionStorage, ADULT_KEY, null); },
};

// ── IndexedDB ────────────────────────────────────────────────────────────────
let dbPromise = null;
function db() {
  if (dbPromise) return dbPromise;
  dbPromise = new Promise((resolve, reject) => {
    if (!('indexedDB' in window)) { reject(new Error('This browser cannot save lessons for offline use.')); return; }
    const open = window.indexedDB.open('alp', 1);
    open.onupgradeneeded = () => {
      const d = open.result;
      d.createObjectStore('lessons', { keyPath: 'id' });                 // lesson files (not personal)
      d.createObjectStore('catalog', { keyPath: 'learnerId' });          // each child's lesson list + server progress
      d.createObjectStore('place', { keyPath: 'key' });                  // each child's place in a lesson
      d.createObjectStore('queue', { keyPath: 'id' }).createIndex('learner', 'learnerId');
    };
    open.onsuccess = () => resolve(open.result);
    open.onerror = () => reject(open.error || new Error('Could not open storage.'));
  });
  dbPromise.catch(() => { dbPromise = null; });
  return dbPromise;
}

async function tx(store, mode, fn) {
  const d = await db();
  return new Promise((resolve, reject) => {
    const t = d.transaction(store, mode);
    const result = fn(t.objectStore(store));
    t.oncomplete = () => resolve(result && 'result' in result ? result.result : undefined);
    t.onerror = () => reject(t.error);
    t.onabort = () => reject(t.error || new Error('Storage is full or unavailable.'));
  });
}

export const idb = {
  get: (store, key) => tx(store, 'readonly', (s) => s.get(key)),
  put: (store, value) => tx(store, 'readwrite', (s) => s.put(value)),
  del: (store, key) => tx(store, 'readwrite', (s) => s.delete(key)),
  all: (store) => tx(store, 'readonly', (s) => s.getAll()),
  byLearner: (learnerId) => tx('queue', 'readonly', (s) => s.index('learner').getAll(learnerId)),
};

export const placeKey = (learnerId, lessonId) => `${learnerId}:${lessonId}`;

// Removes one child's saved place and waiting answers from this device.
export async function forgetLearner(learnerId) {
  const [places, queued] = await Promise.all([idb.all('place'), idb.byLearner(learnerId)]);
  await Promise.all([
    ...places.filter((p) => p.learnerId === learnerId).map((p) => idb.del('place', p.key)),
    ...queued.map((q) => idb.del('queue', q.id)),
    idb.del('catalog', learnerId),
  ]);
  device.remove(learnerId);
}

// Removes everything this app stored on the device.
export async function forgetEverything() {
  adult.clear();
  try { window.localStorage.removeItem(DEVICE_KEY); } catch { /* ignore */ }
  memoryDevice = null;
  if (dbPromise) { try { (await dbPromise).close(); } catch { /* ignore */ } }
  dbPromise = null;
  await new Promise((resolve) => {
    const req = window.indexedDB.deleteDatabase('alp');
    req.onsuccess = req.onerror = req.onblocked = () => resolve();
  });
}

export function uuid() {
  if (window.crypto && window.crypto.randomUUID) return window.crypto.randomUUID();
  const b = window.crypto.getRandomValues(new Uint8Array(16));
  b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
  const x = [...b].map((n) => n.toString(16).padStart(2, '0')).join('');
  return `${x.slice(0, 8)}-${x.slice(8, 12)}-${x.slice(12, 16)}-${x.slice(16, 20)}-${x.slice(20)}`;
}

// PIN check on the device (works offline). A privacy latch between children, not security.
export async function pinMatches(pin, check) {
  if (!check) return true;
  if (!window.crypto || !window.crypto.subtle) return false;
  const enc = new TextEncoder();
  const key = await window.crypto.subtle.importKey('raw', enc.encode(pin), 'PBKDF2', false, ['deriveBits']);
  const bits = await window.crypto.subtle.deriveBits({ name: 'PBKDF2', hash: 'SHA-256', salt: enc.encode(check.salt), iterations: check.iterations }, key, 256);
  const hex = [...new Uint8Array(bits)].map((n) => n.toString(16).padStart(2, '0')).join('');
  return hex === check.hash;
}
