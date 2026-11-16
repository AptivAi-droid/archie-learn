// Archie Learn Primary: router and page chrome.
import { h } from './ui.js';
import { device, adult } from './store.js';
import { onSyncChange, flush } from './sync.js';
import { stopSpeaking } from './speech.js';
import { whoScreen, homeScreen, lessonScreen, settingsScreen, switchLearner, signOutDevice, applySettings } from './learner.js';
import { adultScreen, applyScreen, addChildScreen, childScreen, classScreen, contentScreen, adultSignOut } from './adult.js';

let pendingNote = null;

function go(hash, note) {
  pendingNote = note || null;
  if (window.location.hash === hash) route(); else window.location.hash = hash;
}

function chrome() {
  const learner = device.active();
  const session = adult.get();
  const hash = window.location.hash || '#/';
  const inAdult = hash.startsWith('#/adult');
  const nav = [];
  if (inAdult && session) nav.push(h('a', { class: 'btn', href: '#/adult' }, 'Grown-up home'), h('a', { class: 'btn', href: '#/adult/signout' }, 'Sign out'));
  else if (learner && !inAdult && !hash.startsWith('#/lesson')) {   // inside a lesson the only way out is "Take a break": fewer things to look at
    nav.push(h('a', { class: 'btn', href: '#/learn' }, 'My lessons'), h('a', { class: 'btn', href: '#/me' }, 'How I like to read'), h('a', { class: 'btn', href: '#/switch' }, 'I am done'));
  }
  const bar = h('header', { class: 'bar' }, h('p', { class: 'bar__name' }, 'Archie Learn Primary', h('span', { class: 'tag' }, 'Grade 3 pilot')), nav.length ? h('nav', { class: 'bar__nav', 'aria-label': 'Main' }, nav) : null);
  const offline = !navigator.onLine ? h('p', { class: 'status-line', role: 'status' }, 'No internet. Lessons saved on this device still work, and answers are kept here until the connection is back.') : null;
  document.getElementById('chrome').replaceChildren(bar, offline || '');
}

async function route() {
  stopSpeaking();
  const hash = window.location.hash || '#/';
  const note = pendingNote; pendingNote = null;
  const parts = hash.replace(/^#\//, '').split('/').filter(Boolean);
  // Entering the grown-up area never leaves a child profile open behind it.
  if (parts[0] === 'adult' && device.get().active !== null) device.setActive(null);
  chrome();
  try {
    if (parts.length === 0) { if (device.active()) await homeScreen(go, note); else whoScreen(go, note); }
    else if (parts[0] === 'learn') await homeScreen(go, note);
    else if (parts[0] === 'lesson' && parts[1]) await lessonScreen(decodeURIComponent(parts[1]), go);
    else if (parts[0] === 'me') settingsScreen(go);
    else if (parts[0] === 'switch') switchLearner(go);
    else if (parts[0] === 'clear') await signOutDevice(go);
    else if (parts[0] === 'adult') {
      const needsSession = parts.length > 1 && parts[1] !== 'apply';
      if (needsSession && !adult.get()) { go('#/adult'); return; }
      if (parts.length === 1) adultScreen(go, note);
      else if (parts[1] === 'apply') applyScreen(go);
      else if (parts[1] === 'signout') await adultSignOut(go);
      else if (parts[1] === 'add') await addChildScreen(go);
      else if (parts[1] === 'content') await contentScreen();
      else if (parts[1] === 'child' && /^\d+$/.test(parts[2] || '')) await childScreen(Number(parts[2]), go, note);
      else if (parts[1] === 'class' && /^\d+$/.test(parts[2] || '')) await classScreen(Number(parts[2]), go, note);
      else go('#/adult');
    } else go('#/');
  } finally {
    chrome();
  }
}

window.addEventListener('hashchange', route);
window.addEventListener('online', () => { chrome(); const l = device.active(); if (l) flush(l.id); });
window.addEventListener('offline', chrome);
onSyncChange(() => {});
applySettings(device.active() ? device.active().settings : null);
route();

if ('serviceWorker' in navigator && (window.location.protocol === 'https:' || window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1')) {
  navigator.serviceWorker.register('sw.js').catch(() => { /* the app still works online without it */ });
}
