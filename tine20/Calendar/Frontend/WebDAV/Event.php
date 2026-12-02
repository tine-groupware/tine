<?php

/**
 * Tine 2.0
 *
 * @package     Calendar
 * @subpackage  Frontend
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 * @copyright   Copyright (c) 2011-2024 Metaways Infosystems GmbH (http://www.metaways.de)
 */

use Sabre\VObject;

/**
 * class to handle a single event
 *
 * This class handles the creation, update and deletion of vevents
 *
 * @package     Calendar
 * @subpackage  Frontend
 */
class Calendar_Frontend_WebDAV_Event extends Sabre\DAV\File implements Sabre\CalDAV\ICalendarObject, Sabre\DAVACL\IACL
{
    public const ALLOW_EXTERNAL_ORGANIZER_ANYWAY = 'allowExternalOrganizerAnyway';

    /**
     * @var Tinebase_Model_Container
     */
    protected $_container;
    
    /**
     * @var Calendar_Model_Event
     */
    protected $_event;
    
    /**
     * holds the vevent returned to the client
     * 
     * @var string
     */
    protected $_vevent;
    
    /**
     * @var Calendar_Convert_Event_VCalendar
     */
    protected $_converter;

    /**
     * @var array<string, Closure>
     */
    protected static array $_eventDeserializedHooks = [];

    /**
     * the calendar data comes from the CalDAV client of the current user: attachments it only references by url
     * (e.g. iCal copies an event with its attachments to another calendar) are fetched if they are attachments of
     * events of this server, see fetchAttachmentOfThisServer()
     */
    protected static bool $_fetchAttachmentsOfThisServer = true;

    /**
     * fetches an attachment of an event of this server referenced by its url (as exported by the VCalendar converter)
     *
     * SECURITY: the url is taken from the calendar data. It is never requested: only attachments of this server are
     *  read, through the WebDAV tree with the grants of the current user - like a GET of that user would do
     *
     * @return resource|null
     */
    public static function fetchAttachmentOfThisServer(string $url)
    {
        // NOTE: exactly as the converter builds the url - without a configured hostname it is 'http://' (cli)
        $prefix = Tinebase_Core::getHostname() . '/webdav/';
        $path = strncasecmp($url, $prefix, strlen($prefix)) === 0 ? substr($url, strlen($prefix)) : '';
        $name = preg_match('#^Calendar/records/Calendar_Model_Event/([^/?\#]+)/([^/?\#]+)$#', $path, $matches)
            ? rawurldecode($matches[2])
            : '';
        if (in_array($name, ['', '.', '..'], true) || str_contains($name, '/')) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' Not fetching attachment, it is no attachment of an event of this server: ' . $url);
            }
            return null;
        }

        try {
            $stream = (new Tinebase_Frontend_WebDAV_Record('Calendar/records/Calendar_Model_Event/' . $matches[1]))
                ->getChild($name)->get();
        } catch (Sabre\DAV\Exception\NotFound | Tinebase_Exception_NotFound | Tinebase_Exception_AccessDenied $e) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' Could not fetch attachment ' . $url . ': ' . $e->getMessage());
            }
            return null;
        }

        return is_resource($stream) ? $stream : null;
    }

    protected static function _setFetchAttachmentOption(Calendar_Convert_Event_VCalendar_Abstract $converter): void
    {
        $option = Calendar_Convert_Event_VCalendar_Abstract::OPTION_FETCH_REMOTE_ATTACHMENT;
        if (static::$_fetchAttachmentsOfThisServer && null === $converter->getOptionsValue($option)) {
            $converter->setOptionsValue($option, self::fetchAttachmentOfThisServer(...));
        }
    }

    /**
     * Constructor 
     * 
     * @param Tinebase_Model_Container $_container
     * @param null|string|Calendar_Model_Event  $_event  the id of a event or the event itself
     */
    final public function __construct(Tinebase_Model_Container $_container, $_event = null)
    {
        $this->_container = $_container;
        $this->_event     = $_event;
        
        if ($_event && ! $this->_event instanceof Calendar_Model_Event) {
            $this->_event = ($pos = strpos($this->_event, '.')) === false ? $this->_event : substr($this->_event, 0, $pos);
        }

        Calendar_Controller_MSEventFacade::getInstance()->assertEventFacadeParams($this->_container);
    }

    public static function addEventDeserializedHook(string $name, Closure $c): void
    {
        static::$_eventDeserializedHooks[$name] = $c;
    }

    public static function removeEventDeserializedHook(string $name): void
    {
        unset(static::$_eventDeserializedHooks[$name]);
    }

    /**
     * add attachment to event
     * 
     * @param string $name
     * @param string $contentType
     * @param stream $attachment
     * @return string  id of attachment
     */
    public function addAttachment($rid, $name, $contentType, $attachment)
    {
        $record = $this->getRecord();
        
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->DEBUG(__METHOD__ . '::' . __LINE__ . 
                " add attachment $name ($contentType) to event {$record->getId()}");
        }
        
        $node = new Tinebase_Model_Tree_Node(array(
            'name'         => $name,
            'type'         => Tinebase_Model_Tree_FileObject::TYPE_FILE,
            'contenttype'  => $contentType,
            'stream'       => $attachment,
        ), true);
        
        $record->attachments->addRecord($node);
        
        $this->_event = Calendar_Controller_MSEventFacade::getInstance()->update($record);
        $newAttachmentNode = $this->_event->attachments->filter('name', $name)->getFirstRecord();
        
        return $newAttachmentNode->object_id;
    }

    public static ?Calendar_Model_Event $lastEventCreated = null;

    /**
     * this function creates a Calendar_Model_Event and stores it in the database
     * 
     * @todo the header handling does not belong here. It should be moved to the DAV_Server class when supported
     * 
     * @param  Tinebase_Model_Container  $container
     * @param  stream|string             $vobjectData
     * @return Calendar_Frontend_WebDAV_Event
     */
    public static function create(Tinebase_Model_Container $container, $name, $vobjectData, $onlyCurrentUserOrganizer = false, $converterOptions = [], bool $recreateInsteadOfMove = false, bool $noOrganizerMove = false)
    {
        static::$lastEventCreated = null;

        $allowExternalOrganizerAnyway = $converterOptions[self::ALLOW_EXTERNAL_ORGANIZER_ANYWAY] ?? false;
        unset($converterOptions[self::ALLOW_EXTERNAL_ORGANIZER_ANYWAY]);

        if (is_resource($vobjectData)) {
            $vobjectData = stream_get_contents($vobjectData);
        }
        // Converting to UTF-8, if needed
        $vobjectData = Sabre\DAV\StringUtil::ensureUTF8($vobjectData);
        
        #Sabre\CalDAV\ICalendarUtil::validateICalendarObject($vobjectData, array('VEVENT', 'VFREEBUSY'));
        
        list($backend, $version) = Calendar_Convert_Event_VCalendar_Factory::parseUserAgent($_SERVER['HTTP_USER_AGENT']);
        $converter = Calendar_Convert_Event_VCalendar_Factory::factory($backend, $version);
        $converter->setOptions($converterOptions);
        static::_setFetchAttachmentOption($converter);

        try {
            /** @var Calendar_Model_Event $event */
            $event = $converter->toTine20Model($vobjectData);
            static::$lastEventCreated = $event;
        } catch (Exception $e) {
            Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . ' ' . $e);
            Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . " " . $vobjectData);
            throw new Sabre\DAV\Exception\PreconditionFailed($e->getMessage());
        }

        foreach (static::$_eventDeserializedHooks as $closure) {
            $closure($event);
        }

        $event->container_id = $container->getId();
        $id = ($pos = strpos($name, '.')) === false ? $name : substr($name, 0, $pos);
        if (strlen($id) > 40) {
            $id = sha1($id);
        }
        $event->setId($id);
        $msExternalIdRAII = null;
        if ($useExternalUId = $converter->getOptionsValue(Calendar_Convert_Event_VCalendar_Abstract::OPTION_USE_EXTERNAL_ID_UID)) {
            $event->external_id = $id;
            $oldMsExternalIdValue = Calendar_Controller_MSEventFacade::getInstance()->useExternalIdUid(true);
            $msExternalIdRAII = new Tinebase_RAII(fn() => Calendar_Controller_MSEventFacade::getInstance()->useExternalIdUid($oldMsExternalIdValue));
        }

        if (true === $onlyCurrentUserOrganizer) {
            if ($event->organizer && $event->getIdFromProperty('organizer') !== Tinebase_Core::getUser()->contact_id) {
                if ($allowExternalOrganizerAnyway) {
                    if ($event->resolveOrganizer()?->account_id) {
                        return null;
                    }
                } else {
                    return null;
                }
            }
        }
        
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
            . " Event to create: " . print_r($event->toArray(), TRUE));
        
        Calendar_Controller_MSEventFacade::getInstance()->assertEventFacadeParams($container);
        
        // check if there is already an existing event
        // this can happen when the invitation email is faster then the caldav update or
        // or when an event gets moved to another container (<- TODO FIXME what about this? moving events?)
        try {
            $existingEvent = Calendar_Controller_MSEventFacade::getInstance()->getExistingEventFromExternalEventData($event, $event->container_id, _action: 'sync', _getDeleted: true, requiredGrants: [Tinebase_Model_Grants::GRANT_SYNC]);
        } catch (Tinebase_Exception_AccessDenied) {
            throw new Sabre\DAV\Exception\Forbidden('write access denied');
        }

        if ($recreateInsteadOfMove && $existingEvent /*&& !$existingEvent->hasExternalOrganizer()*/ && $existingEvent->container_id !== $event->container_id) {
            if ($useExternalUId) {
                Calendar_Controller_MSEventFacade::getInstance()->useExternalIdUid(false);
                try {
                    $existingEvent = Calendar_Controller_MSEventFacade::getInstance()->getExistingEventFromExternalEventData($event, $event->container_id, _action: 'sync', _getDeleted: true, requiredGrants: [Tinebase_Model_Grants::GRANT_SYNC]);
                } catch (Tinebase_Exception_AccessDenied) {
                    throw new Sabre\DAV\Exception\Forbidden('write access denied');
                }
                Calendar_Controller_MSEventFacade::getInstance()->useExternalIdUid(true);
            }
            if (null !== $existingEvent && $existingEvent->container_id !== $event->container_id) {
                $existingEvent = null;
            }
        }

        if ($existingEvent === null) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' Creating new event');

            self::checkWriteAccess($converter);
            $retry = false;
            $raii = null;
            try {
                if (Tinebase_TransactionManager::getInstance()->hasOpenTransactions()) {
                    $oldSkipRollback = Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
                    $raii = new Tinebase_RAII(fn () => Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack($oldSkipRollback));
                }
                $event = Calendar_Controller_MSEventFacade::getInstance()->create($event, true);
                
            } catch (Zend_Db_Statement_Exception $zdse) {
                $retry = true;
                if (! Tinebase_Exception::isDbDuplicate($zdse)) {
                    Tinebase_Exception::log($zdse, true);
                }
            } catch (Tinebase_Exception_AccessDenied $tead) {
                $retry = true;
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                    Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' ' . $tead->getMessage());
                }
            } catch (Exception $e) {
                Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . ' ' . $e);
                Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . " " . $vobjectData);
                Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . " " . print_r($event->toArray(), true));
                throw new Sabre\DAV\Exception\PreconditionFailed($e->getMessage());
            }

            if ($retry) {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                    Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Might be a duplicate exception, try with new id');
                }

                unset($event->id);
                try {
                    $event = Calendar_Controller_MSEventFacade::getInstance()->create($event);
                } catch (Exception $e) {
                    Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . ' ' . $e);
                    Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . " " . $vobjectData);
                    Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . " " . print_r($event->toArray(), true));
                    throw new Sabre\DAV\Exception\PreconditionFailed($e->getMessage());
                }
            }
            unset($raii);
            
            $vevent = new self($container, $event);
        } else {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' Update existing event');

            if ($existingEvent->hasExternalOrganizer() && Calendar_Controller_Event::getInstance()->useExternalOrganizerContainer() &&
                    is_numeric($existingEvent->external_seq) && (int)$event->external_seq < (int)$existingEvent->external_seq) {
                throw new Sabre\DAV\Exception\PreconditionFailed('updating existing event with outdated external seq');
            }

            if ($existingEvent->is_deleted) {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
                    Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' recovering already deleted event');

                if (!$existingEvent->hasGrant(Tinebase_Model_Grants::GRANT_EDIT)) {
                    throw new Sabre\DAV\Exception\Forbidden('write access denied');
                }
                /*if (!$existingEvent->hasExternalOrganizer() &&
                        (!$existingEvent->organizer instanceof Addressbook_Model_Contact ||
                            $existingEvent->organizer->account_id !== $container->getOwner())) {
                    throw new Sabre\DAV\Exception\PreconditionFailed('only organizer may recover deleted events');
                }*/

                // @TODO have a undelete/recover workflow beginning in controller
                $existingEvent->is_deleted = 0;
                $existingEvent->deleted_by = NULL;
                $existingEvent->deleted_time = NULL;

                $be = new Calendar_Backend_Sql();
                $be->updateMultiple($existingEvent->getId(), array(
                    'is_deleted'    => 0,
                    'deleted_by'    => NULL,
                    'deleted_time'  => NULL,
                ));
            }

            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' update existing event');
            }

            /** @phpstan-ignore-next-line */
            $vevent = new static($container, $existingEvent);
            $vevent->_getConverter()->setOptions($converterOptions);
            static::_setFetchAttachmentOption($vevent->_getConverter());
            $event = static::_allowOnlyAttendeeProperties($existingEvent, $event, $container);

            $calCtrl = Calendar_Controller_Event::getInstance();
            $oldCalenderAcl = $calCtrl->doContainerACLChecks();
            try {
                if ($event->hasExternalOrganizer() && Calendar_Controller_Event::getInstance()->useExternalOrganizerContainer()) {
                    $calCtrl->doContainerACLChecks(false);
                }
                $vobject = Calendar_Convert_Event_VCalendar_Abstract::getVObject($vobjectData);
                $xTine20Container = null;
                foreach ($vobject->children() as $component) {
                    if (isset($component->{'X-TINE20-CONTAINER'})) {
                        try {
                            $xTine20Container = Tinebase_Container::getInstance()
                                ->get($component->{'X-TINE20-CONTAINER'});
                        } catch (Tinebase_Exception_NotFound $e) {}
                        break;
                    }
                }
                $vcalendar = $converter->fromTine20Model($event);
                if (null !== $xTine20Container) {
                    static::_addXPropsToVEvent($vcalendar, $xTine20Container);
                }
                // set a dummy if-match header
                if (!Tinebase_Core::getRequest()->getHeaders()->has('If-Match')) {
                    Tinebase_Core::getRequest()->getHeaders()->addHeader(new Zend\Http\Header\IfMatch('dummy'));
                }
                $vevent->put($vcalendar->serialize(), ignoreMove: $noOrganizerMove);
            } finally {
                $calCtrl->doContainerACLChecks($oldCalenderAcl);
            }
        }

        unset($msExternalIdRAII);
        return $vevent;
    }

    protected static function _allowOnlyAttendeeProperties(Calendar_Model_Event $_origEvent, Calendar_Model_Event $_event, Tinebase_Model_Container $_container)
    {
        $event = clone $_origEvent;
        $event->alarms = $_event->alarms;
        $event->transp = $_event->transp;
        if (null === ($contactId = $_container->getOwner())) {
            $contactId = Tinebase_Core::getUser()->contact_id;
        } else {
            $contactId = Tinebase_User::getInstance()->getUserById($contactId)->contact_id;
        }
        /** @var Calendar_Model_Attender $attender */
        if (null !== ($attender = $_event->attendee->find('user_id', $contactId))) {
            if (null !== ($oldAttender = $event->attendee->find('user_id', $contactId))) {
                $event->attendee->removeRecord($oldAttender);
                $attender->setId($oldAttender->getId());
            }
            $event->attendee->addRecord($attender);
        }

        return $event;
    }

    /**
     * @param Calendar_Convert_Event_VCalendar_Abstract $converter
     * @throws \Sabre\DAV\Exception\Forbidden
     */
    public static function checkWriteAccess($converter)
    {
        $converterClass = get_class($converter);
        if (in_array($converterClass, [
            'Calendar_Convert_Event_VCalendar_Generic',
            'Calendar_Convert_Event_VCalendar_KDE',
        ]) && !Calendar_Config::getInstance()->get(Calendar_Config::ALLOW_GENERIC_CALDAV_CLIENT)) {
            $useragent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'unknown';
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN))
                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' Update by '
                 . $converterClass . ' client not allowed. See Calendar_Convert_Event_VCalendar_Factory for supported clients.'
                 . ' User-Agent: ' . $useragent);
            throw new Sabre\DAV\Exception\Forbidden('write access denied for unknown client');
        }
    }
    
    /**
     * Deletes the card
     *
     * @todo improve handling
     * @return void
     * @throws Sabre\DAV\Exception\NotFound
     * @throws Sabre\DAV\Exception\PreconditionFailed
     */
    public function delete() 
    {
        self::checkWriteAccess($this->_getConverter());

        Calendar_Controller_MSEventFacade::getInstance()->assertEventFacadeParams($this->_container);
        try {
            $event = Calendar_Controller_MSEventFacade::getInstance()->get($this->_event);
        } catch (Tinebase_Exception_NotFound $tenf) {
            throw new Sabre\DAV\Exception\NotFound("Event not found");
        } catch (Tinebase_Exception_UnexpectedValue $teuv) {
            throw new Sabre\DAV\Exception\PreconditionFailed($teuv->getMessage());
        }
        
        // disallow event cleanup in the past
        if (max($event->dtend, $event->rrule_until) < Tinebase_DateTime::now()->subMonth(2)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . " deleting events in the past is not allowed via CalDAV");
            return;
        }

        // allow delete only if deleted in origin calendar
        if ($event->getIdFromProperty('container_id') === $this->_container->getId()) {
            if (strpos($_SERVER['REQUEST_URI'], Calendar_Frontend_CalDAV_ScheduleInbox::NAME) === false) {
                Calendar_Controller_MSEventFacade::getInstance()->delete($event->getId());
            }
        }
        // implicitly DECLINE event 
        else {
            $attendee = $event->attendee instanceof Tinebase_Record_RecordSet ? 
                $event->attendee->filter('displaycontainer_id', $this->_container->getId())->getFirstRecord() :
                NULL;
            
            // NOTE: don't allow organizer to instantly delete after update, otherwise we can't handle move @see{Calendar_Frontend_WebDAV_EventTest::testMoveOriginPersonalToShared}
            if ($attendee && ($attendee->user_id != $event->organizer || Tinebase_DateTime::now()->subSecond(20) > $event->last_modified_time)) {
                $attendee->status = Calendar_Model_Attender::STATUS_DECLINED;
                
                $this->_event = Calendar_Controller_MSEventFacade::getInstance()->update($event);
            } 
        }
    }
    
    /**
     * Returns the VCard-formatted object 
     * 
     * @return resource
     * @throws Sabre\DAV\Exception\PreconditionFailed
     */
    public function get() 
    {
        try {
            $event = $this->_getVEvent();
        } catch (Tinebase_Exception_Record_Validation $terv) {
            throw new Sabre\DAV\Exception\PreconditionFailed($terv->getMessage());
        }
        $s = fopen('php://temp','r+');
        fwrite($s, $event);
        rewind($s);

        return $s;
    }
    
    /**
     * Returns the uri for this object 
     * 
     * @return string 
     */
    public function getName() 
    {
        return $this->getRecord()->getId() . '.ics';
    }
    
    /**
     * Returns the owner principal
     *
     * This must be a url to a principal, or null if there's no owner 
     * 
     * @todo add real owner
     * @return string|null
     */
    public function getOwner() 
    {
        return null;
        return $this->addressBookInfo['principaluri'];
    }

    /**
     * Returns a group principal
     *
     * This must be a url to a principal, or null if there's no owner
     * 
     * @todo add real group
     * @return string|null 
     */
    public function getGroup() 
    {
        return null;
    }
    
    /**
     * Returns a list of ACE's for this node.
     *
     * Each ACE has the following properties:
     *   * 'privilege', a string such as {DAV:}read or {DAV:}write. These are 
     *     currently the only supported privileges
     *   * 'principal', a url to the principal who owns the node
     *   * 'protected' (optional), indicating that this ACE is not allowed to 
     *      be updated. 
     * 
     * @todo add the real logic
     * @return array 
     */
    public function getACL() 
    {
        // TODO FIXME improve this!!! add event read acls for attendees
        return (new Calendar_Frontend_WebDAV_Container($this->_container))->getACL();

        return array(
            array(
                'privilege' => '{DAV:}read',
                'principal' => $this->addressBookInfo['principaluri'],
                'protected' => true,
            ),
            array(
                'privilege' => '{DAV:}write',
                'principal' => $this->addressBookInfo['principaluri'],
                'protected' => true,
            ),
        );

    }
    
    /**
     * Returns the mime content-type
     *
     * @return string
     */
    public function getContentType() {
    
        return 'text/calendar';
    
    }
    
    /**
     * Returns an ETag for this object
     *
     * How to calculate the etag?
     * The etag consists of 2 parts. The part, which is equal for all users (subject, dtstart, dtend, ...) and
     * the part which is different for all users(X-MOZ-LASTACK for example).
     * Because of the this we have to generate the etag as the hash of the record id, the lastmodified time stamp and the
     * hash of the json encoded attendee object.
     * This way the etag changes when the general properties or the user specific properties change.
     * 
     * @return string
     * 
     * @todo add a unittest for this function to verify desired behavior
     */
    public function getETag() 
    {
        // NOTE: We don't distinguish between scheduling and attendee sequences.
        //       Every action increases the record sequence atm.
        //       If we once should implement different sequences we also need 
        //       to consider sequences for non-attendee for X-MOZ-LASTACK
        $record = $this->getRecord();
        return '"' . sha1($record->getId() . $record->seq) . '"';
    }

    public function getLastModified() 
    {
        return ($this->getRecord()->last_modified_time instanceof Tinebase_DateTime) ? $this->getRecord()->last_modified_time->getTimestamp() :
            (($this->getRecord()->creation_time instanceof Tinebase_DateTime) ? $this->getRecord()->creation_time->getTimestamp() : null);
    }
    
    /**
     * Returns the size of the vcard in bytes
     *
     * @return int
     */
    public function getSize() 
    {
        return strlen((string)$this->_getVEvent());
    }
    
    /**
     * Updates the VCard-formatted object
     *
     * @param string $cardData
     * @param bool $retry
     * @return string
     */
    public function put($cardData, $retry = true, bool $ignoreMove = false)
    {
        Calendar_Controller_MSEventFacade::getInstance()->assertEventFacadeParams($this->_container);
        self::checkWriteAccess($this->_getConverter());

        $this->_vevent = null;
        if (is_resource($cardData)) {
            $cardData = stream_get_contents($cardData);
        }
        // Converting to UTF-8, if needed
        $cardData = Sabre\DAV\StringUtil::ensureUTF8($cardData);
        $vobject = Calendar_Convert_Event_VCalendar_Abstract::getVObject($cardData);
        $xTine20Container = null;
        foreach ($vobject->children() as $component) {
            if (isset($component->{'X-TINE20-CONTAINER'})) {
                $xTine20Container = $component->{'X-TINE20-CONTAINER'}->getValue();
                break;
            }
        }

        // clone, otherwise $this->_event and $event would be the same object
        $event = $this->_getConverter()->toTine20Model($vobject, clone $this->getRecord(), array(
            Calendar_Convert_Event_VCalendar_Abstract::OPTION_USE_SERVER_MODLOG => true,
        ));
        foreach (static::$_eventDeserializedHooks as $closure) {
            $closure($event);
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . " " . print_r($event->toArray(), true));

        $currentEvent = $this->getRecord();
        if (null !== $xTine20Container && $currentEvent->container_id !== $xTine20Container &&
                $currentEvent->attendee->find('displaycontainer_id', $xTine20Container) === null) {
            $xTine20Container = null;
        }
        $inDisplayContainer = $currentEvent->attendee->find('displaycontainer_id', $this->_container->getId()) !== null;
        $currentOwnAttendee = Calendar_Model_Attender::getOwnAttender($currentEvent->attendee);
        $xTine20ContainerAttendee = $xTine20Container ?
            $currentEvent->attendee->find('displaycontainer_id', $xTine20Container) : null;
        $currentContainer = Tinebase_Container::getInstance()->getContainerById($currentEvent->container_id);
        $currentContainer->resolveGrantsAndPath();

        // no If-Match header -> only attendee update
        if (!Tinebase_Core::getRequest()->getHeaders()->has('If-Match')) {
            $event = static::_allowOnlyAttendeeProperties($currentEvent, $event, $this->_container);

            // no xTineContainer
        } elseif (null === $xTine20Container) {
            // target container is not a current displaycontainer and we have admin on origin container or are organizer
            // move to target container
            if (!$inDisplayContainer && !$ignoreMove && ($currentContainer->account_grants->{Tinebase_Model_Grants::GRANT_ADMIN} ||
                    $currentEvent->organizer === Tinebase_Core::getUser()->contact_id ||
                    $currentEvent->organizer === Calendar_Controller_MSEventFacade::getInstance()->getCalendarUser()->user_id)) {
                $event->container_id = $this->_container->getId();
            // target container is not a current displaycontainer and is not the origin container ( and we are not organizer or admin on origin)
                // set as new displaycontainer for OUR attendee (not currentCalendarUsers attendee!)
            } elseif (!$inDisplayContainer && $currentOwnAttendee && $event->container_id !== $this->_container->getId()) {
                Calendar_Controller_MSEventFacade::getInstance()->setDisplaycontainer($event, $this->_container->getId(),
                    $currentOwnAttendee);
            } // else do nothing

        } else { // we have a xTineContainer
            // the xTineContainer is the origin container => do the move
            if ($event->container_id === $xTine20Container) {
                // grant check?
                /* ($currentContainer->account_grants->{Tinebase_Model_Grants::GRANT_ADMIN} ||
                    $currentEvent->organizer === Calendar_Controller_MSEventFacade::getInstance()->getCalendarUser()->user_id)) {
*/
                $event->container_id = $this->_container->getId();

                // WE (not the currentCalendarUser) are an attendee and xTineContainer was our displaycontainer
                // => change our displaycontainer
            } elseif ($currentOwnAttendee && $currentOwnAttendee->displaycontainer_id === $xTine20Container) {
                if ($xTine20Container !== $this->_container->getId()) {
                    Calendar_Controller_MSEventFacade::getInstance()->setDisplaycontainer($event,
                        $this->_container->getId(), $currentOwnAttendee);
                }

                // problem here is:
                // secretary has admin on boss calendar, boss forwards imip to secretary with secretary being an attendee too
                // now what?!
            } elseif ($xTine20ContainerAttendee && $xTine20Container !== $this->_container->getId()) {
                Calendar_Controller_MSEventFacade::getInstance()->setDisplaycontainer($event,
                    $this->_container->getId(), $xTine20ContainerAttendee);
            }
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . " " . print_r($event->toArray(), true));

        try {
            $this->update($event, $cardData);

            // in case we have a deadlock, retry operation once
        } catch (Zend_Db_Statement_Exception $zdbse) {
            if ($retry && strpos($zdbse->getMessage(), 'Deadlock') !== false) {
                Tinebase_TransactionManager::getInstance()->rollBack();
                return $this->put($cardData, false);
            } else {
                throw $zdbse;
            }
        }
        
        return $this->getETag();
    }
    
    /**
     * update this node with given event
     * 
     * @param Calendar_Model_Event $event
     */
    public function update(Calendar_Model_Event $event, $cardData='')
    {
        try {
            $this->_event = Calendar_Controller_MSEventFacade::getInstance()->update($event);
        } catch (Tinebase_Exception_ConcurrencyConflict $ttecc) {
            throw new Sabre\DAV\Exception\PreconditionFailed('An If-Match header was specified, but none of the specified the ETags matched.','If-Match');
        } catch (Tinebase_Exception_AccessDenied $tead) {
            throw new Sabre\DAV\Exception\Forbidden('forbidden update');
        } catch (Tinebase_Exception_NotFound $tenf) {
            throw new Sabre\DAV\Exception\PreconditionFailed('event not found');
        } catch (Exception $e) {
            Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . " " . $e);
            Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . " " . $cardData);
            Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . " " . print_r($event->toArray(), true));
            throw new Sabre\DAV\Exception\PreconditionFailed($e->getMessage());
        }
    }
    
    /**
     * reset alarms to previous values
     * 
     * we don't reset the alarms in the vcalendar parser already, because this it is a limitation
     * of our current calendar implementation to not allow user specific alarms
     * 
     * @param Calendar_Model_Event $event
     * @param Calendar_Model_Event $recordBeforeUpdate
     */
    protected function _resetAlarms(Calendar_Model_Event $event, Calendar_Model_Event $recordBeforeUpdate)
    {
        $event->alarms = $recordBeforeUpdate->alarms;
    
        if ($event->exdate instanceof Tinebase_Record_RecordSet) {
            foreach ($event->exdate as $exdate) {
                $recurId = $event->id . '-' . (string) $exdate->recurid;
                
                if ($recordBeforeUpdate->exdate instanceof Tinebase_Record_RecordSet && ($matchingRecord = $recordBeforeUpdate->exdate->find('recurid', $recurId)) !== null) {
                    $exdate->alarms = $matchingRecord->alarms;
                } else {
                    $exdate->alarms = new Tinebase_Record_RecordSet('Tinebase_Model_Alarm');
                }
            }
        }
    }
    
    /**
     * Updates the ACL
     *
     * This method will receive a list of new ACE's. 
     * 
     * @param array $acl 
     * @return void
     */
    public function setACL(array $acl) 
    {
        throw new Sabre\DAV\Exception\MethodNotAllowed('Changing ACL is not yet supported');
    }
    
    /**
     * return Calendar_Model_Event and convert contact id to model if needed
     * 
     * @return Calendar_Model_Event
     */
    public function getRecord()
    {
        if (! $this->_event instanceof Calendar_Model_Event) {
            Calendar_Controller_MSEventFacade::getInstance()->assertEventFacadeParams($this->_container);
            $this->_event = Calendar_Controller_MSEventFacade::getInstance()->get($this->_event);

            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . " " . print_r($this->_event->toArray(), true));
        }

        return $this->_event;
    }
    
    /**
     * returns container of this event
     *
     * @return Tinebase_Model_Container
     */
    public function getContainer()
    {
        return $this->_container;
    }
    
    /**
     * create instance of Calendar_Convert_Event_VCalendar_*
     * 
     * @return Calendar_Convert_Event_VCalendar_Abstract
     */
    public function _getConverter()
    {
        if (!$this->_converter) {
            list($backend, $version) = Calendar_Convert_Event_VCalendar_Factory::parseUserAgent($_SERVER['HTTP_USER_AGENT']);
            $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory($backend, $version);
            static::_setFetchAttachmentOption($this->_converter);
        }

        return $this->_converter;
    }
    
    /**
     * return vcard and convert Calendar_Model_Event to vcard if needed
     * 
     * @return string
     */
    protected function _getVEvent()
    {
        if ($this->_vevent == null) {
            $this->_vevent = $this->_getConverter()->fromTine20Model($this->getRecord());

            static::_addXPropsToVEvent($this->_vevent, $this->_container);
        }

        return $this->_vevent->serialize();
    }

    protected static function _addXPropsToVEvent($_vevent, $_container)
    {
        foreach ($_vevent->children() as $component) {
            if ($component->name == 'VEVENT') {
                // NOTE: we store the requested container here to have an origin when the event is moved
                $component->add('X-TINE20-CONTAINER', $_container->getId());

                if (isset($component->{'VALARM'}) && !$_container->isPersonalOf(Tinebase_Core::getUser())) {
                    // prevent duplicate alarms
                    $component->add('X-MOZ-LASTACK', Tinebase_DateTime::now()->addYear(100)->setTimezone('UTC'), array('VALUE' => 'DATE-TIME'));
                }
            }
        }
    }
    
    /**
     * 
     */
    public function getSupportedPrivilegeSet()
    {
        return null;
    }

    public function getId(): ?string
    {
        return $this->_event?->getId();
    }
}
