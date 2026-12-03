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
 * a checkbox that has to be ticked (e.g. terms and conditions)
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_Consent extends Forms_ItemType_Abstract
{
    public function getValueField(): ?string
    {
        return Forms_Model_Answer::FLD_VALUE_BOOL;
    }

    /**
     * not ticked = not answered (a required consent has to be ticked)
     */
    public function isEmpty(Forms_Model_Answer $answer): bool
    {
        return !$this->_isTicked($answer);
    }

    public function getComparableValue(Forms_Model_Answer $answer): mixed
    {
        return $this->_isTicked($answer);
    }

    public function toText(Forms_Model_FormItem $item, Forms_Model_Answer $answer, string $language): string
    {
        // generic words, translated by Tinebase
        return Tinebase_Translation::getTranslation(Tinebase_Config::APP_NAME, new Zend_Locale($language))
            ->_($this->_isTicked($answer) ? 'Yes' : 'No');
    }

    protected function _isTicked(Forms_Model_Answer $answer): bool
    {
        $value = $answer->{Forms_Model_Answer::FLD_VALUE_BOOL};
        return true === $value || 1 === $value || '1' === $value || 'true' === $value;
    }
}
