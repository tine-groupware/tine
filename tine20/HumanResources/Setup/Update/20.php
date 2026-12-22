<?php

/**
 * tine Groupware
 *
 * @package     HumanResources
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2027.11 (ONLY!)
 */
class HumanResources_Setup_Update_20 extends Setup_Update_Abstract
{
    protected const RELEASE020_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE020_UPDATE001 = __CLASS__ . '::update001';
    protected const RELEASE020_UPDATE002 = __CLASS__ . '::update002';
    protected const RELEASE020_UPDATE003 = __CLASS__ . '::update003';
    protected const RELEASE020_UPDATE004 = __CLASS__ . '::update004';
    protected const RELEASE020_UPDATE005 = __CLASS__ . '::update005';
    protected const RELEASE020_UPDATE006 = __CLASS__ . '::update006';
    protected const RELEASE020_UPDATE007 = __CLASS__ . '::update007';

    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_STRUCTURE     => [
            self::RELEASE020_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
            ],
            self::RELEASE020_UPDATE004          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update004',
            ],
            self::RELEASE020_UPDATE006          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update006',
            ],
        ],
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE020_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
            self::RELEASE020_UPDATE002          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update002',
            ],
            self::RELEASE020_UPDATE003          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update003',
            ],
            self::RELEASE020_UPDATE005          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update005',
            ],
            self::RELEASE020_UPDATE007          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update007',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(HumanResources_Config::APP_NAME, '20.0', self::RELEASE020_UPDATE000);
    }

    /**
     * versions of working time schemes
     */
    public function update001(): void
    {
        Setup_SchemaTool::updateSchema([
            HumanResources_Model_WorkingTimeSchemeVersion::class,
        ]);

        $this->addApplicationUpdate(HumanResources_Config::APP_NAME, '20.1', self::RELEASE020_UPDATE001);
    }

    /**
     * only accepted vacation corrections are counted from now on - before all were counted, regardless of status.
     * requested corrections (the default status) were counted and are accepted therefore, declined ones stay declined
     */
    public function update002(): void
    {
        $status = $this->_db->quoteIdentifier(HumanResources_Model_VacationCorrection::FLD_STATUS);
        $accepted = HumanResources_Config::WTR_CORRECTION_STATUS_ACCEPTED;
        $where = $this->_db->quoteInto(
            $status . ' IS NULL OR ' . $status . ' = ?',
            HumanResources_Config::WTR_CORRECTION_STATUS_REQUESTED
        );
        $this->_db->update(
            SQL_TABLE_PREFIX . HumanResources_Model_VacationCorrection::TABLE_NAME,
            [HumanResources_Model_VacationCorrection::FLD_STATUS => $accepted],
            $where
        );

        $this->addApplicationUpdate(HumanResources_Config::APP_NAME, '20.2', self::RELEASE020_UPDATE002);
    }

    /**
     * vacation days of part-time employees: the vacation days of a contract are calculated from the vacation days of
     * a 5-day week and the weekly working days of its working time scheme now. The fields were added with 16.1
     * (update002) but the weekly working days were never derived (wrong json path), and contracts created later got
     * the defaults (27 / 5). The weekly working days are derived from the scheme valid at the start of the contract
     * now, the base days are chosen such that the vacation days of the contract stay unchanged.
     */
    public function update003(): void
    {
        $contractCtrl = HumanResources_Controller_Contract::getInstance();
        // assertPublicUsage() returns a plain closure - unset() restores the checks only through Tinebase_RAII
        $raii = new Tinebase_RAII($contractCtrl->assertPublicUsage());
        $contracts = $contractCtrl->getAll();
        (new Tinebase_Record_Expander(HumanResources_Model_Contract::class, [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                HumanResources_Model_Contract::FLD_WORKING_TIME_SCHEME => [],
            ],
        ]))->expand($contracts);

        /** @var HumanResources_Model_Contract $contract */
        foreach ($contracts as $contract) {
            $vacationDays = (int)$contract->vacation_days;
            $weeklyDays = $contract->{HumanResources_Model_Contract::FLD_WORKING_TIME_SCHEME} instanceof
                HumanResources_Model_WorkingTimeScheme ? $contract->getWeeklyWorkingDays($contract->start_date) : 0;
            if (0 === $weeklyDays) {
                // no working time (yet) - nothing to convert
                $weeklyDays = 5;
            }
            $baseDays = static::_findBaseVacationDays($vacationDays, $weeklyDays);

            $this->_db->update(SQL_TABLE_PREFIX . HumanResources_Model_Contract::TABLE_NAME, [
                HumanResources_Model_Contract::FLD_VACATION_ENTITLEMENT_BASE => $baseDays,
                HumanResources_Model_Contract::FLD_VACATION_ENTITLEMENT_DAYS => $weeklyDays,
            ], $this->_db->quoteInto('id = ?', $contract->getId()));
        }
        unset($raii);

        $this->addApplicationUpdate(HumanResources_Config::APP_NAME, '20.3', self::RELEASE020_UPDATE003);
    }

    /**
     * qualifications / certificates of employees and contacts
     */
    public function update004(): void
    {
        Setup_SchemaTool::updateSchema([
            HumanResources_Model_Qualification::class,
            HumanResources_Model_QualificationResponsible::class,
            HumanResources_Model_QualificationAssignment::class,
        ]);

        $this->addApplicationUpdate(HumanResources_Config::APP_NAME, '20.4', self::RELEASE020_UPDATE004);
    }

    /**
     * default qualification catalog
     */
    public function update005(): void
    {
        HumanResources_Setup_Initialize::createQualificationCatalog();

        $this->addApplicationUpdate(HumanResources_Config::APP_NAME, '20.5', self::RELEASE020_UPDATE005);
    }

    /**
     * reminders of the qualifications of persons
     */
    public function update006(): void
    {
        Setup_SchemaTool::updateSchema([
            HumanResources_Model_QualificationAssignment::class,
        ]);

        $this->addApplicationUpdate(HumanResources_Config::APP_NAME, '20.6', self::RELEASE020_UPDATE006);
    }

    /**
     * scheduler task of the reminders and favorites of the qualifications of persons
     */
    public function update007(): void
    {
        HumanResources_Scheduler_Task::addQualificationReminders(Tinebase_Core::getScheduler());
        HumanResources_Setup_Initialize::addQualificationPersistentFilters();

        $this->addApplicationUpdate(HumanResources_Config::APP_NAME, '20.7', self::RELEASE020_UPDATE007);
    }

    /**
     * @param int $vacationDays
     * @param int $weeklyDays
     * @return int the vacation days of a 5-day week giving the vacation days with the weekly working days (the
     *   nearest one if there is none, e.g. 31 with a 6-day week)
     */
    protected static function _findBaseVacationDays(int $vacationDays, int $weeklyDays): int
    {
        $baseDays = (int)round($vacationDays * 5 / $weeklyDays);
        foreach ([$baseDays, $baseDays - 1, $baseDays + 1] as $candidate) {
            if (HumanResources_Model_Contract::calculateVacationDays($candidate, $weeklyDays) === $vacationDays) {
                return $candidate;
            }
        }
        return $baseDays;
    }
}
