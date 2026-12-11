<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     HumanResources
 * @subpackage  Filter
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

use HumanResources_Config as Config;
use HumanResources_Model_QualificationAssignment as Assignment;

/**
 * validity of the qualifications of persons (keyfield qualificationValidity):
 * - EXPIRED:  valid until is in the past
 * - EXPIRING: valid until is within the reminder days of the qualification
 * - VALID:    unlimited or valid longer
 *
 * superseded and revoked qualifications are neither of them
 *
 * @package     HumanResources
 * @subpackage  Filter
 */
class HumanResources_Model_QualificationValidityFilter extends Tinebase_Model_Filter_Abstract
{
    protected $_operators = [
        'equals',
        'in',
    ];

    /**
     * @param Zend_Db_Select $_select
     * @param Tinebase_Backend_Sql_Abstract $_backend
     */
    public function appendFilterSql($_select, $_backend)
    {
        $db = $_backend->getAdapter();
        $table = $this->_options['tablename'] ?? $_backend->getTableName();
        $validUntil = $db->quoteIdentifier($table . '.' . Assignment::FLD_VALID_UNTIL);
        $status = $db->quoteIdentifier($table . '.' . Assignment::FLD_STATUS);
        $qualificationId = $db->quoteIdentifier($table . '.' . Assignment::FLD_QUALIFICATION_ID);

        $today = $db->quote(Tinebase_DateTime::now()->setTimezone(Tinebase_Core::getUserTimezone())->format('Y-m-d'));
        $reminderDays = '(SELECT COALESCE(q.' . $db->quoteIdentifier(HumanResources_Model_Qualification::FLD_REMINDER_DAYS)
            . ', ' . HumanResources_Model_Qualification::DEFAULT_REMINDER_DAYS . ') FROM '
            . $db->quoteIdentifier(SQL_TABLE_PREFIX . HumanResources_Model_Qualification::TABLE_NAME) . ' q WHERE q.'
            . $db->quoteIdentifier('id') . ' = ' . $qualificationId . ')';
        $expiringUntil = 'DATE_ADD(' . $today . ', INTERVAL ' . $reminderDays . ' DAY)';
        $active = $db->quoteInto($status . ' NOT IN (?)', [
            Config::QUALIFICATION_ASSIGNMENT_STATUS_SUPERSEDED,
            Config::QUALIFICATION_ASSIGNMENT_STATUS_REVOKED,
        ]);

        $conditions = [];
        foreach ((array)$this->_value as $value) {
            $conditions[] = match ($value) {
                Config::QUALIFICATION_VALIDITY_EXPIRED =>
                    '(' . $active . ' AND ' . $validUntil . ' < ' . $today . ')',
                Config::QUALIFICATION_VALIDITY_EXPIRING =>
                    '(' . $active . ' AND ' . $validUntil . ' >= ' . $today . ' AND ' . $validUntil . ' <= '
                        . $expiringUntil . ')',
                Config::QUALIFICATION_VALIDITY_VALID =>
                    '(' . $active . ' AND (' . $validUntil . ' IS NULL OR ' . $validUntil . ' > ' . $expiringUntil
                        . '))',
                default => throw new Tinebase_Exception_UnexpectedValue('unknown validity ' . $value),
            };
        }

        $_select->where(empty($conditions) ? '1 = 0' : implode(' OR ', $conditions));
    }
}
