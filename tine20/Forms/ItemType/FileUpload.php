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
 * a file uploaded by the respondent (temp file id until stored, then the tree node id)
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_FileUpload extends Forms_ItemType_Abstract
{
    public function getValueField(): ?string
    {
        return Forms_Model_Answer::FLD_VALUE_NODE_ID;
    }

    public function validate(Forms_Model_FormItem $item, Forms_Model_Answer $answer): ?string
    {
        return is_string($answer->{Forms_Model_Answer::FLD_VALUE_NODE_ID})
            ? null
            : $this->_translate('Please upload a file.');
    }

    /**
     * the name of the file (value_label is set when the file is stored)
     */
    public function toText(Forms_Model_FormItem $item, Forms_Model_Answer $answer, string $language): string
    {
        if ($this->isEmpty($answer, $item)) {
            return '';
        }
        return (string)($answer->{Forms_Model_Answer::FLD_VALUE_LABEL}
            ?: $answer->{Forms_Model_Answer::FLD_VALUE_NODE_ID});
    }
}
