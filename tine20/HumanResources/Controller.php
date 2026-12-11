<?php
/**
 * Tine 2.0
 *
 * @package     HumanResources
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 * @copyright   Copyright (c) 2012-2013 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * HumanResources Controller
 *
 * @package HumanResources
 * @subpackage  Controller
 */
class HumanResources_Controller extends Tinebase_Controller_Event
{
    /**
     * holds the instance of the singleton
     *
     * @var HumanResources_Controller
     */
    private static $_instance = NULL;

    /**
     * holds the default Model of this application
     * @var string
     */
    protected static $_defaultModel = 'HumanResources_Model_Employee';

    /**
     * constructor (get current user)
     */
    private function __construct() {
        $this->_applicationName = 'HumanResources';
    }

    /**
     * don't clone. Use the singleton.
     *
     */
    private function __clone()
    {
    }

    /**
     * the singleton pattern
     *
     * @return HumanResources_Controller
     */
    public static function getInstance()
    {
        if (self::$_instance === NULL) {
            self::$_instance = new HumanResources_Controller;
        }

        return self::$_instance;
    }

    /**
     * get core data for this application
     *
     * @return Tinebase_Record_RecordSet
     */
    public function getCoreDataForApplication()
    {
        $result = parent::getCoreDataForApplication();

        $application = Tinebase_Application::getInstance()->getApplicationByName($this->_applicationName);

        if (HumanResources_Config::getInstance()->featureEnabled(
            HumanResources_Config::FEATURE_WORKING_TIME_ACCOUNTING)
        ) {
            $result->addRecord(new CoreData_Model_CoreData(array(
                'id' => 'hr_attendancerecorderdevice',
                'application_id' => $application,
                'model' => HumanResources_Model_AttendanceRecorderDevice::class,
                'label' => 'Attendance Recorder Devices' // _('Attendance Recorder Devices')
            )));

            $result->addRecord(new CoreData_Model_CoreData(array(
                'id' => 'hr_wagetype',
                'application_id' => $application,
                'model' => HumanResources_Model_WageType::class,
                'label' => 'Wage types' // _('Wage types')
            )));

            $result->addRecord(new CoreData_Model_CoreData(array(
                'id' => 'hr_freetimetype',
                'application_id' => $application,
                'model' => HumanResources_Model_FreeTimeType::class,
                'label' => 'Absence types' // _('Absence types')
            )));
        }

        $result->addRecord(new CoreData_Model_CoreData(array(
            'id' => 'hr_wts',
            'application_id' => $application,
            'model' => 'HumanResources_Model_WorkingTimeScheme',
            'label' => 'Working time schemes' // _('Working time schemes')
        )));

        return $result;
    }

    /**
     * @param Tinebase_Event_Abstract $_eventObject
     */
    protected function _handleEvent(Tinebase_Event_Abstract $_eventObject)
    {
        if ($_eventObject instanceof Addressbook_Event_DeleteContact) {
            // the qualifications of a contact are deleted with the contact
            HumanResources_Controller_QualificationAssignment::getInstance()->deleteByHolder(
                Addressbook_Model_Contact::class,
                [$_eventObject->record->getId()]
            );
        }
        if ($_eventObject instanceof Timetracker_Event_ConfirmTimesheet) {
            $this->_confirmTimesheetOnNonWorkingDay($_eventObject);
        }
    }

    /**
     * a timesheet of an employee on a day that is no working day of the employee (working time scheme, feast days):
     * the user has to confirm it
     *
     * @param Timetracker_Event_ConfirmTimesheet $_event
     */
    protected function _confirmTimesheetOnNonWorkingDay(Timetracker_Event_ConfirmTimesheet $_event): void
    {
        $timesheet = $_event->timesheet;
        if (! $timesheet->start_date instanceof Tinebase_DateTime || ! ($accountId = $timesheet->getAccountId())) {
            return;
        }

        $employeeController = HumanResources_Controller_Employee::getInstance();
        $employeeRaii = new Tinebase_RAII($employeeController->assertPublicUsage());
        $employee = $employeeController->getEmployeeByUser($accountId);
        unset($employeeRaii);

        if (! $employee || false !== $employeeController->isWorkingDay($employee, $timesheet->start_date)) {
            return;
        }

        // a date without time zone
        $date = Tinebase_Translation::dateToStringInTzAndLocaleFormat(
            new Tinebase_DateTime($timesheet->start_date->format('Y-m-d')),
            'UTC',
            null,
            'date',
            true
        );
        $translation = Tinebase_Translation::getTranslation($this->_applicationName);
        $_event->confirmations[] = sprintf(
            $translation->_('%1$s is not a working day of %2$s.'),
            $date,
            $employee->n_fn ?: $employee->getTitle()
        );
    }
}
