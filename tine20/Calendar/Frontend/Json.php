<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Calendar
 * @subpackage  Frontend
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2007-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * json interface for calendar
 * 
 * @package     Calendar
 * @subpackage  Frontend
 */
class Calendar_Frontend_Json extends Tinebase_Frontend_Json_Abstract
{
    /**
     * app name
     * 
     * @var string
     */
    protected $_applicationName = 'Calendar';

    /**
     * All configured models
     * @var array
     */
    protected $_configuredModels = [
        Calendar_Model_Event::MODEL_NAME_PART,
        Calendar_Model_Attender::MODEL_NAME_PART,
        Calendar_Model_FreeBusyUrl::MODEL_NAME_PART,
        'Poll',
        'EventType',
        'EventTypes',
        Calendar_Model_SyncContainerConfig::MODEL_NAME_PART,
    ];

    /**
     * @see Tinebase_Frontend_Json_Abstract
     */
    protected $_relatableModels = array(
        'Calendar_Model_Resource'
    );

    /**
     * default import name
     *
     * @var string
     */
    protected $_defaultImportDefinitionName = 'cal_import_ical';

    /**
     * creates an exception instance of a recurring event
     *
     * NOTE: deleting persistent exceptions is done via a normal delete action
     *       and handled in the controller
     * 
     * @param  array       $recordData
     * @param  bool        $deleteInstance
     * @param  bool        $deleteAllFollowing
     * @param  bool        $checkBusyConflicts
     * @return array       exception Event | updated baseEvent
     * 
     * @todo replace $_allFollowing param with $range
     * @deprecated replace with create/update/delete
     */
    public function createRecurException($recordData, $deleteInstance, $deleteAllFollowing, $checkBusyConflicts = FALSE)
    {
        $event = new Calendar_Model_Event(array(), TRUE);
        $event->setFromJsonInUsersTimezone($recordData);

        /** @noinspection PhpDeprecationInspection */
        $returnEvent = Calendar_Controller_Event::getInstance()->createRecurException($event, $deleteInstance, $deleteAllFollowing, $checkBusyConflicts);
        return $this->getEvent($returnEvent->getId());
    }
    
    /**
     * deletes existing events
     *
     * @param array $ids
     * @param string $range
     * @return string
     */
    public function deleteEvents($ids, $range = Calendar_Model_Event::RANGE_THIS)
    {
        return $this->_delete($ids, Calendar_Controller_Event::getInstance(), array($range));
    }
    
    /**
     * deletes existing resources
     *
     * @param array $ids
     * @return string
     */
    public function deleteResources($ids)
    {
        return $this->_delete($ids, Calendar_Controller_Resource::getInstance());
    }
    
    /**
     * deletes a recur series
     *
     * @param  array $recordData
     * @return array
     */
    public function deleteRecurSeries($recordData)
    {
        $event = new Calendar_Model_Event(array(), TRUE);
        $event->setFromJsonInUsersTimezone($recordData);
        
        Calendar_Controller_Event::getInstance()->deleteRecurSeries($event);
        return array('success' => true);
    }
    
    /**
     * Return a single event
     *
     * @param   string $id
     * @return  array record data
     */
    public function getEvent($id)
    {
        return $this->_get($id, Calendar_Controller_Event::getInstance());
    }
    
    /**
     * Returns registry data of the calendar.
     *
     * @return mixed array 'variable name' => 'data'
     * 
     * @todo move exception handling (no default calender found) to another place?
     */
    public function getRegistryData()
    {
        $defaultCalendarId = Tinebase_Core::getPreference('Calendar')->getValue(Calendar_Preference::DEFAULTCALENDAR);
        try {
            $defaultCalendar = Tinebase_Container::getInstance()->getContainerById($defaultCalendarId);
            $defaultCalendarArray = $defaultCalendar->toArray();
            $defaultCalendarArray['account_grants'] = Tinebase_Container::getInstance()->getGrantsOfAccount(Tinebase_Core::getUser(), $defaultCalendar)->toArray();
            if ($defaultCalendarArray['type'] != Tinebase_Model_Container::TYPE_SHARED) {
                $defaultCalendarArray['ownerContact'] = Addressbook_Controller_Contact::getInstance()->getContactByUserId($defaultCalendarArray['owner_id'])->toArray();
            }
        } catch (Exception $e) {
            // remove default cal pref
            Tinebase_Core::getPreference('Calendar')->deleteUserPref(Calendar_Preference::DEFAULTCALENDAR);
            $defaultCalendarArray = array();
        }

        $registryData = array(
            'defaultContainer'          => $defaultCalendarArray,
            'floorplansEnabled'         => count(Calendar_Config::getInstance()->{Calendar_Config::FLOORPLANS}) > 0,
        );
        $registryData = array_merge($registryData, $this->_getImportDefinitionRegistryData());
        
        return $registryData;
    }
    
    /**
     * get default addressbook
     * 
     * @return array
     */
    public function getDefaultCalendar() 
   {
       $defaultCalendar = Calendar_Controller_Event::getInstance()->getDefaultCalendar();

       $defaultCalendarArray = $defaultCalendar->toArray();
       $defaultCalendarArray['account_grants'] = Tinebase_Container::getInstance()->getGrantsOfAccount(Tinebase_Core::getUser(), $defaultCalendar)->toArray();

       return $defaultCalendarArray;
    }
    
    /**
     * import contacts
     * 
     * @param string $tempFileId to import
     * @param string $definitionId
     * @param array $importOptions
     * @param array $clientRecordData
     * @return array
     * @throws Tinebase_Exception_SystemGeneric
     */
    public function importEvents($tempFileId, $definitionId, $importOptions, $clientRecordData = array())
    {
        try {
            $result = $this->_import($tempFileId, $definitionId, $importOptions, $clientRecordData);
        } catch (Calendar_Exception_IcalParser $ceip) {
            throw new Tinebase_Exception_SystemGeneric('Import error: ' . $ceip->getMessage());
        }
        return $result;
    }

    /**
     * import events from a file location (e.g. an ics attachment of an email)
     *
     * @param array $fileLocation Tinebase_Model_FileLocation data
     * @param string $definitionId
     * @param array $importOptions
     * @param array $clientRecordData
     * @return array
     * @throws Tinebase_Exception_SystemGeneric
     */
    public function importEventsFromFileLocation(
        array $fileLocation,
        $definitionId,
        $importOptions,
        $clientRecordData = array()
    ) {
        // only file locations that check the read access of the current user
        // (Tinebase_Model_FileLocation_RecordAttachment does not check the grants of the record)
        $allowedModels = [
            Felamimail_Model_AttachmentCache_FileLocation::class,
            Filemanager_Model_FileLocation::class,
            Tinebase_Model_FileLocation_TempFile::class,
        ];
        if (! in_array($fileLocation[Tinebase_Model_FileLocation::FLD_MODEL_NAME] ?? null, $allowedModels, true)) {
            throw new Tinebase_Exception_AccessDenied('file location type not allowed for event import');
        }
        $modelName = $fileLocation[Tinebase_Model_FileLocation::FLD_MODEL_NAME];
        if (Felamimail_Model_AttachmentCache_FileLocation::class === $modelName) {
            $location = $fileLocation[Tinebase_Model_FileLocation::FLD_LOCATION] ?? [];
            $this->_checkAttachmentSourceAccess(
                (string)($location[Felamimail_Model_AttachmentCache_FileLocation::FLD_CACHE_ID] ?? '')
            );
        }

        /** @var Tinebase_Model_FileLocation $fileLocation */
        $fileLocation = $this->_jsonToRecord($fileLocation, Tinebase_Model_FileLocation::class);
        if (! $fileLocation->isFile() || ! $fileLocation->canReadData()) {
            throw new Tinebase_Exception_SystemGeneric('Import error: file location is no readable file');
        }

        $content = $fileLocation->getContent();

        // iMIP messages (invitations, replies, ...) should be handled by the iMIP flow (that notifies the organizer)
        $importOptions = (array)$importOptions;
        if (empty($importOptions['ignoreImipMethod']) && ($method = $this->_getImipMethod($content))) {
            throw new Calendar_Exception_ImportImipMethod($method);
        }
        unset($importOptions['ignoreImipMethod']);

        $path = Tinebase_TempFile::getTempPath();
        $tempFile = null;
        try {
            if (false === file_put_contents($path, $content)) {
                throw new Tinebase_Exception_Backend('could not write temp file');
            }
            $tempFile = Tinebase_TempFile::getInstance()->createTempFile(
                $path,
                $fileLocation->getName(),
                'text/calendar'
            );
            return $this->importEvents($tempFile->getId(), $definitionId, $importOptions, $clientRecordData);
        } finally {
            if ($tempFile) {
                Tinebase_TempFile::getInstance()->deleteTempFile($tempFile);
            } else {
                @unlink($path);
            }
        }
    }

    /**
     * returns the iMIP METHOD of an ical content (e.g. REQUEST) - PUBLISH is no iMIP scheduling method
     *
     * @param string $content
     * @return string|null
     */
    protected function _getImipMethod(string $content): ?string
    {
        if (! preg_match('/^METHOD:([^\r\n]+)/mi', $content, $matches)) {
            return null;
        }
        $method = strtoupper(trim($matches[1]));
        return '' === $method || 'PUBLISH' === $method ? null : $method;
    }

    /**
     * checks that the current user has access to the source record (email or eml file node) of an attachment
     *
     * NOTE: Felamimail_Controller_Message::get() does not check the account acl
     *
     * @param string $cacheId <source model>:<source id>:<part id>
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _checkAttachmentSourceAccess(string $cacheId): void
    {
        $parts = explode(':', $cacheId, 3);
        if (count($parts) !== 3 || '' === $parts[1]) {
            throw new Tinebase_Exception_AccessDenied('invalid attachment');
        }
        [$sourceModel, $sourceId] = $parts;

        switch ($sourceModel) {
            case Felamimail_Model_Message::class:
                $message = Felamimail_Controller_Message::getInstance()->get($sourceId);
                Felamimail_Controller_Account::getInstance()->checkAccess($message);
                break;
            case Filemanager_Model_Node::class:
                Filemanager_Controller_Node::getInstance()->get($sourceId);
                break;
            default:
                throw new Tinebase_Exception_AccessDenied('attachment source not allowed for event import');
        }
    }

    /**
     * creates a scheduled import
     * 
     * @param string $remoteUrl
     * @param string $interval
     * @param array $importOptions
     * @param string $schedulerName name of the scheduler task (Admin / Scheduler), generated if empty
     *                              NOTE: no "|null" - the SMD of the json api rejects that type
     * @return array
     */
    public function importRemoteEvents($remoteUrl, $interval, $importOptions, $schedulerName = null)
    {
        switch ($interval) {
            case 'hourly':
                $interval = Tinebase_Scheduler_Task::TASK_TYPE_HOURLY;
                break;
            case 'daily':
                $interval = Tinebase_Scheduler_Task::TASK_TYPE_DAILY;
                break;
            case 'weekly':
                $interval = Tinebase_Scheduler_Task::TASK_TYPE_WEEKLY;
                break;
            case 'once':
                $interval = null;
                break;
            default:
                throw new Tinebase_Exception_UnexpectedValue('interval "' . $interval . '" unknown');
        }

        // Determine which plugin should be used to import
        switch ($importOptions['sourceType']) {
            case 'remote_caldav':
                $plugin = Calendar_Import_CalDAV::class;
                break;
            default:
                $plugin = Calendar_Import_Ical::class;
        }

        unset($importOptions['cc_id']);
        if (null !== $interval) {
            if (isset($importOptions['username']) && isset($importOptions['password'])) {
                $cc = Tinebase_Auth_CredentialCache::getInstance();
                $adapter = explode('_', get_class($cc->getCacheAdapter()));
                $adapter = end($adapter);
                try {
                    $cc->setCacheAdapter('Shared');
                    $sharedCredentials = Tinebase_Auth_CredentialCache::getInstance()->cacheCredentials(
                        $importOptions['username'], $importOptions['password'], null, true /* save in DB */,
                        Tinebase_DateTime::now()->addYear(100));

                    $importOptions['cc_id'] = $sharedCredentials->getId();
                } finally {
                    $cc->setCacheAdapter($adapter);
                }

                Tinebase_Auth_CredentialCache::getInstance();
            }
            unset($importOptions['username']);
            unset($importOptions['password']);


            $schedulerName = mb_substr(trim((string)$schedulerName) ?: 'import remote events for '
                . Tinebase_Core::getUser()->accountDisplayName . ' from ' . $remoteUrl, 0, 255);

            try {
                $task = Admin_Controller_SchedulerTask::getInstance()->create(new Admin_Model_SchedulerTask([
                    Admin_Model_SchedulerTask::FLD_ACCOUNT_ID => Tinebase_Core::getUser()->getId(),
                    Admin_Model_SchedulerTask::FLD_NAME => $schedulerName,
                    Admin_Model_SchedulerTask::FLD_CONFIG_CLASS => Admin_Model_SchedulerTask_Import::class,
                    Admin_Model_SchedulerTask::FLD_CONFIG => [
                        Admin_Model_SchedulerTask_Import::FLD_PLUGIN_CLASS => $plugin,
                        Admin_Model_SchedulerTask_Import::FLD_OPTIONS => array_merge($importOptions, [
                            'url' => $remoteUrl,
                        ]),
                    ],
                    Admin_Model_SchedulerTask::FLD_CRON => $interval,
                    Admin_Model_SchedulerTask::FLD_APPLICATION_ID => Tinebase_Application::getInstance()
                        ->getApplicationByName(Calendar_Config::APP_NAME)->getId(),
                ]));
            } catch (Exception $e) {
                // the name of a scheduler task is unique
                if ($e instanceof Tinebase_Exception_Duplicate || Tinebase_Exception::isDbDuplicate($e)) {
                    throw new Tinebase_Exception_SystemGeneric(sprintf(
                        Tinebase_Translation::getTranslation(Calendar_Config::APP_NAME)->_(
                            'A scheduled import with the name "%s" already exists. Please choose another name.'
                        ),
                        $schedulerName
                    ));
                }
                throw $e;
            }

            return $this->_recordToJson($task);
        } else {
            $plugin = new $plugin(array_merge($importOptions, [
                'url' => $remoteUrl,
            ]));
            $plugin->import();
            return [];
        }
    }

    /**
     * Return a single resouece
     *
     * @param   string $id
     * @return  array record data
     */
    public function getResource($id)
    {
        return $this->_get($id, Calendar_Controller_Resource::getInstance());
    }

    /**
     * @param array $_event
     *   attendee to find free timeslot for
     *   dtstart, dtend -> to calculate duration
     *   rrule optional
     * @param array $_options
     *  'from'         datetime (optional, defaults event->dtstart) from where to start searching
     *  'until'        datetime (optional, defaults 2 years) until when to giveup searching
     *  'constraints'  array    (optional, defaults 8-20 'FREQ=WEEKLY;INTERVAL=1;BYDAY=MO,TU,WE,TH,FR') array of timespecs to limit the search with
     *     timespec:
     *       dtstart,
     *       dtend,
     *       rrule ... for example "work days" -> 'FREQ=WEEKLY;INTERVAL=1;BYDAY=MO,TU,WE,TH,FR'
     * @return array
     */
    public function searchFreeTime($_event, $_options)
    {
        $eventRecord = new Calendar_Model_Event(array(), TRUE);
        $eventRecord->setFromJsonInUsersTimezone($_event);

        if (isset($_options['from']) || isset($_options['until'])) {
            $tmpData = array();
            if (isset($_options['from'])) {
                $tmpData['dtstart'] = $_options['from'];
            }
            if (isset($_options['until'])) {
                $tmpData['dtend'] = $_options['until'];
            }
            $tmpEvent = new Calendar_Model_Event(array(), TRUE);
            $tmpEvent->setFromJsonInUsersTimezone($tmpData);
            if (isset($_options['from'])) {
                $_options['from'] = $tmpEvent->dtstart;
            }
            if (isset($_options['until'])) {
                $_options['until'] = $tmpEvent->dtend;
            }
        }

        $timeSearchStopped = null;
        try {
            $records = Calendar_Controller_Event::getInstance()->searchFreeTime($eventRecord, $_options);
        } catch (Calendar_Exception_AttendeeBusy $ceab) {
            $event = $this->_recordToJson($ceab->getEvent());
            $timeSearchStopped = $event['dtend'];
            $records = new Tinebase_Record_RecordSet('Calendar_Model_Event', array());
        }

        $records->attendee = array();
        $result = $this->_multipleRecordsToJson($records, null, null);

        return array(
            'results'           => $result,
            'totalcount'        => count($result),
            'filter'            => array(),
            'timeSearchStopped' => $timeSearchStopped,
        );
    }

    public static ?string $getExternalFreeBusyInfoTestData = null;

    /**
     * subnets not covered by FILTER_FLAG_NO_PRIV_RANGE / FILTER_FLAG_NO_RES_RANGE (in all php versions)
     */
    protected const NON_PUBLIC_SUBNETS = [
        '100.64.0.0/10',    // shared address space (carrier grade nat)
        '192.0.0.0/24',     // ietf protocol assignments
        '198.18.0.0/15',    // benchmarking
        '::ffff:0:0/96',    // ipv4 mapped
        '64:ff9b::/96',     // nat64
        '64:ff9b:1::/48',   // local nat64
    ];

    /**
     * fetches the data of an external free/busy url
     *
     * the url comes from the client: only public https hosts are allowed, so the server can't be used to reach
     * hosts of its internal network (SSRF). The connection goes to the checked ip only (no second dns lookup,
     * independent of how curl parses the url), redirects are checked the same way.
     *
     * @param string $url
     * @return string|false
     */
    protected function _fetchExternalFreeBusyData(string $url): string|false
    {
        $maxSize = 10 * 1024 * 1024;
        for ($redirects = 0; $redirects <= 3; ++$redirects) {
            $parts = parse_url($url);
            if (
                false === $parts || 'https' !== strtolower($parts['scheme'] ?? '') || empty($parts['host'])
                || isset($parts['user']) || (isset($parts['port']) && 443 !== (int)$parts['port'])
                || null === ($ip = $this->_getPublicIp(trim($parts['host'], '[]')))
            ) {
                return false;
            }

            $data = '';
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CONNECT_TO => ['::' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip) . ':443'],
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$data, $maxSize): int {
                    if (strlen($data) + strlen($chunk) > $maxSize) {
                        return 0; // abort
                    }
                    $data .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $success = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $location = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);

            if (false === $success) {
                return false;
            }
            if ($status >= 300 && $status < 400 && $location) {
                $url = $location;
                continue;
            }
            return $status >= 200 && $status < 300 ? $data : false;
        }
        return false;
    }

    /**
     * @param string $host
     * @return string|null the ip to connect to, null if the host doesn't resolve or one of its ips is not public
     */
    protected function _getPublicIp(string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $ips = gethostbynamel($host) ?: [];
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                $ips[] = $record['ipv6'];
            }
        }
        if (empty($ips)) {
            return null;
        }
        foreach ($ips as $ip) {
            if (
                !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
                || \Symfony\Component\HttpFoundation\IpUtils::checkIp($ip, self::NON_PUBLIC_SUBNETS)
            ) {
                return null;
            }
        }
        return $ips[0];
    }

    /**
     * @param array $freeBusyUrl
     * @return array of Calendar_Model_FreeBusy::toArray
     */
    public function getExternalFreeBusyInfo(array $freeBusyUrl): array
    {
        $url = $freeBusyUrl[Addressbook_Model_ExternalFreeBusyUrl::FLD_URL] ?? '';
        if (!str_starts_with(strtolower($url), 'https://')) {
            throw new Tinebase_Exception_SystemGeneric('free busy url "' . $url . '" does not start with a https:// scheme');
        }
        if (!($fbData = static::$getExternalFreeBusyInfoTestData)) {
            if (false === ($fbData = $this->_fetchExternalFreeBusyData($url))) {
                throw new Tinebase_Exception_SystemGeneric('could not fetch data from free busy url "' . $url . '"');
            }
        }

        try {
            $vcalendar = Tinebase_Convert_VCalendar_Abstract::getVObject($fbData);
        } catch (\Sabre\VObject\ParseException) {
            throw new Tinebase_Exception_SystemGeneric('could not parse data from free busy url "' . $url . '"');
        }

        $userTz = Tinebase_Core::getUserTimezone();
        $result = [];
        foreach ($vcalendar->select('VFREEBUSY') as $vfreebusy) {
            /** @var \Sabre\VObject\Property $organizer */
            if (null === ($organizer = $vfreebusy->ORGANIZER) || null === ($email = Calendar_Convert_Event_VCalendar2_Abstract::getEmailFromProperty($organizer))) {
                continue;
            }
            foreach ($vfreebusy->select('FREEBUSY') as $fb) {
                if (!in_array($type = str_replace('-', '_', $fb['FBTYPE']?->getValue() ?: Calendar_Model_FreeBusy::FREEBUSY_BUSY), [
                            Calendar_Model_FreeBusy::FREEBUSY_BUSY,
                            Calendar_Model_FreeBusy::FREEBUSY_BUSY_TENTATIVE,
                            Calendar_Model_FreeBusy::FREEBUSY_BUSY_UNAVAILABLE,
                            Calendar_Model_FreeBusy::FREEBUSY_FREE,
                        ])) {
                    continue;
                }
                foreach (explode(',', $fb->getValue()) as $interval) {
                    @[$start, $end] = explode('/', $interval);
                    if (null === $end) continue;
                    try {
                        $start = new Tinebase_DateTime($start);
                        if (str_starts_with($end, 'P')) {
                            /** @var Tinebase_DateTime $end */
                            $end = $start->getClone()->add(new DateInterval($end));
                        } else {
                            $end = new Tinebase_DateTime($end);
                        }
                    } catch (Exception) {
                        continue;
                    }
                    $result[] = /*(new Calendar_Model_FreeBusy(*/
                        [
                            'user_id' => $email,
                            'type' => $type,
                            'dtstart' => $start->setTimezone($userTz)->toString(),
                            'dtend' => $end->setTimezone($userTz)->toString(),
                        ]/*, true))->toArray()*/
                    ;
                }
            }
        }
        return $result;
    }

    /**
     * Search for events matching given arguments
     *
     * @param array $filter
     * @param array $paging
     * @param boolean $addFixedCalendars
     * @return array
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     */
    public function searchEvents($filter, $paging, $addFixedCalendars = true): array
    {
        $controller = Calendar_Controller_Event::getInstance();
        
        $decodedPagination = $this->_prepareParameter($paging);
        if (is_array($decodedPagination)) {
            unset($decodedPagination['group']);
        }
        $pagination = new Tinebase_Model_Pagination($decodedPagination);
        /** @var Calendar_Model_EventFilter $filter */
        $filter = $this->_decodeFilter($filter, Calendar_Model_EventFilter::class);
        $clientFilter = $filter;

        if ($addFixedCalendars) {
            // find out if fixed calendars should be used
            $fixedCalendarIds = Calendar_Controller_Event::getInstance()->getFixedCalendarIds();
            $useFixedCalendars = is_array($fixedCalendarIds) && !empty($fixedCalendarIds);
        } else {
            $fixedCalendarIds = [];
            $useFixedCalendars = false;
        }
        
        $periodFilter = $filter->getFilter('period');
        
        // add period filter per default to prevent endless search
        if (! $periodFilter) {
            $periodFilter = $this->_getDefaultPeriodFilter();
            // periodFilter will be added to fixed filter when using fixed calendars
            if (! $useFixedCalendars) {
                $filter->addFilter($periodFilter);
            }
        }

        // add fixed calendar on demand
        if ($useFixedCalendars) {
            $fixed = new Calendar_Model_EventFilter(array(), 'AND');
            $fixed->addFilter(new Tinebase_Model_Filter_Text(
                'container_id',
                'in',
                $fixedCalendarIds)
            );
            
            $fixed->addFilter($periodFilter);
            
            $og = new Calendar_Model_EventFilter(array(), 'OR');
            $og->addFilterGroup($fixed);
            $og->addFilterGroup($clientFilter);
            
            $filter = new Calendar_Model_EventFilter(array(), 'AND');
            $filter->addFilterGroup($og);
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(
                __METHOD__ . '::' . __LINE__ . ' events filter: ' . print_r($filter->toArray(), true));
        }

        // NOTE: weekday filters don't restrict the sql search, they are evaluated for the computed events (recurrences)
        $weekdayFilters = $filter->getFilter('weekday', true, true);
        // NOTE: the search adds the acl filters to the filter
        $unsearchedFilter = count($weekdayFilters) > 0 ? clone $filter : null;

        $records = $controller->search($filter, $pagination);

        $result = $this->_multipleRecordsToJson($records, $clientFilter, $pagination);

        if ($unsearchedFilter) {
            $result = $this->_removeEventsNotMatchingWeekdayFilters($result, $unsearchedFilter);
        }

        return array(
            'results'       => $result,
            'totalcount'    => count($result),
            'filter'        => $clientFilter->toArray(TRUE),
        );
    }

    /**
     * removes the events (and computed recurrences) not matching the weekday filters
     *
     * the events got searched without restriction by the weekday filters. For each combination of start / end weekday
     * the events are searched again (ids only) with the weekday filters set to their result for this combination, so
     * the weekday filters work in all filter groups (e.g. in alternative filters, OR) like the other filters
     *
     * @param array<int, array<string, mixed>> $events json data, dtstart / dtend in timezone of the user
     * @param Calendar_Model_EventFilter $filter with weekday filters, not used for a search yet
     * @return array<int, array<string, mixed>>
     */
    protected function _removeEventsNotMatchingWeekdayFilters(array $events, Calendar_Model_EventFilter $filter): array
    {
        $matchingIdsByWeekdays = [];
        $result = [];
        foreach ($events as $eventData) {
            $dtstart = new Tinebase_DateTime($eventData['dtstart']);
            $dtend = new Tinebase_DateTime($eventData['dtend']);
            $weekdays = $dtstart->format('w') . '-' . $dtend->format('w');

            if (! array_key_exists($weekdays, $matchingIdsByWeekdays)) {
                $matchingIdsByWeekdays[$weekdays] = $this->_getIdsMatchingWeekdayFilters($filter, $dtstart, $dtend);
            }
            $matchingIds = $matchingIdsByWeekdays[$weekdays];

            // computed recurrences match if their base event matches
            $id = str_starts_with((string) $eventData['id'], 'fakeid') ? $eventData['base_event_id'] : $eventData['id'];
            if (true === $matchingIds || isset($matchingIds[$id])) {
                $result[] = $eventData;
            }
        }

        return $result;
    }

    /**
     * returns the ids of the events matching the filter if they start / end on the weekdays of given dates
     *
     * @param Calendar_Model_EventFilter $filter with weekday filters, not used for a search yet
     * @param Tinebase_DateTime $dtstart in timezone of the user
     * @param Tinebase_DateTime $dtend in timezone of the user
     * @return true|array<string, true> true: all weekday filters match - all events of the unrestricted search match
     */
    protected function _getIdsMatchingWeekdayFilters(
        Calendar_Model_EventFilter $filter,
        Tinebase_DateTime $dtstart,
        Tinebase_DateTime $dtend
    ): bool|array {
        $filter = clone $filter;
        $allMatching = true;
        /** @var Calendar_Model_WeekdayFilter $weekdayFilter */
        foreach ($filter->getFilter('weekday', true, true) as $weekdayFilter) {
            $isMatching = $weekdayFilter->isMatching($dtstart, $dtend);
            $weekdayFilter->setIsMatching($isMatching);
            $allMatching = $allMatching && $isMatching;
        }
        if ($allMatching) {
            return true;
        }

        $ids = Calendar_Controller_Event::getInstance()->search($filter, null, false, true);
        return array_fill_keys($ids, true);
    }

    /**
     * get default period filter
     *
     * @return Calendar_Model_PeriodFilter
     */
    protected function _getDefaultPeriodFilter()
    {
        $now = Tinebase_DateTime::now()->setTimezone(Tinebase_Core::getUserTimezone())->setTime(0,0,0);
        
        $from = $now->getClone()->subMonth(Calendar_Config::getInstance()->get(Calendar_Config::MAX_JSON_DEFAULT_FILTER_PERIOD_FROM, 0));
        $until = $now->getClone()->addMonth(Calendar_Config::getInstance()->get(Calendar_Config::MAX_JSON_DEFAULT_FILTER_PERIOD_UNTIL, 1));
        $periodFilter = new Calendar_Model_PeriodFilter([
            'field' => 'period',
            'operator' => 'within',
            'value' => array("from" => $from, "until" => $until),
            'options' => ['timezone' => Tinebase_Core::getUserTimezone()]
        ]);
        
        return $periodFilter;
    }
    
    /**
     * Search for resources matching given arguments
     *
     * @param  array $filter
     * @param  array $paging
     * @return array
     */
    public function searchResources($filter, $paging)
    {
        return $this->_search($filter, $paging, Calendar_Controller_Resource::getInstance(),
            Calendar_Model_ResourceFilter::class, true);
    }

    /**
     * returns Felamimail_Model_Message if options['composeEmail'] = true, otherwise bool
     *
     * @param string|array $currentEvent
     * @param array $counterEvent
     * @param array $options
     * @return bool|array
     */
    public function counterEvent(string|array $currentEvent, array $counterEvent, array $options = []): bool|array
    {
        $backendOptions = [
            'composeEmail' => ($options['composeEmail'] ?? false),
        ];
        $result = Calendar_Controller_Event::getInstance()->counterEvent(
            Calendar_Controller_Event::getInstance()->get(is_array($currentEvent) ? $currentEvent['id'] ?? '' : $currentEvent),
            $this->_jsonToRecord($counterEvent, Calendar_Model_Event::class),
            $backendOptions
        );

        if (!is_bool($result)) {
            $result = $this->_recordToJson($result);
            $result['attachments'][0] = $result['attachments'][0]->getContent();
        }

        return $result;
    }

    /**
     * creates/updates an event / recur
     *
     * WARNING: the Calendar_Controller_Event::create method is not conform to the regular interface!
     *          The parent's _save method doesn't work here!
     *
     * @param   array   $recordData
     * @param   bool    $checkBusyConflicts
     * @return  array   created/updated event
     */
    public function saveEvent($recordData, $checkBusyConflicts = FALSE)
    {
        $record = new Calendar_Model_Event([], true);
        $record->setFromJsonInUsersTimezone($recordData);

        // if there are dependent records, set the timezone of them and add them to a recordSet
        $this->_dependentRecordsFromJson($record);

        $controller = Calendar_Controller_Event::getInstance();
        $method = empty($record->id) || empty($controller->has([$record->id], true)) ? 'create' : 'update';
        $savedRecord = $controller->{$method}($record, $checkBusyConflicts, false);

        return $this->_recordToJson($savedRecord);
    }

    /**
     * creates/updates a Resource
     *
     * @param   array   $recordData
     * @return  array   created/updated Resource
     * @throws Calendar_Exception_ResourceAdminGrant
     */
    public function saveResource($recordData)
    {
        if(array_key_exists ('max_number_of_people', $recordData) && $recordData['max_number_of_people'] == '') {
           $recordData['max_number_of_people'] = null;
        }

        $check = false;
        if ($recordData['grants']) {

            foreach ($recordData['grants'] as $grant) {
                try {
                    if (isset($grant['resourceAdminGrant']) && $grant['resourceAdminGrant'] == true) {
                        $check = true;
                        break;
                    }
                } catch (Exception $e) {
                }
            }
            if (!$check) {
                throw new Calendar_Exception_ResourceAdminGrant();
            }

        }

        return $this->_save($recordData, Calendar_Controller_Resource::getInstance(), 'Resource');
    }
    
    /**
     * sets attendee status for an attender on the given event
     * 
     * NOTE: for recur events we implicitly create an exceptions on demand
     *
     * @param  array         $eventData
     * @param  array         $attenderData
     * @param  string        $authKey
     * @return array         complete event
     */
    public function setAttenderStatus($eventData, $attenderData, $authKey)
    {
        $event    = new Calendar_Model_Event($eventData);
        $attender = new Calendar_Model_Attender($attenderData);
        
        Calendar_Controller_Event::getInstance()->attenderStatusUpdate($event, $attender, $authKey);
        
        return $this->getEvent($event->getId());
    }
    
    /**
     * updated a recur series
     *
     * @param  array $recordData
     * @param  bool  $checkBusyConflicts
     * @noparamyet  JSONstring $returnPeriod NOT IMPLEMENTED YET
     * @return array 
     */
    public function updateRecurSeries($recordData, $checkBusyConflicts = FALSE /*, $returnPeriod*/)
    {
        $recurInstance = new Calendar_Model_Event(array(), TRUE);
        $recurInstance->setFromJsonInUsersTimezone($recordData);
        
        //if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(print_r($recurInstance->toArray(), true));
        
        $baseEvent = Calendar_Controller_Event::getInstance()->updateRecurSeries($recurInstance, $checkBusyConflicts);
        
        return $this->getEvent($baseEvent->getId());
    }

    protected function iMIPPrepare(Calendar_Model_iMIP $iMIP, null|string|Calendar_Model_Attender $status): array
    {
        $iMIPFrontend = new Calendar_Frontend_iMIP();

        $iMIP->preconditionsChecked = FALSE;
        $iMIPFrontend->prepareComponent($iMIP, status: $status);
        $iMIP->setTimezone(Tinebase_Core::getUserTimezone());
        return $iMIP->toArray();
    }

    /**
     * process an iMIP (RFC 6047) Message
     *
     * @param array  $iMIP
     * @param mixed $status
     * @return array prepared iMIP part
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     */
    public function iMIPProcess(array $iMIP, null|string|array $status = null): array
    {
        $iMIPMessage = new Calendar_Model_iMIP($iMIP);
        $iMIPFrontend = new Calendar_Frontend_iMIP();

        if (is_array($status)) {
            $status = new Calendar_Model_Attender($status, true);
        }
        try {
            $iMIPFrontend->process($iMIPMessage, $status);
        } catch (Felamimail_Exception_IMAPMessageNotFound $feimmnf) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(
                    __METHOD__ . '::' . __LINE__ . ' ' . print_r($iMIPMessage->toArray(), true));
            }
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                Tinebase_Core::getLogger()->notice(
                    __METHOD__ . '::' . __LINE__ . ' ' . $feimmnf->getMessage());
            }
            throw new Tinebase_Exception_NotFound('Could not find message on IMAP server.');
        } catch (Calendar_Exception_iMIP $cei) {
            if (Tinebase_Core::isLogLevel(Zend_Log::ERR)) {
                Tinebase_Core::getLogger()->err(
                    __METHOD__ . '::' . __LINE__ . ' ' . $cei->getMessage());
            }
            $translate = Tinebase_Translation::getTranslation(Calendar_Config::APP_NAME);
            throw new Tinebase_Exception_SystemGeneric($translate->_('Could not process iMIP-Event'));
        }

        return $this->iMIPPrepare($iMIPMessage, $status);
    }

    /**
     * @param array $attendee
     * @return array
     */
    public function resolveGroupMembers($attendee)
    {
        $attendee = new Tinebase_Record_RecordSet('Calendar_Model_Attender', $attendee, true);
        Calendar_Model_Attender::resolveGroupMembers($attendee);
        Calendar_Model_Attender::resolveAttendee($attendee,false);

        return $attendee->toArray();
    }

    /**
     * @param array $attendee
     * @param array $events single event or set of events
     * @param array $ignoreUIDs
     * @return array single fbInfo or array of eventid => fbinfo
     */
    public function getFreeBusyInfo($attendee, $events = [], $ignoreUIDs = array())
    {
        $events = array_filter($events);

        $fbInfo = [];
        try {
            $attendee = new Tinebase_Record_RecordSet('Calendar_Model_Attender', $attendee);
        } catch (Tinebase_Exception_Record_Validation $terv) {
            Tinebase_Exception::log($terv, additionalData: print_r($attendee, true));
            return $fbInfo;
        }

        $calendarController = Calendar_Controller_Event::getInstance();
        $periods = [];
        $aggregatedPeriods = [];

        foreach ($events as $event) {
            if (!is_array($event)) {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                    Tinebase_Core::getLogger()->notice(
                        __METHOD__ . '::' . __LINE__
                        . ' Skipping invalid event data: ' . print_r($event, true));
                }
                continue;
            }

            $eventRecord = new Calendar_Model_Event([], true);
            $eventRecord->setFromJsonInUsersTimezone($event);

            if ($eventRecord->dtstart === null || (empty($eventRecord->getId()) &&
                    (string)$eventRecord->getId() !== '0')) {
                continue;
            }

            if (empty($eventRecord->uid)) {
                $eventRecord->uid = Tinebase_Record_Abstract::generateUID();
            }

            $eventPeriods = $calendarController->getBlockingPeriods($eventRecord, [
                'from'  => $eventRecord->dtstart,
                'until' => $eventRecord->dtstart->getClone()->addMonth(2)
            ], true);
            usort($eventPeriods, function ($a, $b) {
                return $a['from']->compare($b['from']);
            });
            $fbInfo[$eventRecord->getId()] = [];
            $periods[$eventRecord->getId()] = $eventPeriods;
            $aggregatedPeriods = array_merge($aggregatedPeriods, $eventPeriods);
        }

        if (count($aggregatedPeriods = $this->_reduceAggregatePeriods($aggregatedPeriods)) === 0) {
            return $fbInfo;
        }

        $allFb = $calendarController->getFreeBusyInfo($this->_createPeriodFilter($aggregatedPeriods), $attendee,
            $ignoreUIDs);
        if ($allFb->count() === 0) {
            return $fbInfo;
        }
        $allFb->sort(function (Calendar_Model_FreeBusy $a, Calendar_Model_FreeBusy $b) {
            return $a->dtstart->compare($b->dtstart);
        });
        $userTimeZone = Tinebase_Core::getUserTimezone();
        $allFb->setTimezone($userTimeZone);

        foreach ($periods as $eventId => $eventPeriods) {
            $seekTo = 0;
            foreach ($eventPeriods as $period) {
                if (! isset($period['from']) || ! isset($period['until'])
                    || ! $period['from'] || ! $period['until'])
                {
                    if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                        Tinebase_Core::getLogger()->notice(
                            __METHOD__ . '::' . __LINE__ . ' Invalid event period: ' . print_r($period, true));
                    }
                    break;
                }
                $period['from']->setTimezone($userTimeZone);
                $period['until']->setTimezone($userTimeZone);
                if ($period['from']->compare($allFb->getLastRecord()->dtend) !== -1) {
                    break;
                }
                /** @var ArrayIterator $iterator */
                $iterator = $allFb->getIterator();
                $iterator->seek($seekTo);
                $i = $seekTo;
                $lastDtStart = null;
                while ($iterator->valid()) {
                    /** @var Calendar_Model_FreeBusy $fb */
                    $fb = $iterator->current();
                    if ($period['from']->compare($fb->dtend) === -1) {
                        if ($period['until']->compare($fb->dtstart) === 1) {
                            // cache toArray result?
                            $fbInfo[$eventId][] = $fb->toArray();
                        } else {
                            continue 2;
                        }
                        ++$i;
                    } elseif ($lastDtStart === null) {
                        $lastDtStart = $fb->dtstart;
                    } elseif ($lastDtStart->compare($fb->dtstart) !== 0) {
                        break;
                    }
                    $iterator->next();
                }
                $seekTo = $i;
                if ($seekTo >= $allFb->count()) {
                    break;
                }
            }
        }

        return $fbInfo;
    }

    /**
     * @param array $periods
     * @return Calendar_Model_EventFilter
     */
    protected function _createPeriodFilter(array $periods)
    {
        $periodFilters = [];
        foreach ($periods as $period) {
            if (! $period['from']) {
                $period['from'] = Tinebase_DateTime::now();
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(
                    __METHOD__ . '::' . __LINE__ . ' Sanitizing "from" to ' . $period['from']->toString());
            }
            if (! $period['until']) {
                $period['until'] = Tinebase_DateTime::now()->addMonth(Calendar_Config::getInstance()->get(
                    Calendar_Config::MAX_JSON_DEFAULT_FILTER_PERIOD_UNTIL, 1));
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(
                    __METHOD__ . '::' . __LINE__ . ' Sanitizing "until" to ' . $period['until']->toString());
            }
            $periodFilters[] = [
                'field' => 'period',
                'operator' => 'within',
                'value' => $period,
            ];
        }
        return new Calendar_Model_EventFilter($periodFilters, Tinebase_Model_Filter_FilterGroup::CONDITION_OR);
    }

    /**
     * @param array $periods
     * @return array
     */
    protected function _reduceAggregatePeriods(array $periods)
    {
        if (count($periods) === 0) {
            return [];
        }
        usort($periods, function ($a, $b) {
            return $a['from']->compare($b['from']);
        });

        reset($periods);
        $result = [current($periods)];
        $i = 0;
        foreach ($periods as $period) {
            if ($result[$i]['until'] && $result[$i]['until']->compare($period['from']) !== -1) {
                if ($result[$i]['until']->compare($period['until']) === -1) {
                    $result[$i]['until'] = $period['until'];
                }
            } else {
                $result[++$i] = $period;
            }
        }

        return $result;
    }

    /**
     * @param array $filter
     * @param array $paging
     * @param array $events
     * @param array $ignoreUIDs
     * @return array
     */
    public function searchAttenders($filter = [], $paging = [], $events = [], $ignoreUIDs = [])
    {
        // Might contain an empty value, array filter should clean it up
        $events = array_filter($events);

        $filters = array();
        foreach($filter as $f) {
            switch($f['field']) {
                case 'query':
                    $filters['query'] = $f;
                    break;
                default:
                    $filters[$f['field']] = $f['value'];
                    break;
            }
        }
        if (!isset($filters['query'])) {
            $filters['query'] = array('field' => 'query', 'operator' => 'contains', 'value' => '');
        }

        $result = array();
        $addressBookFE = new Addressbook_Frontend_Json();
        $searchAttendersConfig = Calendar_Config::getInstance()->{Calendar_Config::SEARCH_ATTENDERS_FILTER};

        if (!isset($filters['type']) || in_array(Calendar_Model_Attender::USERTYPE_USER, $filters['type'])) {
            $contactFilter = array(array('condition' => 'OR', 'filters' => array(
                $filters['query'],
                array('field' => 'path', 'operator' => 'contains', 'value' => $filters['query']['value'])
            )));
            if (isset($filters['userFilter'])) {
                $contactFilter[] = $filters['userFilter'];
            }
            if (!empty($searchAttendersConfig->{Calendar_Config::SEARCH_ATTENDERS_FILTER_USER})) {
                $contactFilter = [['condition' => 'AND', 'filters' => [
                    ['condition' => 'AND', 'filters' => $contactFilter],
                    $searchAttendersConfig->{Calendar_Config::SEARCH_ATTENDERS_FILTER_USER}
                ]]];
            }
            $contactPaging = $paging;
            $contactPaging['sort'] = array('type', 'n_fileas');
            $contactPaging['dir'] = array('DESC', 'ASC');
            $result[Calendar_Model_Attender::USERTYPE_USER] = $addressBookFE->searchContacts($contactFilter, $contactPaging);
        }

        if (!isset($filters['type']) || in_array(Calendar_Model_Attender::USERTYPE_GROUP, $filters['type'])) {
            $groupFilter = array(array('condition' => 'OR', 'filters' => array(
                $filters['query'],
                array('field' => 'path', 'operator' => 'contains', 'value' => $filters['query']['value'])
            )));
            if (isset($filters['groupFilter'])) {
                $groupFilter[] = $filters['groupFilter'];
            }
            $groupFilter[] = array('field' => 'type', 'operator' => 'equals', 'value' => Addressbook_Model_List::LISTTYPE_GROUP);
            if (!empty($searchAttendersConfig->{Calendar_Config::SEARCH_ATTENDERS_FILTER_GROUP})) {
                $groupFilter = [['condition' => 'AND', 'filters' => [
                    ['condition' => 'AND', 'filters' => $groupFilter],
                    $searchAttendersConfig->{Calendar_Config::SEARCH_ATTENDERS_FILTER_GROUP}
                ]]];
            }
            $groupPaging = $paging;
            $groupPaging['sort'] = 'name';
            $result[Calendar_Model_Attender::USERTYPE_GROUP] = $addressBookFE->searchLists($groupFilter, $groupPaging);
        }

        if (!isset($filters['type']) || in_array(Calendar_Model_Attender::USERTYPE_RESOURCE, $filters['type'])) {
            $resourceFilter = array($filters['query']);
            //decide whether only RESOURCE_INVITE or (RESOURCE_INVITE | RESOURCE_READ) & EVENTS_FREEBUSY
            $extendedGrants = false;
            if (isset($filters['resourceFilter'])) {
                foreach ($filters['resourceFilter'] as $key => $filter) {
                    if (isset($filter['field']) && 'requireFreeBusyGrant' === $filter['field'] && $filter['value']) {
                        unset($filters['resourceFilter'][$key]);
                        $extendedGrants = true;
                    }
                }
                if (!empty($filters['resourceFilter'])) {
                    $resourceFilter[] = $filters['resourceFilter'];
                }
            }
            if (!empty($searchAttendersConfig->{Calendar_Config::SEARCH_ATTENDERS_FILTER_RESOURCE})) {
                $resourceFilter = [['condition' => 'AND', 'filters' => [
                    ['condition' => 'AND', 'filters' => $resourceFilter],
                    $searchAttendersConfig->{Calendar_Config::SEARCH_ATTENDERS_FILTER_RESOURCE}
                ]]];
            }
            $resourcePaging = $paging;
            $resourcePaging['sort'] = 'name';

            $controller = Calendar_Controller_Resource::getInstance();
            try {

                if ($extendedGrants) {
                    $controller->setRequiredFilterACLget([
                        '(' . Calendar_Model_ResourceGrants::RESOURCE_INVITE,
                        '|' . Calendar_Model_ResourceGrants::RESOURCE_READ . ')',
                        '&' . Calendar_Model_ResourceGrants::EVENTS_FREEBUSY,
                    ]);
                } else {
                    $controller->setRequiredFilterACLget([Calendar_Model_ResourceGrants::RESOURCE_INVITE]);
                }
                $result[Calendar_Model_Attender::USERTYPE_RESOURCE] = $this->searchResources($resourceFilter,
                    $resourcePaging);
            } finally {
                Calendar_Controller_Resource::destroyInstance();
            }
        }

        if (empty($events)) {
            $result['freeBusyInfo'] = array();
        } else {
            $attendee = array();
            foreach ($result as $type => $res) {
                foreach ($res['results'] as $r) {
                    if ($type === Calendar_Model_Attender::USERTYPE_GROUP) {
                        if (empty($r['group_id'])) {
                            continue;
                        }
                        $attendee[] = array(
                            'user_id' => $r['group_id'],
                            'user_type' => $type
                        );
                    } else {
                        $attendee[] = array(
                            'user_id' => $r['id'],
                            'user_type' => $type
                        );
                    }
                }
            }

            if (empty($attendee)) {
                $result['freeBusyInfo'] = array();
            } else {
                $result['freeBusyInfo'] = $this->getFreeBusyInfo($attendee, $events, $ignoreUIDs);
            }
        }

        return $result;
    }

    /**
     * get alternative events for poll identified by its id
     *
     * NOTE: the event itself is a alternative events as well.
     *
     * @param string $pollId
     * @return array array results -> array of events
     */
    public function getPollEvents($pollId)
    {
        $alternativeEvents = Calendar_Controller_Poll::getInstance()->getPollEvents($pollId);

        return [
            'results' => $this->_multipleRecordsToJson($alternativeEvents),
            'totalcount' => count($alternativeEvents),
        ];
    }
    
    public function getEventExceptions($eventId)
    {
        $event = Calendar_Controller_Event::getInstance()->get($eventId);
        $alternativeEvents = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);

        return [
            'results' => $this->_multipleRecordsToJson($alternativeEvents),
            'totalcount' => count($alternativeEvents),
        ];
    }

    /**
     * set the definite event by deleting all other alternative events and close poll
     *
     * @param array $event
     * @return array updated event
     */
    public function setDefinitePollEvent($event)
    {
        $eventRecord = new Calendar_Model_Event(array(), TRUE);
        $eventRecord->setFromJsonInUsersTimezone($event);

        Calendar_Controller_Poll::getInstance()->setDefiniteEvent($eventRecord);

        return $this->getEvent($event['id']);
    }
}
