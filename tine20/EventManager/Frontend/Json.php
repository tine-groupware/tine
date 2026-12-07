<?php

declare(strict_types=1);

/**
 * Tine 2.0
 * 
 * @package     EventManager
 * @subpackage  Frontend
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de> Tonia Wulff <t.leuschel@metaways.de>
 * @copyright   Copyright (c) 2020-2025 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 *
 * This class handles all Json requests for the EventManager application
 *
 * @package     EventManager
 * @subpackage  Frontend
 */
class EventManager_Frontend_Json extends Tinebase_Frontend_Json_Abstract
{
    protected $_configuredModels = [
        EventManager_Model_Event::MODEL_NAME_PART,
        EventManager_Model_Option::MODEL_NAME_PART,
        EventManager_Model_BookedOption::MODEL_NAME_PART,
        EventManager_Model_Registration::MODEL_NAME_PART,
        EventManager_Model_Selection::MODEL_NAME_PART,
        EventManager_Model_Appointment::MODEL_NAME_PART,
        EventManager_Model_TextOption::MODEL_NAME_PART,
        EventManager_Model_CheckboxOption::MODEL_NAME_PART,
        EventManager_Model_TextInputOption::MODEL_NAME_PART,
        EventManager_Model_FileOption::MODEL_NAME_PART,
        EventManager_Model_Selections_Checkbox::MODEL_NAME_PART,
        EventManager_Model_Selections_TextInput::MODEL_NAME_PART,
        EventManager_Model_Selections_File::MODEL_NAME_PART,
        EventManager_Model_OptionsRule::MODEL_NAME_PART,
        EventManager_Model_Register_Contact::MODEL_NAME_PART,
        EventManager_Model_ImageMetadata::MODEL_NAME_PART,
    ];
    
    /**
     * the constructor
     */
    public function __construct()
    {
        $this->_applicationName = EventManager_Config::APP_NAME;
    }

    /**
     * saves an event with its form and registrations - the answers of the registrations are not checked (the
     * admin may change everything, also book a full choice)
     *
     * @param array $recordData
     * @param bool $duplicateCheck
     * @return array
     */
    public function saveEvent($recordData, $duplicateCheck = true)
    {
        return $this->_withoutFormsValidation(fn() => $this->_save(
            $recordData,
            EventManager_Controller_Event::getInstance(),
            EventManager_Model_Event::MODEL_NAME_PART,
            'id',
            [$duplicateCheck]
        ));
    }

    /**
     * @param array $recordData
     * @param bool $duplicateCheck
     * @return array
     */
    public function saveRegistration($recordData, $duplicateCheck = true)
    {
        return $this->_withoutFormsValidation(fn() => $this->_save(
            $recordData,
            EventManager_Controller_Registration::getInstance(),
            EventManager_Model_Registration::MODEL_NAME_PART,
            'id',
            [$duplicateCheck]
        ));
    }

    protected function _withoutFormsValidation(callable $fn)
    {
        $old = Forms_Controller_FormResponse::getInstance()->doValidation(false);
        try {
            return $fn();
        } finally {
            Forms_Controller_FormResponse::getInstance()->doValidation($old);
        }
    }

    public function getRegistryData()
    {
        $registryData = parent::getRegistryData();

        // field picker of the public registration form (EventEditDialog)
        $registryData['contactFields'] = [
            'fields'         => EventManager_Model_ContactFields::FIELDS,
            'defaultFields'  => EventManager_Model_ContactFields::DEFAULT_FIELDS,
            'requiredFields' => EventManager_Model_ContactFields::DEFAULT_REQUIRED_FIELDS,
        ];

        try {
            $eventContainerName = EventManager_Config::getInstance()
                ->get(EventManager_Config::EVENT_SHARED_CONTAINER_NAME);
            $container = EventManager_Setup_Initialize::_getOrCreateSharedEventContainer(
                $eventContainerName,
                EventManager_Model_Event::class,
                EventManager_Config::APP_NAME
            );

            $container->account_grants = Tinebase_Container::getInstance()
                ->getGrantsOfAccount(Tinebase_Core::getUser(), $container->getId())
                ->toArray();

            $registryData[EventManager_Config::EVENT_SHARED_CONTAINER_NAME] = $container->toArray();
        } catch (Tinebase_Exception_NotFound $e) {
            // container not initialized yet. Leave unset, frontend falls back
        }

        return $registryData;
    }
}
