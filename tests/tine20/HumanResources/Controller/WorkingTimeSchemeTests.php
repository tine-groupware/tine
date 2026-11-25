<?php

/**
 * tine Groupware
 *
 * @package     HumanResources
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * versions of working time schemes
 */
class HumanResources_Controller_WorkingTimeSchemeTests extends HumanResources_TestCase
{
    protected const HOURS_8 = 28800;
    protected const HOURS_4 = 14400;

    protected ?HumanResources_Model_Employee $_employee = null;

    /**
     * creates a shared scheme (8 hours monday - friday) used by a contract (from 2018-01-01) with a cleared working
     * time report at 2018-08-01
     */
    protected function _createSharedSchemeWithClearedReport(bool $clear = true): HumanResources_Model_WorkingTimeScheme
    {
        $wts = HumanResources_Controller_WorkingTimeScheme::getInstance()->create(
            new HumanResources_Model_WorkingTimeScheme([
                HumanResources_Model_WorkingTimeScheme::FLDS_TITLE => 'shared ' . Tinebase_Record_Abstract::generateUID(8),
                HumanResources_Model_WorkingTimeScheme::FLDS_TYPE => HumanResources_Model_WorkingTimeScheme::TYPES_SHARED,
                HumanResources_Model_WorkingTimeScheme::FLDS_JSON => ['days' => $this->_days(self::HOURS_8)],
                HumanResources_Model_WorkingTimeScheme::FLDS_BLPIPE => HumanResources_Setup_Initialize::getDefaultWTS_BL(),
            ])
        );

        $this->_employee = HumanResources_Controller_Employee::getInstance()->create($this->_getEmployee('rwright'), false);
        $contract = $this->_getContract(new Tinebase_DateTime('2018-01-01'));
        $contract->employee_id = $this->_employee->getId();
        $contract->working_time_scheme = $wts->getId();
        HumanResources_Controller_Contract::getInstance()->create($contract);

        if ($clear) {
            $mwtr = HumanResources_Controller_MonthlyWTReport::getInstance()->create(
                new HumanResources_Model_MonthlyWTReport([
                    HumanResources_Model_MonthlyWTReport::FLDS_MONTH => '2018-08',
                    HumanResources_Model_MonthlyWTReport::FLDS_EMPLOYEE_ID => $this->_employee->getId(),
                ])
            );
            $dwtrCtrl = HumanResources_Controller_DailyWTReport::getInstance();
            $dwtr = $dwtrCtrl->create(new HumanResources_Model_DailyWTReport([
                'employee_id' => $this->_employee->getId(),
                'monthlywtreport' => $mwtr->getId(),
                'date' => '2018-08-01',
            ]));
            $dwtr->is_cleared = true;
            $dwtrCtrl->getBackend()->update($dwtr);
        }

        return HumanResources_Controller_WorkingTimeScheme::getInstance()->get($wts->getId());
    }

    protected function _days(int $hours): array
    {
        return [$hours, $hours, $hours, $hours, $hours, 0, 0];
    }

    protected function _addVersion(HumanResources_Model_WorkingTimeScheme $wts, string $validFrom, int $hours): void
    {
        $wts->getVersions()->addRecord(new HumanResources_Model_WorkingTimeSchemeVersion([
            HumanResources_Model_WorkingTimeSchemeVersion::FLD_WORKING_TIME_SCHEME_ID => $wts->getId(),
            HumanResources_Model_WorkingTimeSchemeVersion::FLD_VALID_FROM => new Tinebase_DateTime($validFrom),
            HumanResources_Model_WorkingTimeScheme::FLDS_JSON => ['days' => $this->_days($hours)],
            HumanResources_Model_WorkingTimeScheme::FLDS_BLPIPE => HumanResources_Setup_Initialize::getDefaultWTS_BL(),
        ]));
    }

    public function testEarliestChangeDate()
    {
        $wts = $this->_createSharedSchemeWithClearedReport();
        $this->assertSame('2018-09-01', HumanResources_Controller_WorkingTimeScheme::getInstance()
            ->getEarliestChangeDate($wts->getId())->format('Y-m-d'));
    }

    public function testChangeWithoutClearedReports()
    {
        $wts = $this->_createSharedSchemeWithClearedReport(false);
        $this->assertNull(HumanResources_Controller_WorkingTimeScheme::getInstance()
            ->getEarliestChangeDate($wts->getId()));

        $wts->{HumanResources_Model_WorkingTimeScheme::FLDS_JSON} = ['days' => $this->_days(self::HOURS_4)];
        $wts = HumanResources_Controller_WorkingTimeScheme::getInstance()->update($wts);
        $this->assertEquals(self::HOURS_4, $wts->{HumanResources_Model_WorkingTimeScheme::FLDS_JSON}['days'][0]);
    }

    public function testVersion()
    {
        $wtsCtrl = HumanResources_Controller_WorkingTimeScheme::getInstance();
        $wts = $this->_createSharedSchemeWithClearedReport();
        $this->_addVersion($wts, '2018-09-01', self::HOURS_4);
        $wts = $wtsCtrl->update($wts);
        $this->assertSame(1, $wts->getVersions()->count());

        // the version can be changed, as it is valid after the cleared reports
        $wts->getVersions()->getFirstRecord()->{HumanResources_Model_WorkingTimeScheme::FLDS_JSON} =
            ['days' => [self::HOURS_4, self::HOURS_4, self::HOURS_4, self::HOURS_4, 0, 0, 0]];
        $wts = $wtsCtrl->update($wts);

        $wts = $wtsCtrl->get($wts->getId());
        $this->assertEquals(self::HOURS_8, $wts->getVersionAt(new Tinebase_DateTime('2018-08-31'))
            ->{HumanResources_Model_WorkingTimeScheme::FLDS_JSON}['days'][4]);
        $this->assertEquals(0, $wts->getVersionAt(new Tinebase_DateTime('2018-09-07'))
            ->{HumanResources_Model_WorkingTimeScheme::FLDS_JSON}['days'][4]);

        // working time reports use the version valid at their date
        HumanResources_Controller_DailyWTReport::getInstance()->calculateReportsForEmployee(
            HumanResources_Controller_Employee::getInstance()->get($this->_employee->getId()),
            new Tinebase_DateTime('2018-08-31'),
            new Tinebase_DateTime('2018-09-03')
        );
        $reports = HumanResources_Controller_DailyWTReport::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(HumanResources_Model_DailyWTReport::class, [
                ['field' => 'employee_id', 'operator' => 'equals', 'value' => $this->_employee->getId()],
                ['field' => 'date', 'operator' => 'after_or_equals', 'value' => '2018-08-31'],
            ])
        );
        $targets = [];
        foreach ($reports as $report) {
            $targets[$report->date->format('Y-m-d')] = (int) $report->working_time_target;
        }
        ksort($targets);
        $this->assertSame(['2018-08-31' => self::HOURS_8, '2018-09-01' => 0, '2018-09-02' => 0,
            '2018-09-03' => self::HOURS_4], $targets);

        // working days of the vacation accounts use the version valid at the date
        $datesToWorkOn = HumanResources_Controller_Contract::getInstance()->getDatesToWorkOn(
            HumanResources_Controller_Contract::getInstance()->getValidContract($this->_employee->getId(),
                new Tinebase_DateTime('2018-09-01')),
            new Tinebase_DateTime('2018-08-27'),
            new Tinebase_DateTime('2018-09-09')
        );
        // 5 x 8 hours + 4 x 4 hours, no feast days
        $this->assertEquals(5 * self::HOURS_8 + 4 * self::HOURS_4, $datesToWorkOn['hours']);
    }

    public function testChangeSchemeWithClearedReports()
    {
        $wts = $this->_createSharedSchemeWithClearedReport();
        $wts->{HumanResources_Model_WorkingTimeScheme::FLDS_JSON} = ['days' => $this->_days(self::HOURS_4)];
        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->expectExceptionMessage(sprintf(Tinebase_Translation::getTranslation('HumanResources')->_(
            'There are cleared working time reports with this working time scheme. Changes are possible with a'
            . ' version valid from %s on only.'
        ), Tinebase_Translation::dateToStringInTzAndLocaleFormat(new Tinebase_DateTime('2018-09-01'), null, null,
            'date')));
        HumanResources_Controller_WorkingTimeScheme::getInstance()->update($wts);
    }

    public function testVersionBeforeEarliestChangeDate()
    {
        $wts = $this->_createSharedSchemeWithClearedReport();
        $this->_addVersion($wts, '2018-08-01', self::HOURS_4);
        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        HumanResources_Controller_WorkingTimeScheme::getInstance()->update($wts);
    }

    public function testVersionNotFirstOfMonth()
    {
        $wts = $this->_createSharedSchemeWithClearedReport();
        $this->_addVersion($wts, '2018-09-15', self::HOURS_4);
        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->expectExceptionMessage(Tinebase_Translation::getTranslation('HumanResources')->_(
            'A version of a working time scheme has to be valid from the first day of a month.'
        ));
        HumanResources_Controller_WorkingTimeScheme::getInstance()->update($wts);
    }

    public function testVersionOfTemplate()
    {
        $wtsCtrl = HumanResources_Controller_WorkingTimeScheme::getInstance();
        $wts = $wtsCtrl->create(new HumanResources_Model_WorkingTimeScheme([
            HumanResources_Model_WorkingTimeScheme::FLDS_TITLE => 'template ' . Tinebase_Record_Abstract::generateUID(8),
            HumanResources_Model_WorkingTimeScheme::FLDS_TYPE => HumanResources_Model_WorkingTimeScheme::TYPES_TEMPLATE,
            HumanResources_Model_WorkingTimeScheme::FLDS_JSON => ['days' => $this->_days(self::HOURS_8)],
        ]));
        $this->_addVersion($wts, '2018-09-01', self::HOURS_4);
        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->expectExceptionMessage(Tinebase_Translation::getTranslation('HumanResources')->_(
            'Only shared working time schemes can have versions.'
        ));
        $wtsCtrl->update($wts);
    }
}
