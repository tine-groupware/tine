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
class HumanResources_Controller_ContractTests extends HumanResources_TestCase
{
    /**
     * tests for the contract controller
     */
    public function testUpdateContract()
    {
        $contractController = HumanResources_Controller_Contract::getInstance();
        $employeeController = HumanResources_Controller_Employee::getInstance();
        $contractBackend = new HumanResources_Backend_Contract();

        $employee = $employeeController->create($this->_getEmployee('sclever'));

        $testDate = Tinebase_DateTime::now()->setDate(Tinebase_DateTime::now()->format('Y'), 5, 13);

        $inAMonth = clone $testDate;
        $inAMonth->addMonth(1);

        $threeHrAgo = clone $testDate;
        $threeHrAgo->subHour(3);

        $startDate1 = clone $testDate;
        $startDate1->subMonth(2);

        $startDate2 = clone $testDate;
        $startDate2->subMonth(1);

        $edate1 = clone $startDate2;
        $edate1->addYear(1);
        
        // contract1 in the past, but created a second ago
        $contract1 = $this->_getContract();
        $contract1->employee_id = $employee->getId();
        $contract1->start_date = $startDate1;
        $contract1->creation_time = $testDate;
        $contract1 = $contractBackend->create($contract1);

        $contract2 = $this->_getContract();
        $contract2->employee_id = $employee->getId();
        $contract2->start_date    = $startDate2;
        $contract2->end_date = $edate1;
        $contract2 = $contractBackend->create($contract2);
 
        // account

        $accountInstance = HumanResources_Controller_Account::getInstance();
        $accountInstance->createMissingAccounts();

        $accountFilter = new HumanResources_Model_AccountFilter(array(
            array('field' => 'year', 'operator' => 'equals', 'value' => $testDate->format('Y'))
        ));

        $accountFilter->addFilter(new Tinebase_Model_Filter_Text(
            array('field' => 'employee_id', 'operator' => 'equals', 'value' => $employee->getId())
        ));
        $myAccount = $accountInstance->search($accountFilter)->getFirstRecord();

        $firstDayDate = clone $startDate2;
        $firstDayDate->addDay(3);

        $vacation = new HumanResources_Model_FreeTime(array(
            'status'        => 'ACCEPTED',
            'employee_id'   => $employee->getId(),
            'account_id'    => $myAccount->getId(),
            HumanResources_Model_FreeTime::FLD_PROCESS_STATUS => HumanResources_Config::FREE_TIME_PROCESS_STATUS_REQUESTED,
            'type'          => 'vacation',
            'freedays'      => array(
                array('date' => $firstDayDate, 'duration' => 1)
            )
        ));

        $vacation = HumanResources_Controller_FreeTime::getInstance()->create($vacation);
        $vacation->{HumanResources_Model_FreeTime::FLD_PROCESS_STATUS} =
            HumanResources_Config::FREE_TIME_PROCESS_STATUS_ACCEPTED;
        $vacation = HumanResources_Controller_FreeTime::getInstance()->update($vacation);
        $this->assertSame(HumanResources_Config::FREE_TIME_PROCESS_STATUS_ACCEPTED,
            $vacation->{HumanResources_Model_FreeTime::FLD_PROCESS_STATUS});
    }

    /**
     * some contract tests (more in jsontests)
     */
    public function testContract($setDFComId = false)
    {
        $sdate = new Tinebase_DateTime('2013-01-01 00:00:00');
        $employee = $this->_getEmployee('rwright');
        if ($setDFComId) {
            $employee->dfcom_id = '36118993923739652';
        }
        
        $contractController = HumanResources_Controller_Contract::getInstance();
        $employeeController = HumanResources_Controller_Employee::getInstance();
        $employee = $employeeController->create($employee, false);
        $contract = $this->_getContract($sdate);

        // create feast days
        $feastDays2013 = array(
            '2013-12-25', '2013-12-26',
            '2013-04-01',
            '2013-05-01', '2013-05-09', '2013-05-20', '2013-10-03', '2013-01-01', '2013-03-29' , '2013-12-31',
            // additional date which has been accidentially inserted by the user (test filters in getFeastDays)
            '2009-12-31'
        );

        $feastCalendar = $this->_getFeastCalendar();
        $contract->feast_calendar_id = $feastCalendar->getId();

        foreach($feastDays2013 as $day) {
            $this->_createFeastDay(new Tinebase_DateTime($day));
        }

        // test "calculateVacationDays"
        $start  = new Tinebase_DateTime('2013-01-01');
        $stop   = new Tinebase_DateTime('2013-12-31');

        $contract->start_date = $start;
        $contract->end_date   = $stop;

        $this->assertEquals(30, $contractController->calculateVacationDays($contract, $start, $stop));

        $newStartDate = new Tinebase_DateTime('2013-07-01');
        $contract->start_date = $newStartDate;
        
        $contract->employee_id = $employee->getId();
        
        $contractController->create($contract);
        $this->assertEquals(15, round($contractController->calculateVacationDays($contract, $start, $stop), 0));

        // test "getDatesToWorkOn"
        $contract->start_date = $start;

        // 2013 has 365 days, 52 Saturdays and 52 Sundays, all of the 10 feast days are at working days (a good year for an employee!)
        // so we expect 365-52-52-10 = 251 days
        $workingDates = $contractController->getDatesToWorkOn($contract, $start, $stop);
        $this->assertEquals(251, count($workingDates['results']));

        // test $respectTakenVacationDays parameter of getDatesToWorkOn 
        $accountController = HumanResources_Controller_Account::getInstance();
        $accounts = $accountController->createMissingAccounts(2013, $contract->employee_id);
        
        $account = $accounts->getFirstRecord();
        
        $refDate = clone $newStartDate;
        // get a monday
        $refDate->addWeek(1)->addDay(1);
        // now add 3 vacation days
        $freetime = array(
            'account_id' => $account->getId(),
            'employee_id' => $contract->employee_id,
            'type' => 'vacation',
            HumanResources_Model_FreeTime::FLD_PROCESS_STATUS => HumanResources_Config::FREE_TIME_PROCESS_STATUS_ACCEPTED,
            'firstday_date' => $refDate->toString()
        );
        
        $freetime['freedays'] = array(
            array('duration' => '1', 'date' => $refDate->toString()),
            array('duration' => '1', 'date' => $refDate->addDay(1)->toString()),
            array('duration' => '1', 'date' => $refDate->addDay(1)->toString()),
        );
        
        $json = new HumanResources_Frontend_Json();
        $freetime = $json ->saveFreeTime($freetime);
        
        $workingDates = $contractController->getDatesToWorkOn($contract, $start, $stop, TRUE);
        $this->assertEquals(248, count($workingDates['results']));
        
        // test "getFeastDays"
        $feastDays = $contractController->getFeastDays($contract, $start, $stop);

        // we expect 10 here
        $this->assertEquals(10, count($feastDays), '10 feast days should have been found!');
    }

    public function testUpdateVacationDays()
    {
        $contractController = HumanResources_Controller_Contract::getInstance();
        $employee = HumanResources_Controller_Employee::getInstance()->create($this->_getEmployee('rwright'), false);

        $contract = $this->_getContract(new Tinebase_DateTime('2013-01-01'));
        $contract->end_date = new Tinebase_DateTime('2013-12-31');
        $contract->employee_id = $employee->getId();
        $contract = $contractController->create($contract);

        $account = HumanResources_Controller_Account::getInstance()->createMissingAccounts(2013, $employee->getId())
            ->getFirstRecord();

        // 3 accepted + 2 requested vacation days
        $json = new HumanResources_Frontend_Json();
        foreach ([
                     HumanResources_Config::FREE_TIME_PROCESS_STATUS_ACCEPTED => ['2013-07-08', '2013-07-09', '2013-07-10'],
                     HumanResources_Config::FREE_TIME_PROCESS_STATUS_REQUESTED => ['2013-08-05', '2013-08-06'],
                 ] as $status => $dates) {
            $json->saveFreeTime([
                'account_id' => $account->getId(),
                'employee_id' => $employee->getId(),
                'type' => 'vacation',
                HumanResources_Model_FreeTime::FLD_PROCESS_STATUS => $status,
                'firstday_date' => $dates[0],
                'freedays' => array_map(fn ($date) => ['duration' => '1', 'date' => $date], $dates),
            ]);
        }

        // increase is always possible
        $contract->vacation_days = 32;
        $contract = $contractController->update($contract);
        $this->assertEquals(32, $contract->vacation_days);

        // decrease is possible as long as the booked vacation days still fit
        $contract->vacation_days = 5;
        $contract = $contractController->update($contract);
        $this->assertEquals(5, $contract->vacation_days);

        $contract->vacation_days = 4;
        try {
            $contractController->update($contract);
            $this->fail('reducing the vacation days below the booked vacation days must not be possible');
        } catch (Tinebase_Exception_SystemGeneric $tesg) {
            $this->assertSame(sprintf(Tinebase_Translation::getTranslation('HumanResources')->_(
                'The vacation days can not be reduced to %1$d: In %2$d %3$d vacation days are requested or accepted'
                . ' already, but only %4$d vacation days would be available.'
            ), 4, 2013, 5, 4), $tesg->getMessage());
        }
    }

    /**
     * creates an employee with a contract and a cleared working time report in its period
     *
     * @return array employee json
     */
    protected function _createEmployeeWithClearedReport(): array
    {
        $employee = HumanResources_Controller_Employee::getInstance()->create($this->_getEmployee('rwright'), false);
        $contract = $this->_getContract(new Tinebase_DateTime('2018-01-01'));
        $contract->employee_id = $employee->getId();
        // individual working time scheme of the contract (inline defined)
        $wts = $this->_getWorkingTimeScheme40()->toArray();
        unset($wts['id']);
        $contract->working_time_scheme = $wts;
        HumanResources_Controller_Contract::getInstance()->create($contract);

        $json = new HumanResources_Frontend_Json();
        $employeeJson = $json->getEmployee($employee->getId());
        $this->assertTrue($employeeJson['contracts'][0]['is_editable']);
        $this->assertNull($employeeJson['contracts'][0]['cleared_until']);

        // without cleared reports the working time is editable
        $employeeJson['contracts'][0]['working_time_scheme']['json']['days'][5] = 3600;
        $json->saveEmployee($employeeJson);
        // like a new request: the expander caches the working time schemes of the getEmployee above
        Tinebase_Record_Expander_DataRequest::clearCache();
        $employeeJson = $json->getEmployee($employee->getId());
        $this->assertEquals(3600, $employeeJson['contracts'][0]['working_time_scheme']['json']['days'][5]);

        $mwtr = HumanResources_Controller_MonthlyWTReport::getInstance()->create(
            new HumanResources_Model_MonthlyWTReport([
                HumanResources_Model_MonthlyWTReport::FLDS_MONTH => '2018-08',
                HumanResources_Model_MonthlyWTReport::FLDS_EMPLOYEE_ID => $employee->getId(),
            ])
        );
        $dwtrCtrl = HumanResources_Controller_DailyWTReport::getInstance();
        $dwtr = $dwtrCtrl->create(new HumanResources_Model_DailyWTReport([
            'employee_id' => $employee->getId(),
            'monthlywtreport' => $mwtr->getId(),
            'date' => '2018-08-01',
        ]));
        $dwtr->is_cleared = true;
        $dwtrCtrl->getBackend()->update($dwtr);

        $employeeJson = $json->getEmployee($employee->getId());
        $this->assertFalse($employeeJson['contracts'][0]['is_editable']);
        // the end date of the contract can't be earlier
        $this->assertSame('2018-08-01', substr($employeeJson['contracts'][0]['cleared_until'], 0, 10));

        // data not relevant for the working time is still editable, the working time scheme is sent unchanged
        $employeeJson['contracts'][0]['vacation_days'] = 31;
        $employeeJson = $json->saveEmployee($employeeJson);
        $this->assertEquals(31, $employeeJson['contracts'][0]['vacation_days']);

        return $employeeJson;
    }

    public function testUpdateWorkingTimeSchemeWithClearedReports()
    {
        $employeeJson = $this->_createEmployeeWithClearedReport();

        // the individual scheme can't be changed anymore, a new contract is needed
        $employeeJson['contracts'][0]['working_time_scheme']['json']['days'][0] = 3600;
        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->expectExceptionMessage('2018');
        (new HumanResources_Frontend_Json())->saveEmployee($employeeJson);
    }

    public function testAddWorkingTimeSchemeVersionWithClearedReports()
    {
        $employeeJson = $this->_createEmployeeWithClearedReport();

        // individual schemes have no versions, a change of the working time is a new contract
        $wts = $employeeJson['contracts'][0]['working_time_scheme'];
        $employeeJson['contracts'][0]['working_time_scheme']['versions'] = [[
            'valid_from' => '2018-09-01 00:00:00',
            'json' => $wts['json'],
            'blpipe' => $wts['blpipe'],
        ]];
        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->expectExceptionMessage(Tinebase_Translation::getTranslation('HumanResources')->_(
            'Only shared working time schemes can have versions.'
        ));
        (new HumanResources_Frontend_Json())->saveEmployee($employeeJson);
    }

    public function testNewContractWithClearedReports()
    {
        $employeeJson = $this->_createEmployeeWithClearedReport();
        $json = new HumanResources_Frontend_Json();
        $oldContract = $employeeJson['contracts'][0];
        $this->assertSame('2018-09-01', substr($oldContract['working_time_changeable_from'], 0, 10));

        // like the client: the previous contract ends, the new one gets a copy of its individual scheme
        $newContract = $oldContract;
        unset($newContract['id']);
        $newContract['start_date'] = '2018-09-01 00:00:00';
        $newContract['end_date'] = null;
        $wts = $oldContract['working_time_scheme'];
        unset($wts['id']);
        $wts['json']['days'][0] = 3600;
        $newContract['working_time_scheme'] = $wts;
        $employeeJson['contracts'][0]['end_date'] = '2018-08-31 00:00:00';
        $employeeJson['contracts'][] = $newContract;
        $json->saveEmployee($employeeJson);

        Tinebase_Record_Expander_DataRequest::clearCache();
        $employeeJson = $json->getEmployee($employeeJson['id']);
        $contracts = array_values(array_filter($employeeJson['contracts'], fn($c) => !empty($c['start_date'])));
        usort($contracts, fn($a, $b) => strcmp($a['start_date'], $b['start_date']));
        $this->assertCount(2, $contracts);
        $this->assertSame('2018-08-31', substr($contracts[0]['end_date'], 0, 10));
        $this->assertNotEquals(3600, $contracts[0]['working_time_scheme']['json']['days'][0]);
        $this->assertEquals(3600, $contracts[1]['working_time_scheme']['json']['days'][0]);
        $this->assertNotSame($contracts[0]['working_time_scheme']['id'], $contracts[1]['working_time_scheme']['id']);
        $this->assertSame(HumanResources_Model_WorkingTimeScheme::TYPES_INDIVIDUAL,
            $contracts[1]['working_time_scheme']['type']);
        $this->assertTrue($contracts[1]['is_editable']);
    }

    public function testReplaceWorkingTimeSchemeWithClearedReports()
    {
        $employeeJson = $this->_createEmployeeWithClearedReport();

        // another scheme (a template is copied to a new individual scheme)
        $template = HumanResources_Controller_WorkingTimeScheme::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(HumanResources_Model_WorkingTimeScheme::class, [
                ['field' => 'type', 'operator' => 'equals', 'value' => HumanResources_Model_WorkingTimeScheme::TYPES_TEMPLATE],
            ])
        )->getFirstRecord();
        $employeeJson['contracts'][0]['working_time_scheme'] = $template->toArray();
        $this->expectException(HumanResources_Exception_ContractNotEditable::class);
        (new HumanResources_Frontend_Json())->saveEmployee($employeeJson);
    }

    public function testUpdateFeastCalendarWithClearedReports()
    {
        $employeeJson = $this->_createEmployeeWithClearedReport();

        $employeeJson['contracts'][0]['feast_calendar_id'] = $this->_getFeastCalendar(true)->getId();
        $this->expectException(HumanResources_Exception_ContractNotEditable::class);
        (new HumanResources_Frontend_Json())->saveEmployee($employeeJson);
    }

    public function testEndDateBeforeClearedReports()
    {
        $employeeJson = $this->_createEmployeeWithClearedReport();
        $json = new HumanResources_Frontend_Json();

        // the cleared report of 2018-08-01 stays in the period of the contract
        $employeeJson['contracts'][0]['end_date'] = '2018-08-01 00:00:00';
        $employeeJson = $json->saveEmployee($employeeJson);
        $this->assertSame('2018-08-01', substr($employeeJson['contracts'][0]['end_date'], 0, 10));

        $employeeJson['contracts'][0]['end_date'] = '2018-07-31 00:00:00';
        $this->expectException(HumanResources_Exception_ContractNotEditable::class);
        $json->saveEmployee($employeeJson);
    }

    public function testStartDateAfterClearedReports()
    {
        $employeeJson = $this->_createEmployeeWithClearedReport();

        $employeeJson['contracts'][0]['start_date'] = '2018-08-02 00:00:00';
        $this->expectException(HumanResources_Exception_ContractNotEditable::class);
        (new HumanResources_Frontend_Json())->saveEmployee($employeeJson);
    }

    public function testWTScopy()
    {
        $wts = HumanResources_Controller_WorkingTimeScheme::getInstance()->create(
            new HumanResources_Model_WorkingTimeScheme([
                HumanResources_Model_WorkingTimeScheme::FLDS_TITLE => 'test123',
                HumanResources_Model_WorkingTimeScheme::FLDS_TYPE
                    => HumanResources_Model_WorkingTimeScheme::TYPES_TEMPLATE,
            ]));
        $employee = HumanResources_Controller_Employee::getInstance()->create($this->_getEmployee());

        $c = $this->_getContract();
        $c->working_time_scheme = $wts;
        $c->employee_id = $employee->getId();

        $createdContract = HumanResources_Controller_Contract::getInstance()->create($c);
        $wts = HumanResources_Controller_WorkingTimeScheme::getInstance()->get($createdContract->working_time_scheme);
        static::assertTrue(is_array($wts->json));
    }

    /**
     * vacation days of part-time employees: the vacation days of a 5-day week converted to the weekly working days of
     * the working time scheme (the client calculates them, the update script derives the weekly days)
     */
    public function testVacationDaysOfPartTime()
    {
        $scheme = new HumanResources_Model_WorkingTimeScheme([
            'type' => HumanResources_Model_WorkingTimeScheme::TYPES_SHARED,
            'json' => ['days' => [28800, 28800, 28800, 28800, 28800, 0, 0]],
            'versions' => [[
                'valid_from' => new Tinebase_DateTime('2026-09-01'),
                'json' => ['days' => [14400, 14400, 0, 14400, 0, 0, 0]],
            ]],
        ], true);
        $contract = new HumanResources_Model_Contract([
            'start_date' => new Tinebase_DateTime('2026-08-01'),
            'working_time_scheme' => $scheme,
        ], true);

        static::assertSame(5, $contract->getWeeklyWorkingDays($contract->start_date));
        static::assertSame(3, $contract->getWeeklyWorkingDays(new Tinebase_DateTime('2026-10-01')));

        foreach ([[30, 5, 30], [30, 3, 18], [27, 3, 16], [28, 3, 17], [27, 4, 22], [27, 1, 5], [28, 1, 6],
                     [26, 6, 31], [30, 0, 0]] as [$base, $weeklyDays, $expected]) {
            static::assertSame($expected, HumanResources_Model_Contract::calculateVacationDays($base, $weeklyDays),
                "$base days of a 5-day week with $weeklyDays weekly working days");
        }

        // the update script keeps the vacation days of existing contracts
        $findBase = new ReflectionMethod(HumanResources_Setup_Update_20::class, '_findBaseVacationDays');
        foreach ([[30, 5, 30], [18, 3, 30], [17, 3, 28], [31, 6, 26], [20, 4, 25], [0, 2, 0]] as
                 [$vacationDays, $weeklyDays, $expected]) {
            static::assertSame($expected, $findBase->invoke(null, $vacationDays, $weeklyDays));
        }
    }

    /**
     * accounts are only created for employees with an active user account (or without a user account): neither when
     * the employee is created nor by createMissingAccounts() (e.g. the scheduler for the year after next)
     */
    public function testCreateAccountsOnlyForActiveUsers()
    {
        $year = (int) Tinebase_DateTime::now()->format('Y');
        $employeeController = HumanResources_Controller_Employee::getInstance();
        $accountController = HumanResources_Controller_Account::getInstance();
        $contractBackend = new HumanResources_Backend_Contract();

        Tinebase_User::getInstance()->setStatus($this->_personas['pwulf']->getId(), Tinebase_Model_User::ACCOUNT_STATUS_DISABLED);
        // NOTE: the status is expired from the day after the expiry date on
        Tinebase_User::getInstance()->setExpiryDate($this->_personas['jsmith']->getId(), Tinebase_DateTime::now()->subDay(2));

        $employees = [];
        foreach (['sclever', 'pwulf', 'jsmith', 'rwright'] as $loginName) {
            $employee = $this->_getEmployee($loginName);
            if ('rwright' === $loginName) {
                // employee without user account
                $employee->account_id = null;
            }
            $employee = $employeeController->create($employee);
            $contract = $this->_getContract(new Tinebase_DateTime($year . '-01-01 00:00:00'));
            $contract->employee_id = $employee->getId();
            $contractBackend->create($contract);
            $employees[$loginName] = $employee;
        }

        $accountYears = function (HumanResources_Model_Employee $employee) use ($accountController): array {
            $years = $accountController->search(new HumanResources_Model_AccountFilter([
                ['field' => 'employee_id', 'operator' => 'equals', 'value' => $employee->getId()],
            ]))->year;
            sort($years);
            return array_map('intval', $years);
        };

        // created with the employee: this year and the next
        $this->assertSame([$year, $year + 1], $accountYears($employees['sclever']), 'active user');
        $this->assertSame([$year, $year + 1], $accountYears($employees['rwright']), 'employee without user account');
        $this->assertSame([], $accountYears($employees['pwulf']), 'disabled user');
        $this->assertSame([], $accountYears($employees['jsmith']), 'expired user');

        // the scheduler creates the accounts of the year after next
        $accountController->createMissingAccounts($year + 2);

        $this->assertSame([$year, $year + 1, $year + 2], $accountYears($employees['sclever']), 'active user');
        $this->assertSame([$year, $year + 1, $year + 2], $accountYears($employees['rwright']), 'employee without user account');
        $this->assertSame([], $accountYears($employees['pwulf']), 'disabled user');
        $this->assertSame([], $accountYears($employees['jsmith']), 'expired user');
    }
}
