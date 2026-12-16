<?php declare(strict_types=1);

/**
 * Contact controller for EventManager
 *
 * @package     EventManager
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.leuschel@metaways.de>
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * Contact controller for EventManager
 *
 * @package     EventManager
 * @subpackage  Controller
 */
class EventManager_Controller_Register_Contact extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<EventManager_Controller_Register_Contact> */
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
            Tinebase_Backend_Sql_Abstract::MODEL_NAME => EventManager_Model_Register_Contact::class,
            Tinebase_Backend_Sql_Abstract::TABLE_NAME => EventManager_Model_Register_Contact::TABLE_NAME,
            Tinebase_Backend_Sql_Abstract::MODLOG_ACTIVE => true,
        ]);
        $this->_modelName = EventManager_Model_Register_Contact::class;
        $this->_purgeRecords = false;
        // the grants of their registration or event, see checkFilterACL()
        $this->_doContainerACLChecks = true;
    }

    /**
     * a register contact has the grants of its event: a participant through its registration (registration_id), a
     * registrant directly (event_id, shared by the registrations of the event it registered) - a search (e.g.
     * Tinebase.autoComplete) finds only the register contacts of the events the user has the grant for
     *
     * They have no json api, they are read and written with their registration, which checks the grants of the event.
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

        $eventIds = EventManager_Controller_Event::getInstance()->search(null, null, false, true, $_action);
        $aclFilter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            EventManager_Model_Register_Contact::class,
            empty($eventIds) ? [
                ['field' => 'id', 'operator' => 'in', 'value' => []],
            ] : [[
                'condition' => Tinebase_Model_Filter_FilterGroup::CONDITION_OR,
                'filters'   => [
                    ['field' => EventManager_Model_Register_Contact::FLD_EVENT_ID, 'operator' => 'in',
                        'value' => $eventIds],
                    ['field' => EventManager_Model_Register_Contact::FLD_REGISTRATION_ID, 'operator' => 'definedBy',
                        'value' => [
                            ['field' => EventManager_Model_Registration::FLD_EVENT_ID, 'operator' => 'in',
                                'value' => $eventIds],
                        ]],
                ],
            ]]
        );
        $aclFilter->isImplicit(true);
        $_filter->addFilterGroup($aclFilter);
    }

    /**
     * no grant check of their own: they are read and written with their registration (see checkFilterACL())
     */
    protected function _checkGrant($_record, $_action, $_throw = true, $_errorMessage = null, $_oldRecord = null)
    {
        return true;
    }

    /**
     * the registrant of an event is one register contact for all its registrations, which expand it - the records
     * expanded so far in this request (cached by Tinebase_Record_Expander_DataRequest) are outdated now
     */
    protected function _inspectAfterUpdate($updatedRecord, $record, $currentRecord)
    {
        parent::_inspectAfterUpdate($updatedRecord, $record, $currentRecord);
        Tinebase_Record_Expander_DataRequest::clearCache();
    }

    protected function _inspectAfterDelete(Tinebase_Record_Interface $record)
    {
        parent::_inspectAfterDelete($record);
        Tinebase_Record_Expander_DataRequest::clearCache();
    }
}
