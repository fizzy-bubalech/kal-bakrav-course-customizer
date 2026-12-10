const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

const scriptPath = path.resolve(
  __dirname,
  "../../src/admin/js/course-customizer-exercises.js",
);
const scriptSource = fs.readFileSync(scriptPath, "utf8");

function createTextNode(value) {
  return { textContent: String(value) };
}

function createElement(tagName) {
  const element = {
    tagName: String(tagName).toUpperCase(),
    className: "",
    type: "",
    value: "",
    childNodes: [],
    style: {},
    listeners: {},
    get textContent() {
      return this.childNodes.map((node) => node.textContent ?? "").join("");
    },
    set textContent(value) {
      this.childNodes = [createTextNode(value)];
    },
    get innerHTML() {
      return undefined;
    },
    set innerHTML(_value) {
      throw new Error("innerHTML must not be used on an editable cell");
    },
    appendChild(node) {
      this.childNodes.push(node);
      return node;
    },
    addEventListener(event, callback) {
      (this.listeners[event] ||= []).push(callback);
    },
    focus() {},
    closest(selector) {
      return selector === "tr" ? this.row : null;
    },
    querySelector(selector) {
      if (selector === 'input[name="exercise_id"]' && this.row) {
        return { value: this.row.exerciseId };
      }
      return null;
    },
  };

  return element;
}

function loadExercisesScript({ fetch } = {}) {
  const listeners = [];
  const document = {
    readyState: "loading",
    addEventListener(event, callback) {
      listeners.push({ event, callback });
    },
    querySelectorAll() {
      return [];
    },
    createElement,
  };

  const context = {
    console: {
      log() {},
      error() {},
    },
    document,
    fetch:
      fetch ||
      (() => {
        throw new Error("fetch must not run during script evaluation");
      }),
    FormData,
    Promise,
    setTimeout,
    clearTimeout,
    alert() {
      throw new Error("alert must not run");
    },
    exerciseAdminObj: {
      ajaxurl: "https://example.test/wp-admin/admin-ajax.php",
      nonce: "test-nonce",
      strings: { saveFailed: "Failed to save. Please try again." },
    },
  };
  context.window = context;

  vm.createContext(context);
  vm.runInContext(scriptSource, context, { filename: scriptPath });

  return { context, listeners };
}

function createCell(value, exerciseId = 42) {
  const row = {
    exerciseId,
    querySelector: () => ({ value: String(exerciseId) }),
  };
  const cell = createElement("td");
  cell.row = row;
  cell.textContent = value;

  return cell;
}

test("startEditing reads the current cell value, not a stale initial value", () => {
  const { context } = loadExercisesScript();
  const cell = createCell("9");

  // Simulate an earlier successful save: the listener was attached when the
  // cell showed "3", but the cell now holds "9".
  context.startEditing(cell, "3");

  const container = cell.childNodes.find(
    (node) => node.className === "edit-container inline-cell",
  );
  const input = container.childNodes[0];

  assert.equal(input.value, "9");
});

test("an unchanged edit closes the editor without saving", async () => {
  const { context } = loadExercisesScript();
  const cell = createCell("9");
  context.startEditing(cell);

  const container = cell.childNodes.find(
    (node) => node.className === "edit-container inline-cell",
  );
  const input = container.childNodes[0];
  const saveIcon = container.childNodes[1];

  await context.save(input, cell, "9");

  assert.equal(cell.textContent, "9");
  assert.equal(cell.childNodes.length, 2);
  assert.equal(cell.childNodes[1].tagName, "SPAN");
  assert.equal(cell.childNodes[1].className, "hover-target dashicons dashicons-edit");
  assert.equal(saveIcon.className, "dashicons dashicons-saved save-button");
});

test("a successful changed save displays the exact stored integer", async () => {
  let fetched = 0;
  const { context } = loadExercisesScript({
    fetch: async () => {
      fetched += 1;
      return {
        json: async () => ({ success: true, data: { new_value: 12 } }),
      };
    },
  });
  const cell = createCell("9");
  context.startEditing(cell);

  const container = cell.childNodes.find(
    (node) => node.className === "edit-container inline-cell",
  );
  const input = container.childNodes[0];
  input.value = "12";

  await context.save(input, cell, "9");

  assert.equal(fetched, 1);
  assert.equal(cell.textContent, "12");
  assert.equal(cell.childNodes[1].className, "hover-target dashicons dashicons-edit");
});

test("restoreCell inserts the value as text and builds the icon node", () => {
  const { context } = loadExercisesScript();
  const cell = createCell("9");
  const payload = '<img src=x onerror="alert(1)">';

  context.restoreCell(payload, cell);

  assert.equal(cell.textContent, payload);
  assert.equal(cell.childNodes.length, 2);
  assert.equal(cell.childNodes[0].textContent, payload);
  assert.equal(cell.childNodes[1].tagName, "SPAN");
  assert.equal(cell.childNodes[1].className, "hover-target dashicons dashicons-edit");
});
