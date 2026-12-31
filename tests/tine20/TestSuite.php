<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tests
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * Collects the test classes of the suite() methods, tests/phpunit.php passes their files to PHPUnit.
 */
class TestSuite
{
    /**
     * @var array<class-string, true>
     */
    private array $testClasses = [];

    /**
     * @param class-string $className a test class or another class with a suite() method
     */
    public function addTestSuite(string $className): void
    {
        if (method_exists($className, 'suite')) {
            $this->addTest($className::suite());
            return;
        }

        $this->testClasses[$className] = true;
    }

    public function addTest(self $suite): void
    {
        $this->testClasses += $suite->testClasses;
    }

    /**
     * @return list<string>
     */
    public function getFiles(): array
    {
        return array_map(
            fn(string $className) => (new ReflectionClass($className))->getFileName(),
            array_keys($this->testClasses)
        );
    }
}
