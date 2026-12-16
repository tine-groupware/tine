<?php declare(strict_types=1);
/**
 * Contact Address controller for EventManager
 *
 * @package     EventManager
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * @extends Tinebase_Controller_Record_Abstract<EventManager_Model_Register_ContactPropertiesAddress>
 */
class EventManager_Controller_Register_ContactPropertiesAddress extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<EventManager_Controller_Register_ContactPropertiesAddress> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = EventManager_Config::APP_NAME;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql_Abstract::MODEL_NAME => EventManager_Model_Register_ContactPropertiesAddress::class,
            Tinebase_Backend_Sql_Abstract::TABLE_NAME => EventManager_Model_Register_ContactPropertiesAddress::TABLE_NAME,
            Tinebase_Backend_Sql_Abstract::MODLOG_ACTIVE => true,
        ]);
        $this->_modelName = EventManager_Model_Register_ContactPropertiesAddress::class;
        $this->_purgeRecords = false;
        // the grants of their register contact, see checkFilterACL()
        $this->_doContainerACLChecks = true;
    }

    /**
     * an address has the grants of its register contact (EventManager_Controller_Register_Contact::checkFilterACL()):
     * a search finds only the addresses of the register contacts of the events the user has the grant for
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param string $_action get|update|export|sync
     */
    public function checkFilterACL(Tinebase_Model_Filter_FilterGroup $_filter, $_action = self::ACTION_GET)
    {
        if (!$this->_doContainerACLChecks || $_filter->doIgnoreAcl()) {
            return;
        }
        if ($_filter->getCondition() !== Tinebase_Model_Filter_FilterGroup::CONDITION_AND) {
            $_filter->andWrapItself();
            $_filter->isImplicit(true);
        }

        $contactIds = EventManager_Controller_Register_Contact::getInstance()
            ->search(null, null, false, true, $_action);
        $aclFilter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            EventManager_Model_Register_ContactPropertiesAddress::class,
            [[
                'field'     => empty($contactIds) ? 'id' : EventManager_Model_Register_ContactPropertiesAddress::FLD_CONTACT_ID,
                'operator'  => 'in',
                'value'     => $contactIds,
            ]]
        );
        $aclFilter->isImplicit(true);
        $_filter->addFilterGroup($aclFilter);
    }

    /**
     * no grant check of their own: they are read and written with their register contact (see checkFilterACL())
     */
    protected function _checkGrant($_record, $_action, $_throw = true, $_errorMessage = null, $_oldRecord = null)
    {
        return true;
    }
}
