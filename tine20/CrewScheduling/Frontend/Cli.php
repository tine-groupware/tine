<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     CrewScheduling
 * @subpackage  Frontend
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Jan Evers <j.evers@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * cli server for CrewScheduling
 *
 * @package     CrewScheduling
 * @subpackage  Frontend
 */
class CrewScheduling_Frontend_Cli extends Tinebase_Frontend_Cli_Abstract
{
    /**
     * the internal name of the application
     *
     * @var string
     */
    protected $_applicationName = CrewScheduling_Config::APP_NAME;
}
