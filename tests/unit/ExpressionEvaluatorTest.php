<?php

declare(strict_types=1);

namespace ASTCC\Tests\Unit;

use ASTCC\Tests\TestCase;
use Brain\Monkey\Functions;
use CourseCustomizer\ASTCC_Database_Manager;
use CourseCustomizer\ASTCC_Expression_Evaluator;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

final class ExpressionEvaluatorTest extends TestCase
{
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
     * TEXT values must not crash expression evaluation.
     *
     * @see ASTCC-BUG-002
     */
    #[Group('known-bug')]
    public function test_text_variable_does_not_fatal(): void
    {
        $databaseManager = Mockery::mock(ASTCC_Database_Manager::class);
        $databaseManager->shouldReceive('get_exercise_by_name')->with('answer')->andReturn([
            'exercise_id' => 9,
            'is_time' => 0,
            'exercise_type' => 'TEXT',
        ]);
        $databaseManager->shouldReceive('get_latest_result_by_exercise_id')->with(9)->andReturn('hello');

        $values = $this->evaluator($databaseManager)->fetch_variables_from_db(['answer']);

        $this->assertArrayHasKey('answer', $values);
    }
}
