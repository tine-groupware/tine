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
 * any number of the choices of the item (checkboxes)
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_MultiChoice extends Forms_ItemType_SingleChoice
{
    public const CONFIG_MIN_CHOICES = 'min_choices';
    public const CONFIG_MAX_CHOICES = 'max_choices';

    public function getConfigDefinition(): array
    {
        return [
            self::CONFIG_MIN_CHOICES    => ['type' => 'integer', 'default' => null],
            self::CONFIG_MAX_CHOICES    => ['type' => 'integer', 'default' => null],
        ];
    }

    protected function _validateCount(Forms_Model_FormItem $item, int $count): ?string
    {
        $min = $this->getConfigValue($item, self::CONFIG_MIN_CHOICES);
        if (is_numeric($min) && $count < (int)$min) {
            return sprintf($this->_translate('Please choose at least %d answers.'), (int)$min);
        }
        $max = $this->getConfigValue($item, self::CONFIG_MAX_CHOICES);
        if (is_numeric($max) && $count > (int)$max) {
            return sprintf($this->_translate('Please choose at most %d answers.'), (int)$max);
        }
        return null;
    }
}
