<?php
/**
 * WorkingTimeScheme controller for HumanResources application
 *
 * @package     HumanResources
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 * @copyright   Copyright (c) 2012-2022 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * WorkingTimeScheme controller class for HumanResources application
 *
 * @package     HumanResources
 * @subpackage  Controller
 */
class HumanResources_Controller_WorkingTimeScheme extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<HumanResources_Controller_WorkingTimeScheme> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * duplicate check fields / if this is NULL -> no duplicate check
     *
     * @var array
     */
    protected $_duplicateCheckFields = [['title']];

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct() {
        $this->_applicationName = HumanResources_Config::APP_NAME;
        $this->_backend = new HumanResources_Backend_WorkingTimeScheme();
        $this->_modelName = HumanResources_Model_WorkingTimeScheme::class;
        $this->_purgeRecords = false;
        // activate this if you want to use containers
        $this->_doContainerACLChecks = true;
    }

    /**
     * check rights
     *
     * @param string $_action {get|create|update|delete}
     * @return void
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _checkRight($_action)
    {
        if (! $this->_doRightChecks) {
            return;
        }

        if (self::ACTION_GET !== $_action && !Tinebase_Core::getUser()
                ->hasRight(HumanResources_Config::APP_NAME, HumanResources_Acl_Rights::MANAGE_EMPLOYEE)) {
            throw new Tinebase_Exception_AccessDenied('You are not allowed to ' . $_action . ' working time schemes.');
        }
        parent::_checkRight($_action);
    }

    protected function _checkGrant($_record, $_action, $_throw = TRUE, $_errorMessage = 'No Permission.', $_oldRecord = NULL)
    {
        /** @var HumanResources_Model_FreeTime $_record */
        if (!$this->_doContainerACLChecks) {
            return true;
        }

        // if we have manage_employee right, we have all grants
        if (Tinebase_Core::getUser()->hasRight(HumanResources_Config::APP_NAME, HumanResources_Acl_Rights::MANAGE_EMPLOYEE)) {
            return true;
        }

        // if you dont have manage_employee, you may only GET
        if (self::ACTION_GET !== $_action) {
            if ($_throw) {
                throw new Tinebase_Exception_AccessDenied($_errorMessage);
            }
            return false;
        }

        if (HumanResources_Model_WorkingTimeScheme::TYPES_INDIVIDUAL !==
                $_record->{HumanResources_Model_WorkingTimeScheme::FLDS_TYPE}) {
            // if we have update employee data on any division -> we see all shared / templates everything
            $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(HumanResources_Model_Division::class, [
                ['field' => 'container_id', 'operator' => 'specialNode', 'value' => 'all'],
            ]);
            $filter->setRequiredGrants([HumanResources_Model_DivisionGrants::UPDATE_EMPLOYEE_DATA]);
            $divisionCtrl = HumanResources_Controller_Division::getInstance();
            $oldValue = $divisionCtrl->doContainerACLChecks(false);
            try {
                /** @phpstan-ignore-next-line */
                if (0 < $divisionCtrl->searchCount($filter)) {
                    return true;
                }
            } finally {
                $divisionCtrl->doContainerACLChecks($oldValue);
            }
        }

        // if we see a contract with this working time scheme, we do see the working time scheme
        /** @phpstan-ignore-next-line */
        if (0 < HumanResources_Controller_Contract::getInstance()->searchCount(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(HumanResources_Model_Contract::class, [
                    ['field' => HumanResources_Model_Contract::FLD_WORKING_TIME_SCHEME, 'operator' => 'equals', 'value' => $_record->getId()],
                ]))) {
            return true;
        }

        if ($_throw) {
            throw new Tinebase_Exception_AccessDenied($_errorMessage);
        }
        return false;
    }

    /**
     * Removes containers where current user has no access to
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param string $_action get|update
     */
    public function checkFilterACL(Tinebase_Model_Filter_FilterGroup $_filter, $_action = self::ACTION_GET)
    {
        if (!$this->_doContainerACLChecks) {
            return;
        }

        // DO NOT CALL PARENT, we do not have a container! this is a pure fake filter acl function!

        // if we have manage_employee right, we need no acl filter
        if (Tinebase_Core::getUser()->hasRight(HumanResources_Config::APP_NAME, HumanResources_Acl_Rights::MANAGE_EMPLOYEE)) {
            return;
        }

        if (self::ACTION_GET !== $_action) {
            throw new Tinebase_Exception_AccessDenied('You are not allowed to ' . $_action . ' working time schemes.');
        }

        if ($_filter->getCondition() !== Tinebase_Model_Filter_FilterGroup::CONDITION_AND) {
            $_filter->andWrapItself();
        }

        $orWrapper = new Tinebase_Model_Filter_FilterGroup([], Tinebase_Model_Filter_FilterGroup::CONDITION_OR);

        // if we have update employee data on any division -> we see all shared / templates
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(HumanResources_Model_Division::class, [
            ['field' => 'container_id', 'operator' => 'specialNode', 'value' => 'all'],
        ]);
        $filter->setRequiredGrants([HumanResources_Model_DivisionGrants::UPDATE_EMPLOYEE_DATA]);
        $divisionCtrl = HumanResources_Controller_Division::getInstance();
        $oldValue = $divisionCtrl->doContainerACLChecks(false);
        try {
            /** @phpstan-ignore-next-line */
            if (0 < $divisionCtrl->searchCount($filter)) {
                // add where type !== individual
                $orWrapper->addFilter(
                    $_filter->createFilter(['field' => HumanResources_Model_WorkingTimeScheme::FLDS_TYPE, 'operator' => 'not', 'value' => HumanResources_Model_WorkingTimeScheme::TYPES_INDIVIDUAL])
                );
            }
        } finally {
            $divisionCtrl->doContainerACLChecks($oldValue);
        }

        // add or where id in (?) <- distinct wts ids from contracts that we see
        $wtsIds = array_keys(HumanResources_Controller_Contract::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(HumanResources_Model_Contract::class),
            /*Pagi*/null, /*Rels*/ false, [HumanResources_Model_Contract::FLD_WORKING_TIME_SCHEME]
        ));
        $orWrapper->addFilter($_filter->createFilter(['field' => 'id', 'operator' => 'in', 'value' => $wtsIds]));

        $_filter->addFilterGroup($orWrapper);
    }


    /**
     * get working time account for given employee
     *
     * NOTE: only one generic ta yet!
     *
     * @param ?HumanResources_Model_Employee $employee
     * @return Timetracker_Model_Timeaccount
     */
    public function getWorkingTimeAccount(?HumanResources_Model_Employee $employee)
    {
        $tac = Timetracker_Controller_Timeaccount::getInstance();
        $dc = HumanResources_Controller_Division::getInstance();

        $assertACLUsageCallbacks = [
            $tac->assertPublicUsage(),
            $dc->assertPublicUsage(),
        ];
        $division = $employee && $employee->division_id ? $dc->get($employee->division_id) : null;
        $timeaccountId = ($division ? $division->{HumanResources_Model_Division::FLD_WORKING_TIME_TIMEACCOUNT_ID} : null) ?:
            HumanResources_Config::getInstance()->get(HumanResources_Config::WORKING_TIME_TIMEACCOUNT);

        try {
            if ($timeaccountId) {
                try {
                    $timeaccount = $tac->get($timeaccountId);
                } catch (Tinebase_Exception_NotFound $e) {
                    $timeaccount = null;
                    if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) Tinebase_Core::getLogger()->WARN(__METHOD__ . '::' . __LINE__
                        . " configured workingtime account $timeaccountId can not be found");

                }
            }

            if (! ($timeaccountId && $timeaccount)) {
                $i18n = Tinebase_Translation::getTranslation('HumanResources');
                $timeaccount = $tac->create(new Timetracker_Model_Timeaccount([
                    'number' => 'HRWT',
                    'title' => $i18n->translate('HR Employee Working Time'),

                ]), false);
                HumanResources_Config::getInstance()->set(HumanResources_Config::WORKING_TIME_TIMEACCOUNT, $timeaccount->getId());
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->NOTICE(__METHOD__ . '::' . __LINE__
                    . " created new workingtime account {$timeaccount->getId()}");

            }
        } finally {
            foreach(array_reverse($assertACLUsageCallbacks) as $assertACLUsageCallback) {
                $assertACLUsageCallback();
            }
        }

        return $timeaccount;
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

        $this->_sortBLPipe($_record);
        $this->_checkVersionsAllowed($_record);
    }

    /**
     * inspect update of one record (before update)
     *
     * @param   Tinebase_Record_Interface $_record      the update record
     * @param   Tinebase_Record_Interface $_oldRecord   the current persistent record
     * @return  void
     */
    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);

        $this->_sortBLPipe($_record);
        $this->_checkVersions($_record, $_oldRecord);
    }

    /**
     * if the scheme is used in cleared working time reports, its data and versions before the first month without
     * cleared reports can't be changed anymore - changes need a version valid from this month on
     *
     * @param HumanResources_Model_WorkingTimeScheme $_record
     * @param HumanResources_Model_WorkingTimeScheme $_oldRecord
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _checkVersions($_record, $_oldRecord): void
    {
        $this->_checkVersionsAllowed($_record);
        $versions = $this->_getVersionsAsRecordSet($_record);

        $validFroms = [];
        /** @var HumanResources_Model_WorkingTimeSchemeVersion $version */
        foreach ($versions ?? [] as $version) {
            $validFrom = $version->{HumanResources_Model_WorkingTimeSchemeVersion::FLD_VALID_FROM};
            if ('01' !== $validFrom->format('d')) {
                // _('A version of a working time scheme has to be valid from the first day of a month.')
                $this->_throwVersionException('A version of a working time scheme has to be valid from the first day of a month.');
            }
            if (isset($validFroms[$validFrom->format('Y-m-d')])) {
                // _('There are two versions of the working time scheme valid from the same date.')
                $this->_throwVersionException('There are two versions of the working time scheme valid from the same date.');
            }
            $validFroms[$validFrom->format('Y-m-d')] = true;
        }

        if (null === ($earliest = $this->getEarliestChangeDate($_oldRecord->getId()))) {
            return;
        }

        $changed = $this->getSignature($_record->{HumanResources_Model_WorkingTimeScheme::FLDS_JSON} ?
                $_record : $_oldRecord) !== $this->getSignature($_oldRecord);

        if (!$changed && null !== $versions) {
            // versions valid before $earliest must not be added, changed or removed
            $fixed = function (Tinebase_Record_RecordSet $versions) use ($earliest): array {
                $result = [];
                foreach ($versions as $version) {
                    $validFrom = $version->{HumanResources_Model_WorkingTimeSchemeVersion::FLD_VALID_FROM};
                    if ($validFrom->isEarlier($earliest)) {
                        $result[$validFrom->format('Y-m-d')] = $this->getSignature($version);
                    }
                }
                ksort($result);
                return $result;
            };
            $changed = $fixed($versions) !== $fixed($_oldRecord->getVersions());
        }

        if ($changed) {
            $translation = Tinebase_Translation::getTranslation(HumanResources_Config::APP_NAME);
            $isShared = HumanResources_Model_WorkingTimeScheme::TYPES_SHARED ===
                $_oldRecord->{HumanResources_Model_WorkingTimeScheme::FLDS_TYPE};
            $this->_throwVersionException(sprintf(
                $isShared ?
                    // phpcs:ignore Generic.Files.LineLength.TooLong -- one string for the translation extraction
                    $translation->_('There are cleared working time reports with this working time scheme. Changes are possible with a version valid from %s on only.') :
                    // phpcs:ignore Generic.Files.LineLength.TooLong -- one string for the translation extraction
                    $translation->_('There are cleared working time reports with this working time scheme. Changes need a new contract valid from %s on.'),
                Tinebase_Translation::dateToStringInTzAndLocaleFormat($earliest, null, null, 'date')
            ), false);
        }
    }

    /**
     * only shared schemes have versions: a change of the working time of a single employee (individual scheme) is a
     * new contract, templates are copied into individual schemes
     *
     * @param HumanResources_Model_WorkingTimeScheme $_record
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _checkVersionsAllowed($_record): void
    {
        $versions = $this->_getVersionsAsRecordSet($_record);
        if (
            null !== $versions && $versions->count() > 0 && HumanResources_Model_WorkingTimeScheme::TYPES_SHARED !==
                $_record->{HumanResources_Model_WorkingTimeScheme::FLDS_TYPE}
        ) {
            // _('Only shared working time schemes can have versions.')
            $this->_throwVersionException('Only shared working time schemes can have versions.');
        }
    }

    protected function _throwVersionException(string $message, bool $translate = true): void
    {
        $translation = Tinebase_Translation::getTranslation(HumanResources_Config::APP_NAME);
        $tesg = new Tinebase_Exception_SystemGeneric(
            $translate ? $translation->_($message) : $message,
            600,
            HumanResources_Config::APP_NAME
        );
        $tesg->setTitle($translation->_('Working time scheme not editable')); // _('Working time scheme not editable')
        throw $tesg;
    }

    /**
     * @param HumanResources_Model_WorkingTimeScheme $_record
     * @return Tinebase_Record_RecordSet|null the versions given with the record, null if not given
     */
    protected function _getVersionsAsRecordSet($_record): ?Tinebase_Record_RecordSet
    {
        $versions = $_record->{HumanResources_Model_WorkingTimeScheme::FLDS_VERSIONS};
        if ($versions instanceof Tinebase_Record_RecordSet) {
            return $versions;
        }
        if (!is_array($versions)) {
            return null;
        }
        // as in \Tinebase_Controller_Record_Abstract::_updateDependentRecords
        $result = new Tinebase_Record_RecordSet(HumanResources_Model_WorkingTimeSchemeVersion::class);
        foreach ($versions as $versionData) {
            if ($versionData instanceof HumanResources_Model_WorkingTimeSchemeVersion) {
                $result->addRecord($versionData);
                continue;
            }
            $version = new HumanResources_Model_WorkingTimeSchemeVersion([], true);
            $version->setFromJsonInUsersTimezone($versionData);
            $result->addRecord($version);
        }
        return $result;
    }

    /**
     * the first day of the first month without cleared working time reports of the contracts using the scheme
     *
     * @param string $wtsId
     * @return Tinebase_DateTime|null null if there are no cleared working time reports using the scheme
     */
    public function getEarliestChangeDate(string $wtsId): ?Tinebase_DateTime
    {
        $contractCtrl = HumanResources_Controller_Contract::getInstance();
        $dwtrCtrl = HumanResources_Controller_DailyWTReport::getInstance();
        $raiis = [
            new Tinebase_RAII($contractCtrl->assertPublicUsage()),
            new Tinebase_RAII($dwtrCtrl->assertPublicUsage()),
        ];

        $lastCleared = null;
        $contracts = $contractCtrl->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            HumanResources_Model_Contract::class,
            [
                ['field' => HumanResources_Model_Contract::FLD_WORKING_TIME_SCHEME, 'operator' => 'equals',
                    'value' => $wtsId],
            ]
        ));
        foreach ($contracts as $contract) {
            /** @var ?HumanResources_Model_DailyWTReport $report */
            $report = $dwtrCtrl->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                    HumanResources_Model_DailyWTReport::class,
                    array_merge([
                        ['field' => 'employee_id', 'operator' => 'equals',
                            'value' => $contract->getIdFromProperty('employee_id')],
                        ['field' => 'is_cleared', 'operator' => 'equals', 'value' => true],
                        ['field' => 'date', 'operator' => 'after_or_equals', 'value' => $contract->start_date],
                    ], $contract->end_date ? [
                        ['field' => 'date', 'operator' => 'before_or_equals', 'value' => $contract->end_date],
                    ] : [])
                ),
                new Tinebase_Model_Pagination(['sort' => 'date', 'dir' => 'DESC', 'limit' => 1])
            )->getFirstRecord();
            if ($report && (!$lastCleared || $report->date->isLater($lastCleared))) {
                $lastCleared = $report->date;
            }
        }
        unset($raiis);

        if (null === $lastCleared) {
            return null;
        }
        $result = $lastCleared->getClone();
        $result->setDate((int) $result->format('Y'), (int) $result->format('m') + 1, 1);
        $result->setTime(0, 0, 0);
        $result->hasTime(false);
        return $result;
    }

    /**
     * signature of the working time relevant data (working hours of the weekdays and working time rules)
     *
     * @param HumanResources_Model_WorkingTimeScheme|HumanResources_Model_WorkingTimeSchemeVersion $record
     * @param bool $withVersions include the versions of a working time scheme
     * @return string
     */
    public function getSignature(Tinebase_Record_Interface $record, bool $withVersions = false): string
    {
        $json = $record->{HumanResources_Model_WorkingTimeScheme::FLDS_JSON};
        if (is_string($json)) {
            $json = json_decode($json, true);
        }
        $days = array_map('floatval', array_values($json['days'] ?? []));

        $blPipe = [];
        $pipe = $record->{HumanResources_Model_WorkingTimeScheme::FLDS_BLPIPE};
        if (is_array($pipe)) {
            $pipe = new Tinebase_Record_RecordSet(HumanResources_Model_BLDailyWTReport_Config::class, $pipe);
        }
        if ($pipe instanceof Tinebase_Record_RecordSet) {
            /** @var Tinebase_Model_BLConfig $blConfig */
            foreach ($pipe as $blConfig) {
                $configRecord = $blConfig->{Tinebase_Model_BLConfig::FLDS_CONFIG_RECORD};
                $blPipe[] = [
                    $blConfig->{Tinebase_Model_BLConfig::FLDS_CLASSNAME},
                    $this->_normalizeSignatureData($configRecord instanceof Tinebase_Record_Interface ?
                        $configRecord->toArray() : (array) $configRecord),
                ];
            }
            // the order of the pipe is defined by the config records, not by the order they are given in
            sort($blPipe);
        }

        $signature = ['days' => $days, 'blpipe' => $blPipe];
        if ($withVersions && $record instanceof HumanResources_Model_WorkingTimeScheme) {
            $versions = $this->_getVersionsAsRecordSet($record) ?? $record->getVersions();
            $signature['versions'] = [];
            foreach ($versions as $version) {
                $signature['versions'][$version->{HumanResources_Model_WorkingTimeSchemeVersion::FLD_VALID_FROM}
                    ->format('Y-m-d')] = $this->getSignature($version);
            }
            ksort($signature['versions']);
        }

        return json_encode($signature);
    }

    protected function _normalizeSignatureData(array $data): array
    {
        $ignore = ['id', 'created_by', 'creation_time', 'last_modified_by', 'last_modified_time', 'is_deleted',
            'deleted_by', 'deleted_time', 'seq', 'notes', 'tags', 'relations', 'attachments', 'customfields',
            'account_grants'];
        $result = [];
        foreach ($data as $key => $value) {
            if (in_array($key, $ignore, true)) {
                continue;
            }
            if (is_array($value)) {
                $value = $this->_normalizeSignatureData($value);
            } elseif (is_bool($value)) {
                $value = (int) $value;
            } elseif (is_numeric($value)) {
                $value = (float) $value;
            } elseif ('' === $value) {
                $value = null;
            }
            $result[$key] = $value;
        }
        ksort($result);
        return $result;
    }

    protected function _sortBLPipe($_record)
    {
        if (!empty($_record->{HumanResources_Model_WorkingTimeScheme::FLDS_BLPIPE})) {
            if (is_array($_record->{HumanResources_Model_WorkingTimeScheme::FLDS_BLPIPE})) {

                $_record->{HumanResources_Model_WorkingTimeScheme::FLDS_BLPIPE} = new Tinebase_Record_RecordSet(
                    HumanResources_Model_BLDailyWTReport_Config::class,
                    $_record->{HumanResources_Model_WorkingTimeScheme::FLDS_BLPIPE});

                $_record->{HumanResources_Model_WorkingTimeScheme::FLDS_BLPIPE}->sort(
                    function(Tinebase_Model_BLConfig $val1, Tinebase_Model_BLConfig $val2) {
                        return $val1->{Tinebase_Model_BLConfig::FLDS_CONFIG_RECORD}
                            ->cmp($val2->{Tinebase_Model_BLConfig::FLDS_CONFIG_RECORD});
                    });
            }
        }
    }
}
