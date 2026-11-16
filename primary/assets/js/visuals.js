// Pictures drawn from numbers in the lesson file. Each has a text description that gives the
// same information, for screen readers and for when the picture cannot be seen.
import { h } from './ui.js';

const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

function blocks(v) {
  const unit = 9; const gap = 14; let x = 4; const parts = [];
  for (let i = 0; i < v.hundreds; i += 1) {
    parts.push(h('rect', { x, y: 4, width: unit * 10, height: unit * 10, class: 'b-fill' }));
    for (let k = 1; k < 10; k += 1) {
      parts.push(h('line', { x1: x + k * unit, y1: 4, x2: x + k * unit, y2: 4 + unit * 10, class: 'b-grid' }));
      parts.push(h('line', { x1: x, y1: 4 + k * unit, x2: x + unit * 10, y2: 4 + k * unit, class: 'b-grid' }));
    }
    x += unit * 10 + gap;
  }
  for (let i = 0; i < v.tens; i += 1) {
    parts.push(h('rect', { x, y: 4, width: unit, height: unit * 10, class: 'b-fill' }));
    for (let k = 1; k < 10; k += 1) parts.push(h('line', { x1: x, y1: 4 + k * unit, x2: x + unit, y2: 4 + k * unit, class: 'b-grid' }));
    x += unit + 6;
  }
  x += v.tens ? gap - 6 : 0;
  for (let i = 0; i < v.ones; i += 1) {
    parts.push(h('rect', { x: x + (i % 3) * (unit + 5), y: 4 + Math.floor(i / 3) * (unit + 5), width: unit, height: unit, class: 'b-fill' }));
  }
  const width = Math.max(x + (v.ones ? 3 * (unit + 5) : 0) + 4, 120);
  const text = `Blocks: ${plural(v.hundreds, 'big square')} of one hundred, ${plural(v.tens, 'long stick')} of ten, and ${plural(v.ones, 'small block')} of one.`;
  return { svg: h('svg', { viewBox: `0 0 ${width} 100`, role: 'img', 'aria-label': text, style: null }, parts), text, width };
}

function numberline(v) {
  const W = 520; const pad = 34; const y = 70; const span = v.max - v.min;
  const px = (n) => pad + ((n - v.min) / span) * (W - 2 * pad);
  const parts = [h('line', { x1: pad, y1: y, x2: W - pad, y2: y, class: 'n-axis' })];
  const count = Math.round(span / v.step);
  for (let i = 0; i <= count; i += 1) {
    const n = v.min + i * v.step;
    const end = i === 0 || i === count;
    parts.push(h('line', { x1: px(n), y1: y - (end ? 10 : 6), x2: px(n), y2: y + (end ? 10 : 6), class: 'n-axis' }));
    if (v.labels === 'all' || end) parts.push(h('text', { x: px(n), y: y + 28, class: 'n-label', 'text-anchor': 'middle' }, n));
  }
  let text = `A number line from ${v.min} to ${v.max} with a mark every ${v.step}.`;
  if (v.labels !== 'all') text += ' Only the first and last marks have numbers.';
  if (typeof v.arrow === 'number') {
    const a = px(v.arrow);
    parts.push(h('polygon', { points: `${a - 9},${y - 40} ${a + 9},${y - 40} ${a},${y - 14}`, class: 'n-arrow' }));
    const marks = Math.round((v.arrow - v.min) / v.step);
    text += ` An arrow points at mark number ${marks} after ${v.min}.`;
  }
  for (const j of v.jumps || []) {
    const a = px(j.from); const b = px(j.to); const mid = (a + b) / 2; const lift = Math.min(46, 16 + Math.abs(b - a) / 4);
    parts.push(h('path', { d: `M ${a} ${y - 8} Q ${mid} ${y - 8 - lift * 1.6} ${b} ${y - 8}`, class: 'n-jump' }));
    parts.push(h('circle', { cx: b, cy: y - 8, r: 4, class: 'n-arrow' }));
    parts.push(h('text', { x: mid, y: y - 14 - lift, class: 'n-label n-label--jump', 'text-anchor': 'middle' }, j.label));
    text += ` A jump of ${j.label} goes from ${j.from} to ${j.to}.`;
  }
  return { svg: h('svg', { viewBox: `0 0 ${W} 110`, role: 'img', 'aria-label': text }, parts), text };
}

export function visual(spec) {
  if (!spec) return null;
  const made = spec.type === 'blocks' ? blocks(spec) : spec.type === 'numberline' ? numberline(spec) : null;
  if (!made) return null;
  return h('figure', { class: 'visual' }, made.svg, h('figcaption', { class: 'sr' }, made.text));
}

// Simple pictures a child can pick instead of a photo.
const AVATARS = {
  sun: 'M48 28a20 20 0 1 0 0 40 20 20 0 0 0 0-40zM48 8v12M48 76v12M8 48h12M76 48h12M20 20l8 8M68 68l8 8M76 20l-8 8M28 68l-8 8',
  moon: 'M62 14a36 36 0 1 0 20 62A30 30 0 0 1 62 14z',
  star: 'M48 10l11 25 27 3-20 18 6 27-24-14-24 14 6-27-20-18 27-3z',
  leaf: 'M16 80C16 40 44 14 82 14 82 52 56 80 16 80zM16 80l40-40',
  wave: 'M8 40c10-12 20-12 30 0s20 12 30 0 14-10 20-4M8 62c10-12 20-12 30 0s20 12 30 0 14-10 20-4',
  hill: 'M6 78l28-44 18 26 12-16 26 34z',
  kite: 'M48 8l26 30-26 34-26-34zM48 72c-4 6 6 8 0 16',
  drum: 'M14 34c0-8 68-8 68 0v30c0 8-68 8-68 0zM14 34c0 8 68 8 68 0M30 40v30M48 42v30M66 40v30',
};
export const AVATAR_NAMES = Object.keys(AVATARS);

export function avatar(name, cls = 'avatar') {
  return h('svg', { viewBox: '0 0 96 96', class: cls, 'aria-hidden': 'true', focusable: 'false' },
    h('rect', { x: 2, y: 2, width: 92, height: 92, rx: 18, class: 'a-bg' }),
    h('path', { d: AVATARS[name] || AVATARS.sun, class: 'a-fg' }));
}
