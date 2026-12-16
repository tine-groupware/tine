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
        EventManager_Model_Registration::MODEL_NAME_PART,
        EventManager_Model_Appointment::MODEL_NAME_PART,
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

    /**
     * the evaluation of the answers of the registrations of an event (read grant of the event), like the evaluation
     * of a form of the app Forms (tab "Evaluation" of the event dialog) - null: the event has no form
     *
     * @param string $eventId
     * @param string $language of the texts of the form, default (null): the language of the user
     * @return array
     */
    public function getEventEvaluation($eventId, $language = null)
    {
        return EventManager_Controller_Event::getInstance()->getFormEvaluation(
            (string)$eventId,
            null === $language ? null : (string)$language
        );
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
