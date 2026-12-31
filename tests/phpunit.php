<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * Runs PHPUnit and replaces each class with a suite() method, e.g. AllTests.php, with the files of its test classes.
 * PHPUnit 10+ does not support suite() any more.
 *
 * usage, in tests/tine20 or tests/setup: php ../phpunit.php [PHPUnit options] AllTests.php
 *
 * @package     Tests
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

define('PHPUNIT_COMPOSER_INSTALL', dirname(__DIR__) . '/tine20/vendor/autoload.php');

require_once getcwd() . '/bootstrap.php';

$arguments = [];
foreach ($_SERVER['argv'] as $index => $argument) {
    if ($index > 0 && str_ends_with($argument, '.php') && is_file($argument)) {
        // not by the autoloader, tests/setup and tests/tine20 both have a class AllTests
        require_once realpath($argument);
        $className = str_replace('/', '_', substr($argument, 0, -strlen('.php')));
        if (method_exists($className, 'suite')) {
            array_push($arguments, ...$className::suite()->getFiles());
            continue;
        }
    }
    $arguments[] = $argument;
}

exit((new PHPUnit\TextUI\Application())->run($arguments));
