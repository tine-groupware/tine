<?php

declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     EventManager
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de> Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * Class to handle application uninitialization
 *
 * @package     EventManager
 * @subpackage  Setup
 */
class EventManager_Setup_Uninitialize extends Setup_Uninitialize
{
    protected function _uninitializeDeleteEventFolderFilemanager()
    {
        if (Tinebase_Core::isReplica()) {
            return;
        }

        $prefix = Tinebase_FileSystem::getInstance()->getApplicationBasePath('Filemanager') . '/folders/';
        $translation = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        $path = Tinebase_FileSystem::FOLDER_TYPE_SHARED . '/' . $translation->_('Events');
        Filemanager_Controller_Node::getInstance()->deleteNodes([$prefix . $path]);

        $path = Tinebase_FileSystem::FOLDER_TYPE_SHARED . '/' . $translation->_('EventManager');
        $folderEventManagerExists = Tinebase_FileSystem::getInstance()->fileExists($prefix . $path);
        if ($folderEventManagerExists) {
            Filemanager_Controller_Node::getInstance()->deleteNodes([$prefix . $path]);
        }
    }

    protected function _uninitializeCostCenterCostBearer()
    {
        // TODO: maybe this should be done in generic \Tinebase_Application::removeApplicationAuxiliaryData ?
        if (Tinebase_Core::isReplica()) {
            return;
        }

        Tinebase_Controller_EvaluationDimension::removeModelsFromDimension(
            Tinebase_Model_EvaluationDimension::COST_CENTER,
            [EventManager_Model_Event::class]
        );
        Tinebase_Controller_EvaluationDimension::removeModelsFromDimension(
            Tinebase_Model_EvaluationDimension::COST_BEARER,
            [EventManager_Model_Event::class]
        );
    }

    /**
     * deletes the contacts container - the calendar of DEFAULT_CALENDAR_EVENT_CONTAINER is NOT deleted on purpose:
     * it can be an existing shared calendar that contains other events than the ones of the EventManager
     */
    protected function _uninitializeDeleteEventContacts()
    {
        if (Tinebase_Core::isReplica()) {
            return;
        }

        $container_id = EventManager_Config::getInstance()
            ->get(EventManager_Config::DEFAULT_CONTACT_EVENT_CONTAINER);
        if ($container_id) {
            Tinebase_Container::getInstance()->deleteContainer($container_id);
        }
    }

    /**
     * the events are no owners of forms any more (EventManager_Setup_Initialize::addFormOwnerCustomField()) - Forms
     * deletes their forms (Forms_Setup_Uninitialize::applicationUninstalled())
     */
    protected function _uninitializeFormOwner()
    {
        if (Tinebase_Core::isReplica() || !Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
            return;
        }
        $customField = Tinebase_CustomField::getInstance()->getCustomFieldByNameAndApplication(
            Tinebase_Application::getInstance()->getApplicationByName(Forms_Config::APP_NAME)->getId(),
            EventManager_Controller::FORM_OWNER_CUSTOM_FIELD,
            Forms_Model_Form::class,
            true,
            true
        );
        if (null !== $customField) {
            Tinebase_CustomField::getInstance()->deleteCustomField($customField);
        }
        Forms_Model_Form::resetConfiguration();
    }
}
