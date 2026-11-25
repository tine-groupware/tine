<?php

/**
 * tine Groupware
 *
 * @package     HumanResources
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * versions of working time schemes - dependent records of HumanResources_Model_WorkingTimeScheme, the acl is checked
 * there
 *
 * @package     HumanResources
 * @subpackage  Controller
 */
class HumanResources_Controller_WorkingTimeSchemeVersion extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<HumanResources_Controller_WorkingTimeSchemeVersion> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = HumanResources_Config::APP_NAME;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::TABLE_NAME    => HumanResources_Model_WorkingTimeSchemeVersion::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true,
            Tinebase_Backend_Sql::MODEL_NAME    => HumanResources_Model_WorkingTimeSchemeVersion::class,
        ]);
        $this->_modelName = HumanResources_Model_WorkingTimeSchemeVersion::class;
        $this->_purgeRecords = false;
        $this->_doContainerACLChecks = false;
    }

    /**
     * same rights as for the working time schemes
     *
     * @param string $_action {get|create|update|delete}
     * @return void
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _checkRight($_action)
    {
        if (! $this->_doRightChecks) {
            return;
        }

        $user = Tinebase_Core::getUser();
        if (
            self::ACTION_GET !== $_action &&
            !$user->hasRight(HumanResources_Config::APP_NAME, HumanResources_Acl_Rights::MANAGE_EMPLOYEE)
        ) {
            throw new Tinebase_Exception_AccessDenied('You are not allowed to ' . $_action
                . ' working time scheme versions.');
        }
        parent::_checkRight($_action);
    }
}
