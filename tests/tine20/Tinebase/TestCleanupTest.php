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
        $result = $test->run();

        $this->assertTrue($result->wasSuccessful());
        $this->assertSame(['cleanup b', 'test', 'cleanup c', 'cleanup a', 'tearDown'], $test->log);
    }

    public function testCleanupsRunIfTheTestFails(): void
    {
        $test = $this->_getTestWithCleanups();
        $test->fail = true;
        $result = $test->run();

        $this->assertSame(1, $result->failureCount());
        $this->assertSame(['cleanup b', 'test', 'cleanup c', 'cleanup a', 'tearDown'], $test->log);
    }

    public function testAllCleanupsRunIfOneFails(): void
    {
        $test = $this->_getTestWithCleanups();
        $test->failingCleanup = true;
        $result = $test->run();

        $this->assertSame(1, $result->errorCount());
        $this->assertSame('cleanup c failed', $result->errors()[0]->exceptionMessage());
        $this->assertSame(['cleanup b', 'test', 'cleanup c', 'cleanup a', 'tearDown'], $test->log);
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

            protected function tearDown(): void
            {
                $this->log[] = 'tearDown';
            }
        };
    }
}
