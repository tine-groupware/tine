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
 * a number
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_Number extends Forms_ItemType_Abstract
{
    public const CONFIG_MIN = 'min';
    public const CONFIG_MAX = 'max';
    public const CONFIG_INTEGER = 'integer';

    public function getValueField(): ?string
    {
        return Forms_Model_Answer::FLD_VALUE_NUMBER;
    }

    public function getConfigDefinition(): array
    {
        return [
            self::CONFIG_MIN        => ['type' => 'float', 'default' => null],
            self::CONFIG_MAX        => ['type' => 'float', 'default' => null],
            self::CONFIG_INTEGER    => ['type' => 'bool', 'default' => false],
        ];
    }

    public function getComparableValue(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): mixed
    {
        $value = $answer->{Forms_Model_Answer::FLD_VALUE_NUMBER};
        return is_numeric($value) ? (float)$value : null;
    }

    public function validate(Forms_Model_FormItem $item, Forms_Model_Answer $answer): ?string
    {
        $value = $answer->{Forms_Model_Answer::FLD_VALUE_NUMBER};
        if (!is_numeric($value)) {
            return $this->_translate('Please enter a number.');
        }
        $value = (float)$value;
        if ($this->getConfigValue($item, self::CONFIG_INTEGER) && floor($value) !== $value) {
            return $this->_translate('Please enter a whole number.');
        }
        $min = $this->getConfigValue($item, self::CONFIG_MIN);
        if (is_numeric($min) && $value < (float)$min) {
            return sprintf($this->_translate('Please enter a number of at least %s.'), $min);
        }
        $max = $this->getConfigValue($item, self::CONFIG_MAX);
        if (is_numeric($max) && $value > (float)$max) {
            return sprintf($this->_translate('Please enter a number of at most %s.'), $max);
        }
        return null;
    }

    public function toText(Forms_Model_FormItem $item, Forms_Model_Answer $answer, string $language): string
    {
        $value = $this->getComparableValue($answer, $item);
        if (null === $value) {
            return '';
        }
        return floor($value) === $value ? (string)(int)$value : (string)$value;
    }
}
