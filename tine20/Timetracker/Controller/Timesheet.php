<?php
/**
 * Timesheet controller for Timetracker application
 * 
 * @package     Timetracker
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2007-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * Timesheet controller class for Timetracker application
 * 
 * @package     Timetracker
 * @subpackage  Controller
 */
class Timetracker_Controller_Timesheet extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Timetracker_Controller_Timesheet> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * should deadline be checked
     * 
     * @var boolean
     */
    protected $_doCheckDeadline = TRUE;

    /**
     * custom acl switch
     *
     * @var boolean
     */
    protected $_doTimesheetContainerACLChecks = TRUE;

    /**
     * check deadline or not
     * 
     * @return boolean
     */
    public function doCheckDeadLine()
    {
        $value = (func_num_args() === 1) ? (bool) func_get_arg(0) : NULL;
        return $this->_setBooleanMemberVar('_doCheckDeadline', $value);
    }
    /**
     * the constructor
     *
     * don't use the constructor. use the singleton 
     */
    protected function __construct() {
        
        // config
        $this->_applicationName = Timetracker_Config::APP_NAME;
        $this->_backend = new Timetracker_Backend_Timesheet();
        $this->_modelName = Timetracker_Model_Timesheet::class;
        $this->_resolveCustomFields = TRUE;
        
        // disable container ACL checks as we don't init the 'Shared Timesheets' grants in the setup
        $this->_doContainerACLChecks = FALSE;
        
        // use modlog and don't completely delete records
        $this->_purgeRecords = FALSE;
    }
    
    /**
     * field grants for specific timesheet fields
     *
     * @var array
     */
    protected $_fieldGrants = array(
        'is_billable' => array('default' => 1,  'requiredGrant' => Timetracker_Model_TimeaccountGrants::MANAGE_BILLABLE),
        'billed_in'   => array('default' => '', 'requiredGrant' => Tinebase_Model_Grants::GRANT_ADMIN),
        'is_cleared'  => array('default' => 0,  'requiredGrant' => Tinebase_Model_Grants::GRANT_ADMIN),
    );

    /**
     * @deprecated use destroyInstance
     */
    public static function unsetInstance()
    {
        self::destroyInstance();
    }

    /****************************** functions ************************/

    /**
     * get all timesheets for a timeaccount
     *
     * @param string $_timeaccountId
     * @return Tinebase_Record_RecordSet of Timetracker_Model_Timesheet records
     */
    public function getTimesheetsByTimeaccountId($_timeaccountId)
    {
        $filter = new Timetracker_Model_TimesheetFilter(array(
            array('field' => 'timeaccount_id', 'operator' => 'AND', 'value' => array(
                array('field' => 'id', 'operator' => 'equals', 'value' => $_timeaccountId),
            ))
        ));
        
        $records = $this->search($filter);
        
        return $records;
    }
    
    /**
     * find timesheets by the given arguments. the result will be returned in an array
     *
     * @param string $timeaccountId
     * @param Tinebase_DateTime $startDate
     * @param Tinebase_DateTime $endDate
     * @param string $destination
     * @param string $taCostCenter
     * @param string $cacheId
     * @return array
     *
     * @deprecated can be removed?
     */
    public function findTimesheetsByTimeaccountAndPeriod($timeaccountId, $startDate, $endDate, $destination = NULL, $taCostCenter = NULL)
    {
        $filter = new Timetracker_Model_TimesheetFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'timeaccount_id', 'operator' => 'equals', 'value' => $timeaccountId)));
        $filter->addFilter(new Tinebase_Model_Filter_Date(array('field' => 'start_date', 'operator' => 'before', 'value' => $endDate)));
        $filter->addFilter(new Tinebase_Model_Filter_Date(array('field' => 'start_date', 'operator' => 'after', 'value' => $startDate)));
        $filter->addFilter(new Tinebase_Model_Filter_Bool(array('field' => 'is_cleared', 'operator' => 'equals', 'value' => true)));
        
        $timesheets = $this->search($filter);
        
        $matrix = array();
        foreach ($timesheets as $ts) {
            $matrix[] = array(
                'userAccountId' => $ts->account_id,
                'amount' => ($ts->duration / 60),
                'destination' => $destination,
                'taCostCenter' => $taCostCenter
            );
        }
        
        return $matrix;
    }

    /**
     * calculates duration, start and end from given value
     *
     * @param Timetracker_Model_Timesheet $_record
     * @return void
     */
    protected function _calculateTimes(Timetracker_Model_Timesheet $_record)
    {
        $start_date = $_record->start_date instanceof Tinebase_DateTime ? $_record->start_date->format('Y-m-d') :
            substr((string)$_record->start_date, 0, 10);
        $duration = $_record->duration;
        $start = $_record->start_time;
        $end = $_record->end_time;

        // If start and end ist given calculate duration and overwrite default
        if (isset($start) && isset($end)){
            $start = new DateTime($start_date . ' ' . $start);
            $end = new DateTime($start_date . ' ' . $end);

            if ('00:00:00' === $_record->end_time || '00:00' === $_record->end_time) {
                $end->modify('+1 days');
            }
            if ($end < $start) {
                throw new Tinebase_Exception_SystemGeneric('start time must be before end time');
            }

            $dtDiff = $end->diff($start);
            $_record->duration = $duration = ($dtDiff->d * 24 + $dtDiff->h) * 60 + $dtDiff->i;
        } else if (isset($duration) && isset($start)){
            // If duration and start is set calculate the end
            $start = new DateTime($start_date . ' ' . $start);
            
            $end = $start->modify('+' . $duration . ' minutes');
            $_record->end_time = $end->format('H:i:00');

        } else if (isset($duration) && isset($end)){
            // If start is not set but duration and end calculate start instead
            $end = new DateTime($start_date . ' ' . $end);
            if ('00:00:00' === $_record->end_time || '00:00' === $_record->end_time) {
                $end->modify('+1 days');
            }

            $start = $end->modify('-' . $duration . ' minutes');
            $_record->start_time = $start->format('H:i:00');
        }

        $_record->accounting_time = $duration = intval($duration);
        if ($duration > 0) {
            $factor = $_record->accounting_time_factor;
            if (null === $factor || '' === $factor) {
                $factor = $_record->accounting_time_factor = 1;
            }
            $method = Timetracker_Config::getInstance()->{Timetracker_Config::ACCOUNTING_TIME_ROUNDING_METHOD};
            if (!in_array($method, ['ceil', 'floor', 'round'])) {
                $method = 'ceil';
            }
            $minutes = intval(Timetracker_Config::getInstance()->{Timetracker_Config::ACCOUNTING_TIME_ROUNDING_MINUTES});
            if ($minutes < 1 || $minutes > 60) {
                $minutes = 15;
            }
            $_record->accounting_time = $method($duration * (float)$factor / $minutes) * $minutes;
        }
        
        if ($_record->is_billable === false || $_record->is_billable === 0) {
            $_record->accounting_time = 0;
        }
    }
    
    /**
     * checks deadline of record
     * 
     * @param Timetracker_Model_Timesheet $_record
     * @param boolean $_throwException
     * @return void
     * @throws Timetracker_Exception_Deadline
     */
    protected function _checkDeadline(Timetracker_Model_Timesheet $_record, $_throwException = TRUE)
    {
        if (! $this->_doCheckDeadline) {
            return;
        }
        
        // get timeaccount
        $timeaccount = Timetracker_Controller_Timeaccount::getInstance()->get($_record->timeaccount_id);
        
        if (isset($timeaccount->deadline) && $timeaccount->deadline == Timetracker_Model_Timeaccount::DEADLINE_LASTWEEK) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                    . ' Check if deadline is exceeded for timeaccount ' . $timeaccount->title);
            }
            
            // it is only on monday allowed to add timesheets for last week
            $date = new Tinebase_DateTime();
            
            $date->setTime(0,0,0);
            $dayOfWeek = $date->get('w');
            
            if ($dayOfWeek >= 2) {
                // only allow to add ts for this week
                $date->sub($dayOfWeek-1, Tinebase_DateTime::MODIFIER_DAY);
            } else {
                // only allow to add ts for last week
                $date->sub($dayOfWeek+6, Tinebase_DateTime::MODIFIER_DAY);
            }
            
            // convert start date to Tinebase_DateTime
            $startDate = new Tinebase_DateTime($_record->start_date);
            if ($date->compare($startDate) >= 0) {
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Deadline exceeded: ' . $startDate . ' < ' . $date);
                
                if ($this->checkRight(Timetracker_Acl_Rights::MANAGE_TIMEACCOUNTS, FALSE)
                     || Timetracker_Controller_Timeaccount::getInstance()->hasGrant($_record->timeaccount_id, Tinebase_Model_Grants::GRANT_ADMIN)) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ 
                        . ' User with admin / manage all rights is allowed to save Timesheet even if it exceeds the deadline.'
                    );
                } else if ($_throwException) {
                    throw new Timetracker_Exception_Deadline();
                }
            } else if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Valid date: ' . $startDate . ' >= ' . $date);
            }
        }
    }
    
    /****************************** overwritten functions ************************/    

    public function searchCountSum(Tinebase_Model_Filter_FilterGroup $_filter, $_action = self::ACTION_GET): array
    {
        $result = parent::searchCountSum($_filter, $_action);

        if (class_exists('HumanResources_Config')
            && Tinebase_Application::getInstance()->isInstalled(
                HumanResources_Config::APP_NAME, true)
        ) {
            $this->_addHRWorkingTimeInfo($_filter, $result);
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' ' . print_r($result, true));
        }
        return $result;
    }

    protected function _addHRWorkingTimeInfo(Tinebase_Model_Filter_FilterGroup $_filter, array &$result)
    {
        if (($periodFilter = $_filter->findFilterWithoutOr('start_date'))
            && ($aFilter = $_filter->findFilterWithoutOr('account_id')) && $aFilter->getOperator() === TMFA::OP_EQUALS
            && ($accountId = $aFilter->toArray()['value'] ?? null)) {

            $oldEmployeeAcl = HumanResources_Controller_Employee::getInstance()->doContainerACLChecks(false);
            try {
                $employee = HumanResources_Controller_Employee::getInstance()->search(
                    Tinebase_Model_Filter_FilterGroup::getFilterForModel(HumanResources_Model_Employee::class, [
                        [TMFA::FIELD => 'account_id', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $accountId]
                    ]))->getFirstRecord();
            } finally {
                HumanResources_Controller_Employee::getInstance()->doContainerACLChecks($oldEmployeeAcl);
            }

            // ATTENTION employee has been retrieved without ACL check, this code here only used the employee id.
            // Do not use employee data unless checking ACL first!
            if ($employee) {
                /** @var Tinebase_Model_Filter_Date $periodFilter */
                try {
                    $fromUntil = ['from' => $periodFilter->getStartOfPeriod(), 'until' => $periodFilter->getEndOfPeriod()];
                } catch (Tinebase_Exception_UnexpectedValue) {
                    return $result;
                }
                $from = $fromUntil['from'];
                $from->hasTime(false);
                $until = $fromUntil['until'];
                $until->hasTime(false);

                // get contracts
                $contracts = HumanResources_Controller_Contract::getInstance()->getValidContracts($fromUntil, $employee->getId());
                $turnOverGoal = 0;
                /** @var HumanResources_Model_Contract $contract */
                foreach ($contracts as $contract) {
                    if (0 === ($yGoal = (int)$contract->{HumanResources_Model_Contract::FLD_YEARLY_TURNOVER_GOAL})) {
                        continue;
                    }
                    $f = ($from->isLater($contract->start_date) ? $from : $contract->start_date)->getClone();
                    $u = (!$contract->end_date || $until->isEarlier($contract->end_date) ? $until : $contract->end_date)
                        ->getClone();

                    $multiplier = 0.0;
                    for (; (int)$f->format('Y') < (int)$u->format('Y'); $f->addYear(1)) {
                        $daysOfYear = $f->format('L') === '1' ? 366 : 365;
                        $multiplier += ($daysOfYear - (int)$f->format('z')) / $daysOfYear;
                        $f->setDate((int)$f->format('Y'), 1, 1);
                    }
                    $daysOfYear = $u->format('L') === '1' ? 366 : 365;
                    $multiplier += ((int)$u->format('z') - (int)$f->format('z') + 1) / $daysOfYear;

                    $turnOverGoal += round($yGoal * $multiplier, 2);
                }
                $result['turnOverGoal'] = $turnOverGoal;
                $result['workingTimeTarget'] = $this->_getDailyWorkingTimeTarget($employee, $from, $until);
            }
        }
    }

    protected function _getDailyWorkingTimeTarget($employee, $from, $until): int
    {
        $workingTarget = 0;
        /** @var HumanResources_Model_DailyWTReport $dailyWTR */
        foreach (HumanResources_Controller_DailyWTReport::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                HumanResources_Model_DailyWTReport::class, [
                [TMFA::FIELD => 'employee_id', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $employee->getId()],
                [TMFA::FIELD => 'date', TMFA::OPERATOR => 'within', TMFA::VALUE => ['from' => $from, 'until' => $until]],
            ]), _getRelations: new Tinebase_Record_Expander(HumanResources_Model_DailyWTReport::class, [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                HumanResources_Model_DailyWTReport::FLDS_WORKING_TIMES => [],
            ],
        ])) as $dailyWTR) {
            $workingTarget += $dailyWTR->getShouldWorkingTime();
            if ($dailyWTR->{HumanResources_Model_DailyWTReport::FLDS_WORKING_TIMES}) {
                foreach ($dailyWTR->{HumanResources_Model_DailyWTReport::FLDS_WORKING_TIMES}->filter(
                    fn($rec) => HumanResources_Model_WageType::ID_SALARY !== $rec->getIdFromProperty(
                            HumanResources_Model_BLDailyWTReport_WorkingTime::FLDS_WAGE_TYPE
                        )
                ) as $wt) {
                    $workingTarget -= $wt->{HumanResources_Model_BLDailyWTReport_WorkingTime::FLDS_DURATION};
                }
            }
        }
        return $workingTarget;
    }

    /**
     * inspect creation of one record
     * 
     * @param   Tinebase_Record_Interface $_record
     * @return  void
     */
    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        parent::_inspectBeforeCreate($_record);

        /** @var Timetracker_Model_Timesheet $_record */
        $this->_inspectEndDate($_record);
        $this->_checkDeadline($_record);
        $this->_calculateTimes($_record);
        $this->_calcAmounts($_record);
    }

    /**
     * @param Timetracker_Model_Timesheet $_record
     * @return void
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _inspectEndDate(Timetracker_Model_Timesheet $_record): void
    {
        if ($_record->{Timetracker_Model_Timesheet::FLD_END_DATE} &&
            $_record->{Timetracker_Model_Timesheet::FLD_END_DATE}->format('Y-m-d')
                !== $_record->{Timetracker_Model_Timesheet::FLD_START_DATE}->format('Y-m-d') &&
            $_record->end_time !== '00:00:00'
        ) {
            $this->_validateEndDate($_record);

            $_record->{Timetracker_Model_Timesheet::FLD_CORRELATION_ID} = Tinebase_Record_Abstract::generateUID();
            $endTime = $_record->end_time;
            $_record->end_time = '00:00:00';
            $startDate = $_record->{Timetracker_Model_Timesheet::FLD_START_DATE}->getClone();
            $done = false;
            do {
                $startDate->addDay(1);

                $newRecord = clone $_record;
                $newRecord->setId(null);
                $newRecord->{Timetracker_Model_Timesheet::FLD_START_DATE} = $startDate->getClone();
                $newRecord->end_date = null;
                $newRecord->start_time = '00:00:00';

                if ($startDate->format('Y-m-d') === $_record->end_date->format('Y-m-d')) {
                    $newRecord->end_time = $endTime;
                    $done = true;
                }

                $this->create($newRecord);
            } while(false === $done);
        }
    }

    /**
     * @param Timetracker_Model_Timesheet $_record
     * @return void
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _validateEndDate(Timetracker_Model_Timesheet $_record): void
    {
        $start = $_record->{Timetracker_Model_Timesheet::FLD_START_DATE}->format('Y-m-d');
        $end = $_record->{Timetracker_Model_Timesheet::FLD_END_DATE}->format('Y-m-d');
        if (strcmp($end, $start) < 1) {
            throw new Tinebase_Exception_SystemGeneric(
                sprintf(Tinebase_Translation::getTranslation(Timetracker_Config::APP_NAME)
                    ->_('End date cannot be before start date: %s is before %s'),
                    $end,
                    $start
                )
            );
        }
        if (!$_record->start_time || !$_record->end_time) {
            throw new Tinebase_Exception_SystemGeneric(
                Tinebase_Translation::getTranslation(Timetracker_Config::APP_NAME)
                    ->_('Start time and end time need to be set for multi day timesheet')
            );
        }
    }

    protected function _inspectAfterCreate($_createdRecord, Tinebase_Record_Interface $_record)
    {
        /** @var Timetracker_Model_Timesheet $_createdRecord */
        parent::_inspectAfterCreate($_createdRecord, $_record);

        $this->fireEvent($_createdRecord);
    }

    /**
     * inspect update of one record
     *
     * @param   Tinebase_Record_Interface $_record      the update record
     * @param   Tinebase_Record_Interface $_oldRecord   the current persistent record
     * @return  void
     */
    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);

        if ($_record->{Timetracker_Model_Timesheet::FLD_CORRELATION_ID} = $_oldRecord->{Timetracker_Model_Timesheet::FLD_CORRELATION_ID}) {
            Tinebase_TransactionManager::getInstance()->registerOnCommitCallback(function($correlationId) {
                $result = $this->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel($this->_modelName, [
                    [TMFA::FIELD => Timetracker_Model_Timesheet::FLD_CORRELATION_ID, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $correlationId],
                ]), new Tinebase_Model_Pagination(['sort' => 'start_date', 'dir' => 'ASC']));
                if (($count = $result->count()) < 2) {
                    return;
                }
                if ('00:00:00' !== $result[0]->end_time) {
                    throw new Tinebase_Exception_SystemGeneric('end time of first in ts series not valid');
                }
                if ('00:00:00' !== $result->getLastRecord()->start_time) {
                    throw new Tinebase_Exception_SystemGeneric('start time of last in ts series not valid');
                }
                for ($i = 1; $i < $result->count() - 1; $i++) {
                    if ('00:00:00' !== $result[$i]->start_time || '00:00:00' !== $result[$i]->end_time) {
                        throw new Tinebase_Exception_SystemGeneric('start and end time of middle ts of ts series not valid');
                    }
                }
                $date = null;
                foreach ($result as $ts) {
                    if (null !== $date && $date->addDay(1)->format('Y-m-d') !== $ts->start_date->format('Y-m-d')) {
                        throw new Tinebase_Exception_SystemGeneric('all ts in a ts series must be on consecutive dates');
                    }
                    $date = $ts->start_date->getClone();
                }
            }, [$_record->{Timetracker_Model_Timesheet::FLD_CORRELATION_ID}]);
        }

        /** @var Timetracker_Model_Timesheet $_record */
        $this->_inspectEndDate($_record);
        $this->_checkDeadline($_record);
        $this->_calculateTimes($_record);
        $this->_calcAmounts($_record, $_oldRecord);

        // booked invoices are never changed: the billing data of their timesheets can't be changed anymore
        if ($_oldRecord->is_cleared && !empty($_oldRecord->invoice_id) && $this->_isBillingDataChanged($_record, $_oldRecord)) {
            throw new Sales_Exception_InvoiceAlreadyClearedEdit();
        }
    }

    /**
     * the data the timesheet is billed by
     */
    protected function _isBillingDataChanged(Timetracker_Model_Timesheet $record, Timetracker_Model_Timesheet $oldRecord): bool
    {
        $date = fn($value) => $value instanceof DateTime ? $value->format('Y-m-d') : substr((string) $value, 0, 10);
        // H:i, the times are calculated in minutes
        $time = fn($value) => substr((string) $value, 0, 5);

        return $date($record->start_date) !== $date($oldRecord->start_date)
            || $time($record->start_time) !== $time($oldRecord->start_time)
            || $time($record->end_time) !== $time($oldRecord->end_time)
            || (int) $record->duration !== (int) $oldRecord->duration
            || (float) $record->accounting_time_factor !== (float) $oldRecord->accounting_time_factor
            || (bool) $record->is_billable !== (bool) $oldRecord->is_billable
            || $record->getIdFromProperty('timeaccount_id') !== $oldRecord->getIdFromProperty('timeaccount_id');
    }

    protected function _inspectAfterUpdate($updatedRecord, $record, $currentRecord)
    {
        parent::_inspectAfterUpdate($updatedRecord, $record, $currentRecord);

        /** @var Timetracker_Model_Timesheet $updatedRecord */
        $this->fireEvent($updatedRecord, $currentRecord);
    }

    protected function _inspectDelete(array $_ids)
    {
        $invalidTS = [];
        $records = $this->getMultiple($_ids);
        foreach ($records as $record) {
            if ($record->is_cleared === 1 && !empty($record->invoice_id)) {
                $invalidTS[] = $record;
            }
        }
        if (count($invalidTS) > 0) {
            throw new Sales_Exception_InvoiceAlreadyClearedDelete();
        }
        $_ids = parent::_inspectDelete($_ids);
        return $_ids;
    }

    public function isTSDateChanged(Timetracker_Model_Timesheet $record, ?Timetracker_Model_Timesheet $oldRecord = null): bool
    {
        return $record->duration != $oldRecord->duration || $record->start_date != $oldRecord->start_date || $record->start_time != $oldRecord->start_time;
    }

    protected function _calcAmounts(Timetracker_Model_Timesheet $ts, ?Timetracker_Model_Timesheet $oldTs = null): void
    {
        if (!empty($delegator = Timetracker_Config::getInstance()->{Timetracker_Config::TS_CLEARED_AMOUNT_DELEGATOR})) {
            call_user_func($delegator, $ts, $oldTs);
            return;
        }

        $taCtrl = Timetracker_Controller_Timeaccount::getInstance();
        $oldAcl = $taCtrl->doContainerACLChecks(false);
        try {
            /** @var Timetracker_Model_Timeaccount $ta */
            $ta = Timetracker_Controller_Timeaccount::getInstance()->get($ts->getIdFromProperty('timeaccount_id'));
        } finally {
            $taCtrl->doContainerACLChecks($oldAcl);
        }
        $ts->{Timetracker_Model_Timesheet::FLD_RECORDED_AMOUNT} = round(($ts->accounting_time / 60) * (float)$ta->price, 2);

        if (!$ts->is_cleared) {
            $ts->{Timetracker_Model_Timesheet::FLD_CLEARED_AMOUNT} = null;
            return;
        }
        if ($oldTs?->is_cleared) {
            $ts->{Timetracker_Model_Timesheet::FLD_CLEARED_AMOUNT} = $oldTs?->{Timetracker_Model_Timesheet::FLD_CLEARED_AMOUNT};
            return;
        }

        $ts->{Timetracker_Model_Timesheet::FLD_CLEARED_AMOUNT} = round(($ts->accounting_time / 60) * (float)$ta->price, 2);
    }

    protected function fireEvent(Timetracker_Model_Timesheet $record, ?Timetracker_Model_Timesheet $oldRecord = null)
    {
        $event = new Tinebase_Event_Record_Update();
        $event->observable = $record;
        $event->oldRecord = $oldRecord;
        Tinebase_TransactionManager::getInstance()->registerAfterCommitCallback(function() use($event) {
            Tinebase_Record_PersistentObserver::getInstance()->fireEvent($event);
        });
    }

    protected function _inspectAfterDelete(Tinebase_Record_Interface $record)
    {
        parent::_inspectAfterDelete($record);

        $event = new Tinebase_Event_Record_Delete();
        $event->observable = $record;
        Tinebase_TransactionManager::getInstance()->registerAfterCommitCallback(function() use($event) {
            Tinebase_Record_PersistentObserver::getInstance()->fireEvent($event);
        });
    }

    /**
     * set/get checking ACL rights
     *
     * NOTE: as our business logic here needs $this->>_doContainerACLChecks to be turned off
     *       we introduce a new switch to turn off all grants checking here
     *
     * @param  boolean $setTo
     * @return boolean
     */
    public function doContainerACLChecks($setTo = NULL)
    {
        return $this->_setBooleanMemberVar('_doTimesheetContainerACLChecks', $setTo);
    }

    /**
     * check grant for action
     *
     * @param Timetracker_Model_Timeaccount $_record
     * @param string $_action
     * @param boolean $_throw
     * @param ?string $_errorMessage
     * @param Timetracker_Model_Timesheet $_oldRecord
     * @return boolean
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_Confirmation
     */
    protected function _checkGrant($_record, $_action, $_throw = true, $_errorMessage = null, $_oldRecord = null)
    {
        if (! $this->_doTimesheetContainerACLChecks) {
            return true;
        }

        $isAdmin = false;
        // users with MANAGE_TIMEACCOUNTS have all grants here
        if ( $this->checkRight(Timetracker_Acl_Rights::MANAGE_TIMEACCOUNTS, FALSE)
            || Timetracker_Controller_Timeaccount::getInstance()->hasGrant($_record->timeaccount_id, Tinebase_Model_Grants::GRANT_ADMIN)) {
            $isAdmin = true;
        }

        // only TA managers are allowed to alter TS of closed TAs, but they have to confirm first that they really want to do it
        if ($_action != 'get') {
            if ($isAdmin && ($this->_requestContext['skipClosedCheck'] ?? false)) {
                return true;
            }

            $this->_validateRelations($_record, $_oldRecord, $_action);

            // check if timeaccount->is_billable is false => set default in fieldGrants to 0 and allow only managers to change it
            // if old record is billable, everybody can make it not billable
            $timeaccount = Timetracker_Controller_Timeaccount::getInstance()->get($_record->timeaccount_id);

            if (!$timeaccount->is_billable && (!$_oldRecord || !$_oldRecord->is_billable)) {
                $this->_fieldGrants['is_billable']['default'] = 0;
                $this->_fieldGrants['is_billable']['requiredGrant'] = Tinebase_Model_Grants::GRANT_ADMIN;
            }
        }

        if ($isAdmin === true) {
            return true;
        }


        $hasGrant = false;

        switch ($_action) {
            case 'get':
                $hasGrant = (
                    Timetracker_Controller_Timeaccount::getInstance()->hasAnyGrant($_record->timeaccount_id, array(
                        Timetracker_Model_TimeaccountGrants::VIEW_ALL,
                        Timetracker_Model_TimeaccountGrants::BOOK_ALL
                    ))
                    || ($_record->account_id == Tinebase_Core::getUser()->getId()
                        && Timetracker_Controller_Timeaccount::getInstance()->hasAnyGrant($_record->timeaccount_id, [
                            Timetracker_Model_TimeaccountGrants::BOOK_OWN,
                            Timetracker_Model_TimeaccountGrants::READ_OWN,
                            Timetracker_Model_TimeaccountGrants::REQUEST_OWN,
                        ]))
                );
                break;
            case 'create':
                $hasGrant = $this->_hasBookOrRequestOwnGrant($_record);
                if ($hasGrant) {
                    foreach ($this->_fieldGrants as $field => $config) {
                        $fieldValue = $_record->$field;
                        if (isset($fieldValue) && $fieldValue != $config['default']) {
                            $hasGrant &= Timetracker_Controller_Timeaccount::getInstance()->hasGrant(
                                $_record->timeaccount_id, $config['requiredGrant']);
                        }
                    }
                }

                break;
            case 'update':
                $hasGrant = $this->_hasBookOrRequestOwnGrant($_record);
                if ($hasGrant) {
                    foreach ($this->_fieldGrants as $field => $config) {
                        if (isset($_record->$field) && $_record->$field != $_oldRecord->$field) {
                            $hasGrant &= Timetracker_Controller_Timeaccount::getInstance()->hasGrant($_record->timeaccount_id, $config['requiredGrant']);
                        }
                    }
                }

                break;
            case 'delete':
                $hasGrant = (
                    ($_record->account_id == Tinebase_Core::getUser()->getId() && Timetracker_Controller_Timeaccount::getInstance()->hasGrant($_record->timeaccount_id, Timetracker_Model_TimeaccountGrants::BOOK_OWN))
                    || Timetracker_Controller_Timeaccount::getInstance()->hasGrant($_record->timeaccount_id, Timetracker_Model_TimeaccountGrants::BOOK_ALL)
                );
                break;
        }

        if ($_throw && !$hasGrant) {
            if (!$_errorMessage) {
                $_errorMessage = $this->_getTranslatedNoPermissionMessage($_action);
            }
            throw new Tinebase_Exception_AccessDenied($_errorMessage);
        }

        return $hasGrant;
    }

    protected function _hasBookOrRequestOwnGrant(Timetracker_Model_Timesheet $timesheet): bool
    {
        $grantsToCheck = array_merge([
            Timetracker_Model_TimeaccountGrants::BOOK_OWN
        ], Timetracker_Config::TS_PROCESS_STATUS_REQUESTED === $timesheet->process_status ? [
            Timetracker_Model_TimeaccountGrants::REQUEST_OWN
        ] : []);
        $timesheetAccountId = is_string($timesheet->account_id)
            ? $timesheet->account_id
            : $timesheet->account_id['accountId'];
        $hasBookOrRequestOwn = ($timesheetAccountId === Tinebase_Core::getUser()->getId()
            && Timetracker_Controller_Timeaccount::getInstance()->hasAnyGrant(
                $timesheet->timeaccount_id,
                $grantsToCheck
            ));
        return $hasBookOrRequestOwn
            || Timetracker_Controller_Timeaccount::getInstance()->hasGrant(
                $timesheet->timeaccount_id, Timetracker_Model_TimeaccountGrants::BOOK_ALL
            );
    }

    /**
     * Removes timeaccounts where current user has no access to
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param string $_action get|update
     */
    public function checkFilterACL(Tinebase_Model_Filter_FilterGroup $_filter, $_action = 'get')
    {
        if (! $this->_doTimesheetContainerACLChecks) {
            $_filter->setRequiredGrants([]);
            return;
        }

        switch ($_action) {
            case 'get':
                $_filter->setRequiredGrants(array(
                    Timetracker_Model_TimeaccountGrants::BOOK_ALL,
                    Timetracker_Model_TimeaccountGrants::MANAGE_BILLABLE,
                    Timetracker_Model_TimeaccountGrants::VIEW_ALL,
                    Tinebase_Model_Grants::GRANT_ADMIN,
                ));
                break;
            case 'update':
                $_filter->setRequiredGrants(array(
                    Timetracker_Model_TimeaccountGrants::BOOK_OWN,
                    Timetracker_Model_TimeaccountGrants::BOOK_ALL,
                    Tinebase_Model_Grants::GRANT_ADMIN,
                ));
                break;
            case 'export':
                $_filter->setRequiredGrants(array(
                    Tinebase_Model_Grants::GRANT_EXPORT,
                    Tinebase_Model_Grants::GRANT_ADMIN,
                ));
                break;
            default:
                throw new Timetracker_Exception_UnexpectedValue('Unknown action: ' . $_action);
        }
    }

    /**
     * attach tags hook
     *
     * @throws Tinebase_Exception_Record_NotAllowed
     */
    public function attachTagsHook($recordIds, $tagId)
    {
        $records = $this->getMultiple($recordIds);
        $tag = Tinebase_Tags::getInstance()->getTagById($tagId);

        foreach ($records as $record) {
            $timeaccount = Timetracker_Controller_Timeaccount::getInstance()->get($record->timeaccount_id);
            if ($timeaccount && !$timeaccount->is_open && $tag['name'] === Sales_Export_TimesheetTimeaccount::TAG_SUM) {
                throw new Tinebase_Exception_SystemGeneric(
                    'Is is not allowed to update tag : ' . $tag['name'] . ', when the related timeaccount is closed'
                );
            }
        }
    }

    /**
     * detach tags hook
     *
     */
    public function detachTagsHook($recordIds, $tagId)
    {
        $records = $this->getMultiple($recordIds);
        $tag = Tinebase_Tags::getInstance()->getTagById($tagId);

        foreach ($records as $record) {
            $timeaccount = Timetracker_Controller_Timeaccount::getInstance()->get($record->timeaccount_id);
            if ($timeaccount && !$timeaccount->is_open && $tag['name'] === Sales_Export_TimesheetTimeaccount::TAG_SUM) {
                throw new Tinebase_Exception_SystemGeneric(
                    'Is is not allowed to update tag : ' . $tag['name'] . ', when the related timeaccount is closed'
                );
            }
        }
    }

    /**
     * the user has to confirm saves of timesheets of closed time accounts and what the other apps ask for (see
     * _getConfirmationsOfOtherApps) - the client sends the request again with "confirm" in the request context
     * (Tinebase.ExceptionHandler, code 650)
     *
     * @param Timetracker_Model_Timesheet $_record
     * @param ?Timetracker_Model_Timesheet $_oldRecord
     * @param string $_action
     * @return true
     * @throws Tinebase_Exception_Confirmation
     */
    protected function _validateRelations($_record, $_oldRecord, string $_action = self::ACTION_UPDATE)
    {
        $exception = null;
        $translation = Tinebase_Translation::getTranslation($this->_applicationName);

        $timeaccount = Timetracker_Controller_Timeaccount::getInstance()->get($_record->timeaccount_id);

        if (!$timeaccount->is_open) {
            $exception = new Tinebase_Exception_Confirmation(
                $translation->_('The related time account is already closed. Do you still want to perform this action?')
            );
        }

        $context = $this->getRequestContext();
        $confirmHeader = $context['confirm'] ?? $context['clientData']['confirm'] ?? null;

        $confirmations = $confirmHeader ? [] : $this->_getConfirmationsOfOtherApps($_record, $_oldRecord, $_action);
        if ($confirmations) {
            // one question for all: the confirmation confirms them all
            if ($exception) {
                $exception->setInfo(implode(' ', $confirmations));
            } else {
                $exception = new Tinebase_Exception_Confirmation(implode(' ', $confirmations) . ' '
                    . $translation->_('Do you still want to save the timesheet?'));
            }
        }

        if ($exception) {
            if (!$confirmHeader) {
                throw $exception;
            }

            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Force updating the timesheet');
            }
        }

        return true;
    }

    /**
     * asks the other apps what the user has to confirm before the timesheet is saved
     * (Timetracker_Event_ConfirmTimesheet, e.g. HumanResources: the date is not a working day of the employee) - for
     * new timesheets and changed dates / accounts only, and only for saves of the client (json frontend, see
     * Tinebase_Frontend_Json_Abstract::_setRequestContext): it can ask the user, imports, the attendance recorder, ...
     * can't
     *
     * @param Timetracker_Model_Timesheet $_record
     * @param ?Timetracker_Model_Timesheet $_oldRecord
     * @param string $_action
     * @return string[]
     */
    protected function _getConfirmationsOfOtherApps(
        Timetracker_Model_Timesheet $_record,
        ?Timetracker_Model_Timesheet $_oldRecord,
        string $_action
    ): array {
        $byClient = isset($this->_requestContext['clientData']);
        $unchanged = $_oldRecord && $_oldRecord->start_date == $_record->start_date
            && $_oldRecord->getAccountId() === $_record->getAccountId();
        if (! $byClient || ! in_array($_action, [self::ACTION_CREATE, self::ACTION_UPDATE]) || $unchanged) {
            return [];
        }

        $event = new Timetracker_Event_ConfirmTimesheet($_record, $_oldRecord);
        Tinebase_Event::fireEvent($event);
        return $event->confirmations;
    }
}
