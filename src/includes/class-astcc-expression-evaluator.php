<?php

namespace CourseCustomizer;

if (!defined("ABSPATH")) {
    exit(); // Exit if accessed directly
}

require_once __DIR__ . "/../vendor/autoload.php";

use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\ExpressionLanguage\Node\FunctionNode;
use Symfony\Component\ExpressionLanguage\Node\Node;
use Symfony\Component\ExpressionLanguage\SyntaxError;
use Exception;
use DateTime;

class ASTCC_Expression_Evaluator
{
    private $database_manager;

    /**
     * Constructor for ASTCC_Expression_Evaluator
     *
     * @param ASTCC_Database_Manager|null $database_manager
     */
    public function __construct(ASTCC_Database_Manager $database_manager = null)
    {
        $this->database_manager =
            $database_manager ?? new ASTCC_Database_Manager();
        add_shortcode("eval", [$this, "eval_on_page_shortcode"]);
    }

    /**
     * Evaluate expressions on page
     *
     * @param string $content
     * @return string
     */
    public function eval_on_page_expressions($content)
    {
        return preg_replace_callback(
            '/%%\s*(.*?\$[a-zA-Z_].*?)\s*%%/',
            [$this, "process_expression"],
            $content
        );
    }

    /**
     * Shortcode for evaluating expressions on page
     *
     * @param array $atts
     * @param string|null $content
     * @return string
     */
    public function eval_on_page_shortcode($atts, $content = null)
    {
        if ($content == null) {
            $a = shortcode_atts(["formula" => ""], $atts);
            $expression = $a["formula"];
        } else {
            $expression = $content;
        }

        return $this->process_expression([0, $expression]);
    }

    /**
     * Process the expression
     *
     * @param array $match
     * @return string
     */
    public function process_expression($match)
    {
        $expression = trim($match[1]);
        $decoded_expression = html_entity_decode(
            $expression,
            ENT_QUOTES,
            "UTF-8"
        );

        // Add debug output
        $debug = "<!-- Debug: Expression = " . htmlspecialchars($decoded_expression) . " -->\n";

        try {
            if ($this->has_function_call($decoded_expression)) {
                return $debug . "Error: Function calls are not supported.";
            }

            $variables = $this->extract_variables($decoded_expression);
            $debug .= "<!-- Debug: Variables = " . print_r($variables, true) . " -->\n";

            if ($this->is_dbtype_variable($variables)) {
                return $debug . "<!-- dbtype variable detected-->";
            }

            $variables_and_values = $this->fetch_variables_from_db($variables);
            $debug .= "<!-- Debug: Values = " . print_r($variables_and_values, true) . " -->\n";

            $has_time_based = $this->has_time_based_exercise(
                $variables_and_values
            );
            $debug .= "<!-- Debug: Is time based = " . ($has_time_based ? 'true' : 'false') . " -->\n";

            $result = $this->evaluate_expression(
                $decoded_expression,
                $variables_and_values
            );
            $debug .= "<!-- Debug: Result = " . print_r($result, true) . " -->\n";

            return $debug . $this->format_result($result, $has_time_based);
        } catch (SyntaxError $e) {
            return $debug . "<!-- Error: Invalid expression " . $e . "-->";
        } catch (Exception $e) {
            return $debug . "<!--Error: " . $e->getMessage() . "-->";
        }
        return $debug . "<!--Error: Unknown-->";
    }

    /**
     * Check if variable is a dbtype variable
     *
     * @param array $variables
     * @return bool
     */
    public function is_dbtype_variable($variables)
    {
        foreach ($variables as $variable) {
            if (strpos($variable, "_dbtype")) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if expression has a function call
     *
     * @param string $expression
     * @return bool
     */
    public function has_function_call($expression)
    {
        // Function calls are not part of the plugin's arithmetic expression contract.
        // Let Symfony's parser classify the expression instead of guessing with
        // regular expressions, then reject any FunctionNode in the parsed tree.
        $expression = (string) $expression;
        $expressionLanguage = new ExpressionLanguage();
        $parsed_expression = $expressionLanguage->parse(
            str_replace('$', "", $expression),
            $this->extract_variables($expression)
        );

        return $this->contains_function_node($parsed_expression->getNodes());
    }

    /**
     * Recursively check a parsed expression tree for a function call.
     *
     * @param Node $node
     * @return bool
     */
    private function contains_function_node(Node $node)
    {
        if ($node instanceof FunctionNode) {
            return true;
        }

        foreach ($node->nodes as $child) {
            if ($child instanceof Node && $this->contains_function_node($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extract variables from expression
     *
     * @param string $expression
     * @return array
     */
    public function extract_variables($expression)
    {
        $variables = [];
        preg_match_all(
            '/\s*\$([a-zA-Z_][a-zA-Z0-9_]*)/',
            $expression,
            $matches
        );
        $variables = $matches[1];

        return array_unique($variables);
    }

    /**
     * Fetch variables from database
     *
     * @param array $variables
     * @return array
     * @throws Exception
     */
    public function fetch_variables_from_db($variables)
    {
        $variables_and_values = [];

        foreach ($variables as $variable) {
            $exercise = $this->database_manager->get_exercise_by_name(
                $variable
            );
            if ($exercise === null) {
                throw new Exception(
                    "Variable '$variable' not found in database."
                );
            }
            $exercise_id = $exercise["exercise_id"];
            $exercise_type = $exercise["exercise_type"];
            $value = $this->database_manager->get_latest_result_by_exercise_id(
                $exercise_id
            );

            if ($value === null) {
                throw new Exception(
                    "Metric entry '$variable' not found for user."
                );
            }

            if ($exercise_type === "TEXT") {
                // Preserve TEXT answers, including numeric-looking ones, as strings.
                $variables_and_values[$variable] = $value;
            } elseif (is_numeric($value) && is_finite((float) $value)) {
                $variables_and_values[$variable] = round((float) $value, 0);
            } else {
                throw new Exception(
                    "Variable '$variable' has a non-numeric $exercise_type result."
                );
            }
        }

        return $variables_and_values;
    }

    /**
     * Check if there's a time-based exercise
     *
     * @param array $variables_and_values
     * @return bool
     */
    public function has_time_based_exercise($variables_and_values)
    {
        foreach ($variables_and_values as $variable => $value) {
            $exercise = $this->database_manager->get_exercise_by_name(
                $variable
            );
            if ($exercise !== null && $exercise["exercise_type"] == "TIME") {
                return true;
            }
        }
        return false;
    }

    /**
     * Evaluate the expression
     *
     * @param string $expression
     * @param array $variable_values
     * @return mixed
     */
    public function evaluate_expression($expression, $variable_values)
    {
        if ($this->has_function_call($expression)) {
            throw new Exception("Function calls are not supported.");
        }

        $expressionLanguage = new ExpressionLanguage();
        $stripped_expression = str_replace('$', "", $expression);

        // Convert DateTime objects to seconds for evaluation
        foreach ($variable_values as $key => $value) {
            if ($value instanceof DateTime) {
                $variable_values[$key] = $value->getTimestamp();
            }
        }

        return $expressionLanguage->evaluate(
            $stripped_expression,
            $variable_values
        );
    }

    /**
     * Format the result
     *
     * @param mixed $result
     * @param bool $is_time
     * @return float|string
     */
    public function format_result($result, $is_time)
    {
        if ($is_time) {
            if (!is_numeric($result) || !is_finite((float) $result)) {
                return "Invalid time";
            }

            $seconds = round((float) $result);
            if ($seconds <= 0) {
                return "Invalid time";
            }

            $time = new DateTime("@$seconds");
            return $time->format("H:i:s");
        }

        if (is_bool($result)) {
            return $result ? "1" : "0";
        }

        if ($result === null || is_array($result) || is_object($result) || is_resource($result)) {
            return "";
        }

        if (is_numeric($result) && is_finite((float) $result)) {
            return round((float) $result, 0);
        }

        if (is_string($result)) {
            return esc_html($result);
        }

        return "";
    }
}
