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
 * a short text answer (one line)
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_ShortText extends Forms_ItemType_Abstract
{
    public const CONFIG_MAX_LENGTH = 'max_length';

    /**
     * length of the column value_text
     */
    public const MAX_LENGTH = (16 * 1024) - 1;

    protected int $_defaultMaxLength = 255;

    public function getValueField(): ?string
    {
        return Forms_Model_Answer::FLD_VALUE_TEXT;
    }

    public function getConfigDefinition(): array
    {
        return [
            self::CONFIG_MAX_LENGTH => ['type' => 'integer', 'default' => $this->_defaultMaxLength],
        ];
    }

    public function getComparableValue(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): mixed
    {
        return trim((string)$answer->{Forms_Model_Answer::FLD_VALUE_TEXT});
    }

    public function validate(Forms_Model_FormItem $item, Forms_Model_Answer $answer): ?string
    {
        $value = $answer->{Forms_Model_Answer::FLD_VALUE_TEXT};
        if (!is_scalar($value)) {
            return $this->_translate('Please enter a text.');
        }
        $maxLength = min((int)$this->getConfigValue($item, self::CONFIG_MAX_LENGTH), self::MAX_LENGTH);
        if (mb_strlen((string)$value) > $maxLength) {
            return sprintf($this->_translate('Please enter at most %d characters.'), $maxLength);
        }
        return null;
    }
}
