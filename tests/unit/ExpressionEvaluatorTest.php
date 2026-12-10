<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;
use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\ASTCC_Expression_Evaluator;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\ExpressionLanguage\SyntaxError;

final class ExpressionEvaluatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Functions\when('esc_html')->alias(
            static fn ($text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8')
        );
    }

    private function evaluator(?ASTCC_Database_Manager $databaseManager = null): ASTCC_Expression_Evaluator
    {
        Functions\when('add_shortcode')->justReturn(null);

        return new ASTCC_Expression_Evaluator($databaseManager ?? Mockery::mock(ASTCC_Database_Manager::class));
    }

    /** @return array<string, array{string, list<string>}> */
    public static function expressions(): array
    {
        return [
            'two variables' => ['%% $a + $b %%', ['a', 'b']],
            'duplicates collapse' => ['$foo + $foo', ['foo']],
            'no variables' => ['42 * 2', []],
            'invalid first character' => ['$1abc', []],
            'underscore name' => ['$_x + $y2', ['_x', 'y2']],
            'function call' => ['int($a / $b)', ['a', 'b']],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('expressions')]
    public function test_extract_variables(string $expression, array $expected): void
    {
        $this->assertSame($expected, array_values($this->evaluator()->extract_variables($expression)));
    }

    /** @return array<string, array{mixed, bool, float|string}> */
    public static function formatResults(): array
    {
        return [
            'numeric integer' => [12, false, 12.0],
            'numeric float' => [12.7, false, 13.0],
            'numeric string' => ['12.7', false, 13.0],
            'text string' => ['hello', false, 'hello'],
            'null' => [null, false, ''],
            'true' => [true, false, '1'],
            'false' => [false, false, '0'],
            'invalid array' => [[1, 2], false, ''],
            'time seconds' => [330, true, '00:05:30'],
            'time zero' => [0, true, 'Invalid time'],
            'time negative' => [-1, true, 'Invalid time'],
            'time text' => ['hello', true, 'Invalid time'],
        ];
    }

    #[DataProvider('formatResults')]
    public function test_format_result_handles_supported_values(mixed $value, bool $isTime, float|string $expected): void
    {
        $this->assertSame($expected, $this->evaluator()->format_result($value, $isTime));
    }

    /** @return array<string, array{string}> */
    public static function malformedFunctionSeparators(): array
    {
        return [
            'block comment' => ['constant/**/("PHP_VERSION")'],
            'line comment' => ['constant//("PHP_VERSION")'],
            'encoded tab' => ['constant%09("PHP_VERSION")'],
        ];
    }

    #[DataProvider('malformedFunctionSeparators')]
    public function test_malformed_function_separators_render_syntax_error(string $expression): void
    {
        $result = $this->evaluator()->process_expression([0, $expression]);

        $this->assertSame('Error: Invalid expression syntax.', $result);
    }

    public function test_numeric_result_is_rounded_to_whole_number(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('a')->andReturn([
            'exercise_id' => 7,
            'is_time' => 0,
            'exercise_type' => 'COUNT',
        ]);
        $databaseManager->shouldReceive('get_latest_result_by_exercise_id')->with(7)->andReturn('12.7');

        $values = $this->evaluator($databaseManager)->fetch_variables_from_db(['a']);

        $this->assertEquals(13.0, $values['a']);
    }

    public function test_missing_variable_throws(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('missing')->andReturn(null);

        $this->expectException(\Exception::class);

        $this->evaluator($databaseManager)->fetch_variables_from_db(['missing']);
    }

    public function test_detects_time_based_exercise(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('run')->andReturn([
            'exercise_type' => 'TIME',
        ]);

        $this->assertTrue($this->evaluator($databaseManager)->has_time_based_exercise(['run' => 330]));
    }

    public function test_arithmetic_remains_supported(): void
    {
        $this->assertSame(7, $this->evaluator()->evaluate_expression('1 + 3 * 2', []));
    }

    /** @see ASTCC-SEC-009 */
    public function test_shortcode_rejects_constant_function(): void
    {
        if (!defined('ASTCC_TEST_SECRET')) {
            define('ASTCC_TEST_SECRET', 'do-not-disclose');
        }

        $result = $this->evaluator()->process_expression([
            0,
            'constant("ASTCC_TEST_SECRET") matches "/^do/" ? 1 : 0',
        ]);

        $this->assertStringContainsString('Error: Function calls are not supported.', $result);
        $this->assertStringNotContainsString('do-not-disclose', $result);
    }

    /** @see ASTCC-SEC-009 */
    public function test_public_evaluation_rejects_function_calls(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Function calls are not supported.');

        $this->evaluator()->evaluate_expression('constant("PHP_VERSION")', []);
    }

    /**
     * TEXT values must stay strings instead of being rounded or crashing.
     *
     * @see ASTCC-BUG-002
     */
    public function test_text_variable_is_preserved_as_string(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('answer')->andReturn([
            'exercise_id' => 9,
            'is_time' => 0,
            'exercise_type' => 'TEXT',
        ]);
        $databaseManager->shouldReceive('get_latest_result_by_exercise_id')->with(9)->andReturn('hello');

        $values = $this->evaluator($databaseManager)->fetch_variables_from_db(['answer']);

        $this->assertSame(['answer' => 'hello'], $values);
    }

    /**
     * Numeric-looking TEXT values are still text.
     *
     * @see ASTCC-BUG-002
     */
    public function test_numeric_looking_text_variable_is_preserved_as_string(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('answer')->andReturn([
            'exercise_id' => 9,
            'is_time' => 0,
            'exercise_type' => 'TEXT',
        ]);
        $databaseManager->shouldReceive('get_latest_result_by_exercise_id')->with(9)->andReturn('00123');

        $values = $this->evaluator($databaseManager)->fetch_variables_from_db(['answer']);

        $this->assertSame(['answer' => '00123'], $values);
    }

    /**
     * HTML-bearing TEXT is escaped only when it becomes rendered output.
     *
     * @see ASTCC-BUG-002
     */
    public function test_html_bearing_text_variable_is_escaped_in_rendered_output(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('answer')->andReturn([
            'exercise_id' => 9,
            'is_time' => 0,
            'exercise_type' => 'TEXT',
        ]);
        $databaseManager->shouldReceive('get_latest_result_by_exercise_id')->with(9)->andReturn('<script>alert(1)</script>');

        $result = $this->evaluator($databaseManager)->process_expression([0, '$answer']);

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $result);
    }

    /**
     * TEXT comparisons use the raw stored value, not the escaped output.
     *
     * @see ASTCC-BUG-002
     */
    public function test_text_variable_comparison_uses_raw_value(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('answer')->andReturn([
            'exercise_id' => 9,
            'is_time' => 0,
            'exercise_type' => 'TEXT',
        ]);
        $databaseManager->shouldReceive('get_latest_result_by_exercise_id')->with(9)->andReturn('<b>x</b>');

        $result = $this->evaluator($databaseManager)->process_expression([0, "\$answer == '<b>x</b>'"]);

        $this->assertStringEndsWith('1', $result);
    }

    /**
     * Invalid COUNT values must fail with the variable name, not a strval fatal.
     *
     * @see ASTCC-BUG-002
     */
    public function test_nonnumeric_count_result_throws_exception_naming_variable(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('score')->andReturn([
            'exercise_id' => 11,
            'is_time' => 0,
            'exercise_type' => 'COUNT',
        ]);
        $databaseManager->shouldReceive('get_latest_result_by_exercise_id')->with(11)->andReturn('hello');

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("Variable 'score'");

        $this->evaluator($databaseManager)->fetch_variables_from_db(['score']);
    }

    /**
     * Invalid syntax is thrown by the evaluator and caught by the render path.
     *
     * @see ASTCC-BUG-002
     */
    public function test_invalid_syntax_throws_syntax_error(): void
    {
        $this->expectException(SyntaxError::class);

        $this->evaluator()->evaluate_expression('1 +', []);
    }

    /**
     * Invalid syntax must render an error instead of becoming a fatal.
     *
     * @see ASTCC-BUG-002
     */
    public function test_invalid_syntax_is_reported_in_rendered_output(): void
    {
        $result = $this->evaluator()->process_expression([0, '1 +']);

        $this->assertSame('Error: Invalid expression syntax.', $result);
    }

    /**
     * The real Symfony parser must bound nesting instead of exhausting the process.
     *
     * @see ASTCC-SEC-011
     */
    public function test_deeply_nested_expression_is_rejected_without_crashing(): void
    {
        $expression = str_repeat('(', 300) . '1' . str_repeat(')', 300);

        $result = $this->evaluator()->process_expression([0, $expression]);

        $this->assertSame('Error: Invalid expression syntax.', $result);
    }

    /**
     * Rendered output must not expose the expression, variable names, or metric values.
     *
     * @see ASTCC-SEC-004
     */
    public function test_rendered_output_does_not_leak_expression_or_metric_value(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('top_secret_metric')->andReturn([
            'exercise_id' => 21,
            'is_time' => 0,
            'exercise_type' => 'COUNT',
        ]);
        $databaseManager->shouldReceive('get_latest_result_by_exercise_id')->with(21)->andReturn('987654321');

        $result = $this->evaluator($databaseManager)->process_expression([0, '$top_secret_metric + 1']);

        $this->assertSame(987654322.0, $result);
        $this->assertStringNotContainsString('$top_secret_metric + 1', (string) $result);
        $this->assertStringNotContainsString('top_secret_metric', (string) $result);
        $this->assertStringNotContainsString('987654321', (string) $result);
        $this->assertStringNotContainsString('Debug', (string) $result);
        $this->assertStringNotContainsString('<!--', (string) $result);
    }

    /**
     * Evaluation errors must stay generic and never include the raw exception detail.
     *
     * @see ASTCC-SEC-004
     */
    public function test_evaluation_errors_do_not_leak_expression_payload(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('top_secret_metric')->andReturn(null);

        $result = $this->evaluator($databaseManager)->process_expression([0, '$top_secret_metric + 1']);

        $this->assertSame('Error: Unable to evaluate expression.', $result);
        $this->assertStringNotContainsString('top_secret_metric', $result);
    }

    /**
     * Quoted text with parentheses is not a function call.
     *
     * @see ASTCC-BUG-002
     */
    public function test_quoted_text_with_parentheses_is_not_a_function_call(): void
    {
        $evaluator = $this->evaluator();

        $this->assertFalse($evaluator->has_function_call("'call (me)'"));
        $this->assertFalse($evaluator->has_function_call('"call (me)"'));
        $this->assertFalse($evaluator->has_function_call("'it\\'s call (me)'"));
    }

    /**
     * Arithmetic and variable names are allowed by the AST function check.
     *
     * @see ASTCC-BUG-002
     */
    public function test_arithmetic_and_name_nodes_are_not_function_calls(): void
    {
        $evaluator = $this->evaluator();

        $this->assertFalse($evaluator->has_function_call('1 + 3 * 2'));
        $this->assertFalse($evaluator->has_function_call('$a + $b'));
    }

    /**
     * Function nodes are found anywhere in the parsed tree.
     *
     * @see ASTCC-BUG-002
     */
    public function test_nested_function_nodes_are_rejected(): void
    {
        $evaluator = $this->evaluator();

        $this->assertTrue($evaluator->has_function_call('constant("PHP_VERSION")'));
        $this->assertTrue($evaluator->has_function_call('1 + constant("PHP_VERSION")'));
        $this->assertTrue($evaluator->has_function_call('constant(enum("Foo"))'));
    }

    /**
     * Symfony accepts whitespace before a function call, so the AST check must too.
     *
     * @see ASTCC-BUG-002
     */
    public function test_function_node_with_whitespace_separator_is_rejected(): void
    {
        $evaluator = $this->evaluator();

        $this->assertTrue($evaluator->has_function_call("constant\n(\"PHP_VERSION\")"));
    }

    /**
     * HTML-bearing text results are escaped before reaching page HTML.
     *
     * @see ASTCC-BUG-002
     */
    public function test_html_bearing_text_result_is_escaped(): void
    {
        $this->assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            $this->evaluator()->format_result('<script>alert(1)</script>', false)
        );
    }
}
