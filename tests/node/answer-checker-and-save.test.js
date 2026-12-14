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

test("ordinary quiz disables during load then re-enables without an error", async () => {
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
  let releaseFetch;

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
    fetch: () =>
      new Promise((resolve) => {
        releaseFetch = resolve;
      }),
  });
  context.myAjax = { ajaxurl: "/ajax", nonce: "nonce" };

  const initPromise = context.init();

  // Fail closed while property request is still in flight.
  assert.equal(buttons.back.disabled, true);
  assert.equal(buttons.next.disabled, true);
  assert.equal(buttons.checkSingle.disabled, true);

  releaseFetch({
    ok: true,
    json: async () => ({
      success: true,
      data: { 10: { exercise_type: null, min: null, max: null } },
    }),
  });
  await initPromise;

  assert.equal(context.CourseCustomizer.initialized, false);
  assert.equal(buttons.back.disabled, false);
  assert.equal(buttons.next.disabled, false);
  assert.equal(buttons.checkSingle.disabled, false);
  assert.equal(quizContent.children.length, 0);
});

test("failed property request keeps buttons disabled and shows a custom tracking error", async () => {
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
    fetch: async () => {
      throw new Error("network down");
    },
  });
  context.myAjax = { ajaxurl: "/ajax", nonce: "nonce" };

  await assert.rejects(() => context.init());

  assert.equal(context.CourseCustomizer.initialized, false);
  assert.equal(buttons.back.disabled, true);
  assert.equal(buttons.next.disabled, true);
  assert.equal(buttons.checkSingle.disabled, true);
  assert.equal(quizContent.children[0]?.id, "courseCustomizerError");
  assert.match(
    quizContent.children[0]?.textContent ?? "",
    /Custom answer tracking failed to initialize\./,
  );
});

test("answers entered before init finishes are reconciled into validAnswers", () => {
  const input = {
    value: "25",
    addEventListener() {},
  };
  const questionItem = {
    dataset: { type: "free_answer" },
    getAttribute(name) {
      return name === "data-question-meta"
        ? JSON.stringify({ question_pro_id: 10 })
        : null;
    },
    querySelector(selector) {
      if (selector === 'input[type="text"], textarea') {
        return input;
      }
      return null;
    },
    querySelectorAll() {
      return [];
    },
  };
  const proceedButton = { disabled: true };

  const { context } = loadAnswerChecker({
    document: {
      querySelector(selector) {
        if (selector.includes("wpProQuiz_QuestionButton")) {
          return proceedButton;
        }
        return null;
      },
      querySelectorAll(selector) {
        if (selector === ".wpProQuiz_listItem") {
          return [questionItem];
        }
        return [];
      },
    },
  });

  useQuestionProperties(context, {
    10: { exercise_type: "COUNT", min: 1, max: 100 },
  });

  assert.equal(context.attachQuestionListeners(), true);
  assert.equal(context.CourseCustomizer.questionsAreRight[10], true);
  assert.equal(context.CourseCustomizer.validAnswers[10], "25");
  assert.equal(proceedButton.disabled, false);
});

test("TIME validation allows durations above 24 hours within exercise bounds", () => {
  const { context } = loadAnswerChecker();

  assert.equal(context.isAnswerValid("24:00:00", "TIME", 1, 90000), true);
  assert.equal(context.isAnswerValid("25:00:00", "TIME", 1, 90000), true);
  assert.equal(context.isAnswerValid("1500:00", "TIME", 1, 90000), true);
  assert.equal(context.isAnswerValid("1441:00", "TIME", 1, 86460), true);

  assert.equal(
    context.isAnswerValid("25:00:01", "TIME", 1, 90000),
    "לאט מדי",
  );
  assert.equal(context.isAnswerValid("1500:00", "TIME", 1, 89999), "לאט מדי");
});

test("TIME validation matches server format rules", () => {
  const { context } = loadAnswerChecker();

  assert.equal(context.isAnswerValid("0:00", "TIME", 0, 100), true);
  assert.equal(context.isAnswerValid("59:59", "TIME", 0, 3599), true);
  assert.equal(context.isAnswerValid("5:60", "TIME", 0, 100), "X");
  assert.equal(context.isAnswerValid("1:60:00", "TIME", 0, 100), "X");
  assert.equal(context.isAnswerValid("25:00:60", "TIME", 0, 100), "X");
  assert.equal(context.isAnswerValid("1:2:3:4", "TIME", 0, 100), "X");
  assert.equal(context.isAnswerValid("ab:cd", "TIME", 0, 100), "X");
  assert.equal(context.isAnswerValid("", "TIME", 0, 100), "X");
});

test("bare seconds are rejected while zero is valid when min is zero", () => {
  const { context } = loadAnswerChecker();

  assert.equal(context.isAnswerValid("90", "TIME", 0, 100), "X");
  assert.equal(context.isAnswerValid("5", "TIME", 0, 100), "X");
  assert.equal(context.isAnswerValid("0", "TIME", 0, 100), "X");

  assert.equal(context.isAnswerValid("0", "COUNT", 0, 10), true);
  assert.equal(context.isAnswerValid("0:00", "TIME", 0, 10), true);
  assert.equal(context.isAnswerValid("0", "COUNT", 1, 10), "בטוח? תבדוק שוב");
  assert.equal(context.isAnswerValid("0:00", "TIME", 1, 10), "מהר מדי");
});

function submissionHarness(fetchImpl) {
  const quizContent = createElement("div");
  quizContent.getAttribute = (name) =>
    name === "data-quiz-meta"
      ? JSON.stringify({ quiz_post_id: 99 })
      : null;

  const { context } = loadAnswerChecker({
    document: {
      querySelector(selector) {
        return selector === ".wpProQuiz_content" ? quizContent : null;
      },
    },
    fetch: fetchImpl,
  });
  context.myAjax = { ajaxurl: "/ajax", nonce: "nonce" };
  useQuestionProperties(
    context,
    { 10: { exercise_type: "COUNT", min: 1, max: 10 } },
    { 10: true },
  );
  context.CourseCustomizer.validAnswers = { 10: "5" };

  return { context, quizContent };
}

test("failed submission keeps answers and reuses the same ID on retry", async () => {
  const requests = [];
  let callNumber = 0;
  const reloads = [];
  const { context, quizContent } = submissionHarness(async (url, options) => {
    callNumber += 1;
    requests.push(new URLSearchParams(options.body));
    if (callNumber === 1) {
      return { ok: false, status: 500 };
    }
    return {
      ok: true,
      json: async () => ({ success: true, data: { redirect_url: null } }),
    };
  });
  context.location = {
    reload() {
      reloads.push(true);
    },
  };

  const firstAttempt = await context.submitAllAnswers();
  const firstSubmissionId = context.CourseCustomizer.submissionId;

  assert.equal(firstAttempt, false);
  assert.ok(firstSubmissionId);
  assert.deepEqual({ ...context.CourseCustomizer.validAnswers }, { 10: "5" });
  assert.equal(quizContent.children[0]?.id, "courseCustomizerError");
  assert.equal(reloads.length, 0);

  const retryAttempt = await context.submitAllAnswers();

  assert.equal(retryAttempt, true);
  assert.equal(requests.length, 2);
  assert.equal(
    requests[0].get("submission_id"),
    requests[1].get("submission_id"),
  );
  assert.equal(requests[1].get("submission_id"), firstSubmissionId);
  assert.equal(context.CourseCustomizer.submissionId, null);
  assert.deepEqual({ ...context.CourseCustomizer.validAnswers }, { 10: "5" });
});

test("a concurrent second submit is ignored while one is in progress", async () => {
  let releaseRequest;
  const { context } = submissionHarness(
    () =>
      new Promise((resolve) => {
        releaseRequest = resolve;
      }),
  );

  const firstAttempt = context.submitAllAnswers();
  const secondAttempt = await context.submitAllAnswers();

  assert.equal(secondAttempt, false);

  releaseRequest({
    ok: true,
    json: async () => ({ success: true, data: { redirect_url: null } }),
  });
  assert.equal(await firstAttempt, true);
});

test("finish click blocks LearnDash on save failure and forwards once on retry success", async () => {
  const requests = [];
  const fetchOptionsList = [];
  let attempt = 0;
  let nativeClicks = 0;

  const { context, quizContent } = submissionHarness(async (url, options) => {
    attempt += 1;
    fetchOptionsList.push(options);
    requests.push(new URLSearchParams(options.body));
    if (attempt === 1) {
      return { ok: false, status: 500 };
    }
    return {
      ok: true,
      json: async () => ({ success: true, data: { redirect_url: null } }),
    };
  });

  const button = {
    name: "checkSingle",
    value: "  סיים מבדק  ",
    disabled: false,
    classList: { contains: (cls) => cls === "wpProQuiz_button" },
    closest(selector) {
      return selector === ".wpProQuiz_button" ? this : null;
    },
    click() {
      let stopped = false;
      const forwardedEvent = {
        target: this,
        preventDefault() {},
        stopPropagation() {
          stopped = true;
        },
        stopImmediatePropagation() {
          stopped = true;
        },
      };
      context.handleButtonClick(forwardedEvent);
      if (!stopped) {
        nativeClicks += 1;
      }
    },
  };

  // First click: save fails -> event stopped, native handler NOT called, button re-enabled.
  let firstStopped = false;
  let firstPrevented = false;
  context.handleButtonClick({
    target: {
      closest: (selector) => (selector === ".wpProQuiz_button" ? button : null),
    },
    preventDefault() {
      firstPrevented = true;
    },
    stopPropagation() {
      firstStopped = true;
    },
    stopImmediatePropagation() {
      firstStopped = true;
    },
  });

  assert.equal(firstPrevented, true);
  assert.equal(firstStopped, true);
  assert.equal(button.disabled, true);

  await new Promise((resolve) => setImmediate(resolve));

  assert.equal(requests.length, 1);
  assert.equal(fetchOptionsList[0].credentials, "same-origin");
  assert.equal(fetchOptionsList[0].keepalive, true);
  assert.equal(nativeClicks, 0);
  assert.equal(button.disabled, false);
  assert.equal(quizContent.children[0]?.id, "courseCustomizerError");

  // Retry click: save succeeds -> same submission_id reused, native click runs once, no duplicate POST.
  context.handleButtonClick({
    target: button,
    preventDefault() {},
    stopPropagation() {},
    stopImmediatePropagation() {},
  });

  await new Promise((resolve) => setImmediate(resolve));

  assert.equal(requests.length, 2);
  assert.equal(
    requests[0].get("submission_id"),
    requests[1].get("submission_id"),
  );
  assert.equal(nativeClicks, 1);
  assert.equal(context.CourseCustomizer.forwardingFinishClick, false);
  assert.equal(context.CourseCustomizer.submissionId, null);
});

test("isFinishQuizButton trims labels, allows checkSingle, and skips quiz summary buttons", () => {
  const { context } = loadAnswerChecker();

  assert.equal(
    context.isFinishQuizButton({ name: "checkSingle", value: "  סיים מבדק " }),
    true,
  );
  assert.equal(
    context.isFinishQuizButton({ name: "next", value: "Finish Quiz" }),
    true,
  );
  assert.equal(
    context.isFinishQuizButton({ name: "checkSingle", value: "Quiz Summary" }),
    false,
  );
  assert.equal(
    context.isFinishQuizButton({ name: "checkSingle", value: "סיכום מבדק" }),
    false,
  );
  assert.equal(
    context.isFinishQuizButton({ name: "next", value: "Next" }),
    false,
  );
});
