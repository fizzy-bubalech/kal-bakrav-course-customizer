<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap.
 *
 * The plugin classes are not PSR-4 loadable (filenames do not match class names),
 * so they are required explicitly. WordPress is not loaded: unit tests stub the
 * functions they need with Brain Monkey.
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}

if (!defined('OBJECT')) {
    define('OBJECT', 'OBJECT');
}

require dirname(__DIR__) . '/tests/vendor/autoload.php';
require dirname(__DIR__) . '/src/vendor/autoload.php';
require_once __DIR__ . '/TestCase.php';

$includes = dirname(__DIR__) . '/src/includes/';

require_once $includes . 'class-astcc-database-manager.php';
require_once $includes . 'class-astcc-uninstaller.php';
require_once $includes . 'class-astcc-utilities.php';
require_once $includes . 'class-astcc-quiz-handler.php';
require_once $includes . 'class-astcc-expression-evaluator.php';
require_once $includes . 'class-astcc-reports.php';
require_once $includes . 'class-astcc-shortcodes.php';
require_once $includes . 'class-astcc-data-visualization.php';
