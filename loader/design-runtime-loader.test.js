'use strict';
// Tests of the runtime loader against a small DOM stand-in (no jsdom):  node --test  (in this folder)
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const path = require('path');
const loader = require('./design-runtime-loader');

// ---- DOM stand-in: just what the loader uses
class FakeNode {
  constructor() {
    this.parentNode = null;
    this.childNodes = [];
  }
  appendChild(node) {
    if (node instanceof FakeFragment) {
      for (const child of [...node.childNodes]) this.appendChild(child);
      return node;
    }
    if (node.parentNode) node.parentNode.removeChild(node);
    node.parentNode = this;
    this.childNodes.push(node);
    return node;
  }
  removeChild(node) {
    const index = this.childNodes.indexOf(node);
    if (index < 0) throw new Error('not a child');
    this.childNodes.splice(index, 1);
    node.parentNode = null;
    return node;
  }
  get children() {
    return this.childNodes.filter(node => node instanceof FakeElement);
  }
  get textContent() {
    return this.childNodes.map(node => node.textContent).join('');
  }
  set textContent(text) {
    for (const child of this.childNodes) child.parentNode = null;
    this.childNodes = [];
    if (text !== '') this.appendChild(new FakeText(String(text)));
  }
  querySelectorAll(selector) {
    const match = /^([a-z]+)\[([a-z-]+)\]$/.exec(selector);
    if (!match) throw new Error(`selector not supported by the stand-in: ${selector}`);
    const found = [];
    const visit = node => {
      for (const child of node.childNodes) {
        if (child instanceof FakeElement) {
          if (child.localName === match[1] && child.hasAttribute(match[2])) found.push(child);
          visit(child);
        }
      }
    };
    visit(this);
    return found;
  }
  cloneNode(deep) {
    const copy = this.shallowCopy();
    if (deep) for (const child of this.childNodes) copy.appendChild(child.cloneNode(true));
    return copy;
  }
}
class FakeText extends FakeNode {
  constructor(text) {
    super();
    this.text = text;
  }
  get textContent() {
    return this.text;
  }
  shallowCopy() {
    return new FakeText(this.text);
  }
}
class FakeFragment extends FakeNode {
  shallowCopy() {
    return new FakeFragment();
  }
}
class FakeElement extends FakeNode {
  constructor(localName) {
    super();
    this.localName = localName;
    this.attributes = new Map();
    if (localName === 'template') this.content = new FakeFragment();
  }
  getAttribute(name) {
    return this.attributes.has(name) ? this.attributes.get(name) : null;
  }
  setAttribute(name, value) {
    this.attributes.set(name, String(value));
  }
  hasAttribute(name) {
    return this.attributes.has(name);
  }
  removeAttribute(name) {
    this.attributes.delete(name);
  }
  replaceWith(node) {
    const parent = this.parentNode;
    const index = parent.childNodes.indexOf(this);
    parent.childNodes[index] = node;
    node.parentNode = parent;
    this.parentNode = null;
  }
  shallowCopy() {
    const copy = new FakeElement(this.localName);
    for (const [name, value] of this.attributes) copy.setAttribute(name, value);
    if (this.content) for (const child of this.content.childNodes) copy.content.appendChild(child.cloneNode(true));
    return copy;
  }
  set innerHTML(value) {
    throw new Error('innerHTML must not be used');
  }
}
class FakeDocument extends FakeNode {
  constructor() {
    super();
    this.documentElement = this.appendChild(new FakeElement('html'));
    this.body = this.documentElement.appendChild(new FakeElement('body'));
    this.readyState = 'complete';
    this.listeners = {};
  }
  createElement(name) {
    return new FakeElement(name);
  }
  importNode(node, deep) {
    return node.cloneNode(deep);
  }
  addEventListener(type, listener) {
    (this.listeners[type] = this.listeners[type] || []).push(listener);
  }
}
const fakeWindow = runtime => ({ DesignStudioRuntime: runtime, setTimeout, clearTimeout });

/** <div data-design-component=name …attributes> with children */
const mountPoint = (name, attributes = {}, children = []) => {
  const element = new FakeElement('div');
  element.setAttribute('data-design-component', name);
  for (const [attribute, value] of Object.entries(attributes)) element.setAttribute(attribute, value);
  for (const child of children) element.appendChild(child);
  return element;
};
const slotTemplate = (slotName, children) => {
  const template = new FakeElement('template');
  template.setAttribute('data-design-slot', slotName);
  for (const child of children) template.content.appendChild(child);
  return template;
};
const problemBoxes = document => document.querySelectorAll('span[data-design-component-problem]');
const boardMarks = document => ({
  ready: document.documentElement.getAttribute('data-design-board-ready'),
  failedMounts: document.documentElement.getAttribute('data-design-failed-mounts'),
});

/** A runtime that renders "<name> ok" and puts its slots' content into the element. */
const renderingRuntime = (delays = {}) => ({
  contract: 1,
  requests: [],
  mount(element, request) {
    this.requests.push(request);
    return new Promise(resolve =>
      setTimeout(() => {
        element.textContent = `${request.name} ok`;
        for (const fragment of Object.values(request.slots)) element.appendChild(fragment);
        resolve();
      }, delays[request.name] ?? 1)
    );
  },
});

// ---- storage stand-ins
test('local and session storage are separate, in memory, string valued', () => {
  const window = {};
  const document = new FakeDocument();
  loader.installStandIns(window, document);
  window.localStorage.setItem('a', 1);
  window.localStorage.setItem('b', { toString: () => 'two' });
  assert.strictEqual(window.localStorage.getItem('a'), '1');
  assert.strictEqual(window.localStorage.getItem('b'), 'two');
  assert.strictEqual(window.localStorage.getItem('missing'), null);
  assert.strictEqual(window.localStorage.length, 2);
  assert.strictEqual(window.localStorage.key(1), 'b');
  assert.strictEqual(window.localStorage.key(5), null);
  assert.strictEqual(window.sessionStorage.length, 0);
  window.sessionStorage.setItem('a', 'session');
  assert.strictEqual(window.localStorage.getItem('a'), '1');
  window.localStorage.removeItem('a');
  assert.strictEqual(window.localStorage.getItem('a'), null);
  window.localStorage.clear();
  assert.strictEqual(window.localStorage.length, 0);
  assert.strictEqual(window.sessionStorage.getItem('a'), 'session');
});

test('cookie stand-in keeps name=value, ignores attributes, removes on past expiry or max-age=0', () => {
  const document = new FakeDocument();
  loader.installStandIns({}, document);
  assert.strictEqual(document.cookie, '');
  document.cookie = 'a=b; path=/; SameSite=Lax';
  document.cookie = 'c=d; expires=Fri, 31 Dec 2100 23:59:59 GMT';
  assert.strictEqual(document.cookie, 'a=b; c=d');
  document.cookie = 'a=changed';
  assert.strictEqual(document.cookie, 'a=changed; c=d');
  document.cookie = 'a=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
  assert.strictEqual(document.cookie, 'c=d');
  document.cookie = 'c=d; max-age=0';
  assert.strictEqual(document.cookie, '');
  document.cookie = 'e=f; max-age=60; expires=Thu, 01 Jan 1970 00:00:00 GMT';
  assert.strictEqual(document.cookie, 'e=f');
});

test('ready timeout from the script, default when absent or invalid', () => {
  assert.strictEqual(loader.readReadyTimeout({ dataset: { designReadyTimeout: '2500' } }), 2500);
  assert.strictEqual(loader.readReadyTimeout({ dataset: {} }), 10000);
  assert.strictEqual(loader.readReadyTimeout({ dataset: { designReadyTimeout: 'soon' } }), 10000);
  assert.strictEqual(loader.readReadyTimeout({ dataset: { designReadyTimeout: '-5' } }), 10000);
  assert.strictEqual(loader.readReadyTimeout(null), 10000);
});

// ---- the mount request
test('request: variant and example null when absent, props parsed, no slots', () => {
  const document = new FakeDocument();
  const element = mountPoint('review-card', { 'data-design-props': '{"stars":4,"text":"<b>x</b>"}' });
  assert.deepStrictEqual(loader.buildMountRequest(element, document), {
    name: 'review-card',
    variant: null,
    example: null,
    props: { stars: 4, text: '<b>x</b>' },
    slots: {},
  });
  const withAll = mountPoint('review-card', { 'data-design-variant': 'compact', 'data-design-example': 'long-text' });
  const request = loader.buildMountRequest(withAll, document);
  assert.strictEqual(request.variant, 'compact');
  assert.strictEqual(request.example, 'long-text');
  assert.strictEqual(request.props, null);
});

test('request: props that are not a JSON object fail', () => {
  const document = new FakeDocument();
  for (const props of ['[1,2]', 'null', '"text"', '{not json', '4']) {
    assert.throws(() => loader.buildMountRequest(mountPoint('x', { 'data-design-props': props }), document), {
      message: 'props are not a JSON object',
    });
  }
});

test('request: direct slot templates become fragments and leave the element', () => {
  const document = new FakeDocument();
  const label = new FakeElement('b');
  label.textContent = 'Title';
  const nestedTemplate = slotTemplate('inner', [new FakeText('deep')]);
  const inner = new FakeElement('section');
  inner.appendChild(nestedTemplate);
  const element = mountPoint('panel', {}, [
    slotTemplate('default', [new FakeText('body text')]),
    slotTemplate('header', [label]),
    inner,
  ]);
  const request = loader.buildMountRequest(element, document);
  assert.deepStrictEqual(Object.keys(request.slots), ['default', 'header']);
  assert.ok(request.slots.default instanceof FakeFragment);
  assert.strictEqual(request.slots.default.textContent, 'body text');
  assert.strictEqual(request.slots.header.textContent, 'Title');
  // the templates are gone, a template that is not a direct child stays
  assert.deepStrictEqual(element.children.map(child => child.localName), ['section']);
  assert.strictEqual(inner.children[0], nestedTemplate);
});

// ---- mounting a board
test('no runtime, wrong contract, missing mount: every mount point fails with that reason', async () => {
  const cases = [
    [undefined, 'no DesignStudioRuntime'],
    [{ contract: 2, mount() {} }, 'runtime contract 2, expected 1'],
    [{ contract: 1 }, 'DesignStudioRuntime.mount is missing'],
  ];
  for (const [runtime, reason] of cases) {
    const document = new FakeDocument();
    document.body.appendChild(mountPoint('a'));
    document.body.appendChild(mountPoint('b'));
    const failed = await loader.mountBoard(fakeWindow(runtime), document, 1000);
    assert.strictEqual(failed, 2);
    assert.deepStrictEqual(problemBoxes(document).map(box => box.textContent), [`Component "a": ${reason}`, `Component "b": ${reason}`]);
    assert.deepStrictEqual(boardMarks(document), { ready: 'failed', failedMounts: '2' });
  }
});

test('a rejected mount becomes the marked box (text, not markup); the other mount succeeds', async () => {
  const document = new FakeDocument();
  const good = document.body.appendChild(mountPoint('good'));
  document.body.appendChild(mountPoint('bad'));
  const runtime = {
    contract: 1,
    mount(element, request) {
      if (request.name === 'bad') return Promise.reject(new Error('<img src=x onerror=alert(1)> ' + 'x'.repeat(400)));
      element.textContent = 'rendered';
      return Promise.resolve();
    },
  };
  const failed = await loader.mountBoard(fakeWindow(runtime), document, 1000);
  assert.strictEqual(failed, 1);
  assert.strictEqual(good.textContent, 'rendered');
  assert.strictEqual(good.parentNode, document.body);
  const [box] = problemBoxes(document);
  assert.strictEqual(box.localName, 'span');
  assert.strictEqual(box.getAttribute('data-design-component-problem'), 'mount-failed');
  assert.strictEqual(box.getAttribute('style'), loader.PROBLEM_STYLE);
  assert.ok(box.textContent.startsWith('Component "bad": <img src=x onerror=alert(1)> '));
  assert.strictEqual(box.textContent.length, 'Component "bad": '.length + 300);
  assert.strictEqual(box.childNodes.length, 1);
  assert.ok(box.childNodes[0] instanceof FakeText);
  assert.deepStrictEqual(boardMarks(document), { ready: 'failed', failedMounts: '1' });
});

test('a synchronous throw, a non-promise return, a non-Error rejection and bad props fail', async () => {
  const document = new FakeDocument();
  document.body.appendChild(mountPoint('throws'));
  document.body.appendChild(mountPoint('plain'));
  document.body.appendChild(mountPoint('string'));
  document.body.appendChild(mountPoint('props', { 'data-design-props': '[]' }));
  const runtime = {
    contract: 1,
    mount(element, request) {
      if (request.name === 'throws') throw new Error('boom');
      if (request.name === 'string') return Promise.reject('just text');
      return undefined;
    },
  };
  assert.strictEqual(await loader.mountBoard(fakeWindow(runtime), document, 1000), 4);
  assert.deepStrictEqual(problemBoxes(document).map(box => box.textContent), [
    'Component "throws": boom',
    'Component "plain": mount() did not return a promise',
    'Component "string": just text',
    'Component "props": props are not a JSON object',
  ]);
});

test('a mount point inside slot content is mounted in a later round', async () => {
  const document = new FakeDocument();
  const nested = mountPoint('inner', { 'data-design-example': 'short' });
  document.body.appendChild(mountPoint('outer', {}, [slotTemplate('default', [nested])]));
  const runtime = renderingRuntime();
  const failed = await loader.mountBoard(fakeWindow(runtime), document, 1000);
  assert.strictEqual(failed, 0);
  assert.deepStrictEqual(runtime.requests.map(request => request.name), ['outer', 'inner']);
  assert.strictEqual(runtime.requests[1].example, 'short');
  const mounted = document.querySelectorAll('div[data-design-component]');
  assert.strictEqual(mounted.length, 2);
  assert.strictEqual(mounted[1].textContent, 'inner ok');
  assert.ok(mounted.every(element => element.getAttribute('data-design-mounted') === 'settled'));
  assert.deepStrictEqual(boardMarks(document), { ready: 'ready', failedMounts: '0' });
});

test('a mount point still running carries data-design-mounted="" until it settles', async () => {
  const document = new FakeDocument();
  document.body.appendChild(mountPoint('slow'));
  const runtime = renderingRuntime({ slow: 60 });
  const finished = loader.mountBoard(fakeWindow(runtime), document, 1000);
  await new Promise(resolve => setTimeout(resolve, 10));
  assert.strictEqual(document.querySelectorAll('div[data-design-component]')[0].getAttribute('data-design-mounted'), '');
  assert.strictEqual(await finished, 0);
  assert.strictEqual(document.querySelectorAll('div[data-design-component]')[0].getAttribute('data-design-mounted'), 'settled');
});

test('the time limit marks pending mounts failed; a mount settled in time stays', async () => {
  const document = new FakeDocument();
  document.body.appendChild(mountPoint('fast'));
  document.body.appendChild(mountPoint('slow'));
  const runtime = renderingRuntime({ fast: 1, slow: 400 });
  const failed = await loader.mountBoard(fakeWindow(runtime), document, 150);
  assert.strictEqual(failed, 1);
  assert.deepStrictEqual(problemBoxes(document).map(box => box.textContent), ['Component "slow": did not settle within 0.2 s']);
  assert.strictEqual(document.querySelectorAll('div[data-design-component]')[0].textContent, 'fast ok');
  assert.deepStrictEqual(boardMarks(document), { ready: 'failed', failedMounts: '1' });
  assert.strictEqual(document.querySelectorAll('div[data-design-component]')[0].getAttribute('data-design-mounted'), 'settled');
  await new Promise(resolve => setTimeout(resolve, 400)); // the late resolve changes nothing
  assert.deepStrictEqual(boardMarks(document), { ready: 'failed', failedMounts: '1' });
  assert.strictEqual(problemBoxes(document).length, 1);
});

test('a board without mount points is ready with count 0', async () => {
  const document = new FakeDocument();
  assert.strictEqual(await loader.mountBoard(fakeWindow(undefined), document, 1000), 0);
  assert.deepStrictEqual(boardMarks(document), { ready: 'ready', failedMounts: '0' });
});

test('start waits for DOMContentLoaded while loading and installs the stand-ins at once', async () => {
  const document = new FakeDocument();
  document.readyState = 'loading';
  document.body.appendChild(mountPoint('a'));
  const window = fakeWindow(undefined);
  loader.start(window, document, { dataset: { designReadyTimeout: '1000' } });
  assert.strictEqual(window.localStorage.length, 0);
  assert.strictEqual(document.documentElement.getAttribute('data-design-board-ready'), null);
  window.DesignStudioRuntime = renderingRuntime();
  document.listeners.DOMContentLoaded.forEach(listener => listener());
  await new Promise(resolve => setTimeout(resolve, 20));
  assert.deepStrictEqual(boardMarks(document), { ready: 'ready', failedMounts: '0' });
});

test('a mark the board brings along is removed at once; only the loader marks the board', async () => {
  const document = new FakeDocument();
  document.readyState = 'loading';
  document.documentElement.setAttribute('data-design-board-ready', 'ready');
  document.documentElement.setAttribute('data-design-failed-mounts', '0');
  document.documentElement.setAttribute('data-design-ready-nonce', 'forged-nonce');
  document.body.appendChild(mountPoint('a'));
  const window = fakeWindow(undefined);
  window.__designStudioReadyNonce = 'nonce-of-the-job-1';
  loader.start(window, document, { dataset: { designReadyTimeout: '1000' } });
  assert.deepStrictEqual(boardMarks(document), { ready: null, failedMounts: null });
  assert.strictEqual(document.documentElement.getAttribute('data-design-ready-nonce'), null);
  assert.strictEqual('__designStudioReadyNonce' in window, false, 'the nonce is taken before any runtime script runs');
  window.DesignStudioRuntime = renderingRuntime();
  document.listeners.DOMContentLoaded.forEach(listener => listener());
  await new Promise(resolve => setTimeout(resolve, 20));
  assert.deepStrictEqual(boardMarks(document), { ready: 'ready', failedMounts: '0' });
  assert.strictEqual(document.documentElement.getAttribute('data-design-ready-nonce'), 'nonce-of-the-job-1');
});

test('without a renderer nonce the mark carries none; an invalid nonce is ignored', async () => {
  assert.strictEqual(loader.takeReadyNonce({}), null);
  assert.strictEqual(loader.takeReadyNonce({ __designStudioReadyNonce: '<x>' }), null);
  assert.strictEqual(loader.takeReadyNonce({ __designStudioReadyNonce: 'abcDEF12_-' }), 'abcDEF12_-');
});

test('the file is ASCII only', () => {
  const content = fs.readFileSync(path.join(__dirname, 'design-runtime-loader.js'));
  assert.ok(content.every(byte => byte < 0x80));
});

test('the file can be inlined into a script element', () => {
  const content = fs.readFileSync(path.join(__dirname, 'design-runtime-loader.js'), 'utf8');
  assert.doesNotMatch(content, /<\/script/i);
  assert.doesNotMatch(content, /<!--|<script/i);
  // the one call into the parent frame: the board's mark, posted by reportBoardMark (nothing else of the parent)
  const withoutReadyMessage = content.replace("win.parent.postMessage({ type: READY_MESSAGE_TYPE, state: failedCount > 0 ? 'failed' : 'ready' }, '*');", '');
  assert.strictEqual(content.split('postMessage(').length - 1, 1, 'exactly one postMessage');
  assert.doesNotMatch(withoutReadyMessage, /\b(eval|Function|fetch|XMLHttpRequest|postMessage|parent|opener|innerHTML)\s*\(/);
  assert.doesNotMatch(withoutReadyMessage, /window\.(parent|top|opener)|\.innerHTML|\.parent\.(?!postMessage)/);
});

test('in a frame the mark is posted to the embedding page once; a top-level page posts nothing', async () => {
  const posted = [];
  const parent = { postMessage: (message, targetOrigin) => posted.push({ message, targetOrigin }) };
  const framed = new FakeDocument();
  framed.body.appendChild(mountPoint('a'));
  assert.strictEqual(await loader.mountBoard({ ...fakeWindow(renderingRuntime()), parent }, framed, 1000), 0);
  assert.deepStrictEqual(posted, [{ message: { type: 'design-studio-board-ready', state: 'ready' }, targetOrigin: '*' }]);
  const failing = new FakeDocument();
  failing.body.appendChild(mountPoint('a'));
  posted.length = 0;
  assert.strictEqual(await loader.mountBoard({ ...fakeWindow(undefined), parent }, failing, 1000), 1);
  assert.deepStrictEqual(posted.map(entry => entry.message.state), ['failed']);
  const topLevelWindow = fakeWindow(renderingRuntime());
  topLevelWindow.parent = topLevelWindow;
  topLevelWindow.postMessage = () => assert.fail('a top-level page posts nothing');
  const topLevel = new FakeDocument();
  topLevel.body.appendChild(mountPoint('a'));
  assert.strictEqual(await loader.mountBoard(topLevelWindow, topLevel, 1000), 0);
  const unreachable = new FakeDocument();
  unreachable.body.appendChild(mountPoint('a'));
  const throwingParent = { postMessage: () => { throw new Error('blocked'); } };
  assert.strictEqual(await loader.mountBoard({ ...fakeWindow(renderingRuntime()), parent: throwingParent }, unreachable, 1000), 0);
  assert.deepStrictEqual(boardMarks(unreachable), { ready: 'ready', failedMounts: '0' });
});
