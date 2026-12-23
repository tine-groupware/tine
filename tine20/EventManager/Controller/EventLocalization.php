<?php declare(strict_types=1);
/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * Event Localization controller class for EventManager application
 *
 * @package     EventManager
 * @subpackage  Controller
 */
class EventManager_Controller_EventLocalization extends Tinebase_Controller_Record_PropertyLocalization
{
    use EventManager_Controller_EventGrantsTrait;

    protected function __construct()
    {
        parent::__construct();
        // the texts get the grants of their event (delegated acl)
        $this->_doContainerACLChecks = true;
    }
}
