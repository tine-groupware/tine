<?php

declare(strict_types=1);

/**
 * Registration controller
 *
 * @package     EventManager
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.leuschel@metaways.de>
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

use Firebase\JWT\JWT;
use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * Registration controller
 *
 * @package     EventManager
 * @subpackage  Controller
 *
 * @template T of Tinebase_Record_Interface
 */
class EventManager_Controller_Registration extends Tinebase_Controller_Record_Abstract implements
    Forms_Controller_FileOwnerInterface
{
    /** @use Tinebase_Controller_SingletonTrait<EventManager_Controller_Registration> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * Store notification data (recipients, participant, registrant) before deletion
     * @var array
     */
    protected $_notificationDataBeforeDelete = [];

    /**
     * registrations being saved (id => record): the folder of their uploaded files is named after the participant
     *
     * @var array<string, EventManager_Model_Registration>
     */
    protected array $_registrationsBeingSaved = [];

    private const SELECTION_CLASS_BY_OPTION_CLASS = [
        EventManager_Model_CheckboxOption::class  => EventManager_Model_Selections_Checkbox::class,
        EventManager_Model_TextInputOption::class => EventManager_Model_Selections_TextInput::class,
        EventManager_Model_FileOption::class      => EventManager_Model_Selections_File::class,
    ];

    private const CONTACT_NAME_FIELDS = [
        'salutation', 'n_prefix', 'n_given', 'n_middle', 'n_family', 'n_suffix', 'n_short',
        'org_name', 'org_unit', 'title',
    ];

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = EventManager_Config::APP_NAME;
        $this->_modelName = EventManager_Model_Registration::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => EventManager_Model_Registration::class,
            Tinebase_Backend_Sql::TABLE_NAME    => EventManager_Model_Registration::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true
        ]);

        $this->_purgeRecords = false;
        $this->_doContainerACLChecks = false;
        $this->_duplicateCheckOnUpdate = true;
    }

    protected function _getDuplicateFilter(Tinebase_Record_Interface $_record)
    {
        $participant = $_record->{EventManager_Model_Registration::FLD_PARTICIPANT};
        $originalId = $participant
            ? $participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID}
            : null;

        if (empty($originalId)) {
            return null;
        }

        return Tinebase_Model_Filter_FilterGroup::getFilterForModel($this->_modelName, [
            [
                TMFA::FIELD => EventManager_Model_Registration::FLD_EVENT_ID,
                TMFA::OPERATOR => TMFA::OP_EQUALS,
                TMFA::VALUE => $_record->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID),
            ],
            [
                TMFA::FIELD => EventManager_Model_Registration::FLD_PARTICIPANT,
                TMFA::OPERATOR => 'definedBy',
                TMFA::VALUE => [
                    [
                        TMFA::FIELD    => EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE,
                        TMFA::OPERATOR => TMFA::OP_EQUALS,
                        TMFA::VALUE    => EventManager_Model_Registration::FLD_PARTICIPANT,
                    ],
                    [
                        TMFA::FIELD    => EventManager_Model_Register_Contact::FLD_ORIGINAL_ID,
                        TMFA::OPERATOR => TMFA::OP_EQUALS,
                        TMFA::VALUE    => $originalId,
                    ],
                    [
                        TMFA::FIELD => EventManager_Model_Register_Contact::ID,
                        TMFA::OPERATOR => TMFA::OPERATOR_NOT,
                        TMFA::VALUE => $participant->getId(),
                    ],
                ],
            ],
        ]);
    }

    private function _copyContactData($target, iterable $source, bool $skipEmpty = false): void
    {
        foreach ($source as $field => $value) {
            if (!$target->has($field) || !EventManager_Model_ContactFields::isAllowed((string) $field)) {
                continue;
            }
            $isEmpty = $value === null || (is_string($value) && trim($value) === '');
            if ($isEmpty && $skipEmpty) {
                continue;
            }
            $target->$field = $isEmpty ? null : $value;
        }
    }

    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        parent::_inspectBeforeCreate($_record);
        foreach ($_record->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS} ?: [] as $bo) {
            $cfg = $bo->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG};
            if (!$cfg instanceof Tinebase_Record_Interface && !is_scalar($cfg) && $cfg !== null) {
                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                    . ' booked option with unconverted selection_config: '
                    . print_r($bo->toArray(), true));
            }
        }
        $this->_normalizeBookedOptions($_record);
        // the backend only sets the id on save - the upload folder name needs it
        if (!$_record->getId()) {
            $_record->setId(Tinebase_Record_Abstract::generateUID());
        }
        $this->_resolveRegistrant($_record);
        $this->_syncSelfRegistrant($_record);
        $this->_handleRegistrationFileUpload($_record);
        $this->_prepareFormResponse($_record);
    }

    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);
        $this->_normalizeBookedOptions($_record);
        $this->_resolveRegistrant($_record);
        $this->_syncSelfRegistrant($_record);
        $this->_handleRegistrationFileUpload($_record);
        $this->_prepareFormResponse($_record);
    }

    protected function _inspectAfterSetRelatedDataCreate($createdRecord, $record)
    {
        parent::_inspectAfterSetRelatedDataCreate($createdRecord, $record);
        unset($this->_registrationsBeingSaved[$createdRecord->getId()]);
    }

    protected function _inspectAfterSetRelatedDataUpdate($updatedRecord, $record, $currentRecord)
    {
        parent::_inspectAfterSetRelatedDataUpdate($updatedRecord, $record, $currentRecord);
        unset($this->_registrationsBeingSaved[$updatedRecord->getId()]);
    }

    /**
     * the answers always belong to the form of the event (whatever the client sent as form_id) - without a form of
     * the event there are no answers
     *
     * form_response null: the answers stay as they are, [] (empty): the answers are deleted
     */
    protected function _prepareFormResponse(EventManager_Model_Registration $registration): void
    {
        $this->_registrationsBeingSaved[$registration->getId()] = $registration;

        $response = $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE};
        if (null === $response || [] === $response) {
            return;
        }
        if (is_array($response)) {
            $data = $response;
            $response = new Forms_Model_FormResponse([], true);
            $response->setFromJsonInUsersTimezone($data);
        }

        $formId = $this->_getFormIdOfEvent(
            (string)$registration->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID)
        );
        if (null === $formId) {
            $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = [];
            return;
        }
        $response->{Forms_Model_FormResponse::FLD_FORM_ID} = $formId;
        // answers without seq (e.g. of the public registration form) replace the stored answers - no concurrency
        // check against the changes since they were loaded (it fails on the changed answers)
        if (null === $response->seq && ($stored = $this->_findFormResponse((string)$registration->getId()))) {
            $response->setId($stored->getId());
            $response->seq = $stored->seq;
        }
        // a language Forms doesn't have (e.g. of the browser of a visitor) is the default language of Forms
        $response->{Forms_Model_FormResponse::FLD_LANGUAGE} = Forms_Controller::getAvailableLanguage(
            $response->{Forms_Model_FormResponse::FLD_LANGUAGE}
        );
        $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = $response;
    }

    protected function _getFormIdOfEvent(string $eventId): ?string
    {
        if ('' === $eventId) {
            return null;
        }
        $ids = Forms_Controller_Form::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Form::class, [
                ['field' => Forms_Model_Form::FLD_OWNER_MODEL, 'operator' => 'equals',
                    'value' => EventManager_Model_Event::class],
                ['field' => Forms_Model_Form::FLD_OWNER_ID, 'operator' => 'equals', 'value' => $eventId],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true]),
            null,
            false,
            true
        );
        return $ids[0] ?? null;
    }

    /**
     * the stored answers of a registration (null: no answers)
     */
    public function getFormResponse(string $registrationId): ?Forms_Model_FormResponse
    {
        $response = $this->_findFormResponse($registrationId);
        if ($response) {
            Tinebase_Record_Expander::expandRecord($response);
        }
        return $response;
    }

    /**
     * the stored response of a registration, without its answers
     */
    protected function _findFormResponse(string $registrationId): ?Forms_Model_FormResponse
    {
        return Forms_Controller_FormResponse::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormResponse::class, [
                ['field' => Forms_Model_FormResponse::FLD_OWNER_MODEL, 'operator' => 'equals',
                    'value' => EventManager_Model_Registration::class],
                ['field' => Forms_Model_FormResponse::FLD_OWNER_ID, 'operator' => 'equals',
                    'value' => $registrationId],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
        )->getFirstRecord() ?: null;
    }

    /**
     * the uploaded files of a registration go to "<event folder>/Registrations/<participant (id)>" - an existing
     * folder of the registration is reused
     */
    public function getFormsFileFolder(
        Forms_Model_Form|Forms_Model_FormResponse $record,
        Forms_Model_FormItem $item
    ): string {
        $registrationId = (string)$record->{Forms_Model_FormResponse::FLD_OWNER_ID};
        $registration = $this->_registrationsBeingSaved[$registrationId] ?? $this->get($registrationId);

        $existingDir = $this->_getParticipantFolder($registration);
        if (null !== $existingDir) {
            $participantFolder = basename($existingDir);
        } else {
            $participant = $registration->{EventManager_Model_Registration::FLD_PARTICIPANT};
            $name = $participant instanceof Tinebase_Record_Interface
                ? (string)self::computeContactNames($participant)['n_fileas']
                : '';
            $participantFolder = self::getParticipantFolderName($name, $registrationId);
        }

        $translation = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        return Tinebase_FileSystem::getInstance()->getApplicationBasePath('Filemanager') . '/folders/'
            . EventManager_Controller::ensureEventSubFolder(
                $registration->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID),
                ['/' . $translation->_('Registrations'), '/' . $participantFolder]
            );
    }

    public function isFormsFileAllowed(Tinebase_Model_TempFile $tempFile, Forms_Model_FormItem $item): bool
    {
        return EventManager_Controller::checkFileType($tempFile);
    }

    /**
     * the participant registered themselves: their registrant record (shared by all registrations of the event they
     * registered, see _resolveRegistrant()) takes over the data of the participant - empty values don't remove the
     * data the registrant gave in another registration of the event
     */
    protected function _syncSelfRegistrant(EventManager_Model_Registration $registration): void
    {
        $participant = $registration->{EventManager_Model_Registration::FLD_PARTICIPANT};
        $registrant = $registration->{EventManager_Model_Registration::FLD_REGISTRANT};
        if (
            $registration->{EventManager_Model_Registration::FLD_HAS_REGISTRANT}
            || !$participant instanceof EventManager_Model_Register_Contact
            || !$registrant instanceof EventManager_Model_Register_Contact
            || !$registrant->getId()
            || empty($participant->original_id)
            || $participant->original_id !== $registrant->original_id
        ) {
            return;
        }
        $stored = clone $registrant;
        $this->_copyContactData($registrant, $participant->toArray(), true);
        $this->_applyContactNames($registrant);
        if (!$this->_denormalizedDiff($registrant, $stored)->isEmpty()) {
            $registration->{EventManager_Model_Registration::FLD_REGISTRANT} =
                EventManager_Controller_Register_Contact::getInstance()->update($registrant);
        }
    }

    protected function _inspectAfterCreate($_createdRecord, Tinebase_Record_Interface $_record)
    {
        parent::_inspectAfterCreate($_createdRecord, $_record);
        if (!$this->_isAwaitingParentConsent($_record)) {
            $this->_processBookedOptionsAfterCreate($_record);
        }
        $this->_updateParentStatistics($_record, false, true);
        if ($this->_isAwaitingParentConsent($_record)) {
            // the guardian gets the consent email, the confirmation follows when the guardian confirmed
            return;
        }
        $template = $this->_getTemplate($_record);
        $this->_sendProcessEmailAfterCommit($_record, $template);
    }

    protected function _inspectAfterUpdate($_updatedRecord, $_record, $_oldRecord)
    {
        parent::_inspectAfterUpdate($_updatedRecord, $_record, $_oldRecord);

        $oldRegistrantId = $_oldRecord->getIdFromProperty(EventManager_Model_Registration::FLD_REGISTRANT);
        if ($oldRegistrantId !== $_updatedRecord->getIdFromProperty(EventManager_Model_Registration::FLD_REGISTRANT)) {
            $this->_deleteRegistrantIfUnused($oldRegistrantId);
        }

        // booked checkbox options take a place unless the registration awaits the parent consent
        $wasPending = $this->_isAwaitingParentConsent($_oldRecord);
        $isPending = $this->_isAwaitingParentConsent($_updatedRecord);
        if (!$wasPending && !$isPending) {
            $this->_processBookedOptionsAfterUpdate($_updatedRecord, $_oldRecord);
        } elseif ($wasPending && !$isPending) {
            $this->_processBookedOptionsAfterCreate($_updatedRecord);
        } elseif (!$wasPending && $isPending) {
            $this->_processBookedOptionsAfterDelete($_oldRecord);
        }

        $isDeregistration = $_updatedRecord->{EventManager_Model_Registration::FLD_STATUS} === '3'
            && $_oldRecord->{EventManager_Model_Registration::FLD_STATUS} !== '3';

        if ($isDeregistration) {
            // the answers are deleted (their places are free again), the uploaded files are kept in "Deregistered"
            if (
                !empty($_record->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS})
                || null !== $this->getFormResponse($_updatedRecord->getId())
            ) {
                $this->moveFilesToDeregistered($_record);
                $this->_deleteBookedOptions($_record);
            }
            if (!$wasPending) {
                $this->_sendProcessEmailAfterCommit($_record, 'SendDeregistrationEmail');
            }
        }

        // reactivated, or confirmed by the guardian: confirmation or waiting list email
        if (
            $_updatedRecord->{EventManager_Model_Registration::FLD_STATUS} !== "3"
            && !$isPending
            && ($_oldRecord->{EventManager_Model_Registration::FLD_STATUS} === "3" || $wasPending)
        ) {
            $template = $this->_getTemplate($_record);
            $this->_sendProcessEmailAfterCommit($_record, $template);
        }

        if (
            $_updatedRecord->{EventManager_Model_Registration::FLD_STATUS} === "1"
            && $_oldRecord->{EventManager_Model_Registration::FLD_STATUS} === "2"
        ) {
            $template = $this->_getTemplate($_record, true);
            $this->_sendProcessEmailAfterCommit($_record, $template);
        }

        $isReactivation = ($_oldRecord->{EventManager_Model_Registration::FLD_STATUS} === '3' || $wasPending)
            && $_updatedRecord->{EventManager_Model_Registration::FLD_STATUS} !== '3'
            && !$isPending;

        $this->_updateParentStatistics($_updatedRecord, true, $isReactivation);
    }

    /**
     * deletes registrations that awaited the parent consent for longer than PARENT_CONSENT_EXPIRY_DAYS
     * (scheduler task, see EventManager_Scheduler_Task::addDeleteExpiredParentConsentsTask)
     *
     * @return bool
     */
    public function deleteExpiredParentConsents(): bool
    {
        $days = max(1, (int) EventManager_Config::getInstance()->{EventManager_Config::PARENT_CONSENT_EXPIRY_DAYS});
        $assertAclUsage = $this->assertPublicUsage();
        try {
            $ids = $this->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                    ['field' => EventManager_Model_Registration::FLD_STATUS, 'operator' => 'equals',
                        'value' => EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT],
                    ['field' => 'creation_time', 'operator' => 'before',
                        'value' => Tinebase_DateTime::now()->subDay($days)],
                ]),
                null,
                false,
                true
            );
            if (!empty($ids)) {
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                    Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                        . ' Deleting ' . count($ids) . ' registrations awaiting the parent consent for more than '
                        . $days . ' days');
                }
                $this->delete($ids);
            }
        } finally {
            $assertAclUsage();
        }
        return true;
    }

    protected function _isAwaitingParentConsent($registration): bool
    {
        return $registration->{EventManager_Model_Registration::FLD_STATUS}
            === EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT;
    }

    /**
     * the registration of the event awaiting the consent of this guardian for this participant (the oldest one), see
     * _doProcessRegistration()
     *
     * the participant of a registration awaiting the consent has no contact yet (nothing goes into the addressbook
     * before the consent), so the duplicate check doesn't find it: the same participant has the same first and last
     * name (case and whitespace don't matter) and the same birthday - if the form asks for it, the other fields may be
     * entered differently by the minor and the guardian
     */
    protected function _findPendingParentConsent(
        string $eventId,
        string $guardianEmail,
        array $contactDetails
    ): ?EventManager_Model_Registration {
        $givenName = $this->_normalizeName($contactDetails['n_given'] ?? null);
        $familyName = $this->_normalizeName($contactDetails['n_family'] ?? null);
        if ($givenName === '' || $familyName === '' || $guardianEmail === '') {
            return null;
        }
        $bday = $this->_getDateString($contactDetails['bday'] ?? null);

        $pendingIds = $this->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                [
                    TMFA::FIELD => EventManager_Model_Registration::FLD_EVENT_ID,
                    TMFA::OPERATOR => TMFA::OP_EQUALS,
                    TMFA::VALUE => $eventId,
                ],
                [
                    TMFA::FIELD => EventManager_Model_Registration::FLD_STATUS,
                    TMFA::OPERATOR => TMFA::OP_EQUALS,
                    TMFA::VALUE => EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT,
                ],
            ]),
            new Tinebase_Model_Pagination(['sort' => 'creation_time', 'dir' => 'ASC']),
            false,
            true
        );
        if (empty($pendingIds)) {
            return null;
        }

        $rcController = EventManager_Controller_Register_Contact::getInstance();
        $restore = $rcController->assertPublicUsage();
        try {
            $participants = $rcController->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Register_Contact::class, [
                    [
                        TMFA::FIELD => EventManager_Model_Register_Contact::FLD_REGISTRATION_ID,
                        TMFA::OPERATOR => 'in',
                        TMFA::VALUE => $pendingIds,
                    ],
                    [
                        TMFA::FIELD => EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE,
                        TMFA::OPERATOR => TMFA::OP_EQUALS,
                        TMFA::VALUE => EventManager_Model_Registration::FLD_PARTICIPANT,
                    ],
                ])
            );
        } finally {
            $restore();
        }

        foreach ($pendingIds as $registrationId) {
            $participant = $participants->find(
                EventManager_Model_Register_Contact::FLD_REGISTRATION_ID,
                $registrationId
            );
            if (
                !$participant
                || $this->_normalizeName($participant->n_given) !== $givenName
                || $this->_normalizeName($participant->n_family) !== $familyName
                || ($bday !== null && $this->_getDateString($participant->bday) !== $bday)
            ) {
                continue;
            }
            $registration = $this->get($registrationId);
            try {
                $this->_assertRegistrationAccess($registration, $guardianEmail, $eventId);
            } catch (Tinebase_Exception_AccessDenied) {
                // awaits the consent of another guardian
                continue;
            }
            return $registration;
        }
        return null;
    }

    /**
     * the guardian completes a registration awaiting the consent (consent link, see _findPendingParentConsent()), but
     * registered the participant already (e.g. with the own registration link, the consent link was used later): the
     * same participant can't be registered twice (see _getDuplicateFilter()) - the registration awaiting the consent
     * is deleted, the existing one gets the data of the form
     *
     * @return EventManager_Model_Register_Contact the participant of the registration to complete / update
     */
    protected function _replacePendingByRegistrationOfParticipant(
        EventManager_Model_Register_Contact $participant,
        Addressbook_Model_Contact $participantContact,
        string $guardianEmail
    ): EventManager_Model_Register_Contact {
        if (!empty($participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID})) {
            // linked to the contact already: no registration awaiting the consent
            return $participant;
        }
        $pendingRegistration = $this->get($participant->{EventManager_Model_Register_Contact::FLD_REGISTRATION_ID});
        if (!$this->_isAwaitingParentConsent($pendingRegistration)) {
            return $participant;
        }
        $eventId = (string) $pendingRegistration->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID);

        // the participant of the registration awaiting the consent has no contact (yet): not found here
        $existingId = $this->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                [
                    TMFA::FIELD => EventManager_Model_Registration::FLD_EVENT_ID,
                    TMFA::OPERATOR => TMFA::OP_EQUALS,
                    TMFA::VALUE => $eventId,
                ],
                [
                    TMFA::FIELD => EventManager_Model_Registration::FLD_PARTICIPANT,
                    TMFA::OPERATOR => 'definedBy',
                    TMFA::VALUE => [
                        [
                            TMFA::FIELD    => EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE,
                            TMFA::OPERATOR => TMFA::OP_EQUALS,
                            TMFA::VALUE    => EventManager_Model_Registration::FLD_PARTICIPANT,
                        ],
                        [
                            TMFA::FIELD    => EventManager_Model_Register_Contact::FLD_ORIGINAL_ID,
                            TMFA::OPERATOR => TMFA::OP_EQUALS,
                            TMFA::VALUE    => $participantContact->getId(),
                        ],
                    ],
                ],
            ]),
            new Tinebase_Model_Pagination(['sort' => 'creation_time', 'dir' => 'ASC', 'limit' => 1]),
            false,
            true
        )[0] ?? null;
        if (!$existingId) {
            return $participant;
        }
        try {
            $this->_assertRegistrationAccess($this->get($existingId), $guardianEmail, $eventId);
        } catch (Tinebase_Exception_AccessDenied) {
            // registered by someone else: the duplicate check refuses it
            return $participant;
        }

        $this->delete([$pendingRegistration->getId()]);
        return $this->getOrCreateRegisterContact(
            [EventManager_Model_Register_Contact::FLD_REGISTRATION_ID => $existingId],
            EventManager_Model_Registration::FLD_PARTICIPANT
        );
    }

    private function _normalizeName($name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $name)));
    }

    /**
     * @return string|null the date as Y-m-d (e.g. of a birthday)
     */
    private function _getDateString($value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value, $matches)) {
            return $matches[0];
        }
        try {
            return (new DateTime($value))->format('Y-m-d');
        } catch (Exception) {
            return $value;
        }
    }

    public function delete($_ids)
    {
        if ($_ids instanceof Tinebase_Record_RecordSet) {
            $_ids = $_ids->getArrayOfIds();
        }
        $_ids = (array) $_ids;

        foreach ($_ids as $id) {
            $registration = $this->get($id);
            // no deregistration email for cancelled registrations and drafts awaiting the parent consent
            if (
                $registration->{EventManager_Model_Registration::FLD_STATUS} !== '3'
                && !$this->_isAwaitingParentConsent($registration)
            ) {
                try {
                    $this->_notificationDataBeforeDelete[$id] = [
                        'recipients'  => $this->_getNotificationRecipients($registration),
                        'participant' => $registration->{EventManager_Model_Registration::FLD_PARTICIPANT}
                            ? clone $registration->{EventManager_Model_Registration::FLD_PARTICIPANT}
                            : null,
                        'registrant'  => $registration->{EventManager_Model_Registration::FLD_REGISTRANT}
                            ? clone $registration->{EventManager_Model_Registration::FLD_REGISTRANT}
                            : null,
                    ];
                } catch (Exception $e) {
                    Tinebase_Exception::log($e);
                }
            }
        }
        return parent::delete($_ids);
    }

    /**
     * the files are moved to "Deregistered" before the answers (dependent record) are deleted - the folder of the
     * files is found by the file answers
     */
    protected function _deleteRecord(Tinebase_Record_Interface $_record)
    {
        $this->moveFilesToDeregistered($_record);
        parent::_deleteRecord($_record);
    }

    protected function _inspectAfterDelete($_record)
    {
        parent::_inspectAfterDelete($_record);
        if (!$this->_isAwaitingParentConsent($_record)) {
            $this->_processBookedOptionsAfterDelete($_record);
        }

        $id = $_record->getId();
        $notificationData = $this->_notificationDataBeforeDelete[$id] ?? null;
        unset($this->_notificationDataBeforeDelete[$id]);

        if ($notificationData !== null) {
            $this->_sendProcessEmailAfterCommit($_record, 'SendDeregistrationEmail', $notificationData);
        }
        $this->_deleteRegistrantIfUnused($_record->getIdFromProperty(EventManager_Model_Registration::FLD_REGISTRANT));
        $this->_updateParentStatistics($_record, false, false);
    }

    public function _deleteBookedOptions($_record)
    {
        $_record->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS} = null;
        // [] deletes the dependent record (null keeps it)
        $_record->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = [];
        $this->update($_record);
    }

    private function _normalizeBookedOptions(EventManager_Model_Registration $registration): void
    {
        $bookedOptions = $registration->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS};
        if (!$bookedOptions) {
            return;
        }
        foreach ($bookedOptions as $bo) {
            $cfg = $bo->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG};
            if ($cfg instanceof Tinebase_Record_Interface || $cfg === null || is_scalar($cfg)) {
                continue;
            }
            $class = $bo->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG_CLASS};
            if (!$class || !in_array($class, self::SELECTION_CLASS_BY_OPTION_CLASS, true)) {
                $optionId = $this->_getOptionId($bo);
                $option = $optionId ? EventManager_Controller_Option::getInstance()->get($optionId) : null;
                $class = $option
                    ? (self::SELECTION_CLASS_BY_OPTION_CLASS[$option
                        ->{EventManager_Model_Option::FLD_OPTION_CONFIG_CLASS}] ?? null)
                    : null;
            }
            if (!$class) {
                $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
                throw EventManager_Controller::userError(
                    $translate->_('This option cannot be booked. Please remove it from the booked options.')
                );
            }
            $bo->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG_CLASS} = $class;
            $bo->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG} = new $class((array) $cfg, true);
        }
    }

    /**
     * the mail goes out after the commit: a rolled back transaction (e.g. a database conflict, the request runs again)
     * must not have sent a mail
     */
    protected function _sendProcessEmailAfterCommit($_record, $template, ?array $preloaded = null): void
    {
        $record = clone $_record;
        Tinebase_TransactionManager::getInstance()->registerAfterCommitCallback(
            fn() => $this->_sendProcessEmail($record, $template, $preloaded)
        );
    }

    public function _sendProcessEmail($_record, $template, ?array $preloaded = null)
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            $recipients = $preloaded['recipients'] ?? $this->_getNotificationRecipients($_record);
            if (empty($recipients['to'])) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                    . ' No recipient with an email address for registration ' . $_record->getId());
                return;
            }

            $event = EventManager_Controller_Event::getInstance()
                ->get($_record->{EventManager_Model_Registration::FLD_EVENT_ID});
            $eventName = EventManager_Controller_Event::getInstance()->getEventName($event);

            $this->_sendMessageWithTemplate($template, [
                'link'        => Tinebase_Core::getUrl() . '/EventManager/view/events',
                'contact'     => $recipients['to'],
                'cc'          => $recipients['cc'],
                'email'       => $recipients['to']->email,
                'participant' => $preloaded['participant']
                    ?? $_record->{EventManager_Model_Registration::FLD_PARTICIPANT},
                'registrant'  => $preloaded['registrant']
                    ?? $_record->{EventManager_Model_Registration::FLD_REGISTRANT},
                'event'       => $event,
                'eventName'   => $eventName,
            ]);
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
        } finally {
            $assertAclUsage();
        }
    }

    private function _getNotificationContact($registerContact): ?Addressbook_Model_Contact
    {
        if (!$registerContact instanceof Tinebase_Record_Interface) {
            return null;
        }

        $email = trim((string)($registerContact->email ?? ''));
        if ($email === '') {
            return null;
        }

        $given  = trim((string)($registerContact->n_given ?? ''));
        $family = trim((string)($registerContact->n_family ?? ''));

        return new Addressbook_Model_Contact([
            'salutation' => $registerContact->salutation ?? null,
            'n_given'    => $given,
            'n_family'   => $family,
            'n_fn'       => trim($given . ' ' . $family),
            'email'      => $email,
        ], true);
    }

    private function _getNotificationRecipients( $_record): array
    {
        $participant = $this->_getNotificationContact(
            $_record->{EventManager_Model_Registration::FLD_PARTICIPANT}
        );
        $registrant = null;
        if ($_record->{EventManager_Model_Registration::FLD_HAS_REGISTRANT}) {
            $registrant = $_record->{EventManager_Model_Registration::FLD_REGISTRANT};
            // the registrant is shared by the registrations of the event, the registration only references it: in the
            // record of the create / update hooks it is just its id
            if (is_scalar($registrant) && '' !== (string) $registrant) {
                $registrant = $this->_getRegisterContact((string) $registrant);
            }
            $registrant = $this->_getNotificationContact($registrant);
        }

        $cp = $_record->{EventManager_Model_Registration::FLD_COMMUNICATION_PREFERENCE};
        $cp = (string) ($cp instanceof Tinebase_Record_Interface ? $cp->getId() : $cp);

        $records = EventManager_Config::getInstance()
            ->get(EventManager_Config::REGISTRATION_COMMUNICATION_PREFERENCE)->records;
        $commRegistrant              = (string) $records->getById('2')->getId();
        $commParticipantCcRegistrant = (string) $records->getById('3')->getId();

        if (!$registrant) {
            $cp = '';
        }

        switch ($cp) {
            case $commRegistrant:
                $to = $registrant;
                $cc = null;
                break;
            case $commParticipantCcRegistrant:
                $to = $participant;
                $cc = $registrant;
                break;
            default:
                $to = $participant;
                $cc = null;
        }

        if (!$to) {
            $to = $participant ?: $registrant;
            $cc = null;
        }

        return [
            'to' => $to,
            'cc' => $cc ? [$cc] : [],
        ];
    }

    public function _getTemplate($_record, $sendConfirmationEmail = false)
    {
        $event = EventManager_Controller_Event::getInstance()
            ->get($_record->{EventManager_Model_Registration::FLD_EVENT_ID});
        $today = Tinebase_DateTime::today();
        if (!$sendConfirmationEmail) {
            $unlimited = (bool) $event->{EventManager_Model_Event::FLD_UNLIMITED_PLACES};
            if (
                !$unlimited
                && $event->{EventManager_Model_Event::FLD_AVAILABLE_PLACES} < 1
            ) {
                $template = 'SendWaitingListEmail';
            } elseif (
                $event->{EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL}
                && $event->{EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL} < $today
            ) {
                $template = 'SendWaitingListAfterRegDayEmail';
            } else {
                $template = 'SendConfirmationEmail';
            }
        } else {
            $template = 'SendConfirmationEmail';
        }
        return $template;
    }

    /**
     * add one record
     *
     * @param   Tinebase_Record_Interface $_record
     * @param   boolean $_duplicateCheck
     * @return  T
     * @throws  Tinebase_Exception_AccessDenied
     */
    public function create(Tinebase_Record_Interface $_record, $_duplicateCheck = true)
    {
        $registrationDate = $_record->{EventManager_Model_Registration::FLD_REGISTRATION_DATE};
        if (empty($registrationDate)) {
            $_record->{EventManager_Model_Registration::FLD_REGISTRATION_DATE} = Tinebase_DateTime::now();
        }

        try {
            $participant = $_record->{EventManager_Model_Registration::FLD_PARTICIPANT};
            $registrant = $_record->{EventManager_Model_Registration::FLD_REGISTRANT};
            if (
                !$_record->{EventManager_Model_Registration::FLD_HAS_REGISTRANT}
                && $participant instanceof EventManager_Model_Register_Contact
                && $registrant instanceof EventManager_Model_Register_Contact
                && !empty($participant->original_id)
                && empty($registrant->original_id)
            ) {
                $registrant->original_id = $participant->original_id;
            }
            return parent::create($_record, $_duplicateCheck);
        } catch (Tinebase_Exception_Duplicate $ted) {
            $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
            throw EventManager_Controller::userError(
                $translate->_('It is not possible to add the same participant multiple times')
            );
        }
    }

    /**
     * update one record
     *
     * @param   Tinebase_Record_Interface $_record
     * @param   boolean $_duplicateCheck
     * @param   boolean $_updateDeleted
     * @return  T
     * @throws  Tinebase_Exception_AccessDenied
     *
     */
    public function update(Tinebase_Record_Interface $_record, $_duplicateCheck = true, $_updateDeleted = false)
    {
        try {
            return parent::update($_record, $_duplicateCheck, $_updateDeleted);
        } catch (Tinebase_Exception_Duplicate $ted) {
            $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
            throw EventManager_Controller::userError(
                $translate->_('It is not possible to add the same participant multiple times')
            );
        }
    }

    public function _updateParentStatistics(
        EventManager_Model_Registration $_record,
        bool $is_update = false,
        bool $assignWaitingList = false
    ): void {
        $eventId = (string) $_record->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID);
        $registrationId = $assignWaitingList ? $_record->getId() : null;

        Tinebase_TransactionManager::getInstance()->registerOnCommitCallback(
            function () use ($eventId, $registrationId, $is_update) {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                    Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                        . ' Updating parent statistics (registration: ' . ($registrationId ?? '-') . ')');
                }
                EventManager_Controller_Event::getInstance()
                    ->updateStatistics($eventId, $registrationId, $is_update);
            }
        );
    }

    public function _handleRegistrationFileUpload(EventManager_Model_Registration $_registration)
    {
        if (!$_registration->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS}) {
            return;
        }

        foreach ($_registration->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS} as $booked_option) {
            if (
                $booked_option->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG_CLASS}
                !== EventManager_Model_Selections_File::class
            ) {
                continue;
            }

            $file_acknowledgement = $booked_option->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG}
                ->{EventManager_Model_Selections_File::FLD_FILE_ACKNOWLEDGMENT} ?? false;

            if ($file_acknowledgement) {
                // User acknowledged the document, no file upload needed
                continue;
            }

            $node_id = $booked_option->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG}
                ->{EventManager_Model_Selections_File::FLD_NODE_ID};

            if (!is_string($node_id)) {
                continue;
            }

            try {
                Tinebase_FileSystem::getInstance()->get($node_id);
                $booked_option->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG}
                    ->{EventManager_Model_Selections_File::FLD_FILE_UPLOAD} = true;
            } catch (Tinebase_Exception_NotFound $e) {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                    Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                        . ' First time uploading file, so it will not be found: ' . $e->getMessage());
                }

                $file_name = $booked_option->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG}
                    ->{EventManager_Model_Selections_File::FLD_FILE_NAME};

                $event_id = $_registration->{EventManager_Model_Registration::FLD_EVENT_ID};

                // reuse existing folder (also keeps folders of older registrations without suffix),
                // otherwise name it from the participant + registration id
                $existingDir = $this->_getParticipantFolder($_registration);
                $participantRecord = $_registration->{EventManager_Model_Registration::FLD_PARTICIPANT};
                if ($existingDir !== null) {
                    $participant_name = basename($existingDir);
                } else {
                    $name = $participantRecord instanceof Tinebase_Record_Interface
                        ? (string) self::computeContactNames($participantRecord)['n_fileas']
                        : '';
                    $participant_name = self::getParticipantFolderName($name, (string) $_registration->getId());
                }

                $translation = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
                $folder_path = ['/' . $translation->_('Registrations'), "/$participant_name"];

                $result = EventManager_Controller::processFileUpload($node_id, $file_name, $event_id, $folder_path);

                // necessary to update nodeId to match id from tree_nodes and not temp file
                if ($result === false) {
                    throw new Tinebase_Exception_UnexpectedValue('Could not store uploaded file ' . $file_name);
                }

                $booked_option->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG}
                    ->{EventManager_Model_Selections_File::FLD_NODE_ID} = $result->getId();
                $booked_option->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG}
                    ->{EventManager_Model_Selections_File::FLD_FILE_UPLOAD} = true;
            }
        }
    }

    /**
     * Updates checkbox option places (booked/available counts)
     *
     * @param EventManager_Model_BookedOption $bookedOption
     * @param int $increment +1 to book, -1 to unbook
     * @return void
     */
    protected function _updateCheckboxOptionPlaces(
        EventManager_Model_BookedOption $bookedOption,
        int $increment
    ): void {
        $optionId = $this->_getOptionId($bookedOption);
        if (!$optionId) {
            return;
        }

        try {
            $option = EventManager_Controller_Option::getInstance()->get($optionId);

            if (
                $option->{EventManager_Model_Option::FLD_OPTION_CONFIG_CLASS}
                !== EventManager_Model_CheckboxOption::class
            ) {
                return;
            }
            $optionConfig = $option->{EventManager_Model_Option::FLD_OPTION_CONFIG};
            if (!$optionConfig) {
                return;
            }

            $bookedRaw = $optionConfig->{EventManager_Model_CheckboxOption::FLD_BOOKED_PLACES};
            $availableRaw = $optionConfig->{EventManager_Model_CheckboxOption::FLD_AVAILABLE_PLACES};
            $booked = ($bookedRaw === null || $bookedRaw === '') ? 0 : (int) $bookedRaw;
            $newBooked = max(0, $booked + $increment);
            $delta = $newBooked - $booked;

            if ($delta === 0) {
                return;
            }

            $optionConfig->{EventManager_Model_CheckboxOption::FLD_BOOKED_PLACES} = $newBooked;

            $totalRaw = $optionConfig->{EventManager_Model_CheckboxOption::FLD_TOTAL_PLACES};
            if ($totalRaw !== null && $totalRaw !== '') {
                $optionConfig->{EventManager_Model_CheckboxOption::FLD_AVAILABLE_PLACES}
                    = (int) $totalRaw - $newBooked;
            } elseif ($availableRaw !== null && $availableRaw !== '') {
                $optionConfig->{EventManager_Model_CheckboxOption::FLD_AVAILABLE_PLACES}
                    = (int) $availableRaw - $delta;
            }

            EventManager_Controller_Option::getInstance()->update($option);
        } catch (Tinebase_Exception_NotFound $tenf) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Option not found: ' . $tenf->getMessage());
            }
        }
    }

    /**
     * Processes booked options after registration creation
     * Books all checkbox options that are marked as booked
     *
     * @param EventManager_Model_Registration $registration
     * @return void
     */
    protected function _processBookedOptionsAfterCreate(EventManager_Model_Registration $registration): void
    {
        foreach ($registration->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS} ?: [] as $bookedOption) {
            if ($this->_isBookedCheckbox($bookedOption)) {
                $this->_updateCheckboxOptionPlaces($bookedOption, 1);
            }
        }
    }

    /**
     * Processes booked options after registration update
     * Handles booking changes, new bookings, and removed bookings
     *
     * @param EventManager_Model_Registration $updatedRecord
     * @param EventManager_Model_Registration $oldRecord
     * @return void
     */
    protected function _processBookedOptionsAfterUpdate(
        EventManager_Model_Registration $updatedRecord,
        EventManager_Model_Registration $oldRecord
    ): void {
        $newOptions = $updatedRecord->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS} ?: [];
        $oldOptions = $oldRecord->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS} ?: [];
        $processedOldOptionIds = [];

        foreach ($newOptions as $bookedOption) {
            $optionId = $this->_getOptionId($bookedOption);
            if (!$optionId) {
                continue;
            }

            $oldBookedOption = $this->_findBookedOptionById($oldOptions, $optionId);
            if ($oldBookedOption) {
                $processedOldOptionIds[$optionId] = true;
                $this->_handleBookingStatusChange($bookedOption, $oldBookedOption);
            } elseif ($this->_isBookedCheckbox($bookedOption)) {
                $this->_updateCheckboxOptionPlaces($bookedOption, 1);
            }
        }

        foreach ($oldOptions as $oldBookedOption) {
            $optionId = $this->_getOptionId($oldBookedOption);
            if (
                $optionId
                && !isset($processedOldOptionIds[$optionId])
                && $this->_isBookedCheckbox($oldBookedOption)
            ) {
                $this->_updateCheckboxOptionPlaces($oldBookedOption, -1);
            }
        }
    }

    /**
     * Finds a booked option by option ID
     *
     * @param Tinebase_Record_RecordSet|array|null $bookedOptions
     * @param string $optionId
     * @return EventManager_Model_BookedOption|null
     */
    protected function _findBookedOptionById($bookedOptions, string $optionId): ?EventManager_Model_BookedOption
    {
        foreach ($bookedOptions ?: [] as $bookedOption) {
            if ($this->_getOptionId($bookedOption) === $optionId) {
                return $bookedOption;
            }
        }
        return null;
    }

    /**
     * Handles booking status changes between old and new booked options
     *
     * @param EventManager_Model_BookedOption $newBookedOption
     * @param EventManager_Model_BookedOption $oldBookedOption
     * @return void
     */
    protected function _handleBookingStatusChange(
        EventManager_Model_BookedOption $newBookedOption,
        EventManager_Model_BookedOption $oldBookedOption
    ): void {
        $oldBooked = $this->_isBookedCheckbox($oldBookedOption);
        $newBooked = $this->_isBookedCheckbox($newBookedOption);

        if ($oldBooked !== $newBooked) {
            $this->_updateCheckboxOptionPlaces($newBookedOption, $newBooked ? 1 : -1);
        }
    }

    private function _isBookedCheckbox($bookedOption): bool
    {
        if (!$bookedOption instanceof EventManager_Model_BookedOption) {
            return false;
        }
        if (
            $bookedOption->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG_CLASS}
            !== EventManager_Model_Selections_Checkbox::class
        ) {
            return false;
        }
        $config = $bookedOption->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG};
        if (!$config) {
            return false;
        }
        $booked = is_array($config)
            ? ($config[EventManager_Model_Selections_Checkbox::FLD_BOOKED] ?? false)
            : $config->{EventManager_Model_Selections_Checkbox::FLD_BOOKED};

        return filter_var($booked, FILTER_VALIDATE_BOOLEAN);
    }

    private function _getOptionId($bookedOption): ?string
    {
        $option = $bookedOption->{EventManager_Model_BookedOption::FLD_OPTION};
        $id = is_object($option) ? $option->getId() : $option;
        return empty($id) ? null : (string) $id;
    }

    /**
     * Processes booked options after registration deletion
     * Unbooks all checkbox options
     *
     * @param EventManager_Model_Registration $record
     * @return void
     */
    protected function _processBookedOptionsAfterDelete(EventManager_Model_Registration $record): void
    {
        foreach ($record->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS} ?: [] as $bookedOption) {
            if ($this->_isBookedCheckbox($bookedOption)) {
                $this->_updateCheckboxOptionPlaces($bookedOption, -1);
            }
        }
    }

    public const PARTICIPANT_FOLDER_ID_LENGTH = 6;
    public static function getParticipantFolderName(string $participantName, string $registrationId): string
    {
        $name = trim(str_replace('/', '-', $participantName)) ?: 'participant';
        $suffix = substr($registrationId, 0, self::PARTICIPANT_FOLDER_ID_LENGTH);
        return $suffix === '' ? $name : $name . ' (' . $suffix . ')';
    }

    /**
     * the folder (relative to the shared folders of the Filemanager) of the uploaded files of the registration
     */
    private function _getParticipantFolder(EventManager_Model_Registration $registration): ?string
    {
        $fs = Tinebase_FileSystem::getInstance();
        $nodeIds = [];
        $response = $registration->getId() ? $this->getFormResponse($registration->getId()) : null;
        foreach ($response?->{Forms_Model_FormResponse::FLD_ANSWERS} ?? [] as $answer) {
            $nodeIds[] = $answer->{Forms_Model_Answer::FLD_VALUE_NODE_ID};
        }
        foreach ($registration->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS} ?: [] as $bookedOption) {
            if (
                $bookedOption->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG_CLASS}
                === EventManager_Model_Selections_File::class
            ) {
                $nodeIds[] = self::_configNodeId(
                    $bookedOption->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG}
                );
            }
        }

        foreach ($nodeIds as $nodeId) {
            if (!is_string($nodeId) || $nodeId === '') {
                continue;
            }
            try {
                $path = $fs->getPathOfNode($nodeId, true);
            } catch (Tinebase_Exception_NotFound $tenf) {
                continue; // e.g. still a temp file
            }
            $relative = explode('folders/', $path, 2)[1] ?? null;
            if ($relative) {
                return dirname($relative);
            }
        }
        return null;
    }

    public function moveFilesToDeregistered(EventManager_Model_Registration $registration): void
    {
        $participantDir = $this->_getParticipantFolder($registration);
        if ($participantDir === null) {
            return;
        }

        $translation = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        $deregisteredName = $translation->_('Deregistered');
        if (basename(dirname($participantDir)) === $deregisteredName) {
            return; // already moved
        }
        $deregisteredDir = dirname($participantDir) . '/' . $deregisteredName;

        // FS layer on purpose: runs after the token check, the anonymous user has no delete grant
        $fs = Tinebase_FileSystem::getInstance();
        $prefix = $fs->getApplicationBasePath('Filemanager') . '/folders/';

        try {
            if (!$fs->isDir($prefix . $deregisteredDir)) {
                $fs->mkdir($prefix . $deregisteredDir);
            }

            $base = $deregisteredDir . '/' . basename($participantDir);
            $target = $base;
            for ($i = 2; $fs->fileExists($prefix . $target); $i++) {
                $target = $base . ' (' . $i . ')';
            }

            if (false === $fs->rename($prefix . $participantDir, $prefix . $target)) {
                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                    . ' Could not move ' . $participantDir . ' to ' . $target);
            }
            // rename() only drops the folder's own path from the stat cache - the cached paths of the
            // files inside still resolve to the moved nodes, so a new upload with the same name into
            // a new "<Registrations>/<participant>" folder would overwrite the moved file instead
            $fs->clearStatCache();
        } catch (Exception $e) {
            if (Tinebase_Exception::isDbTransactionRetryable($e)) {
                // the database rolled back the whole transaction: the deregistration has to run again
                throw $e;
            }
            // never block a deregistration because of the files
            Tinebase_Exception::log($e);
        }
    }

    public function publicApiGetFile($node_id): \Laminas\Diactoros\Response
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            $node_id = (string) $node_id;
            $eventId = (string) ($_GET['eventId'] ?? '');
            $registrationId = (string) ($_GET['registrationId'] ?? '');

            if ($registrationId !== '') {
                $email = $this->_getEmailFromToken((string) ($_GET['token'] ?? ''));
                $registration = $this->get($registrationId);
                $this->_assertRegistrationAccess($registration, $email, $eventId !== '' ? $eventId : null);
                if (!$this->_registrationReferencesNode($registration, $node_id)) {
                    throw new Tinebase_Exception_AccessDenied('File does not belong to this registration');
                }
            } elseif ($eventId !== '') {
                if (!$this->_eventFormReferencesNode($eventId, $node_id)) {
                    throw new Tinebase_Exception_AccessDenied('File does not belong to this event');
                }
            } else {
                throw new Tinebase_Exception_AccessDenied('File access requires an event or registration');
            }

            $file_system = Tinebase_FileSystem::getInstance();
            $file = $file_system->get($node_id);
            $this->_assertNotBlockedByAvScan($file);

            // streamed, with the name of the file - content type and name are supplied by the (anonymous) uploader:
            // never rendered by the browser (attachment, nosniff)
            $response = $file_system->getDownloadResponse($file);
        } catch (Tinebase_Exception_NotFound $tenf) {
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($tenf->getMessage()));
        } catch (Tinebase_Exception_Record_NotAllowed $terna) {
            $response = new \Laminas\Diactoros\Response('php://memory', 401, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($terna->getMessage()));
        } catch (EventManager_Exception_AvScan $e) {
            // with the reason: the registration page tells the visitor why (e.g. a registrant whose upload was
            // quarantined)
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['message' => $e->getMessage(), 'reason' => $e->getReason()]));
        } catch (Tinebase_Exception_AccessDenied $e) {
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($e->getMessage()));
        } catch (Tinebase_Exception_SystemGeneric $tesg) {
            Tinebase_Exception::log($tesg);
            $response = new \Laminas\Diactoros\Response('php://memory', 500, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode('File access failed'));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    /**
     * the error of a public request: the message, and the errors per question for answers the server didn't accept
     */
    protected static function _getErrorData(Throwable $e): array
    {
        $data = ['error' => $e->getMessage()];
        if ($e instanceof Forms_Exception_Validation) {
            $data['errors'] = $e->getErrors();
        }
        return $data;
    }

    public function publicApiPostRegistration($event_id): \Laminas\Diactoros\Response
    {
        $assertAclUsage = $this->assertPublicUsage();

        try {
            $request = json_decode(Tinebase_Core::get(Tinebase_Core::REQUEST)->getContent(), true);

            $email = $this->_getEmailFromToken((string) ($request['token'] ?? ''));
            // no registrations for draft events
            EventManager_Controller_Event::getInstance()->getPublicEvent((string) $event_id);
            $request['eventId'] = $event_id;

            $registration = $this->_processRegistration($request, $event_id, false, $email);

            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($registration->toArray()));
        } catch (Tinebase_Exception_AccessDenied $tead) {
            Tinebase_Exception::log($tead);
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => $tead->getMessage()]));
        } catch (Tinebase_Exception_SystemGeneric $tesg) {
            Tinebase_Exception::log($tesg);
            $response = new \Laminas\Diactoros\Response('php://memory', 422, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(self::_getErrorData($tesg)));
        } catch (Tinebase_Exception_Record_Validation $terv) {
            Tinebase_Exception::log($terv);
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($terv->getMessage()));
        } catch (Tinebase_Exception_NotFound $tenf) {
            Tinebase_Exception::log($tenf);
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($tenf->getMessage()));
        } catch (Tinebase_Exception_Record_NotAllowed $terna) {
            Tinebase_Exception::log($terna);
            $response = new \Laminas\Diactoros\Response('php://memory', 401, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($terna->getMessage()));
        } catch (Tinebase_Exception_ConcurrencyConflict $tecc) {
            Tinebase_Exception::log($tecc);
            $response = new \Laminas\Diactoros\Response('php://memory', 409, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($tecc->getMessage()));
        } catch (Tinebase_Exception_Duplicate $ted) {
            // the same participant twice: no error of tine, not for Sentry
            Tinebase_Exception::logExceptionToLogger($ted);
            $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
            $response = new \Laminas\Diactoros\Response('php://memory', 422, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode([
                'error' => $translate->_('It is not possible to add the same participant multiple times'),
            ]));
        } catch (Throwable $t) {
            Tinebase_Exception::log($t);
            $response = new \Laminas\Diactoros\Response('php://memory', 500, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => 'Registration failed']));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    /**
     * @param bool $awaitingParentConsent creates the registration of a minor with the status
     *        STATUS_AWAITING_PARENT_CONSENT (parent consent request) - the guardian completes it later
     */
    private function _processRegistration(
        array $request,
        $event_id,
        bool $parentConsentGiven,
        string $verifiedEmail,
        bool $awaitingParentConsent = false
    ) {
        $tm = Tinebase_TransactionManager::getInstance();
        // concurrent registrations (e.g. booking the same places) can end in a deadlock / snapshot conflict: the
        // registration is processed again from the request
        return $tm->retryOnDbConflict(function () use (
            $tm,
            $request,
            $event_id,
            $parentConsentGiven,
            $verifiedEmail,
            $awaitingParentConsent
        ) {
            $transactionId = $tm->startTransaction(Tinebase_Core::getDb());
            try {
                $this->_lockEventForRegistration((string) $event_id);
                $registration = $this->_doProcessRegistration(
                    $request,
                    $event_id,
                    $parentConsentGiven,
                    $verifiedEmail,
                    $awaitingParentConsent
                );
                $tm->commitTransaction($transactionId);
                return $registration;
            } catch (Tinebase_Exception_Duplicate $ted) {
                $tm->rollBack();
                // the same participant twice: no error of tine, not for Sentry
                Tinebase_Exception::logExceptionToLogger($ted);
                $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
                throw EventManager_Controller::userError(
                    $translate->_('It is not possible to add the same participant multiple times')
                );
            } catch (Throwable $t) {
                $tm->rollBack();
                throw $t;
            }
        });
    }

    /**
     * the public requests of an event run one after the other: the booked places of the event and of the choices of
     * its form are counted in php. Without snapshot isolation (MySQL 8, MariaDB < 11.6) the database raises no
     * conflict, a registration committed meanwhile would get lost.
     *
     * The first statement of the transaction: its snapshot is taken after the lock, so it sees what the request before
     * committed.
     */
    protected function _lockEventForRegistration(string $eventId): void
    {
        $db = Tinebase_Core::getDb();
        $db->fetchOne($db->select()
            ->forUpdate()
            ->from(SQL_TABLE_PREFIX . 'eventmanager_event', ['id'])
            ->where($db->quoteIdentifier('id') . ' = ?', $eventId));
    }

    private function _doProcessRegistration(
        array $request,
        $event_id,
        bool $parentConsentGiven,
        string $verifiedEmail,
        bool $awaitingParentConsent = false
    ) {
        $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);

        $isOnBehalf = $this->_resolveIsOnBehalf($request);

        $request['contactDetails'] = is_array($request['contactDetails'] ?? null) ? $request['contactDetails'] : [];
        $request['registrantDetails'] = is_array($request['registrantDetails'] ?? null)
            ? $request['registrantDetails']
            : [];
        $requestedRegistrationId = (string) ($request['contactDetails']['registration_id'] ?? '');

        // only the fields the form of the event shows - nothing else of a contact is written by the public
        $event = EventManager_Controller_Event::getInstance()->get($event_id);

        // "Dependants": the registrant registers another person (e.g. a parent the child) - existing registrations
        // (e.g. from before the setting was changed) can still be updated
        $registersDependants = $this->_registersDependants($event);
        if ($registersDependants && !$isOnBehalf && $requestedRegistrationId === '') {
            throw EventManager_Controller::userError($translate->_(
                'For this event, participants can only be registered by another person (e.g. children by their parents).'
            ));
        }
        $request['contactDetails'] = EventManager_Model_ContactFields::filterRequestData(
            $request['contactDetails'],
            $event->{EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS}
        );
        $request['registrantDetails'] = EventManager_Model_ContactFields::filterRequestData(
            $request['registrantDetails'],
            $event->{EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS}
        );

        if ($isOnBehalf) {
            $request['registrantDetails']['email'] = $verifiedEmail;
        } else {
            $request['contactDetails']['email'] = $verifiedEmail;
        }

        if ($requestedRegistrationId === '' && $isOnBehalf) {
            // the participant may await the consent of this guardian already (e.g. the minor asked for the consent,
            // then the guardian registers the minor with an own registration link - or the minor asks again): that
            // registration is completed instead of registering the participant a second time
            $pendingRegistration = $this->_findPendingParentConsent(
                (string) $event_id,
                $verifiedEmail,
                $request['contactDetails']
            );
            if ($pendingRegistration && $awaitingParentConsent) {
                // the minor asks again: the guardian gets a new link, the data stays as it is - anyone with a verified
                // email address who knows the participant could change it otherwise. The guardian checks and completes
                // the data with the consent anyway.
                return $pendingRegistration;
            }
            if ($pendingRegistration) {
                $requestedRegistrationId = $pendingRegistration->getId();
            }
        }

        if ($requestedRegistrationId !== '') {
            try {
                $existingRegistration = $this->get($requestedRegistrationId);
            } catch (Tinebase_Exception_NotFound $tenf) {
                // e.g. deleted meanwhile
                throw EventManager_Controller::userError($tenf);
            }
            $this->_assertRegistrationAccess($existingRegistration, $verifiedEmail, (string) $event_id);
            $request['contactDetails']['registration_id'] = $requestedRegistrationId;
            $request['registrantDetails']['registration_id'] = $requestedRegistrationId;
        } else {
            // same lookup as _syncAddressbookContact(), so both pick the same contact
            $ownerContact = $this->findContactByEmail(
                $verifiedEmail,
                $isOnBehalf
                    ? ($request['registrantDetails']['n_given'] ?? null)
                    : ($request['contactDetails']['n_given'] ?? null)
            );
            $ownerId = $ownerContact?->getId();

            if ($isOnBehalf) {
                // the registrant is the token owner, and the participant must never be linked to the token owner
                $request['registrantDetails']['id'] = $ownerId;
                if (!empty($ownerId) && (string) ($request['contactDetails']['id'] ?? '') === $ownerId) {
                    $request['contactDetails']['id'] = '';
                }
            } else {
                // self-registration: the participant is the token owner
                $request['contactDetails']['id'] = $ownerId;
            }
        }

        $isLegalGuardian = $isOnBehalf
            && filter_var($request['isLegalGuardian'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isUnderage = $this->isParticipantUnderage($request['contactDetails'] ?? []);

        $communicationPreference = $this->_resolveCommunicationPreference($request, $isOnBehalf, $isUnderage);

        $participant = $this->getOrCreateRegisterContact($request['contactDetails'], 'participant');
        $isUpdatingExistingRegistration = !empty($participant->registration_id);

        if ($isUnderage && !$awaitingParentConsent) {
            if ($isOnBehalf) {
                if (!$isLegalGuardian) {
                    throw EventManager_Controller::userError(
                        $translate->_('Minors must be registered by a legal guardian!')
                    );
                }
            } elseif (!$isUpdatingExistingRegistration && !$parentConsentGiven) {
                throw EventManager_Controller::userError(
                    sprintf(
                        $translate->_('Parent or guardian consent is required for participants under %d.'),
                        (int) EventManager_Config::getInstance()->get(EventManager_Config::GUARDIAN_REQUIRED_AGE)
                    )
                );
            }
        }

        $isSelfRegistration = !$isOnBehalf;

        if ($awaitingParentConsent) {
            // nothing goes into the addressbook before the guardian consented: the registration keeps the data
            // (register contacts), the contacts are synced and linked when the guardian confirms
            $participantContact = null;
            $registrantContact = null;
        } elseif ($isSelfRegistration) {
            $participantContact = $this->_syncAddressbookContact($request['contactDetails'], true);
            $registrantContact = $participantContact;
        } else {
            // registrant first: a participant without email is stored as a dependant of the registrant's contact
            $registrantContact = $this->_syncAddressbookContact($request['registrantDetails'], true);
            $participantContact = $this->_syncAddressbookContact($request['contactDetails'], false);
            if (!$participantContact && $registrantContact) {
                $participantContact = $this->_syncDependantContact($request['contactDetails'], $registrantContact);
            } elseif ($registersDependants && $participantContact && $registrantContact) {
                // a participant with an own email is a dependant of the registrant as well
                $this->_addDependantRelation($registrantContact, $participantContact);
            }
        }

        $registrant = $isSelfRegistration
            ? $this->getOrCreateRegisterContact($request['contactDetails'], 'registrant')
            : $this->getOrCreateRegisterContact($request['registrantDetails'], 'registrant');

        if (!$awaitingParentConsent && $participantContact && $participant->registration_id) {
            $participant = $this->_replacePendingByRegistrationOfParticipant(
                $participant,
                $participantContact,
                $verifiedEmail
            );
        }

        // the answers to the form of the event (Forms checks them and books the places of the chosen choices) -
        // also for a registration awaiting the parent consent: the place is kept for the minor
        $formResponse = [
            Forms_Model_FormResponse::FLD_LANGUAGE => is_string($request['language'] ?? null)
                ? $request['language']
                : null,
            Forms_Model_FormResponse::FLD_ANSWERS => $this->_getAnswersOfRequest($request),
        ];

        $default_values = $this->getDefaultRegistrationKeyFields();

        if ($participant->registration_id) {
            $registration = $this->get($participant->registration_id);

            $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                EventManager_Model_Register_Contact::class,
                [
                    [
                        'field' => EventManager_Model_Register_Contact::FLD_REGISTRATION_ID,
                        'operator' => 'equals',
                        'value' => $registration->getId()
                    ],
                ],
            );
            $regs = EventManager_Controller_Register_Contact::getInstance()
                ->search($filter);

            if (!empty($regs)) {
                if (
                    $registration->{EventManager_Model_Registration::FLD_STATUS} === '3'
                    || (!$awaitingParentConsent && $this->_isAwaitingParentConsent($registration))
                ) {
                    $registration->{EventManager_Model_Registration::FLD_STATUS} = $default_values['status'];
                }
                $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = $formResponse;
                $registration->{EventManager_Model_Registration::FLD_REGISTRANT_IS_LEGAL_GUARDIAN} = $isLegalGuardian;
                $registration
                    ->{EventManager_Model_Registration::FLD_COMMUNICATION_PREFERENCE} = $communicationPreference;

                $registration->{EventManager_Model_Registration::FLD_HAS_REGISTRANT} = !$isSelfRegistration;

                // the registrant (shared by the registrations of the event) comes with get()
                foreach ($regs as $reg) {
                    if ($reg->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE} === 'participant') {
                        $registration->{EventManager_Model_Registration::FLD_PARTICIPANT} = $reg;
                    }
                }
                $registration = $this->updateRegisterContact(
                    $registration,
                    $request['contactDetails'],
                    $request['registrantDetails'],
                    $isSelfRegistration
                );

                // the register contacts are saved by updateRegisterContact() - links set here need their own save
                // (e.g. a registration awaiting the parent consent is linked to the contacts on confirmation)
                $contactsByField = [
                    EventManager_Model_Registration::FLD_PARTICIPANT => $participantContact,
                    EventManager_Model_Registration::FLD_REGISTRANT => $registrantContact,
                ];
                foreach ($contactsByField as $field => $contact) {
                    $registerContact = $registration->{$field};
                    if (
                        $registerContact instanceof EventManager_Model_Register_Contact
                        && $contact
                        && empty($registerContact->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID})
                    ) {
                        $this->_setOriginalId($registerContact, $contact);
                        $registration->{$field} = EventManager_Controller_Register_Contact::getInstance()
                            ->update($registerContact);
                    }
                }
                $registration = $this->update($registration);
            }
        } else {
            $this->_setOriginalId($participant, $participantContact);
            $this->_setOriginalId($registrant, $registrantContact);
            $has_registrant = !$isSelfRegistration;

            // the registrant of the event may be known already (e.g. a mother registering her second child): it is
            // the same record for all registrations of the event, it takes over the data of the form
            $eventRegistrant = $this->getEventRegistrant(
                $event->getId(),
                $registrant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID}
            );
            if ($eventRegistrant) {
                $this->_copyContactData(
                    $eventRegistrant,
                    $isSelfRegistration ? $request['contactDetails'] : $request['registrantDetails']
                );
                $this->_applyContactNames($eventRegistrant);
                $registrant = $eventRegistrant;
            }

            $registration = new EventManager_Model_Registration([
                'event_id' => $event,
                'participant' => $participant,
                'registrant' => $registrant,
                'function' => $default_values['function'],
                'source' => $default_values['source'],
                'status' => $awaitingParentConsent
                    ? EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT
                    : $default_values['status'],
                'form_response' => $formResponse,
                'description' => '',
                'has_registrant' => $has_registrant,
                'registration_date' => Tinebase_DateTime::now(),
                'registrant_is_legal_guardian' => $isLegalGuardian,
                'communication_preference' => $communicationPreference,
            ], true);
            $registration = $this->create($registration);
        }
        return $registration;
    }

    /**
     * the answers of the public registration form: only the values (no ids, no copied texts) - Forms checks them
     *
     * @return array<array> data of Forms_Model_Answer
     */
    protected function _getAnswersOfRequest(array $request): array
    {
        $fields = [
            Forms_Model_Answer::FLD_ITEM_ID,
            Forms_Model_Answer::FLD_VALUE_TEXT,
            Forms_Model_Answer::FLD_VALUE_NUMBER,
            Forms_Model_Answer::FLD_VALUE_CHOICES,
            Forms_Model_Answer::FLD_VALUE_BOOL,
            Forms_Model_Answer::FLD_VALUE_NODE_ID,
        ];
        $answers = [];
        foreach (is_array($request['answers'] ?? null) ? $request['answers'] : [] as $answer) {
            if (is_array($answer) && is_string($answer[Forms_Model_Answer::FLD_ITEM_ID] ?? null)) {
                $answers[] = array_intersect_key($answer, array_flip($fields));
            }
        }
        return $answers;
    }

    private function _resolveIsOnBehalf(array $request): bool
    {
        if (array_key_exists('isOnBehalf', $request)) {
            return filter_var($request['isOnBehalf'], FILTER_VALIDATE_BOOLEAN);
        }

        $participantId = $request['contactDetails']['id'] ?? null;
        $registrantId = $request['registrantDetails']['id'] ?? null;
        if ($participantId === $registrantId) {
            return false;
        }
        foreach ($request['registrantDetails'] ?? [] as $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                return true;
            }
        }
        return false;
    }

    private function _resolveCommunicationPreference(array &$request, bool $isOnBehalf, bool $isUnderage): string
    {
        $records = EventManager_Config::getInstance()
            ->get(EventManager_Config::REGISTRATION_COMMUNICATION_PREFERENCE)->records;
        $commParticipant             = (string) $records->getById('1')->getId();
        $commRegistrant              = (string) $records->getById('2')->getId();
        $commParticipantCcRegistrant = (string) $records->getById('3')->getId();

        if (!$isOnBehalf) {
            return $commParticipant;
        }

        $participantEmail = strtolower(trim((string)($request['contactDetails']['email'] ?? '')));
        $registrantEmail  = strtolower(trim((string)($request['registrantDetails']['email'] ?? '')));

        if ($participantEmail !== '' && $participantEmail === $registrantEmail) {
            $request['contactDetails']['email'] = '';
            $participantEmail = '';
        }

        if ($participantEmail === '') {
            return $commRegistrant;
        }

        if ($isUnderage) {
            return $commParticipantCcRegistrant;
        }

        $pref = (string)($request['communicationPreference'] ?? '');

        return in_array($pref, [$commParticipant, $commRegistrant, $commParticipantCcRegistrant], true)
            ? $pref
            : $commParticipantCcRegistrant;
    }

    public function publicApiPostParentConsentRequest($event_id): \Laminas\Diactoros\Response
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            $request = json_decode(Tinebase_Core::get(Tinebase_Core::REQUEST)->getContent(), true) ?: [];
            // only with a verified email address (account token of the double opt-in), like the registration itself
            $this->_getEmailFromToken((string) ($request['token'] ?? ''));
            $parentEmail = trim((string)($request['parentEmail'] ?? ''));

            if (!$parentEmail || !preg_match(Tinebase_Mail::EMAIL_ADDRESS_REGEXP, $parentEmail)) {
                throw EventManager_Controller::userError('A valid parent/guardian email is required');
            }
            if (!$this->isParticipantUnderage($request['contactDetails'] ?? [])) {
                throw EventManager_Controller::userError('Parent consent is not required for this participant');
            }
            if (!$key = EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}) {
                throw new Tinebase_Exception_SystemGeneric('EventManager JWT key is not configured');
            }
            // no registrations for draft events
            EventManager_Controller_Event::getInstance()->getPublicEvent((string) $event_id);

            // the registration is created right away: the guardian registers on behalf of the minor, but with the
            // status STATUS_AWAITING_PARENT_CONSENT until the guardian confirmed it (publicApiPostParentConsentConfirm)
            $registration = $this->_processRegistration([
                'eventId' => $event_id,
                'isOnBehalf' => true,
                'isLegalGuardian' => false,
                'contactDetails' => array_diff_key(
                    is_array($request['contactDetails'] ?? null) ? $request['contactDetails'] : [],
                    ['id' => true, 'registration_id' => true]
                ),
                'registrantDetails' => [],
                'answers' => is_array($request['answers'] ?? null) ? $request['answers'] : [],
                'language' => $request['language'] ?? null,
            ], $event_id, false, strtolower($parentEmail), true);

            $this->_sendParentConsentEmail($registration, $parentEmail);

            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['success' => true]));
        } catch (Tinebase_Exception_AccessDenied $tead) {
            Tinebase_Exception::log($tead);
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => $tead->getMessage()]));
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
            $response = new \Laminas\Diactoros\Response('php://memory', 400, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(self::_getErrorData($e)));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    public function publicApiPostParentConsentConfirm($token): \Laminas\Diactoros\Response
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            [$decoded] = $this->_loadPendingParentConsent($token);
            // no registrations for draft events (the event may have been set back to draft meanwhile)
            EventManager_Controller_Event::getInstance()->getPublicEvent((string) $decoded->eventId);

            $request = json_decode(Tinebase_Core::get(Tinebase_Core::REQUEST)->getContent(), true) ?: [];

            // the guardian always registers on behalf of the minor, with the verified email address
            $request['eventId'] = $decoded->eventId;
            $request['isOnBehalf'] = true;
            $request['registrantDetails'] = is_array($request['registrantDetails'] ?? null)
                ? $request['registrantDetails']
                : [];
            $request['registrantDetails']['email'] = $decoded->parentEmail;
            // completes the registration created by the consent request (status awaiting parent consent)
            $request['contactDetails'] = is_array($request['contactDetails'] ?? null) ? $request['contactDetails'] : [];
            $request['contactDetails']['registration_id'] = $decoded->registrationId;

            $registration = $this->_processRegistration(
                $request,
                $decoded->eventId,
                true,
                strtolower(trim((string) $decoded->parentEmail))
            );

            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($registration->toArray()));
        } catch (Tinebase_Exception_SystemGeneric $tesg) {
            Tinebase_Exception::log($tesg);
            $response = new \Laminas\Diactoros\Response('php://memory', 422, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(self::_getErrorData($tesg)));
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
            $response = new \Laminas\Diactoros\Response('php://memory', 400, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => 'Registration failed']));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    /**
     * lifetime of the tokens in the links of the public registration (email verification, the registration form of
     * the guardian link) in seconds
     */
    protected function _getPublicTokenTtl(): int
    {
        return max(60, (int) EventManager_Config::getInstance()->{EventManager_Config::JWT_TTL});
    }

    /**
     * lifetime of the consent link for the guardian in seconds: as long as the registration awaits the consent (see
     * deleteExpiredParentConsents()) - the guardian doesn't always read the email right away. The link is used up
     * with the consent (see _loadPendingParentConsent()).
     */
    protected function _getParentConsentTokenTtl(): int
    {
        $days = max(1, (int) EventManager_Config::getInstance()->{EventManager_Config::PARENT_CONSENT_EXPIRY_DAYS});
        return max($this->_getPublicTokenTtl(), $days * 86400);
    }

    public function publicApiGetParentConsentConfirm($token): \Laminas\Diactoros\Response
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            [$decoded] = $this->_loadPendingParentConsent($token);

            $key = EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET};
            $accountToken = JWT::encode([
                'email' => $decoded->parentEmail,
                'exp' => time() + $this->_getPublicTokenTtl(),
            ], $key, 'HS256');

            $url = Tinebase_Core::getUrl()
                . '/EventManager/view/event/' . rawurlencode((string) $decoded->eventId)
                . '/registration/' . $accountToken
                . '?consent=' . rawurlencode($token);

            $response = new \Laminas\Diactoros\Response\RedirectResponse($url);
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
            $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
            $message = $e instanceof Tinebase_Exception_SystemGeneric
                ? $e->getMessage()
                : $translate->_('This confirmation link is invalid or has expired.');
            $title = $message;
            $action = null;

            // expired, but the registration still awaits the consent: offer a new link
            try {
                $this->_loadPendingParentConsent($token, true);
                $title = $translate->_('This confirmation link has expired.');
                $action = [
                    'url' => Tinebase_Core::getUrl() . '/EventManager/registration/parentConsent/resend/'
                        . rawurlencode($token),
                    'label' => $translate->_('Send a new link'),
                ];
            } catch (Exception) {
                // invalid, used up or deleted - no new link
            }

            $response = Tinebase_Frontend_Http_SinglePageApplication::getMessageHTML($title, null, $action, 400);
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    /**
     * sends a new consent link to the guardian, also for an expired link - as long as the registration awaits the
     * consent. The email goes to the guardian address of the (signed) token only.
     */
    public function publicApiPostParentConsentResend($token): \Laminas\Diactoros\Response
    {
        $assertAclUsage = $this->assertPublicUsage();
        $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        try {
            [$decoded, $registration] = $this->_loadPendingParentConsent($token, true);
            // no new links for draft events (the event may have been set back to draft meanwhile)
            EventManager_Controller_Event::getInstance()->getPublicEvent((string) $decoded->eventId);
            $this->_sendParentConsentEmail($registration, (string) $decoded->parentEmail);

            $response = Tinebase_Frontend_Http_SinglePageApplication::getMessageHTML(
                $translate->_('We have sent you a new link. Please check your emails.')
            );
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
            $response = Tinebase_Frontend_Http_SinglePageApplication::getMessageHTML(
                $translate->_('This confirmation link is invalid or has expired.'),
                null,
                null,
                400
            );
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    /**
     * @param bool $allowExpired an expired (but valid) token is accepted to send a new link
     */
    private function _loadPendingParentConsent(string $token, bool $allowExpired = false): array
    {
        $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        $invalid = $translate->_('This confirmation link is invalid or has expired.');

        if (!$key = EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}) {
            throw new Tinebase_Exception_SystemGeneric('EventManager JWT key is not configured');
        }
        try {
            $decoded = JWT::decode($token, new \Firebase\JWT\Key($key, 'HS256'));
        } catch (\Firebase\JWT\ExpiredException $ee) {
            // the signature is verified before the expiry
            if (!$allowExpired) {
                throw EventManager_Controller::userError($invalid);
            }
            $decoded = $ee->getPayload();
        } catch (Exception $e) {
            throw EventManager_Controller::userError($invalid);
        }
        if (empty($decoded->registrationId) || empty($decoded->parentEmail) || empty($decoded->eventId)) {
            throw EventManager_Controller::userError($invalid);
        }

        // the link is valid as long as the registration awaits the consent: once confirmed (or deleted) it's used up
        try {
            $registration = $this->get($decoded->registrationId);
            $this->_assertRegistrationAccess(
                $registration,
                strtolower(trim((string) $decoded->parentEmail)),
                (string) $decoded->eventId
            );
        } catch (Tinebase_Exception_NotFound | Tinebase_Exception_AccessDenied) {
            throw EventManager_Controller::userError($invalid);
        }
        if (!$this->_isAwaitingParentConsent($registration)) {
            throw EventManager_Controller::userError($invalid);
        }

        return [$decoded, $registration];
    }

    /**
     * sends the email with the consent link (new token) to the guardian
     */
    private function _sendParentConsentEmail(EventManager_Model_Registration $registration, string $parentEmail): void
    {
        $eventId = (string) $registration->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID);
        $token = $this->_createParentConsentToken($eventId, $parentEmail, $registration->getId());

        $event = EventManager_Controller_Event::getInstance()->get($eventId);
        $participant = $registration->{EventManager_Model_Registration::FLD_PARTICIPANT};
        $participantName = $participant instanceof Tinebase_Record_Interface
            ? trim($participant->n_given . ' ' . $participant->n_family)
            : '';

        $this->_sendMessageWithTemplate('SendParentConsentEmail', [
            'link' => Tinebase_Core::getUrl() . '/EventManager/registration/parentConsent/confirm/' . $token,
            'contact' => new Addressbook_Model_Contact(['email' => $parentEmail]),
            'email' => $parentEmail,
            'event' => $event,
            'eventName' => EventManager_Controller_Event::getInstance()->getEventName($event),
            'participantName' => $participantName,
        ]);
    }

    private function _createParentConsentToken(string $eventId, string $parentEmail, string $registrationId): string
    {
        return JWT::encode([
            'eventId' => $eventId,
            'parentEmail' => $parentEmail,
            'registrationId' => $registrationId,
            'exp' => time() + $this->_getParentConsentTokenTtl(),
        ], EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}, 'HS256');
    }

    /**
     * the stored answers in the format of the registration form (Forms/js/vue/FormFill.vue), see _doProcessRegistration
     */
    public function getAnswersOfRegistration(EventManager_Model_Registration $registration): array
    {
        $answers = [];
        foreach ($this->getFormResponse($registration->getId())?->{Forms_Model_FormResponse::FLD_ANSWERS} ?? [] as $a) {
            $answers[] = [
                Forms_Model_Answer::FLD_ITEM_ID         => $a->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID),
                Forms_Model_Answer::FLD_VALUE_TEXT      => $a->{Forms_Model_Answer::FLD_VALUE_TEXT},
                Forms_Model_Answer::FLD_VALUE_NUMBER    => $a->{Forms_Model_Answer::FLD_VALUE_NUMBER},
                Forms_Model_Answer::FLD_VALUE_CHOICES   => $a->{Forms_Model_Answer::FLD_VALUE_CHOICES},
                Forms_Model_Answer::FLD_VALUE_BOOL      => $a->{Forms_Model_Answer::FLD_VALUE_BOOL},
                Forms_Model_Answer::FLD_VALUE_NODE_ID   => $a->{Forms_Model_Answer::FLD_VALUE_NODE_ID},
                Forms_Model_Answer::FLD_VALUE_LABEL     => $a->{Forms_Model_Answer::FLD_VALUE_LABEL},
            ];
        }
        return $answers;
    }

    public function publicApiGetParentConsentData($token): \Laminas\Diactoros\Response
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            [$decoded, $registration] = $this->_loadPendingParentConsent($token);
            $participant = $registration->{EventManager_Model_Registration::FLD_PARTICIPANT};
            $contactDetails = $participant instanceof Tinebase_Record_Interface
                ? EventManager_Model_ContactFields::filterPublicData($participant->toArray())
                : [];
            unset($contactDetails['id']);

            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode([
                'eventId'        => $decoded->eventId,
                'parentEmail'    => $decoded->parentEmail,
                'registrationId' => $registration->getId(),
                'contactDetails' => $contactDetails,
                'answers'        => $this->getAnswersOfRegistration($registration),
            ]));
        } catch (Tinebase_Exception_SystemGeneric $tesg) {
            $response = new \Laminas\Diactoros\Response('php://memory', 400, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => $tesg->getMessage()]));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }
    private function updateRegisterContact($registration, $participantData, $registrantData, $isSelfRegistration)
    {
        $rcController = EventManager_Controller_Register_Contact::getInstance();

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            EventManager_Model_Register_Contact::class,
            [[
                'field'    => EventManager_Model_Register_Contact::FLD_REGISTRATION_ID,
                'operator' => 'equals',
                'value'    => $registration->getId(),
            ]]
        );

        $existing = $rcController->search($filter);

        $participantReg = null;
        foreach ($existing as $reg) {
            if ($reg->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE} === 'participant') {
                $participantReg = $reg;
            }
        }
        // the registrant of the event, shared with its other registrations of the event (see _resolveRegistrant())
        $registrantReg = $registration->{EventManager_Model_Registration::FLD_REGISTRANT};
        if (is_scalar($registrantReg) && $registrantReg) {
            $registrantReg = $this->_getRegisterContact((string) $registrantReg);
        }
        if (!$registrantReg instanceof EventManager_Model_Register_Contact) {
            $registrantReg = null;
        }

        if (!$participantReg) {
            $participantReg = new EventManager_Model_Register_Contact([], true);
        }

        $this->_copyContactData($participantReg, $participantData ?? []);
        $this->_applyContactNames($participantReg);

        $participantReg->{EventManager_Model_Register_Contact::FLD_REGISTRATION_ID}
            = $registration->getId();
        $participantReg->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE}
            = 'participant';

        $participantReg = $participantReg->getId()
            ? $rcController->update($participantReg)
            : $rcController->create($participantReg);

        $participantOriginalId = $participantReg->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID};
        if (
            $registrantReg
            && $isSelfRegistration
            && (string) $participantOriginalId
                !== (string) $registrantReg->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID}
        ) {
            // now a self registration: the registrant so far keeps its data (its other registrations of the event)
            $registrantReg = null;
        }
        if (!$registrantReg) {
            $registrantReg = ($isSelfRegistration ? $this->getEventRegistrant(
                (string) $registration->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID),
                $participantOriginalId
            ) : null) ?? new EventManager_Model_Register_Contact([
                EventManager_Model_Register_Contact::FLD_ORIGINAL_ID => $isSelfRegistration
                    ? $participantOriginalId : null,
            ], true);
        }

        $sourceData = $isSelfRegistration ? $participantData : $registrantData;

        $this->_copyContactData($registrantReg, $sourceData ?? []);
        $this->_applyContactNames($registrantReg);

        $registrantReg->{EventManager_Model_Register_Contact::FLD_REGISTRATION_ID} = null;
        $registrantReg->{EventManager_Model_Register_Contact::FLD_EVENT_ID}
            = $registration->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID);
        $registrantReg->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE}
            = 'registrant';

        $registrantReg = $registrantReg->getId()
            ? $rcController->update($registrantReg)
            : $rcController->create($registrantReg);

        $registration->{EventManager_Model_Registration::FLD_HAS_REGISTRANT}
            = !$isSelfRegistration;

        $registration->{EventManager_Model_Registration::FLD_PARTICIPANT}
            = $participantReg;

        $registration->{EventManager_Model_Registration::FLD_REGISTRANT}
            = $registrantReg;

        return $registration;
    }

    public static function computeContactNames(Tinebase_Record_Interface $record): array
    {
        $data = ['n_fn' => null, 'n_fileas' => null];
        foreach (self::CONTACT_NAME_FIELDS as $field) {
            $data[$field] = $record->has($field) ? $record->{$field} : null;
        }
        $tmp = new Addressbook_Model_Contact($data, true);
        return ['n_fn' => $tmp->n_fn, 'n_fileas' => $tmp->n_fileas];
    }

    private function _applyContactNames(Tinebase_Record_Interface $record): void
    {
        foreach (self::computeContactNames($record) as $field => $value) {
            $record->{$field} = $value;
        }
    }

    private function _getContactNameValues(Addressbook_Model_Contact $contact): array
    {
        $values = [];
        foreach (self::CONTACT_NAME_FIELDS as $field) {
            $values[$field] = $contact->{$field};
        }
        return $values;
    }

    private function _syncAddressbookContact(array $data, bool $emailVerified): ?Addressbook_Model_Contact
    {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email === '') {
            return null;
        }

        $containerId = EventManager_Config::getInstance()
            ->get(EventManager_Config::DEFAULT_CONTACT_EVENT_CONTAINER);

        $cc = Addressbook_Controller_Contact::getInstance();
        $oldAcl = $cc->doContainerACLChecks(false);
        try {
            $contact = $this->findContactByEmail($email, $data['n_given'] ?? null);

            if (!$contact) {
                $contact = new Addressbook_Model_Contact([], true);
                $this->_copyContactData($contact, $data, true);
                $contact->email = $email;
                $contact->container_id = $containerId;
                $this->_applyContactNames($contact);
                return $cc->create($contact, false);
            }

            if ($emailVerified) {
                $this->_takeOverContactData($contact, $data, $email);
                return $this->_updateAddressbookContact($contact);
            }

            return $contact;
        } finally {
            $cc->doContainerACLChecks($oldAcl);
        }
    }

    /**
     * takes the data of the registration form over into an existing addressbook contact (non-empty fields only),
     * except:
     * - the email address of a contact found by another of its addresses (e.g. the private one in email_home)
     * - the email address and the names of the contact of a tine account: they are the data of the account, changing
     *   them needs the right to manage accounts (see Addressbook_Controller_Contact::_inspectBeforeUpdate())
     *
     * @param string $verifiedEmail the email address the contact was found by ('': found by its name)
     */
    private function _takeOverContactData(
        Addressbook_Model_Contact $contact,
        array $data,
        string $verifiedEmail = ''
    ): void {
        $keep = [];
        if ($verifiedEmail !== '' && strtolower(trim((string) $contact->email)) !== $verifiedEmail) {
            $keep[] = 'email';
        }
        if ($this->_isAccountContact($contact)) {
            $keep = array_merge($keep, ['email'], self::CONTACT_NAME_FIELDS);
        }
        $data = array_diff_key($data, array_flip($keep));

        $namesBefore = $this->_getContactNameValues($contact);
        $this->_copyContactData($contact, $data, true);
        if ($this->_getContactNameValues($contact) !== $namesBefore) {
            $this->_applyContactNames($contact);
        }
    }

    private function _isAccountContact(Addressbook_Model_Contact $contact): bool
    {
        return $contact->type === Addressbook_Model_Contact::CONTACTTYPE_USER || !empty($contact->account_id);
    }

    /**
     * saves a contact changed by _takeOverContactData() - the data of an account didn't change, so the account isn't
     * updated (that would check its email address against the mail domains, e.g. one of an old domain)
     */
    private function _updateAddressbookContact(Addressbook_Model_Contact $contact): Addressbook_Model_Contact
    {
        $cc = Addressbook_Controller_Contact::getInstance();
        if (!$this->_isAccountContact($contact)) {
            return $cc->update($contact);
        }

        $oldContext = $cc->getRequestContext();
        $oldContext = is_array($oldContext) ? $oldContext : [];
        $cc->setRequestContext(
            [Addressbook_Controller_Contact::CONTEXT_NO_ACCOUNT_UPDATE => true] + $oldContext
        );
        try {
            return $cc->update($contact);
        } finally {
            $cc->setRequestContext($oldContext);
        }
    }

    public const RELATION_TYPE_DEPENDANT = 'EVENTMANAGER_DEPENDANT';

    /**
     * the dependants of a contact (e.g. children registered by a guardian): contacts related with
     * RELATION_TYPE_DEPENDANT only - other relations of the contact (employer, colleagues, ...) are
     * none of the business of the public registration
     *
     * Runs without ACL/right checks: only call this for a contact verified via JWT.
     *
     * @return Addressbook_Model_Contact[]
     */
    public function getDependantContacts(Addressbook_Model_Contact $contact): array
    {
        $cc = Addressbook_Controller_Contact::getInstance();
        $restore = $cc->assertPublicUsage();
        try {
            $relations = Tinebase_Relations::getInstance()->getRelations(
                Addressbook_Model_Contact::class,
                Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                $contact->getId(),
                null,
                [self::RELATION_TYPE_DEPENDANT],
                true
            );
        } finally {
            $restore();
        }

        $dependants = [];
        foreach ($relations as $relation) {
            if (
                $relation->type === self::RELATION_TYPE_DEPENDANT
                && $relation->related_record instanceof Addressbook_Model_Contact
            ) {
                $dependants[] = $relation->related_record;
            }
        }
        return $dependants;
    }

    /**
     * Participant without email, registered on behalf of someone else (e.g. a child):
     * the email can't identify the contact, so it is looked up among the contacts related to
     * the registrant's contact by first + last name. If none matches, a new contact is created
     * and related to the registrant, so it shows up as dependant on the account page.
     *
     * Runs without ACL/right checks: called after the registrant was verified via JWT.
     */
    private function _syncDependantContact(
        array $data,
        Addressbook_Model_Contact $registrantContact
    ): ?Addressbook_Model_Contact {
        $normalize = fn($value): string => mb_strtolower(trim((string) $value));
        $givenName = $normalize($data['n_given'] ?? '');
        $familyName = $normalize($data['n_family'] ?? '');
        if ($givenName === '' && $familyName === '') {
            return null; // nothing to match or name a contact by
        }

        $cc = Addressbook_Controller_Contact::getInstance();
        $restore = $cc->assertPublicUsage();
        try {
            foreach ($this->getDependantContacts($registrantContact) as $related) {
                if (
                    $normalize($related->n_given) === $givenName
                    && $normalize($related->n_family) === $familyName
                ) {
                    // the registrant is verified and manages this dependant: take over non-empty fields
                    $this->_takeOverContactData($related, $data);
                    return $related->isDirty() ? $this->_updateAddressbookContact($related) : $related;
                }
            }

            $contact = new Addressbook_Model_Contact([], true);
            $this->_copyContactData($contact, $data, true);
            $contact->email = null;
            $contact->container_id = EventManager_Config::getInstance()
                ->get(EventManager_Config::DEFAULT_CONTACT_EVENT_CONTAINER);
            $this->_applyContactNames($contact);
            $contact = $cc->create($contact, false);

            $this->_addDependantRelation($registrantContact, $contact);

            return $contact;
        } finally {
            $restore();
        }
    }

    /**
     * the event is set to "Dependants" (EVENT_REGISTER_OTHERS)
     */
    protected function _registersDependants(EventManager_Model_Event $event): bool
    {
        return (string) $event->getIdFromProperty(EventManager_Model_Event::FLD_REGISTER_OTHERS)
            === EventManager_Config::REGISTER_OTHERS_DEPENDANTS;
    }

    /**
     * relates the contact as dependant of the registrant's contact (shown as dependant on the account page) - unless
     * it is the registrant's own contact or already a dependant
     *
     * Runs without ACL/right checks: only call this for a registrant verified via JWT.
     */
    private function _addDependantRelation(
        Addressbook_Model_Contact $registrantContact,
        Addressbook_Model_Contact $contact
    ): void {
        if ($contact->getId() === $registrantContact->getId()) {
            return;
        }
        foreach ($this->getDependantContacts($registrantContact) as $dependant) {
            if ($dependant->getId() === $contact->getId()) {
                return;
            }
        }

        $cc = Addressbook_Controller_Contact::getInstance();
        $restore = $cc->assertPublicUsage();
        try {
            Tinebase_Relations::getInstance()->addRelation(new Tinebase_Model_Relation([
                'own_model'       => Addressbook_Model_Contact::class,
                'own_backend'     => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                'own_id'          => $registrantContact->getId(),
                'related_degree'  => Tinebase_Model_Relation::DEGREE_CHILD,
                'related_model'   => Addressbook_Model_Contact::class,
                'related_backend' => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                'related_id'      => $contact->getId(),
                'type'            => self::RELATION_TYPE_DEPENDANT,
            ], true), $registrantContact);
        } finally {
            $restore();
        }
    }

    /**
     * the registrant is denormalized per event, not per registration: all registrations of an event that a contact
     * registered (e.g. a mother her three children) share one register contact - with FLD_EVENT_ID and without
     * FLD_REGISTRATION_ID
     *
     * takes what the registration brings as registrant and sets the shared register contact of the event instead:
     * - the shared register contact itself: kept, changes (e.g. "edit copy" in the client) are saved to it - so they
     *   apply to all registrations of the registrant in the event
     * - a contact (also as copy picked in the client: new id, original_id), its id, a register contact of another
     *   event or the participant: the shared register contact of the event for the contact - as it is, or a new one
     *   with the data of the record if the event has none yet (or the record has no contact)
     */
    protected function _resolveRegistrant(EventManager_Model_Registration $registration): void
    {
        $registrant = $registration->{EventManager_Model_Registration::FLD_REGISTRANT};
        if (empty($registrant)) {
            return;
        }
        $eventId = (string) $registration->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID);
        $rcController = EventManager_Controller_Register_Contact::getInstance();

        if (is_scalar($registrant)) {
            $registrant = $this->_getRegisterContact((string) $registrant)
                ?? $this->_getOriginalContact((string) $registrant);
            if (null === $registrant) {
                throw new Tinebase_Exception_UnexpectedValue('registrant not found');
            }
        }
        if (!$registrant instanceof EventManager_Model_Register_Contact) {
            $contact = $registrant;
            $registrant = new EventManager_Model_Register_Contact($contact->toArray(), true);
            $registrant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID} = $contact->getId();
            $registrant->setId(null);
        }

        $stored = $registrant->getId() ? $this->_getRegisterContact($registrant->getId()) : null;
        if ($stored && $this->_isRegistrantOfEvent($stored, $eventId)) {
            $registrant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID}
                = $stored->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID};
            // e.g. the contact was set later (parent consent): the event may have a register contact for it already
            $other = $this->getEventRegistrant(
                $eventId,
                $stored->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID},
                $stored->getId()
            );
            if ($other) {
                $stored = clone $other;
                $this->_copyContactData($other, $registrant->toArray(), true);
                $this->_applyContactNames($other);
                $registrant = $other;
            }
            $registrant->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE}
                = EventManager_Model_Registration::FLD_REGISTRANT;
            $registrant->{EventManager_Model_Register_Contact::FLD_EVENT_ID} = $eventId;
            $registrant->{EventManager_Model_Register_Contact::FLD_REGISTRATION_ID} = null;
            if ((int) $registrant->seq < (int) $stored->seq) {
                // an older version: e.g. the other registrations of the registrant saved with the event after the
                // one with the change ("edit copy") - its data is not taken, it would undo the change
                $registrant = $stored;
            } elseif (!$this->_denormalizedDiff($registrant, $stored)->isEmpty()) {
                $registrant = $rcController->update($registrant);
            }
            $registration->{EventManager_Model_Registration::FLD_REGISTRANT} = $registrant;
            return;
        }

        $originalId = $registrant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID}
            ?: ($stored ? $stored->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID} : null);
        if (!$originalId && !$stored && $registrant->getId()) {
            $originalId = $this->_getOriginalContact($registrant->getId())?->getId();
        }

        $shared = $originalId ? $this->getEventRegistrant($eventId, $originalId) : null;
        if (!$shared) {
            $new = new EventManager_Model_Register_Contact($registrant->toArray(), true);
            $new->setId(null);
            $new->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID} = $originalId ?: null;
            $new->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE}
                = EventManager_Model_Registration::FLD_REGISTRANT;
            $new->{EventManager_Model_Register_Contact::FLD_EVENT_ID} = $eventId;
            $new->{EventManager_Model_Register_Contact::FLD_REGISTRATION_ID} = null;
            $shared = $rcController->create($new);
        }
        $registration->{EventManager_Model_Registration::FLD_REGISTRANT} = $shared;
    }

    /**
     * the shared register contact of the registrant of an event for a contact (see _resolveRegistrant())
     */
    public function getEventRegistrant(
        string $eventId,
        ?string $originalId,
        ?string $exceptId = null
    ): ?EventManager_Model_Register_Contact {
        if (!$eventId || !$originalId) {
            return null;
        }
        $filter = [
            [
                TMFA::FIELD => EventManager_Model_Register_Contact::FLD_EVENT_ID,
                TMFA::OPERATOR => TMFA::OP_EQUALS,
                TMFA::VALUE => $eventId,
            ],
            [
                TMFA::FIELD => EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE,
                TMFA::OPERATOR => TMFA::OP_EQUALS,
                TMFA::VALUE => EventManager_Model_Registration::FLD_REGISTRANT,
            ],
            [
                TMFA::FIELD => EventManager_Model_Register_Contact::FLD_ORIGINAL_ID,
                TMFA::OPERATOR => TMFA::OP_EQUALS,
                TMFA::VALUE => $originalId,
            ],
        ];
        if ($exceptId) {
            $filter[] = [
                TMFA::FIELD => EventManager_Model_Register_Contact::ID,
                TMFA::OPERATOR => TMFA::OPERATOR_NOT,
                TMFA::VALUE => $exceptId,
            ];
        }
        $rcController = EventManager_Controller_Register_Contact::getInstance();
        $restore = $rcController->assertPublicUsage();
        try {
            return $rcController->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                    EventManager_Model_Register_Contact::class,
                    $filter
                ),
                new Tinebase_Model_Pagination(['sort' => 'creation_time', 'dir' => 'ASC', 'limit' => 1])
            )->getFirstRecord();
        } finally {
            $restore();
        }
    }

    /**
     * deletes the shared register contact of a registrant when no registration uses it anymore
     */
    protected function _deleteRegistrantIfUnused(?string $registrantId): void
    {
        if (!$registrantId) {
            return;
        }
        $inUse = $this->_backend->searchCount(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            EventManager_Model_Registration::class,
            [[
                TMFA::FIELD => EventManager_Model_Registration::FLD_REGISTRANT,
                TMFA::OPERATOR => TMFA::OP_EQUALS,
                TMFA::VALUE => $registrantId,
            ]]
        ));
        $registrant = $inUse ? null : $this->_getRegisterContact($registrantId);
        if (
            $registrant
            && $registrant->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE}
                === EventManager_Model_Registration::FLD_REGISTRANT
        ) {
            EventManager_Controller_Register_Contact::getInstance()->delete([$registrantId]);
        }
    }

    private function _isRegistrantOfEvent(EventManager_Model_Register_Contact $registerContact, string $eventId): bool
    {
        return $registerContact->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE}
                === EventManager_Model_Registration::FLD_REGISTRANT
            && (string) $registerContact->{EventManager_Model_Register_Contact::FLD_EVENT_ID} === $eventId;
    }

    private function _getRegisterContact(string $id): ?EventManager_Model_Register_Contact
    {
        $rcController = EventManager_Controller_Register_Contact::getInstance();
        $restore = $rcController->assertPublicUsage();
        try {
            return $rcController->get($id);
        } catch (Tinebase_Exception_NotFound) {
            return null;
        } finally {
            $restore();
        }
    }

    private function _getOriginalContact(string $id): ?Addressbook_Model_Contact
    {
        try {
            return Addressbook_Controller_Contact::getInstance()->get($id);
        } catch (Tinebase_Exception_NotFound | Tinebase_Exception_AccessDenied) {
            return null;
        }
    }

    private function _setOriginalId($registerContact, ?Addressbook_Model_Contact $contact): void
    {
        if (
            $registerContact instanceof EventManager_Model_Register_Contact
            && $contact
            && empty($registerContact->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID})
        ) {
            $registerContact->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID} = $contact->getId();
        }
    }

    public function getOrCreateRegisterContact(array $contactInformation, string $registrationType)
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            if (
                !empty($contactInformation['registration_id'])
                && $registrationType === EventManager_Model_Registration::FLD_REGISTRANT
            ) {
                // shared by the registrations of the event the registrant registered (see _resolveRegistrant())
                $existing = $this->get($contactInformation['registration_id'])
                    ->{EventManager_Model_Registration::FLD_REGISTRANT};
                if ($existing instanceof EventManager_Model_Register_Contact) {
                    return $existing;
                }
            } elseif (!empty($contactInformation['registration_id'])) {
                $existing = EventManager_Controller_Register_Contact::getInstance()->search(
                    Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                        EventManager_Model_Register_Contact::class,
                        [
                            ['field' => 'registration_id', 'operator' => 'equals',
                                'value' => $contactInformation['registration_id']],
                            ['field' => 'registration_type', 'operator' => 'equals',
                                'value' => $registrationType],
                        ]
                    )
                )->getFirstRecord();
                if ($existing) {
                    return $existing;
                }
            }

            // new snapshot, saved together with the registration
            $registerContact = new EventManager_Model_Register_Contact([], true);
            $this->_copyContactData($registerContact, $contactInformation);
            $registerContact->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE} = $registrationType;
            $this->_applyContactNames($registerContact);
            return $registerContact;
        } finally {
            $assertAclUsage();
        }
    }

    public function publicApiPostDoubleOptIn($event_id): \Laminas\Diactoros\Response
    {
        $sessionEmail = $this->_getLoggedInUserEmail();
        $assertAclUsage = $this->assertPublicUsage();

        try {
            $request = json_decode(Tinebase_Core::get(Tinebase_Core::REQUEST)->getContent(), true) ?: [];

            if (!$key = EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}) {
                $e = new Tinebase_Exception_SystemGeneric('EventManager JWT key is not configured');
                Tinebase_Exception::log($e);
                throw $e;
            }

            // no registration links for draft events ('null': link to the account page)
            $event = $event_id === 'null'
                ? null
                : EventManager_Controller_Event::getInstance()->getPublicEvent((string) $event_id);

            $email = $sessionEmail !== '' ? $sessionEmail : trim((string) ($request['email'] ?? ''));

            if (!preg_match(Tinebase_Mail::EMAIL_ADDRESS_REGEXP, $email)) {
                $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
                $response->getBody()->write(json_encode(['needsEmail' => true]));
                return $response;
            }

            $claims = ['email' => $email, 'exp' => time() + $this->_getPublicTokenTtl()];
            if ($sessionEmail !== '') {
                // the email address of the account of the logged in user - only for the hint in the form
                $claims['userAccount'] = true;
            }
            $token = JWT::encode($claims, $key, 'HS256');
            $contact = $this->findContactByEmail($email);

            $link = $event_id === 'null'
                ? '/EventManager/view/account/' . $token
                : '/EventManager/view/event/' . $event_id . '/registration/' . $token;

            if ($sessionEmail !== '') {
                // no double opt-in mail needed, the client redirects directly
                $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
                $response->getBody()->write(json_encode([$link]));
                return $response;
            }

            $context = [
                'link'    => Tinebase_Core::getUrl() . $link,
                'contact' => $contact ?: new Addressbook_Model_Contact(['email' => $email]),
                'email'   => $email,
            ];
            if ($event) {
                $context['event'] = $event;
            }
            $this->_sendMessageWithTemplate('SendRegistrationLink', $context);

            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['success' => true]));
        } catch (Exception $e) {
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode($e->getMessage()));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    /**
     * Finds the Addressbook contact for an email address, in all containers.
     *
     * - exact match on email / email_home
     * - if several contacts share the address (e.g. a family email), the one whose n_given
     *   matches $givenName wins, otherwise the first one (users before plain contacts)
     *
     * Runs without ACL/right checks: the anonymous user of the public endpoints has no grants
     * on the contact containers. Only call this with an email address the caller may act for
     * (verified via JWT, or the recipient of the mail that is about to be sent).
     */
    public function findContactByEmail(string $email, ?string $givenName = null): ?Addressbook_Model_Contact
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return null;
        }

        $contactController = Addressbook_Controller_Contact::getInstance();
        $restore = $contactController->assertPublicUsage();
        try {
            $candidates = $contactController->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
                    [
                        'condition' => 'OR',
                        'filters' => [
                            ['field' => 'email', 'operator' => 'equals', 'value' => $email],
                            ['field' => 'email_home', 'operator' => 'equals', 'value' => $email],
                        ],
                    ],
                ]),
                new Tinebase_Model_Pagination([
                    'sort' => 'type',
                    'dir' => 'DESC',
                    'limit' => 50,
                ])
            );
        } finally {
            $restore();
        }

        if (count($candidates) === 0) {
            return null;
        }

        $normalize = fn($name): string => mb_strtolower(trim((string) $name));
        $wanted = $normalize($givenName);
        if ($wanted !== '') {
            foreach ($candidates as $candidate) {
                if ($normalize($candidate->n_given) === $wanted) {
                    return $candidate;
                }
            }
        }

        return $candidates->getFirstRecord();
    }

    private function _getLoggedInUserEmail(): string
    {
        $user = Tinebase_Core::getUser();
        if (
            !$user instanceof Tinebase_Model_FullUser
            || $user->accountLoginName === Tinebase_User::SYSTEM_USER_ANONYMOUS
        ) {
            return '';
        }
        return strtolower(trim((string) $user->accountEmailAddress));
    }

    public function publicApiPostDeregistration($event_id, $token, $registration_id = null): \Laminas\Diactoros\Response
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            $email = $this->_getEmailFromToken((string) $token);
            if (empty($registration_id)) {
                throw new Tinebase_Exception_Record_Validation('Missing registration id');
            }
            // a deadlock / snapshot conflict with a concurrent request: read and update the registration again
            $tm = Tinebase_TransactionManager::getInstance();
            $tm->retryOnDbConflict(function () use ($tm, $registration_id, $email, $event_id) {
                // before the transaction: a denied request has nothing to roll back
                $registration = $this->get($registration_id);
                $this->_assertRegistrationAccess($registration, $email, (string) $event_id);
                if ($registration->{EventManager_Model_Registration::FLD_STATUS} === '3') {
                    return;
                }

                $transactionId = $tm->startTransaction(Tinebase_Core::getDb());
                try {
                    $this->_lockEventForRegistration((string) $event_id);
                    $registration = $this->get($registration_id);
                    if ($registration->{EventManager_Model_Registration::FLD_STATUS} !== '3') {
                        $registration->{EventManager_Model_Registration::FLD_STATUS} = '3';
                        $this->update($registration);
                    }
                    $tm->commitTransaction($transactionId);
                } catch (Throwable $t) {
                    $tm->rollBack();
                    throw $t;
                }
            });

            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['success' => true]));
        } catch (Tinebase_Exception_Record_Validation $terv) {
            $response = new \Laminas\Diactoros\Response('php://memory', 400, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => $terv->getMessage()]));
        } catch (Tinebase_Exception_NotFound $tenf) {
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => 'Registration not found']));
        } catch (Tinebase_Exception_Record_NotAllowed | Tinebase_Exception_AccessDenied $e) {
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
        } catch (Tinebase_Exception_ConcurrencyConflict $tecc) {
            Tinebase_Exception::log($tecc);
            $response = new \Laminas\Diactoros\Response('php://memory', 409, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => $tecc->getMessage()]));
        } catch (Throwable $t) {
            // e.g. still a database conflict after the last try
            Tinebase_Exception::log($t);
            $response = new \Laminas\Diactoros\Response('php://memory', 500, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => 'Deregistration failed']));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    protected function _sendMessageWithTemplate($templateFileName, $context = [])
    {
        $locale = Tinebase_Core::getLocale();

        $twig = new Tinebase_Twig($locale, Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME));
        $htmlTemplate = $twig
            ->load(EventManager_Config::APP_NAME . '/views/emails/' . $templateFileName . '.html.twig');
        $textTemplate = $twig
            ->load(EventManager_Config::APP_NAME . '/views/emails/' . $templateFileName . '.text.twig');

        $html = $htmlTemplate->render($context);
        $text = $textTemplate->render($context);
        $subject = $htmlTemplate->renderBlock('subject', $context);

        $config = EventManager_Config::getInstance();
        $senderEmail = $config->get(EventManager_Config::EVENT_NOTIFICATION_EMAIL);
        $senderName  = $config->get(EventManager_Config::EVENT_NOTIFICATION_NAME);

        // no Cc -> unchanged path via the notification service
        if (empty($context['cc'])) {
            $sender = !empty($senderEmail)
                ? new Tinebase_Model_FullUser([
                    'accountEmailAddress' => $senderEmail,
                    'accountFullName'     => $senderName,
                ], true)
                : null;

            Tinebase_Notification::getInstance()->send(
                $sender,
                [$context['contact']],
                $subject,
                $text,
                $html
            );
            return;
        }

        // with CC build the mail ourselves (Tinebase_Notification only supports To)
        $this->_sendMailWithCc($context['contact'], $context['cc'], $subject, $text, $html, $senderEmail, $senderName);
    }

    protected function _sendMailWithCc(
        Addressbook_Model_Contact $to,
        array $ccRecipients,
        string $subject,
        string $text,
        string $html,
        ?string $senderEmail,
        ?string $senderName
    ): void {
        $notificationAddress = Tinebase_Notification_Backend_Smtp::getFromAddress();
        if (empty($notificationAddress) && empty($senderEmail)) {
            Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                . ' No notification service address set. Could not send notification.');
            return;
        }

        $mail = new Tinebase_Mail('UTF-8');
        $mail->setSubject($subject);
        $mail->setBodyText($text);
        $mail->setBodyHtml($html);

        $mail->addHeader('X-Tine20-Type', 'Notification');
        $mail->addHeader('Precedence', 'bulk');
        $mail->addHeader('User-Agent', Tinebase_Core::getTineUserAgent('Notification Service'));

        $notificationName = Tinebase_Config::getInstance()->get(Tinebase_Config::BRANDING_TITLE)
            . ' notification service';

        if (!empty($senderEmail)) {
            $mail->setFrom($senderEmail, $senderName ?: $notificationName);
            if (!empty($notificationAddress)) {
                $mail->setSender($notificationAddress, $notificationName);
            }
        } else {
            $mail->setFrom($notificationAddress, $notificationName);
        }

        $mail->addTo($to->email, $to->n_fn);
        foreach ($ccRecipients as $cc) {
            if (!empty($cc->email) && strcasecmp($cc->email, $to->email) !== 0) {
                $mail->addCc($cc->email);
            }
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' Send registration email to ' . $to->email
                . ' (cc: ' . implode(', ', array_map(fn($c) => $c->email, $ccRecipients)) . ')');
        }

        Tinebase_Smtp::getInstance()->sendMessage($mail);
    }

    public function getDefaultRegistrationKeyFields(): array
    {
        $attendee = EventManager_Config::getInstance()
            ->get(EventManager_Config::REGISTRATION_FUNCTION)->records->getById('1');
        $online = EventManager_Config::getInstance()
            ->get(EventManager_Config::REGISTRATION_SOURCE)->records->getById('1');
        $confirmed = EventManager_Config::getInstance()
            ->get(EventManager_Config::REGISTRATION_STATUS)->records->getById('1');
        $participant = EventManager_Config::getInstance()
            ->get(EventManager_Config::REGISTRATION_COMMUNICATION_PREFERENCE)->records->getById('1');
        return ['function' => $attendee, 'source' => $online, 'status' => $confirmed, 'communication_preference' => $participant];
    }

    public function isParticipantUnderage(array $contactDetails): bool
    {
        $bday = $contactDetails['bday'] ?? null;
        if (empty($bday)) {
            return false;
        }

        try {
            $birthDate = new DateTime($bday);
        } catch (Exception $e) {
            return false;
        }

        $requiredAge = (int) EventManager_Config::getInstance()
            ->get(EventManager_Config::GUARDIAN_REQUIRED_AGE);

        return (new DateTime('today'))->diff($birthDate)->y < $requiredAge;
    }

    private function _getEmailFromToken(?string $token): string
    {
        if (!$key = EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}) {
            throw new Tinebase_Exception_SystemGeneric('EventManager JWT key is not configured');
        }
        // e.g. the link of the email verification expired
        if (empty($token)) {
            throw EventManager_Controller::userError(new Tinebase_Exception_AccessDenied('Missing token'));
        }
        try {
            $decoded = JWT::decode($token, new \Firebase\JWT\Key($key, 'HS256'));
        } catch (Throwable $t) {
            throw EventManager_Controller::userError(new Tinebase_Exception_AccessDenied('Invalid or expired token'));
        }
        $email = strtolower(trim((string) ($decoded->email ?? '')));
        if ($email === '') {
            throw EventManager_Controller::userError(new Tinebase_Exception_AccessDenied('Invalid or expired token'));
        }
        return $email;
    }

    private function _assertRegistrationAccess(
        $registration,
        string $email,
        ?string $eventId = null
    ): void {
        if (
            $eventId !== null
            && (string) $registration->getIdFromProperty(EventManager_Model_Registration::FLD_EVENT_ID)
            !== (string) $eventId
        ) {
            throw EventManager_Controller::userError(
                new Tinebase_Exception_AccessDenied('Registration does not belong to this event')
            );
        }

        $registrant = $registration->{EventManager_Model_Registration::FLD_REGISTRANT};
        if (is_scalar($registrant) && $registrant) {
            $registrant = $this->_getRegisterContact((string) $registrant);
        }
        $registrantEmail = $registrant instanceof EventManager_Model_Register_Contact
            ? strtolower(trim((string) $registrant->email))
            : '';

        if ($registrantEmail === '' || !hash_equals($registrantEmail, $email)) {
            throw EventManager_Controller::userError(
                new Tinebase_Exception_AccessDenied('You are not allowed to access this registration')
            );
        }
    }

    private static function _configNodeId($config): ?string
    {
        $nodeId = is_array($config) ? ($config['node_id'] ?? null) : ($config->node_id ?? null);
        return empty($nodeId) ? null : (string) $nodeId;
    }

    /**
     * whether the file is a file to acknowledge of the form of the event
     */
    private function _eventFormReferencesNode(string $eventId, string $nodeId): bool
    {
        $formId = $this->_getFormIdOfEvent($eventId);
        return null !== $formId && Forms_Controller_Form::getInstance()->referencesNode($formId, $nodeId);
    }

    /**
     * whether the file is an uploaded file of the answers of the registration
     */
    private function _registrationReferencesNode($registration, string $nodeId): bool
    {
        $response = $this->getFormResponse($registration->getId());
        return null !== $response
            && Forms_Controller_FormResponse::getInstance()->referencesNode($response->getId(), $nodeId);
    }

    /**
     * uploads a file for a question of the form (before the registration is sent): the temp file id is the answer,
     * Forms stores the file when the registration is saved. Needs the token of the verified email address.
     */
    public function publicApiPostFormFile($event_id, $item_id): \Laminas\Diactoros\Response
    {
        $assertAclUsage = $this->assertPublicUsage();
        try {
            $this->_getEmailFromToken((string) ($_POST['token'] ?? ''));
            // no uploads for draft events
            EventManager_Controller_Event::getInstance()->getPublicEvent((string) $event_id);

            $form = EventManager_Controller_Event::getInstance()->getForm((string) $event_id);
            $item = $form?->{Forms_Model_Form::FLD_ITEMS}->getById((string) $item_id);
            if (!$item || Forms_Model_FormItem::TYPE_FILE_UPLOAD !== $item->{Forms_Model_FormItem::FLD_TYPE}) {
                throw EventManager_Controller::userError(
                    new Tinebase_Exception_AccessDenied('This question does not accept uploads')
                );
            }

            $file = $_FILES['file'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw EventManager_Controller::userError(
                    new Tinebase_Exception_Record_Validation('No valid file uploaded')
                );
            }
            try {
                // the upload of Tinebase: virus scan, the type of the file is detected from its content (not the one
                // the client sends) - the page posts multipart/form-data (no X-Requested-With)
                $tempFile = Tinebase_TempFile::getInstance()->uploadTempFile();
            } catch (Tinebase_Exception_NotFound) {
                // not uploaded by http
                throw EventManager_Controller::userError(new Tinebase_Exception_Record_NotAllowed('Invalid upload'));
            }
            if (!$this->isFormsFileAllowed($tempFile, $item)) {
                $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
                throw EventManager_Controller::userError($translate->_('This type of file is not allowed.'));
            }

            $response = new \Laminas\Diactoros\Response(headers: ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode([
                'id'    => $tempFile->getId(),
                'name'  => $tempFile->name,
                'size'  => $tempFile->size,
            ]));
        } catch (Tinebase_Exception_AccessDenied $tead) {
            Tinebase_Exception::log($tead);
            $response = new \Laminas\Diactoros\Response('php://memory', 403, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => $tead->getMessage()]));
        } catch (Tinebase_Exception_NotFound $tenf) {
            // unknown or draft event
            $response = new \Laminas\Diactoros\Response('php://memory', 404, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => $tenf->getMessage()]));
        } catch (Tinebase_Exception_SystemGeneric $tesg) {
            $response = new \Laminas\Diactoros\Response('php://memory', 422, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => $tesg->getMessage()]));
        } catch (Tinebase_Exception_Record_Validation | Tinebase_Exception_Record_NotAllowed $e) {
            Tinebase_Exception::log($e);
            $response = new \Laminas\Diactoros\Response('php://memory', 400, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
        } catch (Throwable $t) {
            Tinebase_Exception::log($t);
            $response = new \Laminas\Diactoros\Response('php://memory', 500, ['Content-Type' => 'application/json']);
            $response->getBody()->write(json_encode(['error' => 'Upload failed']));
        } finally {
            $assertAclUsage();
        }
        return $response;
    }

    /**
     * the checks of the virus scan before a download, like the Filemanager (Filemanager_Controller_Node::getFileNode())
     * and WebDAV: a new file the scan hides (only its uploader sees it) is not found, a file whose scan is pending or a
     * quarantined file is refused - with the reason, the registration page tells the visitor why
     *
     * Without a login the public routes run as the anonymous system user - one account for all visitors: for the files
     * registrants uploaded without a login every visitor counts as the uploader, only the quarantine applies to them
     * (the token check of the route limits them to the registrant).
     *
     * @throws Tinebase_Exception_NotFound
     * @throws EventManager_Exception_AvScan
     */
    private function _assertNotBlockedByAvScan(Tinebase_Model_Tree_Node $node): void
    {
        switch ($node->getDownloadBlocker()) {
            case Tinebase_Model_Tree_Node::DOWNLOAD_BLOCKER_HIDDEN:
                throw new Tinebase_Exception_NotFound('File not found');
            case Tinebase_Model_Tree_Node::DOWNLOAD_BLOCKER_AV_SCAN_PENDING:
                throw new EventManager_Exception_AvScan(EventManager_Exception_AvScan::PENDING);
            case Tinebase_Model_Tree_Node::DOWNLOAD_BLOCKER_QUARANTINED:
                throw new EventManager_Exception_AvScan(EventManager_Exception_AvScan::QUARANTINED);
        }
    }
}
