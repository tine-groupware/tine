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

    protected function __construct()
    {
        $this->_applicationName = EventManager_Config::APP_NAME;
    }

    /**
     * switches the access checks of the record controllers of EventManager off for trusted code without the grants of
     * a user - the public pages (anonymous, they check the published events and the tokens themselves), scheduler
     * jobs, e-mails, the statistics of an event, templates and demo data - or on again
     *
     * The events have the grants of their folder (container), the registrations, options, appointments, images, texts
     * and register contacts the grants of their event (delegated acl).
     *
     * @return Closure restores the old values
     */
    public static function setAclChecks(bool $value): Closure
    {
        $controllers = [
            EventManager_Controller_Event::getInstance(),
            EventManager_Controller_EventLocalization::getInstance(),
            EventManager_Controller_Registration::getInstance(),
            EventManager_Controller_Option::getInstance(),
            EventManager_Controller_Appointment::getInstance(),
            EventManager_Controller_ImageMetadata::getInstance(),
            EventManager_Controller_Register_Contact::getInstance(),
            EventManager_Controller_Register_ContactPropertiesAddress::getInstance(),
        ];
        $oldValues = [];
        foreach ($controllers as $controller) {
            $oldValues[] = [$controller, $controller->doContainerACLChecks($value)];
        }
        return function () use ($oldValues) {
            foreach ($oldValues as [$controller, $oldValue]) {
                $controller->doContainerACLChecks($oldValue);
            }
        };
    }

    public static function addFastRoutes(\FastRoute\RouteCollector $routeCollector): void
    {
        $routeCollector->addGroup('/EventManager', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->get('/events/rss', (new Tinebase_Expressive_RouteHandler(
                EventManager_Frontend_RssFeed::class,
                'publicApiGetRssFeed',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->get('/view[/{path:.+}]', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiMainScreen',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->get('/getFile/{node_id}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiGetFile',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->get(
                '/get/eventmanager/image/{imageId}[/{width}/{height}/{ratiomode}]',
                (new Tinebase_Expressive_RouteHandler(
                    EventManager_Controller_Event::class,
                    'publicApiGetImage',
                    [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
                ))->toArray()
            );
            $routeCollector->get('/get/eventmanager/images', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiGetImages',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->get('/events', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiEvents',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->get('/contact', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiStatic',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->get('/event/{event_id}[/registration[/{token}]]', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiGetEvent',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->get('/account[/{token}[/event/{event_id}]]', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Event::class,
                'publicApiGetAccountDetails',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->post('/register/{event_id}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiPostRegistration',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->post('/files/{event_id}/{option_id}/{registration_id}', (
                new Tinebase_Expressive_RouteHandler(
                    EventManager_Controller_Registration::class,
                    'publicApiPostFileToFileManager',
                    [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
                )
            )->toArray());
            $routeCollector->post('/registration/doubleOptIn/{event_id}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiPostDoubleOptIn',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->post('/registration/parentConsent/{event_id}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiPostParentConsentRequest',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->get('/registration/parentConsent/confirm/{token}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiGetParentConsentConfirm',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->post('/registration/parentConsent/resend/{token}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiPostParentConsentResend',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->get('/registration/parentConsent/data/{token}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiGetParentConsentData',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->post('/registration/parentConsent/confirm/{token}', (new Tinebase_Expressive_RouteHandler(
                EventManager_Controller_Registration::class,
                'publicApiPostParentConsentConfirm',
                [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
            ))->toArray());
            $routeCollector->post(
                '/deregistration/{event_id}/{token}[/{registration_id}]',
                (new Tinebase_Expressive_RouteHandler(
                    EventManager_Controller_Registration::class,
                    'publicApiPostDeregistration',
                    [Tinebase_Expressive_RouteHandler::IS_PUBLIC => true]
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
        $eventName = $eventController->getEventName($eventController->get($eventId));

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
        $eventName = $eventController->getEventName($eventController->get($eventId));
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
