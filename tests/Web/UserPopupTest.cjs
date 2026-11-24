const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../Web/scripts/userPopup.js'), 'utf8');

class FakeElement {
  constructor(document, tagName, attributes = {}) {
    this.document = document;
    this.tagName = tagName.toUpperCase();
    this.attributes = { ...attributes };
    this.dataset = {};
    this.children = [];
    this.listeners = {};
    this.innerHTML = '';
  }

  getAttribute(name) {
    return Object.hasOwn(this.attributes, name) ? this.attributes[name] : null;
  }

  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }

  removeAttribute(name) {
    delete this.attributes[name];
  }

  addEventListener(type, listener) {
    (this.listeners[type] ||= []).push(listener);
  }

  contains(target) {
    return target === this || this.children.some((child) => child.contains(target));
  }

  querySelector(selector) {
    return this.querySelectorAll(selector)[0] || null;
  }

  querySelectorAll(selector) {
    return this.children.flatMap((child) => [
      ...(child.matches(selector) ? [child] : []),
      ...child.querySelectorAll(selector),
    ]);
  }

  matches(selector) {
    if (selector === '.popover-body') {
      return this.attributes.class === 'popover-body';
    }
    return this.tagName === 'A' && selector.includes('a[href]');
  }

  focus() {
    this.document.activeElement = this;
  }

  dispatch(type, properties = {}) {
    const event = {
      type,
      target: this,
      defaultPrevented: false,
      preventDefault() {
        this.defaultPrevented = true;
      },
      ...properties,
    };
    for (const listener of this.listeners[type] || []) {
      listener(event);
    }
    for (const listener of this.document.listeners[type] || []) {
      listener(event);
    }
    return event;
  }
}

function createPage({ responses = [], messages = null } = {}) {
  const document = {
    listeners: {},
    elementsById: {},
    activeElement: null,
    addEventListener(type, listener) {
      (this.listeners[type] ||= []).push(listener);
    },
    getElementById(id) {
      return this.elementsById[id] || null;
    },
    querySelectorAll() {
      return [];
    },
  };
  if (messages) {
    document.elementsById.popoverEditMessages = { dataset: messages };
  }

  const popovers = [];
  let nextTipId = 1;

  class Popover {
    constructor(element, config) {
      this.element = element;
      this.config = config;
      this.content = config.content;
      this.showCalls = 0;
      this.tip = null;
      popovers.push(this);
    }

    setContent(content) {
      this.content = content['.popover-body'];
      if (this.tip) {
        // Bootstrap re-shows an open popover when its content changes
        this.show();
      }
    }

    show() {
      this.showCalls++;
      if (this.showCalls > 1 && this.tip) {
        // Bootstrap 5.3 hides a manual popover that is shown again while open
        this.hide();
        return;
      }
      const tip = new FakeElement(document, 'div', { id: `popover${nextTipId++}` });
      const body = new FakeElement(document, 'div', { class: 'popover-body' });
      body.innerHTML = this.content;
      tip.children.push(body);
      this.tip = tip;
      document.elementsById[tip.attributes.id] = tip;
      this.element.setAttribute('aria-describedby', tip.attributes.id);
    }

    hide() {
      if (this.tip) {
        delete document.elementsById[this.tip.attributes.id];
      }
      this.tip = null;
      this.element.removeAttribute('aria-describedby');
    }

    update() {}

    get body() {
      return this.tip ? this.tip.querySelector('.popover-body') : null;
    }
  }

  const fetchCalls = [];
  const pendingResponses = [...responses];
  function fetch(url, options) {
    fetchCalls.push({ url, options });
    const response = pendingResponses.shift();
    if (response instanceof Error) {
      return Promise.reject(response);
    }
    return Promise.resolve({
      ok: response.ok !== false,
      status: response.status || 200,
      text: () => Promise.resolve(response.body || ''),
    });
  }

  class Element {}
  Object.setPrototypeOf(FakeElement.prototype, Element.prototype);

  const window = {};
  const context = {
    AbortController,
    Element,
    Map,
    bootstrap: { Popover },
    document,
    fetch,
    window,
  };
  vm.runInNewContext(script, context);

  function addUser(userId, tagName = 'a') {
    const element = new FakeElement(document, tagName, { href: '#', 'data-userid': userId });
    window.bindUserDetails([element]);
    return element;
  }

  return { addUser, document, fetchCalls, popovers, window };
}

function flush() {
  return new Promise((resolve) => setImmediate(resolve));
}

test('loaded details replace the loading message without hiding the popover', async () => {
  const page = createPage({ responses: [{ body: '<div class="user-details-popup">Jane</div>\n' }] });
  const name = page.addUser('7');

  const click = name.dispatch('click');
  assert.equal(click.defaultPrevented, true);

  const [popover] = page.popovers;
  assert.match(popover.body.innerHTML, /role="status"/);
  assert.match(popover.body.innerHTML, /Working\.\.\./);
  assert.equal(page.fetchCalls[0].url, 'ajax/user_details.php?uid=7');

  await flush();

  assert.ok(popover.tip, 'the popover stays open after the details load');
  assert.equal(popover.showCalls, 1);
  assert.equal(popover.body.innerHTML, '<div class="user-details-popup">Jane</div>');
  assert.equal(name.getAttribute('aria-expanded'), 'true');
});

test('a second click closes the popover and a third reuses the cached details', async () => {
  const page = createPage({ responses: [{ body: '<div>Jane</div>' }] });
  const name = page.addUser('7');
  const [popover] = page.popovers;

  name.dispatch('click');
  await flush();
  name.dispatch('click');

  assert.equal(popover.tip, null);
  assert.equal(name.getAttribute('aria-expanded'), 'false');

  name.dispatch('click');

  assert.equal(page.fetchCalls.length, 1);
  assert.equal(popover.body.innerHTML, '<div>Jane</div>');
});

test('the name is announced as a button that opens with Space', () => {
  const page = createPage({ responses: [{ body: '<div>Jane</div>' }] });
  const name = page.addUser('7');

  assert.equal(name.getAttribute('role'), 'button');
  assert.equal(name.getAttribute('aria-expanded'), 'false');

  const space = name.dispatch('keydown', { key: ' ' });

  assert.equal(space.defaultPrevented, true);
  assert.equal(name.getAttribute('aria-expanded'), 'true');
});

test('a native button keeps its own role and Space behaviour', () => {
  const page = createPage({ responses: [{ body: '<div>Jane</div>' }] });
  const name = page.addUser('7', 'button');

  assert.equal(name.getAttribute('role'), null);
  assert.equal(name.dispatch('keydown', { key: ' ' }).defaultPrevented, false);
});

test('an element is bound only once', () => {
  const page = createPage({ responses: [{ body: '<div>Jane</div>' }] });
  const name = page.addUser('7');

  page.window.bindUserDetails([name]);

  assert.equal(page.popovers.length, 1);
  assert.equal(name.dataset.userDetailsBound, '1');
});

test('an empty response closes the popover and later clicks do nothing', async () => {
  const page = createPage({ responses: [{ body: '  \n' }] });
  const name = page.addUser('7');
  const [popover] = page.popovers;

  name.dispatch('click');
  await flush();

  assert.equal(popover.tip, null);
  assert.equal(name.getAttribute('aria-expanded'), 'false');

  name.dispatch('click');

  assert.equal(popover.tip, null);
  assert.equal(page.fetchCalls.length, 1);
});

test('a failed request shows the translated message escaped', async () => {
  const page = createPage({
    responses: [{ ok: false, status: 500 }],
    messages: { working: 'Cargando...', connectionError: 'Error <al> cargar' },
  });
  const name = page.addUser('7');
  const [popover] = page.popovers;

  name.dispatch('click');
  assert.match(popover.body.innerHTML, /Cargando\.\.\./);
  await flush();

  assert.ok(popover.tip);
  assert.match(popover.body.innerHTML, /role="alert"/);
  assert.match(popover.body.innerHTML, /Error &lt;al&gt; cargar/);
});

test('opening another name closes the open popover', async () => {
  const page = createPage({ responses: [{ body: '<div>Jane</div>' }, { body: '<div>John</div>' }] });
  const jane = page.addUser('7');
  const john = page.addUser('8');

  jane.dispatch('click');
  await flush();
  john.dispatch('click');
  await flush();

  assert.equal(page.popovers[0].tip, null);
  assert.equal(jane.getAttribute('aria-expanded'), 'false');
  assert.equal(page.popovers[1].body.innerHTML, '<div>John</div>');
});

test('a click outside the name and the popover closes it', async () => {
  const page = createPage({ responses: [{ body: '<div>Jane</div>' }] });
  const name = page.addUser('7');
  const [popover] = page.popovers;
  name.dispatch('click');
  await flush();

  const inside = popover.body;
  for (const listener of page.document.listeners.click) {
    listener({ target: inside });
  }
  assert.ok(popover.tip, 'a click inside the popover keeps it open');

  const outside = new FakeElement(page.document, 'div');
  for (const listener of page.document.listeners.click) {
    listener({ target: outside });
  }
  assert.equal(popover.tip, null);
});

test('Escape closes the popover and returns focus from inside it to the name', async () => {
  const page = createPage({ responses: [{ body: '<div>Jane</div>' }] });
  const name = page.addUser('7');
  const [popover] = page.popovers;
  name.dispatch('click');
  await flush();

  const link = new FakeElement(page.document, 'a', { href: 'mailto:jane@example.com' });
  popover.body.children.push(link);
  link.focus();
  link.dispatch('keydown', { key: 'Escape' });

  assert.equal(popover.tip, null);
  assert.equal(page.document.activeElement, name);
});

test('Tab moves between the name and the links of the popover', async () => {
  const page = createPage({ responses: [{ body: '<div>Jane</div>' }] });
  const name = page.addUser('7');
  const [popover] = page.popovers;
  name.dispatch('click');
  await flush();

  const email = new FakeElement(page.document, 'a', { href: 'mailto:jane@example.com' });
  const phone = new FakeElement(page.document, 'a', { href: 'tel:123' });
  popover.body.children.push(email, phone);

  name.focus();
  assert.equal(name.dispatch('keydown', { key: 'Tab' }).defaultPrevented, true);
  assert.equal(page.document.activeElement, email);

  assert.equal(email.dispatch('keydown', { key: 'Tab', shiftKey: true }).defaultPrevented, true);
  assert.equal(page.document.activeElement, name);

  phone.focus();
  // The browser then moves on from the name to the next element
  assert.equal(phone.dispatch('keydown', { key: 'Tab' }).defaultPrevented, false);
  assert.equal(page.document.activeElement, name);
  assert.equal(popover.tip, null);
});

test('focus leaving the name and the popover closes it', async () => {
  const page = createPage({ responses: [{ body: '<div>Jane</div>' }] });
  const name = page.addUser('7');
  const [popover] = page.popovers;
  name.dispatch('click');
  await flush();

  const elsewhere = new FakeElement(page.document, 'input');
  for (const listener of page.document.listeners.focusin) {
    listener({ target: elsewhere });
  }

  assert.equal(popover.tip, null);
});
