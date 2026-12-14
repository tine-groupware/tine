<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  ItemType
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * a date (optional with time): the answer is stored as text in ISO format - "YYYY-MM-DD" or "YYYY-MM-DD HH:MM" (no
 * time zone: the date / time as the person entered it)
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_Date extends Forms_ItemType_Abstract
{
    public const CONFIG_WITH_TIME = 'with_time';

    public function getValueField(): ?string
    {
        return Forms_Model_Answer::FLD_VALUE_TEXT;
    }

    public function getConfigDefinition(): array
    {
        return [
            self::CONFIG_WITH_TIME  => ['type' => 'bool', 'default' => false],
        ];
    }

    public function getComparableValue(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): mixed
    {
        $value = trim((string)$answer->{Forms_Model_Answer::FLD_VALUE_TEXT});
        return '' === $value ? null : $value;
    }

    public function validate(Forms_Model_FormItem $item, Forms_Model_Answer $answer): ?string
    {
        $value = $this->getComparableValue($answer, $item);
        $withTime = (bool)$this->getConfigValue($item, self::CONFIG_WITH_TIME);
        $date = null === $value ? null : $this->_parse($value, $withTime);
        if (null === $date) {
            return $withTime
                ? $this->_translate('Please enter a date and a time.')
                : $this->_translate('Please enter a date.');
        }
        // normalized (e.g. a time sent as "T09:30:00")
        $answer->{Forms_Model_Answer::FLD_VALUE_TEXT} = $date->format($withTime ? 'Y-m-d H:i' : 'Y-m-d');
        return null;
    }

    public function toText(Forms_Model_FormItem $item, Forms_Model_Answer $answer, string $language): string
    {
        $value = $this->getComparableValue($answer, $item);
        $withTime = (bool)$this->getConfigValue($item, self::CONFIG_WITH_TIME);
        $date = null === $value ? null : $this->_parse($value, $withTime);
        if (null === $date) {
            return (string)$value;
        }
        // the date / short time format of the language (e.g. "24.12.2026 18:30", "Dec 24, 2026 6:30 PM") - the value
        // is a time without zone, so it is formatted as UTC
        $utc = new DateTime($date->format('Y-m-d H:i'), new DateTimeZone('UTC'));
        $locale = Tinebase_Translation::getLocale($language);
        $text = Tinebase_Translation::dateToStringInTzAndLocaleFormat($utc, 'UTC', $locale, 'date');
        if ($withTime) {
            $timeFormat = Zend_Locale_Data::getContent($locale, 'time', ['gregorian', 'short']);
            $text .= ' ' . Tinebase_Translation::dateToStringInTzAndLocaleFormat($utc, 'UTC', $locale, $timeFormat);
        }
        return $text;
    }

    /**
     * the date of "YYYY-MM-DD" / "YYYY-MM-DD HH:MM" (also "T" instead of the space and seconds), null if invalid
     */
    protected function _parse(string $value, bool $withTime): ?DateTimeImmutable
    {
        $pattern = $withTime
            ? '/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(:\d{2})?$/'
            : '/^(\d{4})-(\d{2})-(\d{2})$/';
        if (!preg_match($pattern, $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return null;
        }
        if ($withTime && ((int)$m[4] > 23 || (int)$m[5] > 59)) {
            return null;
        }
        return new DateTimeImmutable(sprintf(
            '%04d-%02d-%02d %02d:%02d',
            $m[1],
            $m[2],
            $m[3],
            $withTime ? $m[4] : 0,
            $withTime ? $m[5] : 0
        ));
    }
}
