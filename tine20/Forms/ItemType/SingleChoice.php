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
 * one of the choices of the item (radio buttons)
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_SingleChoice extends Forms_ItemType_Abstract
{
    public function getValueField(): ?string
    {
        return Forms_Model_Answer::FLD_VALUE_CHOICES;
    }

    public function hasChoices(): bool
    {
        return true;
    }

    public function isEmpty(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): bool
    {
        return count(static::getChosenIds($answer)) === 0;
    }

    public function getComparableValue(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): mixed
    {
        return static::getChosenIds($answer);
    }

    public function validate(Forms_Model_FormItem $item, Forms_Model_Answer $answer): ?string
    {
        $value = $answer->{Forms_Model_Answer::FLD_VALUE_CHOICES};
        if (!is_array($value)) {
            return $this->_translate('Please choose an answer.');
        }
        $choices = $item->{Forms_Model_FormItem::FLD_CHOICES};
        $choiceIds = $choices instanceof Tinebase_Record_RecordSet ? $choices->getArrayOfIds() : [];
        $chosen = static::getChosenIds($answer);
        if (count($chosen) !== count($value) || count(array_diff($chosen, $choiceIds)) > 0) {
            return $this->_translate('Please choose one of the given answers.');
        }
        return $this->_validateCount($item, count($chosen));
    }

    protected function _validateCount(Forms_Model_FormItem $item, int $count): ?string
    {
        return $count > 1 ? $this->_translate('Please choose only one answer.') : null;
    }

    public function toText(Forms_Model_FormItem $item, Forms_Model_Answer $answer, string $language): string
    {
        $choices = $item->{Forms_Model_FormItem::FLD_CHOICES};
        $labels = [];
        foreach (static::getChosenIds($answer) as $choiceId) {
            $choice = $choices instanceof Tinebase_Record_RecordSet ? $choices->getById($choiceId) : false;
            $labels[] = $choice
                ? Forms_Controller::getLocalizedText($choice->{Forms_Model_Choice::FLD_LABEL}, $language)
                : $choiceId;
        }
        return implode(', ', $labels);
    }

    /**
     * @return string[] unique, without empty values
     */
    public static function getChosenIds(Forms_Model_Answer $answer): array
    {
        $value = $answer->{Forms_Model_Answer::FLD_VALUE_CHOICES};
        if (!is_array($value)) {
            return [];
        }
        return array_values(array_unique(array_filter(
            $value,
            fn($id) => is_string($id) && '' !== $id
        )));
    }
}
