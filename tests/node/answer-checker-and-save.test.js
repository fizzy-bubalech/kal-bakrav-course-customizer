const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

const scriptPath = path.resolve(
  __dirname,
  "../../src/js/answer-checker-and-save.js",
);
const scriptSource = fs.readFileSync(scriptPath, "utf8");

function createElement(tagName) {
  const element = {
    tagName: String(tagName).toUpperCase(),
    children: [],
    style: {},
    _textContent: "",
    set textContent(value) {
      this._textContent = value;
    },
    get textContent() {
      return this._textContent;
    },
    setAttribute() {},
    remove() {},
    prepend(node) {
      this.children.unshift(node);
    },
    appendChild(node) {
      this.children.push(node);
    },
    insertBefore() {},
    addEventListener() {},
    querySelector() {
      return null;
    },
  };

  return element;
}

// Evaluate the real browser script with DOM readyState left at "loading" so
// startApplication() only registers DOMContentLoaded and performs no startup.
function loadAnswerChecker({ document: documentOverrides = {}, fetch } = {}) {
  const listeners = [];
  const document = {
    readyState: "loading",
    body: createElement("body"),
    addEventListener(event, callback) {
      listeners.push({ event, callback });
    },
    querySelector() {
      return null;
    },
    querySelectorAll() {
      return [];
    },
    getElementById() {
      return null;
    },
    createElement,
    ...documentOverrides,
  };

  const context = {
    console: {
      log() {},
      info() {},
      warn() {},
      error() {},
    },
    document,
    fetch:
      fetch ||
      (() => {
        throw new Error("fetch must not run during script evaluation");
      }),
    URLSearchParams,
    Promise,
    setTimeout,
    clearTimeout,
    Event: class Event {},
  };
  context.window = context;

  vm.createContext(context);
  vm.runInContext(scriptSource, context, { filename: scriptPath });

  return { context, listeners, document };
}

function textQuestion(value) {
  return {
    dataset: { type: "free_answer" },
    querySelector(selector) {
      if (selector === 'input[type="text"], textarea') {
        return { value };
      }
      return null;
    },
  };
}

function useQuestionProperties(context, properties, right = {}) {
  context.CourseCustomizer.questionsExerciseProperties = properties;
  context.CourseCustomizer.questionsAreRight = right;
}

test("script waits for DOMContentLoaded when the document is still loading", () => {
  const { context, listeners } = loadAnswerChecker();

  assert.equal(context.CourseCustomizer.initialized, false);
  assert.ok(
    listeners.some(({ event }) => event === "DOMContentLoaded"),
    "startup must wait instead of initializing against a partial DOM",
  );
});

test("mixed tracked and ordinary questions count as tracked", () => {
  const { context } = loadAnswerChecker();
  const properties = {
    10: { exercise_type: "COUNT", min: 1, max: 10 },
    11: { exercise_type: null, min: null, max: null },
    12: { exercise_type: "TIME", min: 1, max: 100 },
    13: {},
  };

  assert.equal(context.hasTrackedQuestions(properties), true);
  assert.deepEqual(Array.from(context.getTrackedQuestionIds(properties)), [
    "10",
    "12",
  ]);
});

test("empty and all-ordinary property maps fail closed", () => {
  const { context } = loadAnswerChecker();

  for (const properties of [
    null,
    undefined,
    {},
    { 1: { exercise_type: null, min: null, max: null } },
    { 1: {}, 2: null },
  ]) {
    assert.equal(context.hasTrackedQuestions(properties), false);
  }

  useQuestionProperties(
    context,
    { 1: { exercise_type: null, min: null, max: null } },
    { 1: true },
  );
  assert.equal(context.areAllTrackedQuestionsRight(), false);

  useQuestionProperties(context, {}, {});
  assert.equal(context.areAllTrackedQuestionsRight(), false);
});

test("ordinary questions do not block submission for tracked questions", () => {
  const { context } = loadAnswerChecker();
  useQuestionProperties(
    context,
    {
      10: { exercise_type: "COUNT", min: 1, max: 10 },
      11: { exercise_type: null, min: null, max: null },
    },
    { 10: true, 11: false },
  );

  assert.equal(context.areAllTrackedQuestionsRight(), true);
});

test("identical answers on different questions each validate and store", () => {
  const { context } = loadAnswerChecker();
  useQuestionProperties(context, {
    10: { exercise_type: "COUNT", min: 1, max: 100 },
    20: { exercise_type: "COUNT", min: 1, max: 100 },
  });

  assert.equal(context.hasAnswerChanged(textQuestion("42"), "10"), true);
  assert.equal(context.hasAnswerChanged(textQuestion("42"), "20"), true);
  assert.equal(context.hasAnswerChanged(textQuestion("42"), "20"), false);

  assert.equal(context.validateAndStoreAnswer("10"), true);
  assert.equal(context.validateAndStoreAnswer("20"), true);
  assert.deepEqual(
    { ...context.CourseCustomizer.validAnswers },
    { 10: "42", 20: "42" },
  );

  context.resetCurrentAnswer("20");
  assert.equal(context.hasAnswerChanged(textQuestion("42"), "20"), true);
});

test("an invalid COUNT edit removes the previously stored answer", () => {
  const { context } = loadAnswerChecker();
  useQuestionProperties(context, {
    10: { exercise_type: "COUNT", min: 1, max: 10 },
  });

  context.CourseCustomizer.currentAnswers[10] = "5";
  assert.equal(context.validateAndStoreAnswer("10"), true);
  assert.equal(context.CourseCustomizer.validAnswers[10], "5");

  context.CourseCustomizer.currentAnswers[10] = "0";
  assert.notEqual(context.validateAndStoreAnswer("10"), true);
  assert.equal(
    Object.prototype.hasOwnProperty.call(
      context.CourseCustomizer.validAnswers,
      "10",
    ),
    false,
  );
});

test("missing tracked properties never enable submission or keep stale data", () => {
  const { context } = loadAnswerChecker();
  useQuestionProperties(
    context,
    { 10: { exercise_type: null, min: null, max: null } },
    { 10: true },
  );
  context.CourseCustomizer.validAnswers[10] = "5";
  context.CourseCustomizer.currentAnswers[10] = "5";

  assert.notEqual(context.validateAndStoreAnswer("10"), true);
  assert.equal(
    Object.prototype.hasOwnProperty.call(
      context.CourseCustomizer.validAnswers,
      "10",
    ),
    false,
  );
  assert.equal(context.areAllTrackedQuestionsRight(), false);
});

test("empty property response shows an error without disabling native navigation", async () => {
  const quizContent = createElement("div");
  quizContent.getAttribute = (name) =>
    name === "data-quiz-meta"
      ? JSON.stringify({ quiz_post_id: 99 })
      : null;

  const buttons = {
    back: { disabled: false },
    next: { disabled: false },
    checkSingle: { disabled: false },
  };

  const { context } = loadAnswerChecker({
    document: {
      querySelector(selector) {
        return selector === ".wpProQuiz_content" ? quizContent : null;
      },
      querySelectorAll(selector) {
        if (selector.includes('name="back"')) return [buttons.back];
        if (selector.includes('name="next"')) return [buttons.next];
        if (selector.includes('name="checkSingle"')) {
          return [buttons.checkSingle];
        }
        return [];
      },
    },
    fetch: async () => ({
      ok: true,
      json: async () => ({
        success: true,
        data: { 10: { exercise_type: null, min: null, max: null } },
      }),
    }),
  });
  context.myAjax = { ajaxurl: "/ajax", nonce: "nonce" };

  await context.init();

  assert.equal(context.CourseCustomizer.initialized, false);
  assert.equal(buttons.back.disabled, false);
  assert.equal(buttons.next.disabled, false);
  assert.equal(buttons.checkSingle.disabled, false);
  assert.equal(quizContent.children[0]?.id, "courseCustomizerError");
});
