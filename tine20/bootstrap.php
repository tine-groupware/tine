<?php
/**
 * tine Groupware
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 * @copyright   Copyright (c) 2008-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

if (class_exists('Tideways\Profiler')) {
    if (!\Tideways\Profiler::isStarted()) {
        \Tideways\Profiler::start([]);
    }
    \Tideways\Profiler::enableCallgraphProfiler();
    \Tideways\Profiler::enableTracingProfiler();
}

// All server operations are done in UTC
date_default_timezone_set('UTC');

// disable magic_quotes_runtime
ini_set('magic_quotes_runtime', 0);

// display errors we can't handle ourselves
error_reporting(E_COMPILE_ERROR | E_CORE_ERROR | E_ERROR | E_PARSE);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('default_charset', 'UTF-8');

if (extension_loaded('mbstring')) {
    mb_internal_encoding("UTF-8");
}

// CLI: stop if the shell working directory is stale after a switch of the release symlink.
// The shell keeps the old directory, thus a relative call (php tine20.php) runs the old release.
if (PHP_SAPI === 'cli') {
    (static function () {
        $cwd = getcwd();
        $pwd = getenv('PWD');
        if (! $cwd || ! $pwd || ! str_starts_with($cwd . '/', __DIR__ . '/')) {
            return;
        }
        $pwdReal = realpath($pwd);
        $relPath = substr($cwd, strlen(__DIR__));
        if (! $pwdReal || $pwdReal === $cwd || ! str_ends_with($pwdReal, $relPath)) {
            return;
        }
        $otherRelease = substr($pwdReal, 0, strlen($pwdReal) - strlen($relPath));
        if ($otherRelease !== __DIR__ && is_file($otherRelease . '/bootstrap.php')) {
            fwrite(STDERR, "ERROR: stale working directory $cwd\n"
                . "$pwd now points to $pwdReal\n"
                . "Run \"cd $pwd\" and try again.\n");
            exit(1);
        }
    })();
}

// intialize composers autoloader
$autoloader = require __DIR__ . '/vendor/autoload.php';

// activate our own error handler after autoloader initialization
set_error_handler('Tinebase_Core::errorHandler', E_ALL | E_DEPRECATED);

$memoryReserve = str_repeat('x', 1024 * 1024 * 1); // reserve 1 MB of memory
register_shutdown_function(function () use (&$memoryReserve) {
    $memoryReserve = null; // release reserved memory
    $error = error_get_last();
    if ($error !== null && str_contains($error['message'], 'Allowed memory size')) {

        Tinebase_Exception::log(new Tinebase_Exception('OOM Error: ' . print_r($error, true)));
        
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: application/json');
            echo '{"error":{"code":-32000,"message":"Out Of Memory","data":{"message":"Out Of Memory","code":550}},"jsonrpc":"2.0"}';
        }
    }
});
