<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     HumanResources
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2013 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 */

/**
 * Test class for HumanResources Controller
 */
class HumanResources_Controller_EmployeeTests extends HumanResources_TestCase
{
    protected ?bool $_oldTimesheetAclChecks = null;

    protected function tearDown(): void
    {
        // the json frontend sets the request context of the (singleton) controller
        Timetracker_Controller_Timesheet::getInstance()->setRequestContext([]);
        if (null !== $this->_oldTimesheetAclChecks) {
            Timetracker_Controller_Timesheet::getInstance()->doContainerACLChecks($this->_oldTimesheetAclChecks);
            $this->_oldTimesheetAclChecks = null;
        }

        parent::tearDown();
    }

    public function testAccountGrants()
    {
        $employeeController = HumanResources_Controller_Employee::getInstance();

        $employee1 = $this->_getEmployee('jsmith');
        $employee1->health_insurance = 'TKK';
        $employee1 = $employeeController->create($employee1);
        $division1 = HumanResources_Controller_Division::getInstance()->get($employee1->division_id);

        $employee2 = $this->_getEmployee('rwright');
        $employeeController->create($employee2);

        $accountController = HumanResources_Controller_Account::getInstance();
        $year = date('Y');

        $result = $accountController->search(new HumanResources_Model_AccountFilter([
            ['field' => 'year', 'operator' => 'equals', 'value' => $year],
            ['field' => 'employee_id', 'operator' => 'equals', 'value' => $employee1->getId()],
        ]));
        $this->assertEquals(1, $result->count());

        $result = $accountController->search(new HumanResources_Model_AccountFilter([
            ['field' => 'year', 'operator' => 'equals', 'value' => $year],
        ]));
        $this->assertEquals(2, $result->count());

        Tinebase_Core::setUser($this->_personas['jsmith']);
        $result = $accountController->search(new HumanResources_Model_AccountFilter([
            ['field' => 'year', 'operator' => 'equals', 'value' => $year],
        ]));
        $this->assertEquals(0, $result->count());

        Tinebase_Container::getInstance()->addGrants($division1->container_id, Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            $this->_personas['jsmith']->getId(), [HumanResources_Model_DivisionGrants::READ_OWN_DATA], true);

        $result = $accountController->search(new HumanResources_Model_AccountFilter([
            ['field' => 'year', 'operator' => 'equals', 'value' => $year],
        ]));
        $this->assertEquals(1, $result->count());
    }

    public function testGrants()
    {
        $employeeController = HumanResources_Controller_Employee::getInstance();

        $employee1 = $this->_getEmployee('jsmith');
        $employee1->health_insurance = 'TKK';
        $employee1 = $employeeController->create($employee1);
        $this->assertEquals('TKK', $employee1->health_insurance);
        $division1 = HumanResources_Controller_Division::getInstance()->get($employee1->division_id);

        $division2 = HumanResources_Controller_Division::getInstance()->create(
            new HumanResources_Model_Division(['title' => 'other division']));
        $employee2 = $this->_getEmployee('rwright');
        $employee2->division_id = $division2->getId();
        $employee2 = $employeeController->create($employee2);

        $filter = new HumanResources_Model_EmployeeFilter([
            ['field' => 'n_given', 'operator' => 'equals', 'value' => $employee1->n_given],
        ]);
        $result = $employeeController->search($filter);
        $this->assertEquals(1, $result->count());
        $this->assertEquals($employee1->n_given, $result->getFirstRecord()->n_given);
        $this->assertEquals($employee1->health_insurance, $result->getFirstRecord()->health_insurance);

        $filter = new HumanResources_Model_EmployeeFilter([
            ['field' => 'n_given', 'operator' => 'equals', 'value' => $employee2->n_given],
        ]);
        $result = $employeeController->search($filter);
        $this->assertEquals(1, $result->count());
        $this->assertEquals($employee2->n_given, $result->getFirstRecord()->n_given);

        Tinebase_Core::setUser($this->_personas['jsmith']);
        $filter = new HumanResources_Model_EmployeeFilter([
            ['field' => 'n_given', 'operator' => 'equals', 'value' => $employee1->n_given],
        ]);
        $result = $employeeController->search($filter);
        $this->assertEquals(0, $result->count());

        $filter = new HumanResources_Model_EmployeeFilter([
            ['field' => 'n_given', 'operator' => 'equals', 'value' => $employee2->n_given],
        ]);
        $result = $employeeController->search($filter);
        $this->assertEquals(0, $result->count());

        Tinebase_Container::getInstance()->addGrants($division1->container_id, Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            $this->_personas['rwright']->getId(), [HumanResources_Model_DivisionGrants::READ_BASIC_EMPLOYEE_DATA], true);

        Tinebase_Core::setUser($this->_personas['rwright']);

        $filter = new HumanResources_Model_EmployeeFilter([
            ['field' => 'n_given', 'operator' => 'equals', 'value' => $employee1->n_given],
        ]);
        $result = $employeeController->search($filter);
        $this->assertEquals(1, $result->count());
        $this->assertNull($result->getFirstRecord()->health_insurance);

        Tinebase_Container::getInstance()->addGrants($division1->container_id, Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            $this->_personas['jsmith']->getId(), [HumanResources_Model_DivisionGrants::READ_OWN_DATA], true);

        Tinebase_Core::setUser($this->_personas['jsmith']);
        $filter = new HumanResources_Model_EmployeeFilter([
            ['field' => 'n_given', 'operator' => 'equals', 'value' => $employee1->n_given],
        ]);
        $result = $employeeController->search($filter);
        $this->assertEquals(1, $result->count());
        $this->assertSame($employee1->health_insurance, $result->getFirstRecord()->health_insurance);

        $filter = new HumanResources_Model_EmployeeFilter([
            ['field' => 'n_given', 'operator' => 'equals', 'value' => $employee2->n_given],
        ]);
        $result = $employeeController->search($filter);
        $this->assertEquals(0, $result->count());

        $this->expectException(Tinebase_Exception_AccessDenied::class);
        $employeeController->update($employee1);
    }

    /**
     * tests if the filter for the employee model gets created properly
     */
    public function testFilters()
    {
        // prepare dates
        $today = new Tinebase_DateTime();
        $oneMonthAgo = clone $today;
        $oneMonthAgo->subMonth(1);
        $oneMonthAhead = clone $today;
        $oneMonthAhead->addMonth(1);
        $twoMonthsAgo = clone $oneMonthAgo;
        $twoMonthsAgo->subMonth(1);

        $employeeController = HumanResources_Controller_Employee::getInstance();

        $employee1 = $this->_getEmployee('pwulf');
        $employee1->employment_begin = $oneMonthAgo;
        $employee1->employment_end = $oneMonthAhead;
        $employee1 = $employeeController->create($employee1);

        $employee2 = $this->_getEmployee('rwright');
        $employee2->employment_begin = $oneMonthAgo;
        $employee2 = $employeeController->create($employee2);

        $filter = new HumanResources_Model_EmployeeFilter(array(
            array('field' => 'n_given', 'operator' => 'equals', 'value' => 'Paul'),
            ['field' => 'last_modified_time', 'operator' => 'after', 'value' => ''] // this line should be ignored by the filter
        ));
        $result = $employeeController->search($filter);

        $this->assertEquals(1, $result->count());
        $this->assertEquals('Paul', $result->getFirstRecord()->n_given);

        // test employed filter

        // employee3 is not yet employed
        $employee3 = $this->_getEmployee('jmcblack');
        $employee3->employment_begin = $oneMonthAhead;
        $employee3 = $employeeController->create($employee3);

        $filter = new HumanResources_Model_EmployeeFilter(array(
            array('field' => 'employment_end', 'operator' => 'after', 'value' => $oneMonthAhead)
        ));
        $result = $employeeController->search($filter);
        $msg = 'jmcblack and rwright should have been found';
        $this->assertEquals(2, $result->count(), $msg);
        $names = $result->n_fn;
        // just jmcblack and rwright should have been found
        $this->assertContains('Roberta Wright', $names, $msg);
        $this->assertContains('James McBlack', $names, $msg);

        
        // employee4 has been employed
        $employee4 = $this->_getEmployee('jsmith');
        $employee4->employment_begin = $twoMonthsAgo;
        $employee4->employment_end = $oneMonthAgo;
        $employee4 = $employeeController->create($employee4);

        $this->assertEquals('Photographer', $employee4->position);
        
        $filter = new HumanResources_Model_EmployeeFilter(array(
            array('field' => 'is_employed', 'operator' => 'equals', 'value' => TRUE)
        ));
        $result = $employeeController->search($filter, new Tinebase_Model_Pagination([
            'sort' => 'account_id',
            'dir' => 'ASC',
            'model' => HumanResources_Model_Employee::class,
        ]));
        $msg = 'rwright and pwulf should have been found in ' . print_r($result->toArray(), true);
        $this->assertEquals(2, $result->count(), $msg);
        $this->assertNotNull($result->filter('n_fn', 'Roberta Wright')->getFirstRecord(), $msg);
        $this->assertNotNull($result->filter('n_fn', 'Paul Wulf')->getFirstRecord(), $msg);

        $filter = new HumanResources_Model_EmployeeFilter(array(
            array('field' => 'is_employed', 'operator' => 'equals', 'value' => FALSE)
        ));
        $result = $employeeController->search($filter, new Tinebase_Model_Pagination([
            'sort' => 'account_id',
            'dir' => 'DESC',
            'model' => HumanResources_Model_Employee::class,
        ]));

        $msg = 'jsmith and jmcblack should have been found in ' . print_r($result->toArray(), true);
        $this->assertEquals(2, $result->count(), $msg);
        $this->assertNotNull($result->filter('n_fn', 'John Smith')->getFirstRecord(), $msg);
        $this->assertNotNull($result->filter('n_fn', 'James McBlack')->getFirstRecord(), $msg);
    }

    public function testIsWorkingDay()
    {
        // contract since 2018-07-01: 40 hours, monday to friday
        $this->_createBasicData();
        $this->_createFeastDay(new Tinebase_DateTime('2026-12-25'));
        $employeeController = HumanResources_Controller_Employee::getInstance();

        $this->assertTrue($employeeController->isWorkingDay($this->employee, new Tinebase_DateTime('2026-12-11')));
        $this->assertFalse($employeeController->isWorkingDay($this->employee, new Tinebase_DateTime('2026-12-12')),
            'saturday');
        $this->assertFalse($employeeController->isWorkingDay($this->employee, new Tinebase_DateTime('2026-12-25')),
            'feast day');
        $this->assertNull($employeeController->isWorkingDay($this->employee, new Tinebase_DateTime('2018-06-29')),
            'before the contract');
    }

    /**
     * saves of the client ask before a timesheet goes to a day that is no working day of the employee - only new
     * timesheets and changed dates / accounts, only timesheets of employees, only saves of the client
     */
    public function testTimesheetOnNonWorkingDay()
    {
        $json = new Timetracker_Frontend_Json();
        $timesheet = $this->_setUpTimesheetOfEmployee();

        $friday = $json->saveTimesheet($timesheet('2026-12-11'));
        $this->assertNotEmpty($friday['id']);

        // confirmed
        $saturday = $json->saveTimesheet($timesheet('2026-12-12'), ['confirm' => true]);
        $this->assertNotEmpty($saturday['id']);

        // no new question while the date stays
        $saturday['description'] = 'changed';
        $this->assertSame('changed', $json->saveTimesheet($saturday)['description']);

        // no employee
        $sclever = $this->_personas['sclever']->getId();
        $this->assertNotEmpty($json->saveTimesheet($timesheet('2026-12-12', $sclever))['id']);

        // not by the client (imports, attendance recorder, ...): it can't ask
        $timesheetController = Timetracker_Controller_Timesheet::getInstance();
        $timesheetController->setRequestContext([]);
        $this->assertNotEmpty($timesheetController->create(new Timetracker_Model_Timesheet($timesheet('2026-12-12')))
            ->getId());

        // NOTE: the exception rolls back the transaction of the test
        $this->_expectNonWorkingDayConfirmation(fn() => $json->saveTimesheet($timesheet('2026-12-12')), '2026-12-12');
    }

    public function testTimesheetOnFeastDay()
    {
        $timesheet = $this->_setUpTimesheetOfEmployee();
        $this->_expectNonWorkingDayConfirmation(
            fn() => (new Timetracker_Frontend_Json())->saveTimesheet($timesheet('2026-12-25')), '2026-12-25');
    }

    public function testTimesheetMovedToNonWorkingDay()
    {
        $json = new Timetracker_Frontend_Json();
        $timesheet = $this->_setUpTimesheetOfEmployee();
        $friday = $json->saveTimesheet($timesheet('2026-12-11'));

        $friday['start_date'] = '2026-12-13';
        $this->_expectNonWorkingDayConfirmation(fn() => $json->saveTimesheet($friday), '2026-12-13');
    }

    /**
     * an employee of the current user (contract: 40 hours monday to friday, 2026-12-25 is a feast day) and a time account
     *
     * @return Closure(string $date, ?string $accountId): array the data of a timesheet
     */
    protected function _setUpTimesheetOfEmployee(): Closure
    {
        // the confirmations are part of the acl checks of the timesheets - other tests may leave them switched off
        // (e.g. the attendance recorder: HumanResources_BL_AttendanceRecorder_TimeSheet keeps a public usage RAII)
        $this->_oldTimesheetAclChecks = Timetracker_Controller_Timesheet::getInstance()->doContainerACLChecks(true);

        $this->_createBasicData();
        $this->_createFeastDay(new Tinebase_DateTime('2026-12-25'));
        $timeaccount = Timetracker_Controller_Timeaccount::getInstance()->create(new Timetracker_Model_Timeaccount([
            'title' => 'unittest non working day',
            'number' => Tinebase_Record_Abstract::generateUID(10),
        ]));

        return fn(string $date, ?string $accountId = null) => [
            'account_id' => $accountId ?: $this->employee->account_id,
            'timeaccount_id' => $timeaccount->getId(),
            'start_date' => $date,
            'duration' => 60,
            'description' => 'unittest ' . $date,
        ];
    }

    protected function _expectNonWorkingDayConfirmation(callable $save, string $date): void
    {
        try {
            $save();
            $this->fail('a timesheet on ' . $date . ' needs a confirmation');
        } catch (Tinebase_Exception_Confirmation $tec) {
            $this->assertStringContainsString(sprintf(
                Tinebase_Translation::getTranslation(HumanResources_Config::APP_NAME)->_('%1$s is not a working day of %2$s.'),
                Tinebase_Translation::dateToStringInTzAndLocaleFormat(new Tinebase_DateTime($date), 'UTC', null, 'date', true),
                $this->employee->n_fn
            ), $tec->getMessage());
        }
    }
}
