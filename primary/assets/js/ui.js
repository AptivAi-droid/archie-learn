// Small DOM helpers. Everything is built with createElement/textContent - never innerHTML -
// so text from the server or a person can not become markup.
const SVG_NS = 'http://www.w3.org/2000/svg';
const SVG_TAGS = new Set(['svg', 'rect', 'line', 'path', 'circle', 'text', 'g', 'title', 'polygon']);

export function h(tag, attrs, ...children) {
  const el = SVG_TAGS.has(tag) ? document.createElementNS(SVG_NS, tag) : document.createElement(tag);
  for (const [key, value] of Object.entries(attrs || {})) {
    if (value === null || value === undefined || value === false) continue;
    if (key.startsWith('on')) el.addEventListener(key.slice(2), value);
    else if (key === 'class') el.setAttribute('class', value);
    else if (value === true) el.setAttribute(key, '');
    else el.setAttribute(key, String(value));
  }
  for (const child of children.flat(Infinity)) {
    if (child === null || child === undefined || child === false) continue;
    el.append(child instanceof Node ? child : document.createTextNode(String(child)));
  }
  return el;
}

// Polite announcement for screen readers (feedback, save status).
export function announce(message) {
  const live = document.getElementById('live');
  live.textContent = '';
  window.setTimeout(() => { live.textContent = message; }, 50);
}

// Replace the main view and move focus to its heading, so keyboard and screen-reader users
// always land at the start of the new screen.
export function show(node, { focus = true } = {}) {
  const app = document.getElementById('app');
  app.replaceChildren(node);
  window.scrollTo(0, 0);
  if (!focus) return;
  const heading = app.querySelector('h1');
  if (heading) { heading.setAttribute('tabindex', '-1'); heading.focus(); } else app.focus();
}

export function page(title, ...children) {
  document.title = `${title} - Archie Learn Primary`;
  return h('div', { class: 'wrap' }, h('h1', null, title), children);
}

export function button(label, onclick, opts = {}) {
  return h('button', { type: opts.type || 'button', class: `btn ${opts.class || ''}`.trim(), onclick, disabled: opts.disabled, 'aria-describedby': opts.describedby }, label);
}

export function link(label, href, cls = 'btn') {
  return h('a', { class: cls, href }, label);
}

// Runs an async action from a button: shows a busy state, blocks double taps, reports errors in place.
export async function busy(btn, action, errorBox) {
  if (btn.dataset.state === 'loading') return;
  const label = btn.textContent;
  btn.dataset.state = 'loading';
  btn.setAttribute('aria-disabled', 'true');
  btn.textContent = 'Working…';
  if (errorBox) errorBox.replaceChildren();
  try {
    await action();
    btn.dataset.state = 'success';
  } catch (err) {
    btn.dataset.state = 'error';
    const message = err && err.message ? err.message : 'Something went wrong. Please try again.';
    if (errorBox) { errorBox.replaceChildren(h('p', { class: 'error' }, message)); announce(message); }
  } finally {
    btn.textContent = label;
    btn.removeAttribute('aria-disabled');
    if (btn.dataset.state === 'loading') delete btn.dataset.state;
  }
}

export function field(label, input, hint) {
  const id = input.id || `f${Math.random().toString(36).slice(2, 9)}`;
  input.id = id;
  if (hint) input.setAttribute('aria-describedby', `${id}-hint`);
  return h('div', { class: 'field' }, h('label', { for: id }, label, hint ? h('span', { class: 'field__hint', id: `${id}-hint` }, hint) : null), input);
}

export function checkbox(label, attrs = {}) {
  const input = h('input', { type: 'checkbox', ...attrs });
  return { input, node: h('label', { class: 'check' }, input, h('span', null, label)) };
}

export function formatDate(iso) {
  if (!iso) return 'Not yet';
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? 'Not yet' : d.toLocaleDateString(undefined, { day: 'numeric', month: 'long', year: 'numeric' });
}
