<?php

declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     EventManager
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

/**
 * class for EventManager initialization
 *
 * @package EventManager
 */
class EventManager_Setup_Initialize extends Setup_Initialize
{
    /**
     * the events are owners of forms - before the event templates, which have forms
     */
    protected function _initializeFormOwner()
    {
        self::addFormOwnerCustomField();
    }

    /**
     * the system custom field of Forms_Model_Form with the model config hook that adds the events to the owner models
     * of the forms (EventManager_Controller::formOwnerMCHookFun()): the form of an event has the grants of the event
     */
    public static function addFormOwnerCustomField(): void
    {
        // a replica gets it from its primary (the custom fields are replicated)
        if (Tinebase_Core::isReplica()) {
            return;
        }
        if (null === self::getFormOwnerCustomField()) {
            Tinebase_CustomField::getInstance()->addCustomField(new Tinebase_Model_CustomField_Config([
                'application_id'    => Tinebase_Application::getInstance()->getApplicationByName(
                    Forms_Config::APP_NAME
                )->getId(),
                'model'             => Forms_Model_Form::class,
                'is_system'         => true,
                'name'              => EventManager_Controller::FORM_OWNER_CUSTOM_FIELD,
                'definition'        => [
                    Tinebase_Model_CustomField_Config::DEF_HOOK => [
                        [EventManager_Controller::class, 'formOwnerMCHookFun'],
                    ],
                ],
            ]));
        }
        Forms_Model_Form::resetConfiguration();
    }

    /**
     * the system custom field of addFormOwnerCustomField() (null: not there - or not replicated yet on a replica)
     */
    public static function getFormOwnerCustomField(): ?Tinebase_Model_CustomField_Config
    {
        return Tinebase_CustomField::getInstance()->getCustomFieldByNameAndApplication(
            Tinebase_Application::getInstance()->getApplicationByName(Forms_Config::APP_NAME)->getId(),
            EventManager_Controller::FORM_OWNER_CUSTOM_FIELD,
            Forms_Model_Form::class,
            true,
            true
        );
    }

    /**
     * initialize folders for events, options, and registrations
     */
    public function _initializeEventFolders(Tinebase_Model_Application $_application, $_options = null)
    {
        self::createEventFolder();
        self::addPastoralUrl();
    }

    /**
     * create the events folder
     */
    public static function createEventFolder()
    {
        $prefix = Tinebase_FileSystem::getInstance()->getApplicationBasePath('Filemanager') . '/folders/';
        $translation = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        $path = Tinebase_FileSystem::FOLDER_TYPE_SHARED . '/' . $translation->_('Events');

        $folderEventExists = Tinebase_FileSystem::getInstance()->fileExists($prefix . $path);

        if ($folderEventExists) {
            $path = Tinebase_FileSystem::FOLDER_TYPE_SHARED . '/' . $translation->_('EventManager');
        }

        EventManager_Config::getInstance()
            ->set(EventManager_Config::EVENT_FOLDER_FILEMANAGER_PATH, $path);

        if (Tinebase_Core::isReplica()) {
            return;
        }
        try {
            $nodeController = Filemanager_Controller_Node::getInstance();
            $basePath = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_FOLDER_FILEMANAGER_PATH);
            if (!Tinebase_FileSystem::getInstance()->isDir($prefix . $basePath)) {
                $node = $nodeController->createNodes(
                    [$path],
                    Tinebase_Model_Tree_FileObject::TYPE_FOLDER
                )->getFirstRecord();
            } else {
                $node = Tinebase_FileSystem::getInstance()->stat($prefix . $basePath);
            }
            self::ensureEventFolderGrants($node);

        } catch (Filemanager_Exception_NodeExists $e) {
            // This is fine
        };
    }

    public static function ensureEventFolderGrants(Tinebase_Model_Tree_Node $node): void
    {
        $grants = Tinebase_Tree_NodeGrants::getInstance()->getGrantsForRecord($node);
        $accountsWithReadAndAdd = [
            [
                'account_id' => Tinebase_Group::getInstance()->getDefaultGroup()->getId(),
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
            ], [
                'account_id' => Tinebase_User::getInstance()
                    ->getFullUserByLoginName(Tinebase_User::SYSTEM_USER_ANONYMOUS)->getId(),
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            ],
        ];
        $updateGrants = false;
        foreach ($accountsWithReadAndAdd as $account) {
            $grantsToCheck = $grants->filter('account_id', $account['account_id']);
            foreach ([Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_ADD] as $grant) {
                if (!$grantsToCheck->{$grant}) {
                    $grants->addRecord(new Tinebase_Model_Grants([
                        'account_id' => $account['account_id'],
                        'account_type' => $account['account_type'],
                        Tinebase_Model_Grants::GRANT_READ => true,
                        Tinebase_Model_Grants::GRANT_ADD => true,
                    ]));
                    $updateGrants = true;
                    break;
                }
            };
        }
        if ($updateGrants) {
            Tinebase_FileSystem::getInstance()->setGrantsForNode($node, $grants);
        }
    }

    /**
     * @throws Tinebase_Exception_NotFound
     */
    protected function _initializeDefaultContainer()
    {
        self::initializeDefaultContainer();
    }

    /**
     * @throws Tinebase_Exception_NotFound
     */
    public static function initializeDefaultContainer(): Tinebase_Model_Container
    {
        self::getCalendarEventContainer();
        return self::getContactEventContainer();
    }

    /**
     * the shared addressbook the contacts of the registrations are created in
     *
     * @throws Tinebase_Exception_NotFound on replica if the container doesn't exist (yet) on master
     */
    public static function getContactEventContainer(): Tinebase_Model_Container
    {
        return self::_getOrCreateDefaultContainer(
            EventManager_Config::DEFAULT_CONTACT_EVENT_CONTAINER,
            Addressbook_Config::APP_NAME,
            Addressbook_Model_Contact::class,
            'Event Contacts', // _('Event Contacts')
            fn () => new Tinebase_Record_RecordSet(Tinebase_Model_Grants::class, [
                [
                    'account_id' => Tinebase_User::getInstance()
                        ->getFullUserByLoginName(Tinebase_User::SYSTEM_USER_ANONYMOUS)->getId(),
                    'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                    Tinebase_Model_Grants::GRANT_READ => true,
                    Tinebase_Model_Grants::GRANT_EDIT => true,
                    Tinebase_Model_Grants::GRANT_ADD => true,
                ],
                self::_getAdminGroupGrants(),
            ])
        );
    }

    /**
     * the shared calendar the calendar events of the events / appointments are created in
     *
     * @throws Tinebase_Exception_NotFound on replica if the container doesn't exist (yet) on master
     */
    public static function getCalendarEventContainer(): Tinebase_Model_Container
    {
        return self::_getOrCreateDefaultContainer(
            EventManager_Config::DEFAULT_CALENDAR_EVENT_CONTAINER,
            Calendar_Config::APP_NAME,
            Calendar_Model_Event::class,
            'EventManager Calendar', // _('EventManager Calendar')
            fn () => new Tinebase_Record_RecordSet(Tinebase_Model_Grants::class, [
                [
                    'account_id' => Tinebase_Group::getInstance()->getDefaultGroup()->getId(),
                    'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                    Tinebase_Model_Grants::GRANT_READ => true,
                    Tinebase_Model_Grants::GRANT_ADD => true,
                    Tinebase_Model_Grants::GRANT_EDIT => true,
                    Tinebase_Model_Grants::GRANT_DELETE => true,
                    Tinebase_Model_Grants::GRANT_EXPORT => true,
                ],
                self::_getAdminGroupGrants() + [Tinebase_Model_Grants::GRANT_EXPORT => true],
            ])
        );
    }

    protected static function _getAdminGroupGrants(): array
    {
        return [
            'account_id' => Tinebase_Group::getInstance()->getDefaultAdminGroup()->getId(),
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
            Tinebase_Model_Grants::GRANT_ADD => true,
            Tinebase_Model_Grants::GRANT_READ => true,
            Tinebase_Model_Grants::GRANT_EDIT => true,
            Tinebase_Model_Grants::GRANT_DELETE => true,
            Tinebase_Model_Grants::GRANT_ADMIN => true,
        ];
    }

    /**
     * returns the container whose id is in the EventManager config $configKey - if it isn't set or the container
     * doesn't exist (anymore), the shared container $name (untranslated or translated) of $model is searched or
     * created, and its id is written to the config
     *
     * @param string $configKey EventManager config with the container id
     * @param string $appName application of the container
     * @param string $model model of the container
     * @param string $name untranslated name of the container (translated with the EventManager translation)
     * @param callable $getGrants returns the grants (Tinebase_Record_RecordSet) of a newly created container
     * @throws Tinebase_Exception_NotFound on replica if the container doesn't exist (yet) on master
     */
    protected static function _getOrCreateDefaultContainer(
        string $configKey,
        string $appName,
        string $model,
        string $name,
        callable $getGrants
    ): Tinebase_Model_Container {
        $configInstance = EventManager_Config::getInstance();
        $containerId = $configInstance->get($configKey);

        if ($containerId) {
            try {
                return Tinebase_Container::getInstance()->getContainerById($containerId);
            } catch (Tinebase_Exception_NotFound) {
                // continue
            }
        }

        if (Tinebase_Core::isReplica()) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ .
                    ' Replica: Syncing modification logs to get ' . $name . ' container');
            }
            Tinebase_Timemachine_ModificationLog::getInstance()->readModificationLogFromMaster(1000);
        }

        $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        $application = Tinebase_Application::getInstance()->getApplicationByName($appName);
        $containers = Tinebase_Container::getInstance()->search(new Tinebase_Model_ContainerFilter([
            ['field' => 'application_id', 'operator' => 'equals', 'value' => $application->getId()],
            ['field' => 'model', 'operator' => 'equals', 'value' => $model],
            ['field' => 'name', 'operator' => 'in', 'value' => array_values(array_unique([
                $name,
                $translate->_($name),
            ]))],
            ['field' => 'type', 'operator' => 'equals', 'value' => Tinebase_Model_Container::TYPE_SHARED],
        ]));

        if ($containers->count() === 0) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ .
                    ' ' . $name . ' container not found - creating it');
            }
            if (Tinebase_Core::isReplica()) {
                throw new Tinebase_Exception_NotFound($name . ' container not found');
            }
            $container = Tinebase_Container::getInstance()->createSystemContainer(
                $application,
                $model,
                $translate->_($name),
                grants: $getGrants()
            );
        } else {
            $container = $containers->getFirstRecord();
        }

        // config must be set here, since it belongs to EventManager and not to the app of the container
        $configInstance->set($configKey, $container->getId());

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ .
                ' Set ' . $configKey . ' config to: ' . $container->getId());
        }

        return $container;
    }

    protected function _initializeContainer()
    {
        if (!Tinebase_Core::isReplica()) {
            $eventContainer = EventManager_Config::getInstance()
                ->get(EventManager_Config::EVENT_SHARED_CONTAINER_NAME);
            $this->_getOrCreateSharedEventContainer(
                $eventContainer,
                EventManager_Model_Event::class,
                EventManager_Config::APP_NAME
            );

            $eventTemplatesContainer = EventManager_Config::getInstance()
                ->get(EventManager_Config::EVENT_TEMPLATES_CONTAINER_NAME);
            $this->_getOrCreateSharedEventContainer(
                $eventTemplatesContainer,
                EventManager_Model_Event::class,
                EventManager_Config::APP_NAME
            );
        }
    }

    public static function _getOrCreateSharedEventContainer($containerName, $model, $applicationName)
    {
        try {
            $container = Tinebase_Container::getInstance()->getContainerByName(
                $model,
                $containerName,
                Tinebase_Model_Container::TYPE_SHARED,
            );
        } catch (Tinebase_Exception_NotFound $e) {
            if (!Tinebase_Core::isReplica()) {
                $container = new Tinebase_Model_Container([
                    'name' => $containerName,
                    'type' => Tinebase_Model_Container::TYPE_SHARED,
                    'owner_id' => Tinebase_Core::getUser(),
                    'backend' => 'Sql',
                    'application_id' => Tinebase_Application::getInstance()->getApplicationByName(
                        $applicationName
                    )->getId(),
                    'model' => $model,
                ]);
                Tinebase_Container::getInstance()->addContainer($container);

                $grants = new Tinebase_Record_RecordSet(Tinebase_Model_Grants::class, [
                    [
                        'account_id' => Tinebase_Group::getInstance()->getDefaultGroup()->getId(),
                        'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                        Tinebase_Model_Grants::GRANT_READ => true,
                        Tinebase_Model_Grants::GRANT_ADD => true,
                        Tinebase_Model_Grants::GRANT_EDIT => true,
                        Tinebase_Model_Grants::GRANT_DELETE => true,
                        Tinebase_Model_Grants::GRANT_EXPORT => true,
                    ],
                    [
                        'account_id' => Tinebase_Group::getInstance()->getDefaultAdminGroup()->getId(),
                        'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                        Tinebase_Model_Grants::GRANT_READ => true,
                        Tinebase_Model_Grants::GRANT_ADD => true,
                        Tinebase_Model_Grants::GRANT_EDIT => true,
                        Tinebase_Model_Grants::GRANT_DELETE => true,
                        Tinebase_Model_Grants::GRANT_ADMIN => true,
                        Tinebase_Model_Grants::GRANT_EXPORT => true,
                    ],
                ]);
                Tinebase_Container::getInstance()->setGrants($container->getId(), $grants, true, false);
            } else {
                throw $e;
            }
        }
        return $container;
    }

    protected function _initializeFavorites()
    {
        $pfe = Tinebase_PersistentFilter::getInstance();

        $commonValues = array(
            'account_id'        => NULL,
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName(EventManager_Config::APP_NAME)->getId(),
            'model'             => 'EventManager_Model_EventFilter',
        );

        $pfe->createDuringSetup(new Tinebase_Model_PersistentFilter(array_merge($commonValues, [
            'name'              => "Templates", // _("Templates")
            'description'       => "All templates for events", // _("All templates for events")
            'filters'           => [[
                'field'     => EventManager_Model_Event::FLD_IS_TEMPLATE,
                'operator'  => 'equals',
                'value'     => true,
            ]],
        ])));
    }

    protected function _initializeEventTemplates()
    {
        if (Tinebase_Core::isReplica()) {
            return;
        }

        EventManager_Setup_EventTemplates::getInstance()->createTemplates();
    }

    /**
     * the secret that signs the tokens of the registrants (e.g. the links of the e-mail verification)
     */
    protected function _initializeJwtSecret()
    {
        self::setRandomJwtSecret();
    }

    /**
     * a new random secret for the tokens of the registrants - tokens signed with the former secret are invalid
     */
    public static function setRandomJwtSecret(): void
    {
        EventManager_Config::getInstance()->set(EventManager_Config::JWT_SECRET, bin2hex(random_bytes(32)));
    }

    protected function _initializeSchedulerTasks()
    {
        EventManager_Scheduler_Task::addDeleteExpiredParentConsentsTask(Tinebase_Core::getScheduler());
    }

    protected function _initializeCostCenterCostBearer()
    {
        self::initializeCostCenterCostBearer();
    }

    public static function initializeCostCenterCostBearer()
    {
        if (Tinebase_Core::isReplica()) {
            return;
        }

        Tinebase_Controller_EvaluationDimension::addModelsToDimension(Tinebase_Model_EvaluationDimension::COST_CENTER, [
            EventManager_Model_Event::class,
        ]);

        Tinebase_Controller_EvaluationDimension::addModelsToDimension(Tinebase_Model_EvaluationDimension::COST_BEARER, [
            EventManager_Model_Event::class,
        ]);

        try {
            $def = Tinebase_ImportExportDefinition::getInstance()->getByName('tinebase_import_editem_csv');
            $importer = Tinebase_Import_EDItem::createFromDefinition($def);
            $importer->importFile(__DIR__ . '/DemoData/files/costcenter.csv');
        } catch (Tinebase_Exception_NotFound $tenf) {
            Tinebase_Exception::log($tenf);
        }
    }

    /**
     * set url for events in pastoral Erzbistum Hamburg (Website)
     */
    public static function addPastoralUrl()
    {
        $url =  'https://pastoral-erzbistum-hamburg.de/' ; //todo change this to correct url
        $url = Tinebase_Core::getUrl() . '/EventManager/view/events'; // todo delete this when correct url is set

        EventManager_Config::getInstance()
            ->set(EventManager_Config::EVENT_PASTORAL_URL, $url);
    }
}
