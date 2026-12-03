<?php

/**
 * tine Groupware
 *
 * @package     Calendar
 * @subpackage  Model
 * @license     https://www.gnu.org/licenses/agpl-3.0.html AGPL Version 3
 * @author      Ching En Cheng <c.cheng@metaways.de>
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * weekday filter (the event starts / ends on one of the given weekdays, 0 = sunday ... 6 = saturday)
 *
 * NOTE: the weekday can't be evaluated in sql (the recurrences are computed afterwards, the weekday depends on the
 *       timezone of the user). It is evaluated for the computed events (isMatching()) and the sql search only gets
 *       the result of it for the other filters (setIsMatching()), @see Calendar_Frontend_Json::searchEvents()
 */
class Calendar_Model_WeekdayFilter extends Tinebase_Model_Filter_Text
{
    public const OPERATOR_STARTS_ON = 'startson';
    public const OPERATOR_ENDS_ON = 'endson';

    protected $_operators = [
        self::OPERATOR_STARTS_ON,
        self::OPERATOR_ENDS_ON,
    ];

    /**
     * result of isMatching() for the event(s) the sql search is done for, null: not evaluated (no restriction)
     */
    protected ?bool $_isMatching = null;

    public function setIsMatching(?bool $isMatching): void
    {
        $this->_isMatching = $isMatching;
    }

    /**
     * returns the selected weekdays
     *
     * NOTE: the client sends the weekdays not selected as false - 0 is sunday
     *
     * @return array<int, string> 0 (sunday) ... 6 (saturday)
     */
    public function getWeekdays(): array
    {
        $weekdays = [];
        foreach ((array) $this->_value as $weekday) {
            if (is_int($weekday) || (is_string($weekday) && ctype_digit($weekday))) {
                if ((int) $weekday >= 0 && (int) $weekday <= 6) {
                    $weekdays[] = (string) (int) $weekday;
                }
            }
        }
        return array_values(array_unique($weekdays));
    }

    /**
     * does an event with given start / end (in the timezone of the user) match this filter?
     *
     * NOTE: a filter without weekdays doesn't restrict the events
     */
    public function isMatching(Tinebase_DateTime $dtstart, Tinebase_DateTime $dtend): bool
    {
        $weekdays = $this->getWeekdays();
        if (empty($weekdays)) {
            return true;
        }

        $date = self::OPERATOR_ENDS_ON === $this->_operator ? $dtend : $dtstart;
        return in_array($date->format('w'), $weekdays, true);
    }

    /**
     * appends sql to given select statement
     *
     * @param Zend_Db_Select                $_select
     * @param Tinebase_Backend_Sql_Abstract $_backend
     */
    public function appendFilterSql($_select, $_backend)
    {
        // NOTE: "1=1" is needed, a filter without condition would be dropped in an OR group
        $_select->where(false === $this->_isMatching ? '1=0' : '1=1');
    }
}
