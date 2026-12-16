<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * controller for the localized texts of Forms_Model_FormItem
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_FormItemLocalization extends Tinebase_Controller_Record_PropertyLocalization
{
    use Forms_Controller_AclTrait;

    protected function __construct()
    {
        parent::__construct();
        // the texts get the grants of their form (delegated acl)
        $this->_doContainerACLChecks = true;
    }
}
