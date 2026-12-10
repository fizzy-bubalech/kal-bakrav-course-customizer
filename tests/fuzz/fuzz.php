<?php

/**
 * Randomized fuzz harness for the pure-logic surface.
 *
 * Targets:
 *   - ASTCC_Utilities::validate_quiz_answers()  (COUNT and TIME branches)
 *   - ASTCC_Utilities::time_to_seconds()
 *   - ASTCC_Expression_Evaluator::extract_variables()
 *   - ASTCC_Expression_Evaluator::format_result()  (numeric and TIME paths)
 *
 * Usage:
 *   php tests/fuzz/fuzz.php                    # 10000 iterations
 *   php tests/fuzz/fuzz.php --iterations=500000 # long run
 *   php tests/fuzz/fuzz.php --seed=1234        # reproducible
 *
 * Exit code is 1 when a crash signature appears that is not listed in
 * tests/fuzz/known-crashes.txt. Known crashes are listed by PHPUnit ticket
 * reference so the suite keeps running while the bug is open.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__, 2) . '/');
}

if (!function_exists('add_shortcode')) {
    function add_shortcode($tag = null, $callback = null)
    {
        return true;
    }
}

if (!function_exists('esc_html')) {
    function esc_html($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/src/vendor/autoload.php';
require dirname(__DIR__, 2) . '/src/includes/class-astcc-database-manager.php';
require dirname(__DIR__, 2) . '/src/includes/class-astcc-utilities.php';
require dirname(__DIR__, 2) . '/src/includes/class-astcc-quiz-handler.php';
require dirname(__DIR__, 2) . '/src/includes/class-astcc-expression-evaluator.php';

$options = getopt('', ['iterations::', 'seed::', 'verbose']);
$iterations = (int) ($options['iterations'] ?? 10000);
$seed = (int) ($options['seed'] ?? random_int(1, PHP_INT_MAX));
$verbose = isset($options['verbose']);

mt_srand($seed);

$utilities = new CourseCustomizer\ASTCC_Utilities();
$evaluator = new CourseCustomizer\ASTCC_Expression_Evaluator(
    Mockery::mock(CourseCustomizer\ASTCC_Database_Manager::class)
);

$known = [];
$knownFile = __DIR__ . '/known-crashes.txt';
if (is_file($knownFile)) {
    foreach (file($knownFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if ($line !== '' && !str_starts_with($line, '#')) {
            $known[trim($line)] = true;
        }
    }
}

$alphabet = array_merge(
    str_split('0123456789'),
    str_split(':-._+*/()[]{}<>"\' `$abcXYZאבג '),
    ["\t", "\n", "\0", '=&', 'href="', '<script>', '%%']
);

function signature(Throwable $e): string
{
    $message = preg_replace('/\s+/', ' ', $e->getMessage()) ?? '';

    return $e::class . ': ' . substr($message, 0, 80);
}

function random_string(array $alphabet, int $maxLength): string
{
    $length = mt_rand(0, $maxLength);
    $value = '';
    for ($i = 0; $i < $length; $i++) {
        $value .= $alphabet[mt_rand(0, count($alphabet) - 1)];
    }

    return $value;
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
}, E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE);

$found = [];
$iterationsWithCrashes = 0;
$startedAt = microtime(true);

for ($i = 0; $i < $iterations; $i++) {
    $input = random_string($alphabet, 40);
    $isTime = (bool) mt_rand(0, 1);

    $calls = [
        'validate_quiz_answers' => static fn () => $utilities->validate_quiz_answers($input, $isTime),
        'time_to_seconds' => static fn () => $utilities->time_to_seconds($input),
        'extract_variables' => static fn () => $evaluator->extract_variables($input),
        'format_result' => static fn () => $evaluator->format_result($input, $isTime),
    ];

    foreach ($calls as $name => $call) {
        try {
            $call();
        } catch (Throwable $e) {
            $iterationsWithCrashes++;
            $key = $name . ' | ' . signature($e);
            $found[$key] = ($found[$key] ?? 0) + 1;
            if ($verbose) {
                fprintf(STDERR, "[%s] %s input=%s\n", $name, signature($e), json_encode($input, JSON_UNESCAPED_UNICODE));
            }
        }
    }
}

restore_error_handler();

$elapsed = microtime(true) - $startedAt;
$unknown = [];

echo sprintf("fuzz seed=%d iterations=%d calls=%d elapsed=%.1fs\n", $seed, $iterations, $iterations * 4, $elapsed);

if ($found === []) {
    echo "no crashes\n";
    exit(0);
}

foreach ($found as $key => $count) {
    $knownHit = isset($known[$key]);
    echo sprintf("%s  x%d  %s\n", $knownHit ? 'known  ' : 'UNKNOWN', $count, $key);
    if (!$knownHit) {
        $unknown[$key] = $count;
    }
}

if ($unknown !== []) {
    echo "\nUnexpected crashes:\n";
    foreach (array_keys($unknown) as $key) {
        echo "  - $key\n";
    }
    echo "\nAdd the signature to tests/fuzz/known-crashes.txt only when it maps to an open ticket.\n";
    exit(1);
}

exit(0);
