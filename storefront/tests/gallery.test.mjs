import test from 'node:test';
import assert from 'node:assert/strict';
import { galleryFor } from '../src/lib/galleryCore.ts';

const img = (id, variant_id = null) => ({ id, variant_id });
const photos = [img('1L-a', 'single-1l'), img('1L-b', 'single-1l'), img('2L-a', 'single-2l'), img('2L-b', 'single-2l')];

test('an option with its own photos shows only those', () => {
  assert.deepEqual(galleryFor(photos, { id: 'single-2l', photo_variant_id: 'single-2l' }).map((i) => i.id), ['2L-a', '2L-b']);
});

test('a box option without photos shows the same size in the single pack', () => {
  assert.deepEqual(galleryFor(photos, { id: 'box-1l', photo_variant_id: 'single-1l' }).map((i) => i.id), ['1L-a', '1L-b']);
  assert.deepEqual(galleryFor(photos, { id: 'box-2l', photo_variant_id: 'single-2l' }).map((i) => i.id), ['2L-a', '2L-b']);
});

test('photos shared by the whole product always show', () => {
  const withShared = [img('cover'), ...photos];
  assert.deepEqual(galleryFor(withShared, { id: 'box-1l', photo_variant_id: 'single-1l' }).map((i) => i.id), ['cover', '1L-a', '1L-b']);
});

test('no match, no option or an older server: every photo', () => {
  assert.equal(galleryFor(photos, { id: 'box-3l', photo_variant_id: null }).length, 4);
  assert.equal(galleryFor(photos, null).length, 4);
  // Before the server sends photo_variant_id the option's own id is used, as before.
  assert.deepEqual(galleryFor(photos, { id: 'single-1l' }).map((i) => i.id), ['1L-a', '1L-b']);
});
