const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

const scriptPath = path.resolve(
  __dirname,
  "../../src/includes/js/user-results-table.js",
);

function loadPaginationHelpers() {
  const source = fs.readFileSync(scriptPath, "utf8");
  const context = {
    console,
    document: {},
    jQuery: () => ({ ready() {} }),
  };

  vm.createContext(context);
  vm.runInContext(source, context, { filename: scriptPath });

  return context;
}

test("calculateTotalPages never reports zero pages", () => {
  const { calculateTotalPages } = loadPaginationHelpers();

  assert.equal(calculateTotalPages(0, 10), 1);
  assert.equal(calculateTotalPages("0", 10), 1);
  assert.equal(calculateTotalPages(-5, 10), 1);
  assert.equal(calculateTotalPages("not-a-number", 10), 1);
  assert.equal(calculateTotalPages(1, 10), 1);
  assert.equal(calculateTotalPages(10, 10), 1);
  assert.equal(calculateTotalPages(11, 10), 2);
  assert.equal(calculateTotalPages(25, 10), 3);
});

test("clampPage keeps requests at page one or above", () => {
  const { clampPage } = loadPaginationHelpers();

  assert.equal(clampPage(0, 3), 1);
  assert.equal(clampPage(-5, 3), 1);
  assert.equal(clampPage("", 3), 1);
  assert.equal(clampPage("not-a-number", 3), 1);
  assert.equal(clampPage(2, 3), 2);
  assert.equal(clampPage(99, 3), 3);
  assert.equal(clampPage(1, 0), 1);
});

test("zero results disable every pagination direction", () => {
  const { getPaginationState } = loadPaginationHelpers();
  const state = getPaginationState(0, 1, 10);

  assert.equal(state.totalItems, 0);
  assert.equal(state.totalPages, 1);
  assert.equal(state.currentPage, 1);
  assert.equal(state.isFirstPage, true);
  assert.equal(state.isLastPage, true);
});

test("first and last page states match the page count", () => {
  const { getPaginationState } = loadPaginationHelpers();
  const first = getPaginationState(11, 1, 10);
  const last = getPaginationState(11, 2, 10);
  const clamped = getPaginationState(25, 99, 10);

  assert.equal(first.totalPages, 2);
  assert.equal(first.isFirstPage, true);
  assert.equal(first.isLastPage, false);

  assert.equal(last.totalPages, 2);
  assert.equal(last.isFirstPage, false);
  assert.equal(last.isLastPage, true);

  assert.equal(clamped.currentPage, 3);
  assert.equal(clamped.isFirstPage, false);
  assert.equal(clamped.isLastPage, true);
});

test("direct navigation clamps out-of-range and invalid pages", () => {
  const { getPaginationState } = loadPaginationHelpers();

  assert.equal(getPaginationState(25, 0, 10).currentPage, 1);
  assert.equal(getPaginationState(25, -2, 10).currentPage, 1);
  assert.equal(getPaginationState(25, "nope", 10).currentPage, 1);
  assert.equal(getPaginationState(25, 2, 10).currentPage, 2);
  assert.equal(getPaginationState(25, 4, 10).currentPage, 3);
});
