<?php

declare(strict_types=1);

/**
 * Event controller
 *
 * @package     EventManager
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de> Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2020-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

use Firebase\JWT\JWT;

/**
 * Event controller
 *
 * @package     EventManager
 * @subpackage  Controller
 */
class EventManager_Controller_Event extends Tinebase_Controller_Record_Abstract implements
    Forms_Controller_FileOwnerInterface
{
    /** @use Tinebase_Controller_SingletonTrait<EventManager_Controller_Event> */
    use Tinebase_Controller_SingletonTrait;

    protected static array $updateStatisticsCache = [];

    /** @var array<string, string> event id => folder name, captured before deletion */
    protected array $_eventNamesBeforeDelete = [];

    /**
     * @var array<string, string> event id => name of its folder while the event is renamed: the folder is renamed
     *  after the dependent records (e.g. the form with its files) are saved
     */
    protected array $_folderNamesBeforeRename = [];

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = EventManager_Config::APP_NAME;
        $this->_modelName = EventManager_Model_Event::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => EventManager_Model_Event::class,
            Tinebase_Backend_Sql::TABLE_NAME    => EventManager_Model_Event::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true
        ]);

        $this->_purgeRecords = false;
        $this->_doContainerACLChecks = false;
    }

    /**
     * inspect creation of one record (before create)
     *
     * @param   Tinebase_Record_Interface $_record
     * @return  void
     */
    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        parent::_inspectBeforeCreate($_record);
        $this->_assertUniqueEventName($_record);
        $this->_filterContactFieldsConfig($_record);
        if ($_record->{EventManager_Model_Event::FLD_TOTAL_PLACES}) {
            $_record->{EventManager_Model_Event::FLD_AVAILABLE_PLACES} =
                $_record->{EventManager_Model_Event::FLD_TOTAL_PLACES};
        }
    }

    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);
        // the booked places are counted by the server (updateStatistics()), never taken from the client: its copy of
        // the event may be older (the counters are written without the modlog that concurrent updates merge)
        $booked = $_oldRecord->{EventManager_Model_Event::FLD_BOOKED_PLACES};
        $_record->{EventManager_Model_Event::FLD_BOOKED_PLACES} = $booked;
        $total = $_record->{EventManager_Model_Event::FLD_TOTAL_PLACES};
        $_record->{EventManager_Model_Event::FLD_AVAILABLE_PLACES} = null === $total || '' === $total
            ? $_oldRecord->{EventManager_Model_Event::FLD_AVAILABLE_PLACES}
            : intval($total) - intval($booked);
        if ($this->getEventName($_record) !== $this->getEventName($_oldRecord)) {
            $this->_assertUniqueEventName($_record);
            $this->_folderNamesBeforeRename[$_record->getId()] = $this->getEventName($_oldRecord);
        }
        $this->_filterContactFieldsConfig($_record);
    }

    /**
     * the files to acknowledge of the form are stored in the folder "Form" of the event
     */
    public function getFormsFileFolder(
        Forms_Model_Form|Forms_Model_FormResponse $record,
        Forms_Model_FormItem $item
    ): string {
        return Tinebase_FileSystem::getInstance()->getApplicationBasePath('Filemanager') . '/folders/'
            . EventManager_Controller::ensureEventSubFolder(
                $record->{Forms_Model_Form::FLD_OWNER_ID},
                self::getFormFolderPath()
            );
    }

    public function isFormsFileAllowed(Tinebase_Model_TempFile $tempFile, Forms_Model_FormItem $item): bool
    {
        return EventManager_Controller::checkFileType($tempFile);
    }

    /**
     * sub folder of the event folder for the files of the form
     */
    public static function getFormFolderPath(): array
    {
        $translation = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        return ['/' . $translation->_('Form')];
    }

    /**
     * the copy (e.g. "create event from template") gets a copy of the form: new ids, rules pointing to the copied
     * questions, no booked places. Not saved yet - the files to acknowledge are copied when the event is saved.
     */
    public function copy(string $id, bool $persist): Tinebase_Record_Interface
    {
        $record = parent::copy($id, false);
        // the form is copied with the event (Forms_Model_Form::prepareForCopy())
        $form = $record->{EventManager_Model_Event::FLD_FORM};
        if ($form instanceof Forms_Model_Form) {
            $form->{Forms_Model_Form::FLD_OWNER_ID} = null;
            Forms_Controller_Form::getInstance()->trustFilesOfCopy($form);
        }

        if ($persist) {
            $record = $this->create($record);
        }
        return $record;
    }

    /**
     * the form of the event with its questions, choices and texts (null: the event has no form)
     */
    public function getForm(string $eventId): ?Forms_Model_Form
    {
        $form = Forms_Controller_Form::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Form::class, [
                ['field' => Forms_Model_Form::FLD_OWNER_MODEL, 'operator' => 'equals',
                    'value' => EventManager_Model_Event::class],
                ['field' => Forms_Model_Form::FLD_OWNER_ID, 'operator' => 'equals', 'value' => $eventId],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
        )->getFirstRecord();

        return $form ? Forms_Controller_Form::getInstance()->getExpandedForm($form->getId()) : null;
    }

    /**
     * booked / available places of the event; the registration (if given) goes to the waiting list when the event is
     * full or the registration deadline is over
     *
     * The registrations are counted, not loaded, and only the counters of the event are written (with modlog): the
     * event with its registrations and their answers would be loaded several times per registration otherwise.
     */
    public function updateStatistics(string $event_id, ?string $registration_id = null, bool $is_update = false): void
    {
        try {
            $cacheKey = $event_id . '|' . ($registration_id ?? '');
            if (static::$updateStatisticsCache[$cacheKey] ?? false) {
                return;
            }
            static::$updateStatisticsCache[$cacheKey] = true;

            $tm = Tinebase_TransactionManager::getInstance();
            $tm->registerAfterCommitCallback(fn() => $this->clearUpdateStatisticsCache());
            // rolled back (e.g. a database conflict, the request runs again): the next try updates the statistics
            $tm->registerOnRollbackCallback(fn() => $this->clearUpdateStatisticsCache());

            /** @var EventManager_Model_Event $event */
            $event = $this->get($event_id, null, false);
            $registrationController = EventManager_Controller_Registration::getInstance();
            $bookedPlaces = $registrationController->searchCount(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                    ['field' => EventManager_Model_Registration::FLD_EVENT_ID, 'operator' => 'equals',
                        'value' => $event_id],
                    // deregistered and awaiting the parent consent: no place (yet)
                    ['field' => EventManager_Model_Registration::FLD_STATUS, 'operator' => 'notin', 'value' => [
                        '3',
                        EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT,
                    ]],
                ])
            );
            $availablePlaces = intval($event->{EventManager_Model_Event::FLD_TOTAL_PLACES}) - $bookedPlaces;
            $today = Tinebase_DateTime::today();
            $unlimited = (bool) $event->{EventManager_Model_Event::FLD_UNLIMITED_PLACES};
            $deadline = $event->{EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL};

            $isFull = !$unlimited && $availablePlaces < 0;
            $isPastDeadline = $deadline && $deadline < $today;

            if ($registration_id && ($isFull || $isPastDeadline)) {
                $this->_moveToWaitingList($event_id, $registration_id, $isFull, $is_update);
            }

            if (
                (int) $event->{EventManager_Model_Event::FLD_BOOKED_PLACES} !== $bookedPlaces
                || (int) $event->{EventManager_Model_Event::FLD_AVAILABLE_PLACES} !== $availablePlaces
            ) {
                // only the counters are written, with seq / modlog / history (update() would load the event with all
                // registrations and their answers three times)
                $counters = [
                    EventManager_Model_Event::FLD_BOOKED_PLACES     => $bookedPlaces,
                    EventManager_Model_Event::FLD_AVAILABLE_PLACES  => $availablePlaces,
                ];
                $transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());
                try {
                    $this->_backend->updateMultiple([$event_id], $counters);
                    $this->concurrencyManagementAndModlogMultiple([$event_id], array_intersect_key(
                        $event->toArray(),
                        $counters
                    ), $counters);
                    Tinebase_TransactionManager::getInstance()->commitTransaction($transactionId);
                } catch (Throwable $t) {
                    Tinebase_TransactionManager::getInstance()->rollBack();
                    throw $t;
                }
            }
        } catch (Tinebase_Exception_NotFound $e) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . 'Record should not be found when deleted: ' . $e->getMessage());
            }
        }
    }

    /**
     * the registration goes to the waiting list (unless it is deregistered, on it already or awaiting the parent
     * consent)
     */
    protected function _moveToWaitingList(
        string $eventId,
        string $registrationId,
        bool $isFull,
        bool $isUpdate
    ): void {
        $registrationController = EventManager_Controller_Registration::getInstance();
        try {
            $registration = $registrationController->get($registrationId);
        } catch (Tinebase_Exception_NotFound) {
            return;
        }
        $status = $registration->{EventManager_Model_Registration::FLD_STATUS};
        if (
            $registration->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID) !== $eventId
            || in_array($status, ['3', '2', EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT], true)
        ) {
            return;
        }

        if ($isFull) {
            $registration->{EventManager_Model_Registration::FLD_STATUS} = "2";
            $registration->{EventManager_Model_Registration::FLD_REASON_WAITING} = 1;
        } else {
            if (!$isUpdate) {
                $registration->{EventManager_Model_Registration::FLD_STATUS} = "2";
            }
            $registration->{EventManager_Model_Registration::FLD_REASON_WAITING} = 2;
        }
        $registrationController->update($registration);
    }

    /**
     * the event without its registrations: they (with participants and answers) are the expensive part of the
     * JSON_EXPANDER of the model - not needed by the public pages or the folder of the event
     *
     * @param array<string, array>|null $properties expander properties, default: all of the JSON_EXPANDER but the
     *  registrations
     */
    protected function _getWithoutRegistrations(string $id, ?array $properties = null): EventManager_Model_Event
    {
        /** @var EventManager_Model_Event $event */
        $event = $this->get($id, null, false);
        if (null === $properties) {
            $properties = EventManager_Model_Event::getConfiguration()
                ->jsonExpander[Tinebase_Record_Expander::EXPANDER_PROPERTIES] ?? [];
            unset($properties[EventManager_Model_Event::FLD_REGISTRATIONS]);
        }
        if ($properties) {
            (new Tinebase_Record_Expander(EventManager_Model_Event::class, [
                Tinebase_Record_Expander::EXPANDER_PROPERTIES => $properties,
            ]))->expand(new Tinebase_Record_RecordSet(EventManager_Model_Event::class, [$event]));
        }
        return $event;
    }

    private function clearUpdateStatisticsCache(): void
    {
        static::$updateStatisticsCache = [];
    }

    protected function _inspectAfterSetRelatedDataCreate($updatedRecord, $_record)
    {
        $this->_createImageWatermarks($updatedRecord);
        if (count($updatedRecord->{EventManager_Model_Event::FLD_APPOINTMENTS}) > 0) {
            $this->_createCalendarEvent(
                $updatedRecord,
                $_record,
                true,
                $updatedRecord->{EventManager_Model_Event::FLD_APPOINTMENTS}
            );
        } else {
            $this ->_createCalendarEvent($updatedRecord, $_record);
        }
        $this->_copyForeignOptionFiles($updatedRecord);
    }

    /**
     * file options which reference a file outside of the options folder of the event get an own copy of the file
     *
     * e.g. the options of a copied event ("create event from template") or options created from a template still
     * reference the file of the original event / template - changes there must not affect this event.
     * Runs after the dependent records are saved (and the event folder is renamed), freshly uploaded files
     * (temp files) are stored by EventManager_Controller_Option already.
     */
    protected function _copyForeignOptionFiles(Tinebase_Record_Interface $event): void
    {
        $optionController = EventManager_Controller_Option::getInstance();
        $options = $optionController->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Option::class, [[
                'field' => EventManager_Model_Option::FLD_EVENT_ID,
                'operator' => 'equals',
                'value' => $event->getId(),
            ]])
        );

        foreach ($options as $option) {
            if (
                $option->{EventManager_Model_Option::FLD_OPTION_CONFIG_CLASS} !== EventManager_Model_FileOption::class
            ) {
                continue;
            }
            $nodeId = $option->{EventManager_Model_Option::FLD_OPTION_CONFIG}
                ?->{EventManager_Model_FileOption::FLD_NODE_ID};
            if (!is_string($nodeId) || $nodeId === '') {
                continue;
            }

            EventManager_Controller::copyFileToEventFolder(
                $nodeId,
                $event->getId(),
                EventManager_Controller_Option::getOptionsFolderPath(),
                function ($node) use ($option, $optionController) {
                    $option->{EventManager_Model_Option::FLD_OPTION_CONFIG}
                        ->{EventManager_Model_FileOption::FLD_NODE_ID} = $node->getId();
                    $optionController->update($option);
                }
            );
        }
    }

    public function getEventName($eventRecord)
    {
        $byLang = [];
        foreach ($eventRecord->{EventManager_Model_Event::FLD_NAME} ?? [] as $localized) {
            $byLang[$localized->language] ??= (string) $localized->text;
        }

        foreach (['de', 'en'] as $lang) {
            if (($byLang[$lang] ?? '') !== '') {
                return str_replace('/', '-', $byLang[$lang]);
            }
        }

        return str_replace('/', '-', reset($byLang) ?: '');
    }

    /**
     * the name of the folder of the event - while the event is renamed the old name (see _folderNamesBeforeRename)
     */
    public function getEventFolderName(string $eventId): string
    {
        return $this->_folderNamesBeforeRename[$eventId] ?? $this->getEventName(
            $this->_getWithoutRegistrations($eventId, [EventManager_Model_Event::FLD_NAME => []])
        );
    }

    public function getEventFolderPath(string $eventName): string
    {
        $basePath = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_FOLDER_FILEMANAGER_PATH);
        return $basePath . '/' . $eventName;
    }

    protected function _renameEventFolder(string $oldName, string $newName): void
    {
        $fs = Tinebase_FileSystem::getInstance();
        $prefix = $fs->getApplicationBasePath('Filemanager') . '/folders/';
        $oldPath = $this->getEventFolderPath($oldName);
        $newPath = $this->getEventFolderPath($newName);

        if (!$fs->isDir($prefix . $oldPath)) {
            return;
        }

        $caseOnly = mb_strtolower($oldName) === mb_strtolower($newName);
        if (!$caseOnly && $fs->fileExists($prefix . $newPath)) {
            $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
            throw new Tinebase_Exception_SystemGeneric(
                $translate->_('A folder with this event name already exists.')
            );
        }

        Filemanager_Controller_Node::getInstance()->moveNodes([$oldPath], [$newPath]);
    }

    protected function _assertUniqueEventName(Tinebase_Record_Interface $record): void
    {
        if ($record->{EventManager_Model_Event::FLD_IS_TEMPLATE}) {
            return;
        }

        $normalize = fn(string $name): string => mb_strtolower(trim($name));
        $newName = $normalize($this->getEventName($record));
        if ($newName === '') {
            return;
        }

        $events = $this->search();
        Tinebase_Record_Expander::expandRecords($events);

        foreach ($events as $existing) {
            if (
                $existing->getId() !== $record->getId()
                && !$existing->{EventManager_Model_Event::FLD_IS_TEMPLATE}
                && $normalize($this->getEventName($existing)) === $newName
            ) {
                $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
                throw new Tinebase_Exception_SystemGeneric(
                    $translate->_('An event with this name already exists. Please choose a different name.')
                );
            }
        }
    }

    protected function _createCalendarEvent($updatedRecord, $_record, $is_appointment = false, $appointments = [])
    {
        if ($updatedRecord->{EventManager_Model_Event::FLD_IS_TEMPLATE}) {
            return;
        }

        $eventName = $this->getEventName($updatedRecord);

        if ($is_appointment) {
            foreach ($appointments as $appointment) {
                [$dtstart, $dtend, $isAllDay] = $this->_getAppointmentTimes($appointment);
                $this->_createSingleCalendarEvent(
                    $updatedRecord,
                    $this->_buildAppointmentSummary($eventName, $appointment),
                    $dtstart,
                    $dtend,
                    $isAllDay,
                    $this->createTagForEvent(),
                    $appointment->getId()
                );
            }
            return;
        }

        $isAllDay = empty($updatedRecord->{EventManager_Model_Event::FLD_START});
        $dtstart = !$isAllDay
            ? $updatedRecord->{EventManager_Model_Event::FLD_START}
            : Tinebase_DateTime::now();
        $dtend = !empty($updatedRecord->{EventManager_Model_Event::FLD_END})
            ? $updatedRecord->{EventManager_Model_Event::FLD_END}
            : $dtstart->getClone()->addHour(1);

        $this->_createSingleCalendarEvent(
            $updatedRecord,
            $eventName,
            $dtstart,
            $dtend,
            $isAllDay,
            $this->createTagForEvent()
        );
    }

    protected function _createSingleCalendarEvent($updatedRecord, $summary, $dtstart, $dtend, $is_all_day_event = false, $tag = null, $appointmentId = null)
    {
        $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        $container = EventManager_Setup_Initialize::getCalendarEventContainer();

        if ($container) {
            $newEvent = new Calendar_Model_Event([
                'summary'           => $summary,
                'dtstart'           => $dtstart,
                'dtend'             => $dtend,
                'organizer'         => $updatedRecord->created_by,
                'uid'               => Calendar_Model_Event::generateUID(),
                'is_all_day_event'  => $is_all_day_event,
                'container_id'      => $container->getId(),

                Tinebase_Model_Grants::GRANT_READ    => true,
                Tinebase_Model_Grants::GRANT_EDIT    => true,
                Tinebase_Model_Grants::GRANT_DELETE  => true,
            ]);

            if ($tag) {
                $newEvent->tags = new Tinebase_Record_RecordSet(Tinebase_Model_Tag::class, [$tag]);
            }

            $grants = Tinebase_Container::getInstance()->getGrantsOfAccount(Tinebase_Core::getUser(), $container);
            if ($grants->editGrant === true) {
                $calendarEvent = Calendar_Controller_Event::getInstance()->create($newEvent);
            } else {
                throw new Tinebase_Exception_SystemGeneric(
                    $translate->_('You do not have permission to add an event to the shared calendar. Please contact your administrator to update your permissions.')
                );
            }

            $relation = new Tinebase_Model_Relation([
                'own_model'         => EventManager_Model_Event::class,
                'own_backend'       => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                'own_id'            => $updatedRecord->getId(),
                'related_degree'    => Tinebase_Model_Relation::DEGREE_SIBLING,
                'related_model'     => Calendar_Model_Event::class,
                'related_backend'   => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                'related_id'        => $calendarEvent->getId(),
                'type'              => 'CALENDAR_EVENT',
                'remark'            => $appointmentId,
            ]);

            Tinebase_Relations::getInstance()->addRelation($relation, $updatedRecord);
        }
    }

    /**
     * @return Tinebase_Model_Relation[] only the relations to synced calendar entries
     */
    protected function _getCalendarEventRelations(Tinebase_Record_Interface $record): array
    {
        $result = [];
        foreach ($record->relations ?? [] as $relation) {
            if (
                $relation->own_id === $record->getId()
                && $relation->type === 'CALENDAR_EVENT'
                && $relation->related_model === Calendar_Model_Event::class
            ) {
                $result[] = $relation;
            }
        }
        return $result;
    }

    protected function _getRelatedCalendarEvent(Tinebase_Model_Relation $relation): ?Calendar_Model_Event
    {
        try {
            return Calendar_Controller_Event::getInstance()->get($relation->related_id);
        } catch (Tinebase_Exception_NotFound $e) {
            return null;
        }
    }

    protected function _buildAppointmentSummary(string $eventName, $appointment): string
    {
        $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        return $eventName . ' ' . $translate->_('Session') . ' '
            . $appointment->{EventManager_Model_Appointment::FLD_SESSION_NUMBER};
    }

    protected function _getAppointmentTimes($appointment): array
    {
        $sessionDate = $appointment->{EventManager_Model_Appointment::FLD_SESSION_DATE};
        $startTime = $appointment->{EventManager_Model_Appointment::FLD_START_TIME};
        $endTime = $appointment->{EventManager_Model_Appointment::FLD_END_TIME};
        $isAllDay = empty($startTime);

        $dtstart = $sessionDate->getClone();
        if (!$isAllDay) {
            [$hour, $minute, $second] = array_pad(explode(':', $startTime), 3, 0);
            $dtstart->setTime((int)$hour, (int)$minute, (int)$second);
        }

        if (!empty($endTime)) {
            $dtend = $sessionDate->getClone();
            [$hour, $minute, $second] = array_pad(explode(':', $endTime), 3, 0);
            $dtend->setTime((int)$hour, (int)$minute, (int)$second);
        } else {
            $dtend = $dtstart->getClone()->addHour(1);
        }

        return [$dtstart, $dtend, $isAllDay];
    }

    protected function createTagForEvent()
    {
        try {
            $eventTag = Tinebase_Tags::getInstance()->getTagByName('automatic EventManager');
        } catch (Tinebase_Exception_NotFound $e) {
            $eventTag = new Tinebase_Model_Tag([
                'type'  => Tinebase_Model_Tag::TYPE_SHARED,
                'name'  => 'automatic EventManager',
                'description' => 'this event was automatically created by the event manager',
                'color' => '#FF0000',
            ]);
            $eventTag = Tinebase_Tags::getInstance()->createTag($eventTag, true);
            $right = new Tinebase_Model_TagRight([
                'tag_id'        => $eventTag->getId(),
                'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE,
                'view_right'    => true,
                'use_right'     => true
            ]);
            Tinebase_Tags::getInstance()->setRights($right);
        }
        return $eventTag;
    }

    public function _inspectAfterSetRelatedDataUpdate($updatedRecord, $record, $currentRecord)
    {
        parent::_inspectAfterSetRelatedDataUpdate($updatedRecord, $record, $currentRecord);
        $this->_createImageWatermarks($updatedRecord);
        $eventName = $this->getEventName($updatedRecord);
        $oldEventName = $this->getEventName($currentRecord);
        unset($this->_folderNamesBeforeRename[$updatedRecord->getId()]);
        if ($oldEventName !== '' && $eventName !== '' && $oldEventName !== $eventName) {
            $this->_renameEventFolder($oldEventName, $eventName);
        }
        // after the rename: the files in the (renamed) event folder are its own
        $this->_copyForeignOptionFiles($updatedRecord);

        // check if $currentrecord had options that have been deleted in $record
        // - those need to be removed from registrations
        $diff = $currentRecord->{EventManager_Model_Event::FLD_OPTIONS}
            ->diff($updatedRecord->{EventManager_Model_Event::FLD_OPTIONS});
        foreach ($diff->removed as $removed_option) {
            foreach ($updatedRecord->{EventManager_Model_Event::FLD_REGISTRATIONS} as $registration) {
                foreach ($registration->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS} as $booked_option) {
                    $option = $booked_option->{EventManager_Model_BookedOption::FLD_OPTION};
                    $option_id = is_object($option) ? $option->getId() : $option;
                    if ($removed_option->getId() === $option_id) {
                        $registration->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS}
                            ->removeRecord($booked_option);
                        EventManager_Controller_Registration::getInstance()->update($registration);
                    }
                }
            }
        }

        // changes in event that influence the calendar entries
        $changed_fields = $currentRecord->diff($updatedRecord)->diff;
        $nameChanged  = array_key_exists('name', $changed_fields);
        $startChanged = array_key_exists('start', $changed_fields);
        $endChanged   = array_key_exists('end', $changed_fields);
        $appointments = $updatedRecord->{EventManager_Model_Event::FLD_APPOINTMENTS};
        $appointments_diff = $currentRecord->{EventManager_Model_Event::FLD_APPOINTMENTS}->diff($appointments);

        if (
            !$nameChanged && !$startChanged && !$endChanged
            && count($appointments_diff->added) === 0
            && count($appointments_diff->modified) === 0
            && count($appointments_diff->removed) === 0
        ) {
            return; // e.g. statistics-only update from the public registration
        }

        $wholeEventEntry = null;
        foreach ($this->_getCalendarEventRelations($updatedRecord) as $relation) {
            if (empty($relation->remark)) {
                if (!$calendarEvent = $this->_getRelatedCalendarEvent($relation)) {
                    continue;
                }
                $wholeEventEntry = $calendarEvent;
                if (!$nameChanged && !$startChanged && !$endChanged) {
                    continue;
                }
                if ($nameChanged) {
                    $calendarEvent->summary = $eventName;
                }
                if ($startChanged) {
                    $hasStart = !empty($updatedRecord->{EventManager_Model_Event::FLD_START});
                    $calendarEvent->dtstart = $hasStart
                        ? $updatedRecord->{EventManager_Model_Event::FLD_START}
                        : Tinebase_DateTime::now();
                    $calendarEvent->is_all_day_event = !$hasStart;
                }
                if ($startChanged || $endChanged) {
                    $calendarEvent->dtend = !empty($updatedRecord->{EventManager_Model_Event::FLD_END})
                        ? $updatedRecord->{EventManager_Model_Event::FLD_END}
                        : $calendarEvent->dtstart->getClone()->addHour(1);
                }
                $wholeEventEntry = Calendar_Controller_Event::getInstance()->update($calendarEvent);
            } elseif ($nameChanged) {
                $appointment = $appointments->getById($relation->remark);
                if (!$appointment || !$calendarEvent = $this->_getRelatedCalendarEvent($relation)) {
                    continue;
                }
                $calendarEvent->summary = $this->_buildAppointmentSummary($eventName, $appointment);
                Calendar_Controller_Event::getInstance()->update($calendarEvent);
            }
        }

        // changes in appointments that influence the calendar entries
        $appointments_diff = $currentRecord->{EventManager_Model_Event::FLD_APPOINTMENTS}
            ->diff($appointments);

        if (count($appointments_diff->added) > 0) {
            if ($wholeEventEntry) {
                Calendar_Controller_Event::getInstance()->delete($wholeEventEntry);
                $wholeEventEntry = null;
            }
            $this->_createCalendarEvent($updatedRecord, $record, true, $appointments_diff->added);
        }
        foreach ($appointments_diff->modified as $modified_appointment) {
            $this->_updateCalendarEvent($updatedRecord, $modified_appointment);
        }
        foreach ($appointments_diff->removed as $removed_appointment) {
            $this->_deleteCalendarEvent($updatedRecord, $removed_appointment);
        }

        if (
            $wholeEventEntry === null
            && count($appointments_diff->removed) > 0
            && count($appointments) === 0
        ) {
            $this->_createCalendarEvent($updatedRecord, $record);
        }
    }
    protected function _updateCalendarEvent($updatedRecord, $appointmentDiff)
    {
        $currentAppointment = $updatedRecord->{EventManager_Model_Event::FLD_APPOINTMENTS}
            ->getById($appointmentDiff->id);
        if (!$currentAppointment) {
            return;
        }

        $relevantFields = [
            EventManager_Model_Appointment::FLD_SESSION_NUMBER,
            EventManager_Model_Appointment::FLD_SESSION_DATE,
            EventManager_Model_Appointment::FLD_START_TIME,
            EventManager_Model_Appointment::FLD_END_TIME,
        ];
        if (!array_intersect_key(array_flip($relevantFields), (array) $appointmentDiff->diff)) {
            return;
        }

        foreach ($this->_getCalendarEventRelations($updatedRecord) as $relation) {
            if ($relation->remark !== $currentAppointment->getId()) {
                continue;
            }
            if (!$calendarEvent = $this->_getRelatedCalendarEvent($relation)) {
                return;
            }

            [$dtstart, $dtend, $isAllDay] = $this->_getAppointmentTimes($currentAppointment);
            $calendarEvent->summary = $this->_buildAppointmentSummary(
                $this->getEventName($updatedRecord),
                $currentAppointment
            );
            $calendarEvent->dtstart = $dtstart;
            $calendarEvent->dtend = $dtend;
            $calendarEvent->is_all_day_event = $isAllDay;

            Calendar_Controller_Event::getInstance()->update($calendarEvent);
            return;
        }
    }

    protected function _deleteCalendarEvent($updatedRecord, $appointment = null)
    {
        foreach ($this->_getCalendarEventRelations($updatedRecord) as $relation) {
            if ($appointment !== null && $relation->remark !== $appointment->getId()) {
                continue;
            }
            if ($calendarEvent = $this->_getRelatedCalendarEvent($relation)) {
                Calendar_Controller_Event::getInstance()->delete($calendarEvent);
            }
        }
    }

    public function delete($_ids)
    {
        if ($_ids instanceof Tinebase_Record_RecordSet) {
            $_ids = $_ids->getArrayOfIds();
        } elseif ($_ids instanceof Tinebase_Record_Interface) {
            $_ids = [$_ids->getId()];
        }
        $_ids = (array) $_ids;

        foreach ($_ids as $id) {
            try {
                $event = $this->get($id);
                if (!$event->{EventManager_Model_Event::FLD_IS_TEMPLATE}) {
                    $this->_eventNamesBeforeDelete[$id] = $this->getEventName($event);
                }
            } catch (Tinebase_Exception_NotFound $e) {
                // already gone, nothing to rename
            }
        }
        return parent::delete($_ids);
    }

    protected function _getFreeEventFolderName(string $eventName, string $label): string
    {
        $fs = Tinebase_FileSystem::getInstance();
        $prefix = $fs->getApplicationBasePath('Filemanager') . '/folders/';

        $name = "$eventName ($label)";
        for ($i = 2; $fs->fileExists($prefix . $this->getEventFolderPath($name)); $i++) {
            $name = "$eventName ($label $i)";
        }
        return $name;
    }
    protected function _inspectAfterDelete(Tinebase_Record_Interface $record)
    {
        parent::_inspectAfterDelete($record);
        $this->_deleteCalendarEvent($record);

        $id = $record->getId();
        $eventName = $this->_eventNamesBeforeDelete[$id] ?? '';
        unset($this->_eventNamesBeforeDelete[$id]);

        if ($eventName === '') {
            return;
        }

        try {
            $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
            $deletedName = $this->_getFreeEventFolderName($eventName, $translate->_('deleted'));
            $this->_renameEventFolder($eventName, $deletedName);
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
        }
    }


    public function publicApiMainScreen($path = null)
    {
        $locale = Tinebase_Core::getLocale();
        $jsFiles[] = "index.php?method=Tinebase.getJsTranslations&locale={$locale}&app=EventManager";
        // the questions of the registration (Forms/js/vue/FormFill.vue)
        $jsFiles[] = "index.php?method=Tinebase.getJsTranslations&locale={$locale}&app=Forms";

        $context = [
            'lang' => $locale,
        ];

        $jsFiles[] = 'EventManager/js/eventManagerWebsite/src/index.es6.js';

        $mainScreen = Tinebase_Frontend_Http_SinglePageApplication::getClientHTML(
            $jsFiles,
            EventManager_Config::APP_NAME,
            context: $context
        );

        return $mainScreen->withHeader(
            "Content-Security-Policy",
            preg_replace(
                '/frame-ancestors.*;?/',
                'frame-ancestors *;',
                implode(" ", $mainScreen->getHeader('Content-Security-Policy'))
            )
        );
    }

    public function publicApiStatic()
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['success' => true]));
        } catch (Tinebase_Exception_NotFound $tenf) {
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($tenf->getMessage()));
        } catch (Tinebase_Exception_Record_NotAllowed $terna) {
            $response = new \Laminas\Diactoros\Response('php://memory', 401, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($terna->getMessage()));
        } catch (Tinebase_Exception_AccessDenied $e) {
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($e->getMessage()));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    public function publicApiEvents()
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);

            $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                EventManager_Model_Event::class,
                [
                    [
                        'field' => EventManager_Model_Event::FLD_STATUS,
                        'operator' => 'equals',
                        'value' => '1' // active events
                    ],
                ],
            );
            $eventListOfRecords = EventManager_Controller_Event::getInstance()
                ->search($filter);
            $events = $eventListOfRecords->getFirstRecord();
            $converter = Tinebase_Convert_Factory::factory($events);
            $eventsArray = $converter->fromTine20RecordSet($eventListOfRecords);

            for ($i = 0; $i < count($eventsArray); $i++) {
                $eventArray = $eventsArray[$i];

                // public endpoint: never expose other people's registrations or internal metadata
                unset(
                    $eventArray[EventManager_Model_Event::FLD_REGISTRATIONS],
                    $eventArray['relations'],
                    $eventArray['notes']
                );

                $localizationFields = ['name', 'subheading', 'description'];
                foreach ($localizationFields as $localizationField) {
                    if (empty($eventArray[$localizationField])) {
                        $eventArray[$localizationField] = null;
                    }
                    if (!empty($eventArray[$localizationField]) && is_array($eventArray[$localizationField])) {
                        foreach ($eventArray[$localizationField] as $field) {
                            if ($field['language'] === 'de') {
                                $eventArray[$localizationField] = $field['text'];
                            }
                        }
                    }
                }
                $eventsArray[$i] = $eventArray;
            }

            $response->getBody()->write(json_encode($eventsArray));
        } catch (Tinebase_Exception_NotFound $tenf) {
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($tenf->getMessage()));
        } catch (Tinebase_Exception_Record_NotAllowed $terna) {
            $response = new \Laminas\Diactoros\Response('php://memory', 401, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($terna->getMessage()));
        } catch (Tinebase_Exception_AccessDenied $e) {
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($e->getMessage()));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    /**
     * returns an event for the public endpoints - draft events (status 2) are not public, they are
     * handled like not existing events
     *
     * @param string $eventId
     * @param bool $allowDraft true for the registration preview (token 'preview')
     * @return EventManager_Model_Event
     * @throws Tinebase_Exception_NotFound
     */
    /**
     * the event for the public pages (without its registrations), not found for drafts (unless allowed)
     */
    public function getPublicEvent(string $eventId, bool $allowDraft = false): EventManager_Model_Event
    {
        // the id comes from a link or the address of the page: e.g. a deleted event - no error of tine
        try {
            $event = $this->_getWithoutRegistrations($eventId);
        } catch (Tinebase_Exception_NotFound $tenf) {
            throw EventManager_Controller::userError($tenf);
        }
        if (!$allowDraft && $event->getIdFromProperty(EventManager_Model_Event::FLD_STATUS) === '2') {
            throw EventManager_Controller::userError(new Tinebase_Exception_NotFound('Event not found'));
        }
        return $event;
    }

    public function publicApiGetEvent($event_id, $token = null)
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $event = $this->getPublicEvent((string) $event_id, $token === 'preview');

            Tinebase_CustomField::getInstance()->resolveRecordCustomFields($event);

            $converter = Tinebase_Convert_Factory::factory($event);
            $eventArray = $converter->fromTine20Model($event);

            // public endpoint: never expose other people's registrations or internal metadata
            unset(
                $eventArray[EventManager_Model_Event::FLD_REGISTRATIONS],
                $eventArray['relations'],
                $eventArray['notes']
            );

            $localizationFields = ['name', 'subheading', 'description'];
            foreach ($localizationFields as $localizationField) {
                if (empty($eventArray[$localizationField])) {
                    $eventArray[$localizationField] = null;
                }
                if (!empty($eventArray[$localizationField]) && is_array($eventArray[$localizationField])) {
                    foreach ($eventArray[$localizationField] as $field) {
                        if ($field['language'] === 'de') {
                            $eventArray[$localizationField] = $field['text'];
                        }
                    }
                }
            }

            $eventArray = $this->_enrichContactFields(
                $eventArray,
                'participant_contact_fields',
                'required_participant_contact_fields'
            );
            $eventArray = $this->_enrichContactFields(
                $eventArray,
                'registrant_contact_fields',
                'required_registrant_contact_fields'
            );

            $eventArray['country_list'] = Tinebase_Translation::getCountryList()['results'];
            $eventArray['guardian_required_age'] = (int) EventManager_Config::getInstance()
                ->get(EventManager_Config::GUARDIAN_REQUIRED_AGE);

            // the form of the registration (Forms/js/vue/FormFill.vue) needs the types of its questions
            unset($eventArray[EventManager_Model_Event::FLD_OPTIONS]);
            $eventArray['form_item_types'] = array_map(
                fn(Forms_ItemType_Abstract $type) => $type->toArray(),
                Forms_ItemType_Abstract::getAll()
            );
            $eventArray['form_default_language'] = Forms_Controller::getDefaultLanguage();

            $eventArray['registration_communication_preference'] = EventManager_Config::getInstance()
                ->get(EventManager_Config::REGISTRATION_COMMUNICATION_PREFERENCE)->toArray()['records'];

            $response->getBody()->write(json_encode($eventArray));
        } catch (Tinebase_Exception_NotFound $tenf) {
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($tenf->getMessage()));
        } catch (Tinebase_Exception_Record_NotAllowed $terna) {
            $response = new \Laminas\Diactoros\Response('php://memory', 401, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($terna->getMessage()));
        } catch (Tinebase_Exception_AccessDenied $e) {
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($e->getMessage()));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    protected function _enrichContactFields(array $eventArray, string $fieldsKey, string $requiredKey): array
    {
        // events saved before the allowlist may still hold other fields - the registration ignores them
        $eventArray[$fieldsKey] = EventManager_Model_ContactFields::filterConfig($eventArray[$fieldsKey] ?? null);
        if (empty($eventArray[$fieldsKey])) {
            return $eventArray;
        }

        $contactModelConfig = Addressbook_Model_Contact::getConfiguration();
        $fields = $contactModelConfig->getFields();

        $enriched = [];
        $requiredFields = [];
        foreach ($eventArray[$fieldsKey] as $fieldName => $fieldConfig) {
            if (!is_array($fieldConfig)) { // legacy format: 'field_name' => bool
                $fieldConfig = ['optional' => (bool)$fieldConfig, 'required' => false];
            }
            $optional = isset($fieldConfig['optional']) ? (bool)$fieldConfig['optional'] : false;
            $required = isset($fieldConfig['required']) ? (bool)$fieldConfig['required'] : false;

            $enriched[$fieldName] = [
                'optional' => $optional,
                'required' => $required,
                'label'    => isset($fields[$fieldName]['label'])
                    ? Tinebase_Translation::getTranslation('Addressbook')
                        ->translate($fields[$fieldName]['label'])
                    : $fieldName,
            ];

            if ($required) {
                $requiredFields[] = $fieldName;
            }
        }

        $eventArray[$fieldsKey] = $enriched;
        $eventArray[$requiredKey] = $requiredFields;

        return $eventArray;
    }

    /**
     * account of the verified email address: [account owner (to prefill the form), registrations, dependants]
     *
     * the form is never prefilled with addressbook data, only with the data of previous registrations
     * (see _getPrefillContact())
     *
     * @param string $token
     * @param string|null $event_id event of the registration form (its registrations come first for the prefill)
     */
    public function publicApiGetAccountDetails($token = null, $event_id = null)
    {
        //$assertAclUsage = $this->assertPublicUsage();
        $restoreFns = [$this->assertPublicUsage()];
        try {
            if ($token) {
                if (!$key = EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}) {
                    throw new Tinebase_Exception_SystemGeneric('EventManager JWT key is not configured');
                }

                if ($token != 'preview') {
                    try {
                        $decoded = JWT::decode($token, new \Firebase\JWT\Key($key, 'HS256'));
                    } catch (Exception $jwtException) {
                        $response = new \Laminas\Diactoros\Response(
                            'php://memory', 400, ['Content-Type' => 'application/json']
                        );
                        $response->getBody()->write(json_encode(['error' => 'Invalid or expired token']));
                        return $response;
                    }

                    $email_registrant = $decoded->email ?? '';
                    if ($email_registrant === '') {
                        $response = new \Laminas\Diactoros\Response(
                            'php://memory', 400, ['Content-Type' => 'application/json']
                        );
                        $response->getBody()->write(json_encode(['error' => 'Invalid or expired token']));
                        return $response;
                    }

                    foreach ([
                                 Addressbook_Controller_Contact::getInstance(),
                                 EventManager_Controller_Register_Contact::getInstance(),
                                 EventManager_Controller_Registration::getInstance(),
                             ] as $ctrl) {
                        $restoreFns[] = $ctrl->assertPublicUsage();
                    }

                    // NOTE: exact match only - getContactByEmail() searches with "contains", a verified
                    //       anna@example.org got the contact (and the dependants) of johanna@example.org
                    $contact = EventManager_Controller_Registration::getInstance()
                        ->findContactByEmail($email_registrant);
                    $dependant_participant = [];
                    $registrations_data = [];
                    $accountOwner = [];

                    $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                        EventManager_Model_Register_Contact::class,
                        [
                            [
                                'field' => EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE,
                                'operator' => 'equals',
                                'value' => 'registrant'
                            ],
                            [
                                'field' => 'email',
                                'operator' => 'equals',
                                'value' => $email_registrant
                            ],
                        ],
                    );
                    $registrantContacts = EventManager_Controller_Register_Contact::getInstance()
                        ->search($filter);
                    $registrationIds = $this->_getRegistrationIdsOfRegistrants($registrantContacts->getArrayOfIds());

                    $prefillContact = $this->_getPrefillContact($email_registrant, $event_id ?: null);
                    if ($prefillContact) {
                        $accountOwner[] = $this->_toPublicContactArray($prefillContact);
                    }

                    foreach ($registrationIds as $registrationId) {
                        try {
                            $registration = EventManager_Controller_Registration::getInstance()
                                ->get($registrationId);
                        } catch (Tinebase_Exception_NotFound $tenf) {
                            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                                    . ' Registration no longer exists, skipping: ' . $tenf->getMessage());
                            }
                            continue;
                        }

                        $statusId = $registration->{EventManager_Model_Registration::FLD_STATUS};
                        $status = EventManager_Config::getInstance()
                            ->get(EventManager_Config::REGISTRATION_STATUS)->records
                            ->getById($statusId);
                        $registration->{EventManager_Model_Registration::FLD_STATUS} = $status
                            ? $status->value
                            : $statusId;

                        $registrationArray = $registration->toArray();
                        $registrationArray['status_id'] = $statusId;
                        // the answers to prefill the form when the registration is changed
                        $registrationArray['answers'] = EventManager_Controller_Registration::getInstance()
                            ->getAnswersOfRegistration($registration);
                        $registrations_data[] = $registrationArray;
                    }
                    // newest first: the form prefills a participant registered on behalf with its latest data
                    usort($registrations_data, fn(array $a, array $b) =>
                        $this->_getModificationTime($b) <=> $this->_getModificationTime($a));

                    if (!empty($contact)) {
                        $dependant_participant = array_map(
                            fn (Addressbook_Model_Contact $dependant) => $this->_toPublicContactArray($dependant),
                            EventManager_Controller_Registration::getInstance()->getDependantContacts($contact)
                        );

                        if (count($accountOwner) === 0) {
                            // known contact without previous registrations: no addressbook data for the form, the
                            // id only identifies the account (e.g. registering on behalf of others)
                            $accountOwner[] = [
                                'id'    => $contact->getId(),
                                'email' => $email_registrant,
                            ];
                        }
                    }

                    $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
                    $response->getBody()->write(json_encode([
                        $accountOwner,
                        $registrations_data,
                        $dependant_participant
                    ]));
                    return $response;
                }
            }
            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode([]));
        } catch (Tinebase_Exception_NotFound $tenf) {
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($tenf->getMessage()));
        } catch (Tinebase_Exception_Record_NotAllowed $terna) {
            $response = new \Laminas\Diactoros\Response('php://memory', 401, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($terna->getMessage()));
        } catch (Tinebase_Exception_AccessDenied $e) {
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($e->getMessage()));
        } finally {
            foreach (array_reverse($restoreFns) as $restore) {
                $restore();
            }
        }
        return $response;
    }

    /**
     * data to prefill the registration form for the verified email address - never from the addressbook, only from
     * previous registrations (participant / registrant data with this email):
     * 1. a registration of the given event, the own registration (participant) first, the newest
     * 2. otherwise the newest of all other events
     * registrations awaiting the parent consent don't count: their data was entered by the minor
     *
     * runs with public usage asserted by the caller (publicApiGetAccountDetails)
     */
    protected function _getPrefillContact(string $email, ?string $eventId): ?EventManager_Model_Register_Contact
    {
        $registerContacts = EventManager_Controller_Register_Contact::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Register_Contact::class, [
                ['field' => 'email', 'operator' => 'equals', 'value' => $email],
            ])
        );
        if (count($registerContacts) === 0) {
            return null;
        }

        // the registrations of each register contact: the own one of a participant, those of a registrant (one
        // register contact per event for all registrations it registered)
        $registrationIdsByContact = $this->_getRegistrationIdsOfRegistrants($registerContacts->filter(
            EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE,
            EventManager_Model_Registration::FLD_REGISTRANT
        )->getArrayOfIds(), true);
        foreach ($registerContacts as $registerContact) {
            if ($registrationId = $registerContact->{EventManager_Model_Register_Contact::FLD_REGISTRATION_ID}) {
                $registrationIdsByContact[$registerContact->getId()] = [$registrationId];
            }
        }

        // event of each registration (deleted registrations don't count)
        $registrationIds = array_values(array_unique(array_merge([], ...array_values($registrationIdsByContact))));
        $eventIdByRegistration = [];
        if ($registrationIds) {
            $registrations = EventManager_Controller_Registration::getInstance()->getMultiple($registrationIds);
            foreach ($registrations as $registration) {
                // awaiting the parent consent: the data was entered by the minor (of the guardian: only the
                // email), not by the owner of the email address
                if (
                    $registration->{EventManager_Model_Registration::FLD_STATUS}
                    === EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT
                ) {
                    continue;
                }
                $eventIdByRegistration[$registration->getId()] =
                    $registration->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID);
            }
        }

        $candidates = [];
        foreach ($registerContacts as $registerContact) {
            $contactEventIds = [];
            foreach ($registrationIdsByContact[$registerContact->getId()] ?? [] as $registrationId) {
                if (isset($eventIdByRegistration[$registrationId])) {
                    $contactEventIds[] = $eventIdByRegistration[$registrationId];
                }
            }
            if (!$contactEventIds) {
                continue;
            }
            $inEvent = $eventId !== null && in_array($eventId, $contactEventIds, true);
            $candidates[] = [
                'contact' => $registerContact,
                'inEvent' => $inEvent,
                // in the event: the own registration before the data as registrant of someone else
                'ownInEvent' => $inEvent && $registerContact
                        ->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE} === 'participant',
                'time' => $this->_getModificationTime($registerContact->toArray()),
            ];
        }

        usort($candidates, fn(array $a, array $b) => [$b['inEvent'], $b['ownInEvent'], $b['time']]
            <=> [$a['inEvent'], $a['ownInEvent'], $a['time']]);

        return $candidates[0]['contact'] ?? null;
    }

    /**
     * the registrations registered by registrants - a registrant is one register contact per event for all
     * registrations it registered (EventManager_Model_Registration::FLD_REGISTRANT)
     *
     * runs with public usage asserted by the callers
     *
     * @param array<string> $registrantIds ids of register contacts
     * @return array<string>|array<string, array<string>> the registration ids, or by registrant id ($byRegistrant)
     */
    protected function _getRegistrationIdsOfRegistrants(array $registrantIds, bool $byRegistrant = false): array
    {
        if (!$registrantIds) {
            return [];
        }
        $registrations = EventManager_Controller_Registration::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [[
                'field' => EventManager_Model_Registration::FLD_REGISTRANT,
                'operator' => 'in',
                'value' => array_values($registrantIds),
            ]])
        );
        if (!$byRegistrant) {
            return $registrations->getArrayOfIds();
        }
        $result = [];
        foreach ($registrations as $registration) {
            $result[$registration->getIdFromProperty(EventManager_Model_Registration::FLD_REGISTRANT)][] =
                $registration->getId();
        }
        return $result;
    }

    /**
     * @param array $record record data with modlog fields
     * @return string time of the last change (sortable, empty if unknown)
     */
    protected function _getModificationTime(array $record): string
    {
        $time = !empty($record['last_modified_time']) ? $record['last_modified_time']
            : ($record['creation_time'] ?? null);
        if ($time instanceof DateTimeInterface) {
            return $time->format('Y-m-d H:i:s');
        }
        return (string) $time;
    }

    /**
     * the public account endpoint returns the public contact fields only (no notes, groups, accounts, custom
     * fields, relations, ...)
     *
     * @param Addressbook_Model_Contact|EventManager_Model_Register_Contact $contact
     */
    protected function _toPublicContactArray(Tinebase_Record_Interface $contact): array
    {
        return EventManager_Model_ContactFields::filterPublicData($contact->toArray());
    }

    /**
     * the field config of the public registration form holds allowed contact fields only
     */
    protected function _filterContactFieldsConfig(Tinebase_Record_Interface $record): void
    {
        foreach (
            [
                EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS,
                EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS,
            ] as $field
        ) {
            $record->{$field} = EventManager_Model_ContactFields::filterConfig($record->{$field});
        }
    }

    protected function _createImageWatermarks(EventManager_Model_Event $event): void
    {
        // TODO do we always want to overwrite? we would need to check if source changed...
        $overwrite = true;
        foreach ($event->images as $image) {
            $imageAttachment = $event->attachments->getById($image->{EventManager_Model_ImageMetadata::FLD_NODE_ID});
            if (!$imageAttachment) {
                // attachment already deleted - do nothing
                continue;
            }
            $node = Tinebase_FileSystem::getInstance()->get($image->{EventManager_Model_ImageMetadata::FLD_NODE_ID});
            $image->source = $image->source ?? 'Watermark Text';
            Tinebase_ActionQueue::getInstance()->queueAction(
                'Tinebase_FileSystem_RecordAttachments.createWatermark',
                $node,
                $image->source,
                $overwrite
            );
        }
    }

    public function publicApiGetImages()
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $images = EventManager_Controller_ImageMetadata::getInstance()->search();
            foreach ($images as $image) {
                $image->image_vfs = EventManager_Controller_ImageMetadata::getImageUrl(
                    EventManager_Config::APP_NAME,
                    $image->node_id,
                    -1,
                    -1
                );
            }
            $imagesArray = [];
            foreach ($images as $image) {
                $converter = Tinebase_Convert_Factory::factory($image);
                $imagesArray[] = $converter->fromTine20Model($image);
            }
            $response->getBody()->write(json_encode($imagesArray));
        } catch (Tinebase_Exception_NotFound $tenf) {
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($tenf->getMessage()));
        } catch (Tinebase_Exception_Record_NotAllowed $terna) {
            $response = new \Laminas\Diactoros\Response('php://memory', 401, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($terna->getMessage()));
        } catch (Tinebase_Exception_AccessDenied $e) {
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($e->getMessage()));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    public function publicApiGetImage($imageId, $width = -1, $height = -1, $ratiomode = 0)
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            // NOTE: this is a public api - only serve images which are configured as event images
            if (! is_string($imageId) || count(EventManager_Controller_ImageMetadata::getInstance()->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_ImageMetadata::class, [
                    ['field' => EventManager_Model_ImageMetadata::FLD_NODE_ID, 'operator' => 'equals', 'value' => $imageId],
                ]), null, false, true)) === 0) {
                throw new Tinebase_Exception_NotFound('image not found');
            }
            $image = Tinebase_Controller::getInstance()->getImage('Tinebase', $imageId, Tinebase_Model_Image::LOCATION_VFS_WATERMARK);
            if ($width != -1 && $height != -1) {
                Tinebase_ImageHelper::resize($image, $width, $height, $ratiomode);
            }
            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => $image->mime]);
            $response->getBody()->write($image->blob);
        } catch (Tinebase_Exception_NotFound $tenf) {
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($tenf->getMessage()));
        } catch (Tinebase_Exception_Record_NotAllowed $terna) {
            $response = new \Laminas\Diactoros\Response('php://memory', 401, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($terna->getMessage()));
        } catch (Tinebase_Exception_AccessDenied $e) {
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($e->getMessage()));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }
}
