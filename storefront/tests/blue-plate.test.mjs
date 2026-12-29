import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { PLATE_MAX, plateComplete, plateDigits, plateLine, plateMissing, plateNumber, plateOutOfRange } from '../src/lib/bluePlate.ts';
import { en } from '../src/locales/en.ts';
import { ar } from '../src/locales/ar.ts';

// Qatar's blue plate: zone 1–99, street 1–999, building 1–9999, the same rules as the server (docs/api/BLUE_PLATE.md).

test('Arabic and Persian digits become 0-9 and anything else is dropped as it is typed', () => {
  assert.equal(plateDigits('٤٥', 'zone_number'), '45');
  assert.equal(plateDigits('۸۲۰', 'street_number'), '820');
  assert.equal(plateDigits(' 12a-', 'building_number'), '12');
  assert.equal(plateDigits('zone', 'zone_number'), '');
  // Never longer than the number allows (plus room for leading zeros the server drops).
  assert.equal(plateDigits('123456789', 'zone_number').length, 4);
});

test('leading zeros go, the way the server saves the number', () => {
  assert.equal(plateNumber('045'), '45');
  assert.equal(plateNumber('0'), '0');
  assert.equal(plateNumber(''), '');
});

test('each number has its range, and an empty box is not an error by itself', () => {
  assert.deepEqual(PLATE_MAX, { zone_number: 99, street_number: 999, building_number: 9999 });
  for (const [v, f, bad] of [['45', 'zone_number', false], ['99', 'zone_number', false], ['100', 'zone_number', true], ['0', 'zone_number', true], ['00', 'zone_number', true],
    ['999', 'street_number', false], ['1000', 'street_number', true], ['9999', 'building_number', false], ['10000', 'building_number', true], ['', 'zone_number', false], ['0045', 'zone_number', false]]) {
    assert.equal(plateOutOfRange(v, f), bad, `${f}=${v}`);
  }
});

test('once one number is typed the other two are asked for', () => {
  assert.deepEqual(plateMissing({ zone_number: '', street_number: '', building_number: '' }), []);
  assert.deepEqual(plateMissing({ zone_number: '45', street_number: '', building_number: '' }), ['street_number', 'building_number']);
  assert.equal(plateComplete({ zone_number: '45', street_number: '820', building_number: '12' }), true);
  assert.equal(plateComplete({ zone_number: '145', street_number: '820', building_number: '12' }), false);
});

test('the driver line reads "Zone 45 · Street 820 · Building 12" in either language, and nothing without a plate', () => {
  const w = (d) => ({ zone: d['address.zone'], street: d['address.street'], building: d['address.building'], unit: d['address.unit_short'] });
  assert.equal(plateLine({ zone: '45', street: '820', building: '12', unit: null }, w(en)), 'Zone 45 · Street 820 · Building 12');
  assert.equal(plateLine({ zone: '45', street: '820', building: '12', unit: '3' }, w(en)), 'Zone 45 · Street 820 · Building 12 · Unit 3');
  assert.match(plateLine({ zone: '45', street: '820', building: '12', unit: null }, w(ar)), /^\S+ 45 · \S+ 820 · \S+ 12$/);
  assert.equal(plateLine(null, w(en)), '');
  assert.equal(plateLine(undefined, w(en)), '');
});

test('every plate word exists in English and Arabic, and the range message names both numbers', () => {
  for (const k of ['address.plate_title', 'address.plate_hint', 'address.plate_range', 'address.optional', 'address.unit_short', 'address.unit_ph']) {
    assert.ok(en[k] && ar[k], k);
  }
  for (const d of [en, ar]) assert.ok(d['address.plate_range'].includes('{field}') && d['address.plate_range'].includes('{max}'));
});

const SRC = join(fileURLToPath(new URL('..', import.meta.url)), 'src');
test('the address form draws the plate, and the order page shows it on the delivery card only', () => {
  const form = readFileSync(join(SRC, 'components/AddressForm.tsx'), 'utf8');
  assert.match(form, /<BluePlateFields required/);
  assert.match(form, /plateNumber\(v\.zone_number\)/);
  const parts = readFileSync(join(SRC, 'components/OrderParts.tsx'), 'utf8');
  assert.match(parts, /\{f\.type !== 'pickup' && <BluePlateLine plate=\{o\.address\?\.blue_plate\}/);
});
