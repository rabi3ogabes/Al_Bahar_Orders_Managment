import test from 'node:test';
import assert from 'node:assert/strict';
import { categoryColumns } from '../src/lib/homeGrid.ts';

test('category tiles never leave one tile alone on the last row', () => {
  assert.equal(categoryColumns(2), 'lg:grid-cols-2');
  assert.equal(categoryColumns(3), 'lg:grid-cols-3');
  assert.equal(categoryColumns(4), 'lg:grid-cols-4');
  assert.equal(categoryColumns(5), 'lg:grid-cols-5');
  assert.equal(categoryColumns(6), 'lg:grid-cols-3 xl:grid-cols-6');
  assert.equal(categoryColumns(10), 'lg:grid-cols-5');
  assert.equal(categoryColumns(1), 'lg:grid-cols-2');
});
