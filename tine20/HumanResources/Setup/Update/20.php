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

    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_STRUCTURE     => [
            self::RELEASE020_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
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
}
