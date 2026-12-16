<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2007-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Matthias Greiling <m.greiling@metaways.de>
 */

// needed for bootstrap / autoloader
require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'TestHelper.php';

if (!Tinebase_Model_Filter_FilterGroup::$beStrict) {
    throw new Exception('unittests need to set Tinebase_Model_Filter_FilterGroup::$beStrict');
}
/**
 * @package     Tinebase
 */
class AllTests
{
    public static function suite()
    {
        (new Sales_Frontend_Cli)->createBoilerplatesIfEmpty();

        $node_total = isset($_ENV['NODE_TOTAL']) ? intval($_ENV['NODE_TOTAL']):1;
        $node_index = isset($_ENV['NODE_INDEX']) ? intval($_ENV['NODE_INDEX']):1;

        $suite = new \PHPUnit\Framework\TestSuite('tine Groupware All Tests');

        $suites = array(
            'Tasks',
            'Tinebase',
            'Felamimail',
            'Addressbook',
            'Calendar',
            'Sales',
            'Crm',
            'ActiveSync',
            'Admin',
            'Courses',
            'Timetracker',
            'Filemanager',
            'Projects',
            'HumanResources',
            'Inventory',
            'ExampleApplication',
            'SimpleFAQ',
            'CoreData',
            'Zend',
        );

        // this will not find ./library/OpenDocument/AllTests.php
        // ... but it had not been added previously neither. So nothing changed with regards to that
        foreach (new DirectoryIterator(__DIR__) as $dirIter) {
            if ($dirIter->isDir() && !$dirIter->isDot() &&
                is_file($dirIter->getPathname() . DIRECTORY_SEPARATOR . 'AllTests.php') &&
                'Scheduler' !== $dirIter->getFilename() &&
                !in_array($dirIter->getFilename(), $suites))
            {
                // TODO would be good to check here if suite belongs to an app and if app is installed

                $suites[] = $dirIter->getFilename();
            }
        }


        // for reproducibility, as suites may have the same estimated runtime, sort alphabetically first
        sort($suites, SORT_STRING);
        foreach ($suites as &$name) {
            $name = $name . '_AllTests';
        }

        // a unit is a whole suite (part 0) or a part of a suite: a suite with estimatedRunTimeOfParts() (Tinebase,
        // longer than all tests of any other node) is split, its parts can go to different nodes
        $units = [];
        foreach ($suites as $className) {
            if ($node_total > 1 && method_exists($className, 'estimatedRunTimeOfParts')) {
                foreach ($className::estimatedRunTimeOfParts() as $part => $time) {
                    $units[] = ['class' => $className, 'part' => $part, 'time' => $time];
                }
            } else {
                // NOTE: a suite without estimate counts a little - with 0 all of them would go to the same node
                $time = method_exists($className, 'estimatedRunTime') ? $className::estimatedRunTime() : 5;
                $units[] = ['class' => $className, 'part' => 0, 'time' => $time];
            }
        }

        if ($node_total > 1) {
            // sort by runtime, highest to lowest
            $sortedUnits = [];
            foreach ($units as $unit) {
                $sortedUnits[$unit['time']][] = $unit;
            }
            krsort($sortedUnits, SORT_NUMERIC);

            // each unit (the longest first) goes to the node with the lowest estimated runtime so far
            // NOTE: round robin put several long suites on the same node, which then took twice as long as the others
            $nodeRunTimes = array_fill(1, $node_total, 0);
            $nodeUnits = [];
            foreach (array_merge(...$sortedUnits) as $unit) {
                $node = array_search(min($nodeRunTimes), $nodeRunTimes);
                $nodeRunTimes[$node] += $unit['time'];
                $nodeUnits[$node][] = $unit;
            }
            $units = $nodeUnits[$node_index] ?? [];
        }

        foreach ($units as $unit) {
            $suite->addTest($unit['part'] ? $unit['class']::suite($unit['part']) : $unit['class']::suite());
        }

        return $suite;
    }
}
