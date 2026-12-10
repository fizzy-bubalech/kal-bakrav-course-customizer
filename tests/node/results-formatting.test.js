const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

const scripts = {
  admin: path.resolve(
    __dirname,
    "../../src/admin/js/course-customizer-results.js",
  ),
  user: path.resolve(__dirname, "../../src/includes/js/user-results-table.js"),
};

function loadFormatters(scriptPath) {
  const source = fs.readFileSync(scriptPath, "utf8");
  const context = {
    console,
    document: {},
    // Suppress the ready callback: the formatters are defined before it.
    jQuery: () => ({ ready() {} }),
  };

  vm.createContext(context);
  vm.runInContext(source, context, { filename: scriptPath });

  return { context, source };
}

for (const [name, scriptPath] of Object.entries(scripts)) {
  test(`${name} formatters: escapeHtml accepts any value`, () => {
    const { context } = loadFormatters(scriptPath);

    assert.equal(context.escapeHtml(42), "42");
    assert.equal(context.escapeHtml(0), "0");
    assert.equal(context.escapeHtml(null), "");
    assert.equal(context.escapeHtml(undefined), "");
    assert.equal(
      context.escapeHtml('<script>alert("x")</script>'),
      "&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;",
    );
    assert.equal(context.escapeHtml("O'Brien & sons"), "O&#039;Brien &amp; sons");
  });

  test(`${name} formatters: COUNT and TEXT stay text`, () => {
    const { context } = loadFormatters(scriptPath);

    assert.equal(context.formatResult(42, "COUNT"), "42");
    assert.equal(context.formatResult("42", "COUNT"), "42");
    assert.equal(context.formatResult("<b>טקסט</b>", "TEXT"), "&lt;b&gt;טקסט&lt;/b&gt;");
    assert.equal(context.formatResult("42", undefined), "42");
    assert.equal(context.formatResult("42", null), "42");
  });

  test(`${name} formatters: TIME renders HH:MM:SS`, () => {
    const { context } = loadFormatters(scriptPath);

    assert.equal(context.formatResult(0, "TIME"), "00:00:00");
    assert.equal(context.formatResult(59, "TIME"), "00:00:59");
    assert.equal(context.formatResult(60, "TIME"), "00:01:00");
    assert.equal(context.formatResult(3661, "TIME"), "01:01:01");
    assert.equal(context.formatResult("3661", "TIME"), "01:01:01");
    assert.equal(context.formatResult(3599.9, "TIME"), "00:59:59");
  });

  test(`${name} formatters: TIME keeps hours above 24`, () => {
    const { context } = loadFormatters(scriptPath);

    assert.equal(context.formatResult(86400, "TIME"), "24:00:00");
    assert.equal(context.formatResult(90061, "TIME"), "25:01:01");
  });

  test(`${name} formatters: TIME guards bad input`, () => {
    const { context } = loadFormatters(scriptPath);

    assert.equal(context.formatResult(null, "TIME"), "");
    assert.equal(context.formatResult(undefined, "TIME"), "");
    assert.equal(context.formatResult("", "TIME"), "");
    assert.equal(context.formatResult(-5, "TIME"), "-5");
    assert.equal(context.formatResult("not-a-time", "TIME"), "not-a-time");
  });
}

test("admin results table escapes exercise_type instead of formatting it", () => {
  const { source } = loadFormatters(scripts.admin);

  assert.ok(
    source.includes("escapeHtml(result.exercise_type)"),
    "the Type column must use plain escaping",
  );
  assert.ok(
    !source.includes("formatResult(result.exercise_type)"),
    "exercise_type must never be passed to formatResult",
  );
  assert.ok(
    source.includes("formatResult(result.result, result.exercise_type)"),
    "the result column must format using exercise_type",
  );
  assert.ok(
    !source.includes("result.is_time"),
    "admin results must not read the legacy is_time flag",
  );
});

test("user results table formats using exercise_type", () => {
  const { source } = loadFormatters(scripts.user);

  assert.ok(source.includes("formatResult(result.result, result.exercise_type)"));
  assert.ok(!source.includes("result.is_time"));
});
