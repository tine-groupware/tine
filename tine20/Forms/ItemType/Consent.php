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
 * a consent: answered with yes or no (two checkboxes, config yes_no - the default, e.g. for consents of the GDPR) or a
 * single checkbox that is ticked (e.g. terms and conditions)
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_Consent extends Forms_ItemType_Abstract
{
    /**
     * yes or no (two checkboxes) instead of a single checkbox
     */
    public const CONFIG_YES_NO = 'yes_no';

    public function getValueField(): ?string
    {
        return Forms_Model_Answer::FLD_VALUE_BOOL;
    }

    public function getConfigDefinition(): array
    {
        return [
            self::CONFIG_YES_NO     => ['type' => 'bool', 'default' => true],
        ];
    }

    /**
     * whether the question is answered with yes or no (two checkboxes) - not for types without the config (file to
     * acknowledge)
     */
    public function isYesNo(?Forms_Model_FormItem $item): bool
    {
        return null !== $item
            && array_key_exists(self::CONFIG_YES_NO, $this->getConfigDefinition())
            && (bool)$this->getConfigValue($item, self::CONFIG_YES_NO);
    }

    /**
     * yes / no: neither = not answered; single checkbox: not ticked = not answered (a required consent has to be
     * ticked)
     */
    public function isEmpty(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): bool
    {
        return $this->isYesNo($item) ? null === $this->_getBool($answer) : !$this->_isTicked($answer);
    }

    /**
     * a required consent is given with yes only - no is an answer, but a form with a required consent can't be sent
     * with it
     */
    public function isRequiredFulfilled(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): bool
    {
        return $this->_isTicked($answer);
    }

    /**
     * yes / no: true / false (null: not answered), single checkbox: ticked
     */
    public function getComparableValue(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): mixed
    {
        return $this->isYesNo($item) ? $this->_getBool($answer) : $this->_isTicked($answer);
    }

    /**
     * the value normalized (e.g. sent as "1" / "0") - only answers that are not empty are validated
     */
    public function validate(Forms_Model_FormItem $item, Forms_Model_Answer $answer): ?string
    {
        $answer->{Forms_Model_Answer::FLD_VALUE_BOOL} = $this->_getBool($answer);
        return null;
    }

    public function toText(Forms_Model_FormItem $item, Forms_Model_Answer $answer, string $language): string
    {
        if ($this->isYesNo($item) && null === $this->_getBool($answer)) {
            return '';
        }
        $yes = $this->isYesNo($item) ? $this->_getBool($answer) : $this->_isTicked($answer);
        // generic words, translated by Tinebase
        return Tinebase_Translation::getTranslation(Tinebase_Config::APP_NAME, new Zend_Locale($language))
            ->_($yes ? 'Yes' : 'No');
    }

    protected function _isTicked(Forms_Model_Answer $answer): bool
    {
        return true === $this->_getBool($answer);
    }

    /**
     * true / false, null: no value
     */
    protected function _getBool(Forms_Model_Answer $answer): ?bool
    {
        $value = $answer->{Forms_Model_Answer::FLD_VALUE_BOOL};
        if (true === $value || 1 === $value || '1' === $value || 'true' === $value) {
            return true;
        }
        if (false === $value || 0 === $value || '0' === $value || 'false' === $value) {
            return false;
        }
        return null;
    }
}
