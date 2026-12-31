<?php declare(strict_types=1);
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tests
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * cleanups of a test (e.g. restore a config): they run at the end of the test method - also if the test fails - in
 * reverse order of their registration
 *
 * Use them instead of a local Tinebase_RAII variable (destroyed at the end of its scope or by unset()): Xdebug in
 * mode develop (the default of the dev docker image) keeps references to the local variables of the frames of the
 * last exceptions, also of caught ones. Such a RAII is then destroyed much later - in another test or at shutdown,
 * when e.g. the log is closed already.
 *
 * @package     Tests
 */
trait TestCleanupTrait
{
    /**
     * @var Closure[]
     */
    private array $_testCleanups = [];

    /**
     * registers $cleanup to run at the end of the test - returns a closure that runs it earlier (only once)
     */
    protected function _addCleanup(Closure $cleanup): Closure
    {
        $done = false;
        $runOnce = function () use ($cleanup, &$done): void {
            if (!$done) {
                $done = true;
                $cleanup();
            }
        };
        $this->_testCleanups[] = $runOnce;
        return $runOnce;
    }

    /**
     * runs the test method, then the cleanups of the test (before the tear down)
     */
    protected function invokeTestMethod(string $methodName, array $testArguments): mixed
    {
        try {
            return parent::invokeTestMethod($methodName, $testArguments);
        } finally {
            $this->_runCleanups();
        }
    }

    /**
     * runs the cleanups not run yet in reverse order - all of them, the first exception is thrown afterwards
     */
    protected function _runCleanups(): void
    {
        $exception = null;
        while (null !== ($cleanup = array_pop($this->_testCleanups))) {
            try {
                $cleanup();
            } catch (Throwable $t) {
                $exception ??= $t;
            }
        }
        if (null !== $exception) {
            throw $exception;
        }
    }
}
