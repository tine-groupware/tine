<?php declare(strict_types=1);
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * Test class for TestCleanupTrait - the cleanups of the tests
 */
class Tinebase_TestCleanupTest extends TestCase
{
    public function testCleanupsRunAtTheEndOfTheTest(): void
    {
        $test = $this->_getTestWithCleanups();
        $test->runTestWithCleanups();

        $this->assertSame(['cleanup b', 'test', 'cleanup c', 'cleanup a'], $test->log);
    }

    public function testCleanupsRunIfTheTestFails(): void
    {
        $test = $this->_getTestWithCleanups();
        $test->fail = true;
        try {
            $test->runTestWithCleanups();
            $this->fail('failure of the test expected');
        } catch (\PHPUnit\Framework\AssertionFailedError $e) {
            $this->assertSame('fails on purpose', $e->getMessage());
        }

        $this->assertSame(['cleanup b', 'test', 'cleanup c', 'cleanup a'], $test->log);
    }

    public function testAllCleanupsRunIfOneFails(): void
    {
        $test = $this->_getTestWithCleanups();
        $test->failingCleanup = true;
        try {
            $test->runTestWithCleanups();
            $this->fail('exception of the cleanup expected');
        } catch (Tinebase_Exception $e) {
            $this->assertSame('cleanup c failed', $e->getMessage());
        }

        $this->assertSame(['cleanup b', 'test', 'cleanup c', 'cleanup a'], $test->log);
    }

    protected function _getTestWithCleanups(): \PHPUnit\Framework\TestCase
    {
        return new class ('testWithCleanups') extends \PHPUnit\Framework\TestCase {
            use TestCleanupTrait;

            public array $log = [];
            public bool $fail = false;
            public bool $failingCleanup = false;

            public function testWithCleanups(): void
            {
                $this->_addCleanup(function () {
                    $this->log[] = 'cleanup a';
                });
                $runEarly = $this->_addCleanup(function () {
                    $this->log[] = 'cleanup b';
                });
                $this->_addCleanup(function () {
                    $this->log[] = 'cleanup c';
                    if ($this->failingCleanup) {
                        throw new Tinebase_Exception('cleanup c failed');
                    }
                });
                $runEarly();
                // only once
                $runEarly();
                $this->log[] = 'test';
                if ($this->fail) {
                    $this->fail('fails on purpose');
                }
            }

            public function runTestWithCleanups(): void
            {
                $this->invokeTestMethod('testWithCleanups', []);
            }
        };
    }
}
