const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../Web/scripts/check.js'), 'utf8');

function load() {
  const context = { document: { addEventListener() {} } };
  context.globalThis = context;
  vm.createContext(context);
  vm.runInContext(script, context);
  return context.CheckPage;
}

const CheckPage = load();

function row(overrides = {}) {
  return {
    id: '1',
    scheduleId: '1',
    typeId: '7',
    groups: ['30'],
    capacity: 12,
    approval: true,
    name: 'Room 1',
    location: 'Building A',
    typeName: 'Room',
    next: '',
    search: 'room 1 building a quiet room',
    attributes: { 20: '3', 21: '1' },
    ...overrides,
  };
}

test('parseRoute reads the view of the address fragment', () => {
  assert.deepEqual({ ...CheckPage.parseRoute('') }, { view: 'all' });
  assert.deepEqual({ ...CheckPage.parseRoute('#') }, { view: 'all' });
  assert.deepEqual({ ...CheckPage.parseRoute('#schedule-3') }, { view: 'schedule', scheduleId: '3', typeId: null });
  assert.deepEqual(
    { ...CheckPage.parseRoute('#schedule-3-type-0') },
    { view: 'schedule', scheduleId: '3', typeId: '0' }
  );
  assert.deepEqual({ ...CheckPage.parseRoute('#resource-12') }, { view: 'resource', resourceId: '12' });
});

test('parseRoute shows every resource for an unknown fragment', () => {
  assert.deepEqual({ ...CheckPage.parseRoute('#resource-12-type-1') }, { view: 'all' });
  assert.deepEqual({ ...CheckPage.parseRoute('#schedule-x') }, { view: 'all' });
  assert.deepEqual({ ...CheckPage.parseRoute('#main-content') }, { view: 'all' });
});

test('format replaces each placeholder in order', () => {
  assert.equal(CheckPage.format('Showing %s–%s of %s', 1, 25, 40), 'Showing 1–25 of 40');
  assert.equal(CheckPage.format('%s resources'), ' resources');
});

test('matches lets every row pass without filters', () => {
  assert.equal(CheckPage.matches(row(), { attributes: {} }), true);
  assert.equal(CheckPage.matches(row(), { search: '', schedule: '', type: '', capacity: '', approval: '' }), true);
});

test('matches applies each filter', () => {
  const cases = [
    [{ search: 'QUIET' }, true],
    [{ search: 'lathe' }, false],
    [{ schedule: '2' }, false],
    [{ type: '7' }, true],
    [{ type: '0' }, false],
    [{ group: '30' }, true],
    [{ group: '31' }, false],
    [{ capacity: '12' }, true],
    [{ capacity: '13' }, false],
    [{ approval: '1' }, true],
    [{ approval: '0' }, false],
    [{ attributes: { 20: { value: '3', match: 'exact' } } }, true],
    [{ attributes: { 20: { value: '33', match: 'exact' } } }, false],
    [{ attributes: { 21: { value: '1', match: 'exact' } } }, true],
  ];
  cases.forEach(([filters, expected]) => {
    assert.equal(CheckPage.matches(row(), filters), expected, JSON.stringify(filters));
  });
});

test('matches leaves out rows without a capacity for a minimum capacity', () => {
  assert.equal(CheckPage.matches(row({ capacity: null }), { capacity: '0' }), false);
});

test('searchable leaves out accents, case and extra spaces', () => {
  assert.equal(CheckPage.searchable('  Salón\u00a0de   REUNIONES '), 'salon de reuniones');
  assert.equal(CheckPage.searchable(undefined), '');
});

test('matches finds a resource whatever the accents and the case', () => {
  const room = row({ search: CheckPage.searchable('Salón de reuniones Edificio Ñandú') });
  assert.equal(CheckPage.matches(room, { search: 'salon' }), true);
  assert.equal(CheckPage.matches(room, { search: 'SALÓN DE' }), true);
  assert.equal(CheckPage.matches(room, { search: 'ñandu' }), true);
  assert.equal(CheckPage.matches(room, { search: 'proyector' }), false);
});

test('matches finds part of a text attribute', () => {
  const filters = { attributes: { 20: { value: 'uild', match: 'contains' } } };
  assert.equal(CheckPage.matches(row({ attributes: { 20: 'Building B' } }), filters), true);
  assert.equal(CheckPage.matches(row({ attributes: {} }), filters), false);
});

test('compareRows orders by name with numbers in order', () => {
  const rows = [row({ name: 'Room 10' }), row({ name: 'room 9' }), row({ name: 'Lathe' })];
  assert.deepEqual(
    rows.sort(CheckPage.compareRows('name')).map((r) => r.name),
    ['Lathe', 'room 9', 'Room 10']
  );
});

test('compareRows puts rows without the value last', () => {
  const rows = [row({ name: 'B', capacity: null }), row({ name: 'A', capacity: 20 }), row({ name: 'C', capacity: 4 })];
  assert.deepEqual(
    rows.sort(CheckPage.compareRows('capacity')).map((r) => r.name),
    ['C', 'A', 'B']
  );

  const byLocation = [row({ name: 'A', location: '' }), row({ name: 'B', location: 'Hall' })];
  assert.deepEqual(
    byLocation.sort(CheckPage.compareRows('location')).map((r) => r.name),
    ['B', 'A']
  );
});

test('compareRows orders by the next reservable slot, rows without one last', () => {
  const rows = [
    row({ name: 'A', next: '' }),
    row({ name: 'B', next: '2027-01-02 08:00' }),
    row({ name: 'C', next: '2026-12-31 14:00' }),
    row({ name: 'D', next: '2026-12-31 14:00' }),
  ];
  assert.deepEqual(
    rows.sort(CheckPage.compareRows('next')).map((r) => r.name),
    ['C', 'D', 'B', 'A']
  );
});

test('pageRange keeps the page in range', () => {
  assert.deepEqual({ ...CheckPage.pageRange(60, 1) }, { first: 1, last: 25, page: 1, pages: 3 });
  assert.deepEqual({ ...CheckPage.pageRange(60, 3) }, { first: 51, last: 60, page: 3, pages: 3 });
  assert.deepEqual({ ...CheckPage.pageRange(60, 9) }, { first: 51, last: 60, page: 3, pages: 3 });
  assert.deepEqual({ ...CheckPage.pageRange(0, 0) }, { first: 0, last: 0, page: 1, pages: 1 });
});
