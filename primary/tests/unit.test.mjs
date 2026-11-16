// Unit tests for the browser marker: it must agree with the server on every shared vector.
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { mark, worthAnotherGo, toInt } from '../assets/js/marker.js';

const content = new URL('../../backend/content/primary/', import.meta.url);

test('browser marker matches every shared vector (same file the PHP marker is tested with)', () => {
  const vectors = JSON.parse(readFileSync(new URL('marker-vectors.json', content), 'utf8'));
  assert.ok(vectors.length > 30);
  vectors.forEach((v, i) => assert.equal(mark(v.item, v.response), v.correct, `vector ${i}: ${JSON.stringify(v)}`));
});

test('every answer key in every lesson marks correct in the browser', () => {
  const dir = new URL('en/grade3/', content);
  let questions = 0;
  for (const file of readdirSync(dir)) {
    const lesson = JSON.parse(readFileSync(new URL(file, dir), 'utf8'));
    for (const step of lesson.steps.filter((s) => s.type === 'question')) {
      const { item } = step;
      const sample = item.kind === 'equation' ? { a: item.answer[0][0], op: item.answer[0][1], b: item.answer[0][2] } : item.kind === 'number' ? String(item.answer) : item.answer;
      assert.equal(mark(item, sample), true, `${lesson.id}/${step.id}`);
      questions += 1;
    }
  }
  assert.ok(questions >= 70, `expected the full pilot set, found ${questions}`);
});

test('more-practice rule: needs at least 3 first tries and under 60% right', () => {
  assert.equal(worthAnotherGo({ a: false, b: false }), false);
  assert.equal(worthAnotherGo({ a: true, b: false, c: false, d: false }), true);
  assert.equal(worthAnotherGo({ a: true, b: true, c: true, d: false, e: false }), false);
  assert.equal(worthAnotherGo({}), false);
});

test('numbers: only whole numbers count', () => {
  assert.equal(toInt('12'), 12);
  assert.equal(toInt('1 000'), 1000);
  assert.equal(toInt('1.5'), null);
  assert.equal(toInt(''), null);
  assert.equal(toInt(1.5), null);
});

test('low data: the whole app shell is small and has no third-party requests', () => {
  const root = new URL('../', import.meta.url);
  const files = ['index.html', 'config.js', 'sw.js', 'manifest.webmanifest', ...['css', 'js', 'icons'].flatMap((d) => readdirSync(new URL(`assets/${d}/`, root)).map((f) => `assets/${d}/${f}`))];
  const bytes = files.reduce((n, f) => n + statSync(new URL(f, root)).size, 0);
  assert.ok(bytes < 200 * 1024, `shell is ${bytes} bytes uncompressed`);
  for (const f of files.filter((x) => /\.(html|css|js)$/.test(x))) {
    const text = readFileSync(new URL(f, root), 'utf8').replace(/http:\/\/localhost:\d+/g, '').replace(/http:\/\/www\.w3\.org\/2000\/svg/g, '');
    assert.equal(/(src|href)=["']https?:\/\//.test(text) || /@import\s+url\(["']?https?:/.test(text) || /fonts\.googleapis|google-analytics|gtag|facebook|hotjar|segment\.com/.test(text), false, `${f} loads something from another site`);
  }
  console.log(`# shell size: ${bytes} bytes uncompressed across ${files.length} files`);
});

test('service worker precaches every shell script and never caches the API', () => {
  const sw = readFileSync(new URL('../sw.js', import.meta.url), 'utf8');
  for (const f of readdirSync(new URL('../assets/js/', import.meta.url))) assert.ok(sw.includes(`./assets/js/${f}`), `${f} missing from the offline shell`);
  assert.ok(sw.includes("url.origin !== self.location.origin"));
});
