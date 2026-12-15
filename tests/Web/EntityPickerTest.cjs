const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../Web/scripts/admin/entity-picker.js'), 'utf8');
const document = {
  createElement() {
    return {
      children: [],
      dataset: {},
      append(...children) {
        this.children.push(...children);
      },
    };
  },
};
const { EntityPicker, EntitySelectionField } = vm.runInNewContext(
  `${script}\n({ EntityPicker, EntitySelectionField })`,
  { document }
);

test('the filter ignores case and accents', () => {
  const name = EntityPicker.normalize('  José Núñez ');

  assert.equal(name, 'jose nunez');
  assert.ok(EntityPicker.matches(name, EntityPicker.normalize('JOSÉ')));
  assert.ok(EntityPicker.matches(name, EntityPicker.normalize('nunez')));
});

test('every word of the filter must match, in any order', () => {
  const name = EntityPicker.normalize('Sala de reuniones 3');

  assert.ok(EntityPicker.matches(name, 'reuniones sala'));
  assert.ok(!EntityPicker.matches(name, 'reuniones 4'));
  assert.ok(EntityPicker.matches(name, ''));
});

test('the picker ticks the chosen entities and keeps those the list lacks', () => {
  const picker = Object.create(EntityPicker.prototype);
  picker.list = {
    replaceChildren(...rows) {
      this.rows = rows;
    },
    querySelectorAll() {
      return this.rows.map((row) => row.children[0]).filter((checkbox) => checkbox.checked);
    },
  };
  picker.applyButton = {};
  picker.applyFilter = () => {};
  picker.updateCount = () => {};

  picker.showItems(
    [
      { id: '1', name: 'Alpha' },
      { id: '2', name: 'Beta' },
      { id: '3', name: 'Gamma' },
    ],
    // Beta is listed; 9 was chosen before and is no longer listed
    [
      { id: '9', name: 'Retired room' },
      { id: '2', name: 'Beta' },
    ]
  );

  const checkboxes = picker.list.rows.map((row) => row.children[0]);
  assert.deepEqual(
    checkboxes.map((checkbox) => checkbox.checked),
    [false, true, false]
  );

  // The user unticks Beta and ticks Gamma and Alpha
  checkboxes[1].checked = false;
  checkboxes[2].checked = true;
  checkboxes[0].checked = true;

  // The objects come from the vm context: compare them as plain data
  assert.deepEqual(JSON.parse(JSON.stringify(picker.selection())), [
    { id: '1', name: 'Alpha' },
    { id: '3', name: 'Gamma' },
    { id: '9', name: 'Retired room' },
  ]);
});

test('a field submits one hidden input per chosen entity and shows their names', () => {
  const button = {
    replaceChildren(...children) {
      this.children = children;
    },
  };
  const inputs = {
    dataset: { formName: 'ATTRIBUTE_ENTITY[]' },
    replaceChildren(...children) {
      this.children = children;
    },
  };
  const field = new EntitySelectionField({ button, inputs, allText: 'All' });

  assert.equal(button.textContent, 'All');
  assert.deepEqual(inputs.children, []);

  field.set([
    { id: '4', name: 'Projector' },
    { id: '7', name: 'Laptop' },
  ]);

  // One line per name, with a comma between them for screen readers only
  assert.deepEqual(
    button.children.map((line) => [
      line.className,
      line.textContent,
      line.children.map((separator) => [separator.className, separator.textContent]),
    ]),
    [
      ['d-block', 'Projector', [['visually-hidden', ',']]],
      ['d-block', 'Laptop', []],
    ]
  );
  assert.deepEqual(
    inputs.children.map((input) => [input.type, input.name, input.value]),
    [
      ['hidden', 'ATTRIBUTE_ENTITY[]', '4'],
      ['hidden', 'ATTRIBUTE_ENTITY[]', '7'],
    ]
  );

  field.clear();
  assert.equal(button.textContent, 'All');
  assert.deepEqual(inputs.children, []);
});
