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
        $this->_doContainerACLChecks = false;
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
