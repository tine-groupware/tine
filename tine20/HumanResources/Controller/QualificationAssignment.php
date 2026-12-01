<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     HumanResources
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

use HumanResources_Model_QualificationAssignment as Assignment;
use HumanResources_Model_Qualification as Qualification;

/**
 * controller of the qualifications of persons (employees, contacts)
 *
 * acl (both are required):
 * - the holder: the acl is delegated to the controller of the holder (dynamic record), writing the qualifications of
 *   a person requires the update grant of the person (employee: updateEmployeeData, contact: edit)
 * - the container of the qualification: read for reading, edit for writing
 *
 * @package     HumanResources
 * @subpackage  Controller
 *
 * @extends Tinebase_Controller_Record_Abstract<HumanResources_Model_QualificationAssignment>
 */
class HumanResources_Controller_QualificationAssignment extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<HumanResources_Controller_QualificationAssignment> */
    use Tinebase_Controller_SingletonTrait;

    // grants of the container of the qualification
    protected $_requiredFilterACLget = [Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_ADMIN];
    protected $_requiredFilterACLupdate = [Tinebase_Model_Grants::GRANT_EDIT, Tinebase_Model_Grants::GRANT_ADMIN];
    protected $_requiredFilterACLsync = [Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_ADMIN];
    protected $_requiredFilterACLexport = [Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_ADMIN];

    protected function __construct()
    {
        $this->_applicationName = HumanResources_Config::APP_NAME;
        $this->_modelName = Assignment::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => $this->_modelName,
            Tinebase_Backend_Sql::TABLE_NAME    => Assignment::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true,
        ]);
        $this->_purgeRecords = false;
        $this->_doContainerACLChecks = true;
    }

    /**
     * acl of the holder (dynamic delegate acl field, added by the parent) and of the container of the qualification
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param string $_action get|update
     */
    public function checkFilterACL(Tinebase_Model_Filter_FilterGroup $_filter, $_action = self::ACTION_GET)
    {
        if (!$this->_doContainerACLChecks) {
            return;
        }

        $hasQualificationAcl = false;
        foreach ($_filter->getAclFilters() as $aclFilter) {
            if (
                $aclFilter instanceof Tinebase_Model_Filter_DelegatedAcl &&
                Assignment::FLD_QUALIFICATION_ID === $aclFilter->getField()
            ) {
                $hasQualificationAcl = true;
            }
        }

        // sets the required grants of the controller (= of the container of the qualification) for the action
        parent::checkFilterACL($_filter, $_action);

        if (!$hasQualificationAcl) {
            $qualificationAcl = new Tinebase_Model_Filter_DelegatedAcl(
                Assignment::FLD_QUALIFICATION_ID,
                null,
                null,
                array_merge($_filter->getOptions(), ['modelName' => $this->_modelName])
            );
            $qualificationAcl->setRequiredGrants($this->_getRequiredFilterACL($_action));
            $qualificationAcl->isImplicit(true);
            $_filter->addFilter($qualificationAcl);
        }
    }

    protected function _getRequiredFilterACL(string $_action): array
    {
        return match ($_action) {
            self::ACTION_UPDATE => $this->_requiredFilterACLupdate,
            'export' => $this->_requiredFilterACLexport,
            'sync' => $this->_requiredFilterACLsync,
            default => $this->_requiredFilterACLget,
        };
    }

    /**
     * @param Assignment $_record
     * @param string $_action
     * @param bool $_throw
     * @param string $_errorMessage
     * @param Assignment $_oldRecord
     * @return bool
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _checkGrant(
        $_record,
        $_action,
        $_throw = true,
        $_errorMessage = 'No Permission.',
        $_oldRecord = null
    ) {
        if (!$this->_doContainerACLChecks) {
            return true;
        }

        $isRead = self::ACTION_GET === $_action;
        if (!$this->_checkQualificationGrant($_record, $isRead)) {
            if ($_throw) {
                throw new Tinebase_Exception_AccessDenied($_errorMessage);
            }
            return false;
        }

        // writing the qualifications of a person is an update of the person
        return parent::_checkGrant(
            $_record,
            $isRead ? self::ACTION_GET : self::ACTION_UPDATE,
            $_throw,
            $_errorMessage,
            $_oldRecord
        );
    }

    protected function _checkQualificationGrant(Assignment $_record, bool $_isRead): bool
    {
        $qualificationId = $_record->getIdFromProperty(Assignment::FLD_QUALIFICATION_ID);
        if (empty($qualificationId)) {
            return false;
        }
        try {
            $qualification = $this->_getQualification($qualificationId);
        } catch (Tinebase_Exception_NotFound) {
            return false;
        }

        $user = Tinebase_Core::getUser();
        $containerId = $qualification->{Qualification::FLD_CONTAINER_ID};
        return $user->hasGrant($containerId, Tinebase_Model_Grants::GRANT_ADMIN) ||
            $user->hasGrant($containerId, $_isRead ? Tinebase_Model_Grants::GRANT_READ :
                Tinebase_Model_Grants::GRANT_EDIT);
    }

    /**
     * the qualification without acl check (the acl of the qualification is checked by the caller)
     */
    protected function _getQualification(string $_id): Qualification
    {
        /** @var Qualification $qualification */
        $qualification = HumanResources_Controller_Qualification::getInstance()->getBackend()->get($_id);
        return $qualification;
    }

    /**
     * @param Assignment $_record
     */
    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        parent::_inspectBeforeCreate($_record);
        $this->_inspectAssignment($_record);
    }

    /**
     * @param Assignment $_record
     * @param Assignment $_oldRecord
     */
    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);
        $this->_inspectAssignment($_record);

        $validUntil = $_record->{Assignment::FLD_VALID_UNTIL};
        $oldValidUntil = $_oldRecord->{Assignment::FLD_VALID_UNTIL};
        if ((string)$validUntil !== (string)$oldValidUntil) {
            // e.g. renewed - remind again before the new expiry
            $_record->{Assignment::FLD_REMINDER_SENT_TIME} = null;
        }
    }

    /**
     * sends the reminders of the qualifications expiring within the reminder days of their qualification (once per
     * expiry) - scheduler task
     */
    public function sendReminders(): bool
    {
        if (!HumanResources_Config::getInstance()->featureEnabled(HumanResources_Config::FEATURE_QUALIFICATIONS)) {
            return true;
        }

        $oldAcl = $this->doContainerACLChecks(false);
        try {
            $assignments = $this->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Assignment::class, [
                ['field' => 'validity', 'operator' => 'equals',
                    'value' => HumanResources_Config::QUALIFICATION_VALIDITY_EXPIRING],
                ['field' => Assignment::FLD_REMINDER_SENT_TIME, 'operator' => 'isnull', 'value' => null],
            ]));
            (new Tinebase_Record_Expander(Assignment::class, [
                Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                    Assignment::FLD_QUALIFICATION_ID => [
                        Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                            Qualification::FLD_RESPONSIBLES => [],
                        ],
                    ],
                    Assignment::FLD_HOLDER_ID => [],
                ],
            ]))->expand($assignments);

            /** @var Assignment $assignment */
            foreach ($assignments as $assignment) {
                try {
                    $this->_sendReminder($assignment);
                } catch (Exception $e) {
                    Tinebase_Exception::log($e);
                    continue;
                }
                $this->_backend->updateMultiple([$assignment->getId()], [
                    Assignment::FLD_REMINDER_SENT_TIME => Tinebase_DateTime::now()->toString(),
                ]);
            }
        } finally {
            $this->doContainerACLChecks($oldAcl);
        }

        return true;
    }

    protected function _sendReminder(Assignment $_assignment): void
    {
        $accountIds = $this->getReminderAccountIds($_assignment);
        if (empty($accountIds)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' No recipients for the reminder of qualification of a person ' . $_assignment->getId());
            }
            return;
        }

        $recipients = new Tinebase_Record_RecordSet(Addressbook_Model_Contact::class);
        foreach ($accountIds as $accountId) {
            try {
                $user = Tinebase_User::getInstance()->getFullUserById($accountId);
                $recipients->addRecord(Addressbook_Controller_Contact::getInstance()->getBackend()
                    ->get($user->contact_id));
            } catch (Tinebase_Exception_NotFound) {
                continue;
            }
        }

        $translation = Tinebase_Translation::getTranslation(HumanResources_Config::APP_NAME);
        $qualification = $_assignment->{Assignment::FLD_QUALIFICATION_ID};
        $holder = $_assignment->{Assignment::FLD_HOLDER_ID};
        $holderTitle = $holder instanceof Tinebase_Record_Interface ? $holder->getTitle() : (string)$holder;
        $validUntil = Tinebase_Translation::dateToStringInTzAndLocaleFormat(
            $_assignment->{Assignment::FLD_VALID_UNTIL},
            'UTC',
            null,
            'date'
        );

        $subject = sprintf(
            $translation->_('The qualification "%1$s" of %2$s expires on %3$s'),
            $qualification->getTitle(),
            $holderTitle,
            $validUntil
        );
        Tinebase_Notification::getInstance()->send(
            Tinebase_Core::getUser(),
            $recipients->asArray(),
            $subject,
            $subject . PHP_EOL
        );
    }

    /**
     * the users reminded of the expiry of the qualification of a person:
     * - the holder (if the qualification reminds the holder and the holder has an account)
     * - the responsibles of the qualification, or if there are none: the supervisor of an employee / the reminder
     *   group (config) for contacts
     *
     * @param Assignment $_assignment with expanded qualification (and responsibles)
     * @return string[]
     */
    public function getReminderAccountIds(Assignment $_assignment): array
    {
        $qualification = $_assignment->{Assignment::FLD_QUALIFICATION_ID};
        if (!$qualification instanceof Qualification) {
            $qualification = $this->_getQualification($_assignment->getIdFromProperty(Assignment::FLD_QUALIFICATION_ID));
        }
        $holderModel = $_assignment->{Assignment::FLD_HOLDER_MODEL};
        // the holder of the assignment might be reduced (e.g. by the expander) - get the full holder
        /** @var Tinebase_Controller_Record_Abstract $holderCtrl */
        $holderCtrl = Tinebase_Core::getApplicationInstance($holderModel, '', true);
        $holder = $holderCtrl->getBackend()->get($_assignment->getIdFromProperty(Assignment::FLD_HOLDER_ID));

        $accountIds = [];
        if ($qualification->{Qualification::FLD_NOTIFY_HOLDER} && $holder->account_id) {
            $accountIds[] = $holder->getIdFromProperty('account_id');
        }

        $responsibles = $qualification->{Qualification::FLD_RESPONSIBLES};
        if (!$responsibles instanceof Tinebase_Record_RecordSet) {
            $responsibles = HumanResources_Controller_QualificationResponsible::getInstance()->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(HumanResources_Model_QualificationResponsible::class, [
                    ['field' => HumanResources_Model_QualificationResponsible::FLD_QUALIFICATION_ID,
                        'operator' => 'equals', 'value' => $qualification->getId()],
                ])
            );
        }

        if ($responsibles->count() > 0) {
            /** @var HumanResources_Model_QualificationResponsible $responsible */
            foreach ($responsibles as $responsible) {
                $accountIds = array_merge($accountIds, $responsible->getAccountIds());
            }
        } elseif ($holder instanceof HumanResources_Model_Employee) {
            if ($supervisorId = $holder->getIdFromProperty('supervisor_id')) {
                try {
                    $supervisor = HumanResources_Controller_Employee::getInstance()->getBackend()->get($supervisorId);
                    if ($supervisor->account_id) {
                        $accountIds[] = $supervisor->getIdFromProperty('account_id');
                    }
                } catch (Tinebase_Exception_NotFound) {
                }
            }
        } elseif ($groupId = HumanResources_Config::getInstance()->get(HumanResources_Config::QUALIFICATION_REMINDER_GROUP)) {
            try {
                $accountIds = array_merge($accountIds, Tinebase_Group::getInstance()->getGroupMembers($groupId));
            } catch (Tinebase_Exception_NotFound) {
            }
        }

        return array_values(array_unique(array_filter($accountIds)));
    }

    /**
     * validates the holder and sets valid_until from the validity of the qualification
     *
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _inspectAssignment(Assignment $_record): void
    {
        $translation = Tinebase_Translation::getTranslation(HumanResources_Config::APP_NAME);
        $qualification = $this->_getQualification($_record->getIdFromProperty(Assignment::FLD_QUALIFICATION_ID));

        if (Addressbook_Model_Contact::class === $_record->{Assignment::FLD_HOLDER_MODEL}) {
            $config = HumanResources_Config::getInstance();
            if (!$config->featureEnabled(HumanResources_Config::FEATURE_QUALIFICATIONS_CONTACTS)) {
                throw new Tinebase_Exception_SystemGeneric(
                    $translation->_('Qualifications can not be assigned to contacts.')
                );
            }
            if (!$qualification->{Qualification::FLD_ALLOW_CONTACTS}) {
                throw new Tinebase_Exception_SystemGeneric(sprintf(
                    $translation->_('The qualification "%s" can not be assigned to contacts.'),
                    $qualification->getTitle()
                ));
            }
            if ($this->_getEmployeeOfContact($_record->getIdFromProperty(Assignment::FLD_HOLDER_ID))) {
                throw new Tinebase_Exception_SystemGeneric(
                    $translation->_('The contact is an employee, please assign the qualification to the employee.')
                );
            }
        }

        $_record->setValidUntilFromQualification($qualification);
    }

    /**
     * returns the employee whose account belongs to the contact
     */
    protected function _getEmployeeOfContact(string $_contactId): ?HumanResources_Model_Employee
    {
        try {
            $contact = Addressbook_Controller_Contact::getInstance()->getBackend()->get($_contactId);
        } catch (Tinebase_Exception_NotFound) {
            return null;
        }
        if (empty($contact->account_id)) {
            return null;
        }
        /** @var ?HumanResources_Model_Employee $employee */
        $employee = HumanResources_Controller_Employee::getInstance()->getBackend()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(HumanResources_Model_Employee::class, [
                ['field' => 'account_id', 'operator' => 'equals', 'value' => $contact->account_id],
            ])
        )->getFirstRecord();
        return $employee;
    }

    /**
     * deletes the qualifications of the deleted holders
     *
     * @param string $_holderModel
     * @param string[] $_holderIds
     */
    public function deleteByHolder(string $_holderModel, array $_holderIds): void
    {
        if (empty($_holderIds)) {
            return;
        }
        $oldAcl = $this->doContainerACLChecks(false);
        try {
            $this->deleteByFilter(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Assignment::class, [
                ['field' => Assignment::FLD_HOLDER_MODEL, 'operator' => 'equals', 'value' => $_holderModel],
                ['field' => Assignment::FLD_HOLDER_ID, 'operator' => 'in', 'value' => $_holderIds],
            ]));
        } finally {
            $this->doContainerACLChecks($oldAcl);
        }
    }
}
