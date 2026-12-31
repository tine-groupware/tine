<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     HumanResources
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2018-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * Test class for HumanResources Controller
 */
class HumanResources_Controller_DailyWTReportTests extends HumanResources_TestCase
{
    protected $_ts;

    protected $wtTAid;

    protected function setUp(): void
    {
        parent::setUp();

        HumanResources_Controller_DailyWTReport::destroyInstance();
    }

    public function testContractGap(): void
    {
        $this->_createBasicData();

        $endDate = Tinebase_DateTime::today()->subDay(7);
        /** @var HumanResources_Model_Contract $contract */
        $contract = $this->employee->contracts->getFirstRecord();
        $contract->end_date = $endDate;
        $contract = HumanResources_Controller_Contract::getInstance()->update($contract);
        /** @var HumanResources_Model_Contract $newContract */
        $newContract = clone $contract;
        $newContract->setId(null);
        $newContract->start_date = $contract->end_date->getClone()->addDay(4);
        $newContract->end_date = null;
        $newContract = HumanResources_Controller_Contract::getInstance()->create($newContract);

        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $contract->end_date->getClone());
        $result = $this->_getReportsForEmployee($this->employee, new Tinebase_Model_Pagination(['sort' => 'date']));

        $this->assertTrue($result->getFirstRecord()->date->equals($contract->end_date));
        $this->assertTrue($result->getByIndex(1)->date->equals($newContract->start_date));
    }

    public function testCorrectionFilter()
    {
        $this->_createBasicData();

        $this->_createTimesheets();

        // create report
        $start = new Tinebase_DateTime('2018-08-01 00:00:00');
        $end = new Tinebase_DateTime('2018-08-31 23:59:59');
        $calcResult = HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);

        $result = $this->_getReportsForEmployee($this->employee);
        self::assertGreaterThanOrEqual(3, count($result), 'should have more than (or equal) 3 daily reports');

        $dailyWTR = $result->getFirstRecord();
        $dailyCorrection = HumanResources_Controller_WTRCorrection::getInstance()->create(new HumanResources_Model_WTRCorrection([
            HumanResources_Model_WTRCorrection::FLD_STATUS => HumanResources_Config::WTR_CORRECTION_STATUS_REQUESTED,
            HumanResources_Model_WTRCorrection::FLD_WTR_DAILY => $dailyWTR->getId(),
            HumanResources_Model_WTRCorrection::FLD_EMPLOYEE_ID => $dailyWTR->getIdFromProperty(HumanResources_Model_DailyWTReport::FLDS_EMPLOYEE_ID),
            HumanResources_Model_WTRCorrection::FLD_CORRECTION => 600,
        ]));

        $result = HumanResources_Controller_DailyWTReport::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            HumanResources_Model_DailyWTReport::class, [
                ['field' => 'id', 'operator' => 'equals', 'value' => $dailyWTR->getId()],
                ['field' => HumanResources_Model_MonthlyWTReport::FLDS_CORRECTIONS,  'operator' => 'definedBy', 'value' => [
                        ['field' => 'status', 'operator' => 'equals', 'value' => 'REQUESTED'],
                    ],
                ],
            ]
        ))->getFirstRecord();

        $this->assertNotNull($result);
        Tinebase_Record_Expander::expandRecord($result);
        $result = $result->{HumanResources_Model_MonthlyWTReport::FLDS_CORRECTIONS}->getFirstRecord();
        $this->assertNotNull($result);
        $this->assertSame($dailyCorrection->getId(), $result->getId());

        $monthlyWTR = $dailyWTR->monthlywtreport;
        $this->assertNotNull($monthlyWTR);

        $monthlyCorrection = HumanResources_Controller_WTRCorrection::getInstance()->create(new HumanResources_Model_WTRCorrection([
            HumanResources_Model_WTRCorrection::FLD_STATUS => HumanResources_Config::WTR_CORRECTION_STATUS_REQUESTED,
            HumanResources_Model_WTRCorrection::FLD_WTR_MONTHLY => $monthlyWTR,
            HumanResources_Model_WTRCorrection::FLD_EMPLOYEE_ID => $dailyWTR->getIdFromProperty(HumanResources_Model_DailyWTReport::FLDS_EMPLOYEE_ID),
            HumanResources_Model_WTRCorrection::FLD_CORRECTION => 600,
        ]));

        $result = HumanResources_Controller_MonthlyWTReport::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            HumanResources_Model_MonthlyWTReport::class, [
                ['field' => 'id', 'operator' => 'equals', 'value' => $monthlyWTR],
                ['field' => HumanResources_Model_MonthlyWTReport::FLDS_CORRECTIONS,  'operator' => 'definedBy', 'value' => [
                    ['field' => 'status', 'operator' => 'equals', 'value' => 'REQUESTED'],
                ],
                ],
            ]
        ))->getFirstRecord();

        $this->assertNotNull($result);
        Tinebase_Record_Expander::expandRecord($result);
        $result = $result->{HumanResources_Model_MonthlyWTReport::FLDS_CORRECTIONS}->getFirstRecord();
        $this->assertNotNull($result);
        $this->assertSame($monthlyCorrection->getId(), $result->getId());

        $paging = new Tinebase_Model_Pagination(array(
            'start' => 0,
            'limit' => 0,
            'sort' => 'employee_id',
            'dir' => 'ASC'

        ));

        $result = HumanResources_Controller_MonthlyWTReport::getInstance()->search(null , $paging)->getFirstRecord();
    }

    public function testCalculateAllReports()
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        HumanResources_Config::getInstance()->{Tinebase_Config::ENABLED_FEATURES}
            ->{HumanResources_Config::FEATURE_CALCULATE_DAILY_REPORTS} = true;

        // calculateAllReports() creates a daily report for every day from the start of the contract until today. With
        // the fixed contract start of the other tests (2018-07-01) these were more than 3000 reports, and the test got
        // slower every day. A contract from the first day of the last month covers two monthly reports.
        $this->_createBasicData(null, Tinebase_DateTime::today()->modify('first day of last month'));

        $this->_createTimesheets();

        static::assertSame(true, HumanResources_Controller_DailyWTReport::getInstance()->calculateAllReports());

        $days = Tinebase_DateTime::now()->diff($this->employee->contracts->getFirstRecord()->start_date, true)->days + 1;

        $reportResult = HumanResources_Controller_DailyWTReport::getInstance()->lastReportCalculationResult;
        static::assertCount(1, $reportResult, 'expect reports being generated for one employee');
        $reportResult = current($reportResult);
        static::assertSame(0, $reportResult['updated']);
        static::assertSame(0, $reportResult['errors'], print_r($reportResult, true));
        static::assertSame($days, $reportResult['created']);

        $feJson = new HumanResources_Frontend_Json();
        $reportDaily = $feJson->searchDailyWTReports([
            ['field' => 'employee_id', 'operator' => 'in', 'value' => [$this->employee->getId()]]
        ], null);
        $this->assertArrayHasKey('results', $reportDaily);
        $this->assertArrayHasKey(0, $reportDaily['results']);
        $this->assertArrayHasKey('employee_id', $reportDaily['results'][0]);
        $this->assertArrayHasKey('id', $reportDaily['results'][0]['employee_id']);
        $reportMonthly = $feJson->searchMonthlyWTReports([
            ['field' => 'employee_id', 'operator' => 'in', 'value' => [$this->employee->getId()]]
        ], null);
        $this->assertArrayHasKey('results', $reportMonthly);
        $this->assertArrayHasKey(0, $reportMonthly['results']);
        $this->assertArrayHasKey('employee_id', $reportMonthly['results'][0]);
        $this->assertArrayHasKey('id', $reportMonthly['results'][0]['employee_id']);

        HumanResources_Controller_Employee::getInstance()->delete($this->employee->getId());

        $reportDailyDeleted = $feJson->searchDailyWTReports([
            ['field' => 'employee_id', 'operator' => 'in', 'value' => [$this->employee->getId()]]
        ], null);
        $this->assertArrayHasKey('results', $reportDailyDeleted);
        $this->assertArrayHasKey(0, $reportDailyDeleted['results']);
        $this->assertArrayHasKey('employee_id', $reportDailyDeleted['results'][0]);
        $this->assertArrayHasKey('id', $reportDailyDeleted['results'][0]['employee_id']);
        $reportMonthlyDeleted = $feJson->searchMonthlyWTReports([
            ['field' => 'employee_id', 'operator' => 'in', 'value' => [$this->employee->getId()]]
        ], null);
        $this->assertArrayHasKey('results', $reportMonthlyDeleted);
        $this->assertArrayHasKey(0, $reportMonthlyDeleted['results']);
        $this->assertArrayHasKey('employee_id', $reportMonthlyDeleted['results'][0]);
        $this->assertArrayHasKey('id', $reportMonthlyDeleted['results'][0]['employee_id']);
    }

    public function testTsEndMidnight()
    {
        $this->_createBasicData();

        $today = Tinebase_DateTime::today()->format('Y-m-d');
        $yesterday = Tinebase_DateTime::today()->subDay(1)->format('Y-m-d');

        $this->wtTAid = HumanResources_Controller_WorkingTimeScheme::getInstance()
            ->getWorkingTimeAccount($this->employee)->getId();
        Timetracker_Controller_Timesheet::getInstance()->create(new Timetracker_Model_Timesheet([
            'start_date' => $yesterday,
            'start_time' => '10:00',
            'end_time' => '11:00',
            'duration' => 0,
            'description' => 'bla',
            'account_id' => $this->employee->account_id,
            'timeaccount_id' => $this->wtTAid,
        ]));
        Timetracker_Controller_Timesheet::getInstance()->create(new Timetracker_Model_Timesheet([
            'start_date' => $yesterday,
            'start_time' => '20:00',
            'end_time' => '00:00',
            'duration' => 0,
            'description' => 'bla',
            'account_id' => $this->employee->account_id,
            'timeaccount_id' => $this->wtTAid,
        ]));


        // create report
        $start = new Tinebase_DateTime($yesterday . ' 00:00:00');
        $end = new Tinebase_DateTime($today . ' 23:59:59');
        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);

        $result = $this->_getReportsForEmployee($this->employee);
        /** @var HumanResources_Model_DailyWTReport $report */
        $report = $result->find('date', $yesterday . ' 00:00:00');
        $this->assertSame(5 * 3600, (int)$report->working_time_total);
        $report = $result->find('date', $today . ' 00:00:00');
        $this->assertSame(0, (int)$report->working_time_total);
    }

    public function testMoveTSdate()
    {
        $this->_createBasicData();

        $wts = $this->employee->contracts->getFirstRecord()->working_time_scheme;

        $wts = HumanResources_Controller_WorkingTimeScheme::getInstance()->get($wts);
        $wts->blpipe = new Tinebase_Record_RecordSet(HumanResources_Model_BLDailyWTReport_Config::class, [
            [
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CLASSNAME => HumanResources_Model_BLDailyWTReport_ConvertTsPtWtToTimeSlot::class,
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CONFIG_RECORD => [],
            ],
        ]);
        HumanResources_Controller_WorkingTimeScheme::getInstance()->update($wts);
        $today = Tinebase_DateTime::today()->format('Y-m-d');
        $yesterday = Tinebase_DateTime::today()->subDay(1)->format('Y-m-d');

        $this->wtTAid = HumanResources_Controller_WorkingTimeScheme::getInstance()
            ->getWorkingTimeAccount($this->employee)->getId();
        $ts = Timetracker_Controller_Timesheet::getInstance()->create(new Timetracker_Model_Timesheet([
            'start_date' => $yesterday,
            'start_time' => '09:15',
            'end_time' => '09:45',
            'duration' => 0,
            'description' => 'bla',
            'account_id' => $this->employee->account_id,
            'timeaccount_id' => $this->wtTAid,
        ]));

        // create report
        $start = new Tinebase_DateTime($yesterday . ' 00:00:00');
        $end = new Tinebase_DateTime($today . ' 23:59:59');
        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);

        $result = $this->_getReportsForEmployee($this->employee);
        /** @var HumanResources_Model_DailyWTReport $report */
        $report = $result->find('date', $yesterday . ' 00:00:00');
        $this->assertSame(1800, (int)$report->working_time_total);
        $report = $result->find('date', $today . ' 00:00:00');
        $this->assertSame(0, (int)$report->working_time_total);

        $newTs = clone $ts;
        $newTs->start_date = $today;
        $newTs = Timetracker_Controller_Timesheet::getInstance()->update($newTs);

        $event = new Tinebase_Event_Record_Update();
        $event->observable = $newTs;
        $event->oldRecord = $ts;
        Tinebase_Record_PersistentObserver::getInstance()->fireEvent($event);

        $result = $this->_getReportsForEmployee($this->employee);
        /** @var HumanResources_Model_DailyWTReport $report */
        $report = $result->find('date', $today . ' 00:00:00');
        $this->assertSame(1800, (int)$report->working_time_total);
        $report = $result->find('date', $yesterday . ' 00:00:00');
        $this->assertSame(0, (int)$report->working_time_total);
    }

    public function testCustomBLPipe()
    {
        $this->_createBasicData();

        $wts = $this->employee->contracts->getFirstRecord()->working_time_scheme;

        $wts = HumanResources_Controller_WorkingTimeScheme::getInstance()->get($wts);
        $wts->blpipe = new Tinebase_Record_RecordSet(HumanResources_Model_BLDailyWTReport_Config::class, [
            [
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CLASSNAME => HumanResources_Model_BLDailyWTReport_BreakTimeConfig::class,
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CONFIG_RECORD => [
                    HumanResources_Model_BLDailyWTReport_BreakTimeConfig::FLDS_TIME_WORKED => 6 * 3600,
                    HumanResources_Model_BLDailyWTReport_BreakTimeConfig::FLDS_BREAK_TIME => 1800,
                ],
            ], [
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CLASSNAME => HumanResources_Model_BLDailyWTReport_ConvertTsPtWtToTimeSlot::class,
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CONFIG_RECORD => [],
            ], [
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CLASSNAME => HumanResources_Model_BLDailyWTReport_BreakTimeConfig::class,
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CONFIG_RECORD => [
                    HumanResources_Model_BLDailyWTReport_BreakTimeConfig::FLDS_TIME_WORKED => 9 * 3600,
                    HumanResources_Model_BLDailyWTReport_BreakTimeConfig::FLDS_BREAK_TIME => 2700,
                ],
            ], [
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CLASSNAME => HumanResources_Model_BLDailyWTReport_LimitWorkingTimeConfig::class,
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CONFIG_RECORD => [
                    HumanResources_Model_BLDailyWTReport_LimitWorkingTimeConfig::FLDS_START_TIME => '06:00:00',
                    HumanResources_Model_BLDailyWTReport_LimitWorkingTimeConfig::FLDS_END_TIME => '22:00:00',
                    HumanResources_Model_BLDailyWTReport_LimitWorkingTimeConfig::FLDS_MAX_DURATION => 36000,
                ],
            ],
        ]);
        HumanResources_Controller_WorkingTimeScheme::getInstance()->update($wts);

        $this->wtTAid = HumanResources_Controller_WorkingTimeScheme::getInstance()
            ->getWorkingTimeAccount($this->employee)->getId();
        Timetracker_Controller_Timesheet::getInstance()->create(new Timetracker_Model_Timesheet([
            'start_date' => '2018-07-01',
            'start_time' => '09:15',
            'end_time' => '17:45',
            'duration' => 0,
            'description' => 'bla',
            'account_id' => $this->employee->account_id,
            'timeaccount_id' => $this->wtTAid,
        ]));

        $ta = Timetracker_Controller_Timeaccount::getInstance()->create(new Timetracker_Model_Timeaccount([
            'title' => 'unittest xgasdfg',
            'number' => '456476'
        ]));

        Timetracker_Controller_Timesheet::getInstance()->create(new Timetracker_Model_Timesheet([
            'start_date' => '2018-07-01',
            'start_time' => '10:15',
            'end_time' => '12:45',
            'duration' => 0,
            'description' => 'bla',
            'account_id' => $this->employee->account_id,
            'timeaccount_id' => $ta->getId(),
        ]));

        Tinebase_Record_Expander_DataRequest::clearCache();

        // create report
        $start = new Tinebase_DateTime('2018-07-01 00:00:00');
        $end = new Tinebase_DateTime('2018-07-02 23:59:59');
        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);

        $result = $this->_getReportsForEmployee($this->employee);
        /** @var HumanResources_Model_DailyWTReport $report */
        $report = $result->find('date', '2018-07-01 00:00:00');
        $this->assertSame(1800, (int)$report->break_time_deduction);
    }

    public function testConvertTsPtWtToTimeSlot()
    {
        $this->_createBasicData();

        $wts = $this->employee->contracts->getFirstRecord()->working_time_scheme;

        $wts = HumanResources_Controller_WorkingTimeScheme::getInstance()->get($wts);
        $wts->blpipe = new Tinebase_Record_RecordSet(HumanResources_Model_BLDailyWTReport_Config::class, [
            [
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CLASSNAME => HumanResources_Model_BLDailyWTReport_ConvertTsPtWtToTimeSlot::class,
                HumanResources_Model_BLDailyWTReport_Config::FLDS_CONFIG_RECORD => [],
            ],
        ]);
        HumanResources_Controller_WorkingTimeScheme::getInstance()->update($wts);

        $this->_createTimesheets();

        Tinebase_Record_Expander_DataRequest::clearCache();
        
        // create report
        $start = new Tinebase_DateTime('2018-08-01 00:00:00');
        $end = new Tinebase_DateTime('2018-08-31 23:59:59');
        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);

        $result = $this->_getReportsForEmployee($this->employee);
        /** @var HumanResources_Model_DailyWTReport $report */
        $report = $result->find('date', '2018-08-08 00:00:00');
        self::assertEquals(2 * 3600, $report->working_time_actual);

        $report = $result->find('date', '2018-08-02 00:00:00');
        self::assertEquals(6 * 3600, $report->working_time_actual);
    }

    public function testUpdateDailyReport()
    {
        $this->_createBasicData();

        $this->_createTimesheets();

        // create report
        $start = new Tinebase_DateTime('2018-08-01 00:00:00');
        $end = new Tinebase_DateTime('2018-08-31 23:59:59');
        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);

        $result = $this->_getReportsForEmployee($this->employee);
        /** @var HumanResources_Model_DailyWTReport $report */
        $report = $result->find('date', '2018-08-08 00:00:00');
        self::assertEquals(2 * 3600, $report->working_time_actual);

        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee(
            HumanResources_Controller_Employee::getInstance()->get($report->employee_id), new Tinebase_DateTime('2018-08-08 00:00:00'),
            new Tinebase_DateTime('2018-08-08 00:00:00'));

        $notes = Tinebase_Notes::getInstance()->getNotesOfRecord(get_class($report), $report->getId(), 'Sql', false);
        // only one created note
        $this->assertCount(2, $notes);

        $ts = clone $this->_ts->filter('description', 'Gießen der Pflanzen')->getFirstRecord();
        unset($ts->id);
        $ts->start_time = '10:00:00';
        $ts->end_time = '12:00:00';
        Timetracker_Controller_Timesheet::getInstance()->create($ts);

        $ts = clone $this->_ts->filter('description', 'Gießen der Pflanzen')->getFirstRecord();
        unset($ts->id);
        $ts->start_time = '17:30:00';
        $ts->end_time = '19:30:00';
        Timetracker_Controller_Timesheet::getInstance()->create($ts);

        $report->working_time_target_correction = 3600;
        HumanResources_Controller_DailyWTReport::getInstance()->update($report);
        $result = $this->_getReportsForEmployee($this->employee);
        /** @var HumanResources_Model_DailyWTReport $report */
        $updatedReport = $result->find('date', '2018-08-08 00:00:00');
        self::assertEquals(6 * 3600, $updatedReport->working_time_actual);
        self::assertNotEquals($report->working_time_actual, $updatedReport->working_time_actual);

        $notes = Tinebase_Notes::getInstance()->getNotesOfRecord(get_class($report), $report->getId(), 'Sql', false);
        // update notes too now, one working time correction, one recalc
        $this->assertCount(5, $notes);
        $note = $notes->find('seq', 4);
        $this->assertNotNull($note, 'recalc note not found');
        $added = Tinebase_Translation::getTranslation(Tinebase_Config::APP_NAME, Tinebase_Core::getLocale())->_('added');
        $wt = Tinebase_Translation::getTranslation(HumanResources_Config::APP_NAME, Tinebase_Core::getLocale())
            ->_('working_times');
        $this->assertStringContainsString(
            $wt . ' (2 ' . $added . ': 02:00 (10:00 - 12:00) - , 02:00 (17:30 - 19:30) - )', $note->note);
    }

    public function testCalculateReportWithMissingTAGrants(): void
    {
        $this->_createBasicData();

        $this->_createTimesheets();

        $division = HumanResources_Controller_Division::getInstance()->get($this->employee->getIdFromProperty('division_id'));
        Tinebase_Container::getInstance()->addGrants($division->container_id, Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            $this->_personas['jsmith']->getId(), [
                HumanResources_Model_DivisionGrants::READ_TIME_DATA,
                HumanResources_Model_DivisionGrants::READ_OWN_DATA,
            ], true);

        Tinebase_Core::setUser($this->_personas['jsmith']);

        try {
            Timetracker_Controller_Timeaccount::getInstance()->get($this->wtTAid);
            $this->fail('wtTA should not be accessible');
        } catch (Tinebase_Exception_AccessDenied) {}

        // create report
        $start = new Tinebase_DateTime('2018-08-01 00:00:00');
        $end = new Tinebase_DateTime('2018-08-31 23:59:59');
        $calcResult = HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);

        // assert!
        self::assertGreaterThanOrEqual(3, $calcResult['created'], print_r($calcResult, true));
        self::assertGreaterThanOrEqual(0, $calcResult['updated'], print_r($calcResult, true));
        self::assertEquals(0, $calcResult['errors']);

        $result = $this->_getReportsForEmployee($this->employee);
        self::assertGreaterThanOrEqual(3, count($result), 'should have more than (or equal) 3 daily reports');

        // check times
        foreach ([
                    '2018-08-02 00:00:00' => 6 * 3600 - 1800,
                    '2018-08-06 00:00:00' => 5 * 3600 - 1800,
                    '2018-08-07 00:00:00' => 5 * 3600 - 1800,
                    '2018-08-08 00:00:00' => 2 * 3600,
                 ] as $day => $workTime) {
            $report = $result->find('date', $day);
            self::assertNotNull($report);
            self::assertEquals($workTime, $report->working_time_actual);
            // @todo add more assertions (absence_time*, evaluation_period*, break_time*, working_time_target, working_time_correction, ...)
        }
    }

    public function testCalculateReportsForEmployeeTimesheetsWithStartAndEnd()
    {
        $this->_createBasicData();

        $this->_createTimesheets();

        // create report
        $start = new Tinebase_DateTime('2018-08-01 00:00:00');
        $end = new Tinebase_DateTime('2018-08-31 23:59:59');
        $calcResult = HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);

        // assert!
        self::assertGreaterThanOrEqual(3, $calcResult['created'], print_r($calcResult, true));
        self::assertGreaterThanOrEqual(0, $calcResult['updated'], print_r($calcResult, true));
        self::assertEquals(0, $calcResult['errors']);

        $result = $this->_getReportsForEmployee($this->employee);
        self::assertGreaterThanOrEqual(3, count($result), 'should have more than (or equal) 3 daily reports');

        // check times
        foreach ([
                    '2018-08-02 00:00:00' => 6 * 3600 - 1800,
                    '2018-08-06 00:00:00' => 5 * 3600 - 1800,
                    '2018-08-07 00:00:00' => 5 * 3600 - 1800,
                    '2018-08-08 00:00:00' => 2 * 3600,
                 ] as $day => $workTime) {
            $report = $result->find('date', $day);
            self::assertNotNull($report);
            self::assertEquals($workTime, $report->working_time_actual);
            // @todo add more assertions (absence_time*, evaluation_period*, break_time*, working_time_target, working_time_correction, ...)
        }

        $jsonFE = new HumanResources_Frontend_Json();
        $saved_report = $jsonFE->getDailyWtReport($result->find('date', $day)->getId());
        static::assertTrue(is_array($saved_report['working_times'][0]['wage_type']), 'wage_type in working times is not resolved');


        return $this->employee;
    }

    protected function _getReportsForEmployee(HumanResources_Model_Employee $employee, ?Tinebase_Model_Pagination $pagination = null): Tinebase_Record_RecordSet
    {
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(HumanResources_Model_DailyWTReport::class, [
            ['field' => 'employee_id', 'operator' => 'in', 'value' => [$employee->getId()]]
        ]);
        return HumanResources_Controller_DailyWTReport::getInstance()->search($filter, $pagination);
    }

    public function testCalculateReportsForEmployeeTimesheetsWithStartAndEndUpdate()
    {
        $employee = $this->testCalculateReportsForEmployeeTimesheetsWithStartAndEnd();

        // add a new TS
        /** @var Timetracker_Model_Timesheet $ts */
        $ts = clone $this->_ts->filter('description', 'Probe')->getFirstRecord();
        unset($ts->id);
        $ts->start_date = '2018-08-01';
        $ts->start_time = '05:51:53';
        $ts->end_time = '15:30:23';
        $ts->duration = (string)(9*60 + 38);
        Timetracker_Controller_Timesheet::getInstance()->create($ts);

        // add a new TS
        /** @var Timetracker_Model_Timesheet $ts */
        $ts = clone $this->_ts->filter('description', 'Probe')->getFirstRecord();
        unset($ts->id);
        $ts->start_time = '16:00:00';
        $ts->end_time = '16:15:00';
        $ts->duration = '15';
        Timetracker_Controller_Timesheet::getInstance()->create($ts);

        $start = new Tinebase_DateTime('2018-08-01 00:00:00');
        $end = new Tinebase_DateTime('2018-08-31 23:59:59');
        $calcResult = HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($employee, $start, $end);
        self::assertGreaterThanOrEqual(0, $calcResult['created'], print_r($calcResult, true));
        self::assertGreaterThanOrEqual(1, $calcResult['updated'], print_r($calcResult, true));
        self::assertEquals(0, $calcResult['errors']);

        $result = $this->_getReportsForEmployee($employee);
        self::assertGreaterThanOrEqual(3, count($result), 'should have more than (or equal) 3 daily reports');

        // check times
        foreach ([
                     '2018-08-02 00:00:00' => 6 * 3600 - 1800,
                     '2018-08-06 00:00:00' => 5 * 3600 - 1800,
                     '2018-08-07 00:00:00' => 5 * 3600 - 1800,
                     '2018-08-08 00:00:00' => 2 * 3600,
                 ] as $day => $workTime) {
            $report = $result->filter('date', $day)->getFirstRecord();

            self::assertNotNull($report);
            if ($report->date->format('Y-m-d') === $ts->start_date->format('Y-m-d')) {
                $workTime += 900;
                $this->assertEquals(5400, $report->break_time_net); // 30 min forced, 60 min natural
                $this->assertEquals(1800, $report->break_time_deduction); // 30 min forced
            }
            self::assertEquals($workTime, $report->working_time_actual, $report->date);
            // @todo add more assertions (absence_time*, evaluation_period*, break_time*, working_time_target, working_time_correction, ...)
        }
    }

    public function testCreateTsRecalcDailyWtrSeq(): void
    {
        $this->_createBasicData();

        $lastMonth = Tinebase_DateTime::now()->subMonth(1);
        $monthStart = new Tinebase_DateTime($lastMonth->format('Y-m-01') . ' 00:00:00');
        $monthEnd = $monthStart->getClone()->addMonth(1)->subSecond(1);
        $firstDay = $monthStart->format('Y-m-d');
        $secondDay = $monthStart->getClone()->addDay(1)->format('Y-m-d');

        // create the monthly WTR and make sure there is a daily WTR for each day of last month
        $calcResult = HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee(
            $this->employee,
            $monthStart,
            $monthEnd
        );
        self::assertEquals(0, $calcResult['errors'], print_r($calcResult, true));
        self::assertEquals($monthStart->diff($monthEnd)->days + 1, $calcResult['created'], print_r($calcResult, true));

        $monthlyWtr = HumanResources_Controller_MonthlyWTReport::getInstance()
            ->getByEmployeeMonth($this->employee, $monthStart);
        self::assertNotNull($monthlyWtr, 'no monthly WTR for last month');

        $result = $this->_getReportsForEmployee($this->employee);
        $day = $monthStart->getClone();
        while ($day->isEarlierOrEquals($monthEnd)) {
            self::assertNotNull(
                $result->find('date', $day->format('Y-m-d') . ' 00:00:00'),
                'no daily WTR for ' . $day->format('Y-m-d')
            );
            $day->addDay(1);
        }

        /** @var HumanResources_Model_DailyWTReport $firstDailyWtr */
        $firstDailyWtr = $result->find('date', $firstDay . ' 00:00:00');
        self::assertNotNull($firstDailyWtr);
        $firstDailyWtrSeq = (int)$firstDailyWtr->seq;

        // create a new TS on the second day of last month using the WTHR timeaccount
        $wtTAid = HumanResources_Controller_WorkingTimeScheme::getInstance()
            ->getWorkingTimeAccount($this->employee)->getId();
        Timetracker_Controller_Timesheet::getInstance()->create(new Timetracker_Model_Timesheet([
            'start_date' => $secondDay,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'duration' => 0,
            'description' => 'unittest recalc',
            'account_id' => $this->employee->account_id,
            'timeaccount_id' => $wtTAid,
        ]));

        // recalculation as triggered after a new timesheet (event -> actionqueue -> calculateReportsForAccountId)
        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForAccountId(
            $this->employee->getIdFromProperty('account_id'),
            $secondDay
        );

        $result = $this->_getReportsForEmployee($this->employee);

        // second daily WTR got updated with the new data
        /** @var HumanResources_Model_DailyWTReport $secondDailyWtr */
        $secondDailyWtr = $result->find('date', $secondDay . ' 00:00:00');
        self::assertNotNull($secondDailyWtr);
        self::assertEquals(
            3600,
            (int)$secondDailyWtr->working_time_actual,
            'second daily WTR does not contain the newly created timesheet'
        );
        self::assertCount(1, $secondDailyWtr->working_times);
        self::assertEquals(3600, (int)$secondDailyWtr->working_times->getFirstRecord()->duration);

        // first daily WTR of the month must not have been touched
        /** @var HumanResources_Model_DailyWTReport $firstDailyWtr */
        $firstDailyWtr = $result->find('date', $firstDay . ' 00:00:00');
        self::assertNotNull($firstDailyWtr);
        self::assertEquals(
            $firstDailyWtrSeq,
            (int)$firstDailyWtr->seq,
            'seq of first daily WTR changed, it should not have been updated'
        );
    }

    public function testCalculateReportsForEmployeeTimesheetsWithoutStartAndEnd()
    {
        // @todo implement
    }

    public function testCalculateReportsForEmployeeFeast()
    {
        $this->_createBasicData();

        $start = new Tinebase_DateTime('2018-08-01 00:00:00');

        $this->_createFeastDay($start);

        $end = new Tinebase_DateTime('2018-08-01 23:59:59');
        $calcResult = HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);
        self::assertEquals(1, $calcResult['created'], print_r($calcResult, true));
        self::assertEquals(0, $calcResult['updated'], print_r($calcResult, true));
        self::assertEquals(0, $calcResult['errors'], print_r($calcResult, true));

        $result = $this->_getReportsForEmployee($this->employee);
        self::assertEquals(1, count($result), 'should have 1 daily report');
        /** @var HumanResources_Model_DailyWTReport $result */
        $result = $result->getFirstRecord();
        self::assertCount(1, $result->working_times);
        self::assertEquals(8 * 3600, $result->working_times->getFirstRecord()->duration);
        self::assertEquals(8 * 3600, $result->working_time_total);
        self::assertEquals(HumanResources_Model_WageType::ID_FEAST, $result->working_times->getFirstRecord()->wage_type);
        self::assertEquals('Feast Day', $result->system_remark);
    }

    public function testCalculateReportsForEmployeeVacation()
    {
        $this->_createBasicData();

        HumanResources_Controller_FreeTime::getInstance()->create(
            new HumanResources_Model_FreeTime([
                'employee_id'       => $this->employee->getId(),
                'account_id'        => $this->employee->account_id,
                'type'              => HumanResources_Model_FreeTimeType::ID_VACATION,
                HumanResources_Model_FreeTime::FLD_PROCESS_STATUS => HumanResources_Config::FREE_TIME_PROCESS_STATUS_ACCEPTED,
                'freedays'          => [
                    ['date' => '2018-08-01']
                ]
            ])
        );

        $start = new Tinebase_DateTime('2018-08-01 00:00:00');
        $end = new Tinebase_DateTime('2018-08-01 23:59:59');
        $calcResult = HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);
        self::assertEquals(1, $calcResult['created'], print_r($calcResult, true));
        self::assertEquals(0, $calcResult['updated'], print_r($calcResult, true));
        self::assertEquals(0, $calcResult['errors'], print_r($calcResult, true));

        $result = $this->_getReportsForEmployee($this->employee);
        self::assertEquals(1, count($result), 'should have 1 daily report');
        $result = $result->getFirstRecord();
        self::assertCount(1, $result->working_times);
        self::assertEquals(8 * 3600, $result->working_times->getFirstRecord()->duration);
        self::assertEquals(8 * 3600, $result->working_time_total);
        self::assertEquals(HumanResources_Model_WageType::ID_VACATION, $result->working_times->getFirstRecord()->wage_type);
        self::assertEquals(HumanResources_Controller_WageType::getInstance()->get(
            HumanResources_Model_WageType::ID_VACATION)->name, $result->system_remark);
    }


    public function testCalculateReportsForEmployeeSickness()
    {
        $this->_createBasicData();

        HumanResources_Controller_FreeTime::getInstance()->create(
            new HumanResources_Model_FreeTime([
                'employee_id'       => $this->employee->getId(),
                'account_id'        => $this->employee->account_id,
                'type'              => HumanResources_Model_FreeTimeType::ID_SICKNESS,
                HumanResources_Model_FreeTime::FLD_PROCESS_STATUS => HumanResources_Config::FREE_TIME_PROCESS_STATUS_ACCEPTED,
                'freedays'          => [
                    ['date' => '2018-08-01']
                ]
            ])
        );

        $start = new Tinebase_DateTime('2018-08-01 00:00:00');
        $end = new Tinebase_DateTime('2018-08-01 23:59:59');
        $calcResult = HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee($this->employee, $start, $end);
        self::assertEquals(1, $calcResult['created'], print_r($calcResult, true));
        self::assertEquals(0, $calcResult['updated'], print_r($calcResult, true));
        self::assertEquals(0, $calcResult['errors'], print_r($calcResult, true));

        $result = $this->_getReportsForEmployee($this->employee);
        self::assertEquals(1, count($result), 'should have 1 daily report');
        $result = $result->getFirstRecord();
        self::assertCount(1, $result->working_times);
        self::assertEquals(8 * 3600, $result->working_times->getFirstRecord()->duration);
        self::assertEquals(HumanResources_Model_WageType::ID_SICK, $result->working_times->getFirstRecord()->wage_type);
    }

    /**
     * calculateReportsForAccountId() calculates as cronuser and switches back to the user of the request. When it
     * has to create cronuser (e.g. the first timesheet saved after an install), the user was not switched back:
     * the rest of the request ran as cronuser, and the switch back happened at shutdown, where its log write failed
     * on the closed log stream (output appended to the JSON response).
     */
    public function testCalculateReportsForAccountIdRestoresUserWhenCronuserIsCreated(): void
    {
        // with an employee, otherwise there is nothing to calculate and the user isn't switched
        HumanResources_Controller_Employee::getInstance()->create($this->_getEmployee(), false);

        $db = Tinebase_Core::getDb();
        $cronUserId = $db->fetchOne($db->select()->from(SQL_TABLE_PREFIX . 'accounts', ['id'])
            ->where($db->quoteIdentifier('login_name') . ' = ?', Tinebase_User::SYSTEM_USER_CRON));
        if ($cronUserId) {
            // removed in the transaction of the test only - like a fresh install, where cronuser doesn't exist yet
            $db->delete(
                SQL_TABLE_PREFIX . 'group_members',
                $db->quoteInto($db->quoteIdentifier('account_id') . ' = ?', $cronUserId)
            );
            $db->delete(
                SQL_TABLE_PREFIX . 'accounts',
                $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $cronUserId)
            );
        }
        Tinebase_Cache_PerRequest::getInstance()->reset();
        Tinebase_Core::getCache()->clean();

        $user = Tinebase_Core::getUser();
        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForAccountId(
            $user->getId(),
            Tinebase_DateTime::now()->format('Y-m-d')
        );

        self::assertSame(
            $user->accountLoginName,
            Tinebase_Core::getUser()->accountLoginName,
            'the user of the request has to be restored after the calculation'
        );
    }

    /**
     * an account without employee has nothing to calculate: calculateReportsForAccountId() doesn't switch to cronuser,
     * as every switch of the user recreates all model configurations (e.g. once per timesheet of the demo data)
     */
    public function testCalculateReportsForAccountIdWithoutEmployeeKeepsTheUser(): void
    {
        $user = Tinebase_Core::getUser();
        $configuration = HumanResources_Model_Employee::getConfiguration();

        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForAccountId(
            Tinebase_Record_Abstract::generateUID(),
            Tinebase_DateTime::now()->format('Y-m-d')
        );

        self::assertSame($user, Tinebase_Core::getUser());
        self::assertSame(
            $configuration,
            HumanResources_Model_Employee::getConfiguration(),
            'the model configurations must not be recreated: no switch of the user'
        );
    }

    protected function _createTimesheets()
    {
        // use TS importer (also creates TAs)
        $importer = new Timetracker_Import_TimesheetTest('setUp');
        $this->_ts = $importer->testImportDemoData([
            Tinebase_Setup_DemoData_Import::IMPORT_DIR => __DIR__,
            'demoData' => false,
        ]);

        $this->wtTAid = HumanResources_Controller_WorkingTimeScheme::getInstance()
            ->getWorkingTimeAccount($this->employee)->getId();

        if ($this->wtTAid) {
            $newTs = new Tinebase_Record_RecordSet(Timetracker_Model_Timesheet::class);
            foreach ($this->_ts as $ts) {
                $ts->timeaccount_id = $this->wtTAid;
                $newTs->addRecord(Timetracker_Controller_Timesheet::getInstance()->update($ts));
            }
            $this->_ts = $newTs;
        }
    }
}
