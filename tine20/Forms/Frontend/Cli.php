<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Frontend
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * cli frontend of Forms (e.g. the demo data: Forms.createDemoData, Tinebase.createAllDemoData)
 *
 * @package     Forms
 * @subpackage  Frontend
 */
class Forms_Frontend_Cli extends Tinebase_Frontend_Cli_Abstract
{
    /**
     * the internal name of the application
     *
     * @var string
     */
    protected $_applicationName = Forms_Config::APP_NAME;
}
