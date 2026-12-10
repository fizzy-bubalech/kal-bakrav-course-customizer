const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

const scriptPath = path.resolve(
  __dirname,
  "../../src/admin/js/reports-page.js",
);
const scriptSource = fs.readFileSync(scriptPath, "utf8");

function loadReportsPage({
  readyState = "loading",
  select = null,
  dualListbox = undefined,
} = {}) {
  const listeners = [];
  const queriedSelectors = [];
  const document = {
    readyState,
    addEventListener(event, callback) {
      listeners.push({ event, callback });
    },
    querySelector(selector) {
      queriedSelectors.push(selector);
      return selector === ".select1" ? select : null;
    },
  };

  const context = { document };
  context.window = context;
  if (dualListbox !== undefined) {
    context.DualListbox = dualListbox;
  }

  vm.createContext(context);
  vm.runInContext(scriptSource, context, { filename: scriptPath });

  return { context, listeners, queriedSelectors };
}

function dispatchDomReady(listeners) {
  for (const listener of listeners) {
    if (listener.event === "DOMContentLoaded") {
      listener.callback();
    }
  }
}

test("missing library does not raise ReferenceError before or after DOM ready", () => {
  const { context, listeners } = loadReportsPage({ select: {} });

  assert.equal(context.DualListbox, undefined);
  assert.doesNotThrow(() => dispatchDomReady(listeners));
});

test("missing select fails safely even when the library exists", () => {
  let constructed = 0;

  function StubDualListbox() {
    constructed += 1;
  }

  const { listeners } = loadReportsPage({ dualListbox: StubDualListbox });

  assert.doesNotThrow(() => dispatchDomReady(listeners));
  assert.equal(constructed, 0);
});

test("initialization waits for DOMContentLoaded while the document loads", () => {
  const select = { id: "exercises" };
  const calls = [];

  function StubDualListbox(element, options) {
    calls.push({ element, options });
  }

  const { listeners, queriedSelectors } = loadReportsPage({
    readyState: "loading",
    select,
    dualListbox: StubDualListbox,
  });

  assert.deepEqual(queriedSelectors, []);
  assert.equal(calls.length, 0);
  assert.ok(
    listeners.some(({ event }) => event === "DOMContentLoaded"),
    "the script must register a DOM ready listener",
  );

  dispatchDomReady(listeners);
  assert.equal(calls.length, 1);
  assert.equal(calls[0].element, select);
});

test("normal initialization runs immediately once the DOM is ready", () => {
  const select = { id: "exercises" };
  const calls = [];

  function StubDualListbox(element, options) {
    calls.push({ element, options: { ...options } });
  }

  const { listeners, queriedSelectors } = loadReportsPage({
    readyState: "complete",
    select,
    dualListbox: StubDualListbox,
  });

  assert.deepEqual(queriedSelectors, [".select1"]);
  assert.equal(listeners.length, 0);
  assert.equal(calls.length, 1);
  assert.equal(calls[0].element, select);
  assert.deepEqual(calls[0].options, {
    showAddButton: false,
    showAddAllButton: false,
    showRemoveButton: false,
    showRemoveAllButton: false,
    availableTitle: "שאר האפשריות",
    selectedTitle: 'כלול בדו"ח',
  });
});

test("library is never constructed at parse time", () => {
  let constructed = 0;

  function StubDualListbox() {
    constructed += 1;
  }

  loadReportsPage({
    readyState: "loading",
    select: {},
    dualListbox: StubDualListbox,
  });

  assert.equal(constructed, 0);
});
