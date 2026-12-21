<?php
/**
 * Tine 2.0
 *
 * @package     Calendar
 * @subpackage  Frontend
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2009-2014 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * ActiveSync frontend class
 * 
 * @package     Calendar
 * @subpackage  Frontend
 */
class Calendar_Frontend_ActiveSync extends ActiveSync_Frontend_Abstract implements
    Syncroton_Data_IDataCalendar,
    Syncroton_Data_IDataCalendarInstances,
    Syncroton_Data_IDataAddResponse,
    Syncroton_Data_IDataChangeResponse
{
    /**
     * the FileReferences of event attachments (16.0) start with this: Calendar⇔<event id>⇔<node id>
     *
     * NOTE: the client fetches all attachments with ItemOperations of the store "Mailbox" (or GetAttachment), so the
     *       mail frontend passes these on to getFileReference()
     */
    public const FILE_REFERENCE_PREFIX = 'Calendar' . ActiveSync_Frontend_Abstract::LONGID_DELIMITER;

    /**
     * available filters
     * 
     * @var array
     */
    protected $_filterArray = array(
        Syncroton_Command_Sync::FILTER_2_WEEKS_BACK,
        Syncroton_Command_Sync::FILTER_1_MONTH_BACK,
        Syncroton_Command_Sync::FILTER_3_MONTHS_BACK,
        Syncroton_Command_Sync::FILTER_6_MONTHS_BACK
    );
    
    /**
     * mapping of attendee status
     *
     * NOTE: not surjektive
     * @var array
     */
    protected $_attendeeStatusMapping = array(
        Syncroton_Model_EventAttendee::ATTENDEE_STATUS_UNKNOWN       => Calendar_Model_Attender::STATUS_NEEDSACTION,
        Syncroton_Model_EventAttendee::ATTENDEE_STATUS_TENTATIVE     => Calendar_Model_Attender::STATUS_TENTATIVE,
        Syncroton_Model_EventAttendee::ATTENDEE_STATUS_ACCEPTED      => Calendar_Model_Attender::STATUS_ACCEPTED,
        Syncroton_Model_EventAttendee::ATTENDEE_STATUS_DECLINED      => Calendar_Model_Attender::STATUS_DECLINED,
        //self::ATTENDEE_STATUS_NOTRESPONDED  => Calendar_Model_Attender::STATUS_NEEDSACTION
    );
    
    /**
     * mapping of attendee status in meeting response
     * @var array
     */
    protected $_meetingResponseAttendeeStatusMapping = array(
        Syncroton_Model_MeetingResponse::RESPONSE_ACCEPTED    => Calendar_Model_Attender::STATUS_ACCEPTED,
        Syncroton_Model_MeetingResponse::RESPONSE_TENTATIVE   => Calendar_Model_Attender::STATUS_TENTATIVE,
        Syncroton_Model_MeetingResponse::RESPONSE_DECLINED    => Calendar_Model_Attender::STATUS_DECLINED,
    );
    
    /**
     * mapping of busy status
     *
     * NOTE: not surjektive
     * @var array
     */
    protected $_busyStatusMapping = array(
        Syncroton_Model_Event::BUSY_STATUS_FREE      => Calendar_Model_Attender::STATUS_DECLINED,
        Syncroton_Model_Event::BUSY_STATUS_TENATTIVE => Calendar_Model_Attender::STATUS_TENTATIVE,
        Syncroton_Model_Event::BUSY_STATUS_BUSY      => Calendar_Model_Attender::STATUS_ACCEPTED
    );
    
    /**
     * mapping of attendee types
     * 
     * NOTE: recources need extra handling!
     * @var array
     */
    protected $_attendeeTypeMapping = array(
        Syncroton_Model_EventAttendee::ATTENDEE_TYPE_REQUIRED => Calendar_Model_Attender::ROLE_REQUIRED,
        Syncroton_Model_EventAttendee::ATTENDEE_TYPE_OPTIONAL => Calendar_Model_Attender::ROLE_OPTIONAL,
        Syncroton_Model_EventAttendee::ATTENDEE_TYPE_RESOURCE => Calendar_Model_Attender::USERTYPE_RESOURCE
    );
    
    /**
     * mapping of recur types
     *
     * NOTE: not surjektive
     * @var array
     */
    protected $_recurTypeMapping = array(
        Syncroton_Model_EventRecurrence::TYPE_DAILY          => Calendar_Model_Rrule::FREQ_DAILY,
        Syncroton_Model_EventRecurrence::TYPE_WEEKLY         => Calendar_Model_Rrule::FREQ_WEEKLY,
        Syncroton_Model_EventRecurrence::TYPE_MONTHLY        => Calendar_Model_Rrule::FREQ_MONTHLY,
        Syncroton_Model_EventRecurrence::TYPE_MONTHLY_DAYN   => Calendar_Model_Rrule::FREQ_MONTHLY,
        Syncroton_Model_EventRecurrence::TYPE_YEARLY         => Calendar_Model_Rrule::FREQ_YEARLY,
        Syncroton_Model_EventRecurrence::TYPE_YEARLY_DAYN    => Calendar_Model_Rrule::FREQ_YEARLY,
    );
    
    /**
     * mapping of weekdays
     * 
     * NOTE: ActiveSync uses a bitmask
     * @var array
     */
    protected $_recurDayMapping = array(
        Calendar_Model_Rrule::WDAY_SUNDAY       => Syncroton_Model_EventRecurrence::RECUR_DOW_SUNDAY,
        Calendar_Model_Rrule::WDAY_MONDAY       => Syncroton_Model_EventRecurrence::RECUR_DOW_MONDAY,
        Calendar_Model_Rrule::WDAY_TUESDAY      => Syncroton_Model_EventRecurrence::RECUR_DOW_TUESDAY,
        Calendar_Model_Rrule::WDAY_WEDNESDAY    => Syncroton_Model_EventRecurrence::RECUR_DOW_WEDNESDAY,
        Calendar_Model_Rrule::WDAY_THURSDAY     => Syncroton_Model_EventRecurrence::RECUR_DOW_THURSDAY,
        Calendar_Model_Rrule::WDAY_FRIDAY       => Syncroton_Model_EventRecurrence::RECUR_DOW_FRIDAY,
        Calendar_Model_Rrule::WDAY_SATURDAY     => Syncroton_Model_EventRecurrence::RECUR_DOW_SATURDAY
    );
    
    /**
     * trivial mapping
     *
     * @var array
     */
    protected $_mapping = array(
        //'Timezone'          => 'timezone',
        'allDayEvent'       => 'is_all_day_event',
        //'BusyStatus'        => 'transp',
        //'OrganizerName'     => 'organizer',
        //'OrganizerEmail'    => 'organizer',
        //'DtStamp'           => 'last_modified_time',  // not used outside from Tine 2.0
        'endTime'           => 'dtend',
        'location'          => 'location',
        'reminder'          => 'alarms',
        'sensitivity'       => 'class',
        'subject'           => 'summary',
        'body'              => 'description',
        'startTime'         => 'dtstart',
        //'UID'               => 'uid',             // not used outside from Tine 2.0
        //'MeetingStatus'     => 'status_id',
        'attendees'         => 'attendee',
        'categories'        => 'tags',
        'recurrence'        => 'rrule',
        'exceptions'        => 'exdate',
    );
    
    /**
     * name of Tine 2.0 backend application
     * 
     * @var string
     */
    protected $_applicationName     = 'Calendar';
    
    /**
     * name of Tine 2.0 model to use
     * 
     * @var string
     */
    protected $_modelName           = 'Event';
    
    /**
     * type of the default folder
     *
     * @var int
     */
    protected $_defaultFolderType   = Syncroton_Command_FolderSync::FOLDERTYPE_CALENDAR;
    
    /**
     * default container for new entries
     * 
     * @var string
     */
    protected $_defaultFolder       = ActiveSync_Preference::DEFAULTCALENDAR;
    
    /**
     * type of user created folders
     *
     * @var int
     */
    protected $_folderType          = Syncroton_Command_FolderSync::FOLDERTYPE_CALENDAR_USER_CREATED;
    
    /**
     * name of property which defines the filterid for different content classes
     * 
     * @var string
     */
    protected $_filterProperty      = 'calendarfilterId';
    
    /**
     * name of the contentcontoller class
     * 
     * @var string
     */
    protected $_contentControllerName = 'Calendar_Controller_MSEventFacade';

    /**
     * instance of the content specific controller
     *
     * @var Calendar_Controller_MSEventFacade
     */
    protected $_contentController;

    protected $_defaultContainerPreferenceName = Calendar_Preference::DEFAULTCALENDAR;

    /**
     * list of devicetypes with wrong busy status default (0 = FREE)
     * 
     * @var array
     */
    protected $_devicesWithWrongBusyStatusDefault = array(
        'samsunggti9100', // Samsung Galaxy S-2
        'samsunggtn7000', // Samsung Galaxy Note 
        'samsunggti9300', // Samsung Galaxy S-3
    );

    /**
     * folder id which is currenttly synced
     *
     * @var string
     */
    protected $_syncFolderId = null;

    /**
     * protocol version 16.0 and later: the ClientUid of the event the device adds right now - the UID of the new event
     *
     * @var string|null
     */
    protected $_clientUid = null;

    /**
     * protocol version 16.0 and later: the attachments the client adds with the event it converts right now
     * (ClientId => name of the new attachment)
     *
     * @var array<string, string>
     */
    protected $_attachmentClientIds = [];

    /**
     * the attachments the client added with its last add / change (see getAddResponseData() /
     * getChangeResponseData()): [<server id> or <server id>⇔<instance id> => [ClientId => name]]
     *
     * @var array<string, array<string, string>>
     */
    protected $_addedAttachments = [];

    /**
     * (non-PHPdoc)
     * @see ActiveSync_Frontend_Abstract::__construct()
     */
    public function __construct(Syncroton_Model_IDevice $_device, DateTime $_syncTimeStamp)
    {
        parent::__construct($_device, $_syncTimeStamp);
        
        $this->_contentController->setEventFilter($this->_getContentFilter(0));
    }
    
    /**
     * (non-PHPdoc)
     * @see Syncroton_Data_IDataCalendar::setAttendeeStatus()
     */
    public function setAttendeeStatus(Syncroton_Model_MeetingResponse $response)
    {
        try {
            $event = $instance = $this->_contentController->get($response->requestId);
        } catch (Tinebase_Exception_NotFound $eventNotFound) {
            throw new Syncroton_Exception_Status_MeetingResponse("event not found", Syncroton_Exception_Status_MeetingResponse::MEETING_ERROR);
        }
        $method = 'attenderStatusUpdate';
        
        if ($response->instanceId instanceof DateTime) {
            $recurId = $event->uid . '-' . $response->instanceId->format(Tinebase_Record_Abstract::ISO8601LONG);
            $instance = $event->exdate->filter('recurid', $recurId)->getFirstRecord();
            if (! $instance) {
                $exceptions = $event->exdate;
                $event->exdate = $exceptions->getOriginalDtStart();

                /** @var Calendar_Model_Event $instance */
                $instance = Calendar_Model_Rrule::computeNextOccurrence($event, $exceptions, new Tinebase_DateTime($response->instanceId));
                if (!$instance || !$instance->setRecurId($event->getId()) || $instance->recurid !== $recurId) {
                    throw new Syncroton_Exception_Status_MeetingResponse("event instance not found", Syncroton_Exception_Status_MeetingResponse::MEETING_ERROR);
                }
            }
            
            $method = 'attenderStatusCreateRecurException';
        }
        
        $attendee = Calendar_Model_Attender::getOwnAttender($instance->attendee);
        if (! $attendee) {
            throw new Syncroton_Exception_Status_MeetingResponse("party crushing not allowed", Syncroton_Exception_Status_MeetingResponse::INVALID_REQUEST);
        }
        if (isset($this->_meetingResponseAttendeeStatusMapping[$response->userResponse])) {
            $attendee->status = $this->_meetingResponseAttendeeStatusMapping[$response->userResponse];
        } else {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(
                __METHOD__ . '::' . __LINE__ . ' Status not supported: ' . $response->userResponse);
        }
        
        $eventController = Calendar_Controller_Event::getInstance();
        $sendNotifications = null;
        $withResponse = $response->sendResponse instanceof Syncroton_Model_MeetingResponseSendResponse;
        if ($this->_isProtocolVersion16() && ! $withResponse) {
            // 16.0 and later: without SendResponse the organizer gets no response ([MS-ASCMD] 2.2.3.163)
            $sendNotifications = $eventController->sendNotifications(false);
        }
        try {
            $eventController->$method($instance, $attendee, $attendee->status_authkey);
        } finally {
            if (null !== $sendNotifications) {
                $eventController->sendNotifications($sendNotifications);
            }
        }

        if ($this->_isProtocolVersion16()) {
            $this->_handleSendResponse($response, $instance);
        }

        // return id of calendar event
        return $response->requestId;
    }

    /**
     * protocol version 16.0 and later: the response of the attendee with a proposed time (16.1) - the organizer gets it
     * like a proposal of the web client (iMIP COUNTER). The text of the response (body) is not sent: the notifications
     * have no text of the attendee.
     *
     * @param Syncroton_Model_MeetingResponse $response
     * @param Calendar_Model_Event $instance the event or the occurrence the attendee responded to
     */
    protected function _handleSendResponse(Syncroton_Model_MeetingResponse $response, Calendar_Model_Event $instance)
    {
        $sendResponse = $response->sendResponse;
        if (! $sendResponse instanceof Syncroton_Model_MeetingResponseSendResponse) {
            return;
        }

        $text = $sendResponse->body instanceof Syncroton_Model_EmailBody ? (string) $sendResponse->body->data : '';
        if ('' !== $text && Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' The text of the response is not sent to the organizer of event ' . $response->requestId);
        }

        if (! $sendResponse->proposedStartTime instanceof DateTime) {
            return;
        }

        $counterEvent = clone $instance;
        $duration = $instance->dtstart->diff($instance->dtend);
        $counterEvent->dtstart = $this->_convertDateTime($sendResponse->proposedStartTime);
        $counterEvent->dtend = $sendResponse->proposedEndTime instanceof DateTime
            ? $this->_convertDateTime($sendResponse->proposedEndTime)
            : $counterEvent->dtstart->getClone()->add($duration);

        try {
            Calendar_Controller_Event::getInstance()->counterEvent($instance, $counterEvent);
        } catch (Exception $e) {
            // the response itself is saved - the proposal is lost
            Tinebase_Exception::log($e);
        }
    }

    /**
     * (non-PHPdoc)
     * @see ActiveSync_Frontend_Abstract::createEntry()
     *
     * protocol version 16.0 and later: the client sends the ClientUid of an event to add again, e.g. if it didn't get
     * the response of its Add - the server returns the event in the folder instead of adding a duplicate
     * ([MS-ASCAL] 2.2.2.13). The new event gets the ClientUid as UID, unless an event with this UID exists already.
     */
    public function createEntry($folderId, Syncroton_Model_IEntry $entry)
    {
        $this->_attachmentClientIds = [];
        $this->_addedAttachments = [];

        $clientUid = $entry instanceof Syncroton_Model_Event && $this->_isProtocolVersion16()
            && isset($entry->clientUid) ? trim((string) $entry->clientUid) : '';

        // the UID has 255 chars at most (the ClientUid 300)
        if ('' !== $clientUid && strlen($clientUid) <= 255) {
            $containerId = $folderId != $this->_specialFolderName
                ? $folderId
                : Tinebase_Core::getPreference('ActiveSync')->{$this->_defaultFolder};
            $events = Calendar_Controller_Event::getInstance()->getBackend()->search(new Calendar_Model_EventFilter([
                ['field' => 'uid', 'operator' => 'equals', 'value' => $clientUid],
            ]));
            $existingEvent = $events->filter(function (Calendar_Model_Event $event) use ($containerId) {
                return ! $event->recurid && $event->getIdFromProperty('container_id') == $containerId;
            })->getFirstRecord();

            if ($existingEvent) {
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                    Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Event with ClientUid '
                        . $clientUid . ' exists already: ' . $existingEvent->getId());
                }
                return $existingEvent->getId();
            }

            $this->_clientUid = count($events) === 0 ? $clientUid : null;
        }

        try {
            $serverId = parent::createEntry($folderId, $entry);
            $this->_addedAttachments = [$serverId => $this->_attachmentClientIds];

            return $serverId;
        } finally {
            $this->_clientUid = null;
        }
    }

    /**
     * (non-PHPdoc)
     * @see ActiveSync_Frontend_Abstract::updateEntry()
     */
    public function updateEntry($folderId, $serverId, Syncroton_Model_IEntry $entry)
    {
        $this->_attachmentClientIds = [];
        $this->_addedAttachments = [];

        $serverId = parent::updateEntry($folderId, $serverId, $entry);
        $this->_addedAttachments = [$serverId => $this->_attachmentClientIds];

        return $serverId;
    }

    /**
     * protocol version 16.0 and later: the response to an Add returns the UID of the new event - the client sends no
     * UID, and the UID of the new event differs from its ClientUid if another event has this UID already
     * ([MS-ASCAL] 2.2.2.46, see createEntry()) - and the FileReferences of the attachments the client added
     *
     * @see Syncroton_Data_IDataAddResponse::getAddResponseData()
     */
    public function getAddResponseData($folderId, $serverId)
    {
        $event = $this->_contentController->get($serverId);
        $responseData = new Syncroton_Model_Event([
            'uID' => $event->uid,
        ]);

        $attachments = $this->_getAddedAttachmentsResponse($serverId, $event);
        if ($attachments) {
            $responseData->attachments = $attachments;
        }

        return $responseData;
    }

    /**
     * protocol version 16.0 and later: the FileReferences of the attachments the client added to the event or to an
     * occurrence of the series ([MS-ASAIRS] 2.2.2.7)
     *
     * @see Syncroton_Data_IDataChangeResponse::getChangeResponseData()
     */
    public function getChangeResponseData($folderId, $serverId, ?DateTime $instanceId = null)
    {
        $key = $this->_getAddedAttachmentsKey($serverId, $instanceId);
        if (empty($this->_addedAttachments[$key])) {
            return null;
        }

        $event = $this->_contentController->get($serverId);
        if ($instanceId) {
            $originalDtStart = new Tinebase_DateTime($instanceId->format('Y-m-d H:i:s'), 'UTC');
            $event = $event->exdate instanceof Tinebase_Record_RecordSet
                ? $event->exdate->find(fn($exception) => $exception->getOriginalDtStart() == $originalDtStart, null)
                : null;
            if (! $event) {
                return null;
            }
        }

        $attachments = $this->_getAddedAttachmentsResponse($key, $event);

        return $attachments ? new Syncroton_Model_Event(['attachments' => $attachments]) : null;
    }

    /**
     * the content of an attachment of an event (16.0, see FILE_REFERENCE_PREFIX) - only if the user may read the event
     *
     * @param string $fileReference  Calendar⇔<event id>⇔<node id>
     * @return Syncroton_Model_FileReference
     * @throws Syncroton_Exception_NotFound
     */
    public function getFileReference($fileReference)
    {
        $parts = explode(self::LONGID_DELIMITER, (string) $fileReference);
        if (count($parts) !== 3 || $parts[0] . self::LONGID_DELIMITER !== self::FILE_REFERENCE_PREFIX) {
            throw new Syncroton_Exception_NotFound('invalid file reference ' . $fileReference);
        }
        [, $eventId, $nodeId] = $parts;

        try {
            $event = Calendar_Controller_Event::getInstance()->get($eventId);
        } catch (Tinebase_Exception_NotFound | Tinebase_Exception_AccessDenied $e) {
            throw new Syncroton_Exception_NotFound($e->getMessage());
        }
        // an event the user only sees as free / busy has no attachments
        $node = $event->hasGrant(Tinebase_Model_Grants::GRANT_READ)
            ? Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($event)->getById($nodeId)
            : null;
        if (! $node) {
            throw new Syncroton_Exception_NotFound('attachment ' . $nodeId . ' of event ' . $eventId . ' not found');
        }

        $path = Tinebase_Model_Tree_Node_Path::STREAMWRAPPERPREFIX
            . Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachmentPath($event)
            . '/' . $node->name;

        return new Syncroton_Model_FileReference([
            'contentType' => $node->contenttype ?: 'application/octet-stream',
            'data'        => fopen($path, 'r'),
        ]);
    }

    /**
     * the attachments of an event or an exception (resolved by the content controller, else fetched)
     *
     * @param Calendar_Model_Event $event
     * @return Tinebase_Record_RecordSet of Tinebase_Model_Tree_Node
     */
    protected function _getAttachments(Calendar_Model_Event $event)
    {
        if ($event->attachments instanceof Tinebase_Record_RecordSet) {
            return $event->attachments;
        }
        if (! $event->getId() || ! Tinebase_Core::isFilesystemAvailable()) {
            return new Tinebase_Record_RecordSet(Tinebase_Model_Tree_Node::class);
        }

        return Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($event);
    }

    /**
     * @param Calendar_Model_Event $event
     * @param Tinebase_Model_Tree_Node $node  an attachment of the event
     * @return string
     */
    protected function _getFileReference(Calendar_Model_Event $event, Tinebase_Model_Tree_Node $node)
    {
        return self::FILE_REFERENCE_PREFIX . $event->getId() . self::LONGID_DELIMITER . $node->getId();
    }

    /**
     * protocol version 16.0 and later: the attachments the client adds to / removes from the event
     * ([MS-ASAIRS] 2.2.2.2, 2.2.2.21) - saved with the event (attachments of the record)
     *
     * NOTE: a new exception has the attachments of the series (copied when it is created), so the client removes
     *       them with the FileReferences of the series
     *
     * @param Syncroton_Model_Event $data
     * @param Calendar_Model_Event $event
     */
    protected function _handleAttachmentChanges(Syncroton_Model_Event $data, Calendar_Model_Event $event)
    {
        $this->_attachmentClientIds = [];
        if (! $this->_isProtocolVersion16() || (empty($data->attachmentsAdd) && empty($data->attachmentsDelete))) {
            return;
        }
        if (! Tinebase_Core::isFilesystemAvailable()) {
            throw new Syncroton_Exception_UnexpectedValue('no filesystem for the attachments of the event');
        }

        $attachments = $this->_getAttachments($event)->getClone(true);

        foreach ((array) $data->attachmentsDelete as $fileReference) {
            // the node id is the last part of the FileReference (see _getFileReference())
            $parts = explode(self::LONGID_DELIMITER, (string) $fileReference);
            if ($node = $attachments->getById(end($parts))) {
                $attachments->removeRecord($node);
            } elseif (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Attachment to delete not found: '
                    . $fileReference);
            }
        }

        /** @var Syncroton_Model_EmailAttachmentAdd $add */
        foreach ((array) $data->attachmentsAdd as $add) {
            $name = $this->_getUniqueAttachmentName($attachments, (string) $add->displayName);

            $stream = fopen('php://temp', 'r+');
            fwrite($stream, (string) $add->content);
            // the copy into the attachment folder scans the file (like
            // Calendar_Frontend_CalDAV_PluginManagedAttachments)
            [$hash] = Tinebase_FileSystem::getInstance()->createFileBlob($stream, null, false);
            fclose($stream);

            $attachments->addRecord(new Tinebase_Model_Tree_Node([
                'name'        => $name,
                'type'        => Tinebase_Model_Tree_FileObject::TYPE_FILE,
                'contenttype' => (string) $add->contentType ?: 'application/octet-stream',
                'hash'        => $hash,
            ], true));
            $this->_attachmentClientIds[(string) $add->clientId] = $name;
        }

        $event->attachments = $attachments;
    }

    /**
     * the attachments of an event have unique names (the files of its attachment folder)
     *
     * @param Tinebase_Record_RecordSet $attachments
     * @param string $name  name of the client
     * @return string e.g. "agenda (2).pdf" if the event has an "agenda.pdf" already
     */
    protected function _getUniqueAttachmentName(Tinebase_Record_RecordSet $attachments, $name)
    {
        $name = trim(str_replace(['/', '\\'], '_', $name));
        if ('' === $name) {
            $name = 'attachment';
        }

        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $baseName = '' === $extension ? $name : substr($name, 0, -strlen($extension) - 1);
        $uniqueName = $name;
        for ($i = 2; $attachments->find('name', $uniqueName); $i++) {
            $uniqueName = $baseName . ' (' . $i . ')' . ('' === $extension ? '' : '.' . $extension);
        }

        return $uniqueName;
    }

    /**
     * @param string $serverId
     * @param DateTime|null $instanceId
     * @return string
     */
    protected function _getAddedAttachmentsKey($serverId, ?DateTime $instanceId = null)
    {
        return $instanceId
            ? $serverId . self::LONGID_DELIMITER . $instanceId->format('Ymd\THis\Z')
            : (string) $serverId;
    }

    /**
     * the ClientIds of the attachments the client added with their FileReferences
     *
     * @param string $key  see _getAddedAttachmentsKey()
     * @param Calendar_Model_Event $event  the event (or the exception) with the new attachments
     * @return Syncroton_Model_EmailAttachment[]
     */
    protected function _getAddedAttachmentsResponse($key, Calendar_Model_Event $event)
    {
        $attachments = [];
        foreach ($this->_addedAttachments[$key] ?? [] as $clientId => $name) {
            $node = $this->_getAttachments($event)->find('name', $name);
            if (! $node) {
                if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) {
                    Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' Added attachment ' . $name
                        . ' not found in event ' . $event->getId());
                }
                continue;
            }
            $attachments[] = new Syncroton_Model_EmailAttachment([
                'clientId'      => (string) $clientId,
                'fileReference' => $this->_getFileReference($event, $node),
            ]);
        }

        return $attachments;
    }

    /**
     * (non-PHPdoc)
     * @see Syncroton_Data_IDataCalendarInstances::updateInstance()
     */
    public function updateInstance($folderId, $serverId, DateTime $instanceId, Syncroton_Model_IEntry $entry)
    {
        $this->_attachmentClientIds = [];
        $this->_addedAttachments = [];

        [$event, $instance] = $this->_getSeriesAndInstance($folderId, $serverId, $instanceId);

        if ($instance->is_deleted) {
            throw new Syncroton_Exception_NotFound('occurrence ' . $instanceId->format(DateTime::ATOM)
                . ' of event ' . $serverId . ' is deleted');
        }

        // the changed elements of the occurrence, the others are ghosted
        $this->toTineModel($entry, $instance);
        $instance->is_deleted = false;

        $this->_updateSeries($event);
        $key = $this->_getAddedAttachmentsKey($serverId, $instanceId);
        $this->_addedAttachments = [$key => $this->_attachmentClientIds];

        return $serverId;
    }

    /**
     * (non-PHPdoc)
     * @see Syncroton_Data_IDataCalendarInstances::deleteInstance()
     */
    public function deleteInstance($folderId, $serverId, DateTime $instanceId)
    {
        [$event, $instance] = $this->_getSeriesAndInstance($folderId, $serverId, $instanceId);

        if ($instance->is_deleted) {
            return;
        }

        $instance->is_deleted = true;

        $this->_updateSeries($event);
    }

    /**
     * the series and its occurrence at the original start $instanceId: its exception (also a deleted one) or a new
     * exception with the data of the occurrence, added to the exceptions of the series
     *
     * @param string $folderId
     * @param string $serverId
     * @param DateTime $instanceId original start of the occurrence (UTC)
     * @return Calendar_Model_Event[] [series, occurrence]
     * @throws Syncroton_Exception_NotFound
     */
    protected function _getSeriesAndInstance($folderId, $serverId, DateTime $instanceId)
    {
        try {
            $this->_assertContentControllerParams($folderId);
            $event = $this->_contentController->get($serverId);
        } catch (Tinebase_Exception_NotFound $tenf) {
            throw new Syncroton_Exception_NotFound($tenf->getMessage());
        }

        $originalDtStart = new Tinebase_DateTime($instanceId->format('Y-m-d H:i:s'), 'UTC');

        if (! $event->rrule) {
            throw new Syncroton_Exception_NotFound('event ' . $serverId . ' is no series');
        }
        if (! $event->exdate instanceof Tinebase_Record_RecordSet) {
            $event->exdate = new Tinebase_Record_RecordSet(Calendar_Model_Event::class);
        }

        $exdates = [];
        /** @var Calendar_Model_Event $exception */
        foreach ($event->exdate as $exception) {
            $exdate = $exception->getOriginalDtStart();
            if ($originalDtStart == $exdate) {
                return [$event, $exception];
            }
            $exdates[] = $exdate;
        }

        $computeEvent = clone $event;
        $computeEvent->exdate = $exdates;
        $occurrence = Calendar_Model_Rrule::computeNextOccurrence($computeEvent, clone $event->exdate, $originalDtStart);
        if (! $occurrence instanceof Calendar_Model_Event || $originalDtStart != $occurrence->dtstart) {
            throw new Syncroton_Exception_NotFound('event ' . $serverId . ' has no occurrence at '
                . $originalDtStart->toString());
        }

        // NOTE: the occurrence may be the series itself (its first occurrence)
        $instance = clone $occurrence;
        $instance->setId(null);
        $instance->rrule = null;
        $instance->rrule_until = null;
        $instance->exdate = null;
        $instance->recurid = $originalDtStart;
        $instance->is_deleted = false;
        $event->exdate->addRecord($instance);

        return [$event, $instance];
    }

    /**
     * saves the series with its changed exceptions
     *
     * NOTE: the series is fetched right before, so its seq is the current one - a check by the time of the sync would
     *       see the changes of other occurrences of the same Sync request as concurrent ones
     *
     * @param Calendar_Model_Event $event
     * @throws Syncroton_Exception_AccessDenied
     */
    protected function _updateSeries(Calendar_Model_Event $event)
    {
        try {
            $this->_contentController->update($event);
        } catch (Tinebase_Exception_AccessDenied | Tinebase_Exception_ConcurrencyConflict $e) {
            throw new Syncroton_Exception_AccessDenied($e->getMessage());
        }
    }

    /**
     * the device uses protocol version 16.0 or later
     *
     * @return bool
     */
    protected function _isProtocolVersion16()
    {
        return version_compare((string) $this->_device->acsversion, '16.0', '>=');
    }

    /**
     * a calendar element the client leaves out of a change keeps its value ("ghosted"):
     * - up to 14.1 the elements the Supported element of the client doesn't list ([MS-ASCMD] 2.2.3.179) - never the
     *   location ([MS-ASCAL] 2.2.2.27)
     * - 16.0 and later all elements by default ([MS-ASCAL] 3.1.5.3.2), with a Supported element those it doesn't list;
     *   the client removes the location with an empty airsyncbase:Location ([MS-ASAIRS] 2.2.2.28). Always the
     *   exceptions: the client changes them with InstanceId and MUST NOT send the Exceptions element
     *   ([MS-ASCAL] 2.2.2.22)
     *
     * @param string $syncrotonProperty
     * @return bool
     */
    protected function _isGhosted($syncrotonProperty)
    {
        if (! $this->_isProtocolVersion16()) {
            return $syncrotonProperty !== 'location' && parent::_isGhosted($syncrotonProperty);
        }

        if ($syncrotonProperty === 'exceptions' || null === $this->_supported) {
            return true;
        }

        // the text of the location comes from airsyncbase:Location in 16.0 and later
        $listed = $syncrotonProperty === 'location' ? 'airSyncBaseLocation' : $syncrotonProperty;

        return ! in_array($listed, $this->_supported, true);
    }

    /**
     * (non-PHPdoc)
     * @see ActiveSync_Frontend_Abstract::toSyncrotonModel()
     * @todo handle BusyStatus
     */
    public function toSyncrotonModel($entry, array $options = array())
    {
        /** @var Calendar_Model_Event $entry */
        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(
            __METHOD__ . '::' . __LINE__ . " calendar data " . print_r($entry->toArray(), true));

        // fill attendee cache ATTENTION this is needed by some of the code below!
        Calendar_Model_Attender::resolveAttendee($entry->attendee, FALSE);
        
        $syncrotonEvent = new Syncroton_Model_Event();
        $syncrotonEvent->meetingStatus = $this->_getMeetingStatus($entry);
        $syncrotonEvent->responseType = $this->_getResponseType($entry);
        if (5 === $syncrotonEvent->responseType) {
            $syncrotonEvent->responseRequested = true;
        } else {
            $syncrotonEvent->responseRequested = false;
        }
        
        foreach ($this->_mapping as $syncrotonProperty => $tine20Property) {
            if ($this->_isEmptyValue($entry->$tine20Property)) {
                // skip empty values
                continue;
            }
            
            switch ($tine20Property) {
                case 'alarms':
                    $entry->alarms->sort('alarm_time');
                    $alarm = $entry->alarms->getFirstRecord();
                    
                    if ($alarm instanceof Tinebase_Model_Alarm) {
                        // NOTE: option minutes_before is always calculated by Calendar_Controller_Event::_inspectAlarmSet
                        $minutesBefore = (int) $alarm->getOption('minutes_before');
                        
                        // avoid negative alarms which may break phones
                        if ($minutesBefore >= 0) {
                            $syncrotonEvent->$syncrotonProperty = $minutesBefore;
                        }
                    }
                    
                    break;
                    
                case 'attendee':
                    // ios < 11 could could only cope with attendee in standard calendar
                    if ($this->_device->devicetype === Syncroton_Model_Device::TYPE_IPHONE &&
                        $this->_device->getMajorVersion() < 1501 &&
                        // note: might comparing an integer with a string here (at least with pgsql)
                        $this->_syncFolderId       != $this->_getDefaultContainerId()) {
                        break;
                    }
                    
                    $attendees = array();
                
                    foreach ($entry->attendee as $attenderObject) {
                        $attendee = new Syncroton_Model_EventAttendee();
                        $attendee->name = $attenderObject->getName();
                        $attendee->email = $attenderObject->getEmail();
                        
                        $acsType = array_search($attenderObject->role, $this->_attendeeTypeMapping);
                        $attendee->attendeeType = $acsType ? $acsType : Syncroton_Model_EventAttendee::ATTENDEE_TYPE_REQUIRED;
            
                        $acsStatus = array_search($attenderObject->status, $this->_attendeeStatusMapping);
                        $attendee->attendeeStatus = $acsStatus ? $acsStatus : Syncroton_Model_EventAttendee::ATTENDEE_STATUS_UNKNOWN;
                        
                        $attendees[] = $attendee;
                    }
                    
                    $syncrotonEvent->$syncrotonProperty = $attendees;
                    
                    // set own status
                    if (($ownAttendee = Calendar_Model_Attender::getOwnAttender($entry->attendee)) !== null && ($busyType = array_search($ownAttendee->status, $this->_busyStatusMapping)) !== false) {
                        $syncrotonEvent->busyStatus = $busyType;
                    }
                    
                    break;
                    
                case 'class':
                    $syncrotonEvent->$syncrotonProperty = $entry->class == Calendar_Model_Event::CLASS_PRIVATE ? 2 : 0;
                    
                    break;
                    
                case 'description':
                    $syncrotonEvent->$syncrotonProperty = new Syncroton_Model_EmailBody(array(
                        'type' => Syncroton_Model_EmailBody::TYPE_PLAINTEXT,
                        'data' => $entry->description
                    ));
                    
                    break;
                    
                case 'dtend':
                    if ($entry->dtend instanceof Tinebase_DateTime) {
                        if ($entry->is_all_day_event == true) {
                            // whole day events ends at 23:59:59 in Tine 2.0 but 00:00 the next day in AS
                            $dtend = clone $entry->dtend;
                            $dtend->addSecond($dtend->get('s') == 59 ? 1 : 0);
                            $dtend->addMinute($dtend->get('i') == 59 ? 1 : 0);

                            $syncrotonEvent->$syncrotonProperty = $dtend;
                        } else {
                            $syncrotonEvent->$syncrotonProperty = $entry->dtend;
                        }
                    }
                    
                    break;
                    
                case 'dtstart':
                    if ($entry->dtstart instanceof DateTime) {
                        $syncrotonEvent->$syncrotonProperty = $entry->dtstart;
                    }
                    
                    break;
                    
                case 'exdate':
                    // handle exceptions of repeating events
                    if ($entry->exdate instanceof Tinebase_Record_RecordSet && $entry->exdate->count() > 0) {
                        $exceptions = array();

                        /** @var Calendar_Model_Event $exdate */
                        foreach ($entry->exdate as $exdate) {
                            $exception = new Syncroton_Model_EventException();
                            
                            // send the Deleted element only, when needed
                            // HTC devices ignore the value(0 or 1) of the Deleted element
                            if ((int)$exdate->is_deleted === 1) { 
                                $exception->deleted        = 1;

                                // make sure event status is cancled for meetingStatus calculation
                                $exdate->status = Calendar_Model_Event::STATUS_CANCELED;

                                // None. The user's response to the meeting has not yet been received.
                                $exception->responseType = 0;
                            } else {
                                $exception->responseType = $this->_getResponseType($exdate);
                            }

                            if (5 === $exception->responseType) {
                                $exception->responseRequested = true;
                            } else {
                                $exception->responseRequested = false;
                            }
                            $exception->meetingStatus = $this->_getMeetingStatus($exdate);
                            $exception->exceptionStartTime = $exdate->getOriginalDtStart();
                            
                            if ((int)$exdate->is_deleted === 0) {
                                $exceptionSyncrotonEvent = $this->toSyncrotonModel($exdate);
                                foreach ($exception->getProperties() as $property) {
                                    if (isset($exceptionSyncrotonEvent->$property)) {
                                        $exception->$property = $exceptionSyncrotonEvent->$property;
                                    }
                                }
                                unset($exceptionSyncrotonEvent);
                            }
                            
                            $exceptions[] = $exception;
                        }

                        $syncrotonEvent->$syncrotonProperty = $exceptions;
                    }
                    
                    break;
                    
                case 'rrule':
                    if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
                        __METHOD__ . '::' . __LINE__ . " calendar rrule " . $entry->rrule);
                        
                    $rrule = Calendar_Model_Rrule::getRruleFromString($entry->rrule);
                    
                    $recurrence = new Syncroton_Model_EventRecurrence();
                    
                    // required fields
                    switch ($rrule->freq) {
                        case Calendar_Model_Rrule::FREQ_DAILY:
                        case Calendar_Model_Rrule::FREQ_INDIVIDUAL:
                            $recurrence->type = Syncroton_Model_EventRecurrence::TYPE_DAILY;
                            
                            break;
                    
                        case Calendar_Model_Rrule::FREQ_WEEKLY:
                            $recurrence->type      = Syncroton_Model_EventRecurrence::TYPE_WEEKLY;
                            $recurrence->dayOfWeek = $this->_convertDayToBitMask($rrule->byday);
                            
                            break;
                    
                        case Calendar_Model_Rrule::FREQ_MONTHLY:
                            if (!empty($rrule->bymonthday)) {
                                $recurrence->type       = Syncroton_Model_EventRecurrence::TYPE_MONTHLY;
                                $recurrence->dayOfMonth = $rrule->bymonthday;
                            } else {
                                $weekOfMonth = (int) substr($rrule->byday, 0, -2);
                                $weekOfMonth = ($weekOfMonth == -1) ? 5 : $weekOfMonth;
                                $dayOfWeek   = substr($rrule->byday, -2);
                    
                                $recurrence->type        = Syncroton_Model_EventRecurrence::TYPE_MONTHLY_DAYN;
                                $recurrence->weekOfMonth = $weekOfMonth;
                                $recurrence->dayOfWeek   = $this->_convertDayToBitMask($dayOfWeek);

                                $exceptions = $this->_getExceptionsByRrule($entry);
                                if (count($exceptions) > 0) {
                                    $syncrotonEvent->exceptions = $exceptions;
                                }
                            }
                            break;

                        case Calendar_Model_Rrule::FREQ_YEARLY:
                            if (!empty($rrule->bymonthday)) {
                                $recurrence->type        = Syncroton_Model_EventRecurrence::TYPE_YEARLY;
                                $recurrence->dayOfMonth  = $rrule->bymonthday;
                                $recurrence->monthOfYear = $rrule->bymonth;
                            } else {
                                $weekOfMonth = (int) substr($rrule->byday, 0, -2);
                                $weekOfMonth = ($weekOfMonth == -1) ? 5 : $weekOfMonth;
                                $dayOfWeek   = substr($rrule->byday, -2);
                    
                                $recurrence->type        = Syncroton_Model_EventRecurrence::TYPE_YEARLY_DAYN;
                                $recurrence->weekOfMonth = $weekOfMonth;
                                $recurrence->dayOfWeek   = $this->_convertDayToBitMask($dayOfWeek);
                                $recurrence->monthOfYear = $rrule->bymonth;
                            }
                            
                            break;
                    }
                    
                    // required field
                    $recurrence->interval = $rrule->interval ? $rrule->interval : 1;
                    
                    if ($rrule->count) {
                        $recurrence->occurrences = $rrule->count;
                    } elseif ($rrule->until instanceof DateTime) {
                        $recurrence->until = $rrule->until;
                    }
                    
                    $syncrotonEvent->$syncrotonProperty = $recurrence;
                    
                    break;
                    
                case 'tags':
                    $syncrotonEvent->$syncrotonProperty = $entry->tags->name;;
                    
                    break;
                    
                default:
                    $syncrotonEvent->$syncrotonProperty = $entry->$tine20Property;
                    
                    break;
            }
        }
        
        $timeZoneConverter = ActiveSync_TimezoneConverter::getInstance(
            Tinebase_Core::getLogger(),
            Tinebase_Core::get(Tinebase_Core::CACHE)
        );
        
        // the location with its coordinates (of the location contact) - sent in 16.0 and later (airsyncbase:Location)
        if (! $this->_isEmptyValue($entry->location) && null !== $entry->adr_lat && null !== $entry->adr_lon) {
            $syncrotonEvent->airSyncBaseLocation = new Syncroton_Model_Location([
                'displayName' => $entry->location,
                'latitude'    => (float) $entry->adr_lat,
                'longitude'   => (float) $entry->adr_lon,
            ]);
        }

        // the attachments (16.0 and later, also of the exceptions) - the client fetches them with getFileReference()
        if ($this->_isProtocolVersion16() && $entry->getId() && $entry->hasGrant(Tinebase_Model_Grants::GRANT_READ)) {
            $attachments = [];
            foreach ($this->_getAttachments($entry) as $node) {
                $attachments[] = new Syncroton_Model_EmailAttachment([
                    'displayName'       => $node->name,
                    'fileReference'     => $this->_getFileReference($entry, $node),
                    // a normal attachment ([MS-ASAIRS] 2.2.2.31)
                    'method'            => 1,
                    'estimatedDataSize' => (int) $node->size,
                ]);
            }
            if ($attachments) {
                $syncrotonEvent->attachments = $attachments;
            }
        }

        $syncrotonEvent->timezone = $timeZoneConverter->encodeTimezone($entry->originator_tz);
        $syncrotonEvent->dtStamp = $entry->creation_time;
        $syncrotonEvent->uID = $entry->uid;
        
        $this->_addOrganizer($syncrotonEvent, $entry);
        
        return $syncrotonEvent;
    }

    /**
     * (non-PHPdoc)
     *
     * compute exceptions by rrule for 2 years
     */
    public function _getExceptionsByRrule($entry)
    {
        /** @var Calendar_Model_Event $entry */
        $exceptions = [];

        if (!empty($entry->rrule->byday)) {
            $byDayInterval = (int) substr($entry->rrule->byday, 0, -2);
            $fifthWeek = $byDayInterval === 5;

            if ($fifthWeek && $entry->rrule->freq === Calendar_Model_Rrule::FREQ_MONTHLY) {
                $entry->rrule->byday = -1 . substr($entry->rrule->byday, -2);
                $refDate = clone($entry->dtstart);
                $until = $entry->rrule_until ?? $refDate->addYear(2);
                $recurSet = Calendar_Model_Rrule::computeRecurrenceSet(
                    $entry,
                    new Tinebase_Record_RecordSet('Calendar_Model_Event'),
                    $entry->dtstart,
                    $until
                );

                foreach ($recurSet as $record) {
                    if (!Calendar_Model_Rrule::isFifthWeekOfMonth($record->dtstart)) {
                        $exception = new Syncroton_Model_EventException();
                        $exception->deleted        = 1;
                        // None. The user's response to the meeting has not yet been received.
                        $exception->responseType = 0;
                        $exception->exceptionStartTime = $record->dtstart;
                        $exceptions[] = $exception;
                    }
                }
            }
        }
        return $exceptions;
    }

    /**
     * @param Calendar_Model_Event $_event
     * @return int
     */
    protected function _getResponseType(Calendar_Model_Event $_event)
    {
        $organizer = $_event->resolveOrganizer();
        // if the organizer is null we put ourselves as organizer, so it is the same as if we would be the organizer
        if (null === $organizer || Tinebase_Core::getUser()->getId() === $organizer->account_id) {
            return 1;
        } else {
            if (null === ($ownAttendee = Calendar_Model_Attender::getOwnAttender($_event->attendee))) {
                return 0;
            }
            if (empty($ownAttendee->status)) {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(
                    __METHOD__ . '::' . __LINE__ . " Own attendee status empty - set to ACCEPTED");
                $ownAttendee->status = Calendar_Model_Attender::STATUS_ACCEPTED;
            }
            switch ($ownAttendee->status) {
                case Calendar_Model_Attender::STATUS_TENTATIVE:
                    return 2;
                case Calendar_Model_Attender::STATUS_ACCEPTED:
                    return 3;
                case Calendar_Model_Attender::STATUS_DECLINED:
                    return 4;
                case Calendar_Model_Attender::STATUS_NEEDSACTION:
                    return 5;
                default:
                    $e = new Tinebase_Exception_NotImplemented('unknown attender status: ' . $ownAttendee->status);
                    Tinebase_Exception::log($e);
                    return 0;
            }
        }
    }

    /**
     * @param Calendar_Model_Event $_event
     * @return int
     */
    protected function _getMeetingStatus(Calendar_Model_Event $_event)
    {
        $organizer = $_event->resolveOrganizer();
        // if the organizer is null we put ourself as organizer, so it is the same as if we would be the organizer
        if (null === $organizer || Tinebase_Core::getUser()->getId() === $organizer->account_id) {
            if (Calendar_Model_Event::STATUS_CANCELED === $_event->status) {
                return 5;
            } else {
                return 1;
            }
        } elseif (null === Calendar_Model_Attender::getOwnAttender($_event->attendee)) {
            if (Calendar_Config::getInstance()->{Calendar_Config::ASSIGN_ORGANIZER_MEETING_STATUS_ON_EDIT_GRANT} &&
                    $_event->{Tinebase_Model_Grants::GRANT_EDIT}) {
                if (Calendar_Model_Event::STATUS_CANCELED === $_event->status) {
                    return 5;
                } else {
                    return 1;
                }
            }
            return 0;
        } else {
            if (Calendar_Model_Event::STATUS_CANCELED === $_event->status) {
                return 7;
            } else {
                return 3;
            }
        }
    }
    
    /**
     * convert string of days (TU,TH) to bitmask used by ActiveSync
     *  
     * @param string $_days
     * @return int
     */
    protected function _convertDayToBitMask($_days)
    {
        $daysArray = explode(',', $_days);
        
        $result = 0;
        
        foreach($daysArray as $dayString) {
            $result = $result + $this->_recurDayMapping[$dayString];
        }
        
        return $result;
    }
    
    /**
     * convert bitmask used by ActiveSync to string of days (TU,TH) 
     *  
     * @param int $_days
     * @return string
     */
    protected function _convertBitMaskToDay($_days)
    {
        $daysArray = array();
        
        for($bitmask = 1; $bitmask <= Syncroton_Model_EventRecurrence::RECUR_DOW_SATURDAY; $bitmask = $bitmask << 1) {
            $dayMatch = $_days & $bitmask;
            if($dayMatch === $bitmask) {
                $daysArray[] = array_search($bitmask, $this->_recurDayMapping);
            }
        }
        $result = implode(',', $daysArray);
        
        return $result;
    }
    
    /**
     * @param Syncroton_Model_IEntry $data
     * @param Tinebase_Record_Interface $entry
     * @return Tinebase_Record_Interface
     */
    public function toTineModel(Syncroton_Model_IEntry $data, $entry = null)
    {
        if ($entry instanceof Calendar_Model_Event) {
            $event = $entry;
        } else {
            $event = new Calendar_Model_Event(array(), true);

            if (null !== $this->_clientUid) {
                $event->uid = $this->_clientUid;
            }
        }

        if ($data instanceof Syncroton_Model_Event) {
            $data->copyFieldsFromParent();
        }
        
        // Update seq to entries seq to prevent concurrent update
        $event->seq = isset($entry['seq']) ? $entry['seq'] : null;
        
        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(
            __METHOD__ . '::' . __LINE__ . " Event before mapping: " . print_r($event->toArray(), true));
        
        foreach ($this->_mapping as $syncrotonProperty => $tine20Property) {
            if (! isset($data->$syncrotonProperty)) {
                if (! $entry || $this->_isGhosted($syncrotonProperty)) {
                    // a new event has nothing to remove (and keeps its defaults, e.g. of class) - 16.0 and later: an
                    // element left out of a change keeps its value
                    continue;
                }
                if ($this->_device->devicetype === Syncroton_Model_Device::TYPE_IPHONE) {
                    if ($tine20Property === 'description') {
                        // @see #8230: added alarm to event on iOS 6.1 -> description removed
                        // keep description
                    } else if ($tine20Property === 'dtstart' || $tine20Property === 'dtend') {
                        // dtstart & dtend should not be nulled
                    } else if ($tine20Property === 'attendee' && $entry &&
                        $this->_device->devicetype === Syncroton_Model_Device::TYPE_IPHONE &&
                        $this->_device->getMajorVersion() < 1501 &&
                        $this->_syncFolderId != $this->_getDefaultContainerId()) {
                        // ios < 11 could could only cope with attendee in standard calendar
                        // keep attendees as the are / they were not sent to the device before
                    } else {
                        // remove the value
                        $event->$tine20Property = null;
                    }
                } else {
                    // remove the value
                    $event->$tine20Property = null;
                }
                continue;
            }
            
            switch ($tine20Property) {
                case 'alarms':
                    // handled after switch statement
                    break;
                    
                case 'attendee':
                    // ios < 11 could could only cope with attendee in standard calendar
                    if ($entry && 
                        $this->_device->devicetype === Syncroton_Model_Device::TYPE_IPHONE &&
                        $this->_device->getMajorVersion() < 1501 &&
                        $this->_syncFolderId       != $this->_getDefaultContainerId()) {

                        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
                            __METHOD__ . '::' . __LINE__ . " keep attendees as the are / they were not sent to the device before ");

                        break;
                    }

                    $newAttendees = array();
                    
                    foreach($data->$syncrotonProperty as $attendee) {
                        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
                            __METHOD__ . '::' . __LINE__ . " attendee email " . $attendee->email);
                        
                        if(isset($attendee->attendeeType) && (isset($this->_attendeeTypeMapping[$attendee->attendeeType]) || array_key_exists($attendee->attendeeType, $this->_attendeeTypeMapping))) {
                            $role = $this->_attendeeTypeMapping[$attendee->attendeeType];
                        } else {
                            $role = Calendar_Model_Attender::ROLE_REQUIRED;
                        }
                        
                        // AttendeeStatus send only on repsonse
                        $parsedName = Addressbook_Model_Contact::splitName($attendee->name);

                        $status = intval($attendee->attendeeStatus);
                        if (isset($this->_attendeeStatusMapping[$status])) {
                            $status = $this->_attendeeStatusMapping[$status];
                        } else {
                            $status = null;
                        }

                        $newAttendees[] = array(
                            'userType'  => Calendar_Model_Attender::USERTYPE_USER,
                            'firstName' => $parsedName['n_given'],
                            'lastName'  => $parsedName['n_family'],
                            'role'      => $role,
                            'partStat'  => $status,
                            'email'     => $attendee->email,
                        );
                    }
                    
                    Calendar_Model_Attender::emailsToAttendee($event, $newAttendees);
                    
                    break;
                    
                case 'class':
                    $event->$tine20Property = $data->$syncrotonProperty == 2 ? Calendar_Model_Event::CLASS_PRIVATE : Calendar_Model_Event::CLASS_PUBLIC;
                    
                    break;
                    
                case 'exdate':
                    // handle exceptions from recurrence
                    $exdates = new Tinebase_Record_RecordSet('Calendar_Model_Event');
                    $oldExdates = $event->exdate instanceof Tinebase_Record_RecordSet ? $event->exdate : new Tinebase_Record_RecordSet('Calendar_Model_Event');

                    $fifthWeekday = isset($data->recurrence) && $data->recurrence->type === Syncroton_Model_EventRecurrence::TYPE_MONTHLY_DAYN && $data->recurrence->weekOfMonth === 5;
                    $recurSet = new Tinebase_Record_RecordSet(Calendar_Model_Event::class);

                    // NOTE: clients of 16.0 and later don't send the UID
                    $uid = isset($data->uID) ? $data->uID : $event->uid;
                    if ($fifthWeekday && $uid) {
                        $until = clone $event->dtstart;
                        $event->uid = $uid;
                        $recurSet = Calendar_Model_Rrule::computeRecurrenceSet(
                            $event,
                            new Tinebase_Record_RecordSet('Calendar_Model_Event'),
                            $event->dtstart,
                            $event->rrule_until ?? $until->addYear(2)
                        );
                    }

                    foreach ($data->$syncrotonProperty as $exception) {
                        $eventException = $this->_getRecurException($oldExdates, $exception, $entry);

                        if ($exception->deleted == 0) {
                            $eventException = $this->toTineModel($exception, $eventException);
                            $eventException->last_modified_time = new Tinebase_DateTime($this->_syncTimeStamp);
                        }

                        if ($fifthWeekday) {
                            $foundMatchedException = $recurSet->filter(function($recurrence) use ($exception) {
                                $exceptionStartTime = clone $exception->exceptionStartTime;
                                if ($exceptionStartTime instanceof DateTime) {
                                    $exceptionStartTime = new Tinebase_DateTime($exceptionStartTime);
                                }
                                return $exceptionStartTime->get(Tinebase_Record_Abstract::ISO8601LONG) === $recurrence->dtstart->get(Tinebase_Record_Abstract::ISO8601LONG);
                            });

                            if (count($foundMatchedException) > 0) {
                                continue;
                            }
                        }

                        $eventException->is_deleted = (bool) $exception->deleted;
                        $eventException->seq = isset($entry['seq']) ? $entry['seq'] : null;
                        $exdates->addRecord($eventException);
                    }
                    
                    $event->$tine20Property = $exdates;
                    
                    break;
                    
                case 'description':
                    // @todo check $data->$fieldName->Type and convert to/from HTML if needed
                    if ($data->$syncrotonProperty instanceof Syncroton_Model_EmailBody) {
                        $event->$tine20Property = $data->$syncrotonProperty->data;
                    } else {
                        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(
                            __METHOD__ . '::' . __LINE__ . ' Removing description.');
                        $event->$tine20Property = null;
                    }
                
                    break;
                    
                case 'rrule':
                    // handle recurrence
                    if ($data->$syncrotonProperty instanceof Syncroton_Model_EventRecurrence && isset($data->$syncrotonProperty->type)) {
                        $rrule = new Calendar_Model_Rrule();
                    
                        switch ($data->$syncrotonProperty->type) {
                            case Syncroton_Model_EventRecurrence::TYPE_DAILY:
                                $rrule->freq = Calendar_Model_Rrule::FREQ_DAILY;
                                
                                break;
                    
                            case Syncroton_Model_EventRecurrence::TYPE_WEEKLY:
                                $rrule->freq  = Calendar_Model_Rrule::FREQ_WEEKLY;
                                $rrule->byday = $this->_convertBitMaskToDay($data->$syncrotonProperty->dayOfWeek);
                                
                                break;
                                 
                            case Syncroton_Model_EventRecurrence::TYPE_MONTHLY:
                                $rrule->freq       = Calendar_Model_Rrule::FREQ_MONTHLY;
                                $rrule->bymonthday = $data->$syncrotonProperty->dayOfMonth;
                                
                                break;
                                 
                            case Syncroton_Model_EventRecurrence::TYPE_MONTHLY_DAYN:
                                $rrule->freq = Calendar_Model_Rrule::FREQ_MONTHLY;
                    
                                $week   = $data->$syncrotonProperty->weekOfMonth;
                                $day    = $data->$syncrotonProperty->dayOfWeek;
                                $byDay  = $week == 5 ? -1 : $week;
                                $byDay .= $this->_convertBitMaskToDay($day);
                    
                                $rrule->byday = $byDay;
                                
                                break;
                                 
                            case Syncroton_Model_EventRecurrence::TYPE_YEARLY:
                                $rrule->freq       = Calendar_Model_Rrule::FREQ_YEARLY;
                                $rrule->bymonth    = $data->$syncrotonProperty->monthOfYear;
                                $rrule->bymonthday = $data->$syncrotonProperty->dayOfMonth;
                                
                                break;
                                 
                            case Syncroton_Model_EventRecurrence::TYPE_YEARLY_DAYN:
                                $rrule->freq    = Calendar_Model_Rrule::FREQ_YEARLY;
                                $rrule->bymonth = $data->$syncrotonProperty->monthOfYear;
                    
                                $week = $data->$syncrotonProperty->weekOfMonth;
                                $day  = $data->$syncrotonProperty->dayOfWeek;
                                $byDay  = $week == 5 ? -1 : $week;
                                $byDay .= $this->_convertBitMaskToDay($day);
                    
                                $rrule->byday = $byDay;
                                
                                break;
                        }
                        
                        $rrule->interval = isset($data->$syncrotonProperty->interval) ? $data->$syncrotonProperty->interval : 1;
                    
                        if(isset($data->$syncrotonProperty->occurrences)) {
                            $rrule->count = $data->$syncrotonProperty->occurrences;
                            $rrule->until = null;
                        } else if(isset($data->$syncrotonProperty->until)) {
                            $rrule->count = null;
                            $rrule->until = $this->_convertDateTime($data->$syncrotonProperty->until);
                        } else {
                            $rrule->count = null;
                            $rrule->until = null;
                        }
                        
                        $event->rrule = $rrule;
                    } elseif ($this->_isProtocolVersion16()) {
                        // 16.0 and later: an empty Recurrence element makes the series a single event
                        $event->rrule = null;
                    }
                    
                    break;
                    
                    
                default:
                    if ($data->$syncrotonProperty instanceof DateTime) {
                        $event->$tine20Property = $this->_convertDateTime($data->$syncrotonProperty);
                    } else {
                        $event->$tine20Property = $data->$syncrotonProperty;
                    }
                    
                    break;
            }
        }
        
        // whole day events ends at 23:59:59 in Tine 2.0 but 00:00 the next day in AS
        // NOTE: only the end time of the client - a kept one (iPhone, 16.0) ends at 23:59:59 already
        if (isset($event->is_all_day_event) && $event->is_all_day_event == 1 && isset($data->endTime)) {
            $event->dtend->subSecond(1);
        }
        
        // decode timezone data
        if (isset($data->timezone)) {
            $timeZoneConverter = ActiveSync_TimezoneConverter::getInstance(
                Tinebase_Core::getLogger(),
                Tinebase_Core::get(Tinebase_Core::CACHE)
            );
        
            try {
                $timezone = $timeZoneConverter->getTimezone(
                    $data->timezone,
                    Tinebase_Core::getUserTimezone()
                );
                $event->originator_tz = $timezone;
            } catch (ActiveSync_TimezoneNotFoundException $e) {
                Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__ . " timezone data not found " . $data->timezone);
                $event->originator_tz = Tinebase_Core::getUserTimezone();
            }
        
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
                    __METHOD__ . '::' . __LINE__ . " timezone data " . $event->originator_tz);
        }
        
        $this->_handleAlarms($data, $event, $entry && $this->_isGhosted('reminder'));

        $this->_handleBusyStatus($data, $event);

        // NOTE: not for the exceptions of a series the client adds - it adds attachments to an occurrence with a
        //       change of the occurrence (InstanceId, see updateInstance())
        if ($data instanceof Syncroton_Model_Event) {
            $this->_handleAttachmentChanges($data, $event);
        }
        
        // event should be valid now
        $event->isValid();
        
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
            __METHOD__ . '::' . __LINE__ . " eventData " . print_r($event->toArray(), true));

        return $event;
    }

    protected function _convertDateTime($syncrotonDateTime)
    {
        if ($syncrotonDateTime instanceof DateTime) {
            // convert TZ from type 2 ('Z') to type 3 ('UTC')
            // TODO do we need to do this for more TZs?
            $tz = $syncrotonDateTime->getTimezone()->getName() === 'Z' ? new DateTimeZone('UTC') : null;
        } else {
            $tz = null;
        }
        return new Tinebase_DateTime($syncrotonDateTime, $tz);
    }
    
    /**
     * handle alarms / Reminder
     * 
     * @param SimpleXMLElement $data
     * @param Calendar_Model_Event $event
     * @param bool $keepMissing a left out reminder keeps the alarm (16.0 and later: ghosted)
     */
    protected function _handleAlarms($data, $event, $keepMissing = false)
    {
        // NOTE: existing alarms are already filtered for CU by MSEF
        $event->alarms = $event->alarms instanceof Tinebase_Record_RecordSet ? $event->alarms : new Tinebase_Record_RecordSet('Tinebase_Model_Alarm');
        $event->alarms->sort('alarm_time');
        
        $currentAlarm = $event->alarms->getFirstRecord();
        $alarm = NULL;
        
        // NOTE: an empty Reminder element ('') is an event without reminder (16.0)
        if (isset($data->reminder) && '' !== $data->reminder) {
            $dtstart = clone $event->dtstart;
            
            $alarm = new Tinebase_Model_Alarm(array(
                'alarm_time'        => $dtstart->subMinute($data->reminder),
                'minutes_before'    => in_array($data->reminder, array(0, 5, 15, 30, 60, 120, 720, 1440, 2880)) ? $data->reminder : 'custom',
                'model'             => 'Calendar_Model_Event'
            ));
            
            $alarmUpdate = Calendar_Controller_Alarm::getMatchingAlarm($event->alarms, $alarm);
            if (!$alarmUpdate) {
                // alarm not existing -> add it
                $event->alarms->addRecord($alarm);
                
                if ($currentAlarm) {
                    // ActiveSync supports one alarm only -> current got deleted
                    $event->alarms->removeRecord($currentAlarm);
                }
            }
        } elseif ($currentAlarm && (isset($data->reminder) || ! $keepMissing)) {
            // current alarm got removed
            $event->alarms->removeRecord($currentAlarm);
        }
    }

    /**
     * find a matching exdate or return an empty event record
     *
     * @param  Tinebase_Record_RecordSet        $oldExdates
     * @param  Syncroton_Model_EventException   $sevent
     * @return Calendar_Model_Event
     */
    protected function _getRecurException(Tinebase_Record_RecordSet $oldExdates, Syncroton_Model_EventException $sevent,
        ?\Calendar_Model_Event $baseEvent = null)
    {
        // we need to use the user timezone here if this is a DATE (like this: RECURRENCE-ID;VALUE=DATE:20140429)
        $originalDtStart = new Tinebase_DateTime($sevent->exceptionStartTime);

        foreach ($oldExdates as $id => $oldExdate) {
            if ($originalDtStart == $oldExdate->getOriginalDtStart()) {
                return $oldExdate;
            }
        }

        return new Calendar_Model_Event(array(
            'recurid'    => $originalDtStart,
            'attendee'   => $baseEvent ? $baseEvent->attendee : null,
        ));
    }

    /**
     * append organizer name and email
     *
     * @param Syncroton_Model_Event $syncrotonEvent
     * @param Calendar_Model_Event $event
     */
    protected function _addOrganizer(Syncroton_Model_Event $syncrotonEvent, Calendar_Model_Event $event)
    {
        $organizer = NULL;
        
        if(! empty($event->organizer)) {
            try {
                $organizer = $event->resolveOrganizer();
            } catch (Tinebase_Exception_AccessDenied $tead) {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . " " . $tead);
            }
        }
    
        if ($organizer instanceof Addressbook_Model_Contact) {
            $organizerName = $organizer->n_fileas;
            $organizerEmail = $organizer->getPreferredEmailAddress();
        } else {
            // set the current account as organizer
            // if organizer is not set, you can not edit the event on the Motorola Milestone
            $organizerName = Tinebase_Core::getUser()->accountFullName;
            $organizerEmail = Tinebase_Core::getUser()->accountEmailAddress;
        }
    
        $syncrotonEvent->organizerName = $organizerName;
        if ($organizerEmail) {
            $syncrotonEvent->organizerEmail = $organizerEmail;
        }
    }
    
    /**
     * set status of own attender depending on BusyStatus
     * 
     * @param SimpleXMLElement $data
     * @param Calendar_Model_Event $event
     * 
     * @todo move detection of special handling / device type to device library
     */
    protected function _handleBusyStatus($data, $event)
    {
        if (! isset($data->busyStatus)) {
            return;
        }
        
        $ownAttender = Calendar_Model_Attender::getOwnAttender($event->attendee);
        if ($ownAttender === NULL) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' No own attender found.');
            return;
        }
        
        $busyStatus = $data->busyStatus;
        if (in_array(strtolower($this->_device->devicetype), $this->_devicesWithWrongBusyStatusDefault)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ 
                . ' Device uses a bad default setting. BUSY and FREE are mapped to ACCEPTED.');
            $busyStatusMapping = array(
                Syncroton_Model_Event::BUSY_STATUS_BUSY      => Calendar_Model_Attender::STATUS_ACCEPTED,
                Syncroton_Model_Event::BUSY_STATUS_TENATTIVE => Calendar_Model_Attender::STATUS_TENTATIVE,
                Syncroton_Model_Event::BUSY_STATUS_FREE      => Calendar_Model_Attender::STATUS_ACCEPTED
            );
        } else {
            $busyStatusMapping = $this->_busyStatusMapping;
        }
        
        if (isset($busyStatusMapping[$busyStatus])) {
            $ownAttender->status = $busyStatusMapping[$busyStatus];
        } else {
            $ownAttender->status = Calendar_Model_Attender::STATUS_NEEDSACTION;
        }
    }
    
    /**
     * convert contact from xml to Calendar_Model_EventFilter
     *
     * @param SimpleXMLElement $_data
     * @return array
     */
    protected function _toTineFilterArray(SimpleXMLElement $_data)
    {
        $xmlData = $_data->children('uri:Calendar');
        
        $filterArray = array();
        
        foreach($this->_mapping as $fieldName => $field) {
            if(isset($xmlData->$fieldName)) {
                switch ($field) {
                    case 'dtend':
                    case 'dtstart':
                        $value = new Tinebase_DateTime((string)$xmlData->$fieldName);
                        break;
                        
                    default:
                        $value = (string)$xmlData->$fieldName;
                        break;
                        
                }
                $filterArray[] = array(
                    'field'     => $field,
                    'operator'  => 'equals',
                    'value'     => $value
                );
            }
        }
        
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . " filterData " . print_r($filterArray, true));
        
        return $filterArray;
    }
    
    /**
     * return contentfilter array
     * 
     * @param  int $_filterType
     * @return Tinebase_Model_Filter_FilterGroup
     */
    protected function _getContentFilter($_filterType)
    {
        $filter = parent::_getContentFilter($_filterType);
        
        // no persistent filter set -> add default filter
        // NOTE: we use attender+status as devices always show declined events
        if ($filter->isEmpty()) {
            $attendeeFilter = $filter->createFilter('attender', 'equals', array(
                'user_type'    => Calendar_Model_Attender::USERTYPE_USER,
                'user_id'      => Tinebase_Core::getUser()->contact_id,
            ));
            $statusFilter = $filter->createFilter('attender_status', 'notin', array(
                Calendar_Model_Attender::STATUS_DECLINED
            ));
            $containerFilter = $filter->createFilter('container_id', 'equals', array(
                'path' => '/personal/' . Tinebase_Core::getUser()->getId()
            ));
            
            $filter->addFilter($attendeeFilter);
            $filter->addFilter($statusFilter);
            $filter->addFilter($containerFilter);
        }

        // don't return more than the previous 6 months
        $from = Tinebase_DateTime::now()->subMonth(6);
        if (in_array($_filterType, $this->_filterArray)) {
            switch($_filterType) {
                case Syncroton_Command_Sync::FILTER_2_WEEKS_BACK:
                    $from = Tinebase_DateTime::now()->subWeek(2);
                    break;
                case Syncroton_Command_Sync::FILTER_1_MONTH_BACK:
                    $from = Tinebase_DateTime::now()->subMonth(2);
                    break;
                case Syncroton_Command_Sync::FILTER_3_MONTHS_BACK:
                    $from = Tinebase_DateTime::now()->subMonth(3);
                    break;
                case Syncroton_Command_Sync::FILTER_6_MONTHS_BACK:
                    $from = Tinebase_DateTime::now()->subMonth(6);
                    break;
            }
        }
        
        // next 10 years
        $to = Tinebase_DateTime::now()->addYear(10);
        
        // remove all 'old' period filters
        $filter->removeFilter('period');
        
        // add period filter
        $filter->addFilter(new Calendar_Model_PeriodFilter('period', 'within', array(
            'from'  => $from,
            'until' => $to
        )));
        
        return $filter;
    }

    /**
     * 
     * @return int     Syncroton_Command_Sync::FILTER...
     */
    public function getMaxFilterType()
    {
        return ActiveSync_Config::getInstance()->get(ActiveSync_Config::MAX_FILTER_TYPE_CALENDAR);
    }

    /**
     * NOTE: calendarFilter is based on contentFilter for ActiveSync
     *
     * @param string|Tinebase_Model_Container $folderId
     */
    protected function _assertContentControllerParams($folderId)
    {
        try {
            $container = Tinebase_Container::getInstance()->getContainerById($folderId);
        } catch (Exception $e) {
            $containerId = Tinebase_Core::getPreference('ActiveSync')->{$this->_defaultFolder};
            $container = Tinebase_Container::getInstance()->getContainerById($containerId);
        }

        $this->_syncFolderId = $container->getId();
        Calendar_Controller_MSEventFacade::getInstance()->assertEventFacadeParams($container, false);
    }
}
