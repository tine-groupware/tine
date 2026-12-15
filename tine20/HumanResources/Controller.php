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

    /**
     * the rules of the origin of rights and grants (Tinebase_Acl_Provenance): permissions that come from the data of
     * the records, from rights or from special logic - not from grants
     *
     * @return Tinebase_Acl_Provenance_Rule[]
     */
    public function getAclProvenanceRules(): array
    {
        return [
            new Tinebase_Acl_Provenance_Rule(
                'HumanResources.ownEmployee',
                'HumanResources',
                'Own employee', // _('Own employee')
                'Users read their own employee data with the grant "read own data" of the division.', // _('Users read their own employee data with the grant "read own data" of the division.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RECORD_DATA,
                HumanResources_Model_Employee::class,
                [HumanResources_Model_DivisionGrants::READ_OWN_DATA],
                'The employee is the user.' // _('The employee is the user.')
            ),
            new Tinebase_Acl_Provenance_Rule(
                'HumanResources.manageEmployee',
                'HumanResources',
                'Manage employee', // _('Manage employee')
                'All grants of all divisions - the field grants are skipped.', // _('All grants of all divisions - the field grants are skipped.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RIGHT_IMPLIES_GRANT,
                HumanResources_Model_Division::class,
                requiredRight: ['HumanResources', HumanResources_Acl_Rights::MANAGE_EMPLOYEE]
            ),
            new Tinebase_Acl_Provenance_Rule(
                'HumanResources.manageWorkingtime',
                'HumanResources',
                'Manage working time', // _('Manage working time')
                'All grants for the working time of all divisions.', // _('All grants for the working time of all divisions.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RIGHT_IMPLIES_GRANT,
                HumanResources_Model_Division::class,
                requiredRight: ['HumanResources', HumanResources_Acl_Rights::MANAGE_WORKINGTIME]
            ),
            new Tinebase_Acl_Provenance_Rule(
                'HumanResources.openDivisions',
                'HumanResources',
                'Divisions', // _('Divisions')
                'Everybody can get the divisions.', // _('Everybody can get the divisions.')
                Tinebase_Acl_Provenance_Rule::SOURCE_OPEN,
                HumanResources_Model_Division::class,
                [Tinebase_Model_Grants::GRANT_READ]
            ),
        ];
    }
}
