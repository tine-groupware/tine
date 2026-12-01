<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tinebase
 * @subpackage  Filter
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

/**
 * controller of the test model delegating its acl to a dynamic record
 *
 * @extends Tinebase_Controller_Record_Abstract<Tinebase_Model_Filter_DelegatedAclDynamicTestRecord>
 */
class Tinebase_Controller_Filter_DelegatedAclDynamicTestRecord extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Tinebase_Controller_Filter_DelegatedAclDynamicTestRecord> */
    use Tinebase_Controller_SingletonTrait;

    protected function __construct()
    {
        $this->_applicationName = Tinebase_Config::APP_NAME;
        $this->_modelName = Tinebase_Model_Filter_DelegatedAclDynamicTestRecord::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql_Abstract::MODEL_NAME => $this->_modelName,
            Tinebase_Backend_Sql_Abstract::TABLE_NAME =>
                Tinebase_Model_Filter_DelegatedAclDynamicTestRecord::TABLE_NAME,
            Tinebase_Backend_Sql_Abstract::MODLOG_ACTIVE => false,
        ]);
        $this->_purgeRecords = true;
        $this->_doContainerACLChecks = true;
        $this->_doRightChecks = false;
    }
}
