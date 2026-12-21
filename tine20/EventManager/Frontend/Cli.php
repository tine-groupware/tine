<?php

declare(strict_types=1);

/**
 * Tine 2.0
 * @package     EventManager
 * @subpackage  Frontend
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.leuschel@metaways.de>
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * cli server for EventManager
 *
 * This class handles cli requests for the EventManager
 *
 * @package     EventManager
 * @subpackage  Frontend
 */
class EventManager_Frontend_Cli extends Tinebase_Frontend_Cli_Abstract
{
    /**
     * the internal name of the application
     *
     * @var string
     */
    protected $_applicationName = 'EventManager';

    /**
     * import events
     *
     * @param Zend_Console_Getopt $_opts
     */
    public function import($_opts)
    {
        parent::_import($_opts);
    }

    /**
     * dry run of the migration of the options to Forms (update EventManager 20.3): everything runs in a transaction
     * that is rolled back, prints what would be migrated and the unclear cases
     *
     * usage: php tine20.php --method=EventManager.analyzeOptionsMigration
     *
     * @param Zend_Console_Getopt $_opts
     * @return int
     */
    public function analyzeOptionsMigration($_opts): int
    {
        $this->_checkAdminRight();

        $report = (new EventManager_Setup_OptionsMigration())->migrate(true);
        echo sprintf(
            "Events: %d, questions: %d, responses: %d, answers: %d\n",
            $report['events'],
            $report['items'],
            $report['responses'],
            $report['answers']
        );
        foreach (['errors', 'skipped', 'unclear', 'places'] as $key) {
            if (count($report[$key]) > 0) {
                echo "\n" . ucfirst($key) . " (" . count($report[$key]) . "):\n";
                foreach ($report[$key] as $text) {
                    echo '- ' . $text . "\n";
                }
            }
        }
        return count($report['errors']) > 0 ? 1 : 0;
    }
}
