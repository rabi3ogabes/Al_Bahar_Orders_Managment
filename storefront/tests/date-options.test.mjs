import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

// Intl.DateTimeFormat throws when dateStyle/timeStyle are mixed with single parts such as weekday, and TypeScript does not notice.
// On the showrooms page that took the whole page down whenever a branch was closed.

const src = fileURLToPath(new URL('../src', import.meta.url));
const files = readdirSync(src, { recursive: true }).filter((f) => /\.tsx?$/.test(f));

test('no date is written with a style and single parts together', () => {
  const bad = [];
  for (const f of files) {
    for (const [obj] of readFileSync(`${src}/${f}`, 'utf8').matchAll(/\{[^{}]*\b(?:dateStyle|timeStyle):[^{}]*\}/g)) {
      if (/\b(weekday|era|year|month|day|hour|minute|second|dayPeriod|timeZoneName|fractionalSecondDigits):/.test(obj)) bad.push(`${f}: ${obj}`);
    }
  }
  assert.deepEqual(bad, []);
});

test('the next opening time of a closed branch can be written in both languages', () => {
  const page = readFileSync(`${src}/pages/Misc.tsx`, 'utf8');
  const [, body] = page.match(/date\(b\.opening\.next_open_at, \{([^}]*)\}\)/);
  const opts = Object.fromEntries([...body.matchAll(/(\w+): '([^']*)'/g)].map((m) => [m[1], m[2]]));
  const at = new Date('2026-12-31T05:00:00Z');
  assert.match(new Intl.DateTimeFormat('en-GB', opts).format(at), /Thu.*08:00/);
  assert.ok(new Intl.DateTimeFormat('ar-QA-u-nu-latn', opts).format(at).length > 0);
});
