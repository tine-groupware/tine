<?php

declare(strict_types=1);

/**
 * EventManager Controller
 *
 * @package      EventManager
 * @subpackage   Controller
 * @license      https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author       Philipp Schüle <p.schuele@metaways.de> Tonia Wulff <t.leuschel@metaways.de>
 * @copyright    Copyright (c) 2020-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

/**
 * EventManager Controller
 *
 * @package      EventManager
 * @subpackage   Controller
 */
class EventManager_Controller extends Tinebase_Controller_Event
{
    /** @use Tinebase_Controller_SingletonTrait<EventManager_Controller> */
    use Tinebase_Controller_SingletonTrait;

    protected static $_defaultModel = EventManager_Model_Event::class;

    /**
     * the system custom field of Forms_Model_Form whose model config hook (formOwnerMCHookFun()) makes the events
     * owners of forms (EventManager_Setup_Initialize::addFormOwnerCustomField())
     */
    public const FORM_OWNER_CUSTOM_FIELD = 'EventManagerFormOwner';

    protected function __construct()
    {
        $this->_applicationName = EventManager_Config::APP_NAME;
    }

    /**
     * switches the access checks of the record controllers of EventManager and Forms off for trusted code without the
     * grants of a user - the public pages (anonymous, they check the published events and the tokens themselves),
     * scheduler jobs, the statistics of an event, migrations, templates and demo data - or on again
     *
     * The events have the grants of their folder (container), the registrations, appointments, images, texts and
     * register contacts the grants of their event, the forms and responses of Forms the grants of their event, too
     * (delegated acl).
     *
     * @return Closure restores the old values
     */
    public static function setAclChecks(bool $value): Closure
    {
        $controllers = [
            EventManager_Controller_Event::getInstance(),
            EventManager_Controller_EventLocalization::getInstance(),
            EventManager_Controller_Registration::getInstance(),
            EventManager_Controller_Appointment::getInstance(),
            EventManager_Controller_ImageMetadata::getInstance(),
            EventManager_Controller_Register_Contact::getInstance(),
            EventManager_Controller_Register_ContactPropertiesAddress::getInstance(),
        ];
        $oldValues = [];
        foreach ($controllers as $controller) {
            $oldValues[] = [$controller, $controller->doContainerACLChecks($value)];
        }
        $restoreForms = Forms_Controller::setAclChecks($value);
        return function () use ($oldValues, $restoreForms) {
            $restoreForms();
            foreach ($oldValues as [$controller, $oldValue]) {
                $controller->doContainerACLChecks($oldValue);
            }
        };
    }

    /**
     * model config hook of Forms_Model_Form: the events are owners of forms - the form of an event has the grants of
     * the event (delegated acl of Forms, see Forms_Model_Form)
     */
    public static function formOwnerMCHookFun(array &$fields, Tinebase_ModelConfiguration $mc): void
    {
        $models = &$fields[Forms_Model_Form::FLD_OWNER_MODEL][Tinebase_ModelConfiguration_Const::CONFIG]
            [Tinebase_ModelConfiguration_Const::AVAILABLE_MODELS];
        if (!in_array(EventManager_Model_Event::class, $models)) {
            $models[] = EventManager_Model_Event::class;
        }
    }

    public static function addFastRoutes(\FastRoute\RouteCollector $routeCollector): void
    {
        $routeCollector->addGroup('/EventManager', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->get('/events/rss', (new Tinebase_Expressive_RouteHandler(
                EventManager_Frontend_RssFeed::class,
                'publicApiGetRssFeed',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Event::class => 'read',
                        Addressbook_Model_Contact::class => 'read',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('RSS feed of the active events')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'RSS feed of the active events',
                ]
            ))->toArray());
            $routeCollector->get('/view[/{path:.+}]', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiMainScreen',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Event website')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Event website',
                ]
            ))->toArray());
            $routeCollector->get('/getFile/{node_id}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiGetFile',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY => [
                        Tinebase_Expressive_RouteHandler::SECURED_BY_NONE,
                        Tinebase_Expressive_RouteHandler::SECURED_BY_JWT,
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Registration::class => 'read',
                        Tinebase_Model_Tree_Node::class => 'read',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Download of a file of an event option or registration')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                        'Download of a file of an event option or registration',
                ]
            ))->toArray());
            $routeCollector->get(
                '/get/eventmanager/image/{imageId}[/{width}/{height}/{ratiomode}]',
                (new Tinebase_Expressive_RouteHandler(
                    EventManager_Controller_Event::class,
                    'publicApiGetImage',
                    [
                        Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                        Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                            [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                        Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                            EventManager_Model_ImageMetadata::class => 'read',
                            Tinebase_Model_Tree_Node::class => 'read',
                        ],
                        Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                            Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                        // _('Image of an event')
                        Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Image of an event',
                    ]
                ))->toArray()
            );
            $routeCollector->get('/get/eventmanager/images', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiGetImages',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_ImageMetadata::class => 'read',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('List of the event images')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'List of the event images',
                ]
            ))->toArray());
            $routeCollector->get('/events', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiEvents',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Event::class => 'read',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('List of the active events')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'List of the active events',
                ]
            ))->toArray());
            $routeCollector->get('/contact', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiStatic',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Placeholder that only answers with success')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                        'Placeholder that only answers with success',
                ]
            ))->toArray());
            $routeCollector->get('/event/{event_id}[/registration[/{token}]]', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiGetEvent',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Event::class => 'read',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Event details for the registration form')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Event details for the registration form',
                ]
            ))->toArray());
            $routeCollector->get('/account[/{token}[/event/{event_id}]]', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiGetAccountDetails',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_JWT],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        Addressbook_Model_Contact::class => 'read',
                        EventManager_Model_Registration::class => 'read',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Registrations and contact data of a verified email address')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                        'Registrations and contact data of a verified email address',
                ]
            ))->toArray());
            $routeCollector->post('/register/{event_id}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiPostRegistration',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_JWT],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Registration::class => 'write',
                        Addressbook_Model_Contact::class => 'write',
                        EventManager_Model_Event::class => 'write',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Creates or updates a registration for an event')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                        'Creates or updates a registration for an event',
                ]
            ))->toArray());
            // a file for a question of the form, uploaded before the registration is sent
            $routeCollector->post('/files/{event_id}/{item_id}', (
                new Tinebase_Expressive_RouteHandler(
                    EventManager_Controller_Registration::class,
                    'publicApiPostFormFile',
                    [
                        Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                        Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                            [Tinebase_Expressive_RouteHandler::SECURED_BY_JWT],
                        Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                            Tinebase_Model_TempFile::class => 'write',
                        ],
                        Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                            Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                        // _('Uploads files of a registration')
                        Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Uploads files of a registration',
                    ]
                )
            )->toArray());
            $routeCollector->post('/registration/doubleOptIn/{event_id}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiPostDoubleOptIn',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Event::class => 'read',
                        Addressbook_Model_Contact::class => 'read',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Sends a registration link to verify an email address')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                        'Sends a registration link to verify an email address',
                ]
            ))->toArray());
            $routeCollector->post('/registration/parentConsent/{event_id}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiPostParentConsentRequest',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_JWT],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Registration::class => 'write',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Asks the parents for their consent to a registration')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                        'Asks the parents for their consent to a registration',
                ]
            ))->toArray());
            $routeCollector->get('/registration/parentConsent/confirm/{token}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiGetParentConsentConfirm',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_JWT],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Registration::class => 'read',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Opens the consent link of the parents')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Opens the consent link of the parents',
                ]
            ))->toArray());
            $routeCollector->post('/registration/parentConsent/resend/{token}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiPostParentConsentResend',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_JWT],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Registration::class => 'read',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Sends the consent link to the parents again')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                        'Sends the consent link to the parents again',
                ]
            ))->toArray());
            $routeCollector->get('/registration/parentConsent/data/{token}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiGetParentConsentData',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_JWT],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Registration::class => 'read',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Registration waiting for the consent of the parents')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                        'Registration waiting for the consent of the parents',
                ]
            ))->toArray());
            $routeCollector->post('/registration/parentConsent/confirm/{token}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiPostParentConsentConfirm',
                [
                    Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                    Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                        [Tinebase_Expressive_RouteHandler::SECURED_BY_JWT],
                    Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                        EventManager_Model_Registration::class => 'write',
                        Addressbook_Model_Contact::class => 'write',
                    ],
                    Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                        Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                    // _('Confirms the consent of the parents')
                    Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Confirms the consent of the parents',
                ]
            ))->toArray());
            $routeCollector->post(
                '/deregistration/{event_id}/{token}[/{registration_id}]',
                (new Tinebase_Expressive_RouteHandler(
                    EventManager_Controller_Registration::class,
                    'publicApiPostDeregistration',
                    [
                        Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                        Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                            [Tinebase_Expressive_RouteHandler::SECURED_BY_JWT],
                        Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                            EventManager_Model_Registration::class => 'write',
                            EventManager_Model_Event::class => 'write',
                        ],
                        Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                            Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                        // _('Cancels a registration')
                        Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Cancels a registration',
                    ]
                ))->toArray()
            );
        });
    }

    /**
     * an error of the person registering, shown to them (e.g. an expired link, missing input, an event or a
     * registration that doesn't exist anymore or doesn't belong to them) - no error of tine: it is logged, but not
     * sent to Sentry
     *
     * @param Tinebase_Exception|string $exception the exception, or the message of a Tinebase_Exception_SystemGeneric
     */
    public static function userError(Tinebase_Exception|string $exception): Tinebase_Exception
    {
        if (is_string($exception)) {
            $exception = new Tinebase_Exception_SystemGeneric($exception);
        }
        $exception->setLogToSentry(false);
        return $exception;
    }

    public static function checkFileType(Tinebase_Model_TempFile $tempFile): bool
    {
        $fileType = '.' . pathinfo($tempFile->name, PATHINFO_EXTENSION);
        return in_array($fileType, EventManager_Config::getInstance()
            ->get(EventManager_Config::ALLOWED_FILE_TYPE));
    }

    public static function processFileUpload(
        $tempFileId,
        $fileName,
        $eventId,
        array $folderPath,
        $updateCallback = null
    ) {
        try {
            $tempFile = Tinebase_TempFile::getInstance()->getTempFile($tempFileId);

            if ($tempFile) {
                if (!EventManager_Controller::checkFileType($tempFile)) {
                    return false;
                }

                $nodeController = Filemanager_Controller_Node::getInstance();
                $prefix = Tinebase_FileSystem::getInstance()->getApplicationBasePath('Filemanager') . '/folders/';
                $completePath = self::ensureEventSubFolder($eventId, $folderPath);

                $fullFileName = $completePath . "/" . $fileName;

                if (!Tinebase_FileSystem::getInstance()->fileExists($prefix . $fullFileName)) {
                    $node = $nodeController->createNodes(
                        [$fullFileName],
                        [Tinebase_Model_Tree_FileObject::TYPE_FILE],
                        [$tempFile->getId()]
                    )->getFirstRecord();
                } else {
                    $node = $nodeController->createNodes(
                        [$fullFileName],
                        [Tinebase_Model_Tree_FileObject::TYPE_FILE],
                        [$tempFile->getId()],
                        true
                    )->getFirstRecord();
                }
                if ($updateCallback && is_callable($updateCallback)) {
                    $updateCallback($node);
                }
                return $node;
            }
        } catch (Tinebase_Exception_NotFound $e) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Exception: ' . $e->getMessage());
            }
            return false;
        }
        return false;
    }

    /**
     * Filemanager path of a (sub) folder of the event, e.g. "shared/Events/<event name>/Options"
     *
     * @param string $eventId
     * @param array $folderPath sub folders, each with a leading slash, e.g. ['/Options']
     * @return string
     */
    public static function getEventSubFolderPath($eventId, array $folderPath): string
    {
        $eventController = EventManager_Controller_Event::getInstance();
        $eventName = $eventController->getEventFolderName((string) $eventId);

        return $eventController->getEventFolderPath($eventName) . implode('', $folderPath);
    }

    /**
     * creates the folder of the event and the given sub folders, if they don't exist
     *
     * @param string $eventId
     * @param array $folderPath sub folders, each with a leading slash, e.g. ['/Options']
     * @return string Filemanager path of the (last) sub folder
     */
    public static function ensureEventSubFolder($eventId, array $folderPath): string
    {
        $fs = Tinebase_FileSystem::getInstance();
        $eventController = EventManager_Controller_Event::getInstance();
        $eventName = $eventController->getEventFolderName((string) $eventId);
        $basePath = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_FOLDER_FILEMANAGER_PATH);
        $nodeController = Filemanager_Controller_Node::getInstance();
        $prefix = $fs->getApplicationBasePath('Filemanager') . '/folders/';

        // Ensure base event folder exists
        if (!$fs->isDir($prefix . $basePath)) {
            EventManager_Setup_Initialize::createEventFolder();
        }

        // ensure anonymous user has addGrant and readGrant
        $node = $fs->stat($prefix . $basePath);
        EventManager_Setup_Initialize::ensureEventFolderGrants($node);

        $completePath = '';
        $allFolders = array_merge([$eventController->getEventFolderPath($eventName)], $folderPath);

        foreach ($allFolders as $folder) {
            $completePath = $completePath . $folder;
            if (!$fs->isDir($prefix . $completePath)) {
                $nodeController->createNodes(
                    [$completePath],
                    [Tinebase_Model_Tree_FileObject::TYPE_FOLDER]
                );
            }
        }

        return $completePath;
    }

    /**
     * copies a file of the filesystem into a (sub) folder of the event, if it is not in this folder yet
     *
     * e.g. the file options of a copied event (or options created from a template) still reference the file of the
     * original event - the event gets an own copy of it. An existing file with the same name is replaced, like
     * processFileUpload() does.
     *
     * @param string $nodeId tree node of the file
     * @param string $eventId
     * @param array $folderPath sub folders, each with a leading slash, e.g. ['/Options']
     * @param callable|null $updateCallback gets the node of the copy
     * @return Tinebase_Model_Tree_Node|false the copy, false if nothing was copied (no node / already in the folder)
     */
    public static function copyFileToEventFolder(
        string $nodeId,
        $eventId,
        array $folderPath,
        ?callable $updateCallback = null
    ) {
        $fs = Tinebase_FileSystem::getInstance();
        $prefix = $fs->getApplicationBasePath('Filemanager') . '/folders/';

        try {
            $sourcePath = $fs->getPathOfNode($nodeId, true);
            if (dirname($sourcePath) === $prefix . self::getEventSubFolderPath($eventId, $folderPath)) {
                return false;
            }

            $targetPath = $prefix . self::ensureEventSubFolder($eventId, $folderPath) . '/' . basename($sourcePath);
            if ($fs->fileExists($targetPath)) {
                $fs->unlink($targetPath);
            }
            $node = $fs->copy($sourcePath, $targetPath);
        } catch (Tinebase_Exception_NotFound $e) {
            // e.g. a temp file id (not uploaded yet) or a deleted file
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Nothing to copy for node ' . $nodeId . ': ' . $e->getMessage());
            }
            return false;
        }

        if ($updateCallback) {
            $updateCallback($node);
        }
        return $node;
    }
}
